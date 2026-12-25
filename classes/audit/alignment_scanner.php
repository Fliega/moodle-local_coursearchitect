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
 * Checks of rubrics, gradebook and completion.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\audit;

use local_coursearchitect\builder\course_scaffolder;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Finds gaps between activities, grading and completion.
 */
class alignment_scanner {
    /**
     * Checks a course.
     *
     * @param course_content $content The content of the course.
     * @return finding[]
     */
    public function scan(course_content $content): array {
        return array_merge($this->rubrics($content), $this->gradebook($content), $this->completion($content));
    }

    /**
     * Finds graded assignments without a complete rubric or marking guide.
     *
     * @param course_content $content The content of the course.
     * @return finding[]
     */
    private function rubrics(course_content $content): array {
        global $DB;
        $cms = array_filter($content->cms(), fn(\cm_info $cm): bool => $cm->modname === 'assign');
        if (!$cms) {
            return [];
        }
        $grades = $DB->get_records_menu('assign', ['course' => $content->course->id], '', 'id, grade');
        $sql = "SELECT a.contextid, a.activemethod, d.status, COUNT(c.id) AS criteria
                  FROM {grading_areas} a
                  JOIN {context} ctx ON ctx.id = a.contextid AND ctx.contextlevel = :level
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND cm.course = :courseid
             LEFT JOIN {grading_definitions} d ON d.areaid = a.id AND d.method = a.activemethod
             LEFT JOIN {gradingform_rubric_criteria} c ON c.definitionid = d.id
                 WHERE a.component = :component AND a.areaname = :area
              GROUP BY a.contextid, a.activemethod, d.status";
        $areas = $DB->get_records_sql($sql, [
            'level' => CONTEXT_MODULE,
            'courseid' => $content->course->id,
            'component' => 'mod_assign',
            'area' => 'submissions',
        ]);
        $findings = [];
        foreach ($cms as $cm) {
            if (empty($grades[$cm->instance]) || (float)$grades[$cm->instance] == 0) {
                continue;
            }
            $rule = self::rubric_rule($areas[$cm->context->id] ?? null);
            if ($rule) {
                $findings[] = $this->finding($content, $cm, finding::WARNING, $rule, self::grading_url($cm));
            }
        }
        return $findings;
    }

    /**
     * Returns the rule an assignment breaks.
     *
     * @param \stdClass|null $area The grading area with status and number of criteria.
     * @return string The rule, or an empty string.
     */
    private static function rubric_rule(?\stdClass $area): string {
        if (!$area || !$area->activemethod) {
            return 'norubric';
        }
        $ready = (int)$area->status === 20;
        $empty = $area->activemethod === 'rubric' && !$area->criteria;
        return $ready && !$empty ? '' : 'rubricincomplete';
    }

    /**
     * Returns the address of the advanced grading page.
     *
     * @param \cm_info $cm The assignment.
     * @return \moodle_url|null
     */
    private static function grading_url(\cm_info $cm): ?\moodle_url {
        return has_capability('moodle/grade:managegradingforms', $cm->context)
            ? new \moodle_url('/grade/grading/manage.php', [
                'contextid' => $cm->context->id,
                'component' => 'mod_assign',
                'area' => 'submissions',
            ])
            : null;
    }

    /**
     * Finds graded activities outside of the grade categories.
     *
     * @param course_content $content The content of the course.
     * @return finding[]
     */
    private function gradebook(course_content $content): array {
        global $DB;
        $courseid = (int)$content->course->id;
        $items = $DB->get_records_sql(
            "SELECT gi.id, gi.itemmodule, gi.iteminstance
               FROM {grade_items} gi
               JOIN {grade_categories} gc ON gc.id = gi.categoryid AND gc.depth = 1
              WHERE gi.courseid = :courseid AND gi.itemtype = :type AND gi.gradetype <> :none
           ORDER BY gi.sortorder, gi.id",
            ['courseid' => $courseid, 'type' => 'mod', 'none' => GRADE_TYPE_NONE]
        );
        $cms = [];
        foreach ($items as $item) {
            $cm = $content->modinfo->instances[$item->itemmodule][$item->iteminstance] ?? null;
            if ($cm && isset($content->cms()[$cm->id])) {
                $cms[(int)$cm->id] = $cm;
            }
        }
        $context = \context_course::instance($courseid);
        $url = has_capability('moodle/grade:manage', $context)
            ? new \moodle_url('/grade/edit/tree/index.php', ['id' => $courseid])
            : null;
        if (!$DB->record_exists_select('grade_categories', 'courseid = :courseid AND depth > 1', ['courseid' => $courseid])) {
            // Without any category every activity would be reported, which helps nobody.
            return count($cms) > 3 ? [new finding(finding::INFO, 'nocategories', count($cms), 0, '', $url)] : [];
        }
        return array_values(array_map(
            fn(\cm_info $cm): finding => $this->finding($content, $cm, finding::WARNING, 'uncategorised', $url),
            $cms
        ));
    }

    /**
     * Finds activities without completion tracking.
     *
     * @param course_content $content The content of the course.
     * @return finding[]
     */
    private function completion(course_content $content): array {
        $context = \context_course::instance($content->course->id);
        $path = course_scaffolder::follows_completion($content->course);
        if (!(new \completion_info($content->course))->is_enabled()) {
            $url = has_capability('moodle/course:update', $context)
                ? new \moodle_url('/course/edit.php', ['id' => $content->course->id])
                : null;
            $finding = $path
                ? new finding(finding::ERROR, 'emptypath', null, 0, '', $url)
                : new finding(finding::INFO, 'completionoff', null, 0, '', $url);
            return $content->cms() ? [$finding] : [];
        }
        $findings = [];
        foreach ($content->cms() as $cm) {
            if ((int)$cm->completion !== COMPLETION_TRACKING_NONE) {
                continue;
            }
            $url = course_content::edit_url($cm);
            if ($path) {
                $findings[] = $this->finding($content, $cm, finding::WARNING, 'offpath', $url);
            } else if ($cm->has_view()) {
                // Labels and similar content have no page of their own to complete.
                $findings[] = $this->finding($content, $cm, finding::WARNING, 'nocompletion', $url);
            }
        }
        return $findings;
    }

    /**
     * Creates a finding for an activity.
     *
     * @param course_content $content The content of the course.
     * @param \cm_info $cm The activity.
     * @param string $severity The severity.
     * @param string $rule The rule.
     * @param \moodle_url|null $url Where it can be fixed.
     * @return finding
     */
    private function finding(
        course_content $content,
        \cm_info $cm,
        string $severity,
        string $rule,
        ?\moodle_url $url
    ): finding {
        return new finding($severity, $rule, null, $content->section_of($cm), course_content::name($cm), $url);
    }
}
