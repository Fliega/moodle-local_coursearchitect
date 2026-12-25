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
 * A finding of the audit.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\audit;

/**
 * One finding with the place where it can be fixed.
 */
class finding {
    /** @var string Has to be fixed. */
    public const ERROR = 'error';

    /** @var string Should be looked at. */
    public const WARNING = 'warning';

    /** @var string A hint. */
    public const INFO = 'info';

    /**
     * Creates a finding.
     *
     * @param string $severity One of the constants of this class.
     * @param string $rule The rule, which is also the end of the name of its string.
     * @param mixed $detail The placeholder of the string.
     * @param int $sectionid The section it belongs to, 0 for the whole course.
     * @param string $item The name of the activity or section as plain text.
     * @param \moodle_url|null $url Where it can be fixed.
     */
    public function __construct(
        /** @var string One of the constants of this class. */
        public readonly string $severity,
        /** @var string The rule. */
        public readonly string $rule,
        /** @var mixed The placeholder of the string. */
        public readonly mixed $detail,
        /** @var int The section it belongs to. */
        public readonly int $sectionid,
        /** @var string The name of the activity or section. */
        public readonly string $item,
        /** @var \moodle_url|null Where it can be fixed. */
        public readonly ?\moodle_url $url
    ) {
    }

    /**
     * Returns the data for the template and the web service.
     *
     * @return array
     */
    public function export(): array {
        return [
            'severity' => $this->severity,
            'severityname' => get_string('severity_' . $this->severity, 'local_coursearchitect'),
            'iserror' => $this->severity === self::ERROR,
            'iswarning' => $this->severity === self::WARNING,
            'rule' => $this->rule,
            'message' => get_string('finding_' . $this->rule, 'local_coursearchitect', $this->detail),
            'item' => $this->item,
            'url' => $this->url ? $this->url->out(false) : '',
        ];
    }
}
