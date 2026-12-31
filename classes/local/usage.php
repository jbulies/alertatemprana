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
 * Plugin usage: who uses it, where and with what effect on the students at high risk.
 *
 * Visits are stored only with usage tracking enabled in the site settings (one row per person, page,
 * course and day, with the number of visits). The actions (follow-ups, risk files, notes, justified risks) and the
 * effect come from the plugin tables, which already store author and date.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class usage {
    /** @var string Visits table. */
    public const TABLE = 'local_alertatemprana_usage';

    /** @var int[] Periods that can be chosen (days). */
    public const PERIODS = [7, 30, 90];

    /** @var string[] Group of each page, to show them (usage_page_<group> strings). */
    public const PAGES = [
        'overview' => 'course',
        'students' => 'students',
        'student' => 'students',
        'followup' => 'followup',
        'expedientes' => 'followup',
        'expediente' => 'followup',
        'item' => 'analysis',
        'itemscores' => 'analysis',
        'validation' => 'analysis',
        'diagnostics' => 'setup',
        'settings' => 'setup',
        'help' => 'help',
        'myyear' => 'myyear',
        'global' => 'global',
        'guides' => 'guides',
        'export' => 'exports',
    ];

    /** @var string[] Roles of the people, in display order. */
    public const ROLES = ['teacher', 'guide', 'coordinator', 'other'];

    /**
     * Whether usage tracking is enabled.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return (bool) get_config('local_alertatemprana', 'usagetracking');
    }

    /**
     * Start of the day (server time zone, the same for everybody).
     *
     * @param int $time
     * @return int
     */
    public static function day(int $time): int {
        return usergetmidnight($time, \core_date::get_server_timezone());
    }

    /**
     * Records a visit of the current user. It does nothing with tracking disabled, for guests or when an
     * administrator is logged in as another user.
     *
     * @param string $page Key of PAGES.
     * @param int $courseid 0 on the site pages.
     * @param int|null $now
     */
    public static function record(string $page, int $courseid = 0, ?int $now = null): void {
        global $DB, $USER;
        if (!self::enabled() || empty($USER->id) || isguestuser() || \core\session\manager::is_loggedinas()) {
            return;
        }
        if (!isset(self::PAGES[$page])) {
            debugging('Unknown usage page: ' . $page, DEBUG_DEVELOPER);
            return;
        }
        $now = $now ?? time();
        $key = ['userid' => (int) $USER->id, 'courseid' => $courseid, 'page' => $page, 'day' => self::day($now)];
        try {
            $id = $DB->get_field(self::TABLE, 'id', $key);
            if ($id) {
                $DB->execute(
                    'UPDATE {' . self::TABLE . '} SET hits = hits + 1, timemodified = :now WHERE id = :id',
                    ['now' => $now, 'id' => $id]
                );
            } else {
                $DB->insert_record(self::TABLE, (object) ($key + ['hits' => 1, 'timemodified' => $now]));
            }
        } catch (\dml_exception $e) {
            // Two requests at once: the other one created the row. Losing a visit does not matter; breaking the page does.
            debugging('Could not record the visit: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Nightly task: with tracking disabled everything is deleted; otherwise, whatever is older than the retention period.
     */
    public static function purge_old(): void {
        global $DB;
        if (!self::enabled()) {
            $DB->delete_records(self::TABLE);
            return;
        }
        $days = (int) (get_config('local_alertatemprana', 'retentiondays') ?: 400);
        $DB->delete_records_select(self::TABLE, 'day < :limit', ['limit' => self::day(time()) - $days * DAYSECS]);
    }

    /**
     * When the setting changes: when enabled, the start of tracking is stored; when disabled, what was tracked is deleted.
     *
     * @param string $name Full name of the setting (passed by Moodle; not used).
     */
    public static function setting_changed(string $name = ''): void {
        global $DB;
        if (self::enabled()) {
            set_config('usagesince', time(), 'local_alertatemprana');
        } else {
            $DB->delete_records(self::TABLE);
            unset_config('usagesince', 'local_alertatemprana');
        }
    }

    /**
     * Data of the usage report of a period.
     *
     * @param int $days Days of the period (today included).
     * @param int|null $now
     * @return array [from, latest (day of the last snapshot or 0), people (userid => row), courses (courseid => row),
     *     totals]
     */
    public static function report(int $days, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $from = self::day($now) - ($days - 1) * DAYSECS;
        $visits = self::visits($from);
        $actions = self::actions($from);
        $courses = self::courses($from, $now, array_keys($visits['bycourse'] + $actions['bycourse']));
        $teachers = self::teachers(array_keys($courses));
        $guides = self::guides($from, $now);
        $effect = self::effect(array_keys($courses), $from);

        // Asignaturas.
        foreach ($courses as $cid => &$c) {
            $c['teachers'] = array_keys($teachers['bycourse'][$cid] ?? []);
            $c['visits'] = 0;
            $c['lastvisit'] = 0;
            foreach ($c['teachers'] as $uid) {
                $c['visits'] += $visits['pairs'][$uid][$cid]['hits'] ?? 0;
                $c['lastvisit'] = max($c['lastvisit'], $visits['pairs'][$uid][$cid]['last'] ?? 0);
            }
            $c['actions'] = $actions['bycourse'][$cid] ?? 0;
            $c += $effect['courses'][$cid] ?? self::empty_effect();
        }
        unset($c);

        // People: whoever has a role, whoever entered and whoever recorded something.
        $uids = array_keys($teachers['byuser'] + $guides + $visits['byuser'] + $actions['byuser']);
        $users = [];
        foreach (array_chunk($uids, 1000) as $chunk) {
            $users += $DB->get_records_list('user', 'id', $chunk);
        }
        $people = [];
        foreach ($uids as $uid) {
            $user = $users[$uid] ?? null;
            if (!$user || $user->deleted) {
                continue;
            }
            $mycourses = array_keys($teachers['byuser'][$uid] ?? []);
            $roles = [];
            if ($mycourses) {
                $roles[] = 'teacher';
            }
            foreach ($guides[$uid] ?? [] as $a) {
                $roles[] = $a['role'];
            }
            $v = $visits['byuser'][$uid] ?? ['hits' => 0, 'days' => 0, 'last' => 0, 'pages' => []];
            $row = [
                'user' => $user,
                'roles' => $roles ? array_values(array_unique($roles)) : ['other'],
                'courses' => $mycourses,
                'assignments' => array_values(array_unique(array_column($guides[$uid] ?? [], 'label'))),
                'hits' => $v['hits'],
                'days' => $v['days'],
                'last' => $v['last'],
                'pages' => $v['pages'],
                'actions' => $actions['byuser'][$uid] ?? self::empty_actions(),
            ] + self::empty_effect();
            // Effect in their courses (only for teachers).
            foreach ($mycourses as $cid) {
                foreach (array_keys(self::empty_effect()) as $key) {
                    if ($key === 'delays') {
                        $row['delays'] = array_merge($row['delays'], $courses[$cid]['delays']);
                    } else if ($courses[$cid][$key] !== null) {
                        $row[$key] = (int) $row[$key] + $courses[$cid][$key];
                    }
                }
            }
            $people[$uid] = $row;
        }

        // Totales.
        $totals = ['people' => 0, 'active' => 0, 'hits' => 0, 'actions' => 0] + self::empty_effect();
        foreach ($people as $p) {
            if ($p['roles'] !== ['other']) {
                $totals['people']++;
                $totals['active'] += $p['days'] > 0 ? 1 : 0;
            }
            $totals['hits'] += $p['hits'];
            $totals['actions'] += array_sum($p['actions']) - $p['actions']['messages'];
        }
        foreach ($courses as $c) {
            foreach (array_keys(self::empty_effect()) as $key) {
                if ($key === 'delays') {
                    $totals['delays'] = array_merge($totals['delays'], $c['delays']);
                } else if ($c[$key] !== null) {
                    $totals[$key] = (int) $totals[$key] + $c[$key];
                }
            }
        }
        return ['from' => $from, 'latest' => $effect['latest'], 'people' => $people, 'courses' => $courses,
            'totals' => $totals];
    }

    /**
     * Empty effect figures: high and unattended are null if there is no recent snapshot.
     *
     * @return array
     */
    private static function empty_effect(): array {
        return ['high' => null, 'unattended' => null, 'cases' => 0, 'due' => 0, 'ontime' => 0, 'left' => 0, 'delays' => []];
    }

    /**
     * Empty actions of a person.
     *
     * @return int[]
     */
    private static function empty_actions(): array {
        return ['followups' => 0, 'messages' => 0, 'expedientes' => 0, 'notes' => 0, 'justified' => 0];
    }

    /**
     * Visits of the period.
     *
     * @param int $from
     * @return array [byuser (hits, days, last, pages group => visits), pairs (userid => courseid => hits, last), bycourse]
     */
    private static function visits(int $from): array {
        $out = ['byuser' => [], 'pairs' => [], 'bycourse' => []];
        $rows = helper::fetch(
            'SELECT userid, courseid, page, day, hits, timemodified FROM {' . self::TABLE . '} WHERE day >= :from',
            ['from' => $from]
        );
        $days = [];
        foreach ($rows as $r) {
            $uid = (int) $r->userid;
            $cid = (int) $r->courseid;
            $hits = (int) $r->hits;
            $u = &$out['byuser'][$uid];
            $u ??= ['hits' => 0, 'days' => 0, 'last' => 0, 'pages' => []];
            $u['hits'] += $hits;
            $u['last'] = max($u['last'], (int) $r->timemodified);
            $group = self::PAGES[$r->page] ?? 'course';
            $u['pages'][$group] = ($u['pages'][$group] ?? 0) + $hits;
            $days[$uid][(int) $r->day] = true;
            unset($u);
            if ($cid) {
                $p = &$out['pairs'][$uid][$cid];
                $p ??= ['hits' => 0, 'last' => 0];
                $p['hits'] += $hits;
                $p['last'] = max($p['last'], (int) $r->timemodified);
                unset($p);
                $out['bycourse'][$cid] = true;
            }
        }
        foreach ($days as $uid => $list) {
            $out['byuser'][$uid]['days'] = count($list);
            arsort($out['byuser'][$uid]['pages']);
        }
        // The last visit ever (not only that of the period).
        foreach (
            helper::fetch(
                'SELECT userid, MAX(timemodified) AS t FROM {' . self::TABLE . '} WHERE day < :from GROUP BY userid',
                ['from' => $from]
            ) as $r
        ) {
            $uid = (int) $r->userid;
            $out['byuser'][$uid] ??= ['hits' => 0, 'days' => 0, 'last' => 0, 'pages' => []];
            $out['byuser'][$uid]['last'] = max($out['byuser'][$uid]['last'], (int) $r->t);
        }
        return $out;
    }

    /**
     * Actions recorded in the period, by author and by course.
     *
     * @param int $from
     * @return array [byuser (userid => empty_actions()), bycourse (courseid => number of actions)]
     */
    private static function actions(int $from): array {
        $out = ['byuser' => [], 'bycourse' => []];
        $add = function (int $uid, int $cid, string $key, int $n) use (&$out): void {
            if ($uid > 0) {
                $out['byuser'][$uid] ??= self::empty_actions();
                $out['byuser'][$uid][$key] += $n;
            }
            if ($cid > 0 && $key !== 'messages') {
                $out['bycourse'][$cid] = ($out['bycourse'][$cid] ?? 0) + $n;
            }
        };
        $p = ['from' => $from];
        foreach (
            helper::fetch('SELECT authorid, courseid, COUNT(1) AS n, SUM(messagesent) AS m
                             FROM {local_alertatemprana_fup}
                            WHERE timecreated >= :from
                         GROUP BY authorid, courseid', $p) as $r
        ) {
            $add((int) $r->authorid, (int) $r->courseid, 'followups', (int) $r->n);
            $add((int) $r->authorid, (int) $r->courseid, 'messages', (int) $r->m);
        }
        // Risk files and measures: the record stores who modified it last.
        foreach (['local_alertatemprana_exp', 'local_alertatemprana_med'] as $table) {
            foreach (
                helper::fetch("SELECT usermodified, courseid, COUNT(1) AS n
                                 FROM {" . $table . "}
                                WHERE timecreated >= :from
                             GROUP BY usermodified, courseid", $p) as $r
            ) {
                $add((int) $r->usermodified, (int) $r->courseid, 'expedientes', (int) $r->n);
            }
        }
        foreach (
            helper::fetch('SELECT authorid, courseid, kind, COUNT(1) AS n
                             FROM {local_alertatemprana_gnote}
                            WHERE timecreated >= :from
                         GROUP BY authorid, courseid, kind', $p) as $r
        ) {
            // The note of a tutor about a course is not activity of the teachers of that course.
            $cid = $r->kind === guidenotes::KIND_NOTICE ? (int) $r->courseid : 0;
            $add((int) $r->authorid, $cid, 'notes', (int) $r->n);
        }
        foreach (
            helper::fetch('SELECT authorid, courseid, COUNT(1) AS n
                             FROM {local_alertatemprana_dis}
                            WHERE timecreated >= :from
                         GROUP BY authorid, courseid', $p) as $r
        ) {
            $add((int) $r->authorid, (int) $r->courseid, 'justified', (int) $r->n);
        }
        return $out;
    }

    /**
     * Courses of the report: with Early warning enabled, running at some point of the period and with snapshots,
     * visits or actions in it.
     *
     * @param int $from
     * @param int $now
     * @param int[] $used Courses with visits or actions in the period.
     * @return array courseid => [course]
     */
    private static function courses(int $from, int $now, array $used): array {
        global $DB;
        $ids = array_map('intval', $DB->get_fieldset_sql(
            'SELECT DISTINCT courseid FROM {local_alertatemprana_snap} WHERE snapdate >= :from',
            ['from' => $from]
        ));
        $ids = array_unique(array_merge($ids, $used));
        $out = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'c');
            $records = $DB->get_records_select(
                'course',
                "id $in AND id <> :site AND startdate <= :now AND (enddate = 0 OR enddate <= startdate OR enddate >= :from)
                    AND (visible = 1 OR (enddate > startdate AND enddate < :now2))",
                $params + ['site' => SITEID, 'now' => $now, 'now2' => $now, 'from' => $from],
                'shortname',
                'id, shortname, fullname, category, startdate, enddate'
            );
            foreach ($records as $course) {
                if (config::is_enabled((int) $course->id)) {
                    $out[(int) $course->id] = ['course' => $course];
                }
            }
        }
        uasort($out, fn($a, $b) => strcmp($a['course']->shortname, $b['course']->shortname));
        return $out;
    }

    /**
     * Teachers of the courses: enrolled in the course and allowed to record follow-ups, whether their role comes
     * from the course or is inherited from the category (a teacher assigned in the category is a teacher of all its courses).
     * Suspended or expired enrolments count (a course that has just ended still has its teacher); suspended
     * accounts do not.
     *
     * @param int[] $courseids
     * @return array [byuser (userid => courseid => true), bycourse (courseid => userid => true)]
     */
    private static function teachers(array $courseids): array {
        $out = ['byuser' => [], 'bycourse' => []];
        foreach ($courseids as $cid) {
            $users = get_enrolled_users(
                \context_course::instance($cid),
                'local/alertatemprana:followup',
                0,
                'u.id, u.suspended',
                null,
                0,
                0,
                false
            );
            foreach ($users as $u) {
                if (!$u->suspended) {
                    $out['byuser'][(int) $u->id][$cid] = true;
                    $out['bycourse'][$cid][(int) $u->id] = true;
                }
            }
        }
        return $out;
    }

    /**
     * Class tutors and year coordinators current at some point of the period.
     *
     * @param int $from
     * @param int $now
     * @return array userid => [[role, label]]
     */
    private static function guides(int $from, int $now): array {
        global $DB;
        $out = [];
        $records = $DB->get_records_select(
            guides::TABLE,
            'timestart <= :now AND (timeend = 0 OR timeend >= :from)',
            ['now' => $now, 'from' => $from],
            'role ASC, timestart DESC'
        );
        foreach ($records as $a) {
            $out[(int) $a->userid][] = ['role' => $a->role, 'label' => guideviews::assignment_label($a)];
        }
        return $out;
    }

    /**
     * Effect on the students of each course.
     *
     * - high and unattended: today (last snapshot, if it is from the last two days), with the rule of My year.
     * - cases: high risk cases that started in the period (the day of the snapshot when high risk is reached).
     * - due: of them, those that have lasted 7 days already; ontime: those that had a follow-up, risk file or justified risk in
     *   those 7 days; delays: days until the first action of each attended case; left: cases that already left high risk.
     *
     * @param int[] $courseids
     * @param int $from
     * @return array [latest, courses (courseid => empty_effect())]
     */
    private static function effect(array $courseids, int $from): array {
        global $DB;
        $out = ['latest' => 0, 'courses' => []];
        if (!$courseids) {
            return $out;
        }
        foreach ($courseids as $cid) {
            $out['courses'][$cid] = self::empty_effect();
        }
        $latest = (int) $DB->get_field_sql('SELECT MAX(snapdate) FROM {local_alertatemprana_snap}');
        $out['latest'] = $latest;
        $high = calculator::LEVEL_HIGH;
        [$cin, $cparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'ec');

        // Today: high risk without a justified alert and, of them, without follow-up (the same rule as My year).
        if ($latest >= self::day(time()) - 2 * DAYSECS) {
            foreach ($courseids as $cid) {
                $out['courses'][$cid]['high'] = 0;
                $out['courses'][$cid]['unattended'] = 0;
            }
            $candidates = helper::fetch(
                "SELECT s.id, s.courseid, s.userid
                   FROM {local_alertatemprana_snap} s
              LEFT JOIN {local_alertatemprana_dis} d ON d.courseid = s.courseid AND d.userid = s.userid AND d.active = 1
                        AND (d.timeuntil = 0 OR d.timeuntil >= :now)
                  WHERE s.snapdate = :day AND s.courseid $cin AND s.level = :high AND d.id IS NULL",
                $cparams + ['day' => $latest, 'now' => time(), 'high' => $high]
            );
            $byuser = [];
            foreach ($candidates as $c) {
                $out['courses'][(int) $c->courseid]['high']++;
                $byuser[(int) $c->userid][] = (int) $c->courseid;
            }
            foreach (array_chunk(array_keys($byuser), 1000) as $chunk) {
                $fups = sitestats::last_followups($chunk);
                $list = [];
                foreach ($chunk as $uid) {
                    foreach ($byuser[$uid] as $cid) {
                        $list[$cid][$uid] = ['short' => '', 'fup' => $fups[$cid][$uid] ?? 0, 'snapshots' => true];
                    }
                }
                foreach (guideviews::without_followup($list, $latest, true) as $items) {
                    foreach ($items as $item) {
                        $out['courses'][(int) $item['cid']]['unattended']++;
                    }
                }
            }
        }

        // Actions of each student in each course since the start of the period.
        $acts = [];
        $sources = [
            "SELECT id, courseid, userid, timecreated FROM {local_alertatemprana_fup} WHERE status <> 'pending' AND courseid",
            'SELECT id, courseid, userid, timecreated FROM {local_alertatemprana_exp} WHERE courseid',
            'SELECT id, courseid, userid, timecreated FROM {local_alertatemprana_dis} WHERE courseid',
        ];
        foreach ($sources as $sql) {
            foreach (helper::fetch("$sql $cin AND timecreated >= :from", $cparams + ['from' => $from]) as $r) {
                $acts[(int) $r->courseid][(int) $r->userid][] = (int) $r->timecreated;
            }
        }

        // Cases: the snapshots of the students who were at high risk in the period are gone through.
        $rs = $DB->get_recordset_sql(
            "SELECT s.id, s.courseid, s.userid, s.snapdate, s.level
               FROM {local_alertatemprana_snap} s
               JOIN (SELECT DISTINCT courseid, userid
                       FROM {local_alertatemprana_snap}
                      WHERE snapdate >= :f1 AND level = :h1) h ON h.courseid = s.courseid AND h.userid = s.userid
              WHERE s.snapdate >= :f2 AND s.courseid $cin
           ORDER BY s.courseid, s.userid, s.snapdate",
            $cparams + ['f1' => $from, 'h1' => $high, 'f2' => $from - DAYSECS]
        );
        // The terms are counted in days with classes.
        $recesses = recess::course_periods($courseids);
        $key = '';
        $prev = null;
        $open = null;
        $close = function (?array $case, bool $left) use (&$out, &$acts, $latest, $recesses): void {
            if ($case === null) {
                return;
            }
            [$cid, $uid, $start] = $case;
            $c = &$out['courses'][$cid];
            $c['cases']++;
            $c['left'] += $left ? 1 : 0;
            $first = null;
            foreach ($acts[$cid][$uid] ?? [] as $t) {
                if ($t >= $start && ($first === null || $t < $first)) {
                    $first = $t;
                }
            }
            if ($first !== null) {
                $c['delays'][] = recess::class_time($recesses[$cid], $start, $first) / DAYSECS;
            }
            if (recess::class_time($recesses[$cid], $start, $latest) >= guideviews::HIGHDAYS * DAYSECS) {
                $c['due']++;
                $c['ontime'] += $first !== null
                    && recess::class_time($recesses[$cid], $start, $first) < guideviews::HIGHDAYS * DAYSECS ? 1 : 0;
            }
            unset($c);
        };
        foreach ($rs as $s) {
            $k = $s->courseid . ':' . $s->userid;
            if ($k !== $key) {
                $close($open, false);
                $open = null;
                $key = $k;
                $prev = null;
            }
            $ishigh = (int) $s->level === $high;
            if ($ishigh && ($prev === null || !$prev) && (int) $s->snapdate >= $from) {
                $open = [(int) $s->courseid, (int) $s->userid, (int) $s->snapdate];
            } else if (!$ishigh && $open !== null) {
                $close($open, true);
                $open = null;
            }
            $prev = $ishigh;
        }
        $close($open, false);
        $rs->close();
        return $out;
    }

    /**
     * Median of a list of numbers.
     *
     * @param float[] $values
     * @return float|null
     */
    public static function median(array $values): ?float {
        if (!$values) {
            return null;
        }
        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);
        return $n % 2 ? (float) $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
    }
}
