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
 * Undo of the last scaffold.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

use local_coursearchitect\event\scaffold_undone;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/questionlib.php');

/**
 * Removes the items of a scaffold, but never work of learners or of other teachers.
 */
class undo_manager {
    /** @var string[] Queries that find work of learners, by activity type. */
    private const USERDATA = [
        'assign' => "SELECT 1 FROM {assign_submission} WHERE assignment = :id AND status <> 'new'
                      UNION SELECT 1 FROM {assign_grades} WHERE assignment = :id2",
        'quiz' => 'SELECT 1 FROM {quiz_attempts} WHERE quiz = :id AND preview = 0 AND quiz = :id2',
        'forum' => 'SELECT 1 FROM {forum_discussions} WHERE forum = :id AND forum = :id2',
    ];

    /** @var string[] Queries that find settings a teacher has added, by activity type. They do not touch the time of a change. */
    private const ADDITIONS = [
        'assign' => 'SELECT 1 FROM {assign_overrides} WHERE assignid = :id
                      UNION SELECT 1 FROM {assign_user_flags} WHERE assignment = :id2 AND extensionduedate > 0',
        'quiz' => 'SELECT 1 FROM {quiz_overrides} WHERE quiz = :id AND quiz = :id2',
    ];

    /** @var \context_course The context of the course. */
    private readonly \context_course $context;

    /**
     * Prepares the undo.
     *
     * @param \stdClass $course The course.
     */
    public function __construct(
        /** @var \stdClass The course. */
        private readonly \stdClass $course
    ) {
        $this->context = \context_course::instance($course->id);
    }

    /**
     * Undoes the last scaffold of the current user.
     *
     * @param int $logid The entry the user has seen. It must still be the last one.
     * @return int[] Numbers of removed sections, activities and questions, and of items that were kept.
     */
    public function undo(int $logid): array {
        require_capability('moodle/course:update', $this->context);
        require_capability('moodle/course:manageactivities', $this->context);
        return course_lock::run('course' . $this->course->id, function () use ($logid): array {
            global $DB;
            $log = operation_log::undoable((int)$this->course->id);
            if (!$log || (int)$log->id !== $logid) {
                throw new \moodle_exception('error_undo', 'local_coursearchitect');
            }
            $summary = json_decode((string)$log->summaryjson, true) ?: [];
            $modules = $this->modules($summary['cmids'] ?? []);
            $unchanged = array_filter(
                $modules,
                fn(\stdClass $module): bool => !$this->changed($module, (int)$log->timecreated)
                    && !$this->extended($module, $summary['questionids'] ?? [])
            );
            $this->refuse_with_userdata($unchanged);
            \core_php_time_limit::raise(600);

            // Marked first: a second attempt must not start over with half of the items gone.
            $DB->set_field(
                'local_coursearchitect_logs',
                'timeundone',
                \core\di::get(\core\clock::class)->time(),
                ['id' => $log->id]
            );
            $kept = count($modules) - count($unchanged);
            $result = ['activities' => 0, 'questions' => 0, 'sections' => 0, 'kept' => $kept];
            foreach ($unchanged as $cm) {
                $this->delete_module((int)$cm->id);
                $result['activities']++;
            }
            $this->remove_questions($summary['questionids'] ?? [], $result);
            $this->restore_sections($summary['sections'] ?? [], $result);
            rebuild_course_cache((int)$this->course->id, true);
            scaffold_undone::create([
                'context' => $this->context,
                'objectid' => $log->id,
                'other' => $result,
            ])->trigger();
            return $result;
        });
    }

    /**
     * Returns the activities of the scaffold that still exist in this course.
     *
     * @param int[] $cmids Ids of course modules.
     * @return \stdClass[]
     */
    private function modules(array $cmids): array {
        global $DB;
        if (!$cmids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED);
        $modules = $DB->get_records_sql(
            "SELECT cm.id, cm.instance, m.name AS modname
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module
              WHERE cm.id $insql AND cm.course = :courseid AND cm.deletioninprogress = 0
           ORDER BY cm.id",
            $params + ['courseid' => $this->course->id]
        );
        foreach ($modules as $module) {
            require_capability('moodle/course:manageactivities', \context_module::instance($module->id));
        }
        return $modules;
    }

    /**
     * Deletes an activity.
     *
     * @param int $cmid The course module.
     */
    private function delete_module(int $cmid): void {
        $actions = \core_courseformat\formatactions::cm((int)$this->course->id);
        if (method_exists($actions, 'delete')) {
            $actions->delete($cmid);
        } else {
            // Moodle before 5.2.
            course_delete_module($cmid);
        }
    }

    /**
     * Whether somebody has edited an activity or its rubric since it was created.
     *
     * @param \stdClass $module The activity.
     * @param int $time The time of the scaffold.
     * @return bool
     */
    private function changed(\stdClass $module, int $time): bool {
        global $DB;
        if ((int)$DB->get_field($module->modname, 'timemodified', ['id' => $module->instance]) > $time) {
            return true;
        }
        return $DB->record_exists_sql(
            'SELECT 1
               FROM {grading_definitions} d
               JOIN {grading_areas} a ON a.id = d.areaid
              WHERE a.contextid = :contextid AND d.timemodified > :time',
            ['contextid' => \context_module::instance($module->id)->id, 'time' => $time]
        );
    }

