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
 * Privacy provider.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Declares, exports and deletes data about teachers. Nothing about learners is stored.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_coursearchitect_logs', [
            'courseid' => 'privacy:metadata:logs:courseid',
            'userid' => 'privacy:metadata:logs:userid',
            'actiontype' => 'privacy:metadata:logs:actiontype',
            'summaryjson' => 'privacy:metadata:logs:summaryjson',
            'timecreated' => 'privacy:metadata:logs:timecreated',
            'timeundone' => 'privacy:metadata:logs:timeundone',
        ], 'privacy:metadata:logs');
        $collection->add_database_table('local_coursearchitect_tpl', [
            'name' => 'privacy:metadata:tpl:name',
            'userid' => 'privacy:metadata:tpl:userid',
            'blueprintjson' => 'privacy:metadata:tpl:blueprintjson',
            'ispublic' => 'privacy:metadata:tpl:ispublic',
            'timemodified' => 'privacy:metadata:tpl:timemodified',
        ], 'privacy:metadata:tpl');
        $collection->add_subsystem_link('core_ai', [], 'privacy:metadata:core_ai');
        $collection->add_subsystem_link('core_question', [], 'privacy:metadata:core_question');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contexts = new contextlist();
        $contexts->add_from_sql(
            'SELECT ctx.id
               FROM {context} ctx
               JOIN {local_coursearchitect_logs} l ON l.courseid = ctx.instanceid
              WHERE ctx.contextlevel = :level AND l.userid = :userid',
            ['level' => CONTEXT_COURSE, 'userid' => $userid]
        );
        $contexts->add_from_sql(
            'SELECT ctx.id
               FROM {context} ctx
               JOIN {local_coursearchitect_tpl} t ON t.userid = ctx.instanceid
              WHERE ctx.contextlevel = :level AND t.userid = :userid',
            ['level' => CONTEXT_USER, 'userid' => $userid]
        );
        return $contexts;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_course) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_coursearchitect_logs} WHERE courseid = :courseid',
                ['courseid' => $context->instanceid]
            );
        } else if ($context instanceof \context_user) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_coursearchitect_tpl} WHERE userid = :userid',
                ['userid' => $context->instanceid]
            );
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        $path = [get_string('pluginname', 'local_coursearchitect')];
        foreach ($contextlist->get_contexts() as $context) {
            $data = [];
            if ($context instanceof \context_course) {
                $conditions = ['userid' => $userid, 'courseid' => $context->instanceid];
                foreach ($DB->get_records('local_coursearchitect_logs', $conditions, 'id') as $log) {
                    $data['operations'][] = [
                        'actiontype' => $log->actiontype,
                        'summary' => $log->summaryjson,
                        'timecreated' => transform::datetime($log->timecreated),
                        'timeundone' => $log->timeundone ? transform::datetime($log->timeundone) : null,
                    ];
                }
            } else if ($context instanceof \context_user && (int)$context->instanceid === $userid) {
                foreach ($DB->get_records('local_coursearchitect_tpl', ['userid' => $userid], 'id') as $blueprint) {
                    $data['blueprints'][] = [
                        'name' => $blueprint->name,
                        'shared' => transform::yesno($blueprint->ispublic),
                        'blueprint' => $blueprint->blueprintjson,
                        'timemodified' => transform::datetime($blueprint->timemodified),
                    ];
                }
            }
            if ($data) {
                writer::with_context($context)->export_data($path, (object)$data);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context instanceof \context_course) {
            $DB->delete_records('local_coursearchitect_logs', ['courseid' => $context->instanceid]);
        } else if ($context instanceof \context_user) {
            self::delete_blueprints((int)$context->instanceid);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_for_user($context, $userid);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        foreach ($userlist->get_userids() as $userid) {
            self::delete_for_user($userlist->get_context(), (int)$userid);
        }
    }

    /**
     * Deletes the data of a user in a context.
     *
     * @param \context $context The context.
     * @param int $userid The user.
     */
    private static function delete_for_user(\context $context, int $userid): void {
        global $DB;
        if ($context instanceof \context_course) {
            $DB->delete_records('local_coursearchitect_logs', ['courseid' => $context->instanceid, 'userid' => $userid]);
        } else if ($context instanceof \context_user && (int)$context->instanceid === $userid) {
            self::delete_blueprints($userid);
        }
    }

    /**
     * Deletes private blueprints. Shared ones belong to the institution and only lose the name of their author.
     *
     * @param int $userid The user.
     */
    private static function delete_blueprints(int $userid): void {
        global $DB;
        $DB->delete_records('local_coursearchitect_tpl', ['userid' => $userid, 'ispublic' => 0]);
        $DB->set_field('local_coursearchitect_tpl', 'userid', 0, ['userid' => $userid]);
    }
}
