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
 * Academic risk calculation engine.
 *
 * Each student gets a score from 0 to 100 that is the weighted mean of eight explainable
 * indicators (each between 0 = no risk and 1 = maximum risk). Indicators without enough data
 * are left out and the remaining weights are renormalised. Everything can be calculated "as if"
 * it were a past date ($asof), which allows validating the model against results already known.
 *
 * Assessments take into account the WHOLE gradebook of the course: quizzes (by attempts),
 * assignments, exams and manual items (for example, those of face-to-face classes) and other graded activities.
 * The calculation also uses the start and end dates of the course (current week, initial phase, course ended).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calculator {
    /** @var string[] Academic indicators (grades and submissions); the others measure activity. */
    public const ACADEMIC = ['gradeperf', 'gradefail', 'missed', 'assign'];

    /** @var string Plugin setting with the running courses without assessments in Moodle (JSON courseid => date). */
    public const NOEVALS = 'noevalcourses';

    /** @var int Days before the end from which the real end of activity moves the calculation of an ended course. */
    public const ACTIVITYGAP = 7;

    /** @var int Minimum number of students who entered the course to calculate the real end of activity. */
    public const ACTIVITYMIN = 5;

    /** @var int Not enough data. */
    public const LEVEL_NONE = 0;
    /** @var int Riesgo bajo (verde). */
    public const LEVEL_LOW = 1;
    /** @var int Riesgo medio (amarillo). */
    public const LEVEL_MEDIUM = 2;
    /** @var int Riesgo alto (rojo). */
    public const LEVEL_HIGH = 3;

    /**
     * Calculated result, stored in the cache. It is recalculated as soon as the course data change (grades,
     * submissions, attempts, enrolments, activities or settings), when Refresh is pressed or, for activity, every 30 minutes.
     *
     * @param \stdClass $course
     * @param bool $refresh Force recalculation.
     * @return array ['users', 'meta', 'students', 'computed']
     */
    public static function get_course_result(\stdClass $course, bool $refresh = false): array {
        $cfg = config::get($course->id);
        $cache = self::results_cache($course, $cfg);
        $key = 'course' . $course->id;
        // The fingerprint is taken before calculating: if the data change during the calculation, the result is not reused.
        $hash = self::cache_hash($course, $cfg);
        if (!$refresh) {
            $cached = $cache->get($key);
            if (is_array($cached) && ($cached['hash'] ?? '') === $hash) {
                return $cached['data'];
            }
        }
        $data = self::compute($course, $cfg);
        $data['computed'] = time();
        $cache->set($key, ['hash' => $hash, 'data' => $data]);
        $phase = $data['meta']['timeline']['phase'] ?? '';
        self::remember_noevals(
            (int) $course->id,
            !empty($data['meta']['noevals']) && !empty($data['students']) && in_array($phase, ['initial', 'running'], true)
        );
        return $data;
    }

    /**
     * Running courses without assessments in Moodle, according to their last calculation (the management list).
     *
     * @return int[] courseid => date it was detected
     */
    public static function noevals_courses(): array {
        $list = json_decode((string) get_config('local_alertatemprana', self::NOEVALS), true);
        return is_array($list) ? array_map('intval', $list) : [];
    }

    /**
     * Remembers (or forgets) that a course has no assessments in Moodle. It only writes if it changes.
     *
     * @param int $courseid
     * @param bool $noevals
     */
    public static function remember_noevals(int $courseid, bool $noevals): void {
        $list = self::noevals_courses();
        if ($noevals === isset($list[$courseid])) {
            return;
        }
        if ($noevals) {
            $list[$courseid] = time();
        } else {
            unset($list[$courseid]);
        }
        set_config(self::NOEVALS, $list ? json_encode($list) : null, 'local_alertatemprana');
    }

    /**
     * Result of a single student: the course one if already calculated and current; otherwise only they are calculated
     * (with the rest of the class as reference, as in the calculation of the whole course).
     *
     * @param \stdClass $course
     * @param int $userid
     * @return array Same structure as get_course_result().
     */
    public static function get_user_result(\stdClass $course, int $userid): array {
        $cfg = config::get($course->id);
        $cached = self::results_cache($course, $cfg)->get('course' . $course->id);
        if (is_array($cached) && ($cached['hash'] ?? '') === self::cache_hash($course, $cfg)) {
            return $cached['data'];
        }
        $data = self::compute($course, $cfg, null, [$userid]);
        $data['computed'] = time();
        return $data;
    }

    /**
     * Cache where the course result is stored. An ended course (by the course dates, for more than a day)
     * is calculated at its end date: later activity does not count and its data hardly change, so its result is
     * kept for a week (any change of grades or enrolments invalidates it at once anyway). Running courses,
     * half an hour, so that recent activity shows.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @return \cache
     */
    public static function results_cache(\stdClass $course, array $cfg): \cache {
        $closed = !empty($cfg['usecoursedates']) && (int) $course->enddate > (int) $course->startdate
            && (int) $course->enddate < time() - DAYSECS;
        return \cache::make('local_alertatemprana', $closed ? 'pastresults' : 'results');
    }

    /**
     * Fingerprint of what determines the result of a course: settings, dates and version of its data.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @return string
     */
    public static function cache_hash(\stdClass $course, array $cfg): string {
        // The profile counts: it decides which scales enter the risk (scales::pass_value).
        // So do the recesses: their days are not counted.
        return md5(json_encode($cfg) . '|' . json_encode(recess::periods((int) ($course->category ?? 0))) . '|' .
            (int) $course->startdate . '|' . (int) $course->enddate . '|' .
            self::data_version((int) $course->id) . '|' . profile::get());
    }

    /**
     * Current version of the data of a course.
     *
     * @param int $courseid
     * @return string
     */
    public static function data_version(int $courseid): string {
        $cache = \cache::make('local_alertatemprana', 'versions');
        $version = $cache->get('v' . $courseid);
        if ($version === false) {
            // If the version was lost (purged cache), a new one is created: a previous result is never reused.
            $version = self::bump_version($courseid);
        }
        return (string) $version;
    }

    /**
     * Marks that the data of a course changed: everything calculated before stops being used at once.
     *
     * @param int $courseid
     * @return string New version.
     */
    public static function bump_version(int $courseid): string {
        $version = random_string(12);
        \cache::make('local_alertatemprana', 'versions')->set('v' . $courseid, $version);
        return $version;
    }

    /**
     * Score of a student at the end of a past day (evolution chart).
     *
     * It is calculated with the data that existed that day and kept while the course data and settings do not change.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param int $userid
     * @param int $asof Past moment (end of a day).
     * @return float|null
     */
    public static function past_score(\stdClass $course, array $cfg, int $userid, int $asof): ?float {
        $cache = \cache::make('local_alertatemprana', 'history');
        $key = 'h' . $course->id . '_' . $userid . '_' . $asof;
        $hash = self::cache_hash($course, $cfg);
        $cached = $cache->get($key);
        if (is_array($cached) && ($cached['hash'] ?? '') === $hash) {
            return $cached['score'];
        }
        $past = self::compute($course, $cfg, $asof, [$userid]);
        $score = isset($past['users'][$userid]['score']) ? (float) $past['users'][$userid]['score'] : null;
        $cache->set($key, ['hash' => $hash, 'score' => $score]);
        return $score;
    }

    /**
     * Situation of the course on a date: week, progress and phase.
     *
     * Phases: 'notstarted' (not started yet), 'initial' (first weeks, preliminary results),
     * 'running' (in progress) and 'ended' (ended: the calculation is frozen at the end date).
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param int $asof
     * @return array
     */
    public static function timeline(\stdClass $course, array $cfg, int $asof): array {
        $start = (int) $course->startdate;
        $end = (int) $course->enddate;
        $use = !empty($cfg['usecoursedates']) && $start > 0;
        $ended = false;
        if ($use && $end > $start && $asof > $end) {
            $asof = $end;
            $ended = true;
        }
        $week = 0;
        $weeks = null;
        $progress = null;
        $remaining = null;
        if ($use) {
            $week = $asof >= $start ? (int) floor(($asof - $start) / WEEKSECS) + 1 : 0;
            if ($end > $start) {
                $weeks = (int) ceil(($end - $start) / WEEKSECS);
                $week = min($week, $weeks);
                $progress = (int) max(0, min(100, round(100 * ($asof - $start) / ($end - $start))));
                $remaining = (int) max(0, ceil(($end - $asof) / WEEKSECS));
            }
        }
        // Weeks with classes so far: a recess at the start of the course does not use up the preliminary weeks.
        $periods = recess::periods((int) ($course->category ?? 0));
        $classweek = $week > 0 ? (int) floor(recess::class_time($periods, $start, $asof) / WEEKSECS) + 1 : 0;
        // The preliminary weeks are shortened in short courses: at most one per five weeks of duration
        // (a rotation of 3 or 4 weeks has no preliminary period).
        $grace = (int) $cfg['grace_weeks'];
        if ($weeks !== null) {
            $grace = min($grace, (int) floor($weeks / 5));
        }
        $phase = 'running';
        if ($use) {
            if ($asof < $start) {
                $phase = 'notstarted';
            } else if ($ended) {
                $phase = 'ended';
            } else if ($grace > 0 && $classweek <= $grace) {
                $phase = 'initial';
            }
        }
        return [
            'use' => $use,
            'start' => $start,
            'end' => $end > $start ? $end : 0,
            'asof' => $asof,
            'week' => $week,
            'classweek' => min($week, $classweek),
            'recess' => $ended ? 0 : recess::since($periods, $asof),
            'weeks' => $weeks,
            'progress' => $progress,
            'remaining' => $remaining,
            'phase' => $phase,
            'grace' => $grace,
            'ended' => $ended,
        ];
    }

    /**
     * Last moment to show of a course: now or, in an ended course, the date to which its calculation refers.
     *
     * @param array $timeline From the result of the course.
     * @return int
     */
    public static function last_moment(array $timeline): int {
        return $timeline['phase'] === 'ended' ? min(time(), (int) $timeline['asof']) : time();
    }

    /**
     * Real end of activity of an ended course: the day when half of the students (of those who ever entered)
     * had already entered for the last time. It only counts if it is at least ACTIVITYGAP days before the end
     * date and at least ACTIVITYMIN students entered; otherwise the course is calculated at its end date, as always.
     *
     * A course with classes until the end gives a date very close to the end and does not change. One whose classes ended
     * weeks before (for example, with a final face-to-face presentation) is then calculated: whoever stopped entering
     * before their classmates is still flagged; whoever stopped entering when the classes ended is not.
     *
     * @param \stdClass $course
     * @param array $timeline From timeline(), of an ended course.
     * @param int[] $userids Students.
     * @return int|null Date (or null if it does not have to be moved).
     */
    public static function activity_end(\stdClass $course, array $timeline, array $userids): ?int {
        global $DB;
        $start = (int) $timeline['start'];
        $end = (int) $timeline['end'];
        if (!$userids || $end <= $start) {
            return null;
        }
        [$uin, $params] = $DB->get_in_or_equal(array_map('intval', $userids), SQL_PARAMS_NAMED, 'ae');
        $params += ['courseid' => (int) $course->id, 'start' => $start, 'end' => $end];
        $lasts = [];
        if ($DB->get_manager()->table_exists('logstore_standard_log')) {
            $lasts = $DB->get_fieldset_sql(
                "SELECT MAX(timecreated)
                   FROM {logstore_standard_log}
                  WHERE courseid = :courseid AND anonymous = 0 AND timecreated >= :start AND timecreated <= :end
                        AND userid $uin
               GROUP BY userid",
                $params
            );
        }
        if (count($lasts) < self::ACTIVITYMIN) {
            // Without logs: Moodle's last access (only valid if it was before the end).
            $lasts = $DB->get_fieldset_select(
                'user_lastaccess',
                'timeaccess',
                "courseid = :courseid AND timeaccess >= :start AND timeaccess <= :end AND userid $uin",
                $params
            );
        }
        if (count($lasts) < self::ACTIVITYMIN) {
            return null;
        }
        $lasts = array_map('intval', $lasts);
        sort($lasts);
        $median = $lasts[intdiv(count($lasts) - 1, 2)];
        // Until the end of that day: what was done that day counts.
        $activityend = min($end, usergetmidnight($median) + DAYSECS - 1);
        return $end - $activityend >= self::ACTIVITYGAP * DAYSECS && $activityend > $start ? $activityend : null;
    }

    /**
     * Calculates the risk of the students of a course.
     *
     * @param \stdClass $course
     * @param array $cfg Course settings.
     * @param int|null $asof Cut-off moment (default, now).
     * @param int[]|null $userids Limit to these students.
     * @return array ['users' => [userid => result], 'meta' => [...], 'students' => [userid => user]]
     */
    public static function compute(\stdClass $course, array $cfg, ?int $asof = null, ?array $userids = null): array {
        global $DB;

        $timeline = self::timeline($course, $cfg, $asof ?? time());
        $asof = $timeline['asof'];
        $usedates = $timeline['use'];
        $coursestart = $timeline['start'];
        $context = \context_course::instance($course->id);
        $students = helper::get_students($context, 0, $userids);
        $meta = [
            'asof' => $asof,
            'timeline' => $timeline,
            'quizzes' => [],
            'assigns' => [],
            'items' => [],
            'hasforum' => false,
            'haslogs' => false,
            'lastaccessfallback' => false,
        ];
        if (!$students) {
            return ['users' => [], 'meta' => $meta, 'students' => []];
        }
        // Ended course: the calculation is made when activity really ended, not at the formal end date (if the
        // classes ended weeks before, those weeks without entering are not dropout).
        if ($timeline['ended']) {
            $activityend = self::activity_end($course, $timeline, array_keys($students));
            if ($activityend) {
                $timeline['asof'] = $activityend;
                $timeline['activityend'] = $activityend;
                $asof = $activityend;
                $meta['asof'] = $asof;
                $meta['timeline'] = $timeline;
            }
        }

        $ids = array_keys($students);
        $classids = $userids === null ? $ids : array_keys(helper::get_students($context));
        [$uinsql, $uparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'usr');
        $window = (int) $cfg['window'];
        $cfgwindow = $window;
        // In a short course the activity window is shortened so that the trend can be calculated in time.
        if ($usedates && $timeline['end'] > $coursestart) {
            $span = ($timeline['end'] - $coursestart) / DAYSECS;
            if ($span < 3 * $window) {
                $window = max(7, (int) ceil($span / 3));
            }
        }
        // The windows are measured in days with classes: they skip the recesses.
        $periods = recess::periods((int) ($course->category ?? 0));
        $w1 = recess::back($periods, $asof, $window * DAYSECS);
        $w2 = recess::back($periods, $asof, 2 * $window * DAYSECS);
        $offset = self::tz_offset($asof);
        $courseid = (int) $course->id;
        $pass = max(1, (int) $cfg['passpercent']);
        // With the course dates, nothing before the start is read (no accesses, grades, submissions or posts).
        $minlog = $usedates ? $coursestart : 0;

        // Date since each student is enrolled.
        $enrolsince = [];
        $sql = "SELECT ue.userid, MIN(CASE WHEN ue.timestart > 0 THEN ue.timestart ELSE ue.timecreated END) AS since
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
                 WHERE e.courseid = :courseid AND ue.userid $uinsql
              GROUP BY ue.userid";
        foreach ($DB->get_records_sql($sql, ['courseid' => $courseid] + $uparams) as $row) {
            $enrolsince[(int) $row->userid] = (int) $row->since;
        }

        // Activity logs: last access and active days per window.
        $last = [];
        $stats = [];
        if ($DB->get_manager()->table_exists('logstore_standard_log')) {
            // The last access is searched only in a limited period so as not to go through the whole history of the course.
            $lookback = recess::back($periods, $asof, max(120, 2 * (int) $cfg['inactive_red']) * DAYSECS);
            $sql = "SELECT userid, MAX(timecreated) AS lastaccess
                      FROM {logstore_standard_log}
                     WHERE courseid = :courseid AND anonymous = 0 AND timecreated > :lookback AND timecreated <= :asof
                           AND timecreated >= :minlog AND userid $uinsql
                  GROUP BY userid";
            foreach (
                $DB->get_records_sql($sql, ['courseid' => $courseid, 'lookback' => $lookback, 'asof' => $asof, 'minlog' =>
                $minlog] + $uparams) as $row
            ) {
                $last[(int) $row->userid] = (int) $row->lastaccess;
            }
            $dayexpr = "FLOOR((timecreated + $offset) / 86400.0)";
            // Entering during a recess counts in favour (recent days), never against: the previous days, with which the
            // recent ones are compared, are only those with classes.
            $noclass = '';
            $rparams = [];
            foreach ($periods as $i => [$rstart, $rend]) {
                if ($rstart <= $w1 && $rend > $w2) {
                    $noclass .= " AND NOT (timecreated >= :rs$i AND timecreated < :re$i)";
                    $rparams += ['rs' . $i => $rstart, 're' . $i => min($rend, $asof + 1)];
                }
            }
            $sql = "SELECT userid,
                           COUNT(DISTINCT CASE WHEN timecreated > :w1a THEN $dayexpr END) AS adrecent,
                           COUNT(DISTINCT CASE WHEN timecreated <= :w1b$noclass THEN $dayexpr END) AS adprev
                      FROM {logstore_standard_log}
                     WHERE courseid = :courseid AND anonymous = 0 AND timecreated > :w2 AND timecreated <= :asof
                           AND timecreated >= :minlog AND userid $uinsql
                  GROUP BY userid";
            $params = ['w1a' => $w1, 'w1b' => $w1, 'courseid' => $courseid, 'w2' => $w2, 'asof' => $asof, 'minlog' =>
                $minlog] + $rparams + $uparams;
            foreach ($DB->get_records_sql($sql, $params) as $row) {
                $stats[(int) $row->userid] = [(int) $row->adrecent, (int) $row->adprev];
            }
        }
        $meta['haslogs'] = !empty($last);
        // Ended course whose logs Moodle has already deleted (the whole period or part of it): the activity of whoever
        // entered again later is unknown, which is not the same as not having entered.
        $unknown = [];
        $nologs = false;
        if ($usedates && $timeline['end'] > $coursestart && $timeline['end'] < time() && $asof < time() - DAYSECS) {
            $lifetime = (int) get_config('logstore_standard', 'loglifetime');
            $needed = min($w1, $asof - (int) $cfg['inactive_red'] * DAYSECS);
            $nologs = !$last || ($lifetime > 0 && time() - $lifetime * DAYSECS > max($needed, $coursestart));
        }
        if ($nologs) {
            $rows = $DB->get_records_select(
                'user_lastaccess',
                "courseid = :c AND userid $uinsql AND timeaccess >= :minlog",
                ['c' => $courseid, 'minlog' => $minlog] + $uparams,
                '',
                'userid, timeaccess'
            );
            foreach ($rows as $row) {
                $uid = (int) $row->userid;
                if ((int) $row->timeaccess <= $asof) {
                    $last[$uid] = max($last[$uid] ?? 0, (int) $row->timeaccess);
                } else if (!isset($last[$uid])) {
                    $unknown[$uid] = true;
                }
            }
        } else if ($asof >= time() - DAYSECS) {
            // For the current moment, Moodle stores the last access of each student (one row per course and user).
            foreach (
                $DB->get_records_select(
                    'user_lastaccess',
                    'courseid = :c',
                    ['c' => $courseid],
                    '',
                    'userid, timeaccess'
                ) as $row
            ) {
                $uid = (int) $row->userid;
                $taccess = (int) $row->timeaccess;
                if (
                    isset($students[$uid]) && $taccess <= $asof && $taccess >= $minlog && (!isset($last[$uid]) ||
                    $taccess > $last[$uid])
                ) {
                    $last[$uid] = (int) $row->timeaccess;
                    if (!$meta['haslogs']) {
                        $meta['lastaccessfallback'] = true;
                    }
                }
            }
        }

        $modinfo = get_fast_modinfo($course, -1);
        $excluded = array_map('intval', $cfg['excluded']);
        $excludedgi = array_map('intval', $cfg['excludedgi']);
        $usable = function (string $modname) use ($modinfo, $excluded): array {
            $found = [];
            foreach ($modinfo->get_instances_of($modname) as $cm) {
                if (!$cm->visible || $cm->deletioninprogress || in_array((int) $cm->id, $excluded, true)) {
                    continue;
                }
                $found[(int) $cm->instance] = $cm;
            }
            return $found;
        };

        // Quizzes (assessed by attempts: best attempt of each student).
        $quizbest = [];
        $quizwait = [];
        $quizzes = $usable('quiz');
        $quizdates = new deadlines('quiz', array_keys($quizzes), $ids);
        if ($quizzes) {
            [$qin, $qparams] = $DB->get_in_or_equal(array_keys($quizzes), SQL_PARAMS_NAMED, 'qz');
            $quizrows = $DB->get_records_select('quiz', "id $qin", $qparams, '', 'id, name, sumgrades, timeopen, timeclose');
            // Pass mark of each quiz (its "Grade to pass" in the gradebook), in % of its scale.
            $quizpass = [];
            $gisql = "courseid = :c AND itemtype = 'mod' AND itemmodule = 'quiz' AND itemnumber = 0 AND iteminstance $qin";
            foreach (
                $DB->get_records_select(
                    'grade_items',
                    $gisql,
                    $qparams + ['c' => $courseid],
                    '',
                    'id, iteminstance, grademin, grademax, gradepass'
                ) as $gi
            ) {
                $range = (float) $gi->grademax - (float) $gi->grademin;
                if ((float) $gi->gradepass > 0 && $range > 0) {
                    $quizpass[(int) $gi->iteminstance] = 100 * ((float) $gi->gradepass - (float) $gi->grademin) / $range;
                }
            }
            foreach ($quizrows as $q) {
                if ((float) $q->sumgrades <= 0) {
                    continue; // Quiz without questions with marks.
                }
                if ($usedates && $q->timeclose > 0 && $q->timeclose < $coursestart) {
                    if ($quizdates->latest((int) $q->id) < $coursestart) {
                        continue; // It belongs to an earlier cycle.
                    }
                    $q->timeclose = 0; // In this one, only the dates of some students or groups.
                }
                $meta['quizzes'][(int) $q->id] = [
                    'id' => (int) $q->id,
                    'cmid' => (int) $quizzes[$q->id]->id,
                    'name' => format_string($q->name),
                    'sumgrades' => (float) $q->sumgrades,
                    'passpct' => $quizpass[(int) $q->id] ?? (float) $pass,
                    'timeclose' => (int) $q->timeclose,
                    // For someone; whether it counts for each student depends on their own date.
                    'due' => ($q->timeclose > 0 && $q->timeclose <= $asof) || $quizdates->reached((int) $q->id, $asof),
                    'taken' => 0,
                    'avg' => null,
                ];
            }
            if ($meta['quizzes']) {
                [$qin, $qparams] = $DB->get_in_or_equal(array_keys($meta['quizzes']), SQL_PARAMS_NAMED, 'qa');
                $sql = "SELECT id, quiz, userid, sumgrades
                          FROM {quiz_attempts}
                         WHERE quiz $qin AND userid $uinsql AND state IN (:finished, :submitted) AND preview = 0
                               AND timefinish > 0 AND timefinish <= :asof AND timefinish >= :minlog";
                $params = $qparams + $uparams + ['finished' => 'finished', 'submitted' => 'submitted', 'asof' => $asof,
                    'minlog' => $minlog];
                foreach (helper::fetch($sql, $params) as $a) {
                    if ($a->sumgrades === null) {
                        // Handed in, but the teacher (or the grading task) still has to grade it: it is not a 0.
                        $quizwait[(int) $a->userid][(int) $a->quiz] = true;
                        continue;
                    }
                    $pct = 100 * (float) $a->sumgrades / $meta['quizzes'][(int) $a->quiz]['sumgrades'];
                    $pct = max(0, min(100, $pct));
                    $q = (int) $a->quiz;
                    $u = (int) $a->userid;
                    if (!isset($quizbest[$u][$q]) || $pct > $quizbest[$u][$q]) {
                        $quizbest[$u][$q] = $pct;
                    }
                }
                foreach ($meta['quizzes'] as $qid => &$info) {
                    $values = [];
                    foreach ($quizbest as $perquiz) {
                        if (isset($perquiz[$qid])) {
                            $values[] = $perquiz[$qid];
                        }
                    }
                    $info['taken'] = count($values);
                    $info['avg'] = $values ? array_sum($values) / count($values) : null;
                }
                unset($info);
            }
        }

        // Assignments with online submission (on time, late or pending).
        $submissions = [];
        $assigns = $usable('assign');
        $assigndates = new deadlines('assign', array_keys($assigns), $ids);
        if ($assigns) {
            [$ain, $aparams] = $DB->get_in_or_equal(array_keys($assigns), SQL_PARAMS_NAMED, 'as');
            $assignrows = $DB->get_records_select(
                'assign',
                "id $ain AND nosubmissions = 0 AND teamsubmission = 0",
                $aparams,
                'duedate',
                'id, name, duedate'
            );
            foreach ($assignrows as $as) {
                // With a date in this cycle, for everybody or for some student or group.
                if (max((int) $as->duedate, $assigndates->latest((int) $as->id)) < max(1, $minlog)) {
                    continue;
                }
                $meta['assigns'][(int) $as->id] = [
                    'id' => (int) $as->id,
                    'cmid' => (int) $assigns[$as->id]->id,
                    'name' => format_string($as->name),
                    // A date of an earlier cycle is none: only the ones of some students or groups count.
                    'duedate' => (int) $as->duedate >= $minlog ? (int) $as->duedate : 0,
                ];
            }
            if ($meta['assigns']) {
                [$ain, $aparams] = $DB->get_in_or_equal(array_keys($meta['assigns']), SQL_PARAMS_NAMED, 'sb');
                $sql = "SELECT id, assignment, userid, timemodified
                          FROM {assign_submission}
                         WHERE assignment $ain AND userid $uinsql AND status = :status AND latest = 1
                               AND timemodified <= :asof AND timemodified >= :minlog";
                foreach (
                    helper::fetch($sql, $aparams + $uparams + ['status' => 'submitted', 'asof' => $asof, 'minlog' =>
                    $minlog]) as $s
                ) {
                    $submissions[(int) $s->assignment][(int) $s->userid] = (int) $s->timemodified;
                }
            }
        }

        // Rest of the gradebook: manual items (face-to-face classes, exams...) and other activities.
        $gradepct = [];
        $gradeval = [];
        $exempt = [];
        $ubrig = [];
        $gitems = $DB->get_records_select(
            'grade_items',
            "courseid = :c AND itemtype IN ('mod', 'manual') AND (gradetype = 1 OR (gradetype = 2 AND scaleid > 0))
                 AND grademax > grademin",
            ['c' => $courseid],
            'sortorder',
            'id, itemname, itemtype, itemmodule, iteminstance, grademax, grademin, gradepass, gradetype, scaleid'
        );
        foreach ($gitems as $gi) {
            if ($gi->itemmodule === 'quiz' || in_array((int) $gi->id, $excludedgi, true)) {
                continue; // Quizzes are assessed by attempts.
            }
            // Scale: it only counts if the option from which it passes is known (scales::pass_value).
            $scale = null;
            if ((int) $gi->gradetype === 2) {
                $passvalue = scales::pass_value($gi);
                if ($passvalue === null) {
                    continue;
                }
                $options = scales::options((int) $gi->scaleid);
                $scale = ['options' => $options, 'count' => count($options), 'pass' => $passvalue];
            }
            $cm = null;
            if ($gi->itemtype === 'mod') {
                $cm = $modinfo->get_instances_of($gi->itemmodule)[(int) $gi->iteminstance] ?? null;
                if (!$cm || !$cm->visible || $cm->deletioninprogress || in_array((int) $cm->id, $excluded, true)) {
                    continue;
                }
            }
            $range = (float) $gi->grademax - (float) $gi->grademin;
            $tracked = $gi->itemmodule === 'assign' && isset($meta['assigns'][(int) $gi->iteminstance]);
            $meta['items'][(int) $gi->id] = [
                'id' => (int) $gi->id,
                'name' => $cm ? format_string($cm->name) : format_string($gi->itemname ?? ''),
                'kind' => $gi->itemtype === 'manual' ? 'manual' : ($gi->itemmodule === 'assign' ? 'assign' : 'other'),
                'cmid' => $cm ? (int) $cm->id : 0,
                'modname' => (string) $gi->itemmodule,
                'min' => (float) $gi->grademin,
                'max' => (float) $gi->grademax,
                'passpct' => $scale !== null
                    ? scales::pct($scale['pass'], $scale['count'], $scale['pass'], (float) $pass)
                    : ((float) $gi->gradepass > 0
                        ? 100 * ((float) $gi->gradepass - (float) $gi->grademin) / $range
                        : (float) $pass),
                'scale' => $scale,
                'tracked' => $tracked,
                'n' => 0,
                'avg' => null,
                'first' => null,
                'applied' => false,
            ];
        }
        if ($meta['items'] && $classids) {
            [$iin, $iparams] = $DB->get_in_or_equal(array_keys($meta['items']), SQL_PARAMS_NAMED, 'gi');
            [$cin, $cparams] = $DB->get_in_or_equal($classids, SQL_PARAMS_NAMED, 'cl');
            $sql = "SELECT id, itemid, userid, finalgrade, timemodified
                      FROM {grade_grades}
                     WHERE itemid $iin AND userid $cin AND finalgrade IS NOT NULL AND excluded = 0
                           AND timemodified <= :asof AND timemodified >= :minlog";
            $sums = [];
            $idset = array_flip($ids);
            // Group of each student of the class: an assessment is often applied group by group.
            $byuser = brigades::resolve($courseid)['byuser'];
            $ubrig = [];
            foreach ($classids as $cuid) {
                $bids = (array) ($byuser[(int) $cuid] ?? []);
                if ($bids) {
                    $ubrig[(int) $cuid] = (int) reset($bids);
                }
            }
            $nbybrigade = [];
            foreach (helper::fetch($sql, $iparams + $cparams + ['asof' => $asof, 'minlog' => $minlog]) as $g) {
                $iid = (int) $g->itemid;
                if (isset($ubrig[(int) $g->userid])) {
                    $bid = $ubrig[(int) $g->userid];
                    $nbybrigade[$iid][$bid] = ($nbybrigade[$iid][$bid] ?? 0) + 1;
                }
                $item = &$meta['items'][$iid];
                $range = $item['max'] - $item['min'];
                $pct = $item['scale'] !== null
                    ? scales::pct((float) $g->finalgrade, $item['scale']['count'], $item['scale']['pass'], (float) $pass)
                    : max(0.0, min(100.0, 100 * ((float) $g->finalgrade - $item['min']) / $range));
                $item['n']++;
                $sums[$iid] = ($sums[$iid] ?? 0) + $pct;
                if ($item['first'] === null || (int) $g->timemodified < $item['first']) {
                    $item['first'] = (int) $g->timemodified;
                }
                if (isset($idset[(int) $g->userid])) {
                    $gradepct[(int) $g->userid][$iid] = $pct;
                    $gradeval[(int) $g->userid][$iid] = (float) $g->finalgrade;
                }
                unset($item);
            }
            // Grades excluded in the gradebook: they count neither as a grade nor as "no result".
            $exsql = "SELECT id, itemid, userid FROM {grade_grades} WHERE itemid $iin AND userid $cin AND excluded > 0";
            foreach (helper::fetch($exsql, $iparams + $cparams) as $g) {
                $exempt[(int) $g->userid][(int) $g->itemid] = true;
            }
            $classsize = count($classids);
            $need = max(1, (int) ceil($cfg['appliedpct'] / 100 * $classsize));
            $bsizes = array_count_values($ubrig);
            foreach ($meta['items'] as $iid => &$item) {
                if ($item['n'] > 0) {
                    $item['avg'] = $sums[$iid] / $item['n'];
                }
                // An assessment is considered applied when a large enough part of the group has a grade: in each group,
                // that of the group (so grading one group first does not leave the others "without result"); for those
                // without a group, that of the whole course.
                $item['appliedcourse'] = $item['n'] >= $need && ($item['n'] >= 2 || $classsize < 3);
                $item['appliedby'] = [];
                foreach ($bsizes as $bid => $size) {
                    $nb = (int) ($nbybrigade[$iid][$bid] ?? 0);
                    $needb = max(1, (int) ceil($cfg['appliedpct'] / 100 * $size));
                    $item['appliedby'][$bid] = $nb >= $needb && ($nb >= 2 || $size < 3);
                }
                $item['applied'] = $item['appliedcourse'] || in_array(true, $item['appliedby'], true);
            }
            unset($item);
        }

        // Weight of each assessment in the final grade of the course (gradebook).
        $useweights = !empty($cfg['useweights']);
        $known = [];
        $quizw = $useweights ? gradeweights::by_instance($courseid, 'quiz') : [];
        $itemw = $useweights ? gradeweights::fractions($courseid) : [];
        foreach ($meta['quizzes'] as $qid => $qi) {
            $known['q' . $qid] = $useweights ? ($quizw[$qid] ?? null) : 1.0;
        }
        foreach ($meta['items'] as $iid => $it) {
            $known['g' . $iid] = $useweights ? ($itemw[$iid] ?? null) : 1.0;
        }
        $evalw = gradeweights::complete($known);
        $wtotal = array_sum($evalw);
        foreach ($meta['quizzes'] as $qid => &$qi) {
            $qi['weight'] = $wtotal > 0 ? $evalw['q' . $qid] / $wtotal : 0.0;
        }
        unset($qi);
        foreach ($meta['items'] as $iid => &$it) {
            $it['weight'] = $wtotal > 0 ? $evalw['g' . $iid] / $wtotal : 0.0;
        }
        unset($it);
        $appliedn = count(array_filter($meta['quizzes'], fn($q) => $q['due'] ||
            $q['taken'] > 0)) + count(array_filter($meta['items'], fn($i) => $i['applied']));
        $meta['evalstats'] = ['total' => count($meta['quizzes']) + count($meta['items']), 'applied' => $appliedn, 'weighted' =>
            $useweights && $itemw];
        // Course without any assessment in Moodle (empty gradebook and no assignments with a due date): only activity
        // would remain, and where the course does not use Moodle not entering is no sign of risk. The risk is not calculated.
        $noevals = !$meta['quizzes'] && !$meta['assigns'] && !$meta['items'];
        $meta['noevals'] = $noevals;
        $meta['timeline']['noevals'] = $noevals;

        // Foros.
        $forumposts = [];
        $forumtotal = 0;
        $forums = [];
        foreach ($usable('forum') as $instance => $cm) {
            $forums[$instance] = $instance;
        }
        if ($forums) {
            [$fin, $fparams] = $DB->get_in_or_equal(array_keys($forums), SQL_PARAMS_NAMED, 'fo');
            $nonews = $DB->get_fieldset_select('forum', 'id', "id $fin AND type <> :news", $fparams + ['news' => 'news']);
            if ($nonews) {
                [$fin, $fparams] = $DB->get_in_or_equal($nonews, SQL_PARAMS_NAMED, 'fp');
                $base = "FROM {forum_posts} p
                         JOIN {forum_discussions} d ON d.id = p.discussion
                        WHERE d.forum $fin AND p.deleted = 0 AND p.created > :w1 AND p.created <= :asof AND p.created >= :minlog";
                $bp = $fparams + ['w1' => $w1, 'asof' => $asof, 'minlog' => $minlog];
                $forumtotal = $DB->count_records_sql("SELECT COUNT(1) $base", $bp);
                if ($forumtotal > 0) {
                    $sql = "SELECT p.userid, COUNT(1) AS posts $base AND p.userid $uinsql GROUP BY p.userid";
                    foreach ($DB->get_records_sql($sql, $bp + $uparams) as $row) {
                        $forumposts[(int) $row->userid] = (int) $row->posts;
                    }
                }
            }
        }
        $meta['hasforum'] = $forumtotal > 0;

        // Activities that are not meant for some students (access restrictions), by instance or grade item.
        $restrictions = new restrictions($modinfo, $students);
        $blocked = ['q' => [], 'g' => [], 'a' => []];
        $assignitem = [];
        $itemassign = [];
        foreach ($meta['quizzes'] as $qid => $qi) {
            $done = array_filter($quizbest, fn($r) => isset($r[$qid]));
            $blocked['q'][$qid] = $restrictions->blocked($modinfo->get_cm($qi['cmid']), $done);
        }
        foreach ($meta['items'] as $iid => $item) {
            if ($item['cmid']) {
                $done = array_filter($gradepct, fn($r) => isset($r[$iid]));
                $blocked['g'][$iid] = $restrictions->blocked($modinfo->get_cm($item['cmid']), $done);
                if ($item['tracked']) {
                    $assignitem[$item['cmid']] = $iid;
                }
            }
        }
        foreach ($meta['assigns'] as $aid => $ai) {
            $blocked['a'][$aid] = $restrictions->blocked($modinfo->get_cm($ai['cmid']), $submissions[$aid] ?? []);
            if (isset($assignitem[$ai['cmid']])) {
                $itemassign[$assignitem[$ai['cmid']]] = $aid;
            }
        }

        // Calculation per student.
        $weights = config::weights($cfg);
        $users = [];
        foreach ($students as $uid => $user) {
            $uid = (int) $uid;
            $since = $enrolsince[$uid] ?? null;
            if ($since !== null && $since > $asof) {
                continue; // Not enrolled yet on that date.
            }
            // With the course dates, nothing counts before the course starts.
            $esince = $usedates ? max($since ?? $coursestart, $coursestart) : $since;
            $enroldays = $esince !== null ? recess::class_time($periods, $esince, $asof) / DAYSECS : 999;
            $comp = [];

            // 1. Inactividad.
            $lastts = $last[$uid] ?? null;
            $never = $lastts === null || ($esince !== null && $lastts < $esince);
            $reference = $never ? ($esince ?? $asof) : $lastts;
            $days = (int) floor(recess::class_time($periods, $reference, $asof) / DAYSECS);
            $recessdays = (int) floor(max(0, $asof - $reference) / DAYSECS) - $days;
            $comp['inactivity'] = [
                'risk' => $days <= 1 ? 0.0 : min(1.0, ($days - 1) / max(1, $cfg['inactive_red'] - 1)),
                'data' => ['days' => $days, 'never' => $never, 'recess' => $recessdays],
            ];
            if (isset($unknown[$uid])) {
                $never = false;
                $days = null;
                $comp['inactivity'] = ['risk' => null, 'data' => []];
            }

            // 2. Frecuencia y 3. tendencia.
            [$adr, $adp] = $stats[$uid] ?? [0, 0];
            $effwindow = min($window, $enroldays);
            if ($effwindow >= 3 && !$nologs) {
                $expected = max(1.0, $cfg['activedays'] * $effwindow / $cfgwindow);
                $comp['frequency'] = [
                    'risk' => 1 - min(1.0, $adr / $expected),
                    'data' => ['days' => $adr, 'window' => $window, 'expected' => round($expected, 1)],
                ];
            } else {
                $comp['frequency'] = ['risk' => null, 'data' => []];
            }
            $comp['trend'] = ($adp > 0 && $enroldays > $window && !$nologs) ? [
                'risk' => max(0.0, min(1.0, ($adp - $adr) / $adp)),
                'data' => ['recent' => $adr, 'prev' => $adp],
            ] : ['risk' => null, 'data' => []];

            // Assessments of the student: quizzes (by attempts) and the rest of the gradebook.
            $bests = $quizbest[$uid] ?? [];
            $states = [];
            $owndates = [];
            $pcts = [];
            $failed = 0;
            $due = 0;
            $missed = 0;
            $wres = 0.0;
            $wpsum = 0.0;
            $wfail = 0.0;
            $wdue = 0.0;
            $wmiss = 0.0;
            foreach ($meta['quizzes'] as $qid => $qi) {
                $w = $qi['weight'];
                $close = $quizdates->date($qid, $uid, $qi['timeclose']);
                if ($close !== $qi['timeclose']) {
                    $owndates['q' . $qid] = $close;
                }
                $counts = $close > 0 && $close <= $asof && !($esince !== null && $close < $esince)
                    && (isset($bests[$qid]) || !(isset($quizwait[$uid][$qid]) || isset($blocked['q'][$qid][$uid])));
                if (isset($bests[$qid])) {
                    $pcts[] = $bests[$qid];
                    // Each quiz with its own pass mark (like the other assessments).
                    $isfail = $bests[$qid] < $qi['passpct'] - 1e-6;
                    $failed += $isfail ? 1 : 0;
                    $wres += $w;
                    $wpsum += $w * $bests[$qid];
                    $wfail += $isfail ? $w : 0.0;
                    $states['q' . $qid] = ['pct' => $bests[$qid], 'grade' => null, 'state' => $isfail ? 'failed' : 'passed'];
                } else if ($counts) {
                    $states['q' . $qid] = ['pct' => null, 'grade' => null, 'state' => 'missing'];
                } else if (isset($blocked['q'][$qid][$uid]) && !isset($quizwait[$uid][$qid])) {
                    $states['q' . $qid] = ['pct' => null, 'grade' => null, 'state' => 'notapplicable'];
                } else {
                    $states['q' . $qid] = ['pct' => null, 'grade' => null, 'state' => 'pending'];
                }
                if ($counts) {
                    $due++;
                    $wdue += $w;
                    $missed += isset($bests[$qid]) ? 0 : 1;
                    $wmiss += isset($bests[$qid]) ? 0.0 : $w;
                }
            }
            foreach ($meta['items'] as $iid => $item) {
                $w = $item['weight'];
                if (isset($gradepct[$uid][$iid])) {
                    $p = $gradepct[$uid][$iid];
                    $pcts[] = $p;
                    $isfail = $p < $item['passpct'] - 1e-6;
                    $failed += $isfail ? 1 : 0;
                    $wres += $w;
                    $wpsum += $w * $p;
                    $wfail += $isfail ? $w : 0.0;
                    $states['g' . $iid] = ['pct' => $p, 'grade' => $gradeval[$uid][$iid], 'state' => $isfail ? 'failed' : 'passed'];
                    // With a grade, it was applied: it counts in the total of "no result" (otherwise a single one
                    // without grade would be 100 %).
                    $due++;
                    $wdue += $w;
                    continue;
                }
                $applied = isset($ubrig[$uid]) && isset($item['appliedby'][$ubrig[$uid]])
                    ? $item['appliedby'][$ubrig[$uid]] : ($item['appliedcourse'] ?? $item['applied']);
                $foreign = isset($blocked['g'][$iid][$uid]);
                // An assignment with a date only for others is, for this student, one more assessment of the gradebook.
                $aid = $itemassign[$iid] ?? 0;
                $tracked = $item['tracked'] && (!$aid || $meta['assigns'][$aid]['duedate']
                    || $assigndates->date($aid, $uid, 0));
                $counts = $applied && !$tracked && !$foreign && empty($exempt[$uid][$iid])
                    && !($esince !== null && $item['first'] !== null && $item['first'] < $esince);
                $states['g' . $iid] = ['pct' => null, 'grade' => null, 'state' => $counts ? 'missing'
                    : ($foreign ? 'notapplicable' : 'pending')];
                if ($counts) {
                    $due++;
                    $missed++;
                    $wdue += $w;
                    $wmiss += $w;
                }
            }
            $gradecount = count($pcts);
            $plainavg = $gradecount ? array_sum($pcts) / $gradecount : null;
            // Average and share of failed assessments weighted by the weight of each assessment.
            $avg = $wres > 0 ? $wpsum / $wres : $plainavg;
            $failshare = $gradecount ? ($wres > 0 ? $wfail / $wres : $failed / $gradecount) : null;

            // 4. Performance, 5. failed assessments and 6. assessments without result.
            $comp['gradeperf'] = $avg !== null ? [
                'risk' => max(0.0, min(1.0, 1 - $avg / $pass)),
                'data' => ['avg' => round($avg), 'pass' => $pass, 'n' => $gradecount],
            ] : ['risk' => null, 'data' => []];
            // The risk from failed assessments reaches the maximum when the failed share reaches the red threshold of the rule.
            $failcut = max(0.01, $cfg['fail_red'] / 100);
            $comp['gradefail'] = $gradecount > 0 ? [
                'risk' => min(1.0, $failshare / $failcut),
                'data' => ['failed' => $failed, 'total' => $gradecount, 'share' => (int) round(100 * $failshare),
                    'applied' => $meta['evalstats']['applied'], 'all' => $meta['evalstats']['total']],
            ] : ['risk' => null, 'data' => []];
            $comp['missed'] = $due > 0 ? [
                'risk' => $wdue > 0 ? min(1.0, $wmiss / $wdue) : $missed / $due,
                'data' => ['missed' => $missed, 'total' => $due, 'share' =>
                    $wdue > 0 ? (int) round(100 * $wmiss / $wdue) : (int) round(100 * $missed / $due)],
            ] : ['risk' => null, 'data' => []];

            // 7. Assignments with online submission.
            $assigndue = 0;
            $missing = 0;
            $late = 0;
            $astate = [];
            foreach ($meta['assigns'] as $aid => $ai) {
                $duedate = $assigndates->date($aid, $uid, $ai['duedate']);
                if ($duedate !== $ai['duedate']) {
                    $owndates['a' . $aid] = $duedate;
                }
                $subtime = $submissions[$aid][$uid] ?? null;
                // Graded without an online submission (handed in on paper, for example). A 0 is how many teachers mark
                // that nothing was handed in.
                $graded = $subtime === null && ($gradepct[$uid][$assignitem[$ai['cmid']] ?? 0] ?? 0) > 0;
                if ($subtime === null && !$graded && isset($blocked['a'][$aid][$uid])) {
                    $astate[$aid] = 'notapplicable';
                    continue;
                }
                if (!$duedate || $duedate > $asof || ($esince !== null && $duedate < $esince)) {
                    $astate[$aid] = $subtime !== null ? 'submitted' : ($graded ? 'graded' : 'notdue');
                    continue;
                }
                $assigndue++;
                if ($graded) {
                    $astate[$aid] = 'graded';
                } else if ($subtime === null) {
                    $missing++;
                    $astate[$aid] = 'missing';
                } else if ($subtime > $duedate + 60) {
                    $late++;
                    $astate[$aid] = 'late';
                } else {
                    $astate[$aid] = 'submitted';
                }
            }
            $comp['assign'] = $assigndue > 0 ? [
                'risk' => min(1.0, ($missing + 0.5 * $late) / $assigndue),
                'data' => ['missing' => $missing, 'late' => $late, 'total' => $assigndue],
            ] : ['risk' => null, 'data' => []];

            // 8. Forum participation.
            if ($meta['hasforum'] && $effwindow >= 3) {
                $posts = $forumposts[$uid] ?? 0;
                $comp['forum'] = [
                    'risk' => 1 - min(1.0, $posts / max(1, $cfg['forumposts'])),
                    'data' => ['posts' => $posts, 'window' => $window],
                ];
            } else {
                $comp['forum'] = ['risk' => null, 'data' => []];
            }

            // Score: weighted mean of the indicators with data.
            $sumw = 0;
            $acc = 0.0;
            foreach (config::COMPONENTS as $key) {
                $comp[$key]['weight'] = $weights[$key];
                if ($comp[$key]['risk'] !== null && $weights[$key] > 0) {
                    $sumw += $weights[$key];
                    $acc += $weights[$key] * $comp[$key]['risk'];
                }
            }
            foreach (config::COMPONENTS as $key) {
                $usedcomp = $comp[$key]['risk'] !== null && $weights[$key] > 0 && $sumw > 0;
                $comp[$key]['points'] = $usedcomp ? round(100 * $weights[$key] * $comp[$key]['risk'] / $sumw, 1) : null;
            }
            $score = $sumw > 0 ? round(100 * $acc / $sumw, 1) : null;

            $rawscore = $score;
            $reasons = [];
            $forced = null;
            if ($noevals) {
                $score = null;
                $rawscore = null;
                foreach (config::COMPONENTS as $key) {
                    $comp[$key]['points'] = null;
                }
            } else {
                [$score, $forced] = self::apply_rules(
                    $score,
                    $days ?? 0,
                    $avg,
                    $gradecount,
                    $cfg,
                    $timeline['phase'],
                    $failshare,
                    $failed
                );
                $triggered = self::triggered_rules($days ?? 0, $avg, $gradecount, $cfg, $timeline['phase'], $failshare, $failed);
                foreach ($triggered as $why => $floorvalue) {
                    $reasons[$why] = $floorvalue >= (int) $cfg['red'] ? self::LEVEL_HIGH : self::LEVEL_MEDIUM;
                }
                [$score, $forced] = self::cap_activity_only($score, $forced, $comp, $triggered, $cfg);
            }
            $users[$uid] = [
                'userid' => $uid,
                'score' => $score,
                'rawscore' => $rawscore,
                'level' => self::level_for($score, $cfg),
                'forced' => $forced,
                'noevals' => $noevals,
                'reasons' => $reasons,
                'components' => $comp,
                'lastaccess' => $never ? null : $lastts,
                'daysinactive' => $days,
                'neverseen' => $never,
                'gradeavg' => $avg,
                'gradeavgplain' => $plainavg,
                'gradecount' => $gradecount,
                'failed' => $failed,
                'failshare' => $failshare,
                'items' => $states,
                'assignstate' => $astate,
                'owndates' => $owndates,
                'enrolsince' => $since,
            ];
        }

        return ['users' => $users, 'meta' => $meta, 'students' => $students];
    }

    /**
     * With no grades and no overdue assignments in the course, the score only measures activity: like the inactivity rule
     * (with "Inactivity alone reaches at most medium risk"), it does not go beyond medium risk, unless the inactivity rule
     * itself raises it to high (twice the days of high risk without entering).
     *
     * @param float|null $score Score after the rules.
     * @param string|null $forced Reason of the rules.
     * @param array $comp Indicators of the student.
     * @param int[] $triggered Rules met (triggered_rules).
     * @param array $cfg
     * @return array [score, reason ('activityonly' if it was capped)]
     */
    public static function cap_activity_only(?float $score, ?string $forced, array $comp, array $triggered, array $cfg): array {
        $red = (int) $cfg['red'];
        if (empty($cfg['inactivecap']) || $score === null || $score < $red || ($triggered['inactivity'] ?? 0) >= $red) {
            return [$score, $forced];
        }
        foreach (self::ACADEMIC as $key) {
            if (($comp[$key]['risk'] ?? null) !== null) {
                return [$score, $forced];
            }
        }
        return [(float) ($red - 1), 'activityonly'];
    }

    /**
     * Applies the inactivity, performance and failed assessments rules: if they are met, the score rises to the
     * threshold of the corresponding level. Before the course starts none is applied; during the preliminary
     * weeks only the academic rules (with grades) are applied, not the inactivity one.
     *
     * @param float|null $score Base score (weighted mean).
     * @param int $days Days without access.
     * @param float|null $gradeavg Weighted average of the assessments (%).
     * @param int $gradecount Assessments with result.
     * @param array $cfg
     * @param string $phase Course phase.
     * @param float|null $failshare Share (0 to 1) of the assessments with result that were failed, weighted by their weight.
     * @param int $failed Failed assessments.
     * @return array [final score, reason ('inactivity' | 'performance' | 'failures' | 'combined' | null)]
     */
    public static function apply_rules(
        ?float $score,
        int $days,
        ?float $gradeavg,
        int $gradecount,
        array $cfg,
        string $phase = 'running',
        ?float $failshare = null,
        int $failed = 0
    ): array {
        $triggered = self::triggered_rules($days, $gradeavg, $gradecount, $cfg, $phase, $failshare, $failed);
        $floor = 0;
        $reason = null;
        foreach ($triggered as $why => $value) {
            if ($value > $floor) {
                $floor = $value;
                $reason = $why;
            }
        }
        // The signals add up: whoever both reaches the high risk days without entering and has a low academic result rises
        // to high. Where inactivity alone can reach high risk (online courses), the medium risk days are enough. The low
        // average and the failed assessments are the same signal (the grades): together they do not add up.
        $academic = isset($triggered['performance']) || isset($triggered['failures']);
        $inactive = isset($triggered['inactivity']) && (empty($cfg['inactivecap']) || $days >= (int) $cfg['inactive_red']);
        if ($inactive && $academic && $floor < (int) $cfg['red']) {
            $floor = (int) $cfg['red'];
            $reason = 'combined';
        }
        if ($reason !== null && ($score === null || $score < $floor)) {
            return [(float) $floor, $reason];
        }
        return [$score, null];
    }

    /**
     * Rules met by a student, each with the minimum score it forces (the level threshold). They are all evaluated
     * independently: a student can be at risk at the same time because of inactivity, performance and
     * failed assessments, even if their score is already above those thresholds.
     *
     * @param int $days Days without access.
     * @param float|null $gradeavg Weighted average of the assessments (%).
     * @param int $gradecount Assessments with result.
     * @param array $cfg
     * @param string $phase Course phase.
     * @param float|null $failshare Share (0 to 1) of what was graded that was failed, weighted by the weight.
     * @param int $failed Failed assessments.
     * @return int[] Reason ('inactivity' | 'performance' | 'failures') => minimum score (amber or red threshold).
     */
    public static function triggered_rules(
        int $days,
        ?float $gradeavg,
        int $gradecount,
        array $cfg,
        string $phase = 'running',
        ?float $failshare = null,
        int $failed = 0
    ): array {
        $out = [];
        if ($phase === 'notstarted') {
            return $out;
        }
        if (!empty($cfg['forcelevels']) && $phase !== 'initial') {
            if ($days >= $cfg['inactive_red']) {
                // Alone, inactivity reaches high risk only if it is very long (twice the days of high
                // risk): where Moodle supports face-to-face classes, not entering is not dropout if grades are fine.
                // With an academic signal at the same time, the combined rule raises it to high (apply_rules).
                $alone = !empty($cfg['inactivecap']) && $days < 2 * (int) $cfg['inactive_red'];
                $out['inactivity'] = (int) ($alone ? $cfg['amber'] : $cfg['red']);
            } else if ($days >= $cfg['inactive_amber']) {
                $out['inactivity'] = (int) $cfg['amber'];
            }
        }
        if (!empty($cfg['forceperf']) && $gradecount >= 2 && $gradeavg !== null) {
            if ($gradeavg < $cfg['perf_red']) {
                $out['performance'] = (int) $cfg['red'];
            } else if ($gradeavg < $cfg['passpercent']) {
                $out['performance'] = (int) $cfg['amber'];
            }
        }
        if (!empty($cfg['forcefail']) && $failshare !== null && $failed >= 1 && $gradecount >= (int) $cfg['fail_min']) {
            if ($failshare * 100 >= $cfg['fail_red'] - 1e-6 && $failed >= 2) {
                $out['failures'] = (int) $cfg['red'];
            } else if ($failshare * 100 >= $cfg['fail_amber'] - 1e-6) {
                $out['failures'] = (int) $cfg['amber'];
            }
        }
        return $out;
    }

    /**
     * Level (green / amber / red) from the final score.
     *
     * @param float|null $score
     * @param array $cfg
     * @return int
     */
    public static function level_for(?float $score, array $cfg): int {
        if ($score === null) {
            return self::LEVEL_NONE;
        }
        if ($score >= $cfg['red']) {
            return self::LEVEL_HIGH;
        }
        return $score >= $cfg['amber'] ? self::LEVEL_MEDIUM : self::LEVEL_LOW;
    }

    /**
     * Time offset (seconds) of the current user from UTC.
     *
     * @param int $time
     * @return int
     */
    public static function tz_offset(int $time): int {
        $tz = \core_date::get_user_timezone_object();
        return (int) $tz->getOffset(new \DateTime('@' . $time));
    }
}
