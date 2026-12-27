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
 * Creation of course content from a blueprint.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

use local_coursearchitect\event\course_scaffolded;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * Creates sections, activities, rubrics and questions in one database transaction.
 */
class course_scaffolder {
    /** @var string[] Course formats that show learners only activities with completion tracking. */
    private const COMPLETIONFORMATS = ['pathway'];

    /** @var string[] Notes for the user. */
    private array $warnings = [];

    /** @var array Ids of everything that was created, needed for undo. */
    private array $created = ['sections' => [], 'cmids' => [], 'questionids' => []];

    /** @var int Number of rubrics created. */
    private int $rubrics = 0;

    /** @var activity_factory Creates the activities. */
    private readonly activity_factory $factory;

    /** @var qbank_builder Creates the questions. */
    private readonly qbank_builder $qbank;

    /** @var \context_course The context of the course. */
    private readonly \context_course $context;

    /**
     * Prepares the scaffolder.
     *
     * @param \stdClass $course The course.
     * @param bool $hidden Whether the new items stay hidden from students.
     * @param bool $linkquestions Whether questions of a quiz are added to it.
     */
    public function __construct(
        /** @var \stdClass The course. */
        private readonly \stdClass $course,
        /** @var bool Whether the new items stay hidden from students. */
        private readonly bool $hidden = true,
        /** @var bool Whether questions of a quiz are added to it. */
        private readonly bool $linkquestions = true
    ) {
        $this->factory = new activity_factory($course);
        $this->qbank = new qbank_builder($course);
        $this->context = \context_course::instance($course->id);
    }

    /**
     * Whether the format of a course works with sections that can be filled.
     *
     * @param \stdClass $course The course.
     * @return bool
     */
    public static function supports(\stdClass $course): bool {
        return (int)$course->id !== (int)SITEID && course_get_format($course)->uses_sections();
    }

    /**
     * Whether the format of a course shows learners only activities with completion tracking.
     *
     * @param \stdClass $course The course.
     * @return bool
     */
    public static function follows_completion(\stdClass $course): bool {
        return in_array($course->format ?? '', self::COMPLETIONFORMATS, true);
    }

    /**
     * Creates the content of a blueprint.
     *
     * @param array $blueprint The blueprint as returned by blueprint_io::normalise().
     * @param string $source Where it came from, for the log.
     * @param string $requestid Id of the request. If it was carried out before, its result is returned and nothing is added.
     * @return array Log id, numbers of created items and warnings.
     */
    public function scaffold(array $blueprint, string $source, string $requestid = ''): array {
        require_capability('moodle/course:update', $this->context);
        require_capability('moodle/course:manageactivities', $this->context);
        if (!self::supports($this->course)) {
            throw new \moodle_exception('error_format', 'local_coursearchitect');
        }
        return course_lock::run(
            'course' . $this->course->id,
            fn(): array => operation_log::repeated((int)$this->course->id, $requestid)
                ?? $this->create_all($blueprint, $source, $requestid)
        );
    }

