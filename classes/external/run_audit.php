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
 * Web service that runs the audit.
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
use local_coursearchitect\audit\auditor;

/**
 * Checks accessibility, grading set-up and workload.
 */
class run_audit extends external_api {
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
     * Runs the audit.
     *
     * @param int $courseid The course.
     * @return array
     */
    public static function execute(int $courseid): array {
        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        return (new auditor(self::require_course($courseid, 'local/coursearchitect:audit')))->run();
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'errors' => new external_value(PARAM_INT, 'Number of errors'),
            'warnings' => new external_value(PARAM_INT, 'Number of warnings'),
            'areas' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHA, 'Area'),
                'name' => new external_value(PARAM_RAW, 'Name of the area'),
                'errors' => new external_value(PARAM_INT, 'Number of errors'),
                'warnings' => new external_value(PARAM_INT, 'Number of warnings'),
                'total' => new external_value(PARAM_INT, 'Number of findings'),
                'more' => new external_value(PARAM_INT, 'Findings that are not listed'),
                'hasfindings' => new external_value(PARAM_BOOL, 'Whether there are findings'),
                'findings' => new external_multiple_structure(new external_single_structure([
                    'severity' => new external_value(PARAM_ALPHA, 'error, warning or info'),
                    'severityname' => new external_value(PARAM_RAW, 'Name of the severity'),
                    'iserror' => new external_value(PARAM_BOOL, 'Whether it is an error'),
                    'iswarning' => new external_value(PARAM_BOOL, 'Whether it is a warning'),
                    'rule' => new external_value(PARAM_ALPHA, 'The rule'),
                    'message' => new external_value(PARAM_RAW, 'What was found, as plain text'),
                    'item' => new external_value(PARAM_RAW, 'Where it was found, as plain text'),
                    'url' => new external_value(PARAM_RAW, 'Where it can be fixed, or empty'),
                ])),
            ])),
            'overloaded' => new external_value(PARAM_INT, 'Number of overloaded sections'),
            'limit' => new external_value(PARAM_RAW, 'Workload limit per section'),
            'workload' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_RAW, 'Name of the section as plain text'),
                'words' => new external_value(PARAM_INT, 'Number of words'),
                'activityminutes' => new external_value(PARAM_INT, 'Minutes for activities'),
                'readingminutes' => new external_value(PARAM_INT, 'Minutes for reading'),
                'totalminutes' => new external_value(PARAM_INT, 'Minutes in total'),
                'readingtime' => new external_value(PARAM_RAW, 'Time for reading'),
                'activitytime' => new external_value(PARAM_RAW, 'Time for activities'),
                'totaltime' => new external_value(PARAM_RAW, 'Time in total'),
                'percent' => new external_value(PARAM_INT, 'Share of the limit, at most 100'),
                'overloaded' => new external_value(PARAM_BOOL, 'Whether the limit is exceeded'),
            ])),
        ]);
    }
}
