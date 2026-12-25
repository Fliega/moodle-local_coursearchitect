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
 * Built-in course patterns.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

/**
 * Creates blueprints for common ways of teaching.
 */
class patterns {
    /** @var int Most weeks a pattern can have. */
    public const MAXWEEKS = 52;

    /** @var array[] Items of a week: type and the string that names it. */
    private const PATTERNS = [
        'flipped' => [
            ['page', 'prepare'],
            ['quiz', 'readiness'],
            ['forum', 'questionsforclass'],
            ['assign', 'application'],
        ],
        'lab' => [
            ['page', 'labguide'],
            ['assign', 'labreport'],
            ['quiz', 'weeklyquiz'],
        ],
        'seminar' => [
            ['page', 'casebrief'],
            ['forum', 'casediscussion'],
            ['assign', 'positionpaper'],
        ],
        'compliance' => [
            ['page', 'policy'],
            ['page', 'example'],
            ['quiz', 'knowledgecheck'],
        ],
    ];

    /**
     * Returns the patterns for a menu.
     *
     * @return array[] Key, name and description.
     */
    public static function options(): array {
        $options = [];
        foreach (array_keys(self::PATTERNS) as $key) {
            $options[] = [
                'key' => $key,
                'name' => get_string('pattern_' . $key, 'local_coursearchitect'),
                'description' => get_string('pattern_' . $key . '_desc', 'local_coursearchitect'),
            ];
        }
        return $options;
    }

    /**
     * Creates the blueprint of a pattern.
     *
     * @param string $key The pattern.
     * @param int $weeks Number of sections, used if no topics are given.
     * @param string[] $topics Topics, one per section.
     * @param bool $rubric Whether assignments get the starter rubric.
     * @return array The raw blueprint.
     * @throws \moodle_exception If the pattern does not exist.
     */
    public static function create(string $key, int $weeks, array $topics, bool $rubric): array {
        if (!isset(self::PATTERNS[$key])) {
            throw new \moodle_exception('error_pattern', 'local_coursearchitect');
        }
        $topics = array_values(array_filter(array_map('trim', $topics), fn(string $topic): bool => $topic !== ''));
        $count = max(1, min(self::MAXWEEKS, $topics ? count($topics) : $weeks));
        $sections = [];
        for ($i = 1; $i <= $count; $i++) {
            $topic = $topics[$i - 1] ?? '';
            $string = $key === 'compliance' ? 'unitname' : 'weekname';
            $label = get_string($string, 'local_coursearchitect', $i);
            $activities = [];
            foreach (self::PATTERNS[$key] as [$type, $item]) {
                $activities[] = self::activity(
                    $type,
                    get_string('item_' . $item, 'local_coursearchitect', $topic !== '' ? $topic : $label),
                    get_string('item_' . $item . '_desc', 'local_coursearchitect'),
                    $rubric
                );
            }
            $sections[] = [
                'name' => $topic !== '' ? $label . ': ' . $topic : $label,
                'summary' => \html_writer::tag('p', get_string('pattern_' . $key . '_summary', 'local_coursearchitect')),
                'activities' => $activities,
            ];
        }
        return ['name' => get_string('pattern_' . $key, 'local_coursearchitect'), 'sections' => $sections];
    }

    /**
     * Creates an activity with starter texts.
     *
     * @param string $type The type.
     * @param string $name The name as plain text.
     * @param string $description The description as plain text.
     * @param bool $rubric Whether an assignment gets the starter rubric.
     * @return array
     */
    public static function activity(string $type, string $name, string $description, bool $rubric): array {
        return [
            'type' => $type,
            'name' => $name,
            'intro' => $description === '' ? '' : \html_writer::tag('p', s($description)),
            'content' => $type === 'page' ? self::page_content() : '',
            'completion' => 'auto',
            'rubric' => $type === 'assign' && $rubric ? self::starter_rubric() : null,
        ];
    }

    /**
     * Returns the headings and prompts of a new lesson page.
     *
     * @return string HTML.
     */
    public static function page_content(): string {
        $html = '';
        foreach (['outcomes', 'keyideas', 'reflection'] as $part) {
            $html .= \html_writer::tag('h2', get_string('starter_' . $part, 'local_coursearchitect'));
            $html .= \html_writer::tag('p', get_string('starter_' . $part . '_text', 'local_coursearchitect'));
        }
        return $html;
    }

    /**
     * Returns a general rubric with four levels per criterion.
     *
     * @return array
     */
    public static function starter_rubric(): array {
        $criteria = [];
        foreach (['understanding', 'analysis', 'evidence', 'communication'] as $criterion) {
            $levels = [];
            foreach ([0, 1, 2, 3] as $score) {
                $levels[] = [
                    'score' => $score,
                    'definition' => get_string('rubric_' . $criterion . $score, 'local_coursearchitect'),
                ];
            }
            $criteria[] = [
                'description' => get_string('rubric_' . $criterion, 'local_coursearchitect'),
                'levels' => $levels,
            ];
        }
        return ['name' => get_string('rubric_starter', 'local_coursearchitect'), 'criteria' => $criteria];
    }
}
