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
 * Tests for creating and undoing course content.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

/**
 * Tests for creating and undoing course content.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 * @covers     \local_coursearchitect\builder\course_scaffolder
 * @covers     \local_coursearchitect\builder\activity_factory
 * @covers     \local_coursearchitect\builder\rubric_builder
 * @covers     \local_coursearchitect\builder\qbank_builder
 * @covers     \local_coursearchitect\builder\undo_manager
 * @covers     \local_coursearchitect\builder\operation_log
 * @covers     \local_coursearchitect\builder\course_lock
 * @covers     \local_coursearchitect\event\course_scaffolded
 * @covers     \local_coursearchitect\event\scaffold_undone
 */
final class course_scaffolder_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass An editing teacher. */
    private \stdClass $teacher;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('enablecompletion', 1);
        $this->course = $this->getDataGenerator()->create_course(['numsections' => 1, 'enablecompletion' => 1]);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($this->teacher);
    }

    /**
     * Returns a blueprint with every kind of item.
     *
     * @return array
     */
    private function blueprint(): array {
        $question = fn(string $name, string $bloom): array => [
            'type' => 'multichoice',
            'name' => $name,
            'text' => '<p>' . $name . '?</p>',
            'bloom' => $bloom,
            'feedback' => 'Because n<30',
            'answers' => [
                ['text' => 'a < b', 'correct' => true],
                ['text' => 'c', 'correct' => true],
                ['text' => 'd', 'correct' => false, 'feedback' => 'No'],
            ],
        ];
        return (new blueprint_io())->normalise(['sections' => [
            [
                'name' => 'Week 1: Cells',
                'summary' => '<p>Outcomes</p>',
                'activities' => [
                    ['type' => 'page', 'name' => 'Lesson', 'content' => '<h2>Start</h2>'],
                    ['type' => 'assign', 'name' => 'Report', 'grade' => 50, 'rubric' => patterns::starter_rubric()],
                    ['type' => 'forum', 'name' => 'Talk', 'completion' => 'manual'],
                    ['type' => 'quiz', 'name' => 'Check', 'questions' => [$question('Q1', 'Apply'), $question('Q2', '')]],
                    ['type' => 'questions', 'questions' => [
                        ['type' => 'shortanswer', 'text' => 'Power?', 'answers' => ['2*3', 'six']],
                    ]],
                ],
            ],
            ['name' => 'Week 2', 'activities' => []],
        ]]);
    }

    /**
     * Formats that show only activities with completion tracking never get one without it.
     */
    public function test_completion_formats(): void {
        $activity = (new blueprint_io())->normalise(['sections' => [['name' => 'A', 'activities' => [
            ['type' => 'page', 'name' => 'Lesson', 'content' => 'Text', 'completion' => 'none'],
        ]]]])['sections'][0]['activities'][0];
        $id = (int)(new activity_factory($this->course))->create($activity, 1, true)->coursemodule;
        $this->assertEquals(COMPLETION_TRACKING_NONE, get_fast_modinfo($this->course)->get_cm($id)->completion);

        // The format does not have to be installed for this.
        $course = clone $this->course;
        $course->format = 'pathway';
        $id = (int)(new activity_factory($course))->create($activity, 1, true)->coursemodule;
        $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, get_fast_modinfo($this->course)->get_cm($id)->completion);
    }

    /**
     * New sections disappear with an undo also in formats that offer no way to delete a section.
     */
    public function test_undo_in_format_without_deleting(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course(['format' => 'social', 'numsections' => 1, 'enablecompletion' => 1]);
        $this->getDataGenerator()->enrol_user($this->teacher->id, $course->id, 'editingteacher');
        if (!course_scaffolder::supports($course)) {
            // This format has sections since Moodle 5.0.
            $this->expectExceptionMessage(get_string('error_format', 'local_coursearchitect'));
            (new course_scaffolder($course))->scaffold($this->blueprint(), 'import');
        }
        $this->assertFalse(course_get_format($course)->can_delete_section(1));
        $before = $DB->count_records('course_sections', ['course' => $course->id]);
        $result = (new course_scaffolder($course))->scaffold($this->blueprint(), 'import');
        $this->assertSame($before + 2, $DB->count_records('course_sections', ['course' => $course->id]));
        $undone = (new undo_manager($course))->undo($result['logid']);
        $this->assertSame(2, $undone['sections']);
        $this->assertSame(0, $undone['kept']);
        $this->assertSame($before, $DB->count_records('course_sections', ['course' => $course->id]));
    }

    /**
     * Every kind of item is created and works together with grading, completion and the question bank.
     */
    public function test_scaffold(): void {
        global $DB;
        $sink = $this->redirectEvents();
        $result = (new course_scaffolder($this->course))->scaffold($this->blueprint(), 'import');
        $events = array_filter($sink->get_events(), fn($event): bool =>
            $event instanceof \local_coursearchitect\event\course_scaffolded);
        $sink->close();
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertSame((int)$this->course->id, (int)$event->courseid);
        $this->assertStringContainsString('4 activities', $event->get_description());
        $this->assertSame(['sections' => 2, 'activities' => 4, 'rubrics' => 1, 'questions' => 3], $result['counts']);
        $this->assertSame([], $result['warnings']);

        $modinfo = get_fast_modinfo($this->course);
        $section = $modinfo->get_section_info(2);
        $this->assertSame('Week 1: Cells', $section->name);
        $this->assertSame('<p>Outcomes</p>', $section->summary);
        $this->assertEquals(0, $section->visible);
        $this->assertCount(4, $modinfo->sections[2]);
        foreach ($modinfo->sections[2] as $cmid) {
            $this->assertEquals(0, $modinfo->get_cm($cmid)->visible);
        }

        $page = $this->module('page');
        $this->assertSame('<h2>Start</h2>', $DB->get_field('page', 'content', ['id' => $page->instance]));
        $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $page->completion);
        $this->assertEquals(COMPLETION_VIEW_REQUIRED, $page->completionview);
        $this->assertEquals(COMPLETION_TRACKING_MANUAL, $this->module('forum')->completion);

        $assign = $this->module('assign');
        $record = $DB->get_record('assign', ['id' => $assign->instance]);
        $this->assertEquals(50, $record->grade);
        $this->assertEquals(1, $record->completionsubmit);
        $controller = get_grading_manager($assign->context, 'mod_assign', 'submissions')->get_active_controller();
        $this->assertInstanceOf(\gradingform_rubric_controller::class, $controller);
        $this->assertTrue($controller->is_form_available());
        $definition = $controller->get_definition();
        $this->assertCount(4, $definition->rubric_criteria);
        $levels = array_column(reset($definition->rubric_criteria)['levels'], 'score');
        $this->assertEquals([0, 1, 2, 3], $levels);
    }

    /**
     * Questions are saved as drafts and block the quiz until a teacher has set them to ready.
     */
    public function test_questions(): void {
        global $DB;
        (new course_scaffolder($this->course))->scaffold($this->blueprint(), 'import');
        $category = $DB->get_record('question_categories', ['idnumber' => qbank_builder::IDNUMBER], '*', MUST_EXIST);
        $this->assertSame('Course Architect Drafts - Review Required', $category->name);
        $questions = $DB->get_records_sql(
            'SELECT q.*, v.status
               FROM {question} q
               JOIN {question_versions} v ON v.questionid = q.id
               JOIN {question_bank_entries} e ON e.id = v.questionbankentryid
              WHERE e.questioncategoryid = :id
           ORDER BY q.id',
            ['id' => $category->id]
        );
        $this->assertCount(3, $questions);
        $this->assertSame(['draft'], array_values(array_unique(array_column($questions, 'status'))));

        $first = \question_bank::load_question((int)reset($questions)->id);
        $this->assertInstanceOf(\qtype_multichoice_multi_question::class, $first);
        $answers = array_values($first->answers);
        $this->assertSame('a &lt; b', $answers[0]->answer);
        $this->assertEqualsWithDelta(0.5, (float)$answers[0]->fraction, 0.0001);
        $this->assertSame('Because n&lt;30', $first->generalfeedback);
        $this->assertSame(['Apply'], array_values(\core_tag_tag::get_item_tags_array('core_question', 'question', $first->id)));
        $short = \question_bank::load_question((int)end($questions)->id);
        $this->assertInstanceOf(\qtype_shortanswer_question::class, $short);
        $this->assertSame('2\*3', reset($short->answers)->answer);

        $quiz = $this->module('quiz');
        $settings = \mod_quiz\quiz_settings::create((int)$quiz->instance);
        $settings->preload_questions();
        $settings->load_questions();
        $this->assertCount(2, $settings->get_questions());
        $this->assertEquals(2, $DB->get_field('quiz', 'sumgrades', ['id' => $quiz->instance]));

        // A second scaffold uses the same category.
        (new course_scaffolder($this->course))->scaffold($this->blueprint(), 'import');
        $this->assertSame(1, $DB->count_records('question_categories', ['idnumber' => qbank_builder::IDNUMBER]));
    }

    /**
     * Visible items are visible, except for a quiz with drafts.
     */
    public function test_visible(): void {
        (new course_scaffolder($this->course, false))->scaffold($this->blueprint(), 'import');
        $this->assertEquals(1, get_fast_modinfo($this->course)->get_section_info(2)->visible);
        $this->assertEquals(1, $this->module('page')->visible);
        $this->assertEquals(0, $this->module('quiz')->visible);
    }

    /**
     * Without the link, the questions stay in the question bank only.
     */
    public function test_questions_not_linked(): void {
        global $DB;
        $result = (new course_scaffolder($this->course, false, false))->scaffold($this->blueprint(), 'import');
        $this->assertSame(3, $result['counts']['questions']);
        $this->assertSame(0, $DB->count_records('quiz_slots', ['quizid' => $this->module('quiz')->instance]));
        $this->assertEquals(1, $this->module('quiz')->visible);
    }

    /**
     * An existing section keeps its texts, and new activities are added to it.
     */
    public function test_existing_section(): void {
        global $DB;
        $section = $DB->get_record('course_sections', ['course' => $this->course->id, 'section' => 1]);
        $blueprint = $this->blueprint();
        $blueprint['sections'][0]['target'] = (int)$section->id;
        $blueprint['sections'] = [$blueprint['sections'][0]];
        course_update_section($this->course, $section, ['name' => 'Mine']);
        $result = (new course_scaffolder($this->course))->scaffold($blueprint, 'import');
        $this->assertSame(0, $result['counts']['sections']);
        $after = $DB->get_record('course_sections', ['id' => $section->id]);
        $this->assertSame('Mine', $after->name);
        $this->assertSame('<p>Outcomes</p>', $after->summary);
        $this->assertEquals(1, $after->visible);
        $this->assertEquals(0, $this->module('page')->visible);

        (new undo_manager($this->course))->undo($result['logid']);
        $after = $DB->get_record('course_sections', ['id' => $section->id]);
        $this->assertSame('Mine', $after->name);
        $this->assertSame('', $after->summary);
        $this->assertSame('', (string)$after->sequence);
    }

    /**
     * A section of another course is refused, and nothing is left behind.
     */
    public function test_rollback(): void {
        global $DB;
        $this->preventResetByRollback();
        $other = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $blueprint = $this->blueprint();
        $blueprint['sections'][1]['target'] = (int)$DB->get_field(
            'course_sections',
            'id',
            ['course' => $other->id, 'section' => 1]
        );
        $before = $DB->count_records('course_modules');
        try {
            (new course_scaffolder($this->course))->scaffold($blueprint, 'import');
            $this->fail('The section of another course was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_target', $e->errorcode);
        }
        $this->assertSame($before, $DB->count_records('course_modules'));
        $this->assertSame(2, $DB->count_records('course_sections', ['course' => $this->course->id]));
        $this->assertSame(0, $DB->count_records('question', []));
        $this->assertSame(0, $DB->count_records('local_coursearchitect_logs'));
        $this->assertCount(2, get_fast_modinfo($this->course)->get_section_info_all());
    }

    /**
     * The limit of sections of the site is respected. Moodle has none since version 5.1.
     */
    public function test_section_limit(): void {
        global $CFG;
        set_config('maxsections', 2, 'moodlecourse');
        if ((int)$CFG->branch < 501) {
            $this->expectException(\moodle_exception::class);
            $this->expectExceptionMessage(get_string('error_maxsections', 'local_coursearchitect', 2));
        }
        $result = (new course_scaffolder($this->course))->scaffold($this->blueprint(), 'import');
        $this->assertSame(2, $result['counts']['sections']);
    }

    /**
     * Items the teacher may not create are left out with a note.
     */
    public function test_missing_capabilities(): void {
        global $DB;
        $role = (int)$DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $context = \context_course::instance($this->course->id);
        foreach (['mod/forum:addinstance', 'moodle/question:add', 'moodle/grade:managegradingforms'] as $capability) {
            assign_capability($capability, CAP_PROHIBIT, $role, $context->id, true);
        }
        $result = (new course_scaffolder($this->course))->scaffold($this->blueprint(), 'import');
        $this->assertSame(['sections' => 2, 'activities' => 3, 'rubrics' => 0, 'questions' => 0], $result['counts']);
        $this->assertCount(3, $result['warnings']);
    }

    /**
     * A person who may not manage activities cannot create anything.
     */
    public function test_requires_manageactivities(): void {
        global $DB;
        $role = (int)$DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $context = \context_course::instance($this->course->id);
        assign_capability('moodle/course:manageactivities', CAP_PROHIBIT, $role, $context->id, true);
        $this->expectException(\required_capability_exception::class);
        (new course_scaffolder($this->course))->scaffold($this->blueprint(), 'import');
    }

    /**
     * Undo removes everything that was created, once.
     */
    public function test_undo(): void {
        global $DB;
        $logid = (new course_scaffolder($this->course))->scaffold($this->blueprint(), 'import')['logid'];
        $sink = $this->redirectEvents();
        $result = (new undo_manager($this->course))->undo($logid);
        $undone = array_filter($sink->get_events(), fn($event): bool =>
            $event instanceof \local_coursearchitect\event\scaffold_undone);
        $sink->close();
        $this->assertCount(1, $undone);
        $this->assertNotEmpty(reset($undone)->get_description());
        $this->assertSame(['activities' => 4, 'questions' => 3, 'sections' => 2, 'kept' => 0], $result);
        $this->assertCount(2, get_fast_modinfo($this->course)->get_section_info_all());
        $this->assertSame(0, $DB->count_records('question', []));
        $this->assertNull(operation_log::undoable((int)$this->course->id));
        $this->expectExceptionMessage(get_string('error_undo', 'local_coursearchitect'));
        (new undo_manager($this->course))->undo($logid);
    }

    /**
     * Undo keeps what was changed since.
     */
    public function test_undo_keeps_changes(): void {
        global $DB;
        $logid = (new course_scaffolder($this->course))->scaffold($this->blueprint(), 'import')['logid'];
        $DB->set_field('page', 'timemodified', time() + 60, ['id' => $this->module('page')->instance]);
        $assign = $this->module('assign');
        $area = $DB->get_field('grading_areas', 'id', ['contextid' => $assign->context->id]);
        $DB->set_field('grading_definitions', 'timemodified', time() + 60, ['areaid' => $area]);
        $section = $DB->get_record('course_sections', ['course' => $this->course->id, 'name' => 'Week 2']);
        course_update_section($this->course, $section, ['summary' => 'My own text']);
        // The page, the assignment, their section and the section with the new text stay.
        $this->assertSame(
            ['activities' => 2, 'questions' => 3, 'sections' => 0, 'kept' => 4],
            (new undo_manager($this->course))->undo($logid)
        );
        $this->module('page');
        $this->module('assign');
    }

    /**
     * Undo keeps activities to which a teacher has added something without editing their settings.
     */
    public function test_undo_keeps_additions(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $items = [];
        foreach (['Untouched', 'Own question', 'Random', 'Dates'] as $name) {
            $items[] = ['type' => 'quiz', 'name' => $name, 'questions' => [
                ['type' => 'shortanswer', 'text' => "Draft of $name", 'answers' => ['a']],
            ]];
        }
        foreach (['Report', 'Extension', 'Plain'] as $name) {
            $items[] = ['type' => 'assign', 'name' => $name];
        }
        $items[] = ['type' => 'page', 'name' => 'Restricted', 'content' => 'Text'];
        $blueprint = (new blueprint_io())->normalise(['sections' => [['name' => 'Week 1', 'activities' => $items]]]);
        $logid = (new course_scaffolder($this->course))->scaffold($blueprint, 'import')['logid'];

        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $quizzes = $DB->get_records_menu('quiz', [], '', 'name, id');
        $assigns = $DB->get_records_menu('assign', [], '', 'name, id');
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cm = get_coursemodule_from_instance('quiz', $quizzes['Own question']);
        $category = $generator->create_question_category(['contextid' => \context_module::instance($cm->id)->id]);
        $question = $generator->create_question('truefalse', null, ['category' => $category->id]);
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance]);
        $quiz->cmid = $cm->id;
        quiz_add_quiz_question($question->id, $quiz);
        $DB->delete_records('question_references', [
            'itemid' => $DB->get_field('quiz_slots', 'id', ['quizid' => $quizzes['Random']]), 'component' => 'mod_quiz',
        ]);
        $DB->insert_record('quiz_overrides', ['quiz' => $quizzes['Dates'], 'userid' => $student->id, 'timeclose' => 9]);
        $DB->insert_record('assign_overrides', ['assignid' => $assigns['Report'], 'userid' => $student->id, 'duedate' => 9]);
        $DB->insert_record('assign_user_flags', [
            'assignment' => $assigns['Extension'], 'userid' => $student->id, 'extensionduedate' => 9,
        ]);
        $page = $this->module('page');
        $DB->set_field('course_modules', 'availability', '{"op":"&","c":[],"showc":[]}', ['id' => $page->id]);

        (new undo_manager($this->course))->undo($logid);
        $names = array_merge($DB->get_fieldset('quiz', 'name', []), $DB->get_fieldset('assign', 'name', []));
        sort($names);
        $this->assertSame(['Dates', 'Extension', 'Own question', 'Random', 'Report'], $names);
        $this->assertTrue($DB->record_exists('page', ['name' => 'Restricted']));
    }

    /**
     * Undo keeps questions that another quiz uses.
     */
    public function test_undo_keeps_used_questions(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $logid = (new course_scaffolder($this->course))->scaffold($this->blueprint(), 'import')['logid'];
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);
        $this->assertNotFalse(quiz_add_quiz_question((int)$DB->get_field('question', 'id', ['name' => 'Q1']), $quiz));
        $result = (new undo_manager($this->course))->undo($logid);
        $this->assertSame(2, $result['questions']);
        $this->assertSame(1, $result['kept']);
        $this->assertTrue($DB->record_exists('question', ['name' => 'Q1']));
    }

    /**
     * Undo refuses as soon as a student has handed something in.
     */
    public function test_undo_refuses_student_work(): void {
        global $DB;
        $logid = (new course_scaffolder($this->course, false))->scaffold($this->blueprint(), 'import')['logid'];
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $assign = $this->module('assign');
        $DB->insert_record('assign_submission', (object)[
            'assignment' => $assign->instance,
            'userid' => $student->id,
            'timecreated' => time(),
            'timemodified' => time(),
            'status' => 'submitted',
            'latest' => 1,
        ]);
        try {
            (new undo_manager($this->course))->undo($logid);
            $this->fail('The work of a student was deleted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_undouserdata', $e->errorcode);
        }
        $this->module('page');
        $this->assertNotNull(operation_log::undoable((int)$this->course->id));
    }

    /**
     * Only the own last scaffold can be undone, and only for some hours.
     */
    public function test_undo_owner_and_time(): void {
        $clock = $this->mock_clock_with_frozen(time());
        $logid = (new course_scaffolder($this->course))->scaffold($this->blueprint(), 'import')['logid'];
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $this->assertNull(operation_log::undoable((int)$this->course->id));
        $this->setUser($this->teacher);
        $this->assertSame($logid, (int)operation_log::undoable((int)$this->course->id)->id);
        $clock->bump(25 * HOURSECS);
        $this->assertNull(operation_log::undoable((int)$this->course->id));
    }

    /**
     * The front page and formats without sections are not supported.
     */
    public function test_supports(): void {
        $this->assertTrue(course_scaffolder::supports($this->course));
        $this->assertFalse(course_scaffolder::supports(get_site()));
        $single = $this->getDataGenerator()->create_course(['format' => 'singleactivity']);
        $this->assertFalse(course_scaffolder::supports($single));
    }

    /**
     * Returns the only activity of a type.
     *
     * @param string $type The type.
     * @return \cm_info
     */
    private function module(string $type): \cm_info {
        $cms = get_fast_modinfo($this->course)->get_instances_of($type);
        $this->assertCount(1, $cms);
        return reset($cms);
    }
}
