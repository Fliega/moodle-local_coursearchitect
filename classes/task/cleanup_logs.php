<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Scheduled task that removes old log entries.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\task;

/**
 * Deletes log entries that are older than the configured number of days.
 */
class cleanup_logs extends \core\task\scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task_cleanup', 'local_coursearchitect');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $days = (int)get_config('local_coursearchitect', 'logdays');
        if ($days <= 0) {
            return;
        }
        $before = \core\di::get(\core\clock::class)->time() - $days * DAYSECS;
        $DB->delete_records_select('local_coursearchitect_logs', 'timecreated < :before', ['before' => $before]);
    }
}
