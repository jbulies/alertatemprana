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

use core\chart_bar;
use core\chart_series;

/**
 * Screens of the question analysis: the block inside the item analysis and the grid to enter grades.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qviews {
    /**
     * Text of a plugin string.
     *
     * @param string $key
     * @param mixed $a
     * @return string
     */
    private static function s(string $key, $a = null): string {
        return get_string($key, 'local_alertatemprana', $a);
    }

    /**
     * Explanation of the recommended decision of a question. If it distinguishes little and most got the same grade (2 to 5
     * scale), it says so: it is the most common cause and it shows in the table itself.
     *
     * @param array $dec Decision (from qstats::decision()).
     * @param array $counts Students per grade of the 2 to 5 scale (empty with points or quiz).
     * @param int $n Students analysed.
     * @param float|null $shortr Correlation of the question in a short exam (null if it is not one): there the decision
     *     relies on an inflated D, and a low r asks to confirm it.
     * @return string
     */
    public static function decision_text(array $dec, array $counts, int $n, ?float $shortr = null): string {
        $text = self::s('qa_dec_' . $dec['key']);
        if (in_array($dec['key'], ['improve', 'low'], true) && $counts && $n > 0) {
            $top = max($counts);
            $grade = (int) array_search($top, $counts);
            if ($top >= 0.6 * $n) {
                $same = (object) ['n' => $top, 'total' => $n, 'grade' => $grade];
                $text .= ' ' . self::s($grade >= 4 ? 'qa_dec_same_high' : 'qa_dec_same_low', $same);
            }
        }
        if ($dec['alpha']) {
            $text .= ' ' . self::s($dec['key'] === 'keep' ? 'qa_dec_alpha_keep' : 'qa_dec_alpha');
        }
        if ($shortr !== null && $shortr < 0.20 && in_array($dec['key'], ['keep', 'improve'], true)) {
            $text .= ' ' . self::s('qa_dec_short_r');
        }
        return $text;
    }

    /**
     * Text of a string with a number of students, in singular if it is one (string with the _one suffix).
     *
     * @param string $key
     * @param int $n
     * @return string
     */
    private static function sn(string $key, int $n): string {
        return $n === 1 ? self::s($key . '_one') : self::s($key, $n);
    }

    /**
     * Number with two decimals, or a dash.
     *
     * @param float|null $v
     * @param int $dp
     * @return string
     */
    public static function num(?float $v, int $dp = 2): string {
        return $v === null ? '—' : format_float($v, $dp);
    }

    /**
     * Colour class of a classification.
     *
     * @param string $kind p, d, r or alpha.
     * @param string $key Key of the classification.
     * @return string
     */
    private static function pill(string $kind, string $key): string {
        $red = ['p' => ['veryhard'], 'd' => ['negative', 'poor'], 'r' => ['negative', 'low'],
            'alpha' => ['poor', 'unacceptable']];
        // The "Somewhat difficult" range (0.32 to 0.52) is not a defect: Backhoff expects one question out of five there.
        $amber = ['p' => ['veryeasy'], 'd' => ['fair'], 'r' => ['fair'], 'alpha' => ['questionable']];
        if ($key === '') {
            return 'lat-lv0';
        }
        return in_array($key, $red[$kind], true) ? 'lat-lv3' : (in_array($key, $amber[$kind], true) ? 'lat-lv2' : 'lat-lv1');
    }

    /**
     * "Question analysis" block of the analysis of an item.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $a Result of itemanalysis::analyze().
     * @param int $groupid Chosen group (0 = all).
     * @return array Template context (show = false if it does not apply).
     */
    public static function section(\stdClass $course, \context_course $context, array $a, int $groupid): array {
        global $OUTPUT;
        $item = $a['item'];
        $cid = (int) $course->id;
        $userids = array_keys($a['list']);
        $isquiz = $item->itemmodule === 'quiz';
        $canedit = !$isquiz && qexam::can_edit($context);
        $entryurl = new \moodle_url('/local/alertatemprana/index.php', ['id' => $cid, 'view' => 'itemscores',
            'item' => $item->id]);
        $out = [
            'show' => true,
            'isquiz' => $isquiz,
            'canedit' => $canedit,
            'entryurl' => $entryurl->out(false),
            'help' => helper::helps(['qa_section', 'qa_kpis', 'qa_questions', 'qa_matrix', 'qa_frontier', 'qa_mismatch']),
        ];
        $data = qexam::data($item, $userids, config::minstart($cid), (float) $a['passpct']);
        if (!$data) {
            // No questions yet: invite to enter them (or warn that it has not been done yet).
            return $out + ['empty' => true, 'emptytext' => self::s($canedit ? 'qa_empty_edit' : 'qa_empty_view')];
        }

        // Groups of the course with students with all the questions.
        $groups = [];
        foreach (helper::visible_groups($course, $context) as $g) {
            $members = array_values(array_intersect(brigades::members($cid, (int) $g->id), $userids));
            if ($members) {
                $groups[(int) $g->id] = ['name' => format_string($g->name), 'members' => $members];
            }
        }
        if ($groupid && !isset($groups[$groupid])) {
            $groupid = 0;
        }
        $all = $data;
        if ($groupid) {
            $keep = array_flip($groups[$groupid]['members']);
            $data['rows'] = array_intersect_key($data['rows'], $keep);
            $data['partial'] = array_intersect_key($data['partial'], $keep);
            if (!empty($data['bank'])) {
                $data['totals'] = array_intersect_key($data['totals'], $keep);
            }
        }
        // The decision table is compared with the 5, 4, 3 or 2 grade of the gradebook: it only exists with those bands.
        $res = qexam::analysis($data, $a['mode'] === itemanalysis::MODE_GRADES ? $a['cats'] : []);
        $st = $res['stats'];
        $grades = $data['scale'] === qexam::GRADES;
        $bank = !empty($data['bank']);

        // Avisos.
        $notes = [];
        if ($isquiz) {
            $notes[] = self::s('qa_source_quiz', self::s('qa_method_' . (in_array($data['method'], [1, 3], true)
                ? $data['method'] : 4)));
            if ($bank) {
                $notes[] = self::s('qa_bank_note', (object) ['slots' => implode(', ', array_keys($data['random'])),
                    'k' => $data['perstudent']]);
            }
        } else {
            $last = qexam::last_change((int) $data['exam']->id);
            $notes[] = self::s($grades ? 'qa_source_grades' : 'qa_source_points') . ($last ? ' ' . self::s(
                'qa_lastchange',
                (object) ['date' => userdate($last['time'], get_string('strftimedatetimeshort', 'langconfig')),
                'by' => $last['by']]
            ) : '');
        }
        if ($data['partial']) {
            $notes[] = self::sn('qa_partial', count($data['partial']));
        }
        $warn = '';
        if ($st['n'] < qstats::MIN_N) {
            $warn = self::s('qa_toofew', qstats::MIN_N);
        } else if ($st['n'] < qstats::MIN_D) {
            $warn = self::s('qa_nod', qstats::MIN_D);
        } else if ($st['n'] < qstats::FEW) {
            $warn = self::s('qa_few', qstats::FEW);
        }

        $groupoptions = [['value' => 0, 'label' => self::s('qa_allbrigades'), 'selected' => !$groupid]];
        foreach ($groups as $gid => $g) {
            $groupoptions[] = ['value' => $gid, 'label' => $g['name'], 'selected' => $gid === $groupid];
        }
        $out += [
            'empty' => false,
            'grades' => $grades,
            'action' => (new \moodle_url('/local/alertatemprana/index.php'))->out(false),
            'courseid' => $cid,
            'itemid' => (int) $item->id,
            'hasgroups' => count($groups) > 1,
            'groupoptions' => $groupoptions,
            'notes' => array_map(fn($t) => ['text' => $t], $notes),
            'warn' => $warn,
            'n' => $st['n'],
            'analyzed' => $bank
                ? self::s('qa_analyzed_bank', (object) ['n' => $st['n'], 'k' => $data['numq'], 'per' => $data['perstudent']])
                : self::s('qa_analyzed', (object) ['n' => $st['n'], 'k' => $data['numq']]),
            'bank' => $bank,
        ];
        if ($st['n'] < qstats::MIN_N) {
            return $out + ['computed' => false];
        }

        // Exam cards.
        $alphakey = qstats::alpha_class($st['alpha']);
        $pkey = qstats::p_class($st['meanp']);
        $dkey = qstats::d_class($st['meand']);
        // With random questions there is no alpha (each student answered different questions): instead, how many
        // bank questions came out.
        // Short exam (fewer than FEWQ questions): α almost always comes out low; it is not judged on the scale of
        // long exams, and what it means is explained.
        $short = !$bank && $st['alpha'] !== null && $st['k'] < qstats::FEWQ;
        $first = $bank
            ? ['value' => $data['numq'], 'label' => self::s('qa_kpi_bank'), 'note' => self::s('qa_kpi_bank_note'),
                'class' => 'lat-kpi-total']
            : ['value' => self::num($st['alpha']), 'label' => self::s('qa_kpi_alpha'),
                'note' => $short ? self::s('qa_alpha_short', $st['k'])
                    : ($alphakey ? self::s('qa_alpha_' . $alphakey) : self::s('qa_noalpha')),
                'class' => $short ? 'lat-kpi-total' : self::pill('alpha', $alphakey)];
        // Short exam: how to read α, D and r, in points with one idea each.
        $shortnote = null;
        if ($short) {
            $target = self::num(qstats::TARGET);
            $lead = $st['alpha'] >= qstats::TARGET ? 'qa_short_alpha_lead_ok' : 'qa_short_alpha_lead';
            $points = [['lead' => self::s($lead, self::num($st['alpha'])),
                'text' => self::s('qa_short_alpha', (object) ['k' => $st['k'], 'target' => $target])]];
            if ($st['alphaproj'] !== null) {
                $points[] = ['lead' => self::s('qa_short_more_lead'),
                    'text' => self::s('qa_short_more', (object) ['proj' => qstats::PROJECT, 'alpha' => self::num($st['alphaproj'])])
                        . ($st['kfortarget'] ? ' ' . self::s('qa_short_target', (object) ['target' => $target,
                            'k' => $st['kfortarget']]) : '')];
            }
            $points[] = ['lead' => self::s('qa_short_dr_lead'),
                'text' => $st['k'] - 1 === 1 ? self::s('qa_short_dr_one') : self::s('qa_short_dr', $st['k'] - 1)];
            $points[] = ['lead' => self::s('qa_short_keep_lead'), 'text' => self::s('qa_short_keep')];
            $shortnote = ['title' => self::s('qa_short_title', $st['k']), 'points' => $points];
        }
        // Exam with few questions (from FEWQ to PROJECT - 1): the indices are read, but with a brief note.
        $midnote = '';
        if (!$bank && $st['alpha'] !== null && $st['k'] >= qstats::FEWQ && $st['k'] < qstats::PROJECT) {
            $parts = [];
            if ($st['alpha'] < qstats::TARGET && $st['alphaproj'] !== null) {
                $proj = (object) ['k' => $st['k'], 'proj' => qstats::PROJECT, 'alpha' => self::num($st['alphaproj'])];
                $parts[] = self::s('qa_mid_alpha', $proj);
                if ($st['kfortarget']) {
                    $parts[] = self::s('qa_short_target', (object) ['target' => self::num(qstats::TARGET),
                        'k' => $st['kfortarget']]);
                }
            }
            $parts[] = self::s('qa_mid_d', $st['k']);
            $midnote = implode(' ', $parts);
        }
        // The Excel file carries the same explanation in a single note.
        $alphanote = $shortnote ? implode(' ', array_map(fn($p) => $p['lead'] . ' ' . $p['text'], $shortnote['points']))
            : ($midnote ? self::s('qa_mid_title', $st['k']) . ' ' . $midnote : '');
        $research = '';
        $researchrows = [];
        if (!$bank && $st['alpha'] !== null) {
            $ci = $st['alphaci'] ?? null;
            $rdata = (object) ['n' => $st['n'], 'k' => $st['k'],
                'alpha' => self::num($st['alpha']), 'lo' => $ci ? self::num($ci[0]) : '—', 'hi' => $ci ? self::num($ci[1]) : '—',
                'interr' => self::num($st['interr']), 'mean' => self::num($st['totalmean']), 'sd' => self::num($st['totalsd']),
                'sem' => self::num($st['sem']), 'sem95' => self::num($st['sem'] !== null ? 1.96 * $st['sem'] : null, 1)];
            $research = self::s('qa_research', $rdata);
            foreach (['sample', 'alpha', 'interr', 'mean', 'sem'] as $key) {
                $researchrows[] = [
                    'label' => self::s('qa_res_' . $key, $rdata),
                    'text' => self::s('qa_res_' . $key . '_help', $rdata),
                ];
            }
        }
        $kpis = [
            $first,
            ['value' => self::num($st['meanp']), 'label' => self::s('qa_kpi_p'),
                'note' => $pkey ? self::s('qa_p_' . $pkey) : '', 'class' => self::pill('p', $pkey)],
            // In a short exam D is inflated: without colour or qualifier, like α.
            ['value' => self::num($st['meand']), 'label' => self::s('qa_kpi_d'),
                'note' => !$dkey ? self::s('qa_nod_short', qstats::MIN_D)
                    : ($short ? self::s('qa_d_shortexam', $st['k']) : self::s('qa_d_' . $dkey)),
                'class' => $short && $dkey ? 'lat-kpi-total' : self::pill('d', $dkey)],
        ];
        if ($res['hastable']) {
            // Each student counts once: the board cases, with the gradebook grade; without it, pending.
            $notes = [];
            if ($res['collective']['pass']) {
                $notes[] = self::s('qa_kpi_bycollective', (object) ['table' => $res['bytable'],
                    'collective' => $res['collective']['pass']]);
            }
            if ($res['collective']['pending']) {
                $notes[] = self::sn('qa_kpi_pending', $res['collective']['pending']);
            }
            $notes[] = $res['mismatch'] ? self::sn('qa_kpi_mismatch', count($res['mismatch'])) : self::s('qa_kpi_match');
            $kpis[] = ['value' => $res['approved'] . ' / ' . $st['n'], 'label' => self::s('qa_kpi_table'),
                'note' => implode(' · ', $notes), 'class' => $res['mismatch'] ? 'lat-lv2' : 'lat-lv1'];
        } else if ($bank) {
            $kpis[] = ['value' => $res['approved'] . ' / ' . $st['n'], 'label' => self::s('qa_kpi_approved_total'),
                'note' => '', 'class' => 'lat-kpi-total'];
        } else if ($st['sem'] !== null) {
            $kpis[] = ['value' => '± ' . self::num($st['sem']), 'label' => self::s('qa_kpi_sem'),
                'note' => self::s('qa_kpi_approved', (object) ['a' => $res['approved'], 'n' => $st['n']]),
                'class' => 'lat-kpi-total'];
        }

        // Table per question.
        $questions = [];
        foreach ($st['questions'] as $q => $m) {
            $dec = $res['decisions'][$q];
            $pk = qstats::p_class($m['p']);
            $dk = qstats::d_class($m['d']);
            $rk = qstats::r_class($m['r']);
            $counts = [];
            if ($grades) {
                foreach ([5, 4, 3, 2] as $g) {
                    $counts[] = ['n' => $m['counts'][(string) $g] ?? 0];
                }
            }
            $few = $dec['key'] === 'few';
            $questions[] = [
                'num' => $q,
                'label' => $data['labels'][$q] ?? '',
                'answered' => $m['n'] ?? null,
                'deckey' => $dec['key'],
                'sortp' => $m['p'] ?? 1.0,
                'qname' => $data['qnames'][$q] ?? '',
                'name' => $data['names'][$q] ?? '',
                'random' => !empty($data['random'][$q]),
                'counts' => $counts,
                'passrate' => round(100 * $m['passrate']) . ' %',
                'mean' => self::num($m['mean']) . ($grades ? '' : ' / ' . self::num($data['max'][$q])),
                'p' => self::num($m['p']),
                'pclass' => self::pill('p', $pk),
                'plabel' => $pk && !$few ? self::s('qa_p_' . $pk) : '',
                'd' => self::num($m['d']),
                // In a short exam, D and r are shown without colour: they are indicative.
                'dclass' => self::pill('d', $dk),
                'dlabel' => $dk && !$few && !$short ? self::s('qa_d_' . $dk) : '',
                'r' => self::num($m['r']),
                'rclass' => $short ? 'lat-lv0' : self::pill('r', $rk),
                'var' => self::num($m['var']),
                'alphadel' => self::num($m['alphadel']),
                'alphaup' => $dec['alpha'],
                'decision' => self::decision_text(
                    $dec,
                    $grades ? $m['counts'] : [],
                    (int) $st['n'],
                    $short && $m['r'] !== null ? (float) $m['r'] : null
                ),
                'decclass' => 'lat-lv' . $dec['severity'],
                'decshort' => self::s('qa_decshort_' . $dec['key']),
            ];
        }

        // In the bank, first those to review (and those with few responses at the end).
        if ($bank) {
            $rank = array_flip(['negative', 'veryhard', 'noinfo', 'low', 'improve', 'keep', 'nod', 'few']);
            usort($questions, fn($x, $y) => ($rank[$x['deckey']] <=> $rank[$y['deckey']]) ?: $x['sortp'] <=> $y['sortp']);
        }

        // Chart of difficulty and discrimination per question (not with a bank: it would be dozens of unnamed bars).
        $chart = new chart_bar();
        $sp = new chart_series(self::s('qa_col_p'), array_map(fn($m) => round((float) $m['p'], 2), array_values($st['questions'])));
        $sp->set_color('#5b7fa6');
        $chart->add_series($sp);
        if ($st['n'] >= qstats::MIN_D) {
            $dvalues = array_map(fn($m) => round((float) $m['d'], 2), array_values($st['questions']));
            $sd = new chart_series(self::s('qa_col_d'), $dvalues);
            $sd->set_color('#14633f');
            $chart->add_series($sd);
        }
        $chart->set_labels(array_map(fn($q) => $data['labels'][$q] ?? '', array_keys($st['questions'])));
        $chart->get_yaxis(0, true)->set_min(min(0, ...array_map(fn($m) => (float) $m['d'], array_values($st['questions']))) < 0
            ? -1 : 0);
        $chart->get_yaxis(0, true)->set_max(1);

        // Mean of each question per group (% of the range), if all are seen.
        $matrix = [];
        if (!$groupid && count($groups) > 1 && !$bank) {
            foreach ($groups as $g) {
                $rows = array_intersect_key($all['rows'], array_flip($g['members']));
                if (!$rows) {
                    continue;
                }
                $cells = [];
                foreach ($all['max'] as $q => $max) {
                    $range = $max - $all['min'][$q];
                    $mean = array_sum(array_column($rows, $q)) / count($rows);
                    $pct = $range > 0 ? 100 * ($mean - $all['min'][$q]) / $range : 0;
                    $cells[] = ['pct' => round($pct), 'class' => $pct < 32 ? 'lat-lv3' : ($pct < 53 ? 'lat-lv2' : 'lat-lv1')];
                }
                $matrix[] = ['name' => $g['name'], 'n' => count($rows), 'cells' => $cells];
            }
        }

        // Students: borderline cases and differences with the gradebook.
        $users = $a['list'];
        $link = fn($uid) => helper::url($cid, 'student', ['userid' => $uid])->out(false);
        $frontier = [];
        foreach ($res['frontier'] as $uid => $text) {
            if (isset($users[$uid])) {
                $frontier[] = ['name' => fullname($users[$uid]['user']), 'url' => $link($uid), 'text' => $text,
                    'groups' => $users[$uid]['groups']];
            }
        }
        $mismatch = [];
        foreach ($res['mismatch'] as $uid => $mm) {
            if (isset($users[$uid])) {
                $mismatch[] = ['name' => fullname($users[$uid]['user']), 'url' => $link($uid),
                    'combo' => decisiontable::key(array_map('intval', $data['rows'][$uid])),
                    'table' => implode(' / ', $mm['table']), 'book' => $mm['book'], 'groups' => $users[$uid]['groups']];
            }
        }
        $collective = 0;
        $outside = 0;
        foreach ($res['table'] as $r) {
            $outside += $r['intable'] ? 0 : 1;
            $collective += $r['intable'] && $r['collective'] ? 1 : 0;
        }
        $tablenotes = [];
        if ($collective) {
            $tablenotes[] = ['text' => self::sn('qa_table_collective', $collective)];
        }
        if ($outside) {
            $tablenotes[] = ['text' => self::sn('qa_table_outside', $outside)];
        }
        $col = $res['collective'];
        if ($col['pass'] && $col['fail']) {
            $tablenotes[] = ['text' => self::s('qa_table_decided', (object) $col)];
        } else if ($col['pass'] || $col['fail']) {
            $tablenotes[] = ['text' => $col['pass'] ? self::s('qa_table_decided_pass', $col['pass'])
                : self::s('qa_table_decided_fail', $col['fail'])];
        }
        if ($res['collective']['pending']) {
            $tablenotes[] = ['text' => self::sn('qa_table_pending', $res['collective']['pending'])];
        }

        return $out + [
            'computed' => true,
            'kpis' => $kpis,
            'alphanote' => $alphanote,
            'shortnote' => $shortnote,
            'midnote' => $midnote,
            'midtitle' => $midnote ? self::s('qa_mid_title', $st['k']) : '',
            'shortexam' => $short,
            'research' => $research,
            'researchrows' => $researchrows,
            'questions' => $questions,
            'chart' => $bank ? '' : helper::chart($chart, 15),
            'matrix' => $matrix,
            'hasmatrix' => !empty($matrix),
            // With many questions, the table per group goes below the chart, at full width.
            'widematrix' => count($all['max']) > 6,
            'matrixheads' => array_map(fn($q) => ['label' => $all['labels'][$q] ?? ''], array_keys($all['max'])),
            'frontier' => $frontier,
            'hasfrontier' => !empty($frontier),
            'frontierdesc' => self::s($res['hastable'] ? 'qa_frontier_table' : 'qa_frontier_sem'),
            'mismatch' => $mismatch,
            'hasmismatch' => !empty($mismatch),
            'hastable' => $res['hastable'],
            'tablenotes' => $tablenotes,
            'notablenote' => $grades && !$res['hastable'] ? self::s('qa_notable', $data['numq']) : '',
            'xl' => ['data' => $data, 'res' => $res],
        ];
    }

    /**
     * Screen to set up the exam and enter the grades per question.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @param \stdClass $item
     * @param bool $setup Show the setup even if the exam already exists.
     * @return array
     */
    public static function entry(\stdClass $course, \context_course $context, array $cfg, \stdClass $item, bool $setup): array {
        global $PAGE;
        $cid = (int) $course->id;
        $exam = qexam::get((int) $item->id);
        $backurl = new \moodle_url(
            '/local/alertatemprana/index.php',
            ['id' => $cid, 'view' => 'item', 'item' => $item->id],
            'lat-qa'
        );
        $ctx = [
            'itemname' => $item->label,
            'backurl' => $backurl->out(false),
            'action' => (new \moodle_url('/local/alertatemprana/index.php'))->out(false),
            'courseid' => $cid,
            'itemid' => (int) $item->id,
            'sesskey' => sesskey(),
            'help' => helper::helps(['qs_setup', 'qs_grid']),
        ];
        $setupurl = new \moodle_url('/local/alertatemprana/index.php', ['id' => $cid, 'view' => 'itemscores',
            'item' => $item->id, 'setup' => 1]);
        if (!$exam || $setup) {
            $numq = $exam ? (int) $exam->numq : 5;
            // Grades from 2 to 5 with decision tables belong to the Cuban profile; an exam that already uses them keeps them.
            $offergrades = profile::is_cuba() || ($exam && $exam->scale === qexam::GRADES);
            $scale = $exam ? $exam->scale : ($offergrades ? qexam::GRADES : qexam::POINTS);
            $qrows = [];
            for ($q = 1; $q <= qexam::MAXQ; $q++) {
                $qrows[] = [
                    'num' => $q,
                    'max' => isset($exam->questions[$q]) ? format_float((float) $exam->questions[$q]->maxscore, -2) : '10',
                    'name' => isset($exam->questions[$q]) ? (string) $exam->questions[$q]->name : '',
                    'hidden' => $q > $numq,
                ];
            }
            $ctx['setup'] = [
                'isnew' => !$exam,
                'numq' => $numq,
                'min' => qexam::MINQ,
                'maxq' => qexam::MAXQ,
                'quick' => array_map(fn($n) => ['n' => $n, 'active' => $n === $numq], qexam::QUICK),
                'grades' => $scale === qexam::GRADES,
                'points' => $scale === qexam::POINTS,
                'offergrades' => $offergrades,
                'rows' => $qrows,
                'hasscores' => $exam && qexam::scores((int) $exam->id),
                'cancelurl' => $exam ? (new \moodle_url($setupurl, ['setup' => 0]))->out(false) : $backurl->out(false),
            ];
            $PAGE->requires->js_call_amd('local_alertatemprana/itemscores', 'initSetup', []);
            return $ctx;
        }

        // Planilla.
        $students = helper::get_students($context, 0, helper::allowed_userids($course, $context));
        $grades = $exam->scale === qexam::GRADES;
        $scores = qexam::scores((int) $exam->id);
        // Gradebook grade (to check it is typed in the right row).
        $a = itemanalysis::analyze($course, $context, $cfg, $item);
        $groups = [];
        $groupof = [];
        foreach (helper::visible_groups($course, $context) as $g) {
            $members = array_intersect(brigades::members($cid, (int) $g->id), array_keys($students));
            if ($members) {
                $groups[] = ['value' => (int) $g->id, 'label' => format_string($g->name)];
                foreach ($members as $uid) {
                    $groupof[$uid][] = (int) $g->id;
                }
            }
        }
        $labels = helper::user_groups($cid);
        $rows = [];
        foreach ($students as $uid => $u) {
            $cells = [];
            foreach ($exam->questions as $q => $unused) {
                $v = $scores[$uid][$q] ?? null;
                $cells[] = ['q' => $q, 'value' => $v === null ? '' : format_float($v, $grades ? 0 : -2)];
            }
            $book = $a['list'][$uid] ?? null;
            $rows[] = [
                'userid' => $uid,
                'name' => fullname($u),
                'last' => \core_text::strtolower($u->lastname . ' ' . $u->firstname),
                'first' => \core_text::strtolower($u->firstname . ' ' . $u->lastname),
                'groupids' => implode(' ', $groupof[$uid] ?? []),
                'groupnames' => implode(', ', $labels[$uid] ?? []),
                'cells' => $cells,
                'bookcat' => $book && $book['cat'] !== null ? $book['cat'] : '',
                'bookvalue' => $book && $book['value'] !== null ? format_float($book['value'], 2) : '',
            ];
        }
        usort($rows, fn($x, $y) => strcmp($x['last'], $y['last']));
        $columns = [];
        foreach ($exam->questions as $q => $question) {
            $columns[] = [
                'q' => $q,
                'label' => self::s('qa_q', $q),
                'name' => (string) $question->name,
                'range' => $grades ? '2–5' : '0–' . format_float((float) $question->maxscore, -2),
            ];
        }
        $last = qexam::last_change((int) $exam->id);
        $table = $grades && decisiontable::has((int) $exam->numq) ? decisiontable::tables()[(int) $exam->numq] : null;
        // The configuration goes in the page (data-config of the table): the decision table exceeds what
        // js_call_amd accepts as an argument.
        $gridconfig = json_encode([
            'courseid' => $cid,
            'itemid' => (int) $item->id,
            'examid' => (int) $exam->id,
            'grades' => $grades,
            'max' => array_map(fn($q) => (float) $q->maxscore, array_values($exam->questions)),
            'table' => $table ? ['combos' => $table['combos'], 'mal' => $table['mal']] : null,
        ]);
        $PAGE->requires->js_call_amd('local_alertatemprana/itemscores', 'initGrid');
        return $ctx + [
            'gridconfig' => $gridconfig,
            'grid' => true,
            'grades' => $grades,
            'points' => !$grades,
            'hastable' => $table !== null,
            'columns' => $columns,
            'rows' => $rows,
            'hasgroups' => count($groups) > 1,
            'groups' => $groups,
            'setupurl' => $setupurl->out(false),
            'numq' => (int) $exam->numq,
            'scalelabel' => self::s($grades ? 'qs_scale_grades' : 'qs_scale_points'),
            'lastchange' => $last ? self::s('qa_lastchange', (object) ['date' => userdate(
                $last['time'],
                get_string('strftimedatetimeshort', 'langconfig')
            ), 'by' => $last['by']]) : '',
            'intro' => self::s($grades ? 'qs_intro_grades' : 'qs_intro_points'),
            'total' => count($rows),
        ];
    }
}
