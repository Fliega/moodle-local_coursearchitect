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
 * Web service functions used by the drawer.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_coursearchitect_prepare_blueprint' => [
        'classname' => \local_coursearchitect\external\prepare_blueprint::class,
        'description' => 'Turns a pattern, an outline, a JSON blueprint or a saved blueprint into a checked preview.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursearchitect:use, moodle/course:update',
    ],
    'local_coursearchitect_generate_draft' => [
        'classname' => \local_coursearchitect\external\generate_draft::class,
        'description' => 'Drafts an outline or one section from a syllabus with the AI subsystem.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursearchitect:use, local/coursearchitect:useai, moodle/course:update',
    ],
    'local_coursearchitect_scaffold_items' => [
        'classname' => \local_coursearchitect\external\scaffold_items::class,
        'description' => 'Creates the selected sections, activities, rubrics and questions in the course.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursearchitect:use, moodle/course:update, moodle/course:manageactivities',
    ],
    'local_coursearchitect_undo_scaffold' => [
        'classname' => \local_coursearchitect\external\undo_scaffold::class,
        'description' => 'Removes what the last scaffold of the user created.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursearchitect:use, moodle/course:update, moodle/course:manageactivities',
    ],
    'local_coursearchitect_run_audit' => [
        'classname' => \local_coursearchitect\external\run_audit::class,
        'description' => 'Checks accessibility, grading set-up and workload of a course.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursearchitect:audit',
    ],
    'local_coursearchitect_export_course' => [
        'classname' => \local_coursearchitect\external\export_course::class,
        'description' => 'Exports the structure of a course as a JSON blueprint without user data.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursearchitect:use, moodle/course:update',
    ],
    'local_coursearchitect_list_blueprints' => [
        'classname' => \local_coursearchitect\external\list_blueprints::class,
        'description' => 'Lists the own and the shared blueprints that can be used in a course.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/coursearchitect:use, moodle/course:update',
    ],
    'local_coursearchitect_save_blueprint' => [
        'classname' => \local_coursearchitect\external\save_blueprint::class,
        'description' => 'Saves a blueprint for the user, or shares it in the course category or on the site.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursearchitect:use, moodle/course:update',
    ],
    'local_coursearchitect_delete_blueprint' => [
        'classname' => \local_coursearchitect\external\delete_blueprint::class,
        'description' => 'Deletes a saved blueprint.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/coursearchitect:use, moodle/course:update',
    ],
];