    /**
     * Creates everything or nothing.
     *
     * @param array $blueprint The blueprint.
     * @param string $source Where it came from.
     * @param string $requestid Id of the request.
     * @return array
     */
    private function create_all(array $blueprint, string $source, string $requestid): array {
        global $DB;
        \core_php_time_limit::raise(600);
        raise_memory_limit(MEMORY_EXTRA);
        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($blueprint['sections'] as $section) {
                $this->create_section($section);
            }
            $counts = [
                'sections' => count(array_filter($this->created['sections'], fn(array $section): bool => $section['new'])),
                'activities' => count($this->created['cmids']),
                'rubrics' => $this->rubrics,
                'questions' => count($this->created['questionids']),
            ];
            if (self::follows_completion($this->course) && !(new \completion_info($this->course))->is_enabled()) {
                $this->warnings[] = get_string('emptypath', 'local_coursearchitect');
            }
            $logid = operation_log::add(
                (int)$this->course->id,
                operation_log::SCAFFOLD,
                ['source' => $source, 'counts' => $counts, 'request' => $requestid, 'warnings' => $this->warnings] + $this->created
            );
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            // The caches were filled with items that no longer exist after the rollback, which throws the exception again.
            try {
                $transaction->rollback($e);
            } finally {
                $this->clear_cache();
            }
        }
        rebuild_course_cache((int)$this->course->id, true);
        course_scaffolded::create([
            'context' => $this->context,
            'objectid' => $logid,
            'other' => ['source' => $source] + $counts,
        ])->trigger();
        return ['logid' => $logid, 'counts' => $counts, 'warnings' => array_values(array_unique($this->warnings))];
    }

    /**
     * Forgets the cached structure after a rollback.
     *
     * The revision of the course was set back as well, so the cached structure looks newer than the course.
     */
    private function clear_cache(): void {
        $id = (int)$this->course->id;
        $cache = \cache::make('core', 'coursemodinfo');
        $cache->acquire_lock($id);
        try {
            $cache->delete($id);
        } finally {
            $cache->release_lock($id);
        }
        rebuild_course_cache($id, true);
    }

    /**
     * Creates or fills a section.
     *
     * @param array $data The section of the blueprint.
     */
    private function create_section(array $data): void {
        global $DB;
        $section = $data['target'] ? (new section_targets($this->course))->get($data['target']) : null;
        if ($data['target'] && !$section) {
            throw new \moodle_exception('error_target', 'local_coursearchitect');
        }
        $entry = ['id' => 0, 'new' => !$section];
        $fields = [];
        if ($section) {
            // What teachers have written stays. Only gaps are filled.
            if ((string)$section->name === '' && (int)$section->section > 0) {
                $fields['name'] = $data['name'];
            }
            if (trim((string)$section->summary) === '' && $data['summary'] !== '') {
                $fields += ['summary' => $data['summary'], 'summaryformat' => FORMAT_HTML];
            }
        } else {
            $this->check_section_limit();
            $section = course_create_section($this->course);
            $fields = ['name' => $data['name'], 'summary' => $data['summary'], 'summaryformat' => FORMAT_HTML];
        }
        $entry['id'] = (int)$section->id;
        // The undo compares these with the texts at that time.
        $entry['set'] = array_map(fn($value): string => sha1((string)$value), $fields);
        if ($fields) {
            course_update_section($this->course, $this->section_record((int)$section->id), $fields);
        }
        $this->created['sections'][] = $entry;

        $hidesection = $entry['new'] && $this->hidden && has_capability('moodle/course:sectionvisibility', $this->context);
        foreach ($data['activities'] as $activity) {
            // Creating an activity can move sections when it adds a question bank or a subsection.
            $number = (int)$DB->get_field('course_sections', 'section', ['id' => $entry['id']], MUST_EXIST);
            $this->create_activity($activity, $number, !$this->hidden || $hidesection);
        }
        if ($hidesection) {
            // Hiding the section hides the activities as well, and showing it later brings all of them back at once.
            course_update_section($this->course, $this->section_record($entry['id']), ['visible' => 0]);
        }
    }

    /**
     * Reads a section from the database.
     *
     * @param int $id The id.
     * @return \stdClass
     */
    private function section_record(int $id): \stdClass {
        global $DB;
        return $DB->get_record('course_sections', ['id' => $id, 'course' => $this->course->id], '*', MUST_EXIST);
    }

    /**
     * Refuses to go beyond the number of sections the site allows. Moodle 5.1 has removed that setting.
     */
    private function check_section_limit(): void {
        global $CFG;
        if ((int)$CFG->branch >= 501) {
            return;
        }
        $format = course_get_format($this->course);
        if ($format->get_last_section_number() >= $format->get_max_sections()) {
            throw new \moodle_exception('error_maxsections', 'local_coursearchitect', '', $format->get_max_sections());
        }
    }

    /**
     * Creates an activity with its rubric and questions.
     *
     * @param array $activity The activity of the blueprint.
     * @param int $sectionnum The number of the section.
     * @param bool $visible Whether it is visible.
     */
    private function create_activity(array $activity, int $sectionnum, bool $visible): void {
        if ($activity['type'] === 'questions') {
            $this->create_questions($activity, null);
            return;
        }
        if (!course_allowed_module($this->course, $activity['type']) || !self::module_enabled($activity['type'])) {
            $this->warnings[] = get_string(
                'warn_module',
                'local_coursearchitect',
                get_string('modulenameplural', 'mod_' . $activity['type'])
            );
            return;
        }
        $link = $this->linkquestions && $activity['questions'];
        // Draft questions block the start of an attempt, so students should not see the quiz before the review.
        $module = $this->factory->create($activity, $sectionnum, $visible && !$link);
        $this->created['cmids'][] = (int)$module->coursemodule;
        if ($activity['rubric']) {
            $this->create_rubric((int)$module->coursemodule, $activity['rubric']);
        }
        if ($activity['questions']) {
            $this->create_questions($activity, $link ? $module : null);
        }
    }

    /**
     * Whether an activity type is installed and switched on.
     *
     * @param string $type The type.
     * @return bool
     */
    public static function module_enabled(string $type): bool {
        return array_key_exists($type, \core\plugininfo\mod::get_enabled_plugins());
    }

    /**
     * Attaches a rubric.
     *
     * @param int $cmid The course module of the assignment.
     * @param array $rubric The rubric.
     */
    private function create_rubric(int $cmid, array $rubric): void {
        $context = \context_module::instance($cmid);
        if (!rubric_builder::available($context)) {
            $this->warnings[] = get_string('warn_norubrics', 'local_coursearchitect');
            return;
        }
        rubric_builder::create($context, $rubric);
        $this->rubrics++;
    }

    /**
     * Saves questions and adds them to a quiz.
     *
     * @param array $activity The activity with questions.
     * @param \stdClass|null $module The quiz, or null to leave the questions in the question bank.
     */
    private function create_questions(array $activity, ?\stdClass $module): void {
        global $CFG, $DB;
        if (!$this->qbank->available()) {
            $this->warnings[] = get_string('warn_noquestions', 'local_coursearchitect');
            return;
        }
        $ids = array_map(fn(array $question): int => $this->qbank->create($question), $activity['questions']);
        $this->created['questionids'] = array_merge($this->created['questionids'], $ids);
        if (!$module) {
            return;
        }
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $quiz = $DB->get_record('quiz', ['id' => $module->instance], '*', MUST_EXIST);
        $quiz->cmid = (int)$module->coursemodule;
        foreach ($ids as $id) {
            quiz_add_quiz_question($id, $quiz);
        }
        \mod_quiz\quiz_settings::create((int)$quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    }
}
