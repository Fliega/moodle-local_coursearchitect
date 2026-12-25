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
 * Creation of question bank items.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

use core_question\category_manager;
use core_question\local\bank\question_bank_helper;
use core_question\local\bank\question_version_status;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/engine/bank.php');

/**
 * Saves questions as drafts in a question category of their own.
 *
 * A quiz with a draft question cannot be started. This keeps questions nobody has read yet out of exams, also when they
 * are already linked to a quiz.
 */
class qbank_builder {
    /** @var string Marks the category, so that it is found again after it was renamed. */
    public const IDNUMBER = 'local_coursearchitect_drafts';

    /** @var string[] Share of the mark for each of several right answers, as stored by Moodle. */
    private const FRACTIONS = [1 => '1.0', 2 => '0.5', 3 => '0.3333333', 4 => '0.25', 5 => '0.2'];

    /** @var \stdClass|null The category. */
    private ?\stdClass $category = null;

    /**
     * Prepares the builder.
     *
     * @param \stdClass $course The course.
     */
    public function __construct(
        /** @var \stdClass The course. */
        private readonly \stdClass $course
    ) {
    }

    /**
     * Whether the current user may add questions in the course.
     *
     * @return bool
     */
    public function available(): bool {
        return has_all_capabilities(
            ['moodle/question:add', 'moodle/question:managecategory'],
            \context_course::instance($this->course->id)
        );
    }

    /**
     * Saves a question as a draft.
     *
     * @param array $question The checked question of a blueprint.
     * @return int The id of the question.
     */
    public function create(array $question): int {
        $category = $this->category();
        $context = \context::instance_by_id($category->contextid);
        $form = (object)[
            'category' => $category->id . ',' . $category->contextid,
            'name' => $question['name'],
            'questiontext' => ['text' => $question['text'], 'format' => FORMAT_HTML],
            'generalfeedback' => self::escaped($question['feedback']),
            'defaultmark' => 1,
            'penalty' => 0.3333333,
            'status' => question_version_status::QUESTION_STATUS_DRAFT,
            'hint' => [],
        ];
        $type = $question['type'] === 'multichoice' ? $this->multichoice($question) : $this->shortanswer($question);
        foreach ($type as $name => $value) {
            $form->$name = $value;
        }
        $saved = \question_bank::get_qtype($question['type'])->save_question(
            (object)['qtype' => $question['type'], 'category' => $category->id],
            $form
        );
        if ($question['bloom'] !== '' && \core_tag_tag::is_enabled('core_question', 'question')) {
            \core_tag_tag::set_item_tags('core_question', 'question', $saved->id, $context, [$question['bloom']]);
        }
        return (int)$saved->id;
    }

    /**
     * Returns the category for drafts and creates it if needed.
     *
     * @return \stdClass
     */
    public function category(): \stdClass {
        global $DB;
        if ($this->category) {
            return $this->category;
        }
        $context = $this->bank_context();
        $conditions = ['contextid' => $context->id, 'idnumber' => self::IDNUMBER];
        $category = $DB->get_record('question_categories', $conditions);
        if (!$category) {
            $top = question_get_top_category($context->id, true);
            $id = (new category_manager())->add_category(
                $top->id . ',' . $context->id,
                get_string('draftcategory', 'local_coursearchitect'),
                get_string('draftcategory_info', 'local_coursearchitect'),
                (string)FORMAT_HTML,
                self::IDNUMBER
            );
            $category = $DB->get_record('question_categories', ['id' => $id], '*', MUST_EXIST);
        }
        require_capability('moodle/question:add', $context);
        return $this->category = $category;
    }

    /**
     * Returns the context that holds the questions of the course.
     *
     * Up to Moodle 4.5 this is the course. Since 5.0 questions live in question bank activities, and the default bank of
     * the course is used.
     *
     * @return \context
     */
    private function bank_context(): \context {
        if (
            class_exists(question_bank_helper::class)
            && method_exists(question_bank_helper::class, 'get_default_open_instance_system_type')
        ) {
            return question_bank_helper::get_default_open_instance_system_type($this->course, true)->context;
        }
        return \context_course::instance($this->course->id);
    }

    /**
     * Returns the fields of a multiple choice question.
     *
     * @param array $question The question.
     * @return array
     */
    private function multichoice(array $question): array {
        $right = count(array_filter(array_column($question['answers'], 'correct')));
        $fields = [
            'single' => $right === 1 ? '1' : '0',
            'shuffleanswers' => '1',
            'answernumbering' => get_config('qtype_multichoice', 'answernumbering') ?: 'abc',
            'showstandardinstruction' => 0,
            'shownumcorrect' => 1,
        ];
        foreach (['correct', 'partiallycorrect', 'incorrect'] as $result) {
            $fields[$result . 'feedback'] = [
                'text' => get_string($result . 'feedbackdefault', 'question'),
                'format' => FORMAT_HTML,
            ];
        }
        foreach ($question['answers'] as $answer) {
            $fields['answer'][] = self::escaped($answer['text']);
            $fields['fraction'][] = $answer['correct'] ? self::FRACTIONS[$right] : '0.0';
            $fields['feedback'][] = self::escaped($answer['feedback']);
        }
        return $fields;
    }

    /**
     * Returns the fields of a short answer question.
     *
     * @param array $question The question.
     * @return array
     */
    private function shortanswer(array $question): array {
        $fields = ['usecase' => 0];
        foreach ($question['answers'] as $answer) {
            // An asterisk is a wildcard in this question type and would accept any answer.
            $fields['answer'][] = str_replace('*', '\*', $answer['text']);
            $fields['fraction'][] = '1.0';
            $fields['feedback'][] = self::escaped($answer['feedback']);
        }
        return $fields;
    }

    /**
     * Turns plain text into an editor field.
     *
     * @param string $text The text.
     * @return array
     */
    private static function escaped(string $text): array {
        return ['text' => nl2br(s($text), false), 'format' => FORMAT_HTML];
    }
}
