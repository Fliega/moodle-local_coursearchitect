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
 * Tests for text outlines and patterns.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

/**
 * Tests for text outlines and patterns.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 * @covers     \local_coursearchitect\builder\outline_parser
 * @covers     \local_coursearchitect\builder\patterns
 */
final class outline_parser_test extends \advanced_testcase {
    /**
     * Returns the names of sections and activities of an outline.
     *
     * @param string $text The outline.
     * @return array
     */
    private function outline(string $text): array {
        $result = [];
        foreach ((new outline_parser())->parse($text)['sections'] as $section) {
            $result[$section['name']] = array_map(
                fn(array $activity): string => $activity['type'] . '=' . $activity['name'],
                $section['activities']
            );
        }
        return $result;
    }

    /**
     * Different ways to write an outline are understood.
     *
     * @dataProvider outline_provider
     * @param string $text The outline.
     * @param array $expected Activities by section.
     */
    public function test_parse(string $text, array $expected): void {
        $this->assertSame($expected, $this->outline($text));
    }

    /**
     * Provides outlines.
     *
     * @return array[]
     */
    public static function outline_provider(): array {
        return [
            'headings with a title' => [
                "# Biology\r\n\r\n## Cells\r\n- Page: Parts of a cell\r\n- Quiz 1: Cells\r\n## Genes\r\n* Discussion: Ethics",
                ['Cells' => ['page=Parts of a cell', 'quiz=Cells'], 'Genes' => ['forum=Ethics']],
            ],
            'only first level headings' => [
                "# Cells\n- Essay: Membranes\n# Genes",
                ['Cells' => ['assign=Membranes'], 'Genes' => []],
            ],
            'numbered weeks' => [
                "Biology 101\nWeek 1: Cells\nReading: Chapter 1\nWeek 2 - **Genes**\n1. Lab report: DNA",
                ['Week 1: Cells' => ['page=Chapter 1'], 'Week 2 - Genes' => ['assign=DNA']],
            ],
            'list of topics' => ["- Cells\n- Genes\n- Evolution", ['Cells' => [], 'Genes' => [], 'Evolution' => []]],
            'activities without a section' => ["Quiz: Start", ['Section 1' => ['quiz=Start']]],
            'other language' => ["Woche 1: Zellen\nWoche 2: Gene", ['Woche 1: Zellen' => [], 'Woche 2: Gene' => []]],
        ];
    }

    /**
     * Details belong to the activity above them, other lines to the summary. All of it is escaped.
     */
    public function test_details(): void {
        $blueprint = (new outline_parser(true))->parse(
            "# Course\n## Week 1\nWhy n<30 matters\n- Know it\n- Assignment: Essay\n    - Use two <b>sources</b>"
        );
        $this->assertSame('Course', $blueprint['name']);
        $section = $blueprint['sections'][0];
        $this->assertStringContainsString('<p>Why n&lt;30 matters</p>', $section['summary']);
        $this->assertStringContainsString('<li>Know it</li>', $section['summary']);
        $this->assertSame('<p>Use two &lt;b&gt;sources&lt;/b&gt;</p>', $section['activities'][0]['intro']);
        $this->assertCount(4, $section['activities'][0]['rubric']['criteria']);
        $this->assertCount(4, $section['activities'][0]['rubric']['criteria'][0]['levels']);
    }

    /**
     * A long title is shortened for the name of the section, and is complete in its summary.
     */
    public function test_long_title(): void {
        $title = 'Week 3: Students can explain why p<0.05 is no proof, name three common mistakes, and choose a fitting '
            . 'sample size for a study of their own';
        $section = (new outline_parser())->parse($title)['sections'][0];
        $this->assertStringStartsWith('Week 3: Students can explain why p<0.05 is no proof, name three', $section['name']);
        $this->assertStringEndsWith('...', $section['name']);
        $this->assertLessThanOrEqual(100, \core_text::strlen($section['name']));
        $this->assertStringContainsString(s($title), $section['summary']);
    }

    /**
     * A text without any structure is refused.
     */
    public function test_no_outline(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_outline', 'local_coursearchitect'));
        (new outline_parser())->parse("Just a sentence.");
    }

    /**
     * Each pattern gives a complete blueprint.
     */
    public function test_patterns(): void {
        $this->assertCount(4, patterns::options());
        foreach (array_column(patterns::options(), 'key') as $key) {
            $io = new blueprint_io();
            $blueprint = $io->normalise(patterns::create($key, 2, [], true));
            $this->assertCount(2, $blueprint['sections']);
            $this->assertGreaterThanOrEqual(3, count($blueprint['sections'][0]['activities']));
            $this->assertSame([], $io->get_warnings());
        }
        $this->assertCount(patterns::MAXWEEKS, patterns::create('lab', 1000, [], false)['sections']);
        $this->assertCount(1, patterns::create('lab', 0, [], false)['sections']);
        $sections = patterns::create('compliance', 9, ['Fire', ' ', 'Data'], false)['sections'];
        $this->assertSame(['Unit 1: Fire', 'Unit 2: Data'], array_column($sections, 'name'));
        $this->expectException(\moodle_exception::class);
        patterns::create('unknown', 1, [], false);
    }
}