    /**
     * Whether a teacher has added own questions, overrides, extensions or restrictions to an activity.
     *
     * @param \stdClass $module The activity.
     * @param int[] $questionids The questions of the scaffold.
     * @return bool
     */
    private function extended(\stdClass $module, array $questionids): bool {
        global $DB;
        if ((string)$DB->get_field('course_modules', 'availability', ['id' => $module->id]) !== '') {
            return true;
        }
        $sql = self::ADDITIONS[$module->modname] ?? null;
        if ($sql && $DB->record_exists_sql($sql, ['id' => $module->instance, 'id2' => $module->instance])) {
            return true;
        }
        if ($module->modname !== 'quiz') {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal($questionids, SQL_PARAMS_QM, 'param', true, 0);
        $entries = $DB->get_fieldset_select('question_versions', 'questionbankentryid', "questionid $insql", $params);
        $slots = $DB->get_records_sql_menu(
            "SELECT s.id, r.questionbankentryid
               FROM {quiz_slots} s
          LEFT JOIN {question_references} r ON r.itemid = s.id AND r.component = 'mod_quiz' AND r.questionarea = 'slot'
              WHERE s.quizid = :quizid",
            ['quizid' => $module->instance]
        );
        // A slot without a reference draws a random question.
        return (bool)array_diff(array_map('intval', $slots), array_map('intval', $entries));
    }

    /**
     * Stops if learners have already worked with one of the activities.
     *
     * @param \stdClass[] $modules The activities.
     */
    private function refuse_with_userdata(array $modules): void {
        global $DB;
        foreach ($modules as $module) {
            $sql = self::USERDATA[$module->modname] ?? null;
            if ($sql && $DB->record_exists_sql($sql, ['id' => $module->instance, 'id2' => $module->instance])) {
                throw new \moodle_exception(
                    'error_undouserdata',
                    'local_coursearchitect',
                    '',
                    format_string($DB->get_field($module->modname, 'name', ['id' => $module->instance]))
                );
            }
        }
    }

    /**
     * Deletes the questions that are not used elsewhere and were not edited since.
     *
     * @param int[] $ids Ids of questions.
     * @param int[] $result The numbers so far.
     */
    private function remove_questions(array $ids, array &$result): void {
        global $DB;
        foreach ($ids as $id) {
            $entry = $DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $id]);
            if (!$entry) {
                continue;
            }
            $edited = $DB->count_records('question_versions', ['questionbankentryid' => $entry]) > 1;
            // Moodle does not count drafts as used, even when a quiz refers to them.
            $used = $DB->record_exists('question_references', ['questionbankentryid' => $entry]);
            if ($edited || $used || questions_in_use([$id]) || !question_has_capability_on($id, 'edit')) {
                $result['kept']++;
                continue;
            }
            question_delete_question($id);
            $result['questions']++;
        }
    }

    /**
     * Deletes new sections that are empty again and clears the texts that were filled into existing ones.
     *
     * @param array[] $sections The sections of the log entry.
     * @param int[] $result The numbers so far.
     */
    private function restore_sections(array $sections, array &$result): void {
        global $DB;
        foreach (array_reverse($sections) as $entry) {
            $section = $DB->get_record('course_sections', ['id' => $entry['id'], 'course' => $this->course->id]);
            if (!$section) {
                continue;
            }
            if (!$entry['new']) {
                $this->clear_fields($section, $entry['set'] ?? []);
            } else {
                $result[$this->delete_section($section, $entry['set'] ?? []) ? 'sections' : 'kept']++;
            }
        }
    }

    /**
     * Deletes a section if it has no activities and still has the texts from the scaffold.
     *
     * @param \stdClass $section The section.
     * @param string[] $set Hashes of the texts by field.
     * @return bool Whether it is gone.
     */
    private function delete_section(\stdClass $section, array $set): bool {
        foreach (['name', 'summary'] as $field) {
            if (isset($set[$field]) && $set[$field] !== sha1((string)$section->$field)) {
                return false;
            }
        }
        // Many formats offer no way to delete a section. An empty one that was just added may go in every format.
        $context = \context_course::instance($this->course->id);
        if (
            !(int)$section->section || trim((string)$section->sequence) !== ''
            || !has_all_capabilities(['moodle/course:movesections', 'moodle/course:update'], $context)
        ) {
            return false;
        }
        // Moodle looks for activities in the cached structure, which can still name the ones that were just deleted.
        rebuild_course_cache((int)$this->course->id, true);
        return (bool)course_delete_section($this->course, (int)$section->section, true);
    }

    /**
     * Clears the fields of a section that still have the text from the scaffold.
     *
     * @param \stdClass $section The section.
     * @param string[] $set Hashes of the texts by field.
     */
    private function clear_fields(\stdClass $section, array $set): void {
        $fields = [];
        foreach (['name' => null, 'summary' => ''] as $field => $empty) {
            if (isset($set[$field]) && $set[$field] === sha1((string)$section->$field)) {
                $fields[$field] = $empty;
            }
        }
        if ($fields) {
            course_update_section($this->course, $section, $fields);
        }
    }
}
