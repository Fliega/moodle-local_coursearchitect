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
 * Lock for changes in a course.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\builder;

/**
 * Makes sure that a course or a user has only one operation at a time.
 */
class course_lock {
    /**
     * Runs a function while holding a lock.
     *
     * @param string $key What to lock.
     * @param callable $function The function.
     * @param string $error The string to show if another request holds the lock.
     * @return mixed What the function returns.
     * @throws \moodle_exception If another request holds the lock.
     */
    public static function run(string $key, callable $function, string $error = 'error_locked'): mixed {
        $lock = \core\lock\lock_config::get_lock_factory('local_coursearchitect')->get_lock($key, 5, HOURSECS);
        if (!$lock) {
            throw new \moodle_exception($error, 'local_coursearchitect');
        }
        try {
            return $function();
        } finally {
            $lock->release();
        }
    }
}
