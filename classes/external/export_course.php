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
 * Web service that exports a course.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;
use local_coursearchitect\builder\blueprint_io;
use local_coursearchitect\builder\course_exporter;

/**
 * Exports the structure of a course as a blueprint.
 */
class export_course extends external_api {
    use blueprint_result;
    use course_access;

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course'),
            'texts' => new external_value(PARAM_BOOL, 'Whether texts are included', VALUE_DEFAULT, true),
        ]);
    }

    /**
     * Exports the course.
     *
     * @param int $courseid The course.
     * @param bool $texts Whether texts are included.
     * @return array
     */
    public static function execute(int $courseid, bool $texts = true): array {
        ['courseid' => $courseid, 'texts' => $texts] = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'texts' => $texts]
        );
        $course = self::require_course($courseid);
        $exporter = new course_exporter($course, $texts);
        $io = new blueprint_io();
        $blueprint = $io->normalise($exporter->export());
        return self::blueprint_result(
            $course,
            $blueprint,
            array_merge($exporter->get_warnings(), $io->get_warnings()),
            false
        );
    }
}
