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
 * Event: a draft was requested from the AI subsystem.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\event;

/**
 * A draft was requested from the AI subsystem.
 */
class draft_generated extends \core\event\base {
    #[\Override]
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'local_coursearchitect_logs';
    }

    #[\Override]
    public static function get_name(): string {
        return get_string('event_draft_generated', 'local_coursearchitect');
    }

    #[\Override]
    public function get_description(): string {
        return "The user with id '$this->userid' requested an AI draft in the course with id '$this->courseid'.";
    }

    #[\Override]
    public function get_url(): \moodle_url {
        return new \moodle_url('/course/view.php', ['id' => $this->courseid]);
    }

    /**
     * The table is not part of course backups.
     *
     * @return int
     */
    public static function get_objectid_mapping(): int {
        return \core\event\base::NOT_MAPPED;
    }

    /**
     * Nothing in the other data refers to a record.
     *
     * @return bool
     */
    public static function get_other_mapping(): bool {
        return false;
    }
}
