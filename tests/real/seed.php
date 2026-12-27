<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Creates the courses, the people and the blueprint files of the test plan (docs/TEST_PLAN.md). For test sites only.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options] = cli_get_params(['help' => false, 'password' => '', 'students' => 300, 'files' => ''], ['h' => 'help']);
if ($options['help'] || $options['password'] === '') {
    cli_writeln('Usage: php seed.php --password=<password of the test accounts> [--students=300] [--files=<folder>]');
    exit(0);
}
if (empty($CFG->debugdeveloper)) {
    cli_error('Only for test sites: switch on developer debugging first.');
}
if ($options['files'] !== '' && !is_writable($options['files'])) {
    cli_error('The folder for the blueprint files does not exist or cannot be written.');
}
if ($DB->record_exists('course', ['shortname' => 'ARCHTEST'])) {
    cli_error('The course ARCHTEST exists already. Delete the category "Faculty A & B" and the users ca_* first.');
}

\core\session\manager::set_user(get_admin());
set_config('enablecompletion', 1);
$generator = new testing_data_generator();

// People.
$hash = hash_internal_user_password($options['password']);
$adduser = static function (string $username, string $first, string $last) use ($generator, $hash, $DB): int {
    $user = $generator->create_user(['username' => $username, 'email' => $username . '@example.com']);
    $DB->update_record('user', (object)[
        'id' => $user->id, 'firstname' => $first, 'lastname' => $last, 'password' => $hash,
    ]);
    return (int)$user->id;
};
$teacher = $adduser('ca_teacher', 'Erika', 'Editing');
$second = $adduser('ca_second', '<b>Sam</b>', 'Second');
$tutor = $adduser('ca_tutor', 'Tom', 'Tutor');
$creator = $adduser('ca_creator', 'Cleo', 'Creator');
$adduser('ca_outsider', 'Otto', 'Outsider');

// Two faculties. The course creator may share blueprints in the first one only.
$category = $generator->create_category(['name' => 'Faculty A & B']);
$department = $generator->create_category(['name' => 'Department <3', 'parent' => $category->id]);
$other = $generator->create_category(['name' => 'Other faculty']);
role_assign($DB->get_field('role', 'id', ['shortname' => 'coursecreator']), $creator, context_coursecat::instance($category->id));

// ARCHTEST: a course with students and with faults for the health audit. ARCHEMPTY and ARCHOTHER are empty.
$course = $generator->create_course([
    'shortname' => 'ARCHTEST', 'fullname' => 'Statistics A & B: p < 0.05', 'category' => $department->id,
    'numsections' => 20, 'enablecompletion' => 1,
]);
$empty = $generator->create_course([
    'shortname' => 'ARCHEMPTY', 'fullname' => 'Empty course', 'category' => $department->id, 'numsections' => 4,
    'enablecompletion' => 1,
]);
$foreign = $generator->create_course([
    'shortname' => 'ARCHOTHER', 'fullname' => 'Course of the other faculty', 'category' => $other->id, 'numsections' => 2,
]);
foreach ([$course, $empty, $foreign] as $target) {
    $generator->enrol_user($teacher, $target->id, 'editingteacher');
    $generator->enrol_user($creator, $target->id, 'editingteacher');
}
$generator->enrol_user($second, $empty->id, 'editingteacher');
$generator->enrol_user($tutor, $course->id, 'teacher');
for ($i = 1; $i <= (int)$options['students']; $i++) {
    $generator->enrol_user($adduser('ca_s' . $i, 'Student', 'No ' . $i), $course->id, 'student');
}

$names = ['Mean & median', 'Is p<0.05?', 'Verteilungen', '统计', 'Σ and √', 'A "quoted" name'];
$bad = '<h2>Start</h2><h4>Too deep</h4><p>For n<30 use t. <img src="x.png"> <a href="https://example.com">click here</a></p>'
    . '<table><tr><td>1</td></tr></table>';
