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
 * Tests for saved blueprints, targets and the export.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

/**
 * Tests for saved blueprints, targets and the export.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 * @covers     \local_coursearchitect\builder\library
 * @covers     \local_coursearchitect\builder\course_exporter
 * @covers     \local_coursearchitect\builder\section_targets
 * @covers     \local_coursearchitect\event\blueprint_saved
 * @covers     \local_coursearchitect\event\blueprint_deleted
 */
final class library_test extends \advanced_testcase {
    /**
     * Returns a small blueprint.
     *
     * @return array
     */
    private function blueprint(): array {
        return (new blueprint_io())->normalise(['sections' => [['name' => 'A', 'target' => 99]]]);
    }

    /**
     * Blueprints are found by the right people only.
     */
    public function test_scopes(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $parent = $generator->create_category();
        $child = $generator->create_category(['parent' => $parent->id]);
        $other = $generator->create_category();
        $incategory = $generator->create_course(['category' => $parent->id]);
        $below = $generator->create_course(['category' => $child->id]);
        $elsewhere = $generator->create_course(['category' => $other->id]);
        $author = $generator->create_user();
        $generator->role_assign('manager', $author->id, \context_system::instance()->id);
        $this->setUser($author);
        $library = new library($incategory);
        $own = $library->save(' Own ', $this->blueprint(), library::OWN);
        $category = $library->save('Category', $this->blueprint(), library::CATEGORY);
        $site = $library->save('Site', $this->blueprint(), library::SITE);
        $this->assertSame(['Category', 'Own', 'Site'], array_column($library->options(), 'name'));
        $this->assertSame(0, json_decode($library->load($own), true)['sections'][0]['target']);

        $this->setUser($generator->create_and_enrol($below, 'editingteacher'));
        $this->assertSame([$category, $site], array_column((new library($below))->options(), 'id'));
        $this->assertSame([false, false], array_column((new library($below))->options(), 'candelete'));
        $this->assertSame([$site], array_column((new library($elsewhere))->options(), 'id'));
        foreach ([[$below, $own], [$elsewhere, $category]] as [$course, $id]) {
            try {
                (new library($course))->load($id);
                $this->fail('A blueprint was loaded that is not shared with this person.');
            } catch (\moodle_exception $e) {
                $this->assertSame('error_blueprintmissing', $e->errorcode);
            }
        }
        try {
            (new library($below))->delete($site);
            $this->fail('A blueprint was deleted by a person who may not share.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $this->expectException(\required_capability_exception::class);
        (new library($below))->save('Shared', $this->blueprint(), library::SITE);
    }

    /**
     * Authors delete their own blueprints. A name is needed, and the number is limited.
     */
    public function test_delete_and_limits(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $library = new library($course);
        $sink = $this->redirectEvents();
        $id = $library->save('Mine', $this->blueprint(), library::OWN);
        $library->delete($id);
        $events = $sink->get_events();
        $this->assertCount(2, $events);
        foreach ($events as $event) {
            $this->assertStringContainsString("'$id'", $event->get_description());
        }
        $sink->close();
        $this->assertSame([], $library->options());
        try {
            $library->save(' ', $this->blueprint(), library::OWN);
            $this->fail('An empty name was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_name', $e->errorcode);
        }
        $records = array_fill(0, library::MAXPERUSER, (object)[
            'name' => 'x',
            'categoryid' => 0,
            'userid' => $teacher->id,
            'blueprintjson' => '{}',
            'ispublic' => 0,
            'timemodified' => 1,
        ]);
        $DB->insert_records('local_coursearchitect_tpl', $records);
        $this->expectExceptionMessage(get_string('error_librarylimit', 'local_coursearchitect', library::MAXPERUSER));
        $library->save('One more', $this->blueprint(), library::OWN);
    }

    /**
     * A course that was created from a blueprint gives the same blueprint again.
     */
    public function test_export(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 0, 'enablecompletion' => 1]);
        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));
        $blueprint = (new blueprint_io())->normalise(patterns::create('flipped', 2, ['Cells', 'Tom & "Jerry"'], true));
        (new course_scaffolder($course))->scaffold($blueprint, 'pattern');
        $generator->create_module('url', ['course' => $course->id, 'section' => 1]);

        $exporter = new course_exporter($course);
        $export = (new blueprint_io())->normalise($exporter->export());
        $this->assertEquals($blueprint['sections'], $export['sections']);
        $this->assertCount(1, $exporter->get_warnings());
        $this->assertStringContainsString(get_string('modulename', 'mod_url'), $exporter->get_warnings()[0]);

        $export = (new blueprint_io())->normalise((new course_exporter($course, false))->export());
        $this->assertSame('', $export['sections'][0]['summary']);
        $this->assertSame('', $export['sections'][0]['activities'][0]['content']);
    }

    /**
     * Hidden activities are not exported for a person who cannot see them.
     */
    public function test_export_visibility(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 1]);
        $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'Secret', 'visible' => 0]);
        $this->setUser($generator->create_and_enrol($course, 'student'));
        $this->assertStringNotContainsString('Secret', json_encode((new course_exporter($course))->export()));
    }

    /**
     * Sections with the same name or number are suggested first, then empty ones.
     */
    public function test_targets(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['numsections' => 3]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $ids = array_map('intval', $DB->get_records_menu('course_sections', ['course' => $course->id], '', 'section, id'));
        $section = $DB->get_record('course_sections', ['id' => $ids[3]]);
        course_update_section($course, $section, ['name' => 'WEEK 1: Introduction']);
        $blueprint = (new blueprint_io())->normalise(['sections' => [
            ['name' => 'Week 10: Later'],
            ['name' => 'Week 1: Cells'],
            ['name' => 'Week 2'],
            ['name' => 'Week 3'],
        ]]);
        $targets = new section_targets($course);
        $this->assertSame(
            [$ids[1], $ids[3], $ids[2], 0],
            array_column($targets->suggest($blueprint)['sections'], 'target')
        );
        $this->assertCount(4, $targets->options());
        $this->assertNull($targets->get(0));
    }
}
