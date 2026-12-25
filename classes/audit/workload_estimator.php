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
 * Estimate of the workload of learners.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\audit;

/**
 * Adds up reading time and working time per section.
 */
class workload_estimator {
    /** @var int[] Minutes per activity type. */
    private readonly array $minutes;

    /** @var int Words read per minute. */
    private readonly int $speed;

    /** @var int Minutes above which a section counts as overloaded. */
    private readonly int $limit;

    /**
     * Reads the settings.
     */
    public function __construct() {
        $config = get_config('local_coursearchitect');
        $this->speed = max(50, (int)($config->readingspeed ?? 200));
        $this->limit = max(1, (int)($config->overloadminutes ?? 480));
        $minutes = [];
        preg_match_all('/^\s*([a-z][a-z0-9_]*)\s*=\s*(\d{1,5})\s*$/m', (string)($config->activityminutes ?? ''), $matches);
        foreach ($matches[1] as $i => $type) {
            $minutes[$type] = (int)$matches[2][$i];
        }
        $this->minutes = $minutes;
    }

    /**
     * Estimates all sections.
     *
     * @param course_content $content The content of the course.
     * @return array[] Words, minutes and level per section, by section id.
     */
    public function estimate(course_content $content): array {
        $sections = [];
        foreach ($content->sections() as $section) {
            $sections[(int)$section->id] = [
                'name' => html_entity_decode(get_section_name($content->course, $section), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'words' => 0,
                'activityminutes' => 0,
            ];
        }
        foreach ($content->texts() as $text) {
            if (isset($sections[$text['sectionid']])) {
                $sections[$text['sectionid']]['words'] += count_words($text['html'], FORMAT_HTML);
            }
        }
        foreach ($content->cms() as $cm) {
            $id = $content->section_of($cm);
            if (isset($sections[$id])) {
                $sections[$id]['activityminutes'] += $this->minutes[$cm->modname] ?? 0;
            }
        }
        return array_map([$this, 'summarise'], $sections);
    }

    /**
     * Adds totals and labels.
     *
     * @param array $section Words and minutes of activities.
     * @return array
     */
    private function summarise(array $section): array {
        $reading = (int)ceil($section['words'] / $this->speed);
        $total = $reading + $section['activityminutes'];
        return $section + [
            'readingminutes' => $reading,
            'totalminutes' => $total,
            'readingtime' => self::duration($reading),
            'activitytime' => self::duration($section['activityminutes']),
            'totaltime' => self::duration($total),
            'percent' => min(100, (int)round(100 * $total / $this->limit)),
            'overloaded' => $total > $this->limit,
        ];
    }

    /**
     * Returns the limit as a text.
     *
     * @return string
     */
    public function limit(): string {
        return self::duration($this->limit);
    }

    /**
     * Writes minutes as hours and minutes.
     *
     * @param int $minutes The minutes.
     * @return string
     */
    public static function duration(int $minutes): string {
        return get_string('duration', 'local_coursearchitect', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]);
    }
}
