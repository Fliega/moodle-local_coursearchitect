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
 * Report builder entity for operations.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use local_coursearchitect\builder\operation_log;

/**
 * Columns and filters for the operations in courses.
 */
class operation extends base {
    #[\Override]
    protected function get_default_tables(): array {
        return ['local_coursearchitect_logs'];
    }

    #[\Override]
    protected function get_default_entity_title(): \lang_string {
        return new \lang_string('report_operation', 'local_coursearchitect');
    }

    #[\Override]
    public function initialise(): base {
        foreach ($this->columns() as $column) {
            $this->add_column($column);
        }
        foreach ($this->filters() as $filter) {
            $this->add_filter($filter)->add_condition($filter);
        }
        return $this;
    }

    /**
     * Returns the names of the actions.
     *
     * @return string[]
     */
    public static function actions(): array {
        return [
            operation_log::SCAFFOLD => get_string('action_scaffold', 'local_coursearchitect'),
            operation_log::AIDRAFT => get_string('action_aidraft', 'local_coursearchitect'),
        ];
    }

    /**
     * Returns the columns.
     *
     * @return column[]
     */
    private function columns(): array {
        $alias = $this->get_table_alias('local_coursearchitect_logs');
        $name = $this->get_entity_name();
        $columns = [];
        $columns[] = (new column('action', new \lang_string('report_action', 'local_coursearchitect'), $name))
            ->add_joins($this->get_joins())
            ->add_field("{$alias}.actiontype")
            ->set_is_sortable(true)
            ->add_callback(fn(?string $value): string => self::actions()[$value] ?? (string)$value);
        foreach (['sections', 'activities', 'rubrics', 'questions'] as $count) {
            $columns[] = (new column($count, new \lang_string('report_' . $count, 'local_coursearchitect'), $name))
                ->add_joins($this->get_joins())
                ->set_type(column::TYPE_LONGTEXT)
                ->add_field("{$alias}.summaryjson")
                ->add_callback(fn(?string $json): string =>
                    (string)(json_decode((string)$json, true)['counts'][$count] ?? ''));
        }
        foreach (['timecreated', 'timeundone'] as $time) {
            $columns[] = (new column($time, new \lang_string('report_' . $time, 'local_coursearchitect'), $name))
                ->add_joins($this->get_joins())
                ->set_type(column::TYPE_TIMESTAMP)
                ->add_field("CASE WHEN {$alias}.{$time} = 0 THEN NULL ELSE {$alias}.{$time} END", $time)
                ->set_is_sortable(true)
                ->add_callback([format::class, 'userdate']);
        }
        return $columns;
    }

    /**
     * Returns the filters.
     *
     * @return filter[]
     */
    private function filters(): array {
        $alias = $this->get_table_alias('local_coursearchitect_logs');
        $name = $this->get_entity_name();
        $title = new \lang_string('report_action', 'local_coursearchitect');
        $created = new \lang_string('report_timecreated', 'local_coursearchitect');
        return [
            (new filter(select::class, 'action', $title, $name, "{$alias}.actiontype"))
                ->add_joins($this->get_joins())
                ->set_options_callback([self::class, 'actions']),
            (new filter(date::class, 'timecreated', $created, $name, "{$alias}.timecreated"))
                ->add_joins($this->get_joins()),
        ];
    }
}
