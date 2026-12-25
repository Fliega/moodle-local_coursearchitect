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
 * Saved blueprints.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

use local_coursearchitect\event\blueprint_deleted;
use local_coursearchitect\event\blueprint_saved;

/**
 * Keeps blueprints of teachers and those shared in a course category or on the site.
 */
class library {
    /** @var string Only the owner sees the blueprint. */
    public const OWN = 'own';

    /** @var string Offered in the category of the course and in its subcategories. */
    public const CATEGORY = 'category';

    /** @var string Offered in all courses. */
    public const SITE = 'site';

    /** @var int Most blueprints a user can save. */
    public const MAXPERUSER = 200;

    /**
     * Prepares the library.
     *
     * @param \stdClass $course The course in which it is used.
     */
    public function __construct(
        /** @var \stdClass The course in which it is used. */
        private readonly \stdClass $course
    ) {
    }

    /**
     * Returns the blueprints the current user can load in the course.
     *
     * @return array[] Id, name, scope, time of the last change and whether the user can delete it.
     */
    public function options(): array {
        global $DB, $USER;
        [$where, $params] = $this->visible_sql();
        $records = $DB->get_records_select(
            'local_coursearchitect_tpl',
            $where,
            $params,
            'id',
            'id, name, categoryid, userid, ispublic, timemodified'
        );
        $options = [];
        foreach ($records as $record) {
            $options[] = [
                'id' => (int)$record->id,
                'name' => $record->name,
                'scope' => !$record->ispublic ? self::OWN : ($record->categoryid ? self::CATEGORY : self::SITE),
                'timemodified' => (int)$record->timemodified,
                'candelete' => (int)$record->userid === (int)$USER->id || self::can_share((int)$record->categoryid),
            ];
        }
        \core_collator::asort_array_of_arrays_by_key($options, 'name', \core_collator::SORT_NATURAL);
        return array_values($options);
    }

    /**
     * Loads a blueprint.
     *
     * @param int $id The id.
     * @return string The JSON text.
     */
    public function load(int $id): string {
        return $this->record($id)->blueprintjson;
    }

    /**
     * Saves a blueprint.
     *
     * @param string $name The name.
     * @param array $blueprint The checked blueprint.
     * @param string $scope One of the constants of this class.
     * @return int The id.
     */
    public function save(string $name, array $blueprint, string $scope): int {
        global $DB, $USER;
        $name = blueprint_io::line($name);
        if ($name === '') {
            throw new \moodle_exception('error_name', 'local_coursearchitect');
        }
        if (!in_array($scope, [self::OWN, self::CATEGORY, self::SITE], true)) {
            throw new \invalid_parameter_exception('Unknown scope');
        }
        $categoryid = $scope === self::CATEGORY ? (int)$this->course->category : 0;
        if ($scope !== self::OWN) {
            require_capability('local/coursearchitect:shareblueprint', self::share_context($categoryid));
        }
        if ($DB->count_records('local_coursearchitect_tpl', ['userid' => $USER->id]) >= self::MAXPERUSER) {
            throw new \moodle_exception('error_librarylimit', 'local_coursearchitect', '', self::MAXPERUSER);
        }
        // Section ids belong to this course and mean nothing elsewhere.
        foreach (array_keys($blueprint['sections']) as $i) {
            $blueprint['sections'][$i]['target'] = 0;
        }
        $blueprint['name'] = $name;
        $id = $DB->insert_record('local_coursearchitect_tpl', (object)[
            'name' => $name,
            'categoryid' => $categoryid,
            'userid' => $USER->id,
            'blueprintjson' => blueprint_io::encode($blueprint),
            'ispublic' => (int)($scope !== self::OWN),
            'timemodified' => \core\di::get(\core\clock::class)->time(),
        ]);
        blueprint_saved::create([
            'context' => \context_course::instance($this->course->id),
            'objectid' => $id,
            'other' => ['scope' => $scope],
        ])->trigger();
        return $id;
    }

    /**
     * Deletes a blueprint.
     *
     * @param int $id The id.
     */
    public function delete(int $id): void {
        global $DB, $USER;
        $record = $this->record($id);
        if ((int)$record->userid !== (int)$USER->id) {
            require_capability('local/coursearchitect:shareblueprint', self::share_context((int)$record->categoryid));
        }
        $DB->delete_records('local_coursearchitect_tpl', ['id' => $record->id]);
        blueprint_deleted::create([
            'context' => \context_course::instance($this->course->id),
            'objectid' => $record->id,
        ])->trigger();
    }

    /**
     * Whether the current user may share blueprints.
     *
     * @param int $categoryid The category, 0 for the whole site.
     * @return bool
     */
    public static function can_share(int $categoryid): bool {
        $context = self::share_context($categoryid, IGNORE_MISSING);
        return $context && has_capability('local/coursearchitect:shareblueprint', $context);
    }

    /**
     * Returns the context in which sharing is checked.
     *
     * @param int $categoryid The category, 0 for the whole site.
     * @param int $strictness IGNORE_MISSING to return null for a category that is gone.
     * @return \context|null
     */
    private static function share_context(int $categoryid, int $strictness = MUST_EXIST): ?\context {
        $context = $categoryid ? \context_coursecat::instance($categoryid, $strictness) : \context_system::instance();
        return $context ?: null;
    }

    /**
     * Returns a blueprint that is visible for the current user in the course.
     *
     * @param int $id The id.
     * @return \stdClass
     */
    private function record(int $id): \stdClass {
        global $DB;
        [$where, $params] = $this->visible_sql();
        $record = $DB->get_record_select('local_coursearchitect_tpl', "id = :id AND ($where)", $params + ['id' => $id]);
        if (!$record) {
            throw new \moodle_exception('error_blueprintmissing', 'local_coursearchitect');
        }
        return $record;
    }

    /**
     * Returns the condition for visible blueprints: own ones and those shared on the way from the course to the site.
     *
     * @return array SQL and parameters.
     */
    private function visible_sql(): array {
        global $DB, $USER;
        $category = \core_course_category::get((int)$this->course->category, IGNORE_MISSING, true);
        $ids = $category ? array_merge([0, (int)$category->id], array_map('intval', $category->get_parents())) : [0];
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        return [
            "((ispublic = 0 AND userid = :userid) OR (ispublic = 1 AND categoryid $insql))",
            $params + ['userid' => $USER->id],
        ];
    }
}
