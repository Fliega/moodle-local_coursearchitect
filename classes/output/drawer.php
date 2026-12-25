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
 * Data of the drawer.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\output;

use local_coursearchitect\ai\availability;
use local_coursearchitect\builder\blueprint_io;
use local_coursearchitect\builder\course_scaffolder;
use local_coursearchitect\builder\library;
use local_coursearchitect\builder\operation_log;
use local_coursearchitect\builder\patterns;

/**
 * Collects what the drawer shows before anything is loaded.
 */
class drawer implements \renderable, \templatable {
    /**
     * Prepares the drawer.
     *
     * @param \stdClass $course The course.
     */
    public function __construct(
        /** @var \stdClass The course. */
        private readonly \stdClass $course
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $context = \context_course::instance($this->course->id);
        $status = availability::status($context);
        $available = $status === availability::AVAILABLE;
        $undo = operation_log::undoable((int)$this->course->id);
        $counts = $undo ? json_decode((string)$undo->summaryjson, true)['counts'] ?? [] : [];
        return [
            'courseid' => (int)$this->course->id,
            'contextid' => (int)$context->id,
            'patterns' => patterns::options(),
            'maxweeks' => patterns::MAXWEEKS,
            'maxbytes' => blueprint_io::MAXBYTES,
            'canshare' => library::can_share((int)$this->course->category),
            'cansharesite' => library::can_share(0),
            'completionoff' => !(new \completion_info($this->course))->is_enabled(),
            'followscompletion' => course_scaffolder::follows_completion($this->course),
            'showai' => $status !== availability::NOPERMISSION && $status !== availability::DISABLED,
            'ai' => [
                'available' => $available,
                'notice' => $available ? '' : get_string('ainotice_' . $status, 'local_coursearchitect'),
                'needspolicy' => $available && !availability::policy_accepted(),
                'policy' => $available ? get_string('userpolicy', 'core_ai') : '',
                'syllabuslimit' => (int)get_config('local_coursearchitect', 'syllabuslimit'),
            ],
            'canaudit' => has_capability('local/coursearchitect:audit', $context),
            'undo' => $undo ? [
                'logid' => (int)$undo->id,
                'summary' => get_string('undosummary', 'local_coursearchitect', [
                    'time' => userdate($undo->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
                    'counts' => get_string('counts', 'local_coursearchitect', $counts),
                ]),
            ] : false,
        ];
    }
}
