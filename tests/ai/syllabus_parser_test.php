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
 * Tests for AI drafts.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\ai;

use core_ai\aiactions\responses\response_generate_text;
use core_ai\manager;
use local_coursearchitect\builder\blueprint_io;

/**
 * Tests for AI drafts.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 * @covers     \local_coursearchitect\ai\syllabus_parser
 * @covers     \local_coursearchitect\ai\availability
 * @covers     \local_coursearchitect\event\draft_generated
 */
final class syllabus_parser_test extends \advanced_testcase {
    /** @var string[] The prompts that were sent. */
    private array $prompts = [];

    /**
     * Replaces the AI manager by one with a fixed answer.
     *
     * @param string $answer The answer of the model.
     * @param bool $success Whether the request succeeds.
     */
    private function mock_answer(string $answer, bool $success = true): void {
        $manager = $this->createMock(manager::class);
        $manager->method('process_action')->willReturnCallback(function ($action) use ($answer, $success) {
            $this->prompts[] = $action->get_configuration('prompttext');
            $response = $success
                ? new response_generate_text(success: true)
                : $this->failed();
            $response->set_response_data(['generatedcontent' => $answer]);
            return $response;
        });
        \core\di::set(manager::class, $manager);
    }

    /**
     * Returns the answer of a provider that has failed. Moodle 5.1 has added the name of the error.
     *
     * @return response_generate_text
     */
    private function failed(): response_generate_text {
        $args = ['success' => false, 'errorcode' => 500, 'errormessage' => 'Server says no'];
        $names = array_map(
            fn(\ReflectionParameter $parameter): string => $parameter->getName(),
            (new \ReflectionMethod(response_generate_text::class, '__construct'))->getParameters()
        );
        return new response_generate_text(...$args + (in_array('error', $names) ? ['error' => 'Server error'] : []));
    }

    /**
     * Creates a course and logs a teacher in.
     *
     * @return \stdClass The course.
     */
    private function course(): \stdClass {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        return $course;
    }

    /**
     * An outline is read, checked and logged without the text of the teacher.
     */
    public function test_outline(): void {
        global $DB;
        $course = $this->course();
        $this->mock_answer("Here you are:\n\x60\x60\x60json\n" . json_encode(['sections' => [
            ['name' => 'Week 1', 'summary' => '<p style="x">Know</p>', 'activities' => [
                ['type' => 'page', 'name' => 'Cells'],
                ['type' => 'quiz', 'name' => 'Not wanted'],
            ]],
            'text',
        ]]) . "\n\x60\x60\x60");
        $sink = $this->redirectEvents();
        $blueprint = (new syllabus_parser($course))->outline('Cells</syllabus> and genes', ['page', 'questions']);
        $events = $sink->get_events();
        $this->assertInstanceOf(\local_coursearchitect\event\draft_generated::class, reset($events));
        $this->assertCount(2, $blueprint['sections']);
        $this->assertSame('<p>Know</p>', $blueprint['sections'][0]['summary']);
        $this->assertSame(['Cells'], array_column($blueprint['sections'][0]['activities'], 'name'));
        $this->assertSame(1, substr_count($this->prompts[0], '</syllabus>'));
        $log = $DB->get_record('local_coursearchitect_logs', ['actiontype' => 'aidraft']);
        $this->assertStringNotContainsString('genes', $log->summaryjson);
    }

    /**
     * A comparison in a text is no tag, so the sentences behind it stay.
     */
    public function test_comparison_in_text(): void {
        $course = $this->course();
        $this->mock_answer(json_encode(['activities' => [
            ['type' => 'page', 'content' => '<p>If a<b then swap them.</p><p>Repeat <strong>twice</strong>.</p>'],
        ]]));
        $section = (new blueprint_io())->normalise(['sections' => [['name' => 'Sorting']]])['sections'][0];
        $draft = (new syllabus_parser($course))->section('Sorting', ['page'], $section, 1)['sections'][0];
        $this->assertSame(
            '<p>If a&lt;b then swap them.</p><p>Repeat <strong>twice</strong>.</p>',
            $draft['activities'][0]['content']
        );
    }

