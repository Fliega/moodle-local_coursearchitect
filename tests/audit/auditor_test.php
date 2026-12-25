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
 * Tests for the health audit.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\audit;

/**
 * Tests for the health audit.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 * @covers     \local_coursearchitect\audit\auditor
 * @covers     \local_coursearchitect\audit\accessibility_scanner
 * @covers     \local_coursearchitect\audit\alignment_scanner
 * @covers     \local_coursearchitect\audit\workload_estimator
 * @covers     \local_coursearchitect\audit\course_content
 * @covers     \local_coursearchitect\audit\finding
 */
final class auditor_test extends \advanced_testcase {
    /**
     * Barriers in texts are recognised, and good texts pass.
     *
     * @dataProvider html_provider
     * @param string $html The text.
     * @param array $expected Placeholders by rule.
     */
    public function test_accessibility(string $html, array $expected): void {
        $this->assertSame($expected, (new accessibility_scanner())->check($html));
    }

    /**
     * Provides texts.
     *
     * @return array[]
     */
    public static function html_provider(): array {
        return [
            'plain text' => ['<p>Hello</p>', []],
            'missing alternative text' => ['<img src="a.png"><img src="b.png">', ['alt' => 2]],
            'decorative images' => ['<img src="a.png" alt=""><img src="b.png" role="presentation">', []],
            'file name' => ['<img src="a.png" alt="IMG_01.JPG">', ['altfilename' => 1]],
            'heading order' => ['<h2>A</h2><h4>B</h4><h2>C</h2><h3>D</h3>', ['headingjump' => 'h2 > h4']],
            'first heading at any level' => ['<h4>A</h4><h5>B</h5>', []],
            'empty heading' => ['<h3>&nbsp;</h3>', ['emptyheading' => 1]],
            'link texts' => [
                '<a href="x">Click here</a> <a href="y">Syllabus 2027</a> <a href="z">https://example.com/a</a>',
                ['vaguelink' => 'Click here, https://example.com/a'],
            ],
            'empty link' => ['<a href="x"></a><a name="anchor"></a>', ['emptylink' => 1]],
            'image as link' => ['<a href="x"><img src="a.png" alt="Home page"></a>', []],
            'tables' => ['<table><tr><td>1</td></tr></table><table><tr><th>A</th></tr></table>', ['tableheader' => 1]],
            'broken HTML with umlauts' => ['<h2>Größe<p><img alt="ü" src=x', []],
        ];
    }

    /**
     * The audit of a course finds the gaps and names the place.
     */
    public function test_audit(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('enablecompletion', 1);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 2, 'enablecompletion' => 1]);
        $words = str_repeat('word ', 2000);
        $generator->create_module('page', [
            'course' => $course->id,
            'section' => 1,
            'name' => 'Tom & Jerry',
            'content' => '<img src="a.png"><p>' . $words . '</p>',
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        foreach ([1, 2, 3, 4] as $i) {
            $generator->create_module('assign', ['course' => $course->id, 'section' => 2, 'name' => "Task $i", 'grade' => 100]);
        }
        $generator->create_module('assign', ['course' => $course->id, 'section' => 2, 'name' => 'Ungraded', 'grade' => 0]);
        $generator->create_module('label', ['course' => $course->id, 'section' => 2]);
        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));

        $report = (new auditor($course))->run();
        [$accessibility, $alignment] = $report['areas'];
        $this->assertSame(1, $report['errors']);
        $this->assertSame('alt', $accessibility['findings'][0]['rule']);
        $this->assertSame('Tom & Jerry', $accessibility['findings'][0]['item']);
        $this->assertStringContainsString('modedit.php', $accessibility['findings'][0]['url']);
        $rules = array_count_values(array_column($alignment['findings'], 'rule'));
        $this->assertSame(4, $rules['norubric']);
        $this->assertSame(1, $rules['nocategories']);
        $this->assertSame(5, $rules['nocompletion']);
        // Ten minutes for 2000 words, five assignments with two hours each, and one minute for the short descriptions.
        $this->assertSame([11, 601], array_column($report['workload'], 'totalminutes'));
        $this->assertSame([false, true], array_column($report['workload'], 'overloaded'));
        $this->assertSame(1, $report['overloaded']);

        // With a grade category, only the activities outside of it are reported.
        $category = new \grade_category(['courseid' => $course->id, 'fullname' => 'Homework'], false);
        $category->insert();
        $item = \grade_item::fetch(['courseid' => $course->id, 'itemname' => 'Task 1']);
        $item->set_parent($category->id);
        $rules = array_count_values(array_column((new auditor($course))->run()['areas'][1]['findings'], 'rule'));
        $this->assertSame(3, $rules['uncategorised']);
        $this->assertArrayNotHasKey('nocategories', $rules);

        // A rubric that is ready closes the gap.
        $cm = get_coursemodule_from_instance('assign', (int)$DB->get_field('assign', 'id', ['name' => 'Task 1']));
        \local_coursearchitect\builder\rubric_builder::create(
            \context_module::instance($cm->id),
            \local_coursearchitect\builder\patterns::starter_rubric()
        );
        $rules = array_count_values(array_column((new auditor($course))->run()['areas'][1]['findings'], 'rule'));
        $this->assertSame(3, $rules['norubric']);
    }

    /**
     * Teachers without editing rights get the report without links to forms they cannot open.
     */
    public function test_audit_for_non_editing_teacher(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 1]);
        $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'content' => '<img src="a.png">']);
        $this->setUser($generator->create_and_enrol($course, 'teacher'));
        $report = (new auditor($course))->run();
        $this->assertSame(1, $report['errors']);
        $this->assertSame('', $report['areas'][0]['findings'][0]['url']);
        $this->assertSame('completionoff', $report['areas'][1]['findings'][0]['rule']);
    }

    /**
     * Activities without completion are missing on the path of students in some formats.
     */
    public function test_completion_formats(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablecompletion', 1);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 1, 'enablecompletion' => 1]);
        $generator->create_module('page', ['course' => $course->id, 'section' => 1]);
        $generator->create_module('label', ['course' => $course->id, 'section' => 1]);
        $content = new course_content($course);
        $rules = fn(): array => array_count_values(array_column((new alignment_scanner())->scan($content), 'rule'));
        $this->assertSame(['nocompletion' => 1], $rules());
        // Only the name of the format counts here, so it does not have to be installed.
        $content->course->format = 'pathway';
        $this->assertSame(['offpath' => 2], $rules());
        $content->course->enablecompletion = 0;
        $this->assertSame(['emptypath' => 1], $rules());
    }

    /**
     * Content in subsections counts for the section around it.
     */
    public function test_subsections(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        \core\plugininfo\mod::enable_plugin('subsection', 1);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 1]);
        $subsection = $generator->create_module('subsection', ['course' => $course->id, 'section' => 1, 'name' => 'Inner']);
        $inner = $DB->get_field('course_sections', 'section', [
            'course' => $course->id,
            'component' => 'mod_subsection',
            'itemid' => $subsection->id,
        ], MUST_EXIST);
        $generator->create_module('assign', ['course' => $course->id, 'section' => $inner, 'name' => 'Task']);
        $report = (new auditor($course))->run();
        $this->assertCount(1, $report['workload']);
        $this->assertSame(120, $report['workload'][0]['activityminutes']);
        $export = (new \local_coursearchitect\builder\course_exporter($course))->export();
        $this->assertSame('Task', end($export['sections'])['activities'][0]['name']);
    }
}
