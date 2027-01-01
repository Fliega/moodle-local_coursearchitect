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
 * Tests for the check of blueprints.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

/**
 * Tests for the check of blueprints.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 * @covers     \local_coursearchitect\builder\blueprint_io
 */
final class blueprint_io_test extends \advanced_testcase {
    /**
     * Wraps an activity in a blueprint and returns it checked.
     *
     * @param array $activity The activity.
     * @param blueprint_io|null $io The checker.
     * @return array|null
     */
    private function activity(array $activity, ?blueprint_io $io = null): ?array {
        $blueprint = ($io ?? new blueprint_io())->normalise(['sections' => [['activities' => [$activity]]]]);
        return $blueprint['sections'][0]['activities'][0] ?? null;
    }

    /**
     * A blueprint does not change when it is written and read again.
     */
    public function test_round_trip(): void {
        $this->resetAfterTest();
        $blueprint = (new blueprint_io())->normalise(patterns::create('flipped', 3, ['Cells', 'Größe n<30', '数学'], true));
        $io = new blueprint_io();
        $this->assertSame(
            json_decode(blueprint_io::encode($blueprint), true),
            json_decode(blueprint_io::encode($io->decode("\xEF\xBB\xBF" . blueprint_io::encode($blueprint))), true)
        );
        $this->assertSame([], $io->get_warnings());
        $this->assertStringContainsString('n< 30', $blueprint['sections'][1]['name']);
        $this->assertSame(
            ['sections' => 3, 'activities' => 12, 'rubrics' => 3, 'questions' => 0],
            blueprint_io::count($blueprint)
        );
    }