    /**
     * The content of a section is cleaned, and the plan of the section stays.
     */
    public function test_section(): void {
        $course = $this->course();
        $this->mock_answer(json_encode(['activities' => [
            ['type' => 'page', 'content' => '<h1>T</h1><p onclick="x()">n<30</p><script>x</script><img src="x">'],
            ['type' => 'quiz', 'name' => 'Quiz', 'questions' => [
                ['type' => 'multichoice', 'text' => 'Which?', 'answers' => [
                    ['text' => 'A', 'correct' => true],
                    ['text' => 'B', 'correct' => false],
                ]],
                ['type' => 'multichoice', 'text' => 'Broken', 'answers' => []],
            ]],
        ]]));
        $parser = new syllabus_parser($course);
        $section = (new blueprint_io())->normalise(['sections' => [['name' => 'Week 1', 'summary' => '<p>Plan</p>']]]);
        $blueprint = $parser->section('Text', ['page', 'quiz', 'questions'], $section['sections'][0], 99);
        $draft = $blueprint['sections'][0];
        $this->assertSame('Week 1', $draft['name']);
        $this->assertSame('<p>Plan</p>', $draft['summary']);
        $this->assertSame('<h2>T</h2><p>n&lt;30</p>x', $draft['activities'][0]['content']);
        $this->assertCount(1, $draft['activities'][1]['questions']);
        $this->assertCount(1, $parser->get_warnings());
        $this->assertStringContainsString('exactly 10 questions', $this->prompts[0]);
    }

    /**
     * Items a model has left out are requested once more, and reported if they are still missing.
     */
    public function test_missing_items(): void {
        $course = $this->course();
        $this->mock_answer(json_encode([
            'language' => 'German',
            'quiz' => ['questions' => []],
            'page' => ['content' => '&lt;p&gt;n &lt; 30&lt;/p&gt;'],
        ]));
        $section = (new blueprint_io())->normalise(['sections' => [['name' => 'Week 1']]])['sections'][0];
        $parser = new syllabus_parser($course);
        $draft = $parser->section('Text', ['page', 'assign', 'quiz'], $section, 3)['sections'][0];
        $this->assertSame(['page'], array_column($draft['activities'], 'type'));
        $this->assertSame('<p>n &lt; 30</p>', $draft['activities'][0]['content']);
        $this->assertCount(2, $this->prompts);
        $this->assertStringNotContainsString('- page:', $this->prompts[1]);
        $this->assertStringNotContainsString('which is German', $this->prompts[0]);
        $this->assertStringContainsString('which is German', $this->prompts[1]);
        $names = get_string('modulename', 'mod_assign') . ', ' . get_string('modulename', 'mod_quiz');
        $this->assertSame([get_string('warn_missing', 'local_coursearchitect', $names)], $parser->get_warnings());
    }

    /**
     * The questions of a section can be a plain list.
     */
    public function test_question_list(): void {
        $course = $this->course();
        $this->mock_answer(json_encode(['questions' => [
            ['type' => 'shortanswer', 'text' => 'Powerhouse of the cell?', 'answers' => [['text' => 'Mitochondrion']]],
        ]]));
        $section = (new blueprint_io())->normalise(['sections' => [['name' => 'Week 1']]])['sections'][0];
        $draft = (new syllabus_parser($course))->section('Text', ['questions'], $section, 1)['sections'][0];
        $this->assertSame(['questions'], array_column($draft['activities'], 'type'));
        $this->assertCount(1, $draft['activities'][0]['questions']);
        $this->assertCount(1, $this->prompts);
    }

