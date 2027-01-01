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
 * Reading, checking and writing of blueprints.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

/**
 * Checks blueprints from any source and brings them into one form.
 *
 * Patterns, outlines, uploaded files, saved blueprints and AI drafts all pass through normalise(), and so does the
 * selection that comes back from the browser. Nothing else may be handed to the scaffolder.
 */
class blueprint_io {
    /** @var string Marks a JSON file as a blueprint of this plugin. */
    public const FORMAT = 'local_coursearchitect';

    /** @var int Version of the blueprint format. */
    public const VERSION = 1;

    /** @var string[] Types of items a section can hold. "questions" stands for question bank items without a quiz. */
    public const TYPES = ['page', 'assign', 'quiz', 'forum', 'questions'];

    /** @var string[] Levels of Bloom's taxonomy, used as question tags. */
    public const BLOOM = ['Remember', 'Understand', 'Apply', 'Analyze', 'Evaluate', 'Create'];

    /** @var int Largest accepted JSON text in bytes. */
    public const MAXBYTES = 2097152;

    /** @var int Most sections in a blueprint. */
    public const MAXSECTIONS = 104;

    /** @var int Most activities in a blueprint. */
    public const MAXACTIVITIES = 400;

    /** @var int Most questions in a blueprint. */
    public const MAXQUESTIONS = 600;

    /** @var int Most characters in one HTML text. */
    public const MAXHTML = 100000;

    /** @var string Pattern for a "<" that starts no complete tag, as in "n<30" or "a<b". strip_tags() drops the text behind it. */
    public const LONEBRACKET = '~<(?!/?[a-z][^<>]*>|!--)~i';

    /** @var string[] Notes for the person who loaded the blueprint. */
    private array $warnings = [];

    /** @var int Activities accepted so far. */
    private int $activities = 0;

    /** @var int Questions accepted so far. */
    private int $questions = 0;

