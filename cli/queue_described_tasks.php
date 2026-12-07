<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Queue an example of each core adhoc task which has a description, to help test the task tracker.
 *
 * Several of these tasks are destructive (course deletion and reset), so they are queued far in the future by default
 * and will not be run by cron.
 *
 * @package    tool_testtasks
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

$usage = "Queue an example of each core adhoc task which has a description, for tracker testing.

Tasks are queued in the future so that destructive ones (course deletion, reset) are never run by cron.

Options:
    -c --courseid=id     Course to use in the examples, defaults to the first real course found
    -f --future=n        Seconds in the future to queue the tasks, default 31536000 (1 year)
    -h --help            Print this help.

php queue_described_tasks.php --courseid=2
";

[$options, $unrecognized] = cli_get_params(
    ['courseid' => false, 'future' => 31536000, 'help' => false],
    ['c' => 'courseid', 'f' => 'future', 'h' => 'help']
);

if ($unrecognized || $options['help']) {
    cli_writeln($usage);
    exit(2);
}

global $DB;

if ($options['courseid']) {
    $course = $DB->get_record('course', ['id' => $options['courseid']], '*', MUST_EXIST);
} else {
    $courses = $DB->get_records_select('course', 'id <> ?', [SITEID], 'id', '*', 0, 1);
    $course = reset($courses);
}
if (!$course) {
    cli_error('No course found, create one or pass --courseid');
}

$admin = get_admin();
$cms = array_values($DB->get_records('course_modules', ['course' => $course->id], 'id', '*', 0, 2));
$section = $DB->get_record_select('course_sections', 'course = ?', [$course->id], '*', IGNORE_MULTIPLE);
$badge = $DB->get_record_select('badge', '1 = 1', [], '*', IGNORE_MULTIPLE);
$others = $DB->get_records_select('course', 'id NOT IN (?, ?)', [SITEID, $course->id], 'id', 'id', 0, 1);
$destination = $others ? reset($others)->id : $course->id;
$when = time() + (int) $options['future'];

/**
 * Create a fake backup controller record, enough for the task description to find its course.
 *
 * @param string $operation backup or restore
 * @param string $type A \backup::TYPE_1* constant
 * @param int $itemid The course, section or course module id
 * @return string The backup id
 */
function queue_described_tasks_controller(string $operation, string $type, int $itemid): string {
    global $DB, $admin;
    $backupid = md5(uniqid('testtasks', true));
    $DB->insert_record('backup_controllers', [
        'backupid' => $backupid,
        'operation' => $operation,
        'type' => $type,
        'itemid' => $itemid,
        'format' => backup::FORMAT_MOODLE,
        'interactive' => backup::INTERACTIVE_NO,
        'purpose' => backup::MODE_GENERAL,
        'userid' => $admin->id,
        'status' => backup::STATUS_AWAITING,
        'execution' => backup::EXECUTION_DELAYED,
        'executiontime' => 0,
        'checksum' => '',
        'timecreated' => time(),
        'timemodified' => time(),
        'progress' => 0,
        'controller' => '',
    ]);
    return $backupid;
}

require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');

$queue = function (\core\task\adhoc_task $task, array|object $data) use ($when, $admin): void {
    $task->set_custom_data($data);
    $task->set_userid($admin->id);
    $task->set_next_run_time($when);
    \core\task\manager::queue_adhoc_task($task);
    cli_writeln('Queued ' . get_class($task));
};

$queue(new \core\task\asynchronous_backup_task(), [
    'backupid' => queue_described_tasks_controller('backup', backup::TYPE_1COURSE, $course->id),
]);
if ($section) {
    $queue(new \core\task\asynchronous_backup_task(), [
        'backupid' => queue_described_tasks_controller('backup', backup::TYPE_1SECTION, $section->id),
    ]);
}
if ($cms) {
    $queue(new \core\task\asynchronous_backup_task(), [
        'backupid' => queue_described_tasks_controller('backup', backup::TYPE_1ACTIVITY, $cms[0]->id),
    ]);
}
$queue(new \core\task\asynchronous_restore_task(), [
    'backupid' => queue_described_tasks_controller('restore', backup::TYPE_1COURSE, $course->id),
]);
$queue(new \core\task\asynchronous_copy_task(), [
    'backupid' => queue_described_tasks_controller('backup', backup::TYPE_1COURSE, $course->id),
    'restoreid' => queue_described_tasks_controller('restore', backup::TYPE_1COURSE, $destination),
]);
$queue(new \core\task\course_backup_task(), ['courseid' => $course->id]);
$queue(new \core\task\delete_block_instances_task(), ['blockname' => 'example']);
$queue(new \core_course\task\course_async_deletion(), ['courseid' => $course->id]);
$queue(new \core_course\task\reset_course(), (object) ['id' => $course->id]);
if ($cms) {
    $queue(new \core_course\task\course_delete_modules(), [
        'cms' => $cms,
        'userid' => $admin->id,
        'realuserid' => $admin->id,
    ]);
}
if ($badge) {
    $queue(new \core\task\badges_adhoc_task(), ['badgeid' => $badge->id]);
} else {
    cli_writeln('No badge found, skipped badges_adhoc_task');
}

cli_writeln("Done, using course {$course->id}. The scheduled backup and recycle bin tasks show their descriptions on the scheduled tasks page.");
