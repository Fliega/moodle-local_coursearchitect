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
 * Course health report as a page of its own.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/coursearchitect:audit', $context);
if (!get_config('local_coursearchitect', 'enabled') || (int)$course->id === (int)SITEID) {
    throw new moodle_exception('disabled', 'local_coursearchitect');
}

$title = get_string('auditpage', 'local_coursearchitect');
$PAGE->set_url(new moodle_url('/local/coursearchitect/audit.php', ['id' => $course->id]));
$PAGE->set_pagelayout('report');
$PAGE->set_title($title . moodle_page::TITLE_SEPARATOR . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$report = (new \local_coursearchitect\audit\auditor($course))->run();

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo html_writer::tag('p', get_string('auditintro', 'local_coursearchitect'));
echo html_writer::div(
    $OUTPUT->render_from_template('local_coursearchitect/audit_report', $report),
    'lca-report',
    ['data-region' => 'lca-report']
);
echo $OUTPUT->footer();