    /**
     * Reads a JSON text.
     *
     * @param string $json The text.
     * @return array The checked blueprint.
     * @throws \moodle_exception If the text is not a blueprint.
     */
    public function decode(string $json): array {
        if (strlen($json) > self::MAXBYTES) {
            throw new \moodle_exception('error_blueprintsize', 'local_coursearchitect', '', display_size(self::MAXBYTES));
        }
        // Editors on Windows put a byte order mark at the start of the file.
        $data = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $json), true, 24);
        if (!is_array($data) || !isset($data['sections']) || !is_array($data['sections'])) {
            throw new \moodle_exception('error_blueprintformat', 'local_coursearchitect');
        }
        if (isset($data['format']) && $data['format'] !== self::FORMAT) {
            throw new \moodle_exception('error_blueprintformat', 'local_coursearchitect');
        }
        if ((int)($data['version'] ?? self::VERSION) > self::VERSION) {
            throw new \moodle_exception('error_blueprintversion', 'local_coursearchitect');
        }
        return $this->normalise($data);
    }

    /**
     * Writes a blueprint as JSON.
     *
     * @param array $blueprint The blueprint.
     * @return string
     */
    public static function encode(array $blueprint): string {
        return json_encode(
            $blueprint,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        );
    }

    /**
     * Returns the notes collected by normalise().
     *
     * @return string[]
     */
    public function get_warnings(): array {
        return array_values(array_unique($this->warnings));
    }

    /**
     * Checks a blueprint, cleans all texts and drops what cannot be used.
     *
     * @param array $data The data.
     * @return array The blueprint in its full form.
     * @throws \moodle_exception If no section is left.
     */
    public function normalise(array $data): array {
        $sections = [];
        foreach (self::items($data['sections'] ?? []) as $section) {
            if (count($sections) >= self::MAXSECTIONS) {
                $this->warnings[] = get_string('warn_sectionlimit', 'local_coursearchitect', self::MAXSECTIONS);
                break;
            }
            $sections[] = $this->section($section, count($sections) + 1);
        }
        if (!$sections) {
            throw new \moodle_exception('error_nosections', 'local_coursearchitect');
        }
        return [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'name' => self::line($data['name'] ?? ''),
            'sections' => $sections,
        ];
    }

    /**
     * Counts the parts of a blueprint.
     *
     * @param array $blueprint The blueprint.
     * @return int[] Numbers of sections, activities, rubrics and questions.
     */
    public static function count(array $blueprint): array {
        $counts = ['sections' => count($blueprint['sections']), 'activities' => 0, 'rubrics' => 0, 'questions' => 0];
        foreach ($blueprint['sections'] as $section) {
            foreach ($section['activities'] as $activity) {
                $counts['activities'] += $activity['type'] === 'questions' ? 0 : 1;
                $counts['rubrics'] += $activity['rubric'] ? 1 : 0;
                $counts['questions'] += count($activity['questions']);
            }
        }
        return $counts;
    }

    /**
     * Cleans a one-line text such as a name.
     *
     * @param mixed $value The value.
     * @param int $max Most characters.
     * @return string
     */
    public static function line(mixed $value, int $max = 255): string {
        $text = self::plain($value, $max * 4);
        $text = preg_replace(self::LONEBRACKET, '< ', $text);
        $text = trim(preg_replace('/\s+/u', ' ', clean_param($text, PARAM_TEXT)));
        return trim(\core_text::substr($text, 0, $max));
    }

    /**
     * Shortens a plain text at the end of a word. The function of Moodle expects HTML and drops a "<".
     *
     * @param string $text The text.
     * @param int $max Most characters, with the dots at the end.
     * @return string
     */
    public static function shorten(string $text, int $max): string {
        if (\core_text::strlen($text) <= $max) {
            return $text;
        }
        $start = \core_text::substr($text, 0, $max - 3);
        $space = \core_text::strrpos($start, ' ');
        return rtrim($space ? \core_text::substr($start, 0, $space) : $start) . '...';
    }

    /**
     * Cleans a plain text that is escaped when it is shown.
     *
     * @param mixed $value The value.
     * @param int $max Most characters.
     * @return string
     */
    public static function plain(mixed $value, int $max = 2000): string {
        if (!is_scalar($value) || is_bool($value)) {
            return '';
        }
        $text = fix_utf8((string)$value);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        return trim(\core_text::substr($text, 0, $max));
    }

    /**
     * Cleans an HTML text.
     *
     * @param mixed $value The value.
     * @return string
     */
    public static function html(mixed $value): string {
        $text = self::plain($value, self::MAXHTML);
        if ($text === '') {
            return '';
        }
        // Files do not travel with a blueprint, so their placeholders would show as broken images and links.
        $text = preg_replace('/<(img|source|track|embed)\b[^>]*@@PLUGINFILE@@[^>]*>/i', '', $text);
        $text = preg_replace('/\s(href|src|poster)\s*=\s*(["\'])@@PLUGINFILE@@.*?\2/i', '', $text);
        return trim(clean_text($text, FORMAT_HTML));
    }

    /**
     * Checks a section.
     *
     * @param mixed $data The data.
     * @param int $number The position, used for the name of unnamed sections.
     * @return array
     */
    private function section(mixed $data, int $number): array {
        $data = is_array($data) ? $data : [];
        $name = self::line($data['name'] ?? '');
        $activities = [];
        foreach (self::items($data['activities'] ?? []) as $item) {
            $activity = $this->activity($item);
            if ($activity === null) {
                continue;
            }
            if ($this->activities >= self::MAXACTIVITIES) {
                $this->warnings[] = get_string('warn_activitylimit', 'local_coursearchitect', self::MAXACTIVITIES);
                break;
            }
            $this->activities++;
            $activities[] = $activity;
        }
        return [
            'name' => $name !== '' ? $name : get_string('sectionnumbered', 'local_coursearchitect', $number),
            'summary' => self::html($data['summary'] ?? ''),
            'target' => max(0, (int)(is_scalar($data['target'] ?? 0) ? $data['target'] ?? 0 : 0)),
            'activities' => $activities,
        ];
    }

    /**
     * Checks an activity.
     *
     * @param mixed $data The data.
     * @return array|null Null if the type is not supported.
     */
    private function activity(mixed $data): ?array {
        $type = is_array($data) ? self::plain($data['type'] ?? '', 40) : '';
        if (!in_array($type, self::TYPES, true)) {
            $this->warnings[] = get_string('warn_type', 'local_coursearchitect', $type === '' ? '-' : $type);
            return null;
        }
        $name = self::line($data['name'] ?? '');
        $completion = self::plain($data['completion'] ?? 'auto', 10);
        $grade = is_numeric($data['grade'] ?? null) ? (int)$data['grade'] : 0;
        $activity = [
            'type' => $type,
            'name' => $name !== '' ? $name : self::typename($type),
            'intro' => self::html($data['intro'] ?? ''),
            'content' => $type === 'page' ? self::html($data['content'] ?? '') : '',
            'completion' => in_array($completion, ['auto', 'manual', 'none'], true) ? $completion : 'auto',
            'grade' => $type === 'assign' && $grade > 0 ? min($grade, 1000) : 0,
            'rubric' => $type === 'assign' ? $this->rubric($data['rubric'] ?? null, $name) : null,
            'questions' => [],
        ];
        if ($type === 'assign' && !$activity['grade']) {
            $activity['grade'] = 100;
        }
        if ($type === 'quiz' || $type === 'questions') {
            $activity['questions'] = $this->questions($data['questions'] ?? []);
        }
        // A group of question bank items without a question has no content at all.
        return $type === 'questions' && !$activity['questions'] ? null : $activity;
    }

    /**
     * Returns the name of a type.
     *
     * @param string $type One of the types.
     * @return string
     */
    public static function typename(string $type): string {
        return $type === 'questions'
            ? get_string('type_questions', 'local_coursearchitect')
            : get_string('modulename', 'mod_' . $type);
    }

    /**
     * Checks a rubric.
     *
     * @param mixed $data The data.
     * @param string $name The name of the assignment, used in notes.
     * @return array|null Null if there is no usable rubric.
     */
    private function rubric(mixed $data, string $name): ?array {
        if (!is_array($data) || empty($data['criteria'])) {
            return null;
        }
        $criteria = [];
        foreach (array_slice(self::items($data['criteria']), 0, 12) as $item) {
            $criterion = $this->criterion($item);
            if ($criterion) {
                $criteria[] = $criterion;
            }
        }
        if (!$criteria) {
            $this->warnings[] = get_string('warn_rubric', 'local_coursearchitect', $name);
            return null;
        }
        $title = self::line($data['name'] ?? '');
        return [
            'name' => $title !== '' ? $title : get_string('rubric', 'gradingform_rubric'),
            'criteria' => $criteria,
        ];
    }

    /**
     * Checks a criterion of a rubric.
     *
     * @param mixed $data The data.
     * @return array|null Null if it has no description or fewer than two different scores.
     */
    private function criterion(mixed $data): ?array {
        if (!is_array($data)) {
            return null;
        }
        $description = self::plain($data['description'] ?? '', 1000);
        $levels = [];
        foreach (array_slice(self::items($data['levels'] ?? []), 0, 8) as $level) {
            $score = is_array($level) ? $level['score'] ?? null : null;
            $definition = is_array($level) ? self::plain($level['definition'] ?? '', 1000) : '';
            if (!is_numeric($score) || $score < 0 || $score > 1000 || $definition === '') {
                continue;
            }
            $score = round((float)$score, 2);
            $levels[(string)$score] = ['score' => $score, 'definition' => $definition];
        }
        if ($description === '' || count($levels) < 2) {
            return null;
        }
        usort($levels, fn(array $a, array $b): int => $a['score'] <=> $b['score']);
        return ['description' => $description, 'levels' => $levels];
    }

    /**
     * Checks a list of questions.
     *
     * @param mixed $data The data.
     * @return array[]
     */
    private function questions(mixed $data): array {
        $questions = [];
        foreach (self::items($data) as $item) {
            if ($this->questions >= self::MAXQUESTIONS) {
                $this->warnings[] = get_string('warn_questionlimit', 'local_coursearchitect', self::MAXQUESTIONS);
                break;
            }
            $question = is_array($item) ? $this->question($item) : null;
            if (!$question) {
                $this->warnings[] = get_string('warn_question', 'local_coursearchitect');
                continue;
            }
            $this->questions++;
            $questions[] = $question;
        }
        return $questions;
    }

    /**
     * Checks a question.
     *
     * @param array $data The data.
     * @return array|null Null if the question cannot be answered.
     */
    private function question(array $data): ?array {
        $type = self::plain($data['type'] ?? '', 20);
        $text = self::html($data['text'] ?? '');
        if (!in_array($type, ['multichoice', 'shortanswer'], true) || html_to_text($text, 0) === '') {
            return null;
        }
        $answers = [];
        foreach (array_slice(self::items($data['answers'] ?? []), 0, 10) as $answer) {
            $answer = is_array($answer) ? $answer : ['text' => $answer, 'correct' => $type === 'shortanswer'];
            $answertext = self::plain($answer['text'] ?? '', 1000);
            if ($answertext === '' || isset($answers[$answertext])) {
                continue;
            }
            $answers[$answertext] = [
                'text' => $answertext,
                'correct' => $type === 'shortanswer' || filter_var($answer['correct'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'feedback' => self::plain($answer['feedback'] ?? '', 2000),
            ];
        }
        $right = count(array_filter($answers, fn(array $answer): bool => $answer['correct']));
        // Five right answers are the most that can share the mark in fractions Moodle knows.
        if (!$right || ($type === 'multichoice' && (count($answers) < 2 || $right === count($answers) || $right > 5))) {
            return null;
        }
        $name = self::line($data['name'] ?? '');
        $bloom = ucfirst(strtolower(self::plain($data['bloom'] ?? '', 20)));
        $bloom = $bloom === 'Analyse' ? 'Analyze' : $bloom;
        return [
            'type' => $type,
            'name' => $name !== '' ? $name : self::line(self::shorten(trim(html_to_text($text, 0)), 80)),
            'text' => $text,
            'bloom' => in_array($bloom, self::BLOOM, true) ? $bloom : '',
            'feedback' => self::plain($data['feedback'] ?? '', 2000),
            'answers' => array_values($answers),
        ];
    }

    /**
     * Returns the items of a list, or nothing if the value is not a list.
     *
     * @param mixed $value The value.
     * @return array
     */
    private static function items(mixed $value): array {
        return is_array($value) ? array_values($value) : [];
    }
}
