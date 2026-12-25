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
 * Web service that undoes the last scaffold.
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
use local_coursearchitect\builder\undo_manager;

/**
 * Removes what the last scaffold of the user created.
 */
class undo_scaffold extends external_api {
    use course_access;

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course'),
            'logid' => new external_value(PARAM_INT, 'Id returned by the scaffold'),
        ]);
    }

    /**
     * Undoes the scaffold.
     *
     * @param int $courseid The course.
     * @param int $logid Id returned by the scaffold.
     * @return array
     */
    public static function execute(int $courseid, int $logid): array {
        ['courseid' => $courseid, 'logid' => $logid] = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'logid' => $logid]
        );
        return (new undo_manager(self::require_course($courseid)))->undo($logid);
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'activities' => new external_value(PARAM_INT, 'Removed activities'),
            'questions' => new external_value(PARAM_INT, 'Removed questions'),
            'sections' => new external_value(PARAM_INT, 'Removed sections'),
            'kept' => new external_value(PARAM_INT, 'Items that were kept because they are in use or were changed'),
        ]);
    }
}
