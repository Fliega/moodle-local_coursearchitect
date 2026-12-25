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
 * Web service that deletes a saved blueprint.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_coursearchitect\builder\library;

/**
 * Deletes a saved blueprint.
 */
class delete_blueprint extends external_api {
    use course_access;

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course'),
            'id' => new external_value(PARAM_INT, 'The blueprint'),
        ]);
    }

    /**
     * Deletes the blueprint.
     *
     * @param int $courseid The course.
     * @param int $id The blueprint.
     * @return array
     */
    public static function execute(int $courseid, int $id): array {
        ['courseid' => $courseid, 'id' => $id] = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'id' => $id]
        );
        (new library(self::require_course($courseid)))->delete($id);
        return ['deleted' => true];
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['deleted' => new external_value(PARAM_BOOL, 'Always true')]);
    }
}
