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
 * Navigation callbacks.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */


/**
 * Adds the report page to the course navigation.
 *
 * Teachers without editing rights never see the drawer, so this link is their way to the audit.
 *
 * @param navigation_node $navigation The navigation node of the course.
 * @param stdClass $course The course.
 * @param context_course $context The context of the course.
 */
function local_coursearchitect_extend_navigation_course(
    navigation_node $navigation,
    stdClass $course,
    context_course $context
): void {
    if (
        (int)$course->id === (int)SITEID
        || !get_config('local_coursearchitect', 'enabled')
        || !has_capability('local/coursearchitect:audit', $context)
    ) {
        return;
    }
    $navigation->add(
        get_string('auditpage', 'local_coursearchitect'),
        new moodle_url('/local/coursearchitect/audit.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_coursearchitect_audit',
        new pix_icon('i/report', '')
    );
}
