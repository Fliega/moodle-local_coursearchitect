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
 * Web service that creates the selected items.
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
use local_coursearchitect\builder\blueprint_io;
use local_coursearchitect\builder\course_scaffolder;

/**
 * Creates sections, activities, rubrics and questions.
 */
class scaffold_items extends external_api {
    use course_access;

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course'),
            'blueprint' => new external_value(PARAM_RAW, 'The selected items as JSON'),
            'source' => new external_value(PARAM_ALPHA, 'pattern, outline, import, library, course or ai'),
            'hidden' => new external_value(PARAM_BOOL, 'Whether new items stay hidden from students', VALUE_DEFAULT, true),
            'linkquestions' => new external_value(PARAM_BOOL, 'Whether questions are added to their quiz', VALUE_DEFAULT, true),
            'requestid' => new external_value(PARAM_ALPHANUM, 'Id of the request. A repetition adds nothing', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Creates the items.
     *
     * @param int $courseid The course.
     * @param string $blueprint The selected items as JSON.
     * @param string $source Where the blueprint came from.
     * @param bool $hidden Whether new items stay hidden.
     * @param bool $linkquestions Whether questions are added to their quiz.
     * @param string $requestid Id of the request, the same one when it is repeated.
     * @return array
     */
    public static function execute(
        int $courseid,
        string $blueprint,
        string $source,
        bool $hidden = true,
        bool $linkquestions = true,
        string $requestid = ''
    ): array {
        [
            'courseid' => $courseid,
            'blueprint' => $blueprint,
            'source' => $source,
            'hidden' => $hidden,
            'linkquestions' => $linkquestions,
            'requestid' => $requestid,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'blueprint' => $blueprint,
            'source' => $source,
            'hidden' => $hidden,
            'linkquestions' => $linkquestions,
            'requestid' => $requestid,
        ]);
        $course = self::require_course($courseid);
        if (!in_array($source, ['pattern', 'outline', 'import', 'library', 'course', 'ai'], true)) {
            throw new \invalid_parameter_exception('Unknown source');
        }
        $io = new blueprint_io();
        $scaffolder = new course_scaffolder($course, $hidden, $linkquestions);
        $result = $scaffolder->scaffold($io->decode($blueprint), $source, $requestid);
        $result['warnings'] = array_merge($io->get_warnings(), $result['warnings']);
        return $result;
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'logid' => new external_value(PARAM_INT, 'Id needed for undo'),
            'counts' => new external_single_structure([
                'sections' => new external_value(PARAM_INT, 'New sections'),
                'activities' => new external_value(PARAM_INT, 'New activities'),
                'rubrics' => new external_value(PARAM_INT, 'New rubrics'),
                'questions' => new external_value(PARAM_INT, 'New questions'),
            ]),
            'warnings' => new external_multiple_structure(new external_value(PARAM_RAW, 'Note as plain text')),
        ]);
    }
}
