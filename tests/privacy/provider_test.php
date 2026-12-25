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
 * Tests for the privacy provider.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_coursearchitect\builder\operation_log;

/**
 * Tests for the privacy provider.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 * @covers     \local_coursearchitect\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Creates an operation and two blueprints for a new user.
     *
     * @param \stdClass $course The course.
     * @return \stdClass The user.
     */
    private function user_with_data(\stdClass $course): \stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        operation_log::add((int)$course->id, operation_log::SCAFFOLD, ['source' => 'ai']);
        foreach ([0, 1] as $public) {
            $DB->insert_record('local_coursearchitect_tpl', (object)[
                'name' => 'Blueprint ' . $public,
                'categoryid' => 0,
                'userid' => $user->id,
                'blueprintjson' => '{}',
                'ispublic' => $public,
                'timemodified' => time(),
            ]);
        }
        return $user;
    }

    /**
     * Data is found and exported.
     */
    public function test_export(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->user_with_data($course);
        $this->user_with_data($course);
        $contexts = provider::get_contexts_for_userid((int)$user->id);
        $coursecontext = \context_course::instance($course->id);
        $usercontext = \context_user::instance($user->id);
        $this->assertEqualsCanonicalizing([$coursecontext->id, $usercontext->id], $contexts->get_contextids());
        provider::export_user_data(new approved_contextlist($user, 'local_coursearchitect', $contexts->get_contextids()));
        $path = [get_string('pluginname', 'local_coursearchitect')];
        $this->assertCount(1, writer::with_context($coursecontext)->get_data($path)->operations);
        $this->assertCount(2, writer::with_context($usercontext)->get_data($path)->blueprints);

        $userlist = new userlist($coursecontext, 'local_coursearchitect');
        provider::get_users_in_context($userlist);
        $this->assertCount(2, $userlist);
        $userlist = new userlist($usercontext, 'local_coursearchitect');
        provider::get_users_in_context($userlist);
        $this->assertSame([(int)$user->id], array_map('intval', $userlist->get_userids()));
    }

    /**
     * Data is deleted. Shared blueprints stay without their author.
     */
    public function test_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $first = $this->user_with_data($course);
        $second = $this->user_with_data($course);
        $third = $this->user_with_data($course);
        $coursecontext = \context_course::instance($course->id);
        provider::delete_data_for_user(new approved_contextlist(
            $first,
            'local_coursearchitect',
            provider::get_contexts_for_userid((int)$first->id)->get_contextids()
        ));
        $this->assertFalse($DB->record_exists('local_coursearchitect_logs', ['userid' => $first->id]));
        $this->assertFalse($DB->record_exists('local_coursearchitect_tpl', ['userid' => $first->id]));
        $this->assertSame(1, $DB->count_records('local_coursearchitect_tpl', ['userid' => 0, 'ispublic' => 1]));

        provider::delete_data_for_users(new approved_userlist($coursecontext, 'local_coursearchitect', [$second->id]));
        $this->assertSame(1, $DB->count_records('local_coursearchitect_logs'));
        provider::delete_data_for_all_users_in_context($coursecontext);
        $this->assertSame(0, $DB->count_records('local_coursearchitect_logs'));
        provider::delete_data_for_all_users_in_context(\context_user::instance($third->id));
        $this->assertFalse($DB->record_exists('local_coursearchitect_tpl', ['userid' => $third->id]));
        $this->assertSame(2, $DB->count_records('local_coursearchitect_tpl', ['userid' => $second->id]));
    }
}