$good = '<h3>Reading</h3>' . str_repeat('<p>' . str_repeat('Two words ', 100) . '</p>', 5);
for ($number = 1; $number <= 20; $number++) {
    $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $number]);
    course_update_section($course, $section, ['name' => $names[$number % 6] . ' ' . $number]);
    $base = ['course' => $course->id, 'section' => $number];
    $generator->create_module('page', $base + [
        'name' => "Reading $number", 'content' => $number % 5 ? $good : $bad,
        'completion' => $number % 4 ? COMPLETION_TRACKING_AUTOMATIC : COMPLETION_TRACKING_NONE,
        'completionview' => $number % 4 ? 1 : 0,
    ]);
    $generator->create_module('assign', $base + ['name' => "Report $number", 'completion' => COMPLETION_TRACKING_MANUAL]);
    $generator->create_module('forum', $base + ['name' => "Forum $number", 'visible' => $number % 10 ? 1 : 0]);
}

// Blueprints as files.
$question = static fn(int $i): array => $i % 4 === 0
    ? ['type' => 'shortanswer', 'text' => "<p>Name $i for p&lt;0.05</p>", 'answers' => ['significant*', 'not random']]
    : ['type' => 'multichoice', 'text' => "<p>Question $i: is n&lt;30?</p>", 'bloom' => 'Apply', 'answers' => [
        ['text' => 'n<30', 'correct' => true, 'feedback' => 'Right, <30'], ['text' => 'n>=30', 'correct' => false],
        ['text' => 'A & B', 'correct' => false],
    ]];
$blueprint = static function (int $sections, int $activities, int $questions) use ($question, $names): array {
    $rubric = ['name' => 'Report', 'criteria' => [['description' => 'States p<0.05', 'levels' => [
        ['score' => 0, 'definition' => 'No'], ['score' => 1.5, 'definition' => 'Partly'], ['score' => 3, 'definition' => 'Yes'],
    ]]]];
    $types = ['page', 'assign', 'quiz', 'forum'];
    $result = ['format' => 'local_coursearchitect', 'version' => 1, 'name' => "Large A & B $sections", 'sections' => []];
    for ($i = 0; $i < $sections; $i++) {
        $result['sections'][] = ['name' => 'Week ' . ($i + 1) . ': ' . $names[$i % 6], 'summary' => '<p>Outcome</p>',
            'activities' => []];
    }
    for ($i = 0, $done = 0; $i < $activities; $i++) {
        $type = $types[$i % 4];
        $item = ['type' => $type, 'name' => ucfirst($type) . ' ' . ($i + 1) . ': n<30', 'intro' => '<p>Task</p>'];
        $item += $type === 'page' ? ['content' => '<h2>Topic</h2><p>Text</p>'] : [];
        $item += $type === 'assign' ? ['grade' => 20, 'rubric' => $rubric] : [];
        if ($type === 'quiz') {
            $count = min($questions - $done, (int)ceil($questions / ($activities / 4)));
            $item['questions'] = $count > 0 ? array_map($question, range($done + 1, $done + $count)) : [];
            $done += $count;
        }
        $result['sections'][$i % $sections]['activities'][] = $item;
    }
    return $result;
};
$files = [
    'semester.json' => json_encode($blueprint(14, 70, 70), JSON_PRETTY_PRINT),
    'largest.json' => json_encode($blueprint(104, 400, 600)),
    'too-many.json' => json_encode($blueprint(120, 500, 700)),
    'cut-off.json' => substr(json_encode($blueprint(3, 6, 6)), 0, 900),
    'newer.json' => json_encode(['version' => 2] + $blueprint(1, 1, 0)),
    'wrong-types.json' => '{"sections":[7,null,{"name":["x"],"summary":{"a":1},"activities":[{"type":"scorm","name":"S"},'
        . '{"type":"quiz","name":"<script>alert(1)</script>Quiz","questions":[{"type":"essay"},{"type":"multichoice",'
        . '"text":"No right one","answers":["a","b"]}]},{"type":"assign","name":"","grade":-5,"rubric":{"criteria":[]}}]}]}',
    'outline.md' => "# Statistics\n\n## Week 1: Mean & median\nWhy n<30 matters\n- Describe a sample\n\n- Page: Reading p<0.05\n"
        . "- Quiz: Check yourself\n- Assignment: Report\n\n## Week 2: Tests\n- Discussion: Is p<0.05 enough?\n",
];
$folder = $options['files'] !== '' ? $options['files'] : make_temp_directory('coursearchitect');
foreach ($files as $name => $text) {
    file_put_contents($folder . '/' . $name, $text);
}
purge_all_caches();
cli_writeln("ARCHTEST {$course->id}, ARCHEMPTY {$empty->id}, ARCHOTHER {$foreign->id}. Blueprint files are in $folder.");
