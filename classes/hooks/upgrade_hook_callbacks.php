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

namespace tool_testtasks\hooks;

use core\hook\after_plugin_uninstalled;
use core\hook\after_upgrade_complete;
use core\hook\before_schema_change;

/**
 * Callbacks which report the upgrade and DDL life cycle hooks, for testing MDL-90747.
 *
 * @package    tool_testtasks
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upgrade_hook_callbacks {
    /**
     * Report a schema change that is about to happen.
     *
     * @param before_schema_change $hook
     */
    public static function before_schema_change(before_schema_change $hook): void {
        self::log(sprintf(
            'HOOK before_schema_change: operation=%s table=%s field=%s newname=%s fieldtype=%s',
            $hook->operation,
            $hook->table,
            $hook->field ?? '-',
            $hook->newname ?? '-',
            $hook->fielddefinition ? $hook->fielddefinition->getType() : '-',
        ));
    }

    /**
     * Report that all upgrades have completed.
     *
     * @param after_upgrade_complete $hook
     */
    public static function after_upgrade_complete(after_upgrade_complete $hook): void {
        self::log('HOOK after_upgrade_complete: all core and plugin upgrades have completed');
    }

    /**
     * Report that a plugin has been uninstalled.
     *
     * @param after_plugin_uninstalled $hook
     */
    public static function after_plugin_uninstalled(after_plugin_uninstalled $hook): void {
        self::log('HOOK after_plugin_uninstalled: component=' . $hook->component);
    }

    /**
     * Print a message and append it to the log file in the data directory.
     *
     * @param string $message
     */
    private static function log(string $message): void {
        global $CFG;
        mtrace($message);
        $line = date('Y-m-d H:i:s') . ' ' . $message . PHP_EOL;
        file_put_contents($CFG->dataroot . '/tool_testtasks_upgrade_hooks.log', $line, FILE_APPEND | LOCK_EX);
    }
}
