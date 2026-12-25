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
 * Detection of the AI subsystem.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\ai;

use core_ai\aiactions\generate_text;
use core_ai\manager;

/**
 * Tells whether text generation can be used in a course, and if not, why.
 */
class availability {
    /** @var string Drafts can be requested. */
    public const AVAILABLE = 'available';

    /** @var string The user lacks the capability. */
    public const NOPERMISSION = 'nopermission';

    /** @var string The feature is switched off for the site. */
    public const DISABLED = 'disabled';

    /** @var string No provider for text generation is set up. */
    public const NOPROVIDER = 'noprovider';

    /** @var string AI tools are switched off in the course. */
    public const COURSEOFF = 'courseoff';

    /**
     * Returns the state for the current user.
     *
     * @param \context_course $context The context of the course.
     * @return string One of the constants of this class.
     */
    public static function status(\context_course $context): string {
        if (!has_capability('local/coursearchitect:useai', $context)) {
            return self::NOPERMISSION;
        }
        if (!get_config('local_coursearchitect', 'enableai')) {
            return self::DISABLED;
        }
        if (!class_exists(manager::class) || !class_exists(generate_text::class)) {
            return self::NOPROVIDER;
        }
        $manager = \core\di::get(manager::class);
        if (!$manager->is_action_available(generate_text::class)) {
            return self::NOPROVIDER;
        }
        // Moodle 5.1 and later can switch AI tools off per course.
        if (
            method_exists($manager, 'is_action_enabled_in_context')
            && !$manager->is_action_enabled_in_context($context, generate_text::class)
        ) {
            return self::COURSEOFF;
        }
        return self::AVAILABLE;
    }

    /**
     * Whether the current user has accepted the AI policy of the site.
     *
     * @return bool
     */
    public static function policy_accepted(): bool {
        global $USER;
        return (bool)manager::get_user_policy_status((int)$USER->id);
    }
}
