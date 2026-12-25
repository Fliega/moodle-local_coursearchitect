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
 * Checks shared by the web services.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\external;

/**
 * Checks the access to a course before a web service does anything.
 */
trait course_access {
    /**
     * Checks login, enrolment and capabilities.
     *
     * The AJAX endpoint of Moodle has checked the session key at this point.
     *
     * @param int $courseid The course.
     * @param string $capability The capability of this plugin.
     * @return \stdClass The course.
     */
    protected static function require_course(int $courseid, string $capability = 'local/coursearchitect:use'): \stdClass {
        $course = get_course($courseid);
        $context = \context_course::instance($course->id);
        self::validate_context($context);
        require_capability($capability, $context);
        if ($capability !== 'local/coursearchitect:audit') {
            require_capability('local/coursearchitect:use', $context);
            require_capability('moodle/course:update', $context);
        }
        if (!get_config('local_coursearchitect', 'enabled') || (int)$course->id === (int)SITEID) {
            throw new \moodle_exception('disabled', 'local_coursearchitect');
        }
        return $course;
    }
}
