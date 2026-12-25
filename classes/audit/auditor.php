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
 * Course audit.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\audit;

/**
 * Runs all scanners and arranges the results for the report.
 */
class auditor {
    /** @var int Most findings shown per area. */
    public const MAXFINDINGS = 200;

    /**
     * Prepares the audit.
     *
     * @param \stdClass $course The course.
     */
    public function __construct(
        /** @var \stdClass The course. */
        private readonly \stdClass $course
    ) {
    }

    /**
     * Runs the audit.
     *
     * @return array Data of the template local_coursearchitect/audit_report.
     */
    public function run(): array {
        \core_php_time_limit::raise(300);
        $content = new course_content($this->course);
        $estimator = new workload_estimator();
        $workload = $estimator->estimate($content);

        $areas = [
            $this->area('accessibility', (new accessibility_scanner())->scan($content), $content),
            $this->area('alignment', (new alignment_scanner())->scan($content), $content),
        ];
        $overloaded = count(array_filter(array_column($workload, 'overloaded')));
        return [
            'errors' => array_sum(array_column($areas, 'errors')),
            'warnings' => array_sum(array_column($areas, 'warnings')) + $overloaded,
            'areas' => $areas,
            'overloaded' => $overloaded,
            'limit' => $estimator->limit(),
            'workload' => array_values(array_filter($workload, fn(array $section): bool => $section['totalminutes'] > 0)),
        ];
    }

    /**
     * Arranges the findings of an area by section, worst first.
     *
     * @param string $key The area.
     * @param finding[] $findings The findings.
     * @param course_content $content The content of the course.
     * @return array
     */
    private function area(string $key, array $findings, course_content $content): array {
        $order = [0 => 0];
        foreach ($content->sections() as $number => $section) {
            $order[(int)$section->id] = $number + 1;
        }
        $ranks = [finding::ERROR => 0, finding::WARNING => 1, finding::INFO => 2];
        usort($findings, fn(finding $a, finding $b): int =>
            [$ranks[$a->severity], $order[$a->sectionid] ?? 0] <=> [$ranks[$b->severity], $order[$b->sectionid] ?? 0]);
        $severities = array_count_values(array_map(fn(finding $finding): string => $finding->severity, $findings));
        return [
            'key' => $key,
            'name' => get_string('area_' . $key, 'local_coursearchitect'),
            'errors' => $severities[finding::ERROR] ?? 0,
            'warnings' => $severities[finding::WARNING] ?? 0,
            'total' => count($findings),
            'more' => max(0, count($findings) - self::MAXFINDINGS),
            'hasfindings' => (bool)$findings,
            'findings' => array_map(
                fn(finding $finding): array => $finding->export(),
                array_slice($findings, 0, self::MAXFINDINGS)
            ),
        ];
    }
}
