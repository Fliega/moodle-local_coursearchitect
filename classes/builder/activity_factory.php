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
 * Creation of activities.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

use mod_quiz\question\display_options;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/resourcelib.php');

/**
 * Creates activities through create_module() with the defaults the site administrator has set for each type.
 */
class activity_factory {
    /** @var string[] Review options of the quiz and the times they apply to. */
    private const REVIEW = [
        'attempt', 'correctness', 'maxmarks', 'marks', 'specificfeedback', 'generalfeedback', 'rightanswer', 'overallfeedback',
    ];

    /**
     * Prepares the factory.
     *
     * @param \stdClass $course The course.
     */
    public function __construct(
        /** @var \stdClass The course. */
        private readonly \stdClass $course
    ) {
    }

    /**
     * Creates an activity.
     *
     * @param array $activity The checked activity of a blueprint.
     * @param int $sectionnum The number of the section.
     * @param bool $visible Whether students can see it.
     * @return \stdClass The module information with coursemodule and instance.
     */
    public function create(array $activity, int $sectionnum, bool $visible): \stdClass {
        $info = (object)[
            'modulename' => $activity['type'],
            'course' => (int)$this->course->id,
            'section' => $sectionnum,
            'visible' => (int)$visible,
            'visibleoncoursepage' => 1,
            'name' => $activity['name'],
            'cmidnumber' => '',
            'groupmode' => (int)$this->course->groupmode,
            'groupingid' => (int)$this->course->defaultgroupingid,
            // The texts bring no files along, so there is no draft area to copy from.
            'introeditor' => ['text' => $activity['intro'], 'format' => FORMAT_HTML, 'itemid' => IGNORE_FILE_MERGE],
        ];
        $defaults = match ($activity['type']) {
            'page' => $this->page($activity),
            'assign' => $this->assign($activity),
            'quiz' => $this->quiz(),
            'forum' => $this->forum(),
        };
        foreach ($defaults + $this->completion($activity) as $name => $value) {
            $info->$name = $value;
        }
        return create_module($info);
    }

    /**
     * Returns the completion settings.
     *
     * @param array $activity The activity.
     * @return array
     */
    private function completion(array $activity): array {
        // Learners would never see an activity without completion in these formats.
        if ($activity['completion'] === 'none' && !course_scaffolder::follows_completion($this->course)) {
            return ['completion' => COMPLETION_TRACKING_NONE];
        }
        if ($activity['completion'] === 'manual') {
            return ['completion' => COMPLETION_TRACKING_MANUAL];
        }
        return ['completion' => COMPLETION_TRACKING_AUTOMATIC] + match ($activity['type']) {
            'page' => ['completionview' => COMPLETION_VIEW_REQUIRED],
            'assign' => ['completionsubmit' => 1],
            'quiz' => ['completionusegrade' => 1],
            'forum' => ['completionposts' => 1],
        };
    }

    /**
     * Returns the settings of a page.
     *
     * @param array $activity The activity.
     * @return array
     */
    private function page(array $activity): array {
        $config = get_config('page');
        return [
            'content' => $activity['content'],
            'contentformat' => FORMAT_HTML,
            'display' => (int)($config->display ?? RESOURCELIB_DISPLAY_OPEN),
            'popupwidth' => $config->popupwidth ?? 620,
            'popupheight' => $config->popupheight ?? 450,
            'printintro' => (int)($config->printintro ?? 0),
            'printlastmodified' => (int)($config->printlastmodified ?? 1),
        ];
    }

