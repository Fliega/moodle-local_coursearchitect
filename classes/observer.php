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
 * Event observers.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect;

/**
 * Removes stored data when its course or category is deleted.
 */
class observer {
    /**
     * Deletes the log of a deleted course.
     *
     * @param \core\event\course_deleted $event The event.
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $DB->delete_records('local_coursearchitect_logs', ['courseid' => $event->objectid]);
    }

    /**
     * Makes the blueprints shared in a deleted category private again, or deletes them if nobody owns them.
     *
     * @param \core\event\course_category_deleted $event The event.
     */
    public static function course_category_deleted(\core\event\course_category_deleted $event): void {
        global $DB;
        $DB->delete_records('local_coursearchitect_tpl', ['categoryid' => $event->objectid, 'userid' => 0]);
        $DB->execute(
            'UPDATE {local_coursearchitect_tpl} SET ispublic = 0, categoryid = 0 WHERE categoryid = :categoryid',
            ['categoryid' => $event->objectid]
        );
    }

    /**
     * Deletes the private blueprints of a deleted user. Shared ones stay without an owner.
     *
     * @param \core\event\user_deleted $event The event.
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        $DB->delete_records('local_coursearchitect_tpl', ['userid' => $event->objectid, 'ispublic' => 0]);
        $DB->set_field('local_coursearchitect_tpl', 'userid', 0, ['userid' => $event->objectid]);
    }
}
