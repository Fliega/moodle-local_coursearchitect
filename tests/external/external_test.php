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
 * Tests for the web services.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\external;

use core_external\external_api;
use local_coursearchitect\builder\course_scaffolder;

/**
 * Tests for the web services.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 * @covers     \local_coursearchitect\external\prepare_blueprint
 * @covers     \local_coursearchitect\external\scaffold_items
 * @covers     \local_coursearchitect\external\undo_scaffold
 * @covers     \local_coursearchitect\external\run_audit
 * @covers     \local_coursearchitect\external\export_course
 * @covers     \local_coursearchitect\external\list_blueprints
 * @covers     \local_coursearchitect\external\save_blueprint
 * @covers     \local_coursearchitect\external\delete_blueprint
 * @covers     \local_coursearchitect\external\generate_draft
 */
final class external_test extends \advanced_testcase {
    /**
     * Calls a web service the way the browser does.
     *
     * @param string $name The function without the component.
     * @param array $args The parameters.
     * @return array The answer with error, exception and data.
     */
    private function call(string $name, array $args): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function('local_coursearchitect_' . $name, $args, true);
    }

    /**
     * Calls a web service and returns its data.
     *
     * @param string $name The function without the component.
     * @param array $args The parameters.
     * @return array
     */
    private function data(string $name, array $args): array {
        $answer = $this->call($name, $args);
        $this->assertFalse($answer['error'], json_encode($answer['exception'] ?? null));
        return $answer['data'];
    }

    /**
     * A teacher prepares, saves, creates and undoes a blueprint.
     */
    public function test_workflow(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['numsections' => 0]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $id = (int)$course->id;
        $outline = $this->data('prepare_blueprint', [
            'courseid' => $id,
            'source' => 'outline',
            'value' => "Week 1: n<30\n- Page: Tom & \"Jerry\"\n- Quiz: Check",
        ]);
        $blueprint = json_decode($outline['blueprint'], true);
        $this->assertSame('Tom & "Jerry"', $blueprint['sections'][0]['activities'][0]['name']);

        $saved = $this->data('save_blueprint', ['courseid' => $id, 'name' => 'n<30', 'blueprint' => $outline['blueprint']]);
        $list = $this->data('list_blueprints', ['courseid' => $id]);
        $this->assertSame([$saved['id']], array_column($list, 'id'));
        $loaded = $this->data('prepare_blueprint', ['courseid' => $id, 'source' => 'library', 'value' => (string)$saved['id']]);
        $this->assertSame($blueprint['sections'], json_decode($loaded['blueprint'], true)['sections']);
        $this->assertTrue($this->data('delete_blueprint', ['courseid' => $id, 'id' => $saved['id']])['deleted']);

        $result = $this->data('scaffold_items', [
            'courseid' => $id,
            'blueprint' => $outline['blueprint'],
            'source' => 'outline',
        ]);
        $this->assertSame(2, $result['counts']['activities']);
        $export = $this->data('export_course', ['courseid' => $id]);
        $this->assertCount(2, json_decode($export['blueprint'], true)['sections'][0]['activities']);
        $this->assertSame(0, $this->data('run_audit', ['courseid' => $id])['errors']);

        // The same request once more, after a lost answer, adds nothing. Without an id, or after an undo, it does.
        $request = ['courseid' => $id, 'blueprint' => $outline['blueprint'], 'source' => 'outline', 'requestid' => 'k3f9'];
        $count = static fn(): int => count(get_fast_modinfo($id)->get_cms());
        $first = $this->data('scaffold_items', $request);
        $after = $count();
        $this->assertSame($first, $this->data('scaffold_items', $request));
        $this->assertSame($after, $count());
        $this->assertSame(2, $this->data('undo_scaffold', ['courseid' => $id, 'logid' => $first['logid']])['activities']);
        $again = $this->data('scaffold_items', $request);
        $this->assertNotSame($first['logid'], $again['logid']);
        $this->assertSame($after, $count());
        $this->data('undo_scaffold', ['courseid' => $id, 'logid' => $again['logid']]);
        $this->assertSame(2, $this->data('undo_scaffold', ['courseid' => $id, 'logid' => $result['logid']])['activities']);

        // The answer to a repetition has the note about the course as well. Only the name of the format counts here.
        $path = $this->getDataGenerator()->create_course(['numsections' => 0, 'enablecompletion' => 0]);
        $this->getDataGenerator()->enrol_user($GLOBALS['USER']->id, $path->id, 'editingteacher');
        $path->format = 'pathway';
        $scaffolder = static fn(): course_scaffolder => new course_scaffolder($path);
        $first = $scaffolder()->scaffold($blueprint, 'outline', 'k3f9');
        $this->assertContains(get_string('emptypath', 'local_coursearchitect'), $first['warnings']);
        $this->assertSame($first, $scaffolder()->scaffold($blueprint, 'outline', 'k3f9'));
        // Moodle reports that the format is not installed.
        $this->resetDebugging();

        $pattern = $this->data('prepare_blueprint', [
            'courseid' => $id,
            'source' => 'pattern',
            'value' => 'lab',
            'topics' => "One\nTwo",
            'rubric' => true,
        ]);
        $this->assertCount(2, json_decode($pattern['blueprint'], true)['sections']);
    }

    /**
     * Nobody gets in without the capability in this very course.
     *
     * @dataProvider function_provider
     * @param string $name The function.
     * @param array $args The parameters besides the course.
     */
    public function test_access(string $name, array $args): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $other = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $foreign = $generator->create_and_enrol($other, 'editingteacher');
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $people = $name === 'run_audit' ? [$student, $foreign] : [$student, $foreign, $teacher];
        foreach ($people as $person) {
            $this->setUser($person);
            $answer = $this->call($name, ['courseid' => (int)$course->id] + $args);
            $this->assertTrue($answer['error']);
            $this->assertContains($answer['exception']->errorcode, ['nopermissions', 'requireloginerror']);
        }
        // The switch of the site works for people with all rights as well.
        set_config('enabled', 0, 'local_coursearchitect');
        $this->setAdminUser();
        $answer = $this->call($name, ['courseid' => (int)$course->id] + $args);
        $this->assertSame('disabled', $answer['exception']->errorcode);
    }

    /**
     * Provides all functions.
     *
     * @return array[]
     */
    public static function function_provider(): array {
        $blueprint = '{"sections":[{"name":"A"}]}';
        return [
            'prepare_blueprint' => ['prepare_blueprint', ['source' => 'pattern', 'value' => 'lab']],
            'generate_draft' => ['generate_draft', ['syllabus' => 'x', 'artefacts' => []]],
            'scaffold_items' => ['scaffold_items', ['blueprint' => $blueprint, 'source' => 'import']],
            'undo_scaffold' => ['undo_scaffold', ['logid' => 1]],
            'run_audit' => ['run_audit', []],
            'export_course' => ['export_course', []],
            'list_blueprints' => ['list_blueprints', []],
            'save_blueprint' => ['save_blueprint', ['name' => 'A', 'blueprint' => $blueprint]],
            'delete_blueprint' => ['delete_blueprint', ['id' => 1]],
        ];
    }

    /**
     * Drafts need a provider, and a teacher without editing rights can run the audit.
     */
    public function test_draft_and_audit(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $answer = $this->call('generate_draft', ['courseid' => (int)$course->id, 'syllabus' => 'x', 'artefacts' => []]);
        $this->assertSame('error_aiunavailable', $answer['exception']->errorcode);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'teacher'));
        $this->assertCount(2, $this->data('run_audit', ['courseid' => (int)$course->id])['areas']);
    }
}