    /**
     * Returns the settings of an assignment.
     *
     * @param array $activity The activity.
     * @return array
     */
    private function assign(array $activity): array {
        $config = get_config('assign');
        $settings = [
            'alwaysshowdescription' => 1,
            'duedate' => 0,
            'cutoffdate' => 0,
            'gradingduedate' => 0,
            'allowsubmissionsfromdate' => 0,
            'timelimit' => 0,
            'grade' => $activity['grade'],
            'teamsubmissiongroupingid' => 0,
            'submissionattachments' => 0,
            'attemptreopenmethod' => $config->attemptreopenmethod ?? 'untilpass',
            'maxattempts' => (int)($config->maxattempts ?? 1),
        ];
        $flags = [
            'submissiondrafts' => 0, 'requiresubmissionstatement' => 0, 'sendnotifications' => 0, 'sendlatenotifications' => 0,
            'sendstudentnotifications' => 1, 'teamsubmission' => 0, 'requireallteammemberssubmit' => 0, 'blindmarking' => 0,
            'hidegrader' => 0, 'markingworkflow' => 0, 'markingallocation' => 0, 'markinganonymous' => 0,
            'preventsubmissionnotingroup' => 0,
        ];
        foreach ($flags as $name => $default) {
            $settings[$name] = (int)($config->$name ?? $default);
        }
        $file = get_config('assignsubmission_file');
        return $settings + [
            'assignsubmission_onlinetext_enabled' => 1,
            'assignsubmission_file_enabled' => (int)($file->default ?? 1),
            'assignsubmission_file_maxfiles' => (int)($file->maxfiles ?? 20),
            'assignsubmission_file_maxsizebytes' => 0,
            'assignsubmission_file_filetypes' => $file->filetypes ?? '',
            'assignsubmission_comments_enabled' => 1,
            'assignfeedback_comments_enabled' => 1,
            'assignfeedback_comments_commentinline' => 0,
            'assignfeedback_editpdf_enabled' => (int)get_config('assignfeedback_editpdf', 'default'),
        ];
    }

    /**
     * Returns the settings of a quiz.
     *
     * @return array
     */
    private function quiz(): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $config = get_config('quiz');
        $settings = [
            'timeopen' => 0, 'timeclose' => 0, 'duedate' => 0, 'sumgrades' => 0,
            'grade' => (float)($config->maximumgrade ?? 10),
            'quizpassword' => (string)($config->quizpassword ?? ''),
        ];
        $defaults = [
            'timelimit' => 0, 'overduehandling' => 'autosubmit', 'graceperiod' => 86400, 'attempts' => 0,
            'grademethod' => QUIZ_GRADEHIGHEST, 'questionsperpage' => 1, 'navmethod' => QUIZ_NAVMETHOD_FREE,
            'shuffleanswers' => 1, 'preferredbehaviour' => 'deferredfeedback', 'canredoquestions' => 0, 'attemptonlast' => 0,
            'showuserpicture' => 0, 'decimalpoints' => 2, 'questiondecimalpoints' => -1, 'showblocks' => 0, 'subnet' => '',
            'browsersecurity' => '-', 'delay1' => 0, 'delay2' => 0,
        ];
        foreach ($defaults as $name => $default) {
            $settings[$name] = $config->$name ?? $default;
        }
        // The site defaults are stored as bit masks, quiz_add_instance() expects the checkboxes of the form.
        $times = [
            'during' => display_options::DURING,
            'immediately' => display_options::IMMEDIATELY_AFTER,
            'open' => display_options::LATER_WHILE_OPEN,
            'closed' => display_options::AFTER_CLOSE,
        ];
        foreach (self::REVIEW as $field) {
            $mask = (int)($config->{'review' . $field} ?? array_sum($times));
            foreach ($times as $name => $bit) {
                $settings[$field . $name] = (int)(bool)($mask & $bit);
            }
        }
        return $settings;
    }

    /**
     * Returns the settings of a forum.
     *
     * @return array
     */
    private function forum(): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/forum/lib.php');
        return [
            'type' => 'general',
            'assessed' => 0,
            'scale' => 0,
            'grade_forum' => 0,
            'forcesubscribe' => (int)($CFG->forum_subscription ?? FORUM_CHOOSESUBSCRIBE),
            'trackingtype' => (int)($CFG->forum_trackingtype ?? FORUM_TRACKING_OPTIONAL),
            'maxbytes' => (int)($CFG->forum_maxbytes ?? 0),
            'maxattachments' => (int)($CFG->forum_maxattachments ?? 9),
        ];
    }
}
