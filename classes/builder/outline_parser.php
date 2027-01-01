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
 * Parser for syllabus outlines.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

/**
 * Turns a plain text or Markdown outline into a blueprint.
 *
 * Lines such as "Week 1: Title" or "## Title" start a section, "- Page: Title" adds an activity. Everything else becomes
 * the description of what stands above it.
 */
class outline_parser {
    /** @var int Most characters that are read. */
    public const MAXLENGTH = 200000;

    /** @var string[] Words before a number that start a section, besides any word followed by a number and a colon. */
    private const SECTIONWORDS = 'week|unit|module|topic|session|lecture|chapter|part|section|day|block|woche|einheit|thema'
        . '|kapitel|semaine|chapitre|semana|unidad|tema|settimana|modulo';

    /** @var string[] Words that name an activity type. */
    private const TYPEWORDS = [
        'page' => ['page', 'reading', 'lesson', 'lesson page', 'lecture notes', 'notes', 'text'],
        'assign' => ['assignment', 'essay', 'report', 'lab report', 'project', 'homework', 'deliverable', 'task', 'paper'],
        'quiz' => ['quiz', 'test', 'check', 'exam', 'self-check', 'knowledge check'],
        'forum' => ['forum', 'discussion', 'discussion forum', 'debate'],
    ];

    /** @var array[] Sections found so far. */
    private array $sections = [];

    /** @var string The name of the blueprint. */
    private string $name = '';

    /** @var int|null Indent of the last activity, null if none is open. */
    private ?int $indent = null;

    /** @var string[] Activity types by word. */
    private array $words = [];

    /** @var bool Whether the sections are the items of a plain list. */
    private bool $topiclist = false;

    /** @var bool Whether headings of level two or "Week 1" lines are used for sections. */
    private bool $hassubsections = false;

    /**
     * Prepares the parser.
     *
     * @param bool $rubric Whether assignments get the starter rubric.
     */
    public function __construct(
        /** @var bool Whether assignments get the starter rubric. */
        private readonly bool $rubric = false
    ) {
        foreach (self::TYPEWORDS as $type => $words) {
            // The name of the activity in the current language works as well.
            $words[] = \core_text::strtolower(get_string('modulename', 'mod_' . $type));
            $this->words += array_fill_keys($words, $type);
        }
    }

    /**
     * Parses an outline.
     *
     * @param string $text The outline.
     * @return array The raw blueprint.
     * @throws \moodle_exception If the text has no sections or is too long.
     */
    public function parse(string $text): array {
        if (\core_text::strlen($text) > self::MAXLENGTH) {
            throw new \moodle_exception('error_textlength', 'local_coursearchitect', '', self::MAXLENGTH);
        }
        $this->sections = [];
        $this->name = '';
        $this->indent = null;
        $this->topiclist = false;
        $lines = preg_split('/\R/u', str_replace("\t", '    ', fix_utf8($text)));
        $this->hassubsections = (bool)array_filter($lines, fn(string $line): bool =>
            preg_match('/^##\s/', $line) || $this->numbered_section($line) !== null);
        foreach ($lines as $line) {
            if (trim($line) !== '') {
                $this->line(rtrim($line));
            }
        }
        if (!$this->sections) {
            throw new \moodle_exception('error_outline', 'local_coursearchitect');
        }
        return ['name' => $this->name, 'sections' => array_map([$this, 'finish'], $this->sections)];
    }

    /**
     * Reads one line.
     *
     * @param string $line The line without space at the end.
     */
    private function line(string $line): void {
        $title = $this->section_title($line);
        if ($title !== null) {
            $this->start_section($title);
            return;
        }
        preg_match('/^(\s*)(?:([-*+•]|\d{1,3}[.)])\s+)?(.*)$/u', $line, $matches);
        $indent = strlen($matches[1]);
        $text = self::unformat(preg_replace('/^#+\s+/', '', $matches[3]));
        if ($text === '' || preg_match('/^#\s/', $line)) {
            // The heading above all sections names the blueprint.
            $this->name = $this->name !== '' ? $this->name : self::unformat(ltrim($line, '# '));
            return;
        }
        $activity = $this->activity($text);
        if (!$this->sections) {
            if ($activity === null) {
                $this->first_line($text, $matches[2]);
                return;
            }
            $this->start_section(get_string('sectionnumbered', 'local_coursearchitect', 1));
        } else if ($this->topiclist && $activity === null && $indent === 0 && $matches[2] !== '') {
            $this->start_section($text);
            return;
        }
        $last = array_key_last($this->sections);
        if ($activity !== null) {
            $this->sections[$last]['activities'][] = $activity;
            $this->indent = $indent;
        } else if ($this->indent !== null && $indent > $this->indent) {
            $item = array_key_last($this->sections[$last]['activities']);
            $this->sections[$last]['activities'][$item]['details'][] = $text;
        } else {
            $this->indent = null;
            $this->sections[$last][$matches[2] === '' ? 'paragraphs' : 'points'][] = $text;
        }
    }