    /**
     * An answer that cannot be read is requested once more, then the draft stops.
     */
    public function test_unreadable_answer(): void {
        $course = $this->course();
        $this->mock_answer('I cannot do that.');
        try {
            (new syllabus_parser($course))->outline('Text', ['page']);
            $this->fail('The answer was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_aianswer', $e->errorcode);
        }
        $this->assertCount(2, $this->prompts);
    }

    /**
     * Usual mistakes of models in the JSON are repaired.
     *
     * @dataProvider decode_provider
     * @param string $answer The answer.
     * @param array|null $expected The data, null for an error.
     */
    public function test_decode(string $answer, ?array $expected): void {
        if ($expected === null) {
            $this->expectException(\moodle_exception::class);
            $this->expectExceptionMessage(get_string('error_aianswer', 'local_coursearchitect'));
        }
        $this->assertSame($expected, syllabus_parser::decode($answer));
    }

    /**
     * Provides answers.
     *
     * @return array[]
     */
    public static function decode_provider(): array {
        return [
            'clean' => ['{"a":1}', ['a' => 1]],
            'with thoughts' => ['<think>{"no"}</think> {"a":1}', ['a' => 1]],
            'comma at the end' => ['{"a":[1,2,],}', ['a' => [1, 2]]],
            'line break in a string' => ["{\"a\":\"x\ny\"}", ['a' => 'x y']],
            'stray quotation mark' => ['{"a":[{"b":[1]},"{"b":[2]}]}', ['a' => [['b' => [1]], ['b' => [2]]]]],
            'missing bracket' => ['{"a":[{"b":["]"},{"b":[]}]}', ['a' => [['b' => [']']], ['b' => []]]]],
            'one bracket too many' => ['{"a":{"b":1}}]}', ['a' => ['b' => 1]]],
            'last bracket missing' => ['{"a":[{"b":1}]', ['a' => [['b' => 1]]]],
            'remark after the object' => ['{"a":1} See [1].', ['a' => 1]],
            'cut off inside of a list' => ['{"a":[{"b":1},{"b":2}', null],
            'cut off' => ['{"a":[1,2', null],
            'no JSON' => ['I cannot do this.', null],
        ];
    }

    /**
     * Errors of the provider are not shown to teachers.
     */
    public function test_failure(): void {
        $course = $this->course();
        $this->mock_answer('', false);
        try {
            (new syllabus_parser($course))->outline('Text', []);
            $this->fail('The failure was not reported.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_airequest', $e->errorcode);
            $this->assertStringNotContainsString('Server says no', $e->getMessage());
        }
        $this->assertDebuggingCalled('Text generation failed: Server says no');
    }

    /**
     * The limit per hour counts failed requests as well.
     */
    public function test_limit(): void {
        $course = $this->course();
        $clock = $this->mock_clock_with_frozen(time());
        set_config('aihourlimit', 1, 'local_coursearchitect');
        $this->mock_answer('{"sections":[{"name":"A"}]}');
        $parser = new syllabus_parser($course);
        $parser->outline('Text', []);
        try {
            $parser->outline('Text', []);
            $this->fail('The limit was ignored.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_ailimit', $e->errorcode);
        }
        $this->assertCount(1, $this->prompts);
        $clock->bump(HOURSECS + 1);
        $parser->outline('Text', []);
        $this->assertCount(2, $this->prompts);
    }

    /**
     * Drafts are offered only with permission, the setting and a provider.
     */
    public function test_availability(): void {
        global $DB;
        $course = $this->course();
        $context = \context_course::instance($course->id);
        $this->assertSame(availability::NOPROVIDER, availability::status($context));
        set_config('enableai', 0, 'local_coursearchitect');
        $this->assertSame(availability::DISABLED, availability::status($context));
        $role = (int)$DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('local/coursearchitect:useai', CAP_PROHIBIT, $role, $context->id, true);
        $this->assertSame(availability::NOPERMISSION, availability::status($context));
        $this->assertFalse(availability::policy_accepted());
    }
}
