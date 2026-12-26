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
 * Overview of the whole site for the administration: risk per year, courses with most risk and evolution.
 *
 * The heavy part (going through all the snapshots of the site) is done once a day, in the nightly task, and stored in
 * local_alertatemprana_daystat: one row per year (category with cohorts) and day, plus one for the site. Opening the page
 * only reads those rows, so the cost does not depend on how many people open it nor how often.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sitestats {
    /** @var string Table of the daily summary. */
    private const TABLE = 'local_alertatemprana_daystat';

    /** @var int Days the summary is kept (somewhat more than an academic year). */
    public const KEEPDAYS = 400;

    /** @var int Days back filled with the snapshots already stored (the 12 weeks of the evolution). */
    public const BACKFILLDAYS = 84;

    /** @var int Courses shown in "with most risk". */
    public const TOPSUBJECTS = 10;

    /** @var int Minimum students of a course to enter "with most risk" (with fewer, the percentage is misleading). */
    public const MINSTUDENTS = 10;

    /**
     * Nightly task: summary of the last day with snapshots, missing earlier days and cleanup.
     *
     * @param int $budget Maximum seconds to fill earlier days (whatever is left is done the next night).
     * @return int Days calculated.
     */
    public static function run(int $budget = 120): int {
        global $DB;
        $latest = (int) $DB->get_field_sql('SELECT MAX(snapdate) FROM {local_alertatemprana_snap}');
        if (!$latest) {
            return 0;
        }
        $done = self::store_day($latest) ? 1 : 0;
        $done += self::backfill($latest, time() + $budget);
        $DB->delete_records_select(self::TABLE, 'snapdate < :old', ['old' => $latest - self::KEEPDAYS * DAYSECS]);
        return $done;
    }

    /**
     * Fills the days of the last 12 weeks that have snapshots and no summary yet (without "no follow-up":
     * it cannot be rebuilt for past days).
     *
     * @param int $latest Last day with snapshots.
     * @param int $deadline Time limit.
     * @return int Days calculated.
     */
    public static function backfill(int $latest, int $deadline): int {
        global $DB;
        $since = $latest - self::BACKFILLDAYS * DAYSECS;
        $have = array_flip(array_map('intval', $DB->get_fieldset_select(
            self::TABLE,
            'snapdate',
            'categoryid = 0 AND snapdate >= :since',
            ['since' => $since]
        )));
        $days = array_map('intval', $DB->get_fieldset_sql(
            'SELECT DISTINCT snapdate FROM {local_alertatemprana_snap} WHERE snapdate >= :since AND snapdate < :latest',
            ['since' => $since, 'latest' => $latest]
        ));
        rsort($days);
        $done = 0;
        foreach ($days as $day) {
            if (isset($have[$day])) {
                continue;
            }
            if (time() > $deadline) {
                break;
            }
            $done += self::store_day($day, false) ? 1 : 0;
        }
        return $done;
    }

    /**
     * Calculates and stores the summary of a day: students at high and medium risk (their highest level among the running
     * courses, with dismissed alerts as low risk, as in My year) per year and on the whole site.
     *
     * @param int $day Start of the day of the snapshots.
     * @param bool $unattended Also calculate "no follow-up" (only makes sense for the last day).
     * @return bool Whether there were snapshots of running courses that day.
     */
    public static function store_day(int $day, bool $unattended = true): bool {
        global $DB;
        $courseids = self::day_courses($day);
        if (!$courseids) {
            return false;
        }
        [$cin, $cparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'dc');
        $dis = "LEFT JOIN {local_alertatemprana_dis} d ON d.courseid = s.courseid AND d.userid = s.userid AND d.active = 1
                          AND (d.timeuntil = 0 OR d.timeuntil >= :now)";
        $params = $cparams + ['day' => $day, 'now' => time()];
        // A dismissed alert counts as low risk (integer constant: it is written in the query).
        $low = (int) calculator::LEVEL_LOW;
        $levels = array_map('intval', $DB->get_records_sql_menu(
            "SELECT s.userid, MAX(CASE WHEN d.id IS NULL OR s.level < $low THEN s.level ELSE $low END) AS lvl
               FROM {local_alertatemprana_snap} s
               $dis
              WHERE s.snapdate = :day AND s.courseid $cin
           GROUP BY s.userid",
            $params
        ));
        // What each student failed that day: courses with the total failing and whether they have some failed
        // assessment. The days before 0.19.0 do not have it (no data, -1).
        $fails = helper::fetch(
            "SELECT s.userid, SUM(CASE WHEN s.totalfailing = 1 THEN 1 ELSE 0 END) AS nfailing,
                    MAX(COALESCE(s.failedevals, 0)) AS maxfailed, COUNT(s.failedevals) AS known
               FROM {local_alertatemprana_snap} s
              WHERE s.snapdate = :day AND s.courseid $cin
           GROUP BY s.userid",
            $cparams + ['day' => $day]
        );
        $fails = array_column($fails, null, 'userid');
        $known = (bool) array_filter($fails, fn($f) => (int) $f->known > 0);
        $without = null;
        if ($unattended) {
            $candidates = helper::fetch(
                "SELECT s.id, s.courseid, s.userid
                   FROM {local_alertatemprana_snap} s
                   $dis
                  WHERE s.snapdate = :day AND s.courseid $cin AND s.level = :high AND d.id IS NULL",
                $params + ['high' => calculator::LEVEL_HIGH]
            );
            $without = self::without_followup($candidates, $day);
        }
        $count = fn(array $uids): array => self::count_students($uids, $levels, $fails, $known, $without);
        $now = time();
        // The whole site: the students with snapshots that day.
        $records = [(object) (['snapdate' => $day, 'categoryid' => 0, 'timecreated' => $now] + $count($levels))];
        // Each year: all the students of its cohorts, as in My year (also those without analysed courses).
        foreach (self::year_members() as $catid => $members) {
            $records[] = (object) (['snapdate' => $day, 'categoryid' => $catid, 'timecreated' => $now] + $count($members));
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABLE, ['snapdate' => $day]);
        $DB->insert_records(self::TABLE, $records);
        $transaction->allow_commit();
        return true;
    }

    /**
     * Figures of a set of students.
     *
     * @param array $uids userid => anything.
     * @param int[] $levels userid => highest level among their courses.
     * @param \stdClass[] $fails userid => (nfailing, maxfailed).
     * @param bool $known Whether it is known what was failed (if not, -1).
     * @param bool[]|null $without userid => true if without follow-up (null: not calculated, -1).
     * @return int[] [students, high, medium, unattended, failing, failing2, failed]
     */
    private static function count_students(array $uids, array $levels, array $fails, bool $known, ?array $without): array {
        $row = ['students' => count($uids), 'high' => 0, 'medium' => 0, 'unattended' => $without === null ? -1 : 0,
            'failing' => $known ? 0 : -1, 'failing2' => $known ? 0 : -1, 'failed' => $known ? 0 : -1];
        foreach ($uids as $uid => $unused) {
            if ($known && isset($fails[$uid])) {
                $row['failing'] += (int) $fails[$uid]->nfailing >= 1 ? 1 : 0;
                $row['failing2'] += (int) $fails[$uid]->nfailing >= 2 ? 1 : 0;
                $row['failed'] += (int) $fails[$uid]->maxfailed > 0 ? 1 : 0;
            }
            $level = $levels[$uid] ?? -1;
            $row['high'] += $level === calculator::LEVEL_HIGH ? 1 : 0;
            $row['medium'] += $level === calculator::LEVEL_MEDIUM ? 1 : 0;
            if ($without !== null && isset($without[$uid])) {
                $row['unattended']++;
            }
        }
        return $row;
    }

    /**
     * Figures of the site and of each year from the same rows as the global list, so that a card and the list it opens
     * always say the same. The daily summary would not do: it keeps the figures of the night (without the dismissals and
     * follow-ups recorded since) and leaves out a course without a snapshot that night, which the list does show.
     *
     * @param \stdClass[] $snaps From views::latest_snapshots().
     * @return array [rows as in latest() (0 = the whole site), years where nobody was analysed (category => true)]
     */
    public static function current(array $snaps): array {
        $levels = [];
        $fails = [];
        $known = false;
        foreach ($snaps as $s) {
            $uid = (int) $s->userid;
            $levels[$uid] = max($levels[$uid] ?? -1, (int) $s->level);
            $fails[$uid] ??= (object) ['nfailing' => 0, 'maxfailed' => 0];
            $fails[$uid]->nfailing += (int) $s->totalfailing === 1 ? 1 : 0;
            $fails[$uid]->maxfailed = max($fails[$uid]->maxfailed, (int) $s->failedevals);
            $known = $known || $s->failedevals !== null;
        }
        $without = self::unattended($snaps);
        $rows = [0 => self::count_students($levels, $levels, $fails, $known, $without)];
        $nodata = [];
        foreach (self::year_members() as $catid => $members) {
            $rows[$catid] = self::count_students($members, $levels, $fails, $known, $without);
            if (!array_intersect_key($members, $levels)) {
                $nodata[$catid] = true;
            }
        }
        return [$rows, $nodata];
    }

    /**
     * Students without follow-up in some course (the rule of My year), from the last snapshot of each course.
     *
     * @param \stdClass[] $snaps From views::latest_snapshots() (a dismissed alert already comes as low risk).
     * @return string[][] userid => short names of those courses
     */
    public static function unattended(array $snaps): array {
        // Each course is measured up to its own last snapshot.
        $bydate = [];
        foreach ($snaps as $s) {
            if ((int) $s->level === calculator::LEVEL_HIGH) {
                $bydate[(int) $s->snapdate][(int) $s->userid][(int) $s->courseid] = format_string($s->shortname);
            }
        }
        $out = [];
        foreach ($bydate as $day => $byuser) {
            // In batches of students, so as not to pass huge lists to the database.
            foreach (array_chunk($byuser, 1000, true) as $chunk) {
                $fups = self::last_followups(array_keys($chunk));
                $list = [];
                foreach ($chunk as $uid => $courses) {
                    foreach ($courses as $cid => $short) {
                        $list[$cid][$uid] = ['short' => $short, 'fup' => $fups[$cid][$uid] ?? 0, 'snapshots' => true];
                    }
                }
                foreach (guideviews::without_followup($list, $day, true) as $uid => $found) {
                    $out[$uid] = array_merge($out[$uid] ?? [], array_column($found, 'course'));
                }
            }
        }
        return $out;
    }

    /**
     * Courses with snapshots that day that were still running and have Early warning enabled.
     *
     * @param int $day
     * @return int[]
     */
    private static function day_courses(int $day): array {
        global $DB;
        $ids = $DB->get_fieldset_sql(
            "SELECT DISTINCT s.courseid
               FROM {local_alertatemprana_snap} s
               JOIN {course} c ON c.id = s.courseid
              WHERE s.snapdate = :day AND (c.enddate = 0 OR c.enddate <= c.startdate OR c.enddate > :day2)
                    AND (c.visible = 1 OR (c.enddate > c.startdate AND c.enddate < :now))",
            ['day' => $day, 'day2' => $day, 'now' => time()]
        );
        return array_values(array_filter(array_map('intval', $ids), fn($id) => config::is_enabled($id)));
    }

    /**
     * Students of each year: the members of all the cohorts of each category with cohorts. One query.
     *
     * @return bool[][] categoryid => (userid => true)
     */
    public static function year_members(): array {
        $sql = "SELECT cm.id, cm.userid, ctx.instanceid AS categoryid
                  FROM {cohort_members} cm
                  JOIN {cohort} c ON c.id = cm.cohortid
                  JOIN {context} ctx ON ctx.id = c.contextid AND ctx.contextlevel = :level
                  JOIN {user} u ON u.id = cm.userid AND u.deleted = 0";
        $out = [];
        foreach (helper::fetch($sql, ['level' => CONTEXT_COURSECAT]) as $m) {
            $out[(int) $m->categoryid][(int) $m->userid] = true;
        }
        return $out;
    }

    /**
     * Students "without follow-up" in some course, with the same rule as My year (guideviews::without_followup): high
     * risk for at least 7 days and no follow-up nor risk file since it started.
     *
     * @param \stdClass[] $candidates Rows (courseid, userid) at high risk that day, without dismissed alert.
     * @param int $day
     * @return bool[] userid => true
     */
    private static function without_followup(array $candidates, int $day): array {
        $out = [];
        $byuser = [];
        foreach ($candidates as $c) {
            $byuser[(int) $c->userid][] = (int) $c->courseid;
        }
        // In batches of students, so as not to pass huge lists to the database.
        foreach (array_chunk(array_keys($byuser), 1000) as $chunk) {
            $fups = self::last_followups($chunk);
            $list = [];
            foreach ($chunk as $uid) {
                foreach ($byuser[$uid] as $cid) {
                    $list[$cid][$uid] = ['short' => '', 'fup' => $fups[$cid][$uid] ?? 0, 'snapshots' => true];
                }
            }
            foreach (guideviews::without_followup($list, $day) as $uid => $unused) {
                $out[$uid] = true;
            }
        }
        return $out;
    }

    /**
     * When someone last acted on each student in each course: their last follow-up (other than "pending") or the
     * opening of their risk file, whichever is later. It is the same rule as casehistory::latest() (acted).
     *
     * @param int[] $userids At most a few thousand (an IN list).
     * @return int[][] courseid => userid => date
     */
    public static function last_followups(array $userids): array {
        global $DB;
        $fups = [];
        if (!$userids) {
            return $fups;
        }
        [$uin, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'wu');
        // A "pending" record (not contacted yet) is not acting on the student.
        $rows = helper::fetch("SELECT courseid, userid, MAX(timecreated) AS t
                                 FROM {local_alertatemprana_fup}
                                WHERE userid $uin AND status <> :pending
                             GROUP BY courseid, userid", $uparams + ['pending' => 'pending']);
        foreach ($rows as $r) {
            $fups[(int) $r->courseid][(int) $r->userid] = (int) $r->t;
        }
        foreach (
            helper::fetch(
                "SELECT id, courseid, userid, timecreated FROM {local_alertatemprana_exp} WHERE userid $uin",
                $uparams
            ) as $e
        ) {
            [$cid, $uid] = [(int) $e->courseid, (int) $e->userid];
            $fups[$cid][$uid] = max($fups[$cid][$uid] ?? 0, (int) $e->timecreated);
        }
        return $fups;
    }

    /**
     * Last stored summary.
     *
     * @return array [date (0 if there is none yet), rows categoryid => (students, high, medium, unattended, failing, failing2,
     *     failed; -1 = no data)]
     */
    public static function latest(): array {
        global $DB;
        $date = (int) $DB->get_field_sql('SELECT MAX(snapdate) FROM {local_alertatemprana_daystat}');
        if (!$date) {
            return [0, []];
        }
        $rows = $DB->get_records(
            self::TABLE,
            ['snapdate' => $date],
            '',
            'categoryid, students, high, medium, unattended, failing, failing2, failed, timecreated'
        );
        return [$date, array_map(fn($r) => array_map('intval', (array) $r), $rows)];
    }

    /**
     * Weekly evolution of a year or of the whole site, read from the daily summary.
     *
     * @param int $categoryid 0 = the whole site.
     * @param int $weeks
     * @return array[] List of [date, high, medium, other, students, failing (-1 = no data)].
     */
    public static function evolution(int $categoryid = 0, int $weeks = panorama::WEEKS): array {
        global $DB;
        $rows = $DB->get_records_select(
            self::TABLE,
            'categoryid = :cat AND snapdate >= :since',
            ['cat' => $categoryid, 'since' => usergetmidnight(time()) - $weeks * 7 * DAYSECS],
            'snapdate',
            'snapdate, students, high, medium, failing'
        );
        $byday = [];
        foreach ($rows as $r) {
            $byday[(int) $r->snapdate] = ['high' => (int) $r->high, 'medium' => (int) $r->medium,
                'other' => max(0, (int) $r->students - (int) $r->high - (int) $r->medium), 'students' => (int) $r->students,
                'failing' => (int) $r->failing];
        }
        return panorama::weekly($byday);
    }

    /**
     * Courses with most risk, from the last snapshot of each course (the one the global list already reads).
     *
     * @param \stdClass[] $snaps From views::latest_snapshots().
     * @return array[] List of [id, short, name, year, students, high, medium, unattended (null without students at high
     *     risk)], from more to less risk as a percentage.
     */
    public static function subjects(array $snaps): array {
        $by = [];
        $years = null;
        foreach ($snaps as $s) {
            $cid = (int) $s->courseid;
            if (!isset($by[$cid])) {
                $years ??= guides::cohort_categories();
                $by[$cid] = ['id' => $cid, 'short' => format_string($s->shortname), 'name' => format_string($s->fullname),
                    'year' => self::course_year((int) ($s->category ?? 0), $years), 'students' => 0, 'high' => 0,
                    'medium' => 0];
            }
            $by[$cid]['students']++;
            $by[$cid]['high'] += (int) $s->level === calculator::LEVEL_HIGH ? 1 : 0;
            $by[$cid]['medium'] += (int) $s->level === calculator::LEVEL_MEDIUM ? 1 : 0;
        }
        $by = array_filter($by, fn($c) => $c['students'] >= self::MINSTUDENTS && $c['high'] + $c['medium'] > 0);
        $risk = fn($c) => ($c['high'] + $c['medium']) / $c['students'];
        usort($by, fn($a, $b) => $risk($b) <=> $risk($a) ?: $b['high'] <=> $a['high'] ?: strcmp($a['short'], $b['short']));
        $top = array_slice($by, 0, self::TOPSUBJECTS);
        $unattended = self::unattended_by_course($snaps, array_column($top, 'id'));
        foreach ($top as &$c) {
            $c['unattended'] = $unattended[$c['id']] ?? null;
        }
        return $top;
    }

    /**
     * Students "without follow-up" in each course (the rule of My year), from the last snapshot of each one: whether its
     * teachers act on the students at high risk. Alerts dismissed by the teacher do not count.
     *
     * @param \stdClass[] $snaps From views::latest_snapshots().
     * @param int[] $courseids Courses to count.
     * @return array courseid => number without follow-up (courses without students at high risk are not listed: there
     *     is nothing to attend)
     */
    public static function unattended_by_course(array $snaps, array $courseids): array {
        $wanted = array_flip($courseids);
        $list = [];
        $days = [];
        foreach ($snaps as $s) {
            $cid = (int) $s->courseid;
            if (isset($wanted[$cid]) && (int) $s->level === calculator::LEVEL_HIGH) {
                $list[$cid][(int) $s->userid] = true;
                $days[$cid] = (int) $s->snapdate;
            }
        }
        $out = [];
        foreach ($list as $cid => $uids) {
            $dismissed = dismissals::active($cid);
            $uids = array_diff_key($uids, $dismissed);
            $out[$cid] = 0;
            if (!$uids) {
                continue;
            }
            $fups = self::last_followups(array_keys($uids));
            $candidates = [];
            foreach ($uids as $uid => $unused) {
                $candidates[$cid][$uid] = ['short' => '', 'fup' => $fups[$cid][$uid] ?? 0, 'snapshots' => true];
            }
            $out[$cid] = count(guideviews::without_followup($candidates, $days[$cid]));
        }
        return $out;
    }

    /**
     * Courses with most students failing on the whole site, from the last snapshot of each course: with the course total
     * failing, with failed assessments and with 3 or more.
     *
     * @param \stdClass[] $snaps From views::latest_snapshots().
     * @return array[] List of [id, short, name, year, students, failing, withfailed, failed3], from more to fewer with the
     *     total failing (as a percentage).
     */
    public static function failed_subjects(array $snaps): array {
        $by = [];
        $years = null;
        foreach ($snaps as $s) {
            if ($s->failedevals === null) {
                continue;
            }
            $cid = (int) $s->courseid;
            if (!isset($by[$cid])) {
                $years ??= guides::cohort_categories();
                $by[$cid] = ['id' => $cid, 'short' => format_string($s->shortname), 'name' => format_string($s->fullname),
                    'year' => self::course_year((int) ($s->category ?? 0), $years), 'students' => 0, 'failing' => 0,
                    'withfailed' => 0, 'failed3' => 0];
            }
            $by[$cid]['students']++;
            $by[$cid]['failing'] += (int) $s->totalfailing === 1 ? 1 : 0;
            $by[$cid]['withfailed'] += (int) $s->failedevals > 0 ? 1 : 0;
            $by[$cid]['failed3'] += (int) $s->failedevals >= 3 ? 1 : 0;
        }
        $by = array_filter($by, fn($c) => $c['students'] >= self::MINSTUDENTS && $c['failing'] + $c['withfailed'] > 0);
        usort($by, fn($a, $b) => $b['failing'] / $b['students'] <=> $a['failing'] / $a['students']
            ?: $b['withfailed'] / $b['students'] <=> $a['withfailed'] / $a['students']
            ?: strcmp($a['short'], $b['short']));
        return array_slice($by, 0, self::TOPSUBJECTS);
    }

    /**
     * Students with 2 or more failed courses (course total) on the whole site, from more to fewer, with their year.
     *
     * @param \stdClass[] $snaps From views::latest_snapshots().
     * @return array[] List of [userid, name, idnumber, year, courses (short names), n].
     */
    public static function failing_students(array $snaps): array {
        global $DB;
        $by = [];
        foreach ($snaps as $s) {
            if ((int) $s->totalfailing === 1) {
                $by[(int) $s->userid][] = format_string($s->shortname);
            }
        }
        $by = array_filter($by, fn($list) => count($list) >= 2);
        if (!$by) {
            return [];
        }
        $users = [];
        $fields = 'id, idnumber, deleted, ' . implode(', ', \core_user\fields::get_name_fields());
        foreach (array_chunk(array_keys($by), 1000) as $chunk) {
            $users += $DB->get_records_list('user', 'id', $chunk, '', $fields);
        }
        $yearof = [];
        $cats = guides::cohort_categories();
        foreach (self::year_members() as $catid => $members) {
            foreach (array_intersect_key($members, $by) as $uid => $unused) {
                $yearof[$uid][] = isset($cats[$catid]) ? $cats[$catid]->get_formatted_name() : '';
            }
        }
        $out = [];
        foreach ($by as $uid => $list) {
            if (!isset($users[$uid]) || !empty($users[$uid]->deleted)) {
                continue;
            }
            sort($list);
            $out[] = ['userid' => $uid, 'name' => fullname($users[$uid]), 'idnumber' => (string) $users[$uid]->idnumber,
                'year' => implode(', ', array_filter($yearof[$uid] ?? [])), 'courses' => implode(', ', $list),
                'n' => count($list)];
        }
        usort($out, fn($a, $b) => $b['n'] <=> $a['n'] ?: strcmp($a['year'], $b['year']) ?: strcmp($a['name'], $b['name']));
        return $out;
    }

    /**
     * Year with the highest percentage of students at risk (high and medium), to highlight it in the table per year.
     *
     * @param array[] $years From panorama()['years'].
     * @return int[] Its category, or several if they are tied; none if there are fewer than two years with data, none has
     *     risk or all have the same.
     */
    public static function riskiest_years(array $years): array {
        $pcts = [];
        foreach ($years as $y) {
            if (!empty($y['students']) && empty($y['nodata'])) {
                $pcts[(int) $y['id']] = ($y['high'] + $y['medium']) / $y['students'];
            }
        }
        $max = $pcts ? max($pcts) : 0;
        $best = $max > 0 ? array_keys(array_filter($pcts, fn($pct) => abs($pct - $max) < 1e-9)) : [];
        return count($best) < count($pcts) ? $best : [];
    }

    /**
     * Years where no student was analysed on a day: their zeros mean "no data", not "no risk".
     *
     * @param array[] $rows Category => [high, medium] of that day.
     * @param int $day
     * @return bool[] category => true
     */
    public static function years_without_data(array $rows, int $day): array {
        global $DB;
        // Whoever has risk has data: only the rest is looked up.
        $rows = array_filter($rows, fn($r) => $r['high'] + $r['medium'] === 0);
        unset($rows[0]);
        if (!$rows) {
            return [];
        }
        $courseids = self::day_courses($day);
        $seen = [];
        if ($courseids) {
            [$in, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'nd');
            $seen = array_flip($DB->get_fieldset_select(
                'local_alertatemprana_snap',
                'DISTINCT userid',
                "snapdate = :day AND courseid $in",
                ['day' => $day] + $params
            ));
        }
        $members = self::year_members();
        return array_map(
            fn() => true,
            array_filter($rows, fn($catid) => !array_intersect_key($members[$catid] ?? [], $seen), ARRAY_FILTER_USE_KEY)
        );
    }

    /**
     * Years to show: those with students, except the ones without data whose courses are not monitored (a postgraduate
     * category with cohorts, for example): there will never be any.
     *
     * @param array[] $rows Category => row of the daily summary.
     * @param bool[] $nodata From years_without_data().
     * @return \core_course_category[] id => category
     */
    public static function shown_years(array $rows, array $nodata): array {
        return array_filter(guides::cohort_categories(), function ($cat) use ($rows, $nodata) {
            $id = (int) $cat->id;
            return !empty($rows[$id]['students']) && (!isset($nodata[$id]) || config::category_monitored($id));
        });
    }

    /**
     * Year of a course: the year category (the one with the groups) that contains it, even if the course is in a
     * subcategory (for example, of a semester). If it is not inside any year, the name of its own category.
     *
     * @param int $categoryid Category of the course.
     * @param \core_course_category[] $years From guides::cohort_categories().
     * @return string
     */
    public static function course_year(int $categoryid, array $years): string {
        $cat = $categoryid ? \core_course_category::get($categoryid, IGNORE_MISSING, true) : null;
        if (!$cat) {
            return '';
        }
        foreach (array_reverse(explode('/', trim((string) $cat->path, '/'))) as $id) {
            if (isset($years[(int) $id])) {
                return $years[(int) $id]->get_formatted_name();
            }
        }
        return $cat->get_formatted_name();
    }

    /**
     * Data of the site overview (for the screen, the Excel file and the PDF).
     *
     * @param \stdClass[] $snaps From views::latest_snapshots().
     * @return array [date, site (students, high, medium, unattended, failing, failing2, failed), years (list, with the
     *     evolution of each year), subjects, failsubjects, failstudents, evolution]
     */
    public static function panorama(array $snaps): array {
        global $DB;
        // The daily summary gives the date and the evolution; the figures come from the rows of the list.
        [$date, $stored] = self::latest();
        [$rows, $nodata] = $date ? self::current($snaps) : [[], []];
        $years = [];
        $cats = self::shown_years($rows, $nodata);
        if ($cats) {
            // Current year coordinators and groups without a class tutor.
            $now = time();
            [$in, $params] = $DB->get_in_or_equal(array_keys($cats), SQL_PARAMS_NAMED, 'yc');
            $coords = $DB->get_records_select(
                'local_alertatemprana_guide',
                "role = :role AND categoryid $in AND timestart <= :now1 AND (timeend = 0 OR timeend >= :now2)",
                $params + ['role' => guides::ROLE_COORDINATOR, 'now1' => $now, 'now2' => $now],
                'timestart',
                'id, categoryid, userid'
            );
            $users = $coords ? $DB->get_records_list('user', 'id', array_unique(array_column($coords, 'userid'))) : [];
            $coordnames = [];
            foreach ($coords as $c) {
                if (isset($users[$c->userid])) {
                    $coordnames[(int) $c->categoryid][(int) $c->userid] = fullname($users[$c->userid]);
                }
            }
            $brigades = guides::all_brigade_cohorts();
            $ids = [];
            foreach ($cats as $catid => $unused) {
                $ids = array_merge($ids, array_keys($brigades[$catid] ?? []));
            }
            $guided = $ids ? guidereports::cohort_guides($ids) : [];
            foreach ($cats as $catid => $cat) {
                $r = $rows[$catid];
                $list = array_keys($brigades[$catid] ?? []);
                $years[] = [
                    'id' => (int) $catid,
                    'name' => $cat->get_formatted_name(),
                    'coordinator' => implode(', ', $coordnames[$catid] ?? []),
                    'students' => $r['students'],
                    'nodata' => isset($nodata[$catid]),
                    'high' => $r['high'],
                    'medium' => $r['medium'],
                    'unattended' => $r['unattended'],
                    'failing' => $r['failing'] ?? -1,
                    'failing2' => $r['failing2'] ?? -1,
                    'failed' => $r['failed'] ?? -1,
                    'evolution' => self::evolution((int) $catid),
                    'brigades' => count($list),
                    'noguide' => count(array_filter($list, fn($bid) => empty($guided[$bid]))),
                ];
            }
        }
        return [
            'date' => $date,
            // Time when it was calculated (the nightly task or the update that rebuilt today's snapshot).
            'time' => (int) ($stored[0]['timecreated'] ?? 0),
            'site' => $rows[0] ?? null,
            'years' => $years,
            'subjects' => self::subjects($snaps),
            'failsubjects' => self::failed_subjects($snaps),
            'failstudents' => self::failing_students($snaps),
            'evolution' => self::evolution(),
        ];
    }
}
