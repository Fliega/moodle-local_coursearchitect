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
 * Administration settings.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_coursearchitect', new lang_string('pluginname', 'local_coursearchitect'));
    $ADMIN->add('localplugins', $settings);

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_configcheckbox(
            'local_coursearchitect/enabled',
            new lang_string('setting_enabled', 'local_coursearchitect'),
            new lang_string('setting_enabled_desc', 'local_coursearchitect'),
            1
        ));
        $settings->add(new admin_setting_configtext(
            'local_coursearchitect/undohours',
            new lang_string('setting_undohours', 'local_coursearchitect'),
            new lang_string('setting_undohours_desc', 'local_coursearchitect'),
            24,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_coursearchitect/logdays',
            new lang_string('setting_logdays', 'local_coursearchitect'),
            new lang_string('setting_logdays_desc', 'local_coursearchitect'),
            365,
            PARAM_INT
        ));

        $settings->add(new admin_setting_heading(
            'local_coursearchitect/aiheading',
            new lang_string('tab_ai', 'local_coursearchitect'),
            new lang_string('setting_ai_desc', 'local_coursearchitect')
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_coursearchitect/enableai',
            new lang_string('setting_enableai', 'local_coursearchitect'),
            new lang_string('setting_enableai_desc', 'local_coursearchitect'),
            1
        ));
        $settings->add(new admin_setting_configtext(
            'local_coursearchitect/syllabuslimit',
            new lang_string('setting_syllabuslimit', 'local_coursearchitect'),
            new lang_string('setting_syllabuslimit_desc', 'local_coursearchitect'),
            20000,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_coursearchitect/aihourlimit',
            new lang_string('setting_aihourlimit', 'local_coursearchitect'),
            new lang_string('setting_aihourlimit_desc', 'local_coursearchitect'),
            60,
            PARAM_INT
        ));

        $settings->add(new admin_setting_heading(
            'local_coursearchitect/auditheading',
            new lang_string('tab_audit', 'local_coursearchitect'),
            ''
        ));
        $settings->add(new admin_setting_configtext(
            'local_coursearchitect/readingspeed',
            new lang_string('setting_readingspeed', 'local_coursearchitect'),
            new lang_string('setting_readingspeed_desc', 'local_coursearchitect'),
            200,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_coursearchitect/overloadminutes',
            new lang_string('setting_overloadminutes', 'local_coursearchitect'),
            new lang_string('setting_overloadminutes_desc', 'local_coursearchitect'),
            480,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtextarea(
            'local_coursearchitect/activityminutes',
            new lang_string('setting_activityminutes', 'local_coursearchitect'),
            new lang_string('setting_activityminutes_desc', 'local_coursearchitect'),
            "assign=120\nquiz=30\nforum=30\nlesson=45\nworkshop=120\nscorm=45\nh5pactivity=20\nurl=10\nresource=15\nfolder=15",
            PARAM_TEXT
        ));
    }
}
