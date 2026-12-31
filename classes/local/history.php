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
 * Student history: one row per student, course and cycle with the closing of that course (result,
 * failed assessments, risk, follow-up and complete risk file).
 *
 * It survives the reset and deletion of the course, and the deletion of the snapshots: it is saved when the course ends
 * (and updated for a few days, in case the final grade comes late) and just before it is reset or deleted. It is kept
 * while the user exists, or for the years set by the "Keep history" setting.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class history {
    /** @var string Tabla. */
    public const TABLE = 'local_alertatemprana_hist';

    /** @var int Days after the end of the course during which the closing is still updated every night (late final grades). */
    public const REFRESH_DAYS = 60;

    /**
     * Saves (or updates) the closing of the course for all its students in the current cycle.
     *
     * @param \stdClass $course
     * @param bool $close Final closing (before resetting or deleting the course): afterwards it is no longer updated.
     * @return int Students saved.
     */
    public static function capture(\stdClass $course, bool $close = false): int {
        global $DB;
        $cid = (int) $course->id;
        $cfg = config::get($cid);
        if (!$cfg['enabled'] || (int) $course->startdate > time()) {
            return 0;
        }
        // The course total must be up to date before saving it (nobody regrades ended courses).
        coursetotals::regrade_if_needed($cid);
        $data = calculator::get_course_result($course);
        $uids = array_map('intval', array_keys($data['users']));
        if (!$uids) {
            return 0;
        }
        $cyclestart = (int) $course->startdate;
        $existing = [];
        foreach ($DB->get_records(self::TABLE, ['courseid' => $cid, 'cyclestart' => $cyclestart], '', 'userid, id, closed') as $r) {
            $existing[(int) $r->userid] = $r;
        }
        $evals = self::evaluations($cid, $data, $uids, (float) $cfg['passpercent']);
        $totals = coursetotals::bulk($cid, $uids, (float) $cfg['passpercent']);
        // The highest risk, only until the activity really ended (the weeks without classes do not count).
        $risk = self::risk_summary($cid, (int) ($data['meta']['timeline']['activityend'] ?? 0));
        $fups = $DB->get_records_sql_menu(
            "SELECT userid, COUNT(1) FROM {local_alertatemprana_fup} WHERE courseid = :c GROUP BY userid",
            ['c' => $cid]
        );
        $latest = casehistory::latest($cid);
        $actions = casehistory::archive($cid, $uids);
        $exps = $DB->get_records('local_alertatemprana_exp', ['courseid' => $cid], '', 'userid, id, seq');
        $dismissed = dismissals::active($cid);
        $cohorts = guides::course_cohorts($cid, $uids);
        $cohortnames = $cohorts ? $DB->get_records_list('cohort', 'id', array_unique(array_values($cohorts)), '', 'id, name') : [];
        $guides = $cohorts ? guidereports::cohort_guides(array_unique(array_values($cohorts))) : [];
        $years = guides::cohort_categories();
        $yearname = sitestats::course_year((int) $course->category, $years);
        $period = expedientes::default_academic_year($course);
        $now = time();
        $end = (int) $course->enddate > (int) $course->startdate ? min((int) $course->enddate, $now) : $now;
        $count = 0;
        foreach ($uids as $uid) {
            $old = $existing[$uid] ?? null;
            if ($old && !empty($old->closed)) {
                continue;
            }
            $r = $data['users'][$uid];
            $ev = $evals[$uid] ?? ['total' => 0, 'failed' => 0];
            $total = $ev['total'] >= coursetotals::MIN_EVALS ? ($totals[$uid] ?? null) : null;
            $exp = $exps[$uid] ?? null;
            $doc = $exp && isset($data['students'][$uid]) ? expedientes::document($course, $data['students'][$uid], $cfg) : null;
            $cohortid = $cohorts[$uid] ?? 0;
            $brigade = isset($cohortnames[$cohortid]) ? format_string($cohortnames[$cohortid]->name) : '';
            $row = (object) [
                'userid' => $uid,
                'courseid' => $cid,
                'cyclestart' => $cyclestart,
                'cycleend' => $end,
                'shortname' => \core_text::substr(format_string($course->shortname), 0, 255),
                'fullname' => \core_text::substr(format_string($course->fullname), 0, 255),
                'courseidnumber' => \core_text::substr(trim((string) ($course->idnumber ?? '')), 0, 100),
                'yearname' => \core_text::substr($yearname, 0, 255),
                'period' => \core_text::substr($period, 0, 20),
                'brigade' => \core_text::substr($brigade, 0, 255),
                'guide' => \core_text::substr($guides[$cohortid] ?? '', 0, 255),
                'passed' => $total ? ($total['failing'] ? 0 : 1) : null,
                'totaltext' => $total ? \core_text::substr($total['text'], 0, 50) : null,
                'isfinal' => $total && $total['final'] ? 1 : 0,
                'evalstotal' => $ev['total'],
                'evalsfailed' => $ev['failed'],
                'levelfinal' => (int) $r['level'],
                'scorefinal' => $r['score'] !== null ? round((float) $r['score'], 2) : null,
                'levelmax' => max((int) $r['level'], (int) ($risk[$uid]->maxlevel ?? 0)),
                'highdays' => (int) ($risk[$uid]->highdays ?? 0),
                'followups' => (int) ($fups[$uid] ?? 0),
                'laststatus' => isset($latest[$uid]) ? (string) $latest[$uid]->status : null,
                'expcode' => $exp ? expedientes::code($cid, (int) $exp->seq) : null,
                'expdoc' => $doc ? json_encode($doc) : null,
                'measures' => $doc ? json_encode(self::measure_counts($doc['measures'])) : null,
                'actions' => $actions[$uid] ?? null,
                'dismissed' => isset($dismissed[$uid]) ? (string) $dismissed[$uid]->reason : null,
                'closed' => $close ? 1 : 0,
                'timemodified' => $now,
            ];
            if ($old) {
                $row->id = $old->id;
                $DB->update_record(self::TABLE, $row);
            } else {
                $row->timecreated = $now;
                $DB->insert_record(self::TABLE, $row);
            }
            $count++;
        }
        return $count;
    }

    /**
     * Graded and failed assessments of each student, read from the gradebook without a date cut-off:
     * in an ended course the risk is calculated at its end date, but a grade given later (the final exam graded
     * days later) is also part of the closing. The same assessments and the same pass mark as the risk calculation, and
     * only those the student sees. Two queries.
     *
     * @param int $courseid
     * @param array $data Result of the course calculator.
     * @param int[] $userids
     * @param float $passpercent Pass percentage of the settings.
     * @return array[] userid => [total, failed]
     */
    private static function evaluations(int $courseid, array $data, array $userids, float $passpercent): array {
        global $DB;
        $meta = $data['meta'];
        $pass = [];
        $scales = [];
        foreach ($meta['items'] as $iid => $item) {
            $pass[(int) $iid] = (float) $item['passpct'];
            $scales[(int) $iid] = $item['scale'] ?? null;
        }
        if (!empty($meta['quizzes'])) {
            $quizitems = $DB->get_records_menu(
                'grade_items',
                ['courseid' => $courseid, 'itemtype' => 'mod', 'itemmodule' => 'quiz'],
                '',
                'iteminstance, id'
            );
            foreach ($meta['quizzes'] as $qid => $qi) {
                if (isset($quizitems[$qid])) {
                    $pass[(int) $quizitems[$qid]] = (float) $qi['passpct'];
                }
            }
        }
        if (!$pass || !$userids) {
            return [];
        }
        $now = time();
        $hidden = fn($v) => (int) $v === 1 || (int) $v > $now;
        [$iin, $iparams] = $DB->get_in_or_equal(array_keys($pass), SQL_PARAMS_NAMED, 'hi');
        [$uin, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'hu');
        $sql = "SELECT gg.id, gg.userid, gg.itemid, gg.finalgrade, gg.hidden, gi.grademin, gi.grademax, gi.hidden AS itemhidden,
                       ci.hidden AS cathidden
                  FROM {grade_grades} gg
                  JOIN {grade_items} gi ON gi.id = gg.itemid
             LEFT JOIN {grade_items} ci ON ci.itemtype = 'category' AND ci.iteminstance = gi.categoryid
                 WHERE gg.itemid $iin AND gg.userid $uin AND gg.finalgrade IS NOT NULL";
        $out = [];
        foreach (helper::fetch($sql, $iparams + $uparams) as $g) {
            $range = (float) $g->grademax - (float) $g->grademin;
            if ($range <= 0 || $hidden($g->hidden) || $hidden($g->itemhidden) || $hidden($g->cathidden ?? 0)) {
                continue;
            }
            // With a scale, the equivalent percentage, as in the risk calculation.
            $scale = $scales[(int) $g->itemid] ?? null;
            $pct = $scale ? scales::pct((float) $g->finalgrade, $scale['count'], $scale['pass'], $passpercent)
                : 100 * ((float) $g->finalgrade - (float) $g->grademin) / $range;
            $uid = (int) $g->userid;
            $out[$uid] = $out[$uid] ?? ['total' => 0, 'failed' => 0];
            $out[$uid]['total']++;
            $out[$uid]['failed'] += $pct < $pass[(int) $g->itemid] - 1e-6 ? 1 : 0;
        }
        return $out;
    }

    /**
     * Risk of each student in the cycle, from the course snapshots (they are deleted on reset, so all of them are
     * from this cycle): highest level and days at high risk.
     *
     * @param int $courseid
     * @param int $until Real end of activity (0 = all the snapshots).
     * @return \stdClass[] userid => (maxlevel, highdays)
     */
    private static function risk_summary(int $courseid, int $until = 0): array {
        global $DB;
        $high = (int) calculator::LEVEL_HIGH;
        return $DB->get_records_sql(
            "SELECT userid, MAX(level) AS maxlevel, SUM(CASE WHEN level = $high THEN 1 ELSE 0 END) AS highdays
               FROM {local_alertatemprana_snap}
              WHERE courseid = :c AND (:until = 0 OR snapdate <= :until2)
           GROUP BY userid",
            ['c' => $courseid, 'until' => $until, 'until2' => $until]
        );
    }

    /**
     * Plan measures by result.
     *
     * @param array[] $measures From expedientes::document().
     * @return int[] total, passed, failed, pending
     */
    private static function measure_counts(array $measures): array {
        $out = ['total' => count($measures), 'passed' => 0, 'failed' => 0, 'pending' => 0];
        foreach ($measures as $m) {
            $key = in_array($m['outcome'], ['passed', 'failed'], true) ? $m['outcome'] : 'pending';
            $out[$key]++;
        }
        return $out;
    }

    /**
     * Nightly task: saves the closing of ended courses (and updates it the first days, in case the final grade
     * comes late); the first time, also that of the courses that ended before the history was installed.
     *
     * @param \stdClass $course
     * @return int Students saved (0 if it was not due).
     */
    public static function nightly(\stdClass $course): int {
        global $DB;
        $now = time();
        $end = (int) $course->enddate;
        if ($end <= (int) $course->startdate || $end > $now) {
            return 0;
        }
        $recent = $now <= $end + self::REFRESH_DAYS * DAYSECS;
        if (!$recent && $DB->record_exists(self::TABLE, ['courseid' => $course->id, 'cyclestart' => $course->startdate])) {
            return 0;
        }
        return self::capture($course);
    }

    /**
     * History of a student, from the most recent to the oldest.
     *
     * @param int $userid
     * @return \stdClass[]
     */
    public static function for_user(int $userid): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE, ['userid' => $userid], 'cycleend DESC, shortname ASC'));
    }

    /**
     * Background of several students: failed courses and risk files in cycles already closed. One query.
     *
     * @param int[] $userids
     * @param bool $grades Count the failed courses (if the viewer does not see grades, only the risk files).
     * @return array[] userid => [failed, exp]; only those with some.
     */
    public static function antecedents(array $userids, bool $grades = true): array {
        global $DB;
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $userids))), 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'hu');
            $rows = $DB->get_records_sql(
                "SELECT userid, SUM(CASE WHEN passed = 0 THEN 1 ELSE 0 END) AS failed,
                        SUM(CASE WHEN expcode IS NOT NULL THEN 1 ELSE 0 END) AS exp
                   FROM {" . self::TABLE . "}
                  WHERE userid $in
               GROUP BY userid",
                $params
            );
            foreach ($rows as $r) {
                $failed = $grades ? (int) $r->failed : 0;
                if ($failed > 0 || (int) $r->exp > 0) {
                    $out[(int) $r->userid] = ['failed' => $failed, 'exp' => (int) $r->exp];
                }
            }
        }
        return $out;
    }

    /**
     * Students repeating the course: they failed it in a previous cycle. It is the same course if it is the same
     * reused course, if it has the same ID number (the official code Moodle reserves for that) or, without ID number, if
     * it has the same full name in the same year (so homonymous courses of other degrees are not confused). The
     * teacher of the course sees it, even without seeing the rest of the history. One query.
     *
     * @param \stdClass $course
     * @param int[] $userids
     * @return string[] userid => "Repeating the course: failed in 2025-2026"
     */
    public static function repeats(\stdClass $course, array $userids): array {
        global $DB;
        $userids = array_values(array_unique(array_map('intval', $userids)));
        if (!$userids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'ru');
        $params += ['cid' => (int) $course->id, 'start' => (int) $course->startdate,
            'fullname' => \core_text::substr(format_string($course->fullname), 0, 255),
            'yearname' => \core_text::substr(sitestats::course_year((int) $course->category, guides::cohort_categories()), 0, 255)];
        $same = ['courseid = :cid', '(fullname = :fullname AND yearname = :yearname)'];
        $idnumber = trim((string) ($course->idnumber ?? ''));
        if ($idnumber !== '') {
            $same[] = 'courseidnumber = :idnumber';
            $params['idnumber'] = \core_text::substr($idnumber, 0, 100);
        }
        $rows = $DB->get_records_select(
            self::TABLE,
            "userid $in AND passed = 0 AND cyclestart < :start AND (" . implode(' OR ', $same) . ")",
            $params,
            'cyclestart ASC',
            'id, userid, period'
        );
        $periods = [];
        foreach ($rows as $r) {
            $periods[(int) $r->userid][(string) $r->period] = true;
        }
        $out = [];
        foreach ($periods as $uid => $list) {
            $out[$uid] = get_string('hist_repeat_text', 'local_alertatemprana', implode(', ', array_keys($list)));
        }
        return $out;
    }

    /**
     * Text of the background ("2 failed courses and 1 risk file in previous cycles").
     *
     * @param array $a From antecedents().
     * @return string
     */
    public static function antecedents_text(array $a): string {
        $parts = [];
        if ($a['failed']) {
            $key = $a['failed'] === 1 ? 'hist_ante_failed_one' : 'hist_ante_failed';
            $parts[] = get_string($key, 'local_alertatemprana', $a['failed']);
        }
        if ($a['exp']) {
            $parts[] = get_string($a['exp'] === 1 ? 'hist_ante_exp_one' : 'hist_ante_exp', 'local_alertatemprana', $a['exp']);
        }
        $list = implode(get_string('hist_and', 'local_alertatemprana'), $parts);
        return get_string('hist_ante_text', 'local_alertatemprana', $list);
    }

    /**
     * Deletes the history older than the "Keep history (years)" setting (0 = while the user exists).
     */
    public static function purge_old(): void {
        global $DB;
        $years = (int) get_config('local_alertatemprana', 'historyyears');
        if ($years > 0) {
            $DB->delete_records_select(self::TABLE, 'cycleend < :t', ['t' => time() - $years * 365 * DAYSECS]);
        }
    }

    /**
     * Archived risk file of a history row, ready to export (expediente_export::pdf/docx).
     *
     * @param int $id
     * @param int $userid Student (the row must be theirs).
     * @return array|null
     */
    public static function archived_document(int $id, int $userid): ?array {
        global $DB;
        $json = $DB->get_field(self::TABLE, 'expdoc', ['id' => $id, 'userid' => $userid]);
        $doc = $json ? json_decode($json, true) : null;
        return is_array($doc) ? $doc : null;
    }
}
