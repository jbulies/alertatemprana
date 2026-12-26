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
 * Analysis of the results of an assessment item by group.
 *
 * Each result falls in a band and the table counts how many students of each group are in each band, with the
 * pass rate over the enrolment and over those who sat it. The bands depend on the item and on the profile:
 * - Cuban profile ("grades" mode): 5, 4, 3 and 2 with the course cut-offs, and the quality (5 and 4 over those who sat).
 *   A four-option Moodle scale (Mal, Regular, Bien, Excelente) is equivalent to 2, 3, 4 and 5.
 * - Moodle scale ("scale" mode): one band per option of the scale.
 * - Otherwise ("letters" mode): the grade letters of the course.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class itemanalysis {
    /** @var int[] Categories of the 2 to 5 scale, from highest to lowest. */
    public const CATEGORIES = [5, 4, 3, 2];

    /** @var string Bandas 5, 4, 3 y 2 (perfil cubano). */
    public const MODE_GRADES = 'grades';
    /** @var string Bands per option of a Moodle scale. */
    public const MODE_SCALE = 'scale';
    /** @var string Bands per grade letter. */
    public const MODE_LETTERS = 'letters';

    /**
     * Items that can be analysed: with a numeric grade or with a Moodle scale.
     *
     * @param int $courseid
     * @return \stdClass[] id => item with the label property
     */
    public static function items(int $courseid): array {
        return validation::outcome_items($courseid, true);
    }

    /**
     * Category 5, 4, 3 or 2 of a percentage of the maximum grade.
     *
     * @param float $pct
     * @param float $passpct Minimum percentage to pass (3).
     * @param array $cfg
     * @return int
     */
    public static function category(float $pct, float $passpct, array $cfg): int {
        $eps = 1e-6;
        $cut4 = max($passpct + 1e-3, (float) $cfg['cut4']);
        $cut5 = max($cut4 + 1e-3, (float) $cfg['cut5']);
        if ($pct < $passpct - $eps) {
            return 2;
        }
        if ($pct < $cut4 - $eps) {
            return 3;
        }
        if ($pct < $cut5 - $eps) {
            return 4;
        }
        return 5;
    }

    /**
     * Options of the Moodle scale of an item, from the lowest to the highest (1 = the first).
     *
     * @param \stdClass $item
     * @return string[]|null Null if the item does not use a scale.
     */
    public static function scale_options(\stdClass $item): ?array {
        if ((int) ($item->gradetype ?? 1) !== 2 || empty($item->scaleid)) {
            return null;
        }
        return scales::options((int) $item->scaleid);
    }

    /**
     * Bands of the item according to the profile: mode, names from highest to lowest and how to assign a band.
     *
     * @param \context_course $context
     * @param \stdClass $item
     * @param float $passpct
     * @param array $cfg
     * @return array mode, labels (key => name, from highest to lowest), quality (bool), options (scale or null),
     *     band (callable(float $value, float $pct): key), passes (callable(key, float $pct): bool)
     */
    public static function bands(\context_course $context, \stdClass $item, float $passpct, array $cfg): array {
        global $CFG;
        $options = self::scale_options($item);
        $cuba = profile::is_cuba();
        if ($cuba && ($options === null || count($options) === 4)) {
            $labels = array_combine(self::CATEGORIES, array_map('strval', self::CATEGORIES));
            if ($options !== null) {
                // Mal, Regular, Bien, Excelente = 2, 3, 4, 5.
                foreach (self::CATEGORIES as $cat) {
                    $labels[$cat] = $options[$cat - 1] . ' (' . $cat . ')';
                }
                $band = fn(float $value, float $pct): int => max(2, min(5, (int) round($value) + 1));
                // It passes from the option the engine says (Regular, or the grade to pass of the item).
                $passvalue = scales::pass_value($item) ?? 2;
                return ['mode' => self::MODE_GRADES, 'labels' => $labels, 'quality' => true, 'options' => $options,
                    'band' => $band, 'passes' => fn($key, float $pct): bool => $key - 1 >= $passvalue];
            } else {
                $band = fn(float $value, float $pct): int => self::category($pct, $passpct, $cfg);
            }
            return ['mode' => self::MODE_GRADES, 'labels' => $labels, 'quality' => true, 'options' => $options,
                'band' => $band, 'passes' => fn($key, float $pct): bool => $key >= 3];
        }
        $passes = fn($key, float $pct): bool => $pct >= $passpct - 1e-6;
        if ($options !== null) {
            $n = count($options);
            return ['mode' => self::MODE_SCALE, 'labels' => array_reverse($options, true), 'quality' => false,
                'options' => $options, 'band' => fn(float $value, float $pct): int => max(1, min($n, (int) round($value))),
                'passes' => $passes];
        }
        require_once($CFG->libdir . '/gradelib.php');
        $letters = grade_get_letters($context);
        krsort($letters, SORT_NUMERIC);
        $bounds = array_map('floatval', array_keys($letters));
        $labels = array_values(array_map('format_string', $letters));
        $band = function (float $value, float $pct) use ($bounds): int {
            foreach ($bounds as $i => $bound) {
                if ($pct >= $bound - 1e-6) {
                    return $i;
                }
            }
            return count($bounds) - 1;
        };
        return ['mode' => self::MODE_LETTERS, 'labels' => $labels, 'quality' => false, 'options' => null, 'band' => $band,
            'passes' => $passes, 'bounds' => $bounds];
    }

    /**
     * Percentage or ratio (0-100) with two decimals; null if it cannot be calculated.
     *
     * @param int $num
     * @param int $den
     * @return float|null
     */
    private static function rate(int $num, int $den): ?float {
        return $den > 0 ? round(100 * $num / $den, 2) : null;
    }

    /**
     * Table row for a set of students.
     *
     * @param string $name
     * @param int[] $members Students of the set.
     * @param array $cats userid => band of those who sat it
     * @param bool[] $passed userid => whether they passed
     * @param array $bands From bands().
     * @return array
     */
    private static function row(string $name, array $members, array $cats, array $passed, array $bands): array {
        $present = array_intersect_key($cats, array_flip($members));
        $count = array_fill_keys(array_keys($bands['labels']), 0);
        foreach ($present as $cat) {
            $count[$cat]++;
        }
        $enrolled = count($members);
        $took = count($present);
        $approved = count(array_filter(array_intersect_key($passed, $present)));
        $row = [
            'name' => $name,
            'enrolled' => $enrolled,
            'present' => $took,
        ];
        if ($bands['mode'] === self::MODE_GRADES) {
            $row += ['c5' => $count[5], 'c4' => $count[4], 'c3' => $count[3], 'c2' => $count[2]];
        }
        return $row + [
            'promo_enrolled' => self::rate($approved, $enrolled),
            'promo_present' => self::rate($approved, $took),
            'quality' => $bands['quality'] ? self::rate($count[5] + $count[4], $took) : null,
            'counts' => $count,
            'failed' => $took - $approved,
        ];
    }

    /**
     * Calculates the analysis of an item.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @param \stdClass $item Grade item (from items()).
     * @return array
     */
    public static function analyze(\stdClass $course, \context_course $context, array $cfg, \stdClass $item): array {
        global $DB;
        $cid = (int) $course->id;
        $allowed = helper::allowed_userids($course, $context);
        $students = helper::get_students($context, 0, $allowed);
        $range = (float) $item->grademax - (float) $item->grademin;
        $options = self::scale_options($item);
        if ((float) $item->gradepass > 0) {
            $passpct = 100 * ((float) $item->gradepass - (float) $item->grademin) / $range;
        } else if ($options !== null && count($options) === 4 && profile::is_cuba()) {
            $passpct = 100 / 3; // Regular, the 3.
        } else {
            $passpct = (float) $cfg['passpercent'];
        }
        $bands = self::bands($context, $item, $passpct, $cfg);

        // Grades of the item (nothing before the course start).
        $values = [];
        $pct = [];
        $cats = [];
        $passed = [];
        if ($students) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($students), SQL_PARAMS_NAMED, 'ia');
            $sql = "SELECT id, userid, finalgrade
                      FROM {grade_grades}
                     WHERE itemid = :item AND userid $insql AND finalgrade IS NOT NULL AND excluded = 0 AND timemodified >= :since";
            foreach (helper::fetch($sql, $params + ['item' => $item->id, 'since' => config::minstart($cid)]) as $g) {
                $uid = (int) $g->userid;
                $p = max(0.0, min(100.0, 100 * ((float) $g->finalgrade - (float) $item->grademin) / $range));
                $values[$uid] = (float) $g->finalgrade;
                $pct[$uid] = $p;
                $cats[$uid] = ($bands['band'])((float) $g->finalgrade, $p);
                $passed[$uid] = ($bands['passes'])($cats[$uid], $p);
            }
        }

        // Table by group and total.
        $rows = [];
        $grouped = [];
        foreach (helper::visible_groups($course, $context) as $group) {
            $members = array_values(array_intersect(brigades::members((int) $course->id, (int) $group->id), array_keys($students)));
            if (!$members) {
                continue;
            }
            $grouped = array_merge($grouped, $members);
            $rows[] = self::row(format_string($group->name), $members, $cats, $passed, $bands);
        }
        $nogroup = array_values(array_diff(array_keys($students), $grouped));
        if ($nogroup && $rows) {
            $rows[] = self::row(get_string('item_nogroup', 'local_alertatemprana'), $nogroup, $cats, $passed, $bands);
        }
        $total = self::row(get_string('item_total', 'local_alertatemprana'), array_keys($students), $cats, $passed, $bands);
        if (!$rows) {
            $rows[] = self::row(get_string('item_nogroup', 'local_alertatemprana'), array_keys($students), $cats, $passed, $bands);
        }

        // Descriptive statistics of those who sat it.
        $stats = null;
        if ($pct) {
            $sorted = array_values($pct);
            sort($sorted);
            $n = count($sorted);
            $mean = array_sum($sorted) / $n;
            $median = $n % 2 ? $sorted[intdiv($n, 2)] : ($sorted[$n / 2 - 1] + $sorted[$n / 2]) / 2;
            $var = 0.0;
            foreach ($sorted as $v) {
                $var += ($v - $mean) ** 2;
            }
            $sd = $n > 1 ? sqrt($var / ($n - 1)) : 0.0;
            $ratio = $range / 100;
            $stats = [
                'n' => $n,
                'mean' => round((float) $item->grademin + $mean * $ratio, 2),
                'meanpct' => round($mean, 1),
                'median' => round((float) $item->grademin + $median * $ratio, 2),
                'sd' => round($sd * $ratio, 2),
                'min' => round(min($values), 2),
                'max' => round(max($values), 2),
            ];
        }

        // Histogram by ranges of 10 percentage points.
        $bins = array_fill(0, 10, 0);
        foreach ($pct as $p) {
            $bins[min(9, (int) floor($p / 10))]++;
        }

        // Students: list with their result.
        $usergroups = helper::user_groups($cid);
        $list = [];
        foreach ($students as $uid => $user) {
            $list[$uid] = [
                'user' => $user,
                'groups' => implode(', ', $usergroups[$uid] ?? []),
                'value' => $values[$uid] ?? null,
                'pct' => $pct[$uid] ?? null,
                'cat' => $cats[$uid] ?? null,
            ];
        }

        $extra = [];
        if ($item->itemmodule === 'quiz') {
            $extra['questions'] = self::quiz_questions((int) $item->iteminstance, array_keys($students), config::minstart($cid));
        } else if ($item->itemmodule === 'assign') {
            $extra['assign'] = self::assign_stats($course, (int) $item->iteminstance, $students, array_filter($pct));
        }

        return [
            'item' => $item,
            'passpct' => $passpct,
            'passgrade' => (float) $item->grademin + $passpct / 100 * $range,
            'rows' => $rows,
            'total' => $total,
            'stats' => $stats,
            'bins' => $bins,
            'list' => $list,
            'cats' => $cats,
            'passed' => $passed,
            'mode' => $bands['mode'],
            'labels' => $bands['labels'],
            'quality' => $bands['quality'],
            'options' => $bands['options'],
            'bounds' => $bands['bounds'] ?? [],
            'extra' => $extra,
            'enrolled' => count($students),
        ];
    }

    /**
     * Performance of each question of a quiz (average percentage of marks obtained).
     *
     * @param int $quizid
     * @param int[] $userids
     * @param int $since
     * @return array[] One per bank question: slot (0 if it came out at random), text, n, pct, name (name in the bank), random
     */
    private static function quiz_questions(int $quizid, array $userids, int $since): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'qq');
        $sql = "SELECT qa.id, qa.slot, qa.questionid, qa.questionsummary, qas.fraction
                  FROM {quiz_attempts} quiza
                  JOIN {question_attempts} qa ON qa.questionusageid = quiza.uniqueid
                  JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                 WHERE quiza.quiz = :quiz AND quiza.userid $insql AND quiza.state = :state AND quiza.preview = 0
                       AND quiza.timefinish >= :since AND qas.fraction IS NOT NULL
                       AND qas.sequencenumber = (SELECT MAX(s2.sequencenumber) FROM {question_attempt_steps} s2
                                                  WHERE s2.questionattemptid = qa.id AND s2.fraction IS NOT NULL)";
        // By bank question (not by position): with random questions, each student may have seen a different question in the
        // same position, and mixing them says nothing about any of them.
        $per = [];
        $qidsbyslot = [];
        foreach (helper::fetch($sql, $params + ['quiz' => $quizid, 'state' => 'finished', 'since' => $since]) as $row) {
            $qid = (int) $row->questionid;
            $per[$qid]['text'] = $per[$qid]['text'] ?? $row->questionsummary;
            $per[$qid]['sum'] = ($per[$qid]['sum'] ?? 0) + max(0.0, min(1.0, (float) $row->fraction));
            $per[$qid]['n'] = ($per[$qid]['n'] ?? 0) + 1;
            $per[$qid]['slots'][(int) $row->slot] = true;
            $qidsbyslot[(int) $row->slot][$qid] = true;
        }
        // Name of the questions in the bank (to find them there).
        $names = $per ? $DB->get_records_list('question', 'id', array_keys($per), '', 'id, name') : [];
        $out = [];
        foreach ($per as $qid => $q) {
            $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $q['text'])));
            // Moodle's summary adds the options after ": ", separated by "; ": the question text is enough.
            $text = trim(preg_replace('/:\s[^:]*;[^:]*$/u', '', $text)) ?: $text;
            // It came out at random if any of its positions has several questions; otherwise it keeps its number.
            $random = false;
            foreach (array_keys($q['slots']) as $slot) {
                $random = $random || count($qidsbyslot[$slot]) > 1;
            }
            $out[] = [
                'slot' => !$random && count($q['slots']) === 1 ? (int) array_key_first($q['slots']) : 0,
                'text' => \core_text::strlen($text) > 110 ? \core_text::substr($text, 0, 107) . '...' : $text,
                'n' => $q['n'],
                'pct' => round(100 * $q['sum'] / $q['n'], 1),
                'name' => isset($names[$qid]) ? format_string($names[$qid]->name) : '',
                'random' => $random,
            ];
        }
        usort($out, fn($a, $b) => ($a['slot'] ?: PHP_INT_MAX) <=> ($b['slot'] ?: PHP_INT_MAX) ?: strcmp($a['name'], $b['name']));
        return $out;
    }

    /**
     * Submissions of an assignment: on time, late and not submitted. As in the risk, whoever still has time, was graded
     * without a submission or for whom the assignment is not meant has nothing missing.
     *
     * @param \stdClass $course
     * @param int $assignid
     * @param \stdClass[] $students userid => user
     * @param float[] $graded userid => percentage, only of those with a grade above 0.
     * @return array|null
     */
    private static function assign_stats(\stdClass $course, int $assignid, array $students, array $graded): ?array {
        global $DB;
        $userids = array_keys($students);
        $assign = $DB->get_record('assign', ['id' => $assignid], 'id, duedate');
        if (!$assign || !$userids) {
            return null;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'as');
        $rows = helper::fetch(
            "SELECT id, userid, timemodified FROM {assign_submission}
              WHERE assignment = :a AND status = :s AND latest = 1 AND userid $insql",
            $params + ['a' => $assignid, 's' => 'submitted']
        );
        // Each submission, with the deadline of its student.
        $deadlines = new deadlines('assign', [$assignid], $userids);
        $late = 0;
        foreach ($rows as $row) {
            $due = $deadlines->date($assignid, (int) $row->userid, (int) $assign->duedate);
            if ($due > 0 && (int) $row->timemodified > $due) {
                $late++;
            }
        }
        $modinfo = get_fast_modinfo($course, -1);
        $cm = $modinfo->get_instances_of('assign')[$assignid] ?? null;
        $without = array_diff_key($students, array_column($rows, null, 'userid'), $graded);
        if ($cm && $without) {
            $without = array_diff_key($without, (new restrictions($modinfo, $students))->blocked($cm));
        }
        $now = time();
        $missing = array_filter(
            array_keys($without),
            fn($uid) => $deadlines->date($assignid, (int) $uid, (int) $assign->duedate) <= $now
        );
        return [
            'submitted' => count($rows),
            'ontime' => count($rows) - $late,
            'late' => $late,
            'missing' => count($missing),
            'hasdue' => $assign->duedate > 0 || $deadlines->latest($assignid) > 0,
        ];
    }
}
