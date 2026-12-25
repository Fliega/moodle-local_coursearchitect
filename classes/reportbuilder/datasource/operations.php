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
 * Report builder source for operations.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\reportbuilder\datasource;

use core_course\reportbuilder\local\entities\course_category;
use core_reportbuilder\datasource;
use core_reportbuilder\local\entities\course;
use core_reportbuilder\local\entities\user;
use local_coursearchitect\reportbuilder\local\entities\operation;

/**
 * Lists who created what in which course.
 */
class operations extends datasource {
    #[\Override]
    public static function get_name(): string {
        return get_string('report_source', 'local_coursearchitect');
    }

    #[\Override]
    protected function initialise(): void {
        $operation = new operation();
        $alias = $operation->get_table_alias('local_coursearchitect_logs');
        $this->set_main_table('local_coursearchitect_logs', $alias);
        $this->add_entity($operation);

        $course = new course();
        $coursealias = $course->get_table_alias('course');
        $coursejoin = "JOIN {course} {$coursealias} ON {$coursealias}.id = {$alias}.courseid";
        $this->add_entity($course->add_join($coursejoin));

        $category = new course_category();
        $categoryalias = $category->get_table_alias('course_categories');
        $this->add_entity($category->add_joins([
            $coursejoin,
            "LEFT JOIN {course_categories} {$categoryalias} ON {$categoryalias}.id = {$coursealias}.category",
        ]));

        $user = new user();
        $useralias = $user->get_table_alias('user');
        $this->add_entity($user->add_join("LEFT JOIN {user} {$useralias} ON {$useralias}.id = {$alias}.userid"));

        $this->add_all_from_entities();
    }

    #[\Override]
    public function get_default_columns(): array {
        return [
            'course:fullname',
            'user:fullname',
            'operation:action',
            'operation:activities',
            'operation:questions',
            'operation:timecreated',
            'operation:timeundone',
        ];
    }

    #[\Override]
    public function get_default_filters(): array {
        return ['operation:action', 'operation:timecreated'];
    }

    #[\Override]
    public function get_default_conditions(): array {
        return [];
    }

    /**
     * Returns the order of the rows.
     *
     * @return int[]
     */
    public function get_default_column_sorting(): array {
        return ['operation:timecreated' => SORT_DESC];
    }
}