    /**
     * Handles a line above the first section.
     *
     * @param string $text The text.
     * @param string $bullet The bullet or number of the line.
     */
    private function first_line(string $text, string $bullet): void {
        if ($bullet !== '' && !$this->hassubsections) {
            // A plain list of topics.
            $this->topiclist = true;
            $this->start_section($text);
        } else if ($this->name === '') {
            $this->name = $text;
        }
    }

    /**
     * Starts a section.
     *
     * @param string $title The title.
     */
    private function start_section(string $title): void {
        $this->indent = null;
        $section = ['name' => $title, 'paragraphs' => [], 'points' => [], 'activities' => []];
        if (\core_text::strlen($title) > 120) {
            // Learning objectives are often written into the same line.
            $section['name'] = blueprint_io::shorten($title, 100);
            $section['paragraphs'][] = $title;
        }
        $this->sections[] = $section;
    }

    /**
     * Returns the title if a line starts a section.
     *
     * @param string $line The line.
     * @return string|null
     */
    private function section_title(string $line): ?string {
        if (preg_match('/^(#{1,6})\s+(.+?)\s*#*$/u', $line, $matches)) {
            $level = strlen($matches[1]);
            return $level === 2 || ($level === 1 && !$this->hassubsections) || $this->numbered_section($matches[2]) !== null
                ? self::unformat($matches[2])
                : null;
        }
        return $this->numbered_section($line);
    }

    /**
     * Returns the title if a line looks like "Week 1: Title".
     *
     * @param string $line The line.
     * @return string|null
     */
    private function numbered_section(string $line): ?string {
        $text = self::unformat(preg_replace('/^#+\s+/', '', $line));
        if (preg_match('/^\s/', $line) || preg_match('/^[-*+•]\s/u', $line)) {
            return null;
        }
        $known = '/^(?:' . self::SECTIONWORDS . ')\s+\d{1,3}\s*(?:$|[:.)\-–—|]\s*)/iu';
        if (preg_match($known, $text)) {
            return $text;
        }
        // Any other word with a number and a colon, unless it names an activity as in "Quiz 1: Cells".
        $other = preg_match('/^(\p{L}{2,20})\s+\d{1,3}\s*:/u', $text, $matches);
        return $other && !$this->is_activity_word($matches[1]) ? $text : null;
    }

    /**
     * Returns the activity if a text looks like "Quiz: Title".
     *
     * @param string $text The text.
     * @return array|null
     */
    private function activity(string $text): ?array {
        if (!preg_match('/^(\p{L}[\p{L} \-]{1,30}?)(\s+\d{1,3})?\s*[:–—]\s*(.*)$/u', $text, $matches)) {
            return null;
        }
        $type = $this->words[\core_text::strtolower($matches[1])] ?? null;
        return $type === null ? null : [
            'type' => $type,
            'name' => $matches[3] !== '' ? $matches[3] : $matches[1] . $matches[2],
            'details' => [],
        ];
    }

    /**
     * Whether a word stands for an activity rather than for a part of the course.
     *
     * @param string $word The word.
     * @return bool
     */
    private function is_activity_word(string $word): bool {
        $word = \core_text::strtolower($word);
        return $word !== 'lesson' && isset($this->words[$word]);
    }

    /**
     * Turns a collected section into a blueprint section.
     *
     * @param array $section The collected section.
     * @return array
     */
    private function finish(array $section): array {
        $summary = implode('', array_map(fn(string $text): string => \html_writer::tag('p', s($text)), $section['paragraphs']));
        if ($section['points']) {
            $summary .= \html_writer::alist(array_map('s', $section['points']));
        }
        return [
            'name' => $section['name'],
            'summary' => $summary,
            'activities' => array_map(
                fn(array $item): array =>
                    patterns::activity($item['type'], $item['name'], implode(' ', $item['details']), $this->rubric),
                $section['activities']
            ),
        ];
    }

    /**
     * Removes the Markdown marks for bold, italic and code text around a line.
     *
     * @param string $text The text.
     * @return string
     */
    private static function unformat(string $text): string {
        return trim(preg_replace('/(\*\*|__|\x60)(.+?)\1/u', '$2', $text));
    }
}
