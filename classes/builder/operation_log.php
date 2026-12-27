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
 * Log of operations.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

/**
 * Reads and writes the log table.
 */
class operation_log {
    /** @var string Items were created in a course. */
    public const SCAFFOLD = 'scaffold';

    /** @var string A draft was requested from the AI subsystem. */
    public const AIDRAFT = 'aidraft';

    /**
     * Adds an entry for the current user.
     *
     * @param int $courseid The course.
     * @param string $action One of the constants of this class.
     * @param array $summary Ids and numbers, never texts.
     * @return int The id of the entry.
     */
    public static function add(int $courseid, string $action, array $summary): int {
        global $DB, $USER;
        return $DB->insert_record('local_coursearchitect_logs', (object)[
            'courseid' => $courseid,
            'userid' => $USER->id,
            'actiontype' => $action,
            'summaryjson' => json_encode($summary, JSON_THROW_ON_ERROR),
            'timecreated' => \core\di::get(\core\clock::class)->time(),
            'timeundone' => 0,
        ]);
    }

    /**
     * Returns the result of a scaffold that the current user requests once more, for example after a lost answer.
     *
     * @param int $courseid The course.
     * @param string $requestid Id of the request, empty if the caller does not use one.
     * @return array|null Log id, numbers and warnings, or null if it has not been carried out or was undone.
     */
    public static function repeated(int $courseid, string $requestid): ?array {
        global $DB, $USER;
        if ($requestid === '') {
            return null;
        }
        $records = $DB->get_records_select(
            'local_coursearchitect_logs',
            'courseid = :courseid AND userid = :userid AND actiontype = :action AND timeundone = 0 AND timecreated > :since',
            [
                'courseid' => $courseid,
                'userid' => $USER->id,
                'action' => self::SCAFFOLD,
                'since' => \core\di::get(\core\clock::class)->time() - DAYSECS,
            ],
            'id DESC',
            'id, summaryjson'
        );
        foreach ($records as $record) {
            $summary = json_decode((string)$record->summaryjson, true);
            if (($summary['request'] ?? '') === $requestid) {
                return [
                    'logid' => (int)$record->id,
                    'counts' => $summary['counts'],
                    'warnings' => array_values(array_unique($summary['warnings'])),
                ];
            }
        }
        return null;
    }

    /**
     * Returns the last scaffold of the current user in a course if it can still be undone.
     *
     * @param int $courseid The course.
     * @return \stdClass|null
     */
    public static function undoable(int $courseid): ?\stdClass {
        global $DB, $USER;
        $since = \core\di::get(\core\clock::class)->time() - (int)get_config('local_coursearchitect', 'undohours') * HOURSECS;
        $records = $DB->get_records_select(
            'local_coursearchitect_logs',
            'courseid = :courseid AND userid = :userid AND actiontype = :action AND timeundone = 0 AND timecreated > :since',
            ['courseid' => $courseid, 'userid' => $USER->id, 'action' => self::SCAFFOLD, 'since' => $since],
            'timecreated DESC, id DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * Counts the AI requests of the current user in the last hour, over all courses.
     *
     * @return int
     */
    public static function recent_drafts(): int {
        global $DB, $USER;
        return $DB->count_records_select(
            'local_coursearchitect_logs',
            'userid = :userid AND actiontype = :action AND timecreated > :since',
            [
                'userid' => $USER->id,
                'action' => self::AIDRAFT,
                'since' => \core\di::get(\core\clock::class)->time() - HOURSECS,
            ]
        );
    }
}