    /**
     * Texts that are not blueprints are refused.
     *
     * @dataProvider invalid_provider
     * @param string $json The text.
     * @param string $error The expected error.
     */
    public function test_invalid(string $json, string $error): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string($error, 'local_coursearchitect'));
        (new blueprint_io())->decode($json);
    }

    /**
     * Provides texts that are not blueprints.
     *
     * @return array[]
     */
    public static function invalid_provider(): array {
        return [
            'no JSON' => ['hello', 'error_blueprintformat'],
            'other JSON' => ['{"a":1}', 'error_blueprintformat'],
            'sections of the wrong type' => ['{"sections":"x"}', 'error_blueprintformat'],
            'other format' => ['{"format":"other","sections":[{}]}', 'error_blueprintformat'],
            'newer version' => ['{"version":99,"sections":[{}]}', 'error_blueprintversion'],
            'no section' => ['{"sections":[]}', 'error_nosections'],
        ];
    }

    /**
     * Files above the limit are refused.
     */
    public function test_size_limit(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string(
            'error_blueprintsize',
            'local_coursearchitect',
            display_size(blueprint_io::MAXBYTES)
        ));
        (new blueprint_io())->decode(str_repeat(' ', blueprint_io::MAXBYTES + 1));
    }

    /**
     * Names keep everything behind a "less than" sign, whatever follows it. Complete tags are removed.
     *
     * @dataProvider name_provider
     * @param string $name The name.
     * @param string $expected What is left of it.
     */
    public function test_names(string $name, string $expected): void {
        $this->assertSame($expected, blueprint_io::line($name));
    }

    /**
     * Provides names.
     *
     * @return array[]
     */
    public static function name_provider(): array {
        return [
            'number' => ['Reject if p<0.05', 'Reject if p< 0.05'],
            'letter' => ['Why a<b matters', 'Why a< b matters'],
            'letter, and a tag behind it' => ['Why a<b <em>matters</em>', 'Why a< b matters'],
            'tags' => ['<b>Week</b> 1', 'Week 1'],
            'script' => ['Cells<script>alert(1)</script>', 'Cellsalert(1)'],
            'ampersand' => ['A & B', 'A & B'],
        ];
    }

    /**
     * A question without a name gets the start of its text, also behind a "less than" sign.
     */
    public function test_question_name_from_text(): void {
        $question = [
            'type' => 'shortanswer',
            'text' => '<p>What does p&lt;0.05 mean when the sample is small and nobody has checked the assumptions of it?</p>',
            'answers' => ['a'],
        ];
        $name = $this->activity(['type' => 'quiz', 'questions' => [$question]])['questions'][0]['name'];
        $this->assertStringStartsWith('What does p< 0.05 mean when the sample is small', $name);
        $this->assertLessThanOrEqual(85, \core_text::strlen($name));
    }

    /**
     * Scripts are removed, and values of the wrong type do no harm.
     */
    public function test_cleaning(): void {
        $blueprint = (new blueprint_io())->normalise(['name' => ['x'], 'sections' => [[
            'name' => '<b>Week</b> 1',
            'summary' => '<p onclick="alert(1)">Text</p><script>alert(1)</script>',
            'target' => ['1'],
            'activities' => [
                [
                    'type' => 'page',
                    'name' => '',
                    'content' => '<img src="@@PLUGINFILE@@/a.png" alt="a"><a href="javascript:alert(1)">x</a>',
                    'completion' => 'nonsense',
                ],
                'text',
                ['type' => 'lti', 'name' => 'External'],
            ],
        ], null]]);
        $section = $blueprint['sections'][0];
        $this->assertSame('', $blueprint['name']);
        $this->assertSame('Week 1', $section['name']);
        $this->assertSame('<p>Text</p>', $section['summary']);
        $this->assertSame(0, $section['target']);
        $this->assertCount(1, $section['activities']);
        $page = $section['activities'][0];
        $this->assertSame(get_string('modulename', 'mod_page'), $page['name']);
        $this->assertStringNotContainsString('javascript', $page['content']);
        $this->assertStringNotContainsString('PLUGINFILE', $page['content']);
        $this->assertSame('auto', $page['completion']);
        $this->assertSame(get_string('sectionnumbered', 'local_coursearchitect', 2), $blueprint['sections'][1]['name']);
    }

    /**
     * Rubrics are sorted, and incomplete criteria are left out.
     */
    public function test_rubrics(): void {
        $level = fn(mixed $score): array => ['score' => $score, 'definition' => 'Level ' . $score];
        $activity = $this->activity(['type' => 'assign', 'name' => 'Essay', 'rubric' => ['criteria' => [
            ['description' => 'Good', 'levels' => [$level(2), $level('0'), $level(1), $level(-1), $level('x'), $level(2)]],
            ['description' => 'One level', 'levels' => [$level(1)]],
            ['description' => '', 'levels' => [$level(0), $level(1)]],
        ]]]);
        $this->assertCount(1, $activity['rubric']['criteria']);
        $this->assertSame([0.0, 1.0, 2.0], array_column($activity['rubric']['criteria'][0]['levels'], 'score'));
        $this->assertSame(100, $activity['grade']);

        $io = new blueprint_io();
        $activity = $this->activity(['type' => 'assign', 'name' => 'Essay', 'rubric' => ['criteria' => [1]]], $io);
        $this->assertNull($activity['rubric']);
        $this->assertSame([get_string('warn_rubric', 'local_coursearchitect', 'Essay')], $io->get_warnings());
    }

    /**
     * Questions need a text, a right answer and, for multiple choice, a wrong one.
     */
    public function test_questions(): void {
        $yes = ['text' => 'Yes', 'correct' => true];
        $no = ['text' => 'No', 'correct' => 'false'];
        $io = new blueprint_io();
        $activity = $this->activity(['type' => 'questions', 'questions' => [
            ['type' => 'multichoice', 'text' => 'Is n&lt;30?', 'bloom' => 'analyse', 'answers' => [$yes, $no, $no]],
            ['type' => 'shortanswer', 'text' => 'Name it', 'bloom' => 'guess', 'answers' => ['ATP', 'atp ']],
            ['type' => 'multichoice', 'text' => 'All right', 'answers' => [$yes]],
            ['type' => 'multichoice', 'text' => 'None right', 'answers' => [$no, ['text' => 'Maybe']]],
            ['type' => 'multichoice', 'text' => '<p> </p>', 'answers' => [$yes, $no]],
            ['type' => 'calculated', 'text' => 'Unknown type', 'answers' => [$yes, $no]],
        ]], $io);
        $this->assertCount(2, $activity['questions']);
        $this->assertCount(2, $activity['questions'][0]['answers']);
        $this->assertSame('Analyze', $activity['questions'][0]['bloom']);
        $this->assertSame('Is n<30?', str_replace('< ', '<', $activity['questions'][0]['name']));
        $this->assertSame('', $activity['questions'][1]['bloom']);
        $this->assertSame([get_string('warn_question', 'local_coursearchitect')], $io->get_warnings());
        // A group without questions disappears.
        $this->assertNull($this->activity(['type' => 'questions', 'questions' => []]));
    }

    /**
     * The numbers of sections, activities and questions are limited.
     */
    public function test_limits(): void {
        $io = new blueprint_io();
        $activities = array_fill(0, 10, ['type' => 'forum', 'name' => 'Forum']);
        $blueprint = $io->normalise(['sections' => array_fill(0, 200, ['name' => 'S', 'activities' => $activities])]);
        $counts = blueprint_io::count($blueprint);
        $this->assertSame(blueprint_io::MAXSECTIONS, $counts['sections']);
        $this->assertSame(blueprint_io::MAXACTIVITIES, $counts['activities']);
        $this->assertCount(2, $io->get_warnings());

        $io = new blueprint_io();
        $question = ['type' => 'shortanswer', 'text' => 'Q', 'answers' => ['a']];
        $activity = $this->activity(['type' => 'quiz', 'questions' => array_fill(0, 700, $question)], $io);
        $this->assertCount(blueprint_io::MAXQUESTIONS, $activity['questions']);
        $this->assertCount(1, $io->get_warnings());
        $this->assertSame(255, \core_text::strlen(blueprint_io::line(str_repeat('ä', 1000))));
    }
}
