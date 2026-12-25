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
 * Web service that lists saved blueprints.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_coursearchitect\builder\library;

/**
 * Lists own and shared blueprints.
 */
class list_blueprints extends external_api {
    use course_access;

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course'),
        ]);
    }

    /**
     * Lists the blueprints.
     *
     * @param int $courseid The course.
     * @return array[]
     */
    public static function execute(int $courseid): array {
        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        $options = (new library(self::require_course($courseid)))->options();
        return array_map(fn(array $option): array => [
            'scopename' => get_string('scope_' . $option['scope'], 'local_coursearchitect'),
            'date' => userdate($option['timemodified'], get_string('strftimedateshort', 'langconfig')),
        ] + $option, $options);
    }

    /**
     * Describes the result.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Id'),
            'name' => new external_value(PARAM_RAW, 'Name as plain text'),
            'scope' => new external_value(PARAM_ALPHA, 'own, category or site'),
            'scopename' => new external_value(PARAM_RAW, 'Name of the scope'),
            'timemodified' => new external_value(PARAM_INT, 'Time of the last change'),
            'date' => new external_value(PARAM_RAW, 'Date of the last change'),
            'candelete' => new external_value(PARAM_BOOL, 'Whether the user can delete it'),
        ]));
    }
}
