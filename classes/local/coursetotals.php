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
 * Course total of each student, as they see it in their gradebook: the best estimate of the final grade
 * while the course is running (and the final grade, when the teacher edits it by hand).
 *
 * The percentage is calculated as Moodle does: an aggregated total is measured over what has been graded so far for
 * that student (rawgrademin and rawgrademax of their grade), not over the course maximum. With "Natural" aggregation
 * (sum of points) and "only non-empty grades", reading the total over the course maximum would show almost the whole
 * year as failing at the start of the course.
 *
 * No total is given if it is pending regrading (Moodle regrades it when the gradebook is opened; the nightly task does it
 * with regrade_if_needed()), nor to those with hidden grades in the course, unless the teacher has set the final grade.
 *
 * One query per course, whatever the number of students.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class coursetotals {
    /** @var int Graded assessments needed to take the total into account (with one, the total is that assessment). */
    public const MIN_EVALS = 2;

    /** @var float Maximum range of the total to show it on its scale ("2.6 of 5"); above it, as a percentage. */
    private const SCALE_MAX = 10;

    /** @var string Plugin setting with the courses whose gradebook could not be regraded (JSON courseid => date). */
    private const ERRORS = 'regradeerrors';

    /**
     * Course totals of several students.
     *
     * @param int $courseid
     * @param int[] $userids
     * @param float $defaultpass Pass percentage if the course total has no "Grade to pass".
     * @param array|null $info Filled with pending ('' if up to date; 'pending' if pending regrading;
     *     'error' if the gradebook could not be regraded), hidden (students without a total because of hidden grades) and
     *     nopass (the pass grade is unknown: see pass_pct()).
     * @return array[] userid => [pct, text, final (edited by the teacher), failing, passpct, passtext]; only those with a total
     *     visible to the student.
     */
    public static function bulk(int $courseid, array $userids, float $defaultpass, ?array &$info = null): array {
        global $DB, $CFG;
        $info = ['pending' => '', 'hidden' => 0, 'nopass' => false];
        if (!$userids) {
            return [];
        }
        require_once($CFG->libdir . '/gradelib.php');
        // The course total and the students' grades, in a single query; with how many hidden grades each
        // student has in the rest of the course (the total includes them, but the student does not see them).
        $now = time();
        [$in, $params] = $DB->get_in_or_equal(array_map('intval', $userids), SQL_PARAMS_NAMED, 'tu');
        $sql = "SELECT gg.id, gg.userid, gg.finalgrade, gg.rawgrademin, gg.rawgrademax, gg.overridden, gg.hidden,
                       gi.grademin, gi.grademax, gi.gradepass, gi.hidden AS itemhidden, gi.calculation, gi.needsupdate,
                       (SELECT COUNT(1)
                          FROM {grade_grades} hg
                          JOIN {grade_items} hi ON hi.id = hg.itemid
                         WHERE hi.courseid = gi.courseid AND hi.itemtype <> 'course' AND hg.userid = gg.userid
                               AND hg.finalgrade IS NOT NULL
                               AND (hi.hidden = 1 OR hi.hidden > :now1 OR hg.hidden = 1 OR hg.hidden > :now2)) AS hiddengrades
                  FROM {grade_items} gi
                  JOIN {grade_grades} gg ON gg.itemid = gi.id
                 WHERE gi.courseid = :courseid AND gi.itemtype = 'course' AND gg.userid $in AND gg.finalgrade IS NOT NULL";
        $grades = $DB->get_records_sql($sql, $params + ['courseid' => $courseid, 'now1' => $now, 'now2' => $now]);
        $item = $grades ? reset($grades) : null;
        $hidden = fn($v) => (int) $v === 1 || (int) $v > $now;
        if (!$item || $hidden($item->itemhidden)) {
            return [];
        }
        // Pending regrading (after changing weights, maximums or items): the stored total may be old.
        // If the nightly task already tried and failed, it is a gradebook error (for example, a misspelled formula).
        if (!empty($item->needsupdate)) {
            $info['pending'] = self::regrade_failed($courseid) ? 'error' : 'pending';
            return [];
        }
        // With hidden grades, Moodle (by default) does not show the total to the student, or shows it without them; only if
        // the site or the course choose to show the real total is the stored one what they see.
        $realtotal = (int) grade_get_setting(
            $courseid,
            'report_user_showtotalsifcontainhidden',
            $CFG->grade_report_user_showtotalsifcontainhidden ?? GRADE_REPORT_HIDE_TOTAL_IF_CONTAINS_HIDDEN
        ) === GRADE_REPORT_SHOW_REAL_TOTAL_IF_CONTAINS_HIDDEN;
        $range = (float) $item->grademax - (float) $item->grademin;
        $passpct = self::pass_pct($courseid, $item, $defaultpass);
        if ($passpct === null) {
            // Scale that does not start at 0, without "Grade to pass" or a way to deduce it: who passes is unknown
            // (the plugin percentage over that range would give, on a 2 to 5 scale, a 3.8). The total is not used,
            // as if it were hidden: neither passed nor failed, also in the history.
            $info['nopass'] = true;
            return [];
        }
        $passtext = self::pass_text($passpct, $item);
        // A total calculated with a formula is measured over the range of the item (unless the course says otherwise),
        // as in grade_grade::get_grade_min_and_max().
        $useitem = !empty($item->calculation)
            && (int) grade_get_setting($courseid, 'minmaxtouse', $CFG->grade_minmaxtouse) !== GRADE_MIN_MAX_FROM_GRADE_GRADE;
        $out = [];
        foreach ($grades as $g) {
            $final = (int) $g->overridden > 0;
            if ($hidden($g->hidden)) {
                continue;
            }
            // With hidden grades, the student does not see that total (or sees it without them); the teacher's final
            // grade does count.
            if (!$final && !$realtotal && (int) $g->hiddengrades > 0) {
                $info['hidden']++;
                continue;
            }
            $min = $useitem ? (float) $item->grademin : (float) $g->rawgrademin;
            $max = $useitem ? (float) $item->grademax : (float) $g->rawgrademax;
            if ($max <= $min) {
                continue;
            }
            $pct = max(0.0, min(100.0, 100 * ((float) $g->finalgrade - $min) / ($max - $min)));
            $out[(int) $g->userid] = [
                'pct' => $pct,
                'text' => self::text($pct, $item, $final),
                'final' => $final,
                'failing' => $pct < $passpct - 1e-6,
                'passpct' => $passpct,
                'passtext' => $passtext,
            ];
        }
        return $out;
    }

    /**
     * Pass percentage of the course total: its "Grade to pass"; if it has none, that of its assessments
     * when all those with the same scale as the total agree (on a 2 to 5 scale, the 3 of all); otherwise,
     * the plugin percentage, but only if the scale starts at 0. If it starts higher, null: over that range the
     * plugin percentage would make no sense.
     *
     * @param int $courseid
     * @param \stdClass $item Course total (grademin, grademax, gradepass).
     * @param float $defaultpass Pass percentage of the plugin.
     * @return float|null
     */
    public static function pass_pct(int $courseid, \stdClass $item, float $defaultpass): ?float {
        $min = (float) $item->grademin;
        $range = (float) $item->grademax - $min;
        if ($range <= 0) {
            return null;
        }
        if ((float) $item->gradepass > 0) {
            return 100 * ((float) $item->gradepass - $min) / $range;
        }
        $deduced = self::deduced_pass($courseid, $min, (float) $item->grademax);
        if ($deduced !== null) {
            return 100 * ($deduced - $min) / $range;
        }
        return $min > 0 ? null : $defaultpass;
    }

    /**
     * "Grade to pass" shared by the course assessments with the same scale as the total. Null if none has it
     * or if they differ.
     *
     * @param int $courseid
     * @param float $min
     * @param float $max
     * @return float|null
     */
    public static function deduced_pass(int $courseid, float $min, float $max): ?float {
        global $DB;
        $values = $DB->get_fieldset_sql(
            "SELECT DISTINCT gradepass
               FROM {grade_items}
              WHERE courseid = :courseid AND itemtype IN ('mod', 'manual') AND gradetype = 1 AND gradepass > 0
                    AND grademin > :min1 AND grademin < :min2 AND grademax > :max1 AND grademax < :max2",
            ['courseid' => $courseid, 'min1' => $min - 1e-4, 'min2' => $min + 1e-4, 'max1' => $max - 1e-4,
                'max2' => $max + 1e-4]
        );
        $values = array_unique(array_map(fn($v) => round((float) $v, 4), $values));
        return count($values) === 1 ? (float) reset($values) : null;
    }

    /**
     * Pass grade on the scale of the total if it is short ("3.0"), or as a percentage ("60 %").
     *
     * @param float $passpct
     * @param \stdClass $item Course total.
     * @return string
     */
    public static function pass_text(float $passpct, \stdClass $item): string {
        $range = (float) $item->grademax - (float) $item->grademin;
        if ($range > 0 && (float) $item->grademax <= self::SCALE_MAX) {
            return format_float((float) $item->grademin + $passpct / 100 * $range, 1);
        }
        return get_string('total_pct', 'local_alertatemprana', round($passpct));
    }

    /**
     * What each student failed in the course, with the same rules as My year: failed assessments they can already
     * see and whether the course total is below the pass mark (with at least MIN_EVALS graded assessments).
     * For the daily snapshot. Four queries for the whole course.
     *
     * @param int $courseid
     * @param array $data Result of the course calculator.
     * @param int[] $userids
     * @param float $defaultpass Pass percentage of the course.
     * @return array[] userid => [failedevals, totalfailing (1, 0 or null without total)]
     */
    public static function failed_summary(int $courseid, array $data, array $userids, float $defaultpass): array {
        $evals = gradeview::evaluations_bulk($courseid, $data, $userids, false);
        $totals = self::bulk($courseid, $userids, $defaultpass);
        $out = [];
        foreach ($userids as $uid) {
            $list = $evals[$uid] ?? [];
            $total = count($list) >= self::MIN_EVALS ? ($totals[$uid] ?? null) : null;
            $out[(int) $uid] = [
                'failedevals' => count(array_filter($list, fn($e) => $e['failed'])),
                'totalfailing' => $total ? (int) $total['failing'] : null,
            ];
        }
        return $out;
    }

    /**
     * Regrades the course gradebook if Moodle left it pending (the same it does when opening it). For the
     * nightly task: so reports do not wait for someone to open the gradebook, and the page does not carry that work.
     *
     * If Moodle cannot regrade it (for example, because of a misspelled formula), it is remembered: the screen says "Error in
     * the gradebook" instead of "Pending" and the course diagnostics explain it.
     *
     * @param int $courseid
     * @return array [done (whether regrading was needed), errors (Moodle messages if it could not)]
     */
    public static function regrade_if_needed(int $courseid): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        if (!grade_needs_regrade_final_grades($courseid)) {
            self::set_regrade_failed($courseid, false);
            return ['done' => false, 'errors' => []];
        }
        try {
            $result = grade_regrade_final_grades($courseid);
            $errors = $result === true ? [] : array_map('strval', array_values((array) $result));
        } catch (\Throwable $e) {
            $errors = [$e->getMessage()];
        }
        // Moodle may finish without errors but leave some item pending: that is a failure too.
        if (!$errors && grade_needs_regrade_final_grades($courseid)) {
            $errors = [get_string('diag_coursetotal_error', 'local_alertatemprana')];
        }
        self::set_regrade_failed($courseid, (bool) $errors);
        return ['done' => true, 'errors' => $errors];
    }

    /**
     * The last time the nightly task tried to regrade the course gradebook, Moodle could not.
     *
     * @param int $courseid
     * @return bool
     */
    public static function regrade_failed(int $courseid): bool {
        $errors = json_decode((string) get_config('local_alertatemprana', self::ERRORS), true);
        return is_array($errors) && isset($errors[$courseid]);
    }

    /**
     * Remembers (or forgets) that the course gradebook could not be regraded. It only writes if it changes.
     *
     * @param int $courseid
     * @param bool $failed
     */
    private static function set_regrade_failed(int $courseid, bool $failed): void {
        $errors = json_decode((string) get_config('local_alertatemprana', self::ERRORS), true);
        $errors = is_array($errors) ? $errors : [];
        if ($failed === isset($errors[$courseid])) {
            return;
        }
        if ($failed) {
            $errors[$courseid] = time();
        } else {
            unset($errors[$courseid]);
        }
        set_config(self::ERRORS, $errors ? json_encode($errors) : null, 'local_alertatemprana');
    }

    /**
     * Total on the course scale if it is short ("2.6 of 5"), or as a percentage.
     *
     * @param float $pct
     * @param \stdClass $item Course total.
     * @param bool $final Final grade set by the teacher: if it is a whole number, without decimals ("3 of 5").
     * @return string
     */
    public static function text(float $pct, \stdClass $item, bool $final = false): string {
        $range = (float) $item->grademax - (float) $item->grademin;
        if ($range > 0 && (float) $item->grademax <= self::SCALE_MAX) {
            $value = (float) $item->grademin + $pct / 100 * $range;
            $decimals = $final && abs($value - round($value)) < 0.005 ? 0 : 1;
            return get_string('total_scale', 'local_alertatemprana', (object) ['value' => format_float($value, $decimals),
                'max' => format_float((float) $item->grademax, 0)]);
        }
        return get_string('total_pct', 'local_alertatemprana', round($pct));
    }
}
