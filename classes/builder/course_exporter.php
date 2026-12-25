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
 * Export of a course as a blueprint.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');

/**
 * Reads the structure of a course. Nothing about people is read.
 */
class course_exporter {
    /** @var int[] Number of activities left out, by the name of their type. */
    private array $skipped = [];

    /**
     * Prepares the export.
     *
     * @param \stdClass $course The course.
     * @param bool $texts Whether descriptions and page contents are included.
     */
    public function __construct(
        /** @var \stdClass The course. */
        private readonly \stdClass $course,
        /** @var bool Whether descriptions and page contents are included. */
        private readonly bool $texts = true
    ) {
    }

    /**
     * Exports the course.
     *
     * @return array The raw blueprint.
     */
    public function export(): array {
        $modinfo = get_fast_modinfo($this->course);
        $items = $this->activities($modinfo);
        $sections = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            if (!empty($section->component) || !$section->uservisible) {
                continue;
            }
            $activities = $this->section_activities($modinfo, (int)$section->section, $items);
            $summary = $this->texts ? (string)$section->summary : '';
            if ((int)$section->section === 0 && !$activities && trim($summary) === '') {
                continue;
            }
            $sections[] = [
                'name' => html_entity_decode(get_section_name($this->course, $section), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'summary' => $summary,
                'activities' => $activities,
            ];
        }
        return [
            'name' => html_entity_decode(format_string($this->course->fullname), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'sections' => $sections,
        ];
    }

    /**
     * Returns a note about the activities that a blueprint cannot hold.
     *
     * @return string[]
     */
    public function get_warnings(): array {
        $names = [];
        foreach ($this->skipped as $name => $count) {
            $names[] = $name . ' (' . $count . ')';
        }
        return $names ? [get_string('warn_skipped', 'local_coursearchitect', implode(', ', $names))] : [];
    }

    /**
     * Collects the activities of a section, including those in its subsections.
     *
     * @param \course_modinfo $modinfo The structure of the course.
     * @param int $number The number of the section.
     * @param array[] $items The exported activities by course module id.
     * @return array[]
     */
    private function section_activities(\course_modinfo $modinfo, int $number, array $items): array {
        $activities = [];
        foreach ($modinfo->sections[$number] ?? [] as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            if (isset($items[$cmid])) {
                $activities[] = $items[$cmid];
            } else if ($cm->modname === 'subsection') {
                $inner = $modinfo->get_section_info_by_component('mod_subsection', (int)$cm->instance);
                if ($inner && $cm->uservisible) {
                    $activities = array_merge($activities, $this->section_activities($modinfo, (int)$inner->section, $items));
                }
            } else if ($cm->uservisible && $cm->modname !== 'qbank') {
                $type = (string)$cm->modfullname;
                $this->skipped[$type] = ($this->skipped[$type] ?? 0) + 1;
            }
        }
        return $activities;
    }

    /**
     * Reads all activities of the supported types with one query per type.
     *
     * @param \course_modinfo $modinfo The structure of the course.
     * @return array[] Activities by course module id.
     */
    private function activities(\course_modinfo $modinfo): array {
        global $DB;
        $items = [];
        $contexts = [];
        foreach (['page' => ', content', 'assign' => ', grade', 'quiz' => '', 'forum' => ''] as $type => $fields) {
            $cms = array_filter($modinfo->get_instances_of($type), fn(\cm_info $cm): bool => $cm->uservisible);
            $records = $cms
                ? $DB->get_records($type, ['course' => $this->course->id], '', 'id, name, intro, introformat' . $fields)
                : [];
            foreach ($cms as $cm) {
                if (!isset($records[$cm->instance])) {
                    continue;
                }
                $items[(int)$cm->id] = $this->activity($type, $cm, $records[$cm->instance]);
                if ($type === 'assign') {
                    $contexts[(int)$cm->context->id] = (int)$cm->id;
                }
            }
        }
        foreach (rubric_builder::read(array_keys($contexts)) as $contextid => $rubric) {
            $items[$contexts[$contextid]]['rubric'] = $rubric;
        }
        return $items;
    }

    /**
     * Exports an activity.
     *
     * @param string $type The type.
     * @param \cm_info $cm The course module.
     * @param \stdClass $record The record of the activity.
     * @return array
     */
    private function activity(string $type, \cm_info $cm, \stdClass $record): array {
        $completion = [
            COMPLETION_TRACKING_NONE => 'none',
            COMPLETION_TRACKING_MANUAL => 'manual',
            COMPLETION_TRACKING_AUTOMATIC => 'auto',
        ];
        return [
            'type' => $type,
            'name' => $record->name,
            'intro' => $this->texts ? self::to_html((string)$record->intro, (int)$record->introformat) : '',
            'content' => $this->texts ? (string)($record->content ?? '') : '',
            'completion' => $completion[(int)$cm->completion] ?? 'none',
            'grade' => max(0, (int)($record->grade ?? 0)),
        ];
    }

    /**
     * Converts a text to HTML without running filters.
     *
     * @param string $text The text.
     * @param int $format The format.
     * @return string
     */
    private static function to_html(string $text, int $format): string {
        return $format === (int)FORMAT_HTML ? $text : format_text($text, $format, ['filter' => false, 'para' => false]);
    }
}
