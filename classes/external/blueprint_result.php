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
 * Result shared by the web services that return a blueprint.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\external;

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_coursearchitect\builder\blueprint_io;
use local_coursearchitect\builder\section_targets;

/**
 * Returns a blueprint with the sections of the course it can fill.
 */
trait blueprint_result {
    /**
     * Creates the result.
     *
     * @param \stdClass $course The course.
     * @param array $blueprint The checked blueprint.
     * @param string[] $warnings Notes for the user.
     * @param bool $suggest Whether sections of the course are suggested.
     * @return array
     */
    protected static function blueprint_result(
        \stdClass $course,
        array $blueprint,
        array $warnings,
        bool $suggest = true
    ): array {
        $targets = new section_targets($course);
        return [
            'blueprint' => blueprint_io::encode($suggest ? $targets->suggest($blueprint) : $blueprint),
            'targets' => $targets->options(),
            'warnings' => $warnings,
        ];
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'blueprint' => new external_value(PARAM_RAW, 'The checked blueprint as JSON'),
            'targets' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Id of the course section'),
                'name' => new external_value(PARAM_RAW, 'Name of the course section as plain text'),
            ]), 'Sections of the course that can be filled'),
            'warnings' => new external_multiple_structure(new external_value(PARAM_RAW, 'Note as plain text')),
        ]);
    }
}
