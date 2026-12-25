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
 * Tests for the page output, clean-up and reports.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect;

use core\hook\output\before_footer_html_generation;
use core\hook\output\before_http_headers;
use local_coursearchitect\builder\operation_log;
use local_coursearchitect\hook\output_callbacks;
use local_coursearchitect\reportbuilder\datasource\operations;
use local_coursearchitect\task\cleanup_logs;

/**
 * Tests for the page output, clean-up and reports.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 * @covers     \local_coursearchitect\hook\output_callbacks
 * @covers     \local_coursearchitect\output\drawer
 * @covers     \local_coursearchitect\observer
 * @covers     \local_coursearchitect\task\cleanup_logs
 * @covers     \local_coursearchitect\reportbuilder\datasource\operations
 * @covers     \local_coursearchitect\reportbuilder\local\entities\operation
 */
final class plugin_test extends \advanced_testcase {
    /**
     * Opens a course page as a person and returns what the plugin adds.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $user The person.
     * @param bool $editing Whether edit mode is on.
     * @return string HTML of the button and the drawer.
     */
    private function page(\stdClass $course, \stdClass $user, bool $editing = true): string {
        global $PAGE, $USER;
        $this->setUser($user);
        $PAGE = new \moodle_page();
        $PAGE->set_course($course);
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $PAGE->set_pagetype('course-view-' . $course->format);
        $USER->editing = (int)$editing;
        $renderer = $PAGE->get_renderer('core');
        output_callbacks::before_http_headers(new before_http_headers($renderer));
        $footer = new before_footer_html_generation($renderer);
        output_callbacks::before_footer_html_generation($footer);
        return implode('', $PAGE->get_header_actions()) . $footer->get_output();
    }

    /**
     * Only editing teachers in edit mode get the button and the drawer.
     */
    public function test_output(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $html = $this->page($course, $teacher);
        // The button is enabled by the script of the drawer.
        $this->assertMatchesRegularExpression('/<button[^>]*data-action="lca-toggle"[^>]*disabled/', $html);
        $this->assertStringContainsString('data-region="lca-drawer"', $html);
        $this->assertStringContainsString(get_string('ainotice_noprovider', 'local_coursearchitect'), $html);
        $this->assertStringNotContainsString('value="site"', $html);
        $this->assertSame('', $this->page($course, $teacher, false));
        foreach (['teacher', 'student'] as $role) {
            $this->assertSame('', $this->page($course, $generator->create_and_enrol($course, $role)));
        }
        set_config('enabled', 0, 'local_coursearchitect');
        $this->assertSame('', $this->page($course, $teacher));
    }

    /**
     * Data goes away with its course, category or owner.
     */
    public function test_observer(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        operation_log::add((int)$course->id, operation_log::SCAFFOLD, []);
        foreach ([[0, 1], [2, 1], [(int)$user->id, 0], [(int)$user->id, 1]] as [$userid, $public]) {
            $DB->insert_record('local_coursearchitect_tpl', (object)[
                'name' => "$userid-$public",
                'categoryid' => $public && $userid !== (int)$user->id ? $category->id : 0,
                'userid' => $userid,
                'blueprintjson' => '{}',
                'ispublic' => $public,
                'timemodified' => 1,
            ]);
        }
        delete_course($course, false);
        $this->assertSame(0, $DB->count_records('local_coursearchitect_logs'));
        $category->delete_full(false);
        $this->assertFalse($DB->record_exists('local_coursearchitect_tpl', ['name' => '0-1']));
        $this->assertEquals(0, $DB->get_field('local_coursearchitect_tpl', 'ispublic', ['name' => '2-1']));
        delete_user($user);
        $this->assertFalse($DB->record_exists('local_coursearchitect_tpl', ['name' => $user->id . '-0']));
        $this->assertEquals(0, $DB->get_field('local_coursearchitect_tpl', 'userid', ['name' => $user->id . '-1']));
    }

    /**
     * Old entries are deleted unless the setting is 0.
     */
    public function test_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $clock = $this->mock_clock_with_frozen(time());
        operation_log::add(1, operation_log::AIDRAFT, []);
        $clock->bump(366 * DAYSECS);
        operation_log::add(1, operation_log::AIDRAFT, []);
        set_config('logdays', 0, 'local_coursearchitect');
        $task = new cleanup_logs();
        $this->assertNotEmpty($task->get_name());
        $task->execute();
        $this->assertSame(2, $DB->count_records('local_coursearchitect_logs'));
        set_config('logdays', 365, 'local_coursearchitect');
        $task->execute();
        $this->assertSame(1, $DB->count_records('local_coursearchitect_logs'));
    }

    /**
     * The report source gives a row per operation.
     */
    public function test_report(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Biology']);
        operation_log::add((int)$course->id, operation_log::SCAFFOLD, ['counts' => ['activities' => 7]]);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $report = $generator->create_report(['name' => 'R', 'source' => operations::class, 'default' => 1]);
        $content = \core_reportbuilder\table\custom_report_table_view::create($report->get('id'));
        $content->setup();
        $content->query_db(10, false);
        $rows = [];
        foreach ($content->rawdata as $record) {
            $rows[] = implode('|', array_map('strip_tags', array_map('strval', $content->format_row($record))));
        }
        $content->close_recordset();
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('Biology', $rows[0]);
        $this->assertStringContainsString('|7|', $rows[0]);
        $this->assertStringContainsString(get_string('action_scaffold', 'local_coursearchitect'), $rows[0]);
    }
}
