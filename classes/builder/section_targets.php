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
 * Matching of blueprint sections with sections of a course.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

/**
 * Finds the course sections that a blueprint can fill.
 */
class section_targets {
    /** @var \section_info[] Sections that can be filled, by id. */
    private array $sections = [];

    /** @var \course_modinfo The structure of the course. */
    private \course_modinfo $modinfo;

    /**
     * Reads the sections of a course.
     *
     * @param \stdClass $course The course.
     */
    public function __construct(
        /** @var \stdClass The course. */
        private readonly \stdClass $course
    ) {
        $this->modinfo = get_fast_modinfo($course);
        foreach ($this->modinfo->get_section_info_all() as $section) {
            // Subsections belong to an activity and are not offered.
            if (empty($section->component) && $section->uservisible) {
                $this->sections[(int)$section->id] = $section;
            }
        }
    }

    /**
     * Returns the sections for the menu in the preview.
     *
     * @return array[] Id and name of each section.
     */
    public function options(): array {
        $options = [];
        foreach ($this->sections as $id => $section) {
            $options[] = [
                'id' => $id,
                'name' => html_entity_decode(get_section_name($this->course, $section), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ];
        }
        return $options;
    }

    /**
     * Returns a section.
     *
     * @param int $id The id of the section.
     * @return \section_info|null Null if the section is not in the course.
     */
    public function get(int $id): ?\section_info {
        return $this->sections[$id] ?? null;
    }

    /**
     * Suggests a section of the course for each section of a blueprint.
     *
     * A section with the same name or the same "Week 2" at the start comes first. The rest fills sections that are still
     * empty and unnamed, as in a new course, and then becomes new sections.
     *
     * @param array $blueprint The blueprint.
     * @return array The blueprint with targets.
     */
    public function suggest(array $blueprint): array {
        $names = [];
        $empty = [];
        foreach ($this->sections as $id => $section) {
            if ((int)$section->section === 0) {
                continue;
            }
            if ((string)$section->name !== '') {
                $names[$id] = (string)$section->name;
            } else if (empty($this->modinfo->sections[$section->section]) && trim((string)$section->summary) === '') {
                $empty[] = $id;
            }
        }
        foreach ($blueprint['sections'] as $i => $item) {
            $match = $this->match($item['name'], $names);
            unset($names[$match]);
            $blueprint['sections'][$i]['target'] = $match;
        }
        foreach ($blueprint['sections'] as $i => $item) {
            if (!$item['target']) {
                $blueprint['sections'][$i]['target'] = (int)array_shift($empty);
            }
        }
        return $blueprint;
    }

    /**
     * Finds the section with a matching name.
     *
     * @param string $name The name in the blueprint.
     * @param string[] $names Names of the free sections by id.
     * @return int The id, or 0.
     */
    private function match(string $name, array $names): int {
        foreach ([fn(string $text): string => $text, [self::class, 'numbered']] as $key) {
            $wanted = $key(self::fold($name));
            foreach ($names as $id => $other) {
                if ($wanted !== '' && $wanted === $key(self::fold($other))) {
                    return $id;
                }
            }
        }
        return 0;
    }

    /**
     * Returns the start of names such as "week 2: membranes".
     *
     * @param string $name The name in lower case.
     * @return string "week 2", or an empty string.
     */
    private static function numbered(string $name): string {
        return preg_match('/^(\p{L}+ \d+)(?![\d.])/u', $name, $matches) ? $matches[1] : '';
    }

    /**
     * Brings a name into a form that can be compared.
     *
     * @param string $name The name.
     * @return string
     */
    private static function fold(string $name): string {
        return trim(preg_replace('/\s+/u', ' ', \core_text::strtolower($name)));
    }
}
