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
 * Texts and activities of a course for the audit.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\audit;

/**
 * Loads everything the scanners need with one query per activity type, limited to what the current user may see.
 */
class course_content {
    /** @var \course_modinfo The structure of the course. */
    public readonly \course_modinfo $modinfo;

    /** @var \cm_info[] Visible activities by id. */
    private array $cms = [];

    /** @var int[] Top level section of each section number. */
    private array $parents = [];

    /** @var array[]|null Texts, loaded on first use. */
    private ?array $texts = null;

    /** @var bool Whether the user can edit sections. */
    private readonly bool $canedit;

    /**
     * Reads the structure of the course.
     *
     * @param \stdClass $course The course.
     */
    public function __construct(
        /** @var \stdClass The course. */
        public readonly \stdClass $course
    ) {
        $this->modinfo = get_fast_modinfo($course);
        $this->canedit = has_capability('moodle/course:update', \context_course::instance($course->id));
        foreach ($this->modinfo->get_section_info_all() as $number => $section) {
            $this->parents[$number] = (int)$section->id;
        }
        foreach ($this->modinfo->get_instances_of('subsection') as $cm) {
            $inner = $this->modinfo->get_section_info_by_component('mod_subsection', (int)$cm->instance);
            if ($inner) {
                $this->parents[(int)$inner->section] = (int)$cm->section;
            }
        }
        foreach ($this->modinfo->get_cms() as $cm) {
            if ($cm->uservisible && !$cm->deletioninprogress && $cm->modname !== 'subsection' && $cm->modname !== 'qbank') {
                $this->cms[(int)$cm->id] = $cm;
            }
        }
    }

    /**
     * Returns the activities the user can see.
     *
     * @return \cm_info[]
     */
    public function cms(): array {
        return $this->cms;
    }

    /**
     * Returns the sections the user can see, without subsections.
     *
     * @return \section_info[]
     */
    public function sections(): array {
        return array_filter(
            $this->modinfo->get_section_info_all(),
            fn(\section_info $section): bool => empty($section->component) && $section->uservisible
        );
    }

    /**
     * Returns the top level section of an activity.
     *
     * @param \cm_info $cm The activity.
     * @return int The id of the section.
     */
    public function section_of(\cm_info $cm): int {
        return $this->parents[(int)$cm->sectionnum] ?? 0;
    }

    /**
     * Returns the name of an activity as plain text.
     *
     * @param \cm_info $cm The activity.
     * @return string
     */
    public static function name(\cm_info $cm): string {
        return html_entity_decode($cm->get_formatted_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Returns the address of the settings of an activity.
     *
     * @param \cm_info $cm The activity.
     * @return \moodle_url|null Null if the user cannot change them.
     */
    public static function edit_url(\cm_info $cm): ?\moodle_url {
        return has_capability('moodle/course:manageactivities', $cm->context)
            ? new \moodle_url('/course/modedit.php', ['update' => $cm->id])
            : null;
    }

    /**
     * Returns all texts of the course.
     *
     * @return array[] Each with html, sectionid, item, url, and cmid (0 for sections).
     */
    public function texts(): array {
        if ($this->texts === null) {
            $this->texts = array_merge($this->section_texts(), $this->activity_texts(), $this->book_texts());
        }
        return $this->texts;
    }

    /**
     * Returns the summaries of the sections.
     *
     * @return array[]
     */
    private function section_texts(): array {
        $texts = [];
        foreach ($this->sections() as $section) {
            $texts[] = [
                'html' => (string)$section->summary,
                'sectionid' => (int)$section->id,
                'item' => html_entity_decode(get_section_name($this->course, $section), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'url' => $this->canedit ? new \moodle_url('/course/editsection.php', ['id' => $section->id]) : null,
                'cmid' => 0,
            ];
        }
        return $texts;
    }

    /**
     * Returns the descriptions of all activities and the contents of pages.
     *
     * @return array[]
     */
    private function activity_texts(): array {
        global $DB;
        $texts = [];
        $bytype = [];
        foreach ($this->cms as $cm) {
            $bytype[$cm->modname][] = $cm;
        }
        foreach ($bytype as $type => $cms) {
            if (!plugin_supports('mod', $type, FEATURE_MOD_INTRO, true)) {
                continue;
            }
            $fields = 'id, intro' . ($type === 'page' ? ', content' : '');
            $records = $DB->get_records($type, ['course' => $this->course->id], '', $fields);
            foreach ($cms as $cm) {
                $record = $records[$cm->instance] ?? null;
                foreach ($record ? array_filter([$record->intro, $record->content ?? '']) : [] as $html) {
                    $texts[] = $this->text($cm, (string)$html, self::edit_url($cm));
                }
            }
        }
        return $texts;
    }

    /**
     * Returns the chapters of books.
     *
     * @return array[]
     */
    private function book_texts(): array {
        global $DB;
        $books = [];
        foreach ($this->cms as $cm) {
            if ($cm->modname === 'book') {
                $books[(int)$cm->instance] = $cm;
            }
        }
        if (!$books) {
            return [];
        }
        $texts = [];
        $chapters = $DB->get_recordset_list('book_chapters', 'bookid', array_keys($books), 'bookid, pagenum');
        foreach ($chapters as $chapter) {
            $cm = $books[(int)$chapter->bookid];
            if ($chapter->hidden && !has_capability('mod/book:viewhiddenchapters', $cm->context)) {
                continue;
            }
            $url = has_capability('mod/book:edit', $cm->context)
                ? new \moodle_url('/mod/book/edit.php', ['cmid' => $cm->id, 'id' => $chapter->id])
                : null;
            $text = $this->text($cm, (string)$chapter->content, $url);
            $text['item'] .= ': ' . html_entity_decode(format_string($chapter->title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $texts[] = $text;
        }
        $chapters->close();
        return $texts;
    }

    /**
     * Creates the entry for a text of an activity.
     *
     * @param \cm_info $cm The activity.
     * @param string $html The text.
     * @param \moodle_url|null $url Where it can be edited.
     * @return array
     */
    private function text(\cm_info $cm, string $html, ?\moodle_url $url): array {
        return [
            'html' => $html,
            'sectionid' => $this->section_of($cm),
            'item' => self::name($cm),
            'url' => $url,
            'cmid' => (int)$cm->id,
        ];
    }
}
