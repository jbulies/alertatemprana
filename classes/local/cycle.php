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

namespace local_alertatemprana\local;

/**
 * Course cycles: when a course is reset or reused, the plugin starts from scratch.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cycle {
    /** @var int Minimum shift of the start date (in days) to consider it a new cycle and not a correction. */
    public const NEWCYCLE_DAYS = 30;

    /**
     * Deletes everything the plugin stored for the course: snapshots, follow-ups, risk files and measures.
     *
     * The course settings (weights, thresholds, switch) are kept.
     *
     * @param int $courseid
     */
    public static function purge(int $courseid): void {
        global $DB;
        // Before deleting, the closing of the ending cycle goes to the history of its students (if it was already saved when the
        // course was reset, it stays as it was).
        self::archive($courseid);
        foreach (['snap', 'fup', 'exp', 'med', 'dis'] as $table) {
            $DB->delete_records('local_alertatemprana_' . $table, ['courseid' => $courseid]);
        }
        qexam::purge_scores($courseid);
        config::purge_results($courseid);
        expedientes::reset_seq($courseid);
        unset_config('silentphase_' . $courseid, 'local_alertatemprana');
        unset_config('unnotified_' . $courseid, 'local_alertatemprana');
        // The notices and notes about the course stay in the history of the student, but not in the new cycle.
        set_config('cyclepurged_' . $courseid, time(), 'local_alertatemprana');
        self::remember($courseid);
    }

    /**
     * When the current cycle started from scratch: what is older belongs to a previous one.
     *
     * @param int $courseid
     * @return int 0 = never.
     */
    public static function purged(int $courseid): int {
        return (int) get_config('local_alertatemprana', 'cyclepurged_' . $courseid);
    }

    /**
     * Saves in the history the closing of the ending cycle, with its own dates: the start date with which the data
     * were stored and, as end, the day before the new start (or today, if the new one has not started yet). It covers the
     * ways of starting a cycle that do not go through "Reset course": moving the start date or the "New cycle" button.
     * It never prevents the deletion.
     *
     * @param int $courseid
     */
    private static function archive(int $courseid): void {
        try {
            $course = clone get_course($courseid);
            $old = self::recorded($courseid);
            $newstart = (int) $course->startdate;
            if ($old > 0 && $old !== $newstart) {
                $course->startdate = $old;
                $limit = min($newstart, time()) - 1;
                if ((int) $course->enddate <= $old || (int) $course->enddate > $limit) {
                    $course->enddate = $limit;
                }
            }
            history::capture($course, true);
        } catch (\Throwable $e) {
            debugging('local_alertatemprana: historial no guardado en el ciclo nuevo: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Records the start date of the current cycle.
     *
     * @param int $courseid
     * @return int
     */
    public static function remember(int $courseid): int {
        global $DB;
        $start = (int) $DB->get_field('course', 'startdate', ['id' => $courseid]);
        set_config('cyclestart_' . $courseid, $start, 'local_alertatemprana');
        self::remember_end($courseid);
        return $start;
    }

    /**
     * Records the end date of the current cycle: once the start has moved, it says whether the previous cycle was over.
     *
     * @param int $courseid
     */
    public static function remember_end(int $courseid): void {
        global $DB;
        // Read from the database: get_course() may return the course as it was before saving it.
        $course = $DB->get_record('course', ['id' => $courseid], 'id, startdate, enddate');
        if ($course && (int) $course->startdate === (int) get_config('local_alertatemprana', 'cyclestart_' . $courseid)) {
            self::store_end($courseid, (int) $course->enddate);
        }
    }

    /**
     * Stores the end date of the recorded cycle, only if it changes (it is called every night for each course).
     *
     * @param int $courseid
     * @param int $end 0 = not known.
     */
    private static function store_end(int $courseid, int $end): void {
        $stored = get_config('local_alertatemprana', 'cycleend_' . $courseid);
        if ($stored === false || (int) $stored !== $end) {
            set_config('cycleend_' . $courseid, $end, 'local_alertatemprana');
        }
    }

    /**
     * Whether the recorded cycle was already over (without an end date it is not known: no).
     *
     * @param int $courseid
     * @return bool
     */
    private static function was_over(int $courseid): bool {
        $end = (int) get_config('local_alertatemprana', 'cycleend_' . $courseid);
        return $end > self::recorded($courseid) && $end < time();
    }

    /**
     * Whether something is stored for the course.
     *
     * @param int $courseid
     * @return bool
     */
    private static function has_data(int $courseid): bool {
        global $DB;
        foreach (['snap', 'fup', 'exp', 'med', 'dis'] as $table) {
            if ($DB->record_exists('local_alertatemprana_' . $table, ['courseid' => $courseid])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Start date with which the data were stored (the first time, the course one).
     *
     * @param int $courseid
     * @return int
     */
    public static function recorded(int $courseid): int {
        $value = get_config('local_alertatemprana', 'cyclestart_' . $courseid);
        return $value === false ? self::remember($courseid) : (int) $value;
    }

    /**
     * Removes the cycle mark of a course (when it is deleted).
     *
     * @param int $courseid
     */
    public static function forget(int $courseid): void {
        foreach (['cyclestart_', 'cycleend_', 'cyclepurged_', 'silentphase_', 'unnotified_'] as $name) {
            unset_config($name . $courseid, 'local_alertatemprana');
        }
    }

    /**
     * Compares the current start date with the recorded one.
     *
     * @param int $courseid
     * @return array ['changed' => bool, 'newcycle' => bool, 'old' => int, 'new' => int]
     */
    public static function check(int $courseid): array {
        global $DB;
        $old = self::recorded($courseid);
        $new = (int) $DB->get_field('course', 'startdate', ['id' => $courseid]);
        $changed = $new !== $old;
        return [
            'changed' => $changed,
            'newcycle' => $changed && $new - $old >= self::NEWCYCLE_DAYS * DAYSECS,
            'old' => $old,
            'new' => $new,
        ];
    }

    /**
     * The course was updated. If the start date moved a month or more and the previous cycle was already over, it is a new
     * cycle and everything starts from scratch; if it was still running, it may be a correction: nothing is deleted and
     * the course asks. Small changes are corrections and only update the reference date.
     *
     * While the question has no answer nothing is deleted, however long it takes and whatever else is edited.
     *
     * @param int $courseid
     * @param bool $startmoved Whether this update changed the start date.
     * @return bool Whether data were deleted.
     */
    public static function on_course_updated(int $courseid, bool $startmoved = true): bool {
        $state = self::check($courseid);
        if (!$state['changed']) {
            self::remember_end($courseid);
            return false;
        }
        if (
            $startmoved && $state['newcycle'] && config::get($courseid)['autoreset']
            && (self::was_over($courseid) || !self::has_data($courseid))
        ) {
            self::purge($courseid);
            return true;
        }
        if (!$state['newcycle']) {
            self::remember($courseid);
        } else {
            // The question is pending: the end of the previous cycle no longer decides anything.
            self::store_end($courseid, 0);
        }
        return false;
    }
}
