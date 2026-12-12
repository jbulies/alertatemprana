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
 * Grades per question of an exam and data for its question analysis.
 *
 * Moodle only stores the final grade of a manual grade item (or of an assignment): the grades of each question
 * are entered here by the teacher. In a quiz they are read from the responses Moodle stores.
 *
 * Two scales:
 * - "grades": each question is graded 2, 3, 4 or 5 (Instruction No. 3 of the Cuban MINSAP) and the exam grade comes
 *   from the decision table, not from the sum.
 * - "points": each question is marked from 0 to its maximum.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qexam {
    /** @var string Grade 2 to 5 per question. */
    public const GRADES = 'grades';

    /** @var string Points from 0 to the maximum per question. */
    public const POINTS = 'points';

    /** @var int Minimum questions. */
    public const MINQ = 2;

    /** @var int Maximum questions. */
    public const MAXQ = 20;

    /** @var int[] Usual numbers of questions (quick buttons). */
    public const QUICK = [3, 5, 7, 10];

    /**
     * Whether the user can enter grades per question: the same permission as editing the gradebook.
     *
     * @param \context $context Course context.
     * @return bool
     */
    public static function can_edit(\context $context): bool {
        return has_capability('moodle/grade:edit', $context);
    }

    /**
     * Exam of a grade item, with its questions (qnum => record).
     *
     * @param int $itemid
     * @return \stdClass|null
     */
    public static function get(int $itemid): ?\stdClass {
        global $DB;
        $exam = $DB->get_record('local_alertatemprana_qexam', ['itemid' => $itemid]);
        if (!$exam) {
            return null;
        }
        $exam->questions = [];
        foreach ($DB->get_records('local_alertatemprana_qquest', ['examid' => $exam->id], 'qnum') as $q) {
            if ((int) $q->qnum <= (int) $exam->numq) {
                $exam->questions[(int) $q->qnum] = $q;
            }
        }
        return $exam;
    }

    /**
     * Creates or changes the exam setup. If the questions are reduced, the grades of the extra ones are deleted.
     *
     * @param int $courseid
     * @param int $itemid
     * @param string $scale self::GRADES or self::POINTS.
     * @param int $numq
     * @param float[] $maxes qnum => maximum (only on the points scale).
     * @param string[] $names qnum => optional name.
     * @return \stdClass The exam.
     */
    public static function configure(int $courseid, int $itemid, string $scale, int $numq, array $maxes, array $names): \stdClass {
        global $DB, $USER;
        if (!in_array($scale, [self::GRADES, self::POINTS], true) || $numq < self::MINQ || $numq > self::MAXQ) {
            throw new \invalid_parameter_exception('scale/numq');
        }
        $now = time();
        $transaction = $DB->start_delegated_transaction();
        $exam = $DB->get_record('local_alertatemprana_qexam', ['itemid' => $itemid]);
        if ($exam && (int) $exam->courseid !== $courseid) {
            throw new \invalid_parameter_exception('itemid');
        }
        if (!$exam) {
            $exam = (object) ['courseid' => $courseid, 'itemid' => $itemid, 'timecreated' => $now];
            $exam->id = $DB->insert_record('local_alertatemprana_qexam', (object) ((array) $exam + ['scale' => $scale,
                'numq' => $numq, 'usermodified' => $USER->id, 'timemodified' => $now]));
        }
        $exam->scale = $scale;
        $exam->numq = $numq;
        $exam->usermodified = $USER->id;
        $exam->timemodified = $now;
        $DB->update_record('local_alertatemprana_qexam', $exam);
        $existing = $DB->get_records('local_alertatemprana_qquest', ['examid' => $exam->id], '', 'qnum, id');
        for ($q = 1; $q <= $numq; $q++) {
            $max = $scale === self::GRADES ? 5.0 : (float) ($maxes[$q] ?? 0);
            if ($max <= 0 || $max > 1000) {
                throw new \invalid_parameter_exception('maxscore');
            }
            $name = \core_text::substr(trim(clean_param($names[$q] ?? '', PARAM_TEXT)), 0, 255);
            $record = ['examid' => $exam->id, 'qnum' => $q, 'maxscore' => round($max, 2), 'name' => $name];
            if (isset($existing[$q])) {
                $DB->update_record('local_alertatemprana_qquest', (object) (['id' => $existing[$q]->id] + $record));
            } else {
                $DB->insert_record('local_alertatemprana_qquest', (object) $record);
            }
        }
        // Extra questions and grades outside the new scale.
        $DB->delete_records_select('local_alertatemprana_qquest', 'examid = :e AND qnum > :n', ['e' => $exam->id, 'n' => $numq]);
        $DB->delete_records_select('local_alertatemprana_qscore', 'examid = :e AND qnum > :n', ['e' => $exam->id, 'n' => $numq]);
        $saved = self::get($itemid);
        foreach ($saved->questions as $q => $question) {
            [$lo, $hi] = self::range($saved, $q);
            $DB->delete_records_select(
                'local_alertatemprana_qscore',
                'examid = :e AND qnum = :q AND (score < :lo OR score > :hi)',
                ['e' => $exam->id, 'q' => $q, 'lo' => $lo, 'hi' => $hi]
            );
        }
        $transaction->allow_commit();
        return $saved;
    }

    /**
     * Minimum and maximum grades of a question.
     *
     * @param \stdClass $exam
     * @param int $qnum
     * @return float[] [minimum, maximum]
     */
    public static function range(\stdClass $exam, int $qnum): array {
        if ($exam->scale === self::GRADES) {
            return [2.0, 5.0];
        }
        return [0.0, (float) $exam->questions[$qnum]->maxscore];
    }

    /**
     * Interprets what the teacher typed in a cell (accepts a decimal comma or point).
     *
     * @param \stdClass $exam
     * @param int $qnum
     * @param string $raw
     * @return array [ok, value (null = delete), error key]
     */
    public static function parse_value(\stdClass $exam, int $qnum, string $raw): array {
        if (!isset($exam->questions[$qnum])) {
            return [false, null, 'qs_err_question'];
        }
        $raw = str_replace(',', '.', trim($raw));
        if ($raw === '') {
            return [true, null, ''];
        }
        if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $raw)) {
            return [false, null, 'qs_err_number'];
        }
        $value = (float) $raw;
        [$lo, $hi] = self::range($exam, $qnum);
        if ($exam->scale === self::GRADES && abs($value - round($value)) > 1e-9) {
            return [false, null, 'qs_err_grade'];
        }
        if ($value < $lo || $value > $hi) {
            return [false, null, $exam->scale === self::GRADES ? 'qs_err_grade' : 'qs_err_range'];
        }
        return [true, $value, ''];
    }

    /**
     * Saves grades (those that change). An empty cell deletes the grade.
     *
     * @param \stdClass $exam
     * @param array[] $changes List of [userid, qnum, value (text)].
     * @param bool[] $allowed userid => true of the students the user can grade.
     * @return array [saved (number), errors (list of [userid, qnum, message])]
     */
    public static function save_scores(\stdClass $exam, array $changes, array $allowed): array {
        global $DB, $USER;
        $saved = 0;
        $errors = [];
        $now = time();
        $byuser = [];
        foreach ($changes as $c) {
            $byuser[(int) $c['userid']][(int) $c['qnum']] = (string) $c['value'];
        }
        if (!$byuser) {
            return [0, []];
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($byuser), SQL_PARAMS_NAMED, 'su');
        $current = [];
        foreach (
            $DB->get_recordset_select(
                'local_alertatemprana_qscore',
                "examid = :e AND userid $in",
                $params + ['e' => $exam->id],
                '',
                'id, userid, qnum, score'
            ) as $r
        ) {
            $current[(int) $r->userid][(int) $r->qnum] = $r;
        }
        $transaction = $DB->start_delegated_transaction();
        foreach ($byuser as $uid => $values) {
            foreach ($values as $qnum => $raw) {
                if (empty($allowed[$uid])) {
                    $errors[] = ['userid' => $uid, 'qnum' => $qnum,
                        'message' => get_string('qs_err_student', 'local_alertatemprana')];
                    continue;
                }
                [$ok, $value, $error] = self::parse_value($exam, $qnum, $raw);
                if (!$ok) {
                    $errors[] = ['userid' => $uid, 'qnum' => $qnum, 'message' => get_string($error, 'local_alertatemprana')];
                    continue;
                }
                $old = $current[$uid][$qnum] ?? null;
                if ($value === null) {
                    if ($old) {
                        $DB->delete_records('local_alertatemprana_qscore', ['id' => $old->id]);
                    }
                } else if (!$old) {
                    $DB->insert_record('local_alertatemprana_qscore', (object) ['examid' => $exam->id, 'userid' => $uid,
                        'qnum' => $qnum, 'score' => $value, 'usermodified' => $USER->id, 'timemodified' => $now]);
                } else if (abs((float) $old->score - $value) > 1e-9) {
                    $DB->update_record('local_alertatemprana_qscore', (object) ['id' => $old->id, 'score' => $value,
                        'usermodified' => $USER->id, 'timemodified' => $now]);
                }
                $saved++;
            }
        }
        $transaction->allow_commit();
        return [$saved, $errors];
    }

    /**
     * Stored grades.
     *
     * @param int $examid
     * @return array userid => [qnum => grade]
     */
    public static function scores(int $examid): array {
        global $DB;
        $out = [];
        foreach (
            $DB->get_recordset('local_alertatemprana_qscore', ['examid' => $examid], '', 'id, userid, qnum, score') as $r
        ) {
            $out[(int) $r->userid][(int) $r->qnum] = (float) $r->score;
        }
        return $out;
    }

    /**
     * Last grade entered or corrected: when and by whom.
     *
     * @param int $examid
     * @return array|null [time, by]
     */
    public static function last_change(int $examid): ?array {
        global $DB;
        $rows = $DB->get_records(
            'local_alertatemprana_qscore',
            ['examid' => $examid],
            'timemodified DESC, id DESC',
            'id, usermodified, timemodified',
            0,
            1
        );
        $row = reset($rows);
        if (!$row) {
            return null;
        }
        $user = \core_user::get_user((int) $row->usermodified);
        return ['time' => (int) $row->timemodified, 'by' => $user ? fullname($user) : ''];
    }

    /**
     * Deletes the exams of a course (when the course is deleted).
     *
     * @param int $courseid
     */
    public static function delete_course(int $courseid): void {
        global $DB;
        $ids = $DB->get_fieldset_select('local_alertatemprana_qexam', 'id', 'courseid = ?', [$courseid]);
        self::delete_exams($ids);
    }

    /**
     * Deletes the grades per question of a course and keeps the setup of its exams (new cycle: the same
     * exam can be used again with the new students).
     *
     * @param int $courseid
     */
    public static function purge_scores(int $courseid): void {
        global $DB;
        $ids = $DB->get_fieldset_select('local_alertatemprana_qexam', 'id', 'courseid = ?', [$courseid]);
        if ($ids) {
            [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'qe');
            $DB->delete_records_select('local_alertatemprana_qscore', "examid $in", $params);
        }
    }

    /**
     * Deletes the grades of a user (when they are deleted) and unlinks those they entered.
     *
     * @param int $userid
     */
    public static function delete_user(int $userid): void {
        global $DB;
        $DB->delete_records('local_alertatemprana_qscore', ['userid' => $userid]);
        $DB->set_field('local_alertatemprana_qscore', 'usermodified', 0, ['usermodified' => $userid]);
        $DB->set_field('local_alertatemprana_qexam', 'usermodified', 0, ['usermodified' => $userid]);
    }

    /**
     * Deletes the exam of a grade item (when the item is deleted).
     *
     * @param int $itemid
     */
    public static function delete_item(int $itemid): void {
        global $DB;
        self::delete_exams($DB->get_fieldset_select('local_alertatemprana_qexam', 'id', 'itemid = ?', [$itemid]));
    }

    /**
     * Deletes exams with their questions and grades.
     *
     * @param int[] $ids
     */
    private static function delete_exams(array $ids): void {
        global $DB;
        if (!$ids) {
            return;
        }
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'qe');
        $DB->delete_records_select('local_alertatemprana_qscore', "examid $in", $params);
        $DB->delete_records_select('local_alertatemprana_qquest', "examid $in", $params);
        $DB->delete_records_select('local_alertatemprana_qexam', "id $in", $params);
    }

    /**
     * Data of an item for the question analysis: from the grades entered or from the quiz responses.
     *
     * @param \stdClass $item Grade item (from itemanalysis::items()).
     * @param int[] $userids Students analysed.
     * @param int $since Nothing earlier counts (course start).
     * @param float $passpct Pass percentage of the item (for the points scale).
     * @return array|null Null if the item has no questions (it is neither a quiz nor set up). Otherwise:
     *     source (quiz or manual), scale, exam, numq, min, max, pass, names (qnum => text), rows (complete),
     *     partial (userid => questions with a grade, of the incomplete ones), random (qnum => true), method.
     */
    public static function data(\stdClass $item, array $userids, int $since, float $passpct): ?array {
        if ($item->itemmodule === 'quiz') {
            return self::quiz_data((int) $item->iteminstance, $userids, $since, $passpct);
        }
        $exam = self::get((int) $item->id);
        if (!$exam || !$exam->questions) {
            return null;
        }
        $min = $max = $pass = $names = [];
        foreach ($exam->questions as $q => $question) {
            [$min[$q], $max[$q]] = self::range($exam, $q);
            $pass[$q] = $exam->scale === self::GRADES ? 3.0 : $min[$q] + $passpct / 100 * ($max[$q] - $min[$q]);
            $names[$q] = (string) $question->name;
        }
        $allowed = array_flip($userids);
        $rows = [];
        $partial = [];
        foreach (self::scores((int) $exam->id) as $uid => $scores) {
            if (!isset($allowed[$uid])) {
                continue;
            }
            $scores = array_intersect_key($scores, $max);
            if (count($scores) === count($max)) {
                ksort($scores);
                $rows[$uid] = $scores;
            } else if ($scores) {
                $partial[$uid] = count($scores);
            }
        }
        $labels = [];
        foreach (array_keys($max) as $q) {
            $labels[$q] = get_string('qa_q', 'local_alertatemprana', $q);
        }
        return ['source' => 'manual', 'scale' => $exam->scale, 'exam' => $exam, 'numq' => count($max), 'min' => $min,
            'max' => $max, 'pass' => $pass, 'names' => $names, 'qnames' => [], 'labels' => $labels, 'rows' => $rows,
            'partial' => $partial, 'random' => [], 'method' => '', 'bank' => false];
    }

    /**
     * Grades per question of a quiz: one attempt per student, the one that counts according to the grading method
     * (the highest, the first or the last; with "average", the last).
     *
     * @param int $quizid
     * @param int[] $userids
     * @param int $since
     * @param float $passpct
     * @return array|null
     */
    private static function quiz_data(int $quizid, array $userids, int $since, float $passpct): ?array {
        global $DB;
        $quiz = $DB->get_record('quiz', ['id' => $quizid], 'id, grademethod');
        $slots = $DB->get_records_menu('quiz_slots', ['quizid' => $quizid], 'slot', 'slot, maxmark');
        if (!$quiz || count($slots) < 1) {
            return null;
        }
        $min = $max = $pass = $names = [];
        foreach ($slots as $slot => $maxmark) {
            if ((float) $maxmark <= 0) {
                continue; // Questions without marks (descriptions) do not count.
            }
            $min[(int) $slot] = 0.0;
            $max[(int) $slot] = (float) $maxmark;
            $pass[(int) $slot] = $passpct / 100 * (float) $maxmark;
        }
        if (!$max) {
            return null;
        }
        $base = ['source' => 'quiz', 'scale' => self::POINTS, 'exam' => null, 'numq' => count($max), 'min' => $min,
            'max' => $max, 'pass' => $pass, 'rows' => [], 'partial' => [], 'random' => [], 'method' => (int) $quiz->grademethod,
            'bank' => false, 'labels' => [], 'qnames' => [], 'names' => []];
        if (!$userids) {
            return $base;
        }
        // Attempt that counts for each student.
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'qu');
        $attempts = helper::fetch(
            "SELECT id, userid, attempt, sumgrades, uniqueid
               FROM {quiz_attempts}
              WHERE quiz = :quiz AND userid $in AND state = :state AND preview = 0 AND timefinish >= :since",
            $params + ['quiz' => $quizid, 'state' => 'finished', 'since' => $since]
        );
        $chosen = [];
        foreach ($attempts as $a) {
            $uid = (int) $a->userid;
            $cur = $chosen[$uid] ?? null;
            $better = match ((int) $quiz->grademethod) {
                1 => !$cur || (float) $a->sumgrades > (float) $cur->sumgrades,
                3 => !$cur || (int) $a->attempt < (int) $cur->attempt,
                default => !$cur || (int) $a->attempt > (int) $cur->attempt,
            };
            if ($better) {
                $chosen[$uid] = $a;
            }
        }
        // Response of each student in each position: question they got and grade.
        $got = [];
        $summary = [];
        if ($chosen) {
            $byusage = [];
            foreach ($chosen as $uid => $a) {
                $byusage[(int) $a->uniqueid] = $uid;
            }
            foreach (array_chunk(array_keys($byusage), 1000) as $chunk) {
                [$uin, $uparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'qa');
                $sql = "SELECT qa.id, qa.questionusageid, qa.slot, qa.questionid, qa.questionsummary, qas.fraction
                          FROM {question_attempts} qa
                          JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                         WHERE qa.questionusageid $uin AND qas.fraction IS NOT NULL
                               AND qas.sequencenumber = (SELECT MAX(s2.sequencenumber) FROM {question_attempt_steps} s2
                                                          WHERE s2.questionattemptid = qa.id AND s2.fraction IS NOT NULL)";
                foreach (helper::fetch($sql, $uparams) as $r) {
                    $slot = (int) $r->slot;
                    if (!isset($max[$slot])) {
                        continue;
                    }
                    $qid = (int) $r->questionid;
                    $fraction = max(0.0, min(1.0, (float) $r->fraction));
                    $got[$byusage[(int) $r->questionusageid]][$slot] = [$qid, round($fraction * $max[$slot], 4)];
                    $summary[$qid] ??= (string) $r->questionsummary;
                }
            }
        }
        // Positions with random questions: in that position, different students saw different questions.
        $qidsbyslot = [];
        foreach ($got as $answers) {
            foreach ($answers as $slot => [$qid]) {
                $qidsbyslot[$slot][$qid] = true;
            }
        }
        foreach ($qidsbyslot as $slot => $ids) {
            if (count($ids) > 1) {
                $base['random'][$slot] = true;
            }
        }
        $complete = array_filter($got, fn($answers) => count($answers) === count($max));
        foreach ($chosen as $uid => $unused) {
            if (!isset($complete[$uid])) {
                $base['partial'][$uid] = count($got[$uid] ?? []);
            }
        }
        $allqids = array_unique(array_merge([], ...array_map('array_keys', array_values($qidsbyslot) ?: [[]])));
        $bank = $allqids ? $DB->get_records_list('question', 'id', $allqids, '', 'id, name') : [];
        $text = function (int $qid) use ($summary): string {
            $t = trim(preg_replace('/\s+/', ' ', strip_tags($summary[$qid] ?? '')));
            // Moodle's summary adds the options after ": ", separated by "; ": the question text is enough.
            $t = trim(preg_replace('/:\s[^:]*;[^:]*$/u', '', $t)) ?: $t;
            return \core_text::strlen($t) > 90 ? \core_text::substr($t, 0, 87) . '...' : $t;
        };
        $bankname = fn(int $qid) => isset($bank[$qid]) ? format_string($bank[$qid]->name) : '';
        $base['passtotal'] = array_sum($pass);
        $base['maxtotal'] = array_sum($max);

        if (!$base['random']) {
            // Everybody saw the same questions: the analysis is by position (question 1, 2...).
            foreach ($complete as $uid => $answers) {
                ksort($answers);
                $base['rows'][$uid] = array_map(fn($x) => $x[1], $answers);
            }
            foreach ($max as $slot => $unused) {
                $qid = (int) array_key_first($qidsbyslot[$slot] ?? [0 => true]);
                $base['labels'][$slot] = get_string('qa_q', 'local_alertatemprana', $slot);
                $base['qnames'][$slot] = $bankname($qid);
                $base['names'][$slot] = $text($qid);
            }
            return $base;
        }

        // Random questions: each bank question that came out is analysed, with those who answered it.
        $base['bank'] = true;
        $base['perstudent'] = count($max);
        $base['responses'] = [];
        $base['totals'] = [];
        $bmin = $bmax = $bpass = [];
        foreach ($complete as $uid => $answers) {
            $base['totals'][$uid] = array_sum(array_map(fn($x) => $x[1], $answers));
            foreach ($answers as $slot => [$qid, $score]) {
                $base['responses'][$qid][$uid] = $score;
                $bmax[$qid] = max($bmax[$qid] ?? 0.0, $max[$slot]);
                $bmin[$qid] = 0.0;
                $bpass[$qid] = $passpct / 100 * $bmax[$qid];
                // A fixed question (its position is not random) keeps its number.
                $base['labels'][$qid] = empty($base['random'][$slot]) ? get_string('qa_q', 'local_alertatemprana', $slot)
                    : ($base['labels'][$qid] ?? '');
            }
        }
        $base['min'] = $bmin;
        $base['max'] = $bmax;
        $base['pass'] = $bpass;
        $base['numq'] = count($bmax);
        foreach (array_keys($bmax) as $qid) {
            $base['qnames'][$qid] = $bankname($qid);
            $base['names'][$qid] = $text($qid);
        }
        return $base;
    }

    /**
     * Complete analysis: measures per question and of the exam, grade according to the decision table (2 to 5 scale),
     * agreement with the gradebook and borderline cases.
     *
     * @param array $data From data().
     * @param array $bookcats userid => grade 5, 4, 3 or 2 of the gradebook (from itemanalysis::analyze()).
     * @return array stats (from qstats::analyze()), table (userid => result of decisiontable::grade()), hastable,
     *     mismatch (userid => [table, book]), frontier (userid => text of the combination), approved (according to the table
     *     or by points; the board cases count with the gradebook grade), bytable (passed by the table without the
     *     board), collective ([pass, fail, pending]: board cases according to the gradebook), decisions (qnum => decision).
     */
    public static function analysis(array $data, array $bookcats): array {
        if (!empty($data['bank'])) {
            $stats = qstats::analyze_bank($data['responses'], $data['totals'], $data['min'], $data['max'], $data['pass']);
        } else {
            $stats = qstats::analyze($data['rows'], $data['min'], $data['max'], $data['pass']);
        }
        $out = ['stats' => $stats, 'table' => [], 'hastable' => false, 'mismatch' => [], 'frontier' => [], 'approved' => null,
            'bytable' => 0, 'collective' => ['pass' => 0, 'fail' => 0, 'pending' => 0], 'decisions' => []];
        foreach ($stats['questions'] as $q => $m) {
            // In a short exam removing questions to raise α is not suggested.
            $out['decisions'][$q] = qstats::decision($m, ($stats['k'] ?? 0) >= qstats::FEWQ ? $stats['alpha'] : null);
        }
        if (!empty($data['bank'])) {
            // Without alpha there is no standard error of measurement: only those who passed by the total grade.
            $out['approved'] = count(array_filter($stats['totals'], fn($t) => $t >= $data['passtotal'] - 1e-9));
            return $out;
        }
        if ($data['scale'] === self::GRADES && decisiontable::has($data['numq'])) {
            $out['hastable'] = true;
            foreach ($data['rows'] as $uid => $scores) {
                $grades = array_map('intval', array_values($scores));
                $result = decisiontable::grade($grades);
                $out['table'][$uid] = $result;
                $book = isset($bookcats[$uid]) ? (int) $bookcats[$uid] : null;
                if (!$result['collective']) {
                    $out['bytable'] += $result['grades'][0] >= 3 ? 1 : 0;
                } else if ($book === null) {
                    // Decided by the board and the gradebook does not have its grade yet: neither passed nor failed.
                    $out['collective']['pending']++;
                } else {
                    // Decided by the board: its decision is the gradebook grade.
                    $out['collective'][$book >= 3 ? 'pass' : 'fail']++;
                }
                if ($book !== null && $result['options'] && !in_array($book, $result['options'], true)) {
                    $out['mismatch'][$uid] = ['table' => $result['grades'], 'book' => $book];
                }
                // One question away from passing: fails according to the table and raising one question by one point passes it.
                if ($result['grades'] === [2]) {
                    foreach ($grades as $i => $g) {
                        if ($g < 5) {
                            $try = $grades;
                            $try[$i]++;
                            $r = decisiontable::grade($try);
                            if ($r && $r['grades'] && max($r['grades']) >= 3) {
                                $out['frontier'][$uid] = decisiontable::key($grades);
                                break;
                            }
                        }
                    }
                }
            }
            $out['approved'] = $out['bytable'] + $out['collective']['pass'];
        } else if ($stats['sem'] !== null) {
            $passtotal = array_sum($data['pass']);
            $approved = 0;
            foreach ($stats['totals'] as $uid => $total) {
                $approved += $total >= $passtotal - 1e-9 ? 1 : 0;
                // Fails, but the gap to the pass mark is within the margin of error of the exam.
                if ($total < $passtotal - 1e-9 && $passtotal - $total <= $stats['sem']) {
                    $out['frontier'][$uid] = format_float($total, 2) . ' / ' . format_float(array_sum($data['max']), 2);
                }
            }
            $out['approved'] = $approved;
        }
        return $out;
    }
}
