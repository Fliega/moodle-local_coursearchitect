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
 * Creation of rubrics.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/grade/grading/lib.php');

/**
 * Attaches rubrics to assignments through the advanced grading API.
 */
class rubric_builder {
    /**
     * Whether rubrics can be created in a context by the current user.
     *
     * @param \context $context The context of the assignment.
     * @return bool
     */
    public static function available(\context $context): bool {
        return \core_component::get_plugin_directory('gradingform', 'rubric') !== null
            && has_capability('moodle/grade:managegradingforms', $context);
    }

    /**
     * Creates the rubric of an assignment and makes it the active grading method.
     *
     * @param \context_module $context The context of the assignment.
     * @param array $rubric The checked rubric of a blueprint.
     */
    public static function create(\context_module $context, array $rubric): void {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/form/rubric/lib.php');
        $manager = get_grading_manager($context, 'mod_assign', 'submissions');
        $manager->set_active_method('rubric');
        $criteria = [];
        foreach ($rubric['criteria'] as $i => $criterion) {
            $levels = [];
            foreach ($criterion['levels'] as $j => $level) {
                $levels['NEWID' . $j] = [
                    // The controller reads scores in the number format of the user.
                    'score' => format_float($level['score'], 2, true, true),
                    'definition' => $level['definition'],
                ];
            }
            $criteria['NEWID' . $i] = [
                'sortorder' => $i + 1,
                'description' => $criterion['description'],
                'levels' => $levels,
            ];
        }
        $manager->get_controller('rubric')->update_definition((object)[
            'name' => $rubric['name'],
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => IGNORE_FILE_MERGE],
            'rubric' => ['criteria' => $criteria, 'options' => \gradingform_rubric_controller::get_default_options()],
            'status' => \gradingform_controller::DEFINITION_STATUS_READY,
        ]);
    }

    /**
     * Reads the rubrics of assignments.
     *
     * @param int[] $contextids Ids of the module contexts.
     * @return array[] Rubrics in blueprint form by context id.
     */
    public static function read(array $contextids): array {
        global $DB;
        if (!$contextids || !$DB->get_manager()->table_exists('gradingform_rubric_levels')) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED);
        $sql = "SELECT l.id, a.contextid, d.name, c.id AS criterionid, c.description, l.score, l.definition
                  FROM {grading_areas} a
                  JOIN {grading_definitions} d ON d.areaid = a.id AND d.method = a.activemethod
                  JOIN {gradingform_rubric_criteria} c ON c.definitionid = d.id
                  JOIN {gradingform_rubric_levels} l ON l.criterionid = c.id
                 WHERE a.contextid $insql AND a.component = :component AND a.areaname = :area AND a.activemethod = :method
              ORDER BY a.contextid, c.sortorder, c.id, l.score, l.id";
        $params += ['component' => 'mod_assign', 'area' => 'submissions', 'method' => 'rubric'];
        $rubrics = [];
        $rows = $DB->get_recordset_sql($sql, $params);
        foreach ($rows as $row) {
            $rubric = &$rubrics[(int)$row->contextid];
            $rubric['name'] = (string)$row->name;
            $rubric['criteria'][$row->criterionid]['description'] = (string)$row->description;
            $rubric['criteria'][$row->criterionid]['levels'][] = [
                'score' => (float)$row->score,
                'definition' => (string)$row->definition,
            ];
            unset($rubric);
        }
        $rows->close();
        return $rubrics;
    }
}
