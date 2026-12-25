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
 * Web service that requests a draft.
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
use core_external\external_value;
use local_coursearchitect\ai\availability;
use local_coursearchitect\ai\syllabus_parser;
use local_coursearchitect\builder\blueprint_io;

/**
 * Drafts the outline of a course or the content of one of its sections.
 */
class generate_draft extends external_api {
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
            'syllabus' => new external_value(PARAM_RAW, 'Syllabus, notes or learning objectives'),
            'artefacts' => new external_multiple_structure(
                new external_value(PARAM_ALPHA, 'page, assign, forum, quiz or questions'),
                'What to create in each section'
            ),
            'questions' => new external_value(PARAM_INT, 'Number of questions per section', VALUE_DEFAULT, 5),
            'section' => new external_value(
                PARAM_RAW,
                'Section of the outline as JSON, empty to draft the outline',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Requests the draft.
     *
     * @param int $courseid The course.
     * @param string $syllabus The syllabus.
     * @param string[] $artefacts What to create.
     * @param int $questions Number of questions per section.
     * @param string $section Section of the outline as JSON.
     * @return array
     */
    public static function execute(
        int $courseid,
        string $syllabus,
        array $artefacts,
        int $questions = 5,
        string $section = ''
    ): array {
        [
            'courseid' => $courseid,
            'syllabus' => $syllabus,
            'artefacts' => $artefacts,
            'questions' => $questions,
            'section' => $section,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'syllabus' => $syllabus,
            'artefacts' => $artefacts,
            'questions' => $questions,
            'section' => $section,
        ]);
        $course = self::require_course($courseid, 'local/coursearchitect:useai');
        if (availability::status(\context_course::instance($course->id)) !== availability::AVAILABLE) {
            throw new \moodle_exception('error_aiunavailable', 'local_coursearchitect');
        }
        if (!availability::policy_accepted()) {
            throw new \moodle_exception('error_aipolicy', 'local_coursearchitect');
        }
        $limit = (int)get_config('local_coursearchitect', 'syllabuslimit');
        $syllabus = blueprint_io::plain($syllabus, PHP_INT_MAX >> 8);
        if ($syllabus === '') {
            throw new \moodle_exception('error_nosyllabus', 'local_coursearchitect');
        }
        if ($limit > 0 && \core_text::strlen($syllabus) > $limit) {
            throw new \moodle_exception('error_textlength', 'local_coursearchitect', '', $limit);
        }

        $parser = new syllabus_parser($course);
        if ($section === '') {
            $blueprint = $parser->outline($syllabus, $artefacts);
        } else {
            $outline = (new blueprint_io())->decode('{"sections":[' . $section . ']}');
            $blueprint = $parser->section($syllabus, $artefacts, $outline['sections'][0], $questions);
        }
        return self::blueprint_result($course, $blueprint, $parser->get_warnings(), $section === '');
    }
}
