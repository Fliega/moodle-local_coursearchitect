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
 * Web service that prepares a preview.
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
use local_coursearchitect\builder\library;
use local_coursearchitect\builder\outline_parser;
use local_coursearchitect\builder\patterns;

/**
 * Turns a pattern, an outline, a JSON text or a saved blueprint into a checked blueprint.
 */
class prepare_blueprint extends external_api {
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
            'source' => new external_value(PARAM_ALPHA, 'pattern, outline, import or library'),
            'value' => new external_value(PARAM_RAW, 'Name of the pattern, outline text, JSON text or id of the blueprint'),
            'weeks' => new external_value(PARAM_INT, 'Number of sections of a pattern', VALUE_DEFAULT, 0),
            'topics' => new external_value(PARAM_RAW, 'Topics of a pattern, one per line', VALUE_DEFAULT, ''),
            'rubric' => new external_value(PARAM_BOOL, 'Whether assignments get the starter rubric', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Prepares the blueprint.
     *
     * @param int $courseid The course.
     * @param string $source The kind of source.
     * @param string $value The source.
     * @param int $weeks Number of sections of a pattern.
     * @param string $topics Topics of a pattern.
     * @param bool $rubric Whether assignments get the starter rubric.
     * @return array
     */
    public static function execute(
        int $courseid,
        string $source,
        string $value,
        int $weeks = 0,
        string $topics = '',
        bool $rubric = false
    ): array {
        [
            'courseid' => $courseid,
            'source' => $source,
            'value' => $value,
            'weeks' => $weeks,
            'topics' => $topics,
            'rubric' => $rubric,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'source' => $source,
            'value' => $value,
            'weeks' => $weeks,
            'topics' => $topics,
            'rubric' => $rubric,
        ]);
        $course = self::require_course($courseid);

        $io = new blueprint_io();
        $blueprint = match ($source) {
            'pattern' => $io->normalise(patterns::create(
                $value,
                $weeks,
                preg_split('/\R/u', blueprint_io::plain($topics, 20000)),
                $rubric
            )),
            'outline' => $io->normalise((new outline_parser($rubric))->parse($value)),
            'import' => $io->decode($value),
            'library' => $io->decode((new library($course))->load((int)$value)),
            default => throw new \invalid_parameter_exception('Unknown source'),
        };
        return self::blueprint_result($course, $blueprint, $io->get_warnings());
    }
}
