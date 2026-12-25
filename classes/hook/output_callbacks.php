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
 * Output hooks.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\hook;

use core\hook\output\before_footer_html_generation;
use core\hook\output\before_http_headers;
use local_coursearchitect\output\drawer;

/**
 * Adds the button and the drawer to the course page while it is being edited.
 */
class output_callbacks {
    /**
     * Adds the button to the header of the course page.
     *
     * @param before_http_headers $hook The hook.
     */
    public static function before_http_headers(before_http_headers $hook): void {
        global $PAGE;
        if (self::applies()) {
            $PAGE->add_header_action($hook->renderer->render_from_template('local_coursearchitect/header_button', []));
        }
    }

    /**
     * Adds the drawer.
     *
     * @param before_footer_html_generation $hook The hook.
     */
    public static function before_footer_html_generation(before_footer_html_generation $hook): void {
        global $PAGE;
        if (!self::applies()) {
            return;
        }
        $drawer = new drawer($PAGE->course);
        $hook->add_html($hook->renderer->render_from_template(
            'local_coursearchitect/drawer',
            $drawer->export_for_template($hook->renderer)
        ));
    }

    /**
     * Whether the page is a course page in edit mode and the user may use the plugin.
     *
     * The cheap checks come first. Learners leave at the second line, before any query or capability check.
     *
     * @return bool
     */
    private static function applies(): bool {
        global $PAGE;
        if (during_initial_install() || !$PAGE->has_set_url() || !$PAGE->user_is_editing()) {
            return false;
        }
        if (!str_starts_with((string)$PAGE->pagetype, 'course-view') || $PAGE->context->contextlevel !== CONTEXT_COURSE) {
            return false;
        }
        return get_config('local_coursearchitect', 'enabled')
            && has_all_capabilities(['local/coursearchitect:use', 'moodle/course:update'], $PAGE->context)
            && \local_coursearchitect\builder\course_scaffolder::supports($PAGE->course);
    }
}
