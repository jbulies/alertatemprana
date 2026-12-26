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

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Excel workbooks of each view of the plugin: working tools with tables, filters, formulas and native charts.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class xlsx_exports {
    /** @var string[] Colour of each risk level. */
    private const COLORS = [1 => '2F8F5B', 2 => 'E8A317', 3 => 'C8372D'];

    /**
     * Translated plugin text.
     *
     * @param string $key
     * @param mixed $a
     * @return string
     */
    private static function s(string $key, $a = null): string {
        return get_string($key, 'local_alertatemprana', $a);
    }

    /**
     * Fecha y hora legibles.
     *
     * @param int $time
     * @return string
     */
    private static function dt(int $time): string {
        return $time > 0 ? userdate($time, get_string('strftimedatetimeshort', 'langconfig')) : '';
    }

    /**
     * Readable date (without time).
     *
     * @param int|null $time
     * @return string
     */
    private static function d(?int $time): string {
        return $time ? userdate($time, get_string('strftimedateshort', 'langconfig')) : '';
    }

    /**
     * Median of a list of numbers.
     *
     * @param float[] $values
     * @return float|null
     */
    private static function median(array $values): ?float {
        $values = array_values(array_filter($values, fn($v) => $v !== null));
        $n = count($values);
        if (!$n) {
            return null;
        }
        sort($values);
        return $n % 2 ? (float) $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;
    }

    /**
     * Mean of a list of numbers (ignores nulls).
     *
     * @param float[] $values
     * @return float|null
     */
    private static function mean(array $values): ?float {
        $values = array_values(array_filter($values, fn($v) => $v !== null));
        return $values ? array_sum($values) / count($values) : null;
    }

    /**
     * Sample standard deviation.
     *
     * @param float[] $values
     * @return float|null
     */
    private static function sd(array $values): ?float {
        $values = array_values(array_filter($values, fn($v) => $v !== null));
        $n = count($values);
        if ($n < 2) {
            return null;
        }
        $m = array_sum($values) / $n;
        return sqrt(array_sum(array_map(fn($v) => ($v - $m) ** 2, $values)) / ($n - 1));
    }

    /**
     * Rounding that respects nulls.
     *
     * @param float|null $v
     * @param int $p
     * @return float|null
     */
    private static function r($v, int $p = 1): ?float {
        return $v === null ? null : round((float) $v, $p);
    }

    /**
     * Link to a student's record.
     *
     * @param int $cid
     * @param int $uid
     * @return string
     */
    private static function student_url(int $cid, int $uid): string {
        return helper::url($cid, 'student', ['userid' => $uid])->out(false);
    }

    /**
     * Link to a student's risk file.
     *
     * @param int $cid
     * @param int $uid
     * @return string
     */
    private static function exp_url(int $cid, int $uid): string {
        return (new \moodle_url('/local/alertatemprana/expediente.php', ['id' => $cid, 'userid' => $uid]))->out(false);
    }

    /**
     * Context lines common to all the sheets.
     *
     * @param \stdClass $course
     * @param array|null $data
     * @return string[]
     */
    private static function context_lines(\stdClass $course, ?array $data = null): array {
        $lines = [format_string($course->fullname) . ' (' . format_string($course->shortname) . ')', self::s(
            'xl_generated',
            self::dt(time())
        )];
        if ($data) {
            $tl = $data['meta']['timeline'];
            if ($tl['use'] && $tl['week'] >= 1) {
                $lines[] = $tl['weeks'] ? self::s('tl_week', (object) ['week' => $tl['week'], 'weeks' =>
                    $tl['weeks']]) : self::s('tl_week_open', $tl['week']);
            }
        }
        return $lines;
    }

    /**
     * Counts how many failed assessments the student has and how many assignments not submitted.
     *
     * @param array $r Result of the student.
     * @return int[] [failed, assignments not submitted]
     */
    private static function fail_counts(array $r): array {
        $fail = 0;
        foreach ($r['items'] ?? [] as $st) {
            if (($st['state'] ?? '') === 'failed') {
                $fail++;
            }
        }
        $missing = 0;
        foreach ($r['assignstate'] ?? [] as $st) {
            if ($st === 'missing') {
                $missing++;
            }
        }
        return [$fail, $missing];
    }

    /**
     * Follow-up and risk file status of each student.
     *
     * @param int $cid
     * @return array [follow-ups (uid => record), risk files (uid => summary)]
     */
    private static function links_data(int $cid): array {
        return [casehistory::latest($cid), expedientes::overview($cid)];
    }

    /**
     * Table of students with their risk, their activity and their follow-up and risk file situation.
     *
     * @param xlsx $x
     * @param Worksheet $ws
     * @param int $row Header row.
     * @param array $data
     * @param array $users userid => result
     * @param int $courseid
     * @param array $cfg
     * @return int[] [header, first row, last row]
     */
    private static function students_table(
        xlsx $x,
        Worksheet $ws,
        int $row,
        array $data,
        array $users,
        int $courseid,
        array $cfg
    ): array {
        $usergroups = helper::user_groups($courseid);
        [$latest, $exps] = self::links_data($courseid);
        $dismissed = dismissals::active($courseid);
        $guidenames = guides::guides_in_course($courseid, array_keys($users));
        $g = $guidenames ? 1 : 0;
        $col = fn(int $n): string => Coordinate::stringFromColumnIndex($n + $g);
        $header = [self::s('csv_lastname'), self::s('csv_firstname'), self::s('csv_groups')];
        if ($g) {
            $header[] = self::s('guide_role_guide');
        }
        $header = array_merge($header, [self::s('score'), self::s('csv_level'),
            self::s('csv_daysinactive'), self::s('xl_lastaccess'), self::s('col_gradeavg'), self::s('xl_gradecount'),
                self::s('xl_failedevals'),
            self::s('xl_missingassigns')]);
        foreach (config::COMPONENTS as $key) {
            $header[] = helper::component_name($key) . ' (' . self::s('csv_risk') . ' 0-100)';
            $header[] = helper::component_name($key) . ' (' . self::s('points') . ')';
        }
        $header[] = self::s('xl_factors');
        $header[] = self::s('xl_followupstatus');
        $header[] = self::s('xl_lastfollowup');
        $header[] = self::s('fup_nextreview');
        $header[] = self::s('kpi_dismissed');
        $header[] = self::s('xl_hasexp');
        $header[] = self::s('xl_profile');
        $rows = [];
        $order = [];
        foreach ($users as $uid => $r) {
            $u = $data['students'][$uid];
            [$fail, $missing] = self::fail_counts($r);
            $rec = $latest[$uid] ?? null;
            $line = [$u->lastname, $u->firstname, implode(', ', $usergroups[$uid] ?? [])];
            if ($g) {
                $line[] = $guidenames[$uid] ?? '';
            }
            $line = array_merge($line, [$r['score'] !== null ? (float) $r['score'] : null,
                helper::level_name($r['level']), $r['neverseen'] ? null : $r['daysinactive'],
                $r['neverseen'] ? get_string('never') : self::d($r['lastaccess']), $r['gradeavg'] !== null ? round(
                    $r['gradeavg'],
                    1
                ) : null,
                (int) ($r['gradecount'] ?? 0), $fail, $missing]);
            foreach (config::COMPONENTS as $key) {
                $c = $r['components'][$key];
                $line[] = $c['risk'] !== null ? (int) round(100 * $c['risk']) : null;
                $line[] = $c['points'] !== null ? (float) $c['points'] : null;
            }
            $line[] = implode('; ', helper::factors($r, 3));
            $line[] = $rec ? helper::status_name($rec->status) : self::s('xl_nofollowup');
            $line[] = $rec ? self::d((int) $rec->timecreated) : null;
            $line[] = $rec && (int) $rec->nextreview > 0 ? self::d((int) $rec->nextreview) : null;
            $line[] = isset($dismissed[$uid]) ? dismissals::reason_name($dismissed[$uid]->reason) : null;
            $line[] = !empty($exps[$uid]['exp']) ? get_string('yes') : get_string('no');
            $line[] = self::s('xl_open');
            $rows[] = $line;
            $order[] = $uid;
        }
        $formats = [3 + $g => '0.0', 7 + $g => '0.0'];
        $res = $x->table($ws, $row, $header, $rows, 1, $formats);
        $ws->getRowDimension($row)->setRowHeight(48);
        $last = count($header);
        foreach ($order as $i => $uid) {
            $rr = $row + 1 + $i;
            $x->level_fill($ws, $col(5) . $rr, (int) $users[$uid]['level']);
            $x->link($ws, $last, $rr, self::student_url($courseid, (int) $uid), self::s('xl_open'));
            if (!empty($exps[$uid]['exp'])) {
                $x->link($ws, $last - 1, $rr, self::exp_url($courseid, (int) $uid), get_string('yes'));
            }
        }
        if ($rows) {
            $x->traffic($ws, $col(4) . ($row + 1) . ':' . $col(4) . $res[2], 33, 66, true);
            $x->traffic($ws, $col(8) . ($row + 1) . ':' . $col(8) . $res[2], (float) $cfg['passpercent'], 80, false);
            $ws->getStyle($col(6) . ($row + 1) . ':' . $col(6) . $res[2])->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $ws->setAutoFilter('A' . $row . ':' . Coordinate::stringFromColumnIndex($last) . $res[2]);
            $x->statrow($ws, $res[2] + 1, self::s('xl_average'), 'AVERAGE', array_map(
                fn($c) => $c + $g,
                [4, 6, 8, 9, 10, 11]
            ), $res[1], $res[2]);
        }
        $ws->freezePane('D' . ($row + 1));
        $x->widths($ws, $last, 22);
        $ws->getColumnDimensionByColumn($last - 6)->setWidth(48);
        return $res;
    }

    /**
     * Students visible with the filters of the list (level, name, only dismissed alerts), in the order of the screen.
     * Adds the applied filters to the context lines.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $data
     * @param int $groupid
     * @param array $filters level, q, dis
     * @param string[] $lines Context lines (they are extended).
     * @return array userid => result
     */
    public static function filter_students(
        \stdClass $course,
        \context_course $context,
        array $data,
        int $groupid,
        array $filters,
        array &$lines
    ): array {
        $users = views::scope($course, $context, $data, $groupid);
        $level = (int) ($filters['level'] ?? -1);
        $q = trim((string) ($filters['q'] ?? ''));
        $dis = !empty($filters['dis']);
        $dismissed = $dis ? dismissals::active((int) $course->id) : [];
        if ($level >= 0) {
            $lines[] = self::s('csv_level') . ': ' . helper::level_name($level);
        }
        if ($q !== '') {
            $lines[] = get_string('search') . ': ' . $q;
        }
        if ($dis) {
            $lines[] = self::s('kpi_dismissed');
        }
        $out = [];
        foreach ($users as $uid => $r) {
            if ($level >= 0 && $r['level'] !== $level) {
                continue;
            }
            if ($dis && !isset($dismissed[$uid])) {
                continue;
            }
            if ($q !== '' && !helper::matches(fullname($data['students'][$uid]), $q)) {
                continue;
            }
            $out[$uid] = $r;
        }
        // From highest to lowest risk, as the default list.
        uasort($out, fn($a, $b) => ($b['score'] ?? -1) <=> ($a['score'] ?? -1));
        return $out;
    }

    /**
     * Summary: figures, calendar and parameters, cases that need attention, levels, factors, groups, activity and evolution.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @param int $groupid
     * @return xlsx
     */
    public static function overview(\stdClass $course, \context_course $context, array $cfg, int $groupid): xlsx {
        $cid = (int) $course->id;
        $data = calculator::get_course_result($course);
        $meta = $data['meta'];
        $groups = helper::visible_groups($course, $context);
        $groupid = views::valid_group($groupid, $groups);
        $users = views::scope($course, $context, $data, $groupid);
        $usergroups = helper::user_groups($cid);
        [$latest, $exps] = self::links_data($cid);
        $x = new xlsx(self::s('view_overview'));
        $ctxlines = self::context_lines($course, $data);
        if ($groupid) {
            $ctxlines[] = self::s('xl_group') . ': ' . format_string($groups[$groupid]->name);
        }

        $levels = [0 => 0, 1 => 0, 2 => 0, 3 => 0];
        $scores = [];
        $grades = [];
        $inactive = 0;
        $never = 0;
        $withfail = 0;
        $withfup = 0;
        $withexp = 0;
        $atrisk = 0;
        $atriskfup = 0;
        $atriskexp = 0;
        foreach ($users as $uid => $r) {
            $levels[$r['level']]++;
            if ($r['score'] !== null) {
                $scores[] = (float) $r['score'];
            }
            if ($r['gradeavg'] !== null) {
                $grades[] = (float) $r['gradeavg'];
            }
            if ($r['neverseen']) {
                $never++;
            } else if ($r['daysinactive'] >= 7) {
                $inactive++;
            }
            if (self::fail_counts($r)[0] > 0) {
                $withfail++;
            }
            $hasf = isset($latest[$uid]);
            $hase = !empty($exps[$uid]['exp']);
            $withfup += $hasf ? 1 : 0;
            $withexp += $hase ? 1 : 0;
            if ($r['level'] >= calculator::LEVEL_MEDIUM) {
                $atrisk++;
                $atriskfup += $hasf ? 1 : 0;
                $atriskexp += $hase ? 1 : 0;
            }
        }
        $total = count($users);
        $pct = fn(int $n): ?float => $total ? round($n / $total, 4) : null;
        $dismissed = array_intersect_key(dismissals::active($cid), $users);
        $tl = $meta['timeline'];

        // Summary: key figures and parameters of the calculation.
        $ws = $x->sheet(self::s('xl_sheet_summary'));
        $row = $x->heading($ws, self::s('view_overview') . ' - ' . self::s('pluginname'), $ctxlines);
        $row = $x->section($ws, $row, self::s('xl_keyfigures'), 3);
        [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_indicator'), self::s('xl_value'), self::s('xl_share')], [
            [self::s('kpi_total'), $total, null],
            [helper::level_name(3), $levels[3], $pct($levels[3])],
            [helper::level_name(2), $levels[2], $pct($levels[2])],
            [helper::level_name(1), $levels[1], $pct($levels[1])],
            [helper::level_name(0), $levels[0], $pct($levels[0])],
            [self::s('kpi_avg'), self::r(self::mean($scores)), null],
            [self::s('xl_median'), self::r(self::median($scores)), null],
            [self::s('xl_maxscore'), $scores ? self::r(max($scores)) : null, null],
            [self::s('xl_minscore'), $scores ? self::r(min($scores)) : null, null],
            [self::s('xl_sdscore'), self::r(self::sd($scores)), null],
            [self::s('xl_avggrade'), self::r(self::mean($grades), 1), null],
            [
                self::s('xl_evals_applied'),
                (int) ($meta['evalstats']['applied'] ?? 0),
                ($meta['evalstats']['total'] ?? 0) ? round(
                    ($meta['evalstats']['applied'] ?? 0) / $meta['evalstats']['total'],
                    4
                ) : null,
            ],
            [self::s('kpi_inactive'), $inactive, $pct($inactive)],
            [self::s('xl_neveraccess'), $never, $pct($never)],
            [self::s('xl_withfailed'), $withfail, $pct($withfail)],
            [self::s('xl_withfollowup'), $withfup, $pct($withfup)],
            [self::s('xl_withexp'), $withexp, $pct($withexp)],
            [self::s('xl_atrisk_n'), $atrisk, $pct($atrisk)],
            [self::s('xl_atrisk_fup'), $atriskfup, $atrisk ? round($atriskfup / $atrisk, 4) : null],
            [self::s('xl_atrisk_exp'), $atriskexp, $atrisk ? round($atriskexp / $atrisk, 4) : null],
            [self::s('kpi_dismissed'), count($dismissed), $pct(count($dismissed))],
            [self::s('xl_diagproblems'), diagnostics::problems($course, $cfg), null],
        ], 1, [2 => '0.0%']);
        foreach ([$f + 5, $f + 6, $f + 7, $f + 8, $f + 9, $f + 10] as $rr) {
            $ws->getStyle('B' . $rr)->getNumberFormat()->setFormatCode('0.0');
        }
        $x->level_fill($ws, 'A' . ($f + 1), 3);
        $x->level_fill($ws, 'A' . ($f + 2), 2);
        $x->level_fill($ws, 'A' . ($f + 3), 1);
        $row = $l + 2;

        $row = $x->section($ws, $row, self::s('xl_params'), 3);
        $params = [
            [self::s('xl_cut_amber'), (int) $cfg['amber']],
            [self::s('xl_cut_red'), (int) $cfg['red']],
        ];
        if ($tl['use']) {
            $params[] = [self::s('xl_coursestart'), self::d((int) $tl['start'])];
            $params[] = [self::s('xl_courseend'), $tl['end'] ? self::d((int) $tl['end']) : ''];
            $params[] = [self::s('xl_asof'), self::d((int) $tl['asof'])];
            $params[] = [self::s('xl_progress'), isset($tl['progress']) &&
                $tl['progress'] !== null ? round((float) $tl['progress'] / 100, 3) : null];
            $params[] = [self::s('xl_remaining'), $tl['remaining']];
        }
        [$h2, $f2, $l2] = $x->table($ws, $row, [self::s('xl_parameter'), self::s('xl_value')], $params);
        if ($tl['use'] && isset($tl['progress']) && $tl['progress'] !== null) {
            $ws->getStyle('B' . ($l2 - 1))->getNumberFormat()->setFormatCode('0%');
        }
        $row = $l2 + 2;
        $wrows = [];
        foreach (config::COMPONENTS as $key) {
            $wrows[] = [helper::component_name($key), (int) ($cfg['w_' . $key] ?? 0)];
        }
        $row = $x->section($ws, $row, self::s('xl_weights'), 3);
        $x->table($ws, $row, [self::s('xl_indicator'), self::s('xl_weight')], $wrows);
        $x->widths($ws, 3, 44);
        $ws->getColumnDimension('A')->setWidth(48);

        // Need attention: as on the screen, medium or high risk without the dismissed ones, the urgent ones marked.
        $ws = $x->sheet(self::s('xl_sheet_priority'));
        $row = $x->heading($ws, self::s('xl_priority'), $ctxlines);
        $prio = array_filter(
            $users,
            fn($r, $uid) => $r['level'] >= calculator::LEVEL_MEDIUM && !isset($dismissed[$uid]),
            ARRAY_FILTER_USE_BOTH
        );
        uasort($prio, fn($a, $b) => ($b['level'] <=> $a['level']) ?: (($b['score'] ?? 0) <=> ($a['score'] ?? 0)));
        $urgentweeks = $tl['phase'] === 'running' && $tl['remaining'] !== null && $tl['remaining'] <= 4;
        $rows = [];
        $order = [];
        $n = 0;
        foreach ($prio as $uid => $r) {
            $u = $data['students'][$uid];
            $rec = $latest[$uid] ?? null;
            $e = $exps[$uid] ?? null;
            $urgent = $urgentweeks && $r['level'] == calculator::LEVEL_HIGH;
            $rows[] = [++$n, $u->lastname, $u->firstname, implode(', ', $usergroups[$uid] ?? []), (float) $r['score'],
                helper::level_name($r['level']),
                $urgent ? self::s('urgent') : '',
                implode('; ', helper::factors($r, 3)), $r['neverseen'] ? get_string('never') : $r['daysinactive'],
                $r['gradeavg'] !== null ? round($r['gradeavg'], 1) : null,
                    $rec ? helper::status_name($rec->status) : self::s('xl_nofollowup'),
                $rec ? self::d((int) $rec->timecreated) : null, $rec &&
                    (int) $rec->nextreview > 0 ? self::d((int) $rec->nextreview) : null,
                !empty($e['exp']) ? get_string('yes') : get_string('no'),
                !empty($e['exp']) ? (int) $e['pending'] : null, self::s('xl_open')];
            $order[] = $uid;
        }
        $res = $x->table($ws, $row, ['#', self::s('csv_lastname'), self::s('csv_firstname'), self::s('csv_groups'),
            self::s('score'), self::s('csv_level'),
            self::s('urgent'), self::s('xl_factors'), self::s('csv_daysinactive'), self::s('col_gradeavg'),
                self::s('xl_followupstatus'), self::s('xl_lastfollowup'),
            self::s('fup_nextreview'), self::s('xl_hasexp'), self::s('exp_col_pending'), self::s('xl_profile')], $rows, 1, [4 =>
                '0.0', 9 => '0.0']);
        $ws->getRowDimension($row)->setRowHeight(36);
        foreach ($order as $i => $uid) {
            $rr = $row + 1 + $i;
            $x->level_fill($ws, 'F' . $rr, (int) $users[$uid]['level']);
            $x->link($ws, 16, $rr, self::student_url($cid, (int) $uid), self::s('xl_open'));
            if (!empty($exps[$uid]['exp'])) {
                $x->link($ws, 14, $rr, self::exp_url($cid, (int) $uid), get_string('yes'));
            }
        }
        if ($rows) {
            $ws->setAutoFilter('A' . $row . ':P' . $res[2]);
        }
        $ws->freezePane('D' . ($row + 1));
        $x->widths($ws, 16, 24);
        $ws->getColumnDimension('A')->setWidth(6);
        $ws->getColumnDimension('H')->setWidth(48);

        // Levels (pie chart).
        $ws = $x->sheet(self::s('xl_sheet_levels'));
        $row = $x->heading($ws, self::s('h_levels'), $ctxlines);
        $rows = [];
        foreach ([3, 2, 1, 0] as $level) {
            $rows[] = [helper::level_name($level), $levels[$level], $total ? round($levels[$level] / $total, 4) : null];
        }
        [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_level'), self::s('students'), self::s('xl_share')], $rows, 1, [2 =>
            '0.0%']);
        $x->statrow($ws, $l + 1, self::s('xl_total'), 'SUM', [2], $f, $l, '0');
        $x->chart($ws, 'pie', self::s('h_levels'), $h, $f, $l, 1, [2], 'E' . $row, 'L' . ($row + 16), ['C8372D', 'E8A317',
            '2F8F5B', '8A94A3']);
        $x->widths($ws, 3, 30);

        // Indicators (risk factors).
        $ws = $x->sheet(self::s('xl_sheet_factors'));
        $row = $x->heading($ws, self::s('h_factors'), $ctxlines);
        $rows = [];
        foreach (config::COMPONENTS as $key) {
            $n = 0;
            $applicable = 0;
            $risks = [];
            $points = [];
            foreach ($users as $r) {
                $c = $r['components'][$key];
                if ($c['risk'] !== null) {
                    $applicable++;
                    $risks[] = 100 * $c['risk'];
                    $points[] = (float) $c['points'];
                    if ($c['risk'] >= 0.5) {
                        $n++;
                    }
                }
            }
            if ($applicable) {
                $rows[] = [helper::component_name($key), $n, $applicable, round($n / $applicable, 4), self::r(self::mean($risks)),
                    self::r(self::mean($points), 2), (int) ($cfg['w_' . $key] ?? 0)];
            }
        }
        usort($rows, fn($a, $b) => $b[3] <=> $a[3]);
        [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_indicator'), self::s('xl_atrisk'), self::s('xl_applicable'),
            self::s('xl_share'),
            self::s('xl_avgrisk'), self::s('xl_avgpoints'), self::s('xl_weight')], $rows, 1, [3 => '0%', 4 => '0.0', 5 => '0.00']);
        $ws->getRowDimension($row)->setRowHeight(36);
        $x->chart($ws, 'bar', self::s('h_factors'), $h, $f, $l, 1, [4], 'A' . ($l + 3), 'F' . ($l + 21), ['C8372D']);
        $x->chart($ws, 'column', self::s('xl_avgpoints'), $h, $f, $l, 1, [6], 'G' . ($l + 3), 'M' . ($l + 21), ['0F6A73']);
        $x->widths($ws, 7, 30);

        // Risk per group.
        if (!$groupid && count($groups) > 1) {
            $ws = $x->sheet(self::s('xl_sheet_groups'));
            $row = $x->heading($ws, self::s('h_groups'), $ctxlines);
            $rows = [];
            foreach ($groups as $g) {
                $members = array_flip(brigades::members((int) $course->id, (int) $g->id));
                $gu = array_intersect_key($users, $members);
                $gscores = array_filter(array_map(fn($r) => $r['score'], $gu), fn($v) => $v !== null);
                $by = [1 => 0, 2 => 0, 3 => 0];
                $days = [];
                $gg = [];
                foreach ($gu as $r) {
                    if (isset($by[$r['level']])) {
                        $by[$r['level']]++;
                    }
                    if (!$r['neverseen'] && $r['daysinactive'] !== null) {
                        $days[] = (float) $r['daysinactive'];
                    }
                    if ($r['gradeavg'] !== null) {
                        $gg[] = (float) $r['gradeavg'];
                    }
                }
                if ($gscores) {
                    $cnt = count($gscores);
                    $rows[] = [format_string($g->name), count($gu), self::r(self::mean($gscores)), $by[3], $by[2], $by[1],
                        round(($by[3] + $by[2]) / max(1, $cnt), 4), self::r(self::mean($days)), self::r(self::mean($gg), 1)];
                }
            }
            if ($rows) {
                [$h, $f, $l] = $x->table(
                    $ws,
                    $row,
                    [self::s('csv_groups'), self::s('students'), self::s('kpi_avg'),
                    helper::level_name(3), helper::level_name(2),
                    helper::level_name(1), self::s('xl_shareatrisk'), self::s('xl_avgdays'), self::s('xl_avggrade')],
                    $rows,
                    1,
                    [2 => '0.0', 6 => '0%', 7 => '0.0', 8 => '0.0']
                );
                $ws->getRowDimension($row)->setRowHeight(36);
                $x->statrow($ws, $l + 1, self::s('xl_total'), 'SUM', [2, 4, 5, 6], $f, $l, '0');
                $x->chart(
                    $ws,
                    'stacked',
                    self::s('h_groups'),
                    $h,
                    $f,
                    $l,
                    1,
                    [4, 5, 6],
                    'A' . ($l + 4),
                    'F' . ($l + 22),
                    ['C8372D', 'E8A317', '2F8F5B']
                );
                $x->chart($ws, 'column', self::s('kpi_avg'), $h, $f, $l, 1, [3], 'G' . ($l + 4), 'M' . ($l + 22), ['0F6A73']);
                $x->widths($ws, 9, 26);
            }
        }

        // Activity of the group: events per week (the data of the heat map) and days without access.
        $ws = $x->sheet(self::s('xl_sheet_activity'));
        $row = $x->heading($ws, self::s('heat_title'), $ctxlines);
        $now = calculator::last_moment($tl);
        $weeks = 12;
        $daycounts = helper::day_counts($cid, array_keys($users), $now - ($weeks * 7 + 7) * DAYSECS, $now);
        $offset = calculator::tz_offset($now);
        $today = (int) floor(($now + $offset) / 86400);
        $startday = $tl['use'] ? (int) floor(((int) $tl['start'] + $offset) / 86400) : 0;
        $rows = [];
        for ($w = $weeks - 1; $w >= 0; $w--) {
            $end = $today - 7 * $w;
            if ($tl['use'] && $end < $startday) {
                continue; // Weeks before the course start.
            }
            $sum = 0;
            $activedays = 0;
            for ($d = 0; $d < 7; $d++) {
                $c = $daycounts[$end - $d] ?? 0;
                $sum += $c;
                $activedays += $c > 0 ? 1 : 0;
            }
            $rows[] = [userdate($end * 86400 - $offset, get_string('strftimedateshort', 'langconfig')), $sum, $activedays,
                $total ? round($sum / $total, 1) : null];
        }
        [$h, $f, $l] = $x->table(
            $ws,
            $row,
            [self::s('xl_weekending'), self::s('xl_events'), self::s('xl_activedays'), self::s('xl_eventsperstudent')],
            $rows,
            1,
            [3 => '0.0']
        );
        if ($rows) {
            $x->chart($ws, 'column', self::s('heat_title'), $h, $f, $l, 1, [2], 'G' . $row, 'O' . ($row + 17), ['0F6A73']);
        }
        $row = max($l + 3, $row + 20);
        $row = $x->section($ws, $row, self::s('xl_inactivity'), 4);
        $edges = [[0, 2], [3, 6], [7, 13], [14, 29], [30, 9999]];
        $cnt = array_fill(0, count($edges), 0);
        foreach ($users as $r) {
            if ($r['neverseen'] || $r['daysinactive'] === null) {
                continue;
            }
            foreach ($edges as $i => [$lo, $hi]) {
                if ($r['daysinactive'] >= $lo && $r['daysinactive'] <= $hi) {
                    $cnt[$i]++;
                    break;
                }
            }
        }
        $rows = [];
        foreach ($edges as $i => [$lo, $hi]) {
            $rows[] = [$hi >= 9999 ? $lo . '+' : ($lo === $hi ? (string) $lo : $lo . '-' . $hi), $cnt[$i],
                $total ? round($cnt[$i] / $total, 4) : null];
        }
        $rows[] = [get_string('never'), $never, $total ? round($never / $total, 4) : null];
        [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_daysrange'), self::s('students'), self::s('xl_share')], $rows, 1, [2 =>
            '0.0%']);
        $x->chart($ws, 'column', self::s('xl_inactivity'), $h, $f, $l, 1, [2], 'G' . $row, 'O' . ($row + 17), ['E8A317']);
        $x->widths($ws, 4, 24);

        // Evolution (snapshots).
        $series = snapshots::series($cid, array_keys($users), 60);
        if ($series) {
            $ws = $x->sheet(self::s('xl_sheet_timeline'));
            $row = $x->heading($ws, self::s('h_timeline'), $ctxlines);
            $rows = [];
            foreach ($series as $date => $counts) {
                $rows[] = [userdate($date, get_string('strftimedatefullshort', 'langconfig')), $counts[3] ?? 0, $counts[2] ?? 0,
                    $counts[1] ?? 0];
            }
            [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_date'), helper::level_name(3), helper::level_name(2),
                helper::level_name(1)], $rows);
            $x->chart($ws, 'line', self::s('h_timeline'), $h, $f, $l, 1, [2, 3, 4], 'G' . $row, 'P' . ($row + 18), ['C8372D',
                'E8A317', '2F8F5B']);
            $x->widths($ws, 4, 22);
        }
        // The full list of students and the assessment matrix are in the Excel file of the Students screen.
        return $x;
    }

    /**
     * List of students, assessment matrix with class statistics and assignments.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @param int $groupid
     * @param array $filters The same filters as the screen: level (-1 = all), q (name), dis (only dismissed).
     * @return xlsx
     */
    public static function students(
        \stdClass $course,
        \context_course $context,
        array $cfg,
        int $groupid,
        array $filters = []
    ): xlsx {
        $cid = (int) $course->id;
        $data = calculator::get_course_result($course);
        $meta = $data['meta'];
        $groups = helper::visible_groups($course, $context);
        $groupid = views::valid_group($groupid, $groups);
        $x = new xlsx(self::s('view_students'));
        $lines = self::context_lines($course, $data);
        if ($groupid) {
            $lines[] = self::s('xl_group') . ': ' . format_string($groups[$groupid]->name);
        }
        $users = self::filter_students($course, $context, $data, $groupid, $filters, $lines);
        $usergroups = helper::user_groups($cid);

        $ws = $x->sheet(self::s('view_students'));
        $row = $x->heading($ws, self::s('view_students'), $lines);
        self::students_table($x, $ws, $row, $data, $users, $cid, $cfg);

        // Assessment matrix: percentage of the maximum grade of each student in each assessment, with class statistics.
        $ws = $x->sheet(self::s('xl_sheet_evals'));
        $row = $x->heading($ws, self::s('xl_evalmatrix'), $lines);
        $header = [self::s('csv_lastname'), self::s('csv_firstname'), self::s('csv_groups')];
        $keys = [];
        $passes = [];
        $weightspct = [];
        foreach ($meta['quizzes'] as $qid => $q) {
            $header[] = $q['name'] . ' (%)';
            $keys[] = 'q' . $qid;
            $passes[] = (float) $q['passpct'];
            $weightspct[] = round(100 * ($q['weight'] ?? 0), 2);
        }
        foreach ($meta['items'] as $iid => $it) {
            $header[] = $it['name'] . ' (%)';
            $keys[] = 'g' . $iid;
            $passes[] = (float) $it['passpct'];
            $weightspct[] = round(100 * ($it['weight'] ?? 0), 2);
        }
        $header[] = self::s('xl_evaluated');
        $header[] = self::s('xl_failed');
        $header[] = self::s('xl_weightedavg');
        $rows = [];
        foreach ($users as $uid => $r) {
            $u = $data['students'][$uid];
            $line = [$u->lastname, $u->firstname, implode(', ', $usergroups[$uid] ?? [])];
            $n = 0;
            $failed = 0;
            foreach ($keys as $key) {
                $pct = $r['items'][$key]['pct'] ?? null;
                $line[] = $pct !== null ? round($pct, 1) : null;
                if ($pct !== null) {
                    $n++;
                }
                if (($r['items'][$key]['state'] ?? '') === 'failed') {
                    $failed++;
                }
            }
            $line[] = $n;
            $line[] = $failed;
            $line[] = null;
            $rows[] = $line;
        }
        $formats = [];
        foreach ($keys as $i => $unused) {
            $formats[3 + $i] = '0.0';
        }
        $formats[3 + count($keys) + 2] = '0.0';
        $res = $x->table($ws, $row, $header, $rows, 1, $formats);
        // Row of weights (editable) above the table and weighted average by formula for each student.
        if ($keys) {
            $wrow = $row - 1;
            $x->put($ws, 1, $wrow, self::s('xl_weightrow'));
            $ws->getStyle('A' . $wrow)->getFont()->setBold(true);
            foreach ($weightspct as $i => $wv) {
                $letter = Coordinate::stringFromColumnIndex(4 + $i);
                $ws->setCellValue($letter . $wrow, $wv);
                $ws->getStyle($letter . $wrow)->getNumberFormat()->setFormatCode('0.0');
                $ws->getStyle($letter . $wrow)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF8DC');
            }
            $c1 = Coordinate::stringFromColumnIndex(4);
            $c2 = Coordinate::stringFromColumnIndex(3 + count($keys));
            $wc = Coordinate::stringFromColumnIndex(3 + count($keys) + 3);
            for ($rr = $res[1]; $rr <= $res[2]; $rr++) {
                $ws->setCellValue($wc . $rr, '=IFERROR(SUMPRODUCT($' . $c1 . '$' . $wrow . ':$' . $c2 . '$' . $wrow . ',' . $c1 .
                    $rr . ':' . $c2 . $rr . ')/SUMPRODUCT($'
                    . $c1 . '$' . $wrow . ':$' . $c2 . '$' . $wrow . ',--ISNUMBER(' . $c1 . $rr . ':' . $c2 . $rr . ')),"")');
                $ws->getStyle($wc . $rr)->getNumberFormat()->setFormatCode('0.0');
            }
            $x->traffic($ws, $wc . $res[1] . ':' . $wc . $res[2], (float) $cfg['passpercent'], 80, false);
        }
        $ws->getRowDimension($row)->setRowHeight(60);
        $ws->freezePane('D' . ($row + 1));
        if ($rows && $keys) {
            $cols = range(4, 3 + count($keys));
            $first = $res[1];
            $last = $res[2];
            $sr = $last + 1;
            $statfns = [
                [self::s('xl_average'), 'AVERAGE'],
                [self::s('xl_median'), 'MEDIAN'],
                [self::s('xl_maxscore'), 'MAX'],
                [self::s('xl_minscore'), 'MIN'],
            ];
            foreach ($statfns as $i => [$label, $fn]) {
                $x->statrow($ws, $sr + $i, $label, $fn, $cols, $first, $last);
            }
            // How many students below the minimum of each assessment.
            $x->put($ws, 1, $sr + 4, self::s('xl_passmin'));
            $x->put($ws, 1, $sr + 5, self::s('xl_belowpass'));
            $x->put($ws, 1, $sr + 6, self::s('xl_failrate'));
            foreach ($cols as $i => $col) {
                $letter = Coordinate::stringFromColumnIndex($col);
                $ws->setCellValue($letter . ($sr + 4), $passes[$i]);
                $ws->setCellValue($letter . ($sr + 5), '=COUNTIF(' . $letter . $first . ':' . $letter . $last . ',"<"&' . $letter .
                    ($sr + 4) . ')');
                $ws->setCellValue($letter . ($sr + 6), '=IFERROR(' . $letter . ($sr + 5) . '/COUNT(' . $letter . $first . ':' .
                    $letter . $last . '),"")');
                $ws->getStyle($letter . ($sr + 6))->getNumberFormat()->setFormatCode('0.0%');
                $ws->getStyle($letter . ($sr + 4))->getNumberFormat()->setFormatCode('0.0');
            }
            $lastletter = Coordinate::stringFromColumnIndex(3 + count($keys));
            $ws->getStyle('A' . ($sr + 4) . ':' . $lastletter . ($sr + 6))->getFont()->setBold(true);
            $ws->getStyle('A' . ($sr + 4) . ':' . $lastletter .
                ($sr + 6))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F4F6F8');
            // Colour according to the minimum of each assessment (most require 60).
            $minpass = min($passes);
            $x->traffic($ws, 'D' . $first . ':' . $lastletter . $last, $minpass, 80, false);
            $ws->setAutoFilter('A' . $row . ':' . Coordinate::stringFromColumnIndex(count($header)) . $last);
        }
        $x->widths($ws, count($header), 22);

        // Assignments: submission status.
        if (!empty($meta['assigns'])) {
            $ws = $x->sheet(self::s('h_assigns'));
            $row = $x->heading($ws, self::s('h_assigns'), $lines);
            $header = [self::s('csv_lastname'), self::s('csv_firstname'), self::s('csv_groups')];
            foreach ($meta['assigns'] as $ai) {
                $header[] = $ai['name'];
            }
            $rows = [];
            foreach ($users as $uid => $r) {
                $u = $data['students'][$uid];
                $line = [$u->lastname, $u->firstname, implode(', ', $usergroups[$uid] ?? [])];
                foreach ($meta['assigns'] as $aid => $ai) {
                    $line[] = self::s('assignstate_' . ($r['assignstate'][$aid] ?? 'notdue'));
                }
                $rows[] = $line;
            }
            $res = $x->table($ws, $row, $header, $rows);
            $ws->getRowDimension($row)->setRowHeight(48);
            $ws->freezePane('D' . ($row + 1));
            if ($rows) {
                $ws->setAutoFilter('A' . $row . ':' . Coordinate::stringFromColumnIndex(count($header)) . $res[2]);
                $lastletter = Coordinate::stringFromColumnIndex(count($header));
                // Summary per assignment with formulas.
                $sr = $res[2] + 2;
                $labels = ['submitted', 'graded', 'late', 'missing', 'notdue', 'notapplicable'];
                $send = $sr + count($labels) - 1;
                foreach ($labels as $i => $st) {
                    $x->put($ws, 1, $sr + $i, self::s('assignstate_' . $st));
                    foreach (array_keys(array_values($meta['assigns'])) as $j) {
                        $letter = Coordinate::stringFromColumnIndex(4 + $j);
                        $ws->setCellValue($letter . ($sr + $i), '=COUNTIF(' . $letter . $res[1] . ':' . $letter . $res[2] . ',"' .
                            self::s('assignstate_' . $st) . '")');
                    }
                }
                $ws->getStyle('A' . $sr . ':' . $lastletter . $send)->getFont()->setBold(true);
                $ws->getStyle('A' . $sr . ':' . $lastletter .
                    $send)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E9F3F4');
            }
            $x->widths($ws, count($header), 24);
        }
        return $x;
    }

    /**
     * Follow-up: summary, students in follow-up with their risk file, pending items, groups and full history.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @return xlsx
     */
    public static function followup(\stdClass $course, \context_course $context, array $cfg): xlsx {
        global $DB;
        $cid = (int) $course->id;
        $data = calculator::get_course_result($course);
        $users = views::scope($course, $context, $data, 0);
        [$latest, $exps] = self::links_data($cid);
        $counts = [];
        foreach (followups::history($cid, 0, array_keys($users)) as $rec) {
            $counts[(int) $rec->userid] = ($counts[(int) $rec->userid] ?? 0) + 1;
        }
        // Case history: follow-ups, risk files, measures and dismissed alerts.
        $history = casehistory::records($cid, array_keys($users));
        $authorids = array_unique(array_map(fn($r) => (int) $r->authorid, $history));
        $authors = $authorids ? $DB->get_records_list('user', 'id', $authorids) : [];
        $name = fn(int $uid): string => isset($authors[$uid]) ? fullname($authors[$uid]) : '';
        $usergroups = helper::user_groups($cid);
        $x = new xlsx(self::s('view_followup'));
        $lines = self::context_lines($course, $data);
        $now = time();

        // As on the screen: the dismissed ones do not count as pending cases.
        $dismissed = array_intersect_key(dismissals::active($cid), $users);
        $tracked = [];
        $pending = [];
        foreach ($users as $uid => $r) {
            if (isset($latest[$uid])) {
                $tracked[$uid] = $r;
            } else if ($r['level'] >= calculator::LEVEL_MEDIUM && !isset($dismissed[$uid])) {
                $pending[$uid] = $r;
            }
        }
        $due = views::followup($course, $context, $data, $cfg, '')['due'];
        $by = array_fill_keys(followups::STATUSES, 0);
        $days = [];
        $stale = 0;
        $trackedwithexp = 0;
        foreach ($tracked as $uid => $r) {
            $by[$latest[$uid]->status]++;
            $d = (int) floor(($now - (int) $latest[$uid]->timecreated) / DAYSECS);
            $days[] = (float) $d;
            if ($d > 14 && $r['level'] >= calculator::LEVEL_MEDIUM) {
                $stale++;
            }
            if (!empty($exps[$uid]['exp'])) {
                $trackedwithexp++;
            }
        }
        $atrisk = count(array_filter($users, fn($r) => $r['level'] >= calculator::LEVEL_MEDIUM));
        $atriskcovered = $atrisk - count($pending);

        // Resumen.
        $ws = $x->sheet(self::s('xl_sheet_summary'));
        $row = $x->heading($ws, self::s('h_followup_summary'), $lines);
        $row = $x->section($ws, $row, self::s('xl_keyfigures'), 3);
        [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_indicator'), self::s('xl_value'), self::s('xl_share')], [
            [self::s('tracked_title'), count($tracked), null],
            [self::s('xl_atrisk_n'), $atrisk, null],
            [self::s('xl_atrisk_covered'), $atriskcovered, $atrisk ? round($atriskcovered / $atrisk, 4) : null],
            [self::s('xl_atrisk_pending'), count($pending), $atrisk ? round(count($pending) / $atrisk, 4) : null],
            [self::s('xl_followup_stale'), $stale, null],
            [self::s('xl_avgdayslast'), self::r(self::mean($days)), null],
            [self::s('xl_total_records'), array_sum($counts), null],
            [self::s('tracked_hasexp'), $trackedwithexp, count($tracked) ? round($trackedwithexp / count($tracked), 4) : null],
            [self::s('tracked_noexp'), count($tracked) - $trackedwithexp,
                count($tracked) ? round((count($tracked) - $trackedwithexp) / count($tracked), 4) : null],
            [self::s('xl_overdue_items'), count(array_filter($due, fn($d) => $d['overdue'])), null],
            [self::s('kpi_dismissed'), count($dismissed), null],
        ], 1, [2 => '0.0%']);
        $ws->getStyle('B' . ($f + 5))->getNumberFormat()->setFormatCode('0.0');
        $row = $l + 2;
        $row = $x->section($ws, $row, self::s('h_followup_summary'), 3);
        $rows = [];
        foreach ($by as $status => $n) {
            $rows[] = [helper::status_name($status), $n];
        }
        $rows[] = [self::s('xl_nofollowup'), count($pending)];
        [$h, $f, $l] = $x->table($ws, $row, [self::s('fup_status'), self::s('students')], $rows);
        $x->chart($ws, 'column', self::s('h_followup_summary'), $h, $f, $l, 1, [2], 'E' . $row, 'M' . ($row + 15), ['0F6A73']);
        $x->widths($ws, 3, 36);

        // Students in follow-up, with their risk file situation.
        $ws = $x->sheet(self::s('xl_sheet_tracking'));
        $row = $x->heading($ws, self::s('xl_tracking'), $lines);
        $rows = [];
        $order = [];
        foreach ($tracked as $uid => $r) {
            $rec = $latest[$uid];
            $u = $data['students'][$uid];
            $e = $exps[$uid] ?? null;
            $rows[] = [
                $u->lastname, $u->firstname, implode(', ', $usergroups[$uid] ?? []),
                $r['score'] !== null ? (float) $r['score'] : null, helper::level_name($r['level']),
                helper::status_name($rec->status), self::dt((int) $rec->timecreated),
                    (int) floor(($now - (int) $rec->timecreated) / DAYSECS),
                (int) $rec->nextreview > 0 ? self::d((int) $rec->nextreview) : null,
                $name((int) $rec->authorid), (string) $rec->note, $counts[$uid] ?? 0,
                implode('; ', helper::factors($r, 3)),
                !empty($e['exp']) ? self::s('tracked_hasexp') : self::s('tracked_noexp'),
                    !empty($e['exp']) ? (string) $e['exp']->number : null,
                !empty($e['exp']) ? (int) $e['measures'] : null, !empty($e['exp']) ? (int) $e['pending'] : null,
                self::s('xl_open'),
            ];
            $order[] = $uid;
        }
        $res = $x->table($ws, $row, [self::s('csv_lastname'), self::s('csv_firstname'), self::s('csv_groups'), self::s('score'),
            self::s('csv_level'),
            self::s('fup_status'), self::s('xl_lastfollowup'), self::s('xl_dayssince'), self::s('fup_nextreview'),
                self::s('xl_author'), self::s('fup_note'),
            self::s('xl_numfollowups'), self::s('xl_factors'), self::s('tracked_expediente'), self::s('exp_f_number'),
                self::s('exp_col_measures'),
            self::s('exp_col_pending'), self::s('xl_profile')], $rows, 1, [3 => '0.0']);
        $ws->getRowDimension($row)->setRowHeight(36);
        foreach ($order as $i => $uid) {
            $rr = $row + 1 + $i;
            $x->level_fill($ws, 'E' . $rr, (int) $tracked[$uid]['level']);
            $x->link($ws, 18, $rr, self::student_url($cid, (int) $uid), self::s('xl_open'));
            if (!empty($exps[$uid]['exp'])) {
                $x->link($ws, 14, $rr, self::exp_url($cid, (int) $uid), self::s('tracked_hasexp'));
            }
        }
        if ($rows) {
            $x->traffic($ws, 'H' . ($row + 1) . ':H' . $res[2], 7, 14, true);
            $ws->getStyle('K' . ($row + 1) . ':K' .
                $res[2])->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $ws->setAutoFilter('A' . $row . ':R' . $res[2]);
        }
        $ws->freezePane('D' . ($row + 1));
        $x->widths($ws, 18, 28);
        $ws->getColumnDimension('K')->setWidth(48);

        // Pending reviews and measures (the same panel as the screen).
        $ws = $x->sheet(self::s('xl_sheet_due'));
        $row = $x->heading($ws, self::s('due_title'), $lines);
        $rows = array_map(fn($d) => [$d['date'], $d['overdue'] ? self::s('review_overdue') : '', $d['name'], $d['what'],
            $d['detail']], $due);
        $res = $x->table($ws, $row, [self::s('col_date'), self::s('xl_status'), self::s('student'), self::s('due_what'),
            self::s('xl_detail')], $rows);
        foreach ($due as $i => $d) {
            if ($d['overdue']) {
                $x->level_fill($ws, 'B' . ($row + 1 + $i), 3);
            }
        }
        if ($rows) {
            $ws->setAutoFilter('A' . $row . ':E' . $res[2]);
        }
        $x->widths($ws, 5, 26);
        $ws->getColumnDimension('E')->setWidth(60);

        // Cases pending follow-up (medium or high risk without any record).
        $ws = $x->sheet(self::s('xl_sheet_pending'));
        $row = $x->heading($ws, self::s('xl_pending_title'), $lines);
        uasort($pending, fn($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));
        $rows = [];
        $order = [];
        foreach ($pending as $uid => $r) {
            $u = $data['students'][$uid];
            $e = $exps[$uid] ?? null;
            $rows[] = [$u->lastname, $u->firstname, implode(', ', $usergroups[$uid] ?? []), (float) $r['score'],
                helper::level_name($r['level']),
                implode('; ', helper::factors($r, 3)), $r['neverseen'] ? get_string('never') : $r['daysinactive'],
                !empty($e['exp']) ? self::s('tracked_hasexp') : self::s('tracked_noexp'), self::s('xl_open')];
            $order[] = $uid;
        }
        $res = $x->table(
            $ws,
            $row,
            [self::s('csv_lastname'), self::s('csv_firstname'), self::s('csv_groups'), self::s('score'),
            self::s('csv_level'),
            self::s('xl_factors'), self::s('csv_daysinactive'), self::s('tracked_expediente'), self::s('xl_profile')],
            $rows,
            1,
            [3 => '0.0']
        );
        foreach ($order as $i => $uid) {
            $rr = $row + 1 + $i;
            $x->level_fill($ws, 'E' . $rr, (int) $pending[$uid]['level']);
            $x->link($ws, 9, $rr, self::student_url($cid, (int) $uid), self::s('xl_open'));
        }
        $ws->freezePane('C' . ($row + 1));
        $x->widths($ws, 9, 26);
        $ws->getColumnDimension('F')->setWidth(48);

        // Per group: status of the last follow-up.
        $groups = helper::visible_groups($course, $context);
        if (count($groups) > 1) {
            $ws = $x->sheet(self::s('xl_sheet_groups'));
            $row = $x->heading($ws, self::s('xl_followup_groups'), $lines);
            $rows = [];
            foreach ($groups as $g) {
                $members = array_flip(brigades::members((int) $course->id, (int) $g->id));
                $line = [format_string($g->name)];
                $gby = array_fill_keys(followups::STATUSES, 0);
                foreach (array_intersect_key($tracked, $members) as $uid => $r) {
                    $gby[$latest[$uid]->status]++;
                }
                foreach ($gby as $n) {
                    $line[] = $n;
                }
                $line[] = count(array_intersect_key($pending, $members));
                $rows[] = $line;
            }
            $head = [self::s('csv_groups')];
            foreach (followups::STATUSES as $status) {
                $head[] = helper::status_name($status);
            }
            $head[] = self::s('xl_nofollowup');
            [$h, $f, $l] = $x->table($ws, $row, $head, $rows);
            $ws->getRowDimension($row)->setRowHeight(36);
            $x->statrow($ws, $l + 1, self::s('xl_total'), 'SUM', range(2, count($head)), $f, $l, '0');
            $x->chart($ws, 'stacked', self::s('xl_followup_groups'), $h, $f, $l, 1, range(2, count($head)), 'A' . ($l + 4), 'H' .
                ($l + 22));
            $x->widths($ws, count($head), 22);
        }

        // Historial completo.
        $ws = $x->sheet(self::s('h_history_all'));
        $row = $x->heading($ws, self::s('h_history_all'), $lines);
        $rows = [];
        foreach ($history as $rec) {
            $u = $data['students'][$rec->userid] ?? null;
            $rows[] = [self::dt((int) $rec->timecreated), $u ? $u->lastname : '', $u ? $u->firstname : '', $u ? implode(
                ', ',
                $usergroups[$u->id] ?? []
            ) : '',
                $rec->label, (string) $rec->note, $name((int) $rec->authorid),
                    $rec->score !== null ? (float) $rec->score : null,
                $rec->level !== null ? helper::level_name((int) $rec->level) : '', $rec->messagesent ? get_string('yes') : '',
                (int) $rec->nextreview > 0 ? self::d((int) $rec->nextreview) : ''];
        }
        $res = $x->table($ws, $row, [self::s('xl_date'), self::s('csv_lastname'), self::s('csv_firstname'), self::s('csv_groups'),
            self::s('fup_status'),
            self::s('fup_note'), self::s('xl_author'), self::s('score'), self::s('csv_level'), self::s('xl_messagesent'),
                self::s('fup_nextreview')], $rows, 1, [7 => '0.0']);
        $ws->getStyle('F' . ($row + 1) . ':F' . max(
            $row + 1,
            $res[2]
        ))->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        if ($rows) {
            $ws->setAutoFilter('A' . $row . ':K' . $res[2]);
        }
        $ws->freezePane('A' . ($row + 1));
        $x->widths($ws, 11, 30);
        $ws->getColumnDimension('F')->setWidth(55);
        return $x;
    }

    /**
     * Validation: parameters, confusion matrix, metrics, ROC curve, thresholds, distribution and data per student.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @param array $params item, cutoff, threshold
     * @return xlsx
     */
    public static function validation(\stdClass $course, \context_course $context, array $cfg, array $params): xlsx {
        $ctx = views::validation($course, $context, $cfg, $params);
        if (empty($ctx['computed'])) {
            throw new \moodle_exception('invalidparameter');
        }
        $xl = $ctx['xl'];
        $c = $xl['confusion'];
        $x = new xlsx(self::s('view_validation'));
        $lines = self::context_lines($course);

        $ws = $x->sheet(self::s('xl_sheet_summary'));
        $row = $x->heading($ws, self::s('view_validation'), $lines);
        [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_parameter'), self::s('xl_value')], [
            [self::s('val_item'), $xl['itemlabel']],
            [self::s('val_cutoff'), userdate($xl['cutoffts'], get_string('strftimedaydate', 'langconfig'))],
            [self::s('val_threshold'), (float) $xl['threshold']],
            [self::s('xl_failrule'), $ctx['failrule']],
            [self::s('xl_n'), (int) $ctx['n']],
            [self::s('val_failed'), (int) $ctx['nfail']],
            [self::s('val_passed'), (int) $ctx['npass']],
            [self::s('xl_prevalence'), (float) $ctx['prevalence'] / 100],
            ['AUC', (float) $ctx['auc']],
            ['AUC IC 95%', $ctx['auc_lo'] . ' - ' . $ctx['auc_hi']],
            [self::s('xl_besthreshold'), (float) $ctx['besthreshold']],
            [self::s('xl_bestsens'), (float) $ctx['bestsens'] / 100],
            [self::s('xl_bestspec'), (float) $ctx['bestspec'] / 100],
            [self::s('val_excludejust'), !empty($ctx['excludejust']) ? get_string('yes') : get_string('no')],
            [self::s('xl_justified'), (int) ($ctx['njustified'] ?? 0)],
            [self::s('xl_falsealarms'), !empty($ctx['hasfa']) ? $ctx['fatext'] : '-'],
        ]);
        $ws->getStyle('B' . ($f + 7))->getNumberFormat()->setFormatCode('0.0%');
        $ws->getStyle('B' . ($f + 11) . ':B' . ($f + 12))->getNumberFormat()->setFormatCode('0.0%');
        $ws->getStyle('B' . $f . ':B' . $l)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);
        $x->widths($ws, 2, 60);
        $textrow = $l + 2;
        $x->put($ws, 1, $textrow, self::s('h_val_text'));
        $ws->getStyle('A' . $textrow)->getFont()->setBold(true);
        $x->paragraph($ws, $textrow + 1, (string) $xl['text'], 2, 140);
        // Weights of the model used in the analysis.
        $wrows = [];
        foreach (config::COMPONENTS as $key) {
            $wrows[] = [helper::component_name($key), (int) ($cfg['w_' . $key] ?? 0)];
        }
        $x->put($ws, 1, $textrow + 3, self::s('xl_weights'));
        $ws->getStyle('A' . ($textrow + 3))->getFont()->setBold(true);
        $x->table($ws, $textrow + 4, [self::s('xl_indicator'), self::s('xl_weight')], $wrows);

        // Confusion matrix and metrics.
        $ws = $x->sheet(self::s('xl_sheet_metrics'));
        $row = $x->heading($ws, self::s('h_val_confusion'), $lines);
        [$h, $f, $l] = $x->table($ws, $row, ['', self::s('val_failed'), self::s('val_passed'), self::s('xl_total')], [
            [self::s('val_cm_alert'), (int) $c['tp'], (int) $c['fp'], null],
            [self::s('val_cm_noalert'), (int) $c['fn'], (int) $c['tn'], null],
            [self::s('xl_total'), null, null, null],
        ]);
        foreach ([$f, $f + 1, $f + 2] as $rr) {
            $ws->setCellValue('D' . $rr, '=SUM(B' . $rr . ':C' . $rr . ')');
        }
        $ws->setCellValue('B' . ($f + 2), '=SUM(B' . $f . ':B' . ($f + 1) . ')');
        $ws->setCellValue('C' . ($f + 2), '=SUM(C' . $f . ':C' . ($f + 1) . ')');
        $ws->getStyle('B' . $f . ':B' . $f)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CDEBD8');
        $ws->getStyle('C' . ($f + 1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CDEBD8');
        $ws->getStyle('C' . $f)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F6C9C4');
        $ws->getStyle('B' . ($f + 1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F6C9C4');
        // Metrics calculated with formulas from the matrix (they can be checked and modified).
        $m = $f + 5;
        $x->put($ws, 1, $m - 1, self::s('xl_metrics_formulas'));
        $ws->getStyle('A' . ($m - 1))->getFont()->setBold(true);
        $tp = 'B' . $f;
        $fp = 'C' . $f;
        $fn = 'B' . ($f + 1);
        $tn = 'C' . ($f + 1);
        $formulas = [
            [self::s('xl_sens'), '=IFERROR(' . $tp . '/(' . $tp . '+' . $fn . '),"")'],
            [self::s('xl_spec'), '=IFERROR(' . $tn . '/(' . $tn . '+' . $fp . '),"")'],
            [self::s('xl_ppv'), '=IFERROR(' . $tp . '/(' . $tp . '+' . $fp . '),"")'],
            [self::s('xl_npv'), '=IFERROR(' . $tn . '/(' . $tn . '+' . $fn . '),"")'],
            [self::s('xl_accuracy'), '=IFERROR((' . $tp . '+' . $tn . ')/SUM(' . $tp . ':' . $tn . '),"")'],
            [self::s('xl_lrpos'), '=IFERROR((' . $tp . '/(' . $tp . '+' . $fn . '))/(1-' . $tn . '/(' . $tn . '+' . $fp . ')),"")'],
            [self::s('xl_lrneg'), '=IFERROR((1-' . $tp . '/(' . $tp . '+' . $fn . '))/(' . $tn . '/(' . $tn . '+' . $fp . ')),"")'],
        ];
        $x->table($ws, $m, [self::s('xl_metric'), self::s('xl_value')], array_map(fn($r) => [$r[0], null], $formulas));
        foreach ($formulas as $i => [$label, $formula]) {
            $ws->setCellValue('B' . ($m + 1 + $i), $formula);
            $ws->getStyle('B' . ($m + 1 + $i))->getNumberFormat()->setFormatCode($i < 5 ? '0.0%' : '0.00');
        }
        $row = $m + count($formulas) + 3;
        $x->put($ws, 1, $row - 1, self::s('xl_metrics_ci'));
        $ws->getStyle('A' . ($row - 1))->getFont()->setBold(true);
        $rows = [];
        foreach ($xl['rows'] as $r) {
            $rows[] = [$r['name'], $r['value'], $r['ci'], $r['hint']];
        }
        $x->table($ws, $row, [self::s('xl_metric'), self::s('xl_value'), 'IC 95%', self::s('xl_meaning')], $rows);
        $x->widths($ws, 4, 48);

        // ROC and cut-off points.
        $ws = $x->sheet('ROC');
        $row = $x->heading($ws, self::s('val_roc'), $lines);
        $rows = [];
        foreach ($xl['roc']['points'] as $p) {
            $rows[] = [round($p['fpr'], 4), round($p['tpr'], 4), $p['threshold'] !== null ? round($p['threshold'], 2) : null, null,
                null];
        }
        [$h, $f, $l] = $x->table($ws, $row, [self::s('val_roc_x'), self::s('val_roc_y'), self::s('xl_cutscore'),
            self::s('xl_spec'), self::s('xl_youden')], $rows);
        for ($rr = $f; $rr <= $l; $rr++) {
            $ws->setCellValue('D' . $rr, '=1-A' . $rr);
            $ws->setCellValue('E' . $rr, '=B' . $rr . '+D' . $rr . '-1');
            $ws->getStyle('D' . $rr . ':E' . $rr)->getNumberFormat()->setFormatCode('0.000');
        }
        $x->chart($ws, 'scatter', 'ROC (AUC ' . $ctx['auc'] . ')', $h, $f, $l, 1, [2], 'G' . $row, 'O' . ($row + 20), ['C8372D']);
        $x->chart($ws, 'line', self::s('xl_sens') . ' / ' . self::s('xl_spec'), $h, $f, $l, 3, [2, 4], 'G' . ($row + 22), 'O' .
            ($row + 42), ['C8372D', '2F8F5B']);
        $x->widths($ws, 5, 22);

        // Distribution.
        $ws = $x->sheet(self::s('xl_sheet_dist'));
        $row = $x->heading($ws, self::s('h_val_dist'), $lines);
        $rows = [];
        foreach ($xl['dist']['labels'] as $i => $label) {
            $rows[] = [$label, (int) $xl['dist']['pass'][$i], (int) $xl['dist']['fail'][$i]];
        }
        [$h, $f, $l] = $x->table($ws, $row, [self::s('score'), self::s('val_passed'), self::s('val_failed')], $rows);
        $x->statrow($ws, $l + 1, self::s('xl_total'), 'SUM', [2, 3], $f, $l, '0');
        $x->chart($ws, 'stacked', self::s('h_val_dist'), $h, $f, $l, 1, [2, 3], 'E' . $row, 'M' . ($row + 18), ['2F8F5B',
            'C8372D']);
        $x->widths($ws, 3, 22);

        // Data per student (only identifier, for external analyses).
        $ws = $x->sheet(self::s('view_students'));
        $row = $x->heading($ws, self::s('view_students'), $lines);
        $rows = [];
        $falsealarms = dismissals::false_alarms((int) $course->id);
        foreach ($xl['scores'] as $uid => $score) {
            $rows[] = [(int) $uid, (float) $score, $score >= $xl['threshold'] ? 1 : 0, round($xl['pct'][$uid] ?? 0, 1),
                !empty($xl['fail'][$uid]) ? 1 : 0,
                isset($falsealarms[$uid]) ? 1 : 0];
        }
        $res = $x->table($ws, $row, [self::s('csv_userid'), self::s('score'), self::s('csv_alert'), self::s('csv_grade'),
            self::s('csv_failed'),
            self::s('dis_reason_falsealarm')], $rows, 1, [1 => '0.0', 3 => '0.0']);
        if ($rows) {
            $ws->setAutoFilter('A' . $row . ':F' . $res[2]);
        }
        $ws->freezePane('A' . ($row + 1));
        $x->widths($ws, 6, 22);
        return $x;
    }

    /**
     * Sheets of the question analysis of the Excel file of an item: measures of each question and grades per question.
     *
     * @param xlsx $x
     * @param array $ctx Context of views::item().
     */
    private static function item_questions(xlsx $x, array $ctx): void {
        $qa = $ctx['qa'] ?? [];
        if (empty($qa['computed'])) {
            return;
        }
        $data = $qa['xl']['data'];
        $res = $qa['xl']['res'];
        $st = $res['stats'];
        $grades = $data['scale'] === qexam::GRADES;

        $ws = $x->sheet(self::s('qa_sheet'));
        $extra = array_values(array_filter([$qa['alphanote'] ?? '', $qa['research'] ?? '']));
        $notes = array_merge([$qa['analyzed']], array_column($qa['notes'], 'text'), $qa['warn'] ? [$qa['warn']] : [], $extra);
        $row = $x->heading($ws, $ctx['itemname'] . ' — ' . self::s('h_qa'), $notes);
        $row = $x->section($ws, $row, self::s('h_qa_kpis'), 10);
        $kpis = array_map(fn($k) => [$k['label'], (string) $k['value'], (string) ($k['note'] ?? '')], $qa['kpis']);
        [, , $l] = $x->table($ws, $row, [self::s('xl_indicator'), self::s('xl_value'), ''], $kpis);
        $row = $l + 2;

        $row = $x->section($ws, $row, self::s('h_qa_questions'), 14);
        $head = [self::s('qa_col_question'), self::s('qa_col_text')];
        if ($grades) {
            $head = array_merge($head, ['5', '4', '3', '2']);
        }
        $head = array_merge($head, [self::s('qa_col_pass'), self::s('qa_col_mean'), self::s('qa_col_p'), '',
            self::s('qa_col_d'), '', self::s('qa_col_r'), self::s('qa_col_var'), self::s('qa_col_alphadel'),
            self::s('qa_col_decision')]);
        $bank = !empty($data['bank']);
        if ($bank) {
            $head[] = self::s('qa_col_answered');
        }
        $rows = [];
        // In the order of the screen (with a bank, first those to review).
        foreach ($qa['questions'] as $shown) {
            $q = $shown['num'];
            $m = $st['questions'][$q];
            $line = [$shown['label'], trim($shown['qname'] . ' — ' . $shown['name'], ' —')];
            if ($grades) {
                foreach ([5, 4, 3, 2] as $g) {
                    $line[] = (int) ($m['counts'][(string) $g] ?? 0);
                }
            }
            $rows[] = array_merge($line, [
                round($m['passrate'], 4),
                round($m['mean'], 2),
                $m['p'] === null ? null : round($m['p'], 2),
                // The labels, as on screen (without the D one in a short exam).
                $shown['plabel'],
                $m['d'] === null ? null : round($m['d'], 2),
                $shown['dlabel'],
                $m['r'] === null ? null : round($m['r'], 2),
                round($m['var'], 2),
                $m['alphadel'] === null ? null : round($m['alphadel'], 2),
                // The same text as on screen.
                $shown['decshort'] . ': ' . $shown['decision'],
            ], $bank ? [(int) $m['n']] : []);
        }
        $pass = $grades ? 6 : 2;
        $formats = [$pass => '0%', $pass + 1 => '0.00', $pass + 2 => '0.00', $pass + 4 => '0.00', $pass + 6 => '0.00',
            $pass + 7 => '0.00', $pass + 8 => '0.00'];
        if ($bank) {
            // Without the "α without it" column (there is no alpha with different questions per student).
            array_splice($head, $pass + 8, 1);
            foreach ($rows as $i => $line) {
                array_splice($rows[$i], $pass + 8, 1);
            }
            unset($formats[$pass + 8]);
        }
        [, , $l] = $x->table($ws, $row, $head, $rows, 1, $formats);
        $ws->getRowDimension($row)->setRowHeight(32);
        $row = $l + 2;
        if ($qa['hasmatrix']) {
            $row = $x->section($ws, $row, self::s('h_qa_matrix'), 14);
            $mrows = array_map(fn($m) => array_merge(
                [$m['name'] . ' (' . $m['n'] . ')'],
                array_map(fn($c) => $c['pct'] / 100, $m['cells'])
            ), $qa['matrix']);
            $formats = [];
            foreach (array_keys($data['max']) as $i => $unused) {
                $formats[$i + 1] = '0%';
            }
            [, , $l] = $x->table(
                $ws,
                $row,
                array_merge([self::s('item_brigade')], array_column($qa['matrixheads'], 'label')),
                $mrows,
                1,
                $formats
            );
            $row = $l + 2;
        }
        $help = strip_tags(str_replace('</p>', ' ', self::s('h_qa_questions_help')));
        $x->paragraph($ws, $row, $help, 14);
        $x->widths($ws, 16, 40);

        // Grades per question of each student (not with a bank: each one answered different questions).
        if ($bank) {
            return;
        }
        $ws = $x->sheet(self::s('qa_sheet_scores'));
        $row = $x->heading($ws, $ctx['itemname'] . ' — ' . self::s('qa_sheet_scores'), [$qa['analyzed']]);
        $scores = $data['source'] === 'manual' ? qexam::scores((int) $data['exam']->id) : $data['rows'];
        $head = [self::s('student'), self::s('item_brigade')];
        foreach (array_keys($data['max']) as $q) {
            $head[] = self::s('qa_q', $q);
        }
        $head[] = $grades ? self::s('qa_col_bytable') : self::s('qs_col_sum');
        $head[] = self::s('qa_col_book');
        $rows = [];
        foreach ($ctx['xl']['analysis']['list'] as $uid => $e) {
            if (empty($scores[$uid])) {
                continue;
            }
            $line = [fullname($e['user']), $e['groups']];
            foreach (array_keys($data['max']) as $q) {
                $line[] = $scores[$uid][$q] ?? null;
            }
            if ($grades) {
                $t = $res['table'][$uid] ?? null;
                $line[] = $t ? ($t['intable'] ? implode(' / ', $t['grades']) . ($t['collective'] ? ' *' : '')
                    : self::s('qs_outside')) : '';
            } else {
                $line[] = isset($data['rows'][$uid]) ? array_sum($data['rows'][$uid]) : null;
            }
            $line[] = $grades ? $e['cat'] : ($e['value'] === null ? null : round($e['value'], 2));
            $rows[] = $line;
        }
        usort($rows, fn($a, $b) => strcmp((string) $a[1], (string) $b[1]) ?: strcmp($a[0], $b[0]));
        $x->table($ws, $row, $head, $rows);
        $x->widths($ws, count($head), 34);
    }

    /**
     * Rows per group of the item analysis with one column per band and the indices.
     *
     * @param array $a From itemanalysis::analyze().
     * @return array [names of the bands, rows (with the total), names of the indices]
     */
    private static function item_band_rows(array $a): array {
        $plain = $a['mode'] === itemanalysis::MODE_GRADES && $a['options'] === null;
        $names = [];
        foreach ($a['labels'] as $key => $label) {
            $names[] = $plain ? self::s('item_grade_n', $key) : $label;
        }
        $rates = ['promo_enrolled', 'promo_present'];
        if ($a['quality']) {
            $rates[] = 'quality';
        }
        $rows = [];
        foreach (array_merge($a['rows'], [$a['total']]) as $line) {
            $rows[] = array_merge([$line['name']], array_values($line['counts']), array_map(fn($k) => $line[$k], $rates));
        }
        return [$names, $rows, array_map(fn($k) => self::s('item_' . $k), $rates)];
    }

    /**
     * Results sheet of the item analysis without the 2 to 5 scale: enrolment, those who sat it, one column per band
     * (letter or option of the scale) and pass indices.
     *
     * @param xlsx $x
     * @param array $a From itemanalysis::analyze().
     * @param array $ctx Context of views::item().
     * @param string[] $lines Header lines.
     */
    private static function item_bands_sheet(xlsx $x, array $a, array $ctx, array $lines): void {
        $ws = $x->sheet(self::s('xl_sheet_results'));
        $row = $x->heading($ws, $ctx['itemname'], array_slice($lines, 1));
        [$names, $rows, $ratenames] = self::item_band_rows($a);
        $head = array_merge([self::s('item_brigade'), self::s('item_enrolled'), self::s('item_present')], $names, $ratenames);
        $total = $a['total'];
        $lines2 = [];
        foreach (array_merge($a['rows'], [$total]) as $i => $line) {
            $lines2[] = array_merge([$line['name'], (int) $line['enrolled'], (int) $line['present']], array_slice($rows[$i], 1));
        }
        $formats = [];
        foreach (range(1, count($ratenames)) as $i) {
            $formats[2 + count($names) + $i] = '0.00';
        }
        [$h, $f, $l] = $x->table($ws, $row, $head, $lines2, 1, $formats);
        $ws->getStyle('A' . $l . ':' . Coordinate::stringFromColumnIndex(count($head)) . $l)->getFont()->setBold(true);
        $nr = $x->paragraph($ws, $l + 2, $ctx['rule'], 10);
        foreach (['item_f_promo_enrolled', 'item_f_promo_present'] as $key) {
            $nr = $x->paragraph($ws, $nr, self::s($key), 10);
        }
        $x->widths($ws, count($head), 14);
        $ws->getColumnDimension('A')->setWidth(24);
    }

    /**
     * Analysis of an item: table per group (faculty model), panel with figures, highlights and charts, statistics,
     * questions and students.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @param int $itemid
     * @return xlsx
     */
    public static function item(\stdClass $course, \context_course $context, array $cfg, int $itemid): xlsx {
        $data = calculator::get_course_result($course);
        $ctx = views::item($course, $context, $data, $cfg, $itemid);
        if (empty($ctx['computed'])) {
            throw new \moodle_exception('invalidparameter');
        }
        $a = $ctx['xl']['analysis'];
        $x = new xlsx(self::s('view_item'));
        $lines = [$ctx['itemname'], $ctx['rule'], self::s('xl_generated', self::dt(time()))];

        if ($a['mode'] === itemanalysis::MODE_GRADES) {
            // Sheet 1: the faculty table model (header in the first row).
            $ws = $x->sheet(self::s('xl_sheet_results'));
            $head = [1 => self::s('item_brigade'), 2 => self::s('item_enrolled'), 3 => self::s('item_present'), 4 =>
                self::s('item_grades'),
                8 => self::s('item_promo_enrolled'), 9 => self::s('item_promo_present'), 10 => self::s('item_quality')];
            foreach ($head as $col => $text) {
                $x->put($ws, $col, 1, $text);
            }
            foreach ([5, 4, 3, 2] as $i => $grade) {
                $x->put($ws, 4 + $i, 2, $grade);
            }
            foreach (['A', 'B', 'C', 'H', 'I', 'J'] as $letter) {
                $ws->mergeCells($letter . '1:' . $letter . '2');
            }
            $ws->mergeCells('D1:G1');
            $ws->getStyle('A1:J2')->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F6A73']],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
            ]);
            $r = 2;
            foreach ($a['rows'] as $line) {
                $r++;
                $x->put($ws, 1, $r, $line['name']);
                foreach (['enrolled' => 2, 'present' => 3, 'c5' => 4, 'c4' => 5, 'c3' => 6, 'c2' => 7] as $key => $col) {
                    $x->put($ws, $col, $r, (int) $line[$key]);
                }
            }
            $first = 3;
            $last = $r;
            $r++;
            $x->put($ws, 1, $r, self::s('item_total'));
            foreach (range(2, 7) as $col) {
                $letter = Coordinate::stringFromColumnIndex($col);
                $ws->setCellValue($letter . $r, '=SUM(' . $letter . $first . ':' . $letter . $last . ')');
            }
            for ($i = $first; $i <= $r; $i++) {
                $ws->setCellValue('H' . $i, '=IF(B' . $i . '>0,ROUND((D' . $i . '+E' . $i . '+F' . $i . ')/B' . $i . '*100,2),"")');
                $ws->setCellValue('I' . $i, '=IF(C' . $i . '>0,ROUND((D' . $i . '+E' . $i . '+F' . $i . ')/C' . $i . '*100,2),"")');
                $ws->setCellValue('J' . $i, '=IF(C' . $i . '>0,ROUND((D' . $i . '+E' . $i . ')/C' . $i . '*100,2),"")');
            }
            $ws->getStyle('H' . $first . ':J' . $r)->getNumberFormat()->setFormatCode('0.00');
            $ws->getStyle('A' . $first . ':J' . $r)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $ws->getStyle('A' . $r . ':J' . $r)->getFont()->setBold(true);
            $ws->getStyle('A' . $r . ':J' . $r)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E9F3F4');
            $ws->getStyle('B' . $first . ':J' . $r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $ws->getStyle('A1:J2')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $x->traffic($ws, 'J' . $first . ':J' . $r, 50, 70, false);
            $nr = $r + 2;
            $nr = $x->paragraph($ws, $nr, $ctx['itemname'], 10, 0, true);
            $nr = $x->paragraph($ws, $nr, $ctx['rule'], 10);
            $nr++;
            foreach (['item_f_promo_enrolled', 'item_f_promo_present', 'item_f_quality'] as $key) {
                $nr = $x->paragraph($ws, $nr, self::s($key), 10);
            }
            // Chart next to the table: grades per group.
            $ws->getColumnDimension('A')->setWidth(24);
            foreach (['B', 'C', 'D', 'E', 'F', 'G'] as $letter) {
                $ws->getColumnDimension($letter)->setWidth(12);
            }
            foreach (['H', 'I', 'J'] as $letter) {
                $ws->getColumnDimension($letter)->setWidth(18);
            }
            $ws->getRowDimension(1)->setRowHeight(24);
        } else {
            self::item_bands_sheet($x, $a, $ctx, $lines);
        }

        // Panel: key figures, highlights and charts.
        $ws = $x->sheet(self::s('xl_sheet_panel'));
        $row = $x->heading($ws, $ctx['itemname'], array_slice($lines, 1));
        $row = $x->section($ws, $row, self::s('h_item_kpis'), 10);
        $rows = array_map(fn($k) => [$k['label'], (string) $k['value']], $ctx['kpis']);
        [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_indicator'), self::s('xl_value')], $rows);
        $ws->getStyle('B' . $f . ':B' . $l)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $row = $l + 2;
        if ($ctx['highlights']) {
            $row = $x->section($ws, $row, self::s('h_item_highlights'), 10);
            foreach ($ctx['highlights'] as $hl) {
                $row = $x->paragraph($ws, $row, '• ' . $hl['text'], 10);
            }
            $row++;
        }
        $row = $x->section($ws, $row, self::s('xl_bybrigade'), 10);
        [$names, $rows, $ratenames] = self::item_band_rows($a);
        $nb = count($names);
        $formats = [];
        foreach (range(1, count($ratenames)) as $i) {
            $formats[$nb + $i] = '0.00';
        }
        [$h, $f, $l] = $x->table($ws, $row, array_merge([self::s('item_brigade')], $names, $ratenames), $rows, 1, $formats);
        $ws->getRowDimension($row)->setRowHeight(36);
        // The charts compare groups: the total row is excluded.
        $lc = $l - 1;
        $bandcolors = array_values(array_map(fn($c) => strtoupper(ltrim($c, '#')), $ctx['xl']['catcolors']));
        $x->chart($ws, 'stacked', self::s('h_item_chart_cats'), $h, $f, max($f, $lc), 1, range(2, 1 + $nb), 'A' . ($l + 2), 'D' .
            ($l + 20), $bandcolors);
        $x->chart(
            $ws,
            'column',
            self::s('h_item_chart_rates'),
            $h,
            $f,
            $l,
            1,
            range(2 + $nb, 1 + $nb + count($ratenames)),
            'E' . ($l + 2),
            'J' . ($l + 20),
            array_slice(['5B7FA6', '2F8F5B', '14633F'], 0, count($ratenames))
        );
        $histrow = $l + 23;
        $hist = [];
        $totalpresent = max(1, array_sum($a['bins']));
        foreach ($a['bins'] as $b => $n) {
            $hist[] = [($b * 10) . '-' . ($b * 10 + 10) . '%', $n, round($n / $totalpresent, 4)];
        }
        [$h2, $f2, $l2] = $x->table($ws, $histrow, [self::s('xl_range'), self::s('students'), self::s('xl_share')], $hist, 1, [2 =>
            '0.0%']);
        $x->chart(
            $ws,
            'column',
            self::s('h_item_chart_hist'),
            $h2,
            $f2,
            $l2,
            1,
            [2],
            'E' . $histrow,
            'J' . ($histrow + 16),
            ['0F6A73']
        );
        $x->widths($ws, 10, 22);
        $ws->getColumnDimension('A')->setWidth(34);

        // Statistics per group (from the individual results).
        $groups = helper::visible_groups($course, $context);
        $ws = $x->sheet(self::s('xl_sheet_stats'));
        $row = $x->heading($ws, self::s('xl_brigadestats'), $lines);
        $passpct = (float) $a['passpct'];
        $bucket = function (array $pcts) use ($passpct): array {
            $failed = count(array_filter($pcts, fn($p) => $p < $passpct - 1e-6));
            return [count($pcts), self::r(self::mean($pcts)), self::r(self::median($pcts)), self::r(self::sd($pcts)),
                $pcts ? self::r(min($pcts)) : null, $pcts ? self::r(max($pcts)) : null, $failed,
                    $pcts ? round($failed / count($pcts), 4) : null];
        };
        $rows = [];
        foreach ($groups as $g) {
            $members = array_flip(brigades::members((int) $course->id, (int) $g->id));
            $pcts = [];
            foreach (array_intersect_key($a['list'], $members) as $e) {
                if ($e['pct'] !== null) {
                    $pcts[] = (float) $e['pct'];
                }
            }
            $rows[] = array_merge([format_string($g->name)], $bucket($pcts));
        }
        $all = [];
        foreach ($a['list'] as $e) {
            if ($e['pct'] !== null) {
                $all[] = (float) $e['pct'];
            }
        }
        $rows[] = array_merge([self::s('item_total')], $bucket($all));
        [$h, $f, $l] = $x->table(
            $ws,
            $row,
            [self::s('item_brigade'), self::s('item_present'), self::s('xl_avgpct'), self::s('xl_median'), self::s('xl_sdscore'),
            self::s('xl_minscore'), self::s('xl_maxscore'), self::s('xl_failed'), self::s('xl_failrate')],
            $rows,
            1,
            [2 => '0.0', 3 => '0.0', 4 => '0.0', 5 => '0.0', 6 => '0.0', 8 => '0.0%']
        );
        $ws->getRowDimension($row)->setRowHeight(36);
        $ws->getStyle('A' . $l . ':I' . $l)->getFont()->setBold(true);
        $x->put($ws, 1, $l + 2, self::s('xl_statsnote', round($passpct, 1)));
        $x->chart(
            $ws,
            'column',
            self::s('xl_avgpct'),
            $h,
            $f,
            max($f, $l - 1),
            1,
            [3],
            'A' . ($l + 4),
            'E' . ($l + 21),
            ['0F6A73']
        );
        $x->chart(
            $ws,
            'column',
            self::s('xl_failrate'),
            $h,
            $f,
            max($f, $l - 1),
            1,
            [9],
            'F' . ($l + 4),
            'J' . ($l + 21),
            ['C8372D']
        );
        $x->widths($ws, 9, 20);
        $ws->getColumnDimension('A')->setWidth(30);

        // Questions of the quiz (or submissions of the assignment).
        $questions = $a['extra']['questions'] ?? [];
        if ($questions) {
            $ws = $x->sheet(self::s('xl_sheet_questions'));
            $row = $x->heading($ws, self::s('h_item_questions'), $lines);
            $rows = [];
            foreach ($questions as $q) {
                $p = (float) $q['pct'];
                $rows[] = [$q['slot'], $q['text'], (int) $q['n'], round($p / 100, 4),
                    $p >= 80 ? self::s('xl_easy') : ($p >= 40 ? self::s('xl_medium') : self::s('xl_hard'))];
            }
            $qhead = [self::s('xl_question'), self::s('xl_text'), self::s('xl_attempts'), self::s('xl_correct'),
                self::s('xl_difficulty')];
            [$h, $f, $l] = $x->table($ws, $row, $qhead, $rows, 1, [3 => '0.0%']);
            $x->traffic($ws, 'D' . $f . ':D' . $l, 0.4, 0.8, false);
            $ws->getStyle('B' . $f . ':B' . $l)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $ws->freezePane('A' . $f);
            $x->chart(
                $ws,
                'bar',
                self::s('xl_correct'),
                $h,
                $f,
                $l,
                1,
                [4],
                'G' . $row,
                'O' . ($row + max(18, count($rows) + 4)),
                ['0F6A73']
            );
            $x->widths($ws, 5, 20);
            $ws->getColumnDimension('B')->setWidth(70);
        }
        $as = $a['extra']['assign'] ?? null;
        if ($as) {
            $ws = $x->sheet(self::s('xl_sheet_submissions'));
            $row = $x->heading($ws, self::s('xl_submissions'), $lines);
            $rows = [[self::s('xl_ontime'), (int) $as['ontime']], [self::s('xl_late'), (int) $as['late']], [self::s('xl_missing'),
                (int) $as['missing']]];
            [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_status'), self::s('students')], $rows);
            $x->chart($ws, 'pie', self::s('xl_submissions'), $h, $f, $l, 1, [2], 'D' . $row, 'J' . ($row + 15), ['2F8F5B',
                'E8A317', 'C8372D']);
            $x->widths($ws, 2, 30);
        }

        // Estudiantes.
        $ws = $x->sheet(self::s('view_students'));
        $row = $x->heading($ws, self::s('h_item_students'), $lines);
        $rows = [];
        foreach ($ctx['students'] as $s) {
            $rows[] = [$s['name'], $s['groups'], $s['value'], $s['pct'], (string) $s['cat'], $s['state'], $s['levelname']];
        }
        $shead = [self::s('student'), self::s('item_brigade'), self::s('item_result'), '%', self::s('item_grade'),
            self::s('xl_status'),
            self::s('item_risknow')];
        $res = $x->table($ws, $row, $shead, $rows);
        if ($rows) {
            $x->traffic($ws, 'D' . ($row + 1) . ':D' . $res[2], $passpct, 80, false);
            $ws->setAutoFilter('A' . $row . ':G' . $res[2]);
        }
        $ws->freezePane('B' . ($row + 1));
        $x->widths($ws, 7, 32);
        self::item_questions($x, $ctx);
        return $x;
    }

    /**
     * Individual report of a student: record, indicators compared with the group, evolution, activity, assessments,
     * assignments, follow-up and risk file.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @param int $userid
     * @return xlsx
     */
    public static function student(\stdClass $course, \context_course $context, array $cfg, int $userid): xlsx {
        global $DB;
        $cid = (int) $course->id;
        $data = calculator::get_course_result($course);
        $meta = $data['meta'];
        $ctx = views::student($course, $context, $data, $cfg, $userid);
        $r = $data['users'][$userid];
        $scope = views::scope($course, $context, $data, 0);
        $x = new xlsx($ctx['name']);
        $lines = array_merge([$ctx['name'] . ($ctx['groups'] !== '' ? ' - ' . $ctx['groups'] : '')], self::context_lines(
            $course,
            $data
        ));
        [$latest, $exps] = self::links_data($cid);
        $now = time();

        // Position in the class and means of the group.
        $classscores = array_values(array_filter(array_map(fn($u) => $u['score'], $scope), fn($v) => $v !== null));
        rsort($classscores);
        $rank = $r['score'] !== null ? 1 + count(array_filter($classscores, fn($v) => $v > $r['score'])) : null;
        $classavg = [];
        foreach (config::COMPONENTS as $key) {
            $vals = [];
            foreach ($scope as $u) {
                if ($u['components'][$key]['risk'] !== null) {
                    $vals[] = 100 * $u['components'][$key]['risk'];
                }
            }
            $classavg[$key] = self::mean($vals);
        }

        // Ficha.
        $ws = $x->sheet(self::s('xl_sheet_profile'));
        $row = $x->heading($ws, self::s('xl_studentreport'), $lines);
        $rec = $latest[$userid] ?? null;
        $e = $exps[$userid] ?? null;
        $history = followups::history($cid, $userid, [$userid]);
        $timeline = casehistory::records($cid, [$userid]);
        [$fail, $missing] = self::fail_counts($r);
        $exptext = self::s('tracked_noexp');
        if (!empty($e['exp'])) {
            $exptext = self::s('tracked_hasexp');
            if (!empty($e['exp']->seq)) {
                $exptext .= ' (' . self::s('exp_seq') . ' ' . expedientes::code($cid, (int) $e['exp']->seq) . ')';
            }
        }
        $rows = [
            [self::s('student'), $ctx['name']],
            [self::s('csv_groups'), $ctx['groups']],
            [self::s('guide_role_guide'), $ctx['guide'] !== '' ? $ctx['guide'] : self::s('guide_noguide')],
            [self::s('xl_enrolsince'), self::d($r['enrolsince'] ?? null)],
            [self::s('xl_lastaccess'), $r['neverseen'] ? get_string('never') : self::dt((int) $r['lastaccess'])],
            [self::s('csv_daysinactive'), $r['neverseen'] ? null : $r['daysinactive']],
            [self::s('score'), $r['score'] !== null ? (float) $r['score'] : null],
            [self::s('csv_level'), $ctx['levelname']],
            [self::s('xl_rank'), $rank ? $rank . ' / ' . count($classscores) : ''],
            [self::s('xl_classavg'), self::r(self::mean($classscores))],
            [self::s('xl_forced'), $ctx['forced'] ? $ctx['forcedtext'] : ''],
            [self::s('xl_reasons'), implode(' | ', array_map(
                fn($i) => $i['label'] . ' (' . $i['levelname'] . '): ' . $i['text'],
                helper::reason_items($r)
            ))],
            // As on screen: the indicators that are already the reason of a rule are not repeated here.
            [self::s('xl_otherfactors'), implode(' | ', array_map(
                fn($i) => $i['label'] . ': ' . $i['text'],
                helper::extra_factor_items($r, 3)
            ))],
            [self::s('col_gradeavg'), $r['gradeavg'] !== null ? round($r['gradeavg'], 1) : null],
            [self::s('xl_gradecount'), (int) ($r['gradecount'] ?? 0)],
            [self::s('xl_failedevals'), $fail],
            [self::s('xl_missingassigns'), $missing],
            [self::s('xl_followupstatus'), $rec ? helper::status_name($rec->status) : self::s('xl_nofollowup')],
            [self::s('xl_lastfollowup'), $rec ? self::dt((int) $rec->timecreated) : ''],
            [self::s('fup_nextreview'), $rec && (int) $rec->nextreview > 0 ? self::d((int) $rec->nextreview) : ''],
            [self::s('xl_numfollowups'), count($history)],
            [self::s('kpi_dismissed'), !empty($ctx['dismissed'])
                ? $ctx['disreason'] . ($ctx['disuntil'] !== '' ? ' (' . self::s('dis_until', $ctx['disuntil']) . ')' : '')
                    . (!empty($ctx['hasdisnote']) ? ': ' . $ctx['disnote'] : '')
                : ''],
            [self::s('tracked_expediente'), $exptext],
            [self::s('exp_col_measures'), !empty($e['exp']) ? (int) $e['measures'] : null],
            [self::s('exp_col_pending'), !empty($e['exp']) ? (int) $e['pending'] : null],
        ];
        [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_indicator'), self::s('xl_value')], $rows);
        $ws->getStyle('B' . $f . ':B' . $l)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);
        $ws->getStyle('B' . ($f + 5))->getNumberFormat()->setFormatCode('0.0');
        $x->level_fill($ws, 'B' . ($f + 6), (int) $r['level']);
        $x->link($ws, 1, $l + 2, self::student_url($cid, $userid), self::s('xl_open_profile'));
        if (!empty($e['exp'])) {
            $x->link($ws, 1, $l + 3, self::exp_url($cid, $userid), self::s('tracked_openexp'));
        }
        $x->widths($ws, 2, 60);
        $ws->getColumnDimension('A')->setWidth(34);

        // Indicators compared with the mean of the group.
        $ws = $x->sheet(self::s('xl_sheet_indicators'));
        $row = $x->heading($ws, self::s('h_why'), $lines);
        $rows = [];
        foreach ($ctx['components'] as $i => $c) {
            $key = config::COMPONENTS[$i];
            $risk = $c['hasdata'] ? $c['riskpct'] : null;
            $rows[] = [$c['name'], $c['text'], $risk, self::r($classavg[$key]), null, (int) $c['weight'],
                is_numeric($c['points']) ? (float) $c['points'] : null];
        }
        [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_indicator'), self::s('xl_explanation'), self::s('csv_risk') . ' 0-100',
            self::s('xl_classrisk'),
            self::s('xl_diff'), self::s('xl_weight'), self::s('points')], $rows, 1, [3 => '0.0', 4 => '0.0', 6 => '0.0']);
        for ($rr = $f; $rr <= $l; $rr++) {
            $ws->setCellValue('E' . $rr, '=IF(AND(ISNUMBER(C' . $rr . '),ISNUMBER(D' . $rr . ')),C' . $rr . '-D' . $rr . ',"")');
            $ws->getStyle('E' . $rr)->getNumberFormat()->setFormatCode('+0.0;-0.0;0.0');
        }
        $x->statrow($ws, $l + 1, self::s('xl_total'), 'SUM', [7], $f, $l, '0.0');
        $x->traffic($ws, 'C' . $f . ':C' . $l, 33, 66, true);
        $ws->getStyle('B' . $f . ':B' . $l)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $ws->getRowDimension($row)->setRowHeight(36);
        $x->chart($ws, 'column', self::s('xl_student_vs_class'), $h, $f, $l, 1, [3, 4], 'A' . ($l + 4), 'C' . ($l + 22), ['C8372D',
            '8A94A3']);
        $x->chart($ws, 'column', self::s('h_contrib'), $h, $f, $l, 1, [7], 'D' . ($l + 4), 'G' . ($l + 22), ['0F6A73']);
        $x->widths($ws, 7, 18);
        $ws->getColumnDimension('A')->setWidth(32);
        $ws->getColumnDimension('B')->setWidth(64);

        // Evolution of the risk.
        $ws = $x->sheet(self::s('xl_sheet_timeline'));
        $row = $x->heading($ws, self::s('h_evolution'), $lines);
        $rows = [];
        foreach ($ctx['xl']['evolabels'] as $i => $label) {
            $rows[] = [$label, $ctx['xl']['evopoints'][$i] !== null ? (float) $ctx['xl']['evopoints'][$i] : null,
                (int) $cfg['amber'], (int) $cfg['red'], (int) ($ctx['xl']['evointerventions'][$i] ?? 0)];
        }
        [$h, $f, $l] = $x->table(
            $ws,
            $row,
            [self::s('xl_week'), self::s('score'), helper::level_name(2), helper::level_name(3), self::s('case_interventions')],
            $rows,
            1,
            [1 => '0.0']
        );
        $x->chart($ws, 'line', self::s('h_evolution'), $h, $f, $l, 1, [2, 3, 4], 'G' . $row, 'P' . ($row + 18), ['1D2733',
            'E8A317', 'C8372D']);
        $x->widths($ws, 5, 28);

        // Weekly activity in the course (recorded events).
        $weeks = 12;
        $now = calculator::last_moment($meta['timeline']);
        $counts = helper::day_counts($cid, [$userid], $now - ($weeks * 7 + 7) * DAYSECS, $now);
        $offset = calculator::tz_offset($now);
        $today = (int) floor(($now + $offset) / 86400);
        $rows = [];
        for ($w = $weeks - 1; $w >= 0; $w--) {
            $sum = 0;
            for ($d = 0; $d < 7; $d++) {
                $sum += $counts[$today - 7 * $w - $d] ?? 0;
            }
            $rows[] = [userdate(($today - 7 * $w) * 86400 - $offset, get_string('strftimedateshort', 'langconfig')), $sum];
        }
        if (array_sum(array_column($rows, 1)) > 0) {
            $ws = $x->sheet(self::s('xl_sheet_activity'));
            $row = $x->heading($ws, self::s('xl_weeklyactivity'), $lines);
            [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_weekending'), self::s('xl_events')], $rows);
            $x->statrow($ws, $l + 1, self::s('xl_average'), 'AVERAGE', [2], $f, $l, '0.0');
            $x->chart($ws, 'column', self::s('xl_weeklyactivity'), $h, $f, $l, 1, [2], 'D' . $row, 'L' . ($row + 17), ['0F6A73']);
            $x->widths($ws, 2, 26);
        }

        // Evaluaciones frente al grupo.
        $ws = $x->sheet(self::s('h_evals'));
        $row = $x->heading($ws, self::s('h_evals'), $lines);
        $rows = [];
        $evalinfo = [];
        foreach ($meta['quizzes'] as $qid => $q) {
            $own = $r['owndates']['q' . $qid] ?? $q['timeclose'];
            $label = deadlines::label($own, $q['timeclose']);
            $name = $q['name'] . ($label !== '' ? ' (' . $label . ($own ? ': ' . self::d($own) : '') . ')' : '');
            $evalinfo[] = ['q' . $qid, $name, self::s('kind_quiz'), $q['avg'], (float) $q['passpct'], $q['weight'] ?? 0];
        }
        foreach ($meta['items'] as $iid => $it) {
            $evalinfo[] = ['g' . $iid, $it['name'], self::s('kind_' . $it['kind']), $it['avg'], (float) $it['passpct'],
                $it['weight'] ?? 0];
        }
        foreach ($evalinfo as [$key, $name, $kind, $avg, $pass, $wt]) {
            $st = $r['items'][$key] ?? ['pct' => null, 'grade' => null, 'state' => 'pending'];
            $rows[] = [$name, $kind, self::r($st['pct']), self::r($avg), null, $pass, round(100 * $wt, 2),
                views::eval_state($meta, $r, $key)[0]];
        }
        [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_activity'), self::s('xl_type'), self::s('xl_studentpct'),
            self::s('xl_groupavg') . ' (%)', self::s('xl_diff'),
            self::s('xl_passmin'), self::s('xl_weight'), self::s('xl_status')], $rows, 1, [2 => '0.0', 3 => '0.0', 5 => '0.0', 6 =>
                '0.0']);
        $ws->getRowDimension($row)->setRowHeight(36);
        for ($rr = $f; $rr <= $l; $rr++) {
            $ws->setCellValue('E' . $rr, '=IF(AND(ISNUMBER(C' . $rr . '),ISNUMBER(D' . $rr . ')),C' . $rr . '-D' . $rr . ',"")');
            $ws->getStyle('E' . $rr)->getNumberFormat()->setFormatCode('+0.0;-0.0;0.0');
        }
        if ($rows) {
            $x->traffic($ws, 'C' . $f . ':C' . $l, (float) $cfg['passpercent'], 80, false);
            $x->statrow($ws, $l + 1, self::s('xl_average'), 'AVERAGE', [3, 4], $f, $l);
            $ws->setCellValue('A' . ($l + 2), self::s('xl_weightedavg'));
            foreach (['C', 'D'] as $c) {
                $wrange = 'G' . $f . ':G' . $l;
                $vrange = $c . $f . ':' . $c . $l;
                $ws->setCellValue($c . ($l + 2), '=IFERROR(SUMPRODUCT(' . $wrange . ',' . $vrange . ')/SUMPRODUCT(' . $wrange
                    . ',--ISNUMBER(' . $vrange . ')),"")');
            }
            $ws->getStyle('A' . ($l + 2) . ':D' . ($l + 2))->getFont()->setBold(true);
            $ws->getStyle('C' . ($l + 2) . ':D' . ($l + 2))->getNumberFormat()->setFormatCode('0.0');
            $x->chart(
                $ws,
                'column',
                self::s('xl_student_vs_group'),
                $h,
                $f,
                $l,
                1,
                [3, 4],
                'A' . ($l + 4),
                'F' . ($l + 22),
                ['0F6A73', '8A94A3']
            );
            $l += 0;
        }
        $ar = $l + 26;
        if ($meta['assigns']) {
            $x->put($ws, 1, $ar - 1, self::s('h_assigns'));
            $ws->getStyle('A' . ($ar - 1))->getFont()->setBold(true);
            $arows = [];
            foreach ($meta['assigns'] as $aid => $ai) {
                $due = $r['owndates']['a' . $aid] ?? $ai['duedate'];
                $arows[] = [$ai['name'], self::d($due), self::s('assignstate_' . ($r['assignstate'][$aid] ?? 'notdue')),
                    deadlines::label($due, $ai['duedate'])];
            }
            $x->table($ws, $ar, [self::s('xl_activity'), self::s('xl_due'), self::s('xl_status'), self::s('deadline_col')], $arows);
        }
        $x->widths($ws, 7, 34);

        // Seguimiento.
        if ($timeline) {
            $ws = $x->sheet(self::s('h_history'));
            $row = $x->heading($ws, self::s('h_history'), $lines);
            $authorids = array_unique(array_map(fn($h) => (int) $h->authorid, $timeline));
            $authors = $authorids ? $DB->get_records_list('user', 'id', $authorids) : [];
            $rows = [];
            foreach ($timeline as $hh) {
                $rows[] = [self::dt((int) $hh->timecreated), $hh->label, (string) $hh->note,
                    isset($authors[$hh->authorid]) ? fullname($authors[$hh->authorid]) : '',
                        $hh->score !== null ? (float) $hh->score : null,
                    $hh->level !== null ? helper::level_name((int) $hh->level) : '', $hh->messagesent ? get_string('yes') : '',
                    (int) $hh->nextreview > 0 ? self::d((int) $hh->nextreview) : ''];
            }
            $x->table($ws, $row, [self::s('xl_date'), self::s('fup_status'), self::s('fup_note'), self::s('xl_author'),
                self::s('score'), self::s('csv_level'),
                self::s('xl_messagesent'), self::s('fup_nextreview')], $rows, 1, [4 => '0.0']);
            $ws->getStyle('C' . ($row + 1) . ':C' .
                ($row + count($rows)))->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $x->widths($ws, 8, 26);
            $ws->getColumnDimension('C')->setWidth(60);
        }

        // Expediente: datos y medidas.
        if (!empty($e['exp'])) {
            $ex = $e['exp'];
            $ws = $x->sheet(self::s('exp_title'));
            $row = $x->heading($ws, self::s('exp_title'), $lines);
            [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_indicator'), self::s('xl_value')], [
                [self::s('exp_seq'), expedientes::code($cid, (int) $ex->seq)],
                [self::s('exp_f_number'), (string) $ex->number],
                [self::s('exp_f_datemade'), self::d((int) $ex->datemade)],
                [self::s('exp_f_abs_total'), $ex->abs_total !== null ? (float) $ex->abs_total : null],
                [self::s('exp_f_abs_unjust'), $ex->abs_unjust !== null ? (float) $ex->abs_unjust : null],
                [self::s('exp_f_eval_total'), $ex->eval_total], [self::s('exp_f_eval_fail'), $ex->eval_fail],
                [self::s('exp_f_freq_total'), $ex->freq_total], [self::s('exp_f_freq_fail'), $ex->freq_fail],
                [self::s('exp_f_part_total'), $ex->part_total], [self::s('exp_f_part_fail'), $ex->part_fail],
                [self::s('exp_f_notes'), (string) $ex->notes],
            ]);
            $ws->getStyle('B' . $f . ':B' . $l)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);
            $mrows = [];
            foreach (expedientes::measures($cid, $userid) as $m) {
                $mrows[] = [self::s('mtype_' . $m->mtype), $m->measure, self::d((int) $m->duedate), self::s('moutcome_' .
                    $m->outcome), (string) $m->result,
                    (string) $m->progress === '' ? '' : self::s('mprogress_' . $m->progress), (string) $m->assessment];
            }
            if ($mrows) {
                $mr = $l + 3;
                $x->put($ws, 1, $mr - 1, self::s('exp_plan'));
                $ws->getStyle('A' . ($mr - 1))->getFont()->setBold(true);
                $x->table($ws, $mr, [self::s('exp_m_type'), self::s('exp_p_measure'), self::s('exp_p_date'),
                    self::s('exp_m_outcome'), self::s('exp_m_result'),
                    self::s('exp_m_progress'), self::s('exp_p_assessment')], $mrows);
            }
            $x->widths($ws, 7, 36);
        }
        return $x;
    }

    /**
     * Risk files: full list of the students with a risk file, their measures plan, a summary and the candidates.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @return xlsx
     */
    public static function expedientes(\stdClass $course, \context_course $context, array $cfg): xlsx {
        global $DB;
        $cid = (int) $course->id;
        $data = calculator::get_course_result($course);
        $users = views::scope($course, $context, $data, 0);
        $x = new xlsx(self::s('view_expedientes'));
        $lines = self::context_lines($course, $data);
        $usergroups = helper::user_groups($cid);
        [$latest, $overview] = self::links_data($cid);
        $now = time();
        $measures = $DB->get_records('local_alertatemprana_med', ['courseid' => $cid], 'userid, duedate, id');

        // Risk files (all those that exist among the visible students).
        $ws = $x->sheet(self::s('view_expedientes'));
        $row = $x->heading($ws, self::s('view_expedientes'), $lines);
        $rows = [];
        $order = [];
        foreach ($overview as $uid => $o) {
            if (!isset($users[$uid]) || $o['exp'] === null) {
                continue;
            }
            $e = $o['exp'];
            $u = $data['students'][$uid];
            $fup = $latest[$uid] ?? null;
            $rows[] = [$u->lastname, $u->firstname, implode(', ', $usergroups[$uid] ?? []), expedientes::code($cid, (int) $e->seq),
                (string) $e->number, helper::level_name($users[$uid]['level']),
                $users[$uid]['score'] !== null ? (float) $users[$uid]['score'] : null,
                $e->datemade ? self::d((int) $e->datemade) : '',
                $e->abs_total !== null ? (float) $e->abs_total : null, $e->abs_unjust !== null ? (float) $e->abs_unjust : null,
                $e->abs_conf !== null ? (float) $e->abs_conf : null, $e->abs_taller !== null ? (float) $e->abs_taller : null,
                $e->abs_practice !== null ? (float) $e->abs_practice : null,
                    $e->abs_seminar !== null ? (float) $e->abs_seminar : null,
                $e->abs_et !== null ? (float) $e->abs_et : null,
                $e->eval_total, $e->eval_fail, $e->freq_total, $e->freq_fail, $e->part_total, $e->part_fail,
                (int) $o['measures'], (int) $o['pending'], $fup ? helper::status_name($fup->status) : self::s('xl_nofollowup'),
                $fup ? self::d((int) $fup->timecreated) : null, implode('; ', helper::factors($users[$uid], 3)),
                    (string) $e->notes, self::s('xl_open'),
            ];
            $order[] = $uid;
        }
        array_multisort(array_map(fn($r) => mb_strtolower($r[0] . ' ' . $r[1]), $rows), $order, $rows);
        $header = [self::s('csv_lastname'), self::s('csv_firstname'), self::s('csv_groups'), self::s('exp_seq'),
            self::s('exp_f_number'), self::s('csv_level'), self::s('score'),
            self::s('exp_f_datemade'), self::s('exp_f_abs_total'), self::s('exp_f_abs_unjust'), self::s('exp_fod_conf'),
                self::s('exp_fod_taller'),
            self::s('exp_fod_practice'), self::s('exp_fod_seminar'), self::s('exp_fod_et'), self::s('exp_f_eval_total'),
                self::s('exp_f_eval_fail'),
            self::s('exp_f_freq_total'), self::s('exp_f_freq_fail'), self::s('exp_f_part_total'), self::s('exp_f_part_fail'),
                self::s('exp_col_measures'),
            self::s('exp_col_pending'), self::s('xl_followupstatus'), self::s('xl_lastfollowup'), self::s('xl_factors'),
                self::s('exp_f_notes'), self::s('xl_open')];
        $current = guides::guides_in_course($cid, $order);
        $guidevals = [];
        foreach ($order as $uid) {
            $saved = (string) ($overview[$uid]['exp']->guide ?? '');
            $guidevals[] = $saved !== '' ? $saved : ($current[$uid] ?? '');
        }
        $g = array_filter($guidevals) ? 1 : 0;
        if ($g) {
            array_splice($header, 3, 0, [self::s('exp_col_guide')]);
            foreach ($rows as $i => &$line) {
                array_splice($line, 3, 0, [$guidevals[$i]]);
            }
            unset($line);
        }
        $col = fn(int $n): string => Coordinate::stringFromColumnIndex($n + $g);
        $res = $x->table($ws, $row, $header, $rows, 1, [6 + $g => '0.0']);
        $ws->getRowDimension($row)->setRowHeight(60);
        $lastcol = count($header);
        foreach ($order as $i => $uid) {
            $rr = $row + 1 + $i;
            $x->level_fill($ws, $col(6) . $rr, (int) $users[$uid]['level']);
            $x->link($ws, $lastcol, $rr, self::exp_url($cid, (int) $uid), self::s('xl_open'));
        }
        if ($rows) {
            $ws->setAutoFilter('A' . $row . ':' . Coordinate::stringFromColumnIndex($lastcol) . $res[2]);
            $x->statrow($ws, $res[2] + 1, self::s('xl_total'), 'SUM', array_map(
                fn($c) => $c + $g,
                [9, 16, 17, 18, 19, 20, 21, 22, 23]
            ), $res[1], $res[2], '0');
            $ws->getStyle($col(27) . ($row + 1) . ':' . $col(27) .
                $res[2])->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        }
        $ws->freezePane('C' . ($row + 1));
        $x->widths($ws, $lastcol, 20);
        $ws->getColumnDimension($col(26))->setWidth(44);
        $ws->getColumnDimension($col(27))->setWidth(44);
        $nexp = count($rows);

        // Measures plan of all the risk files.
        $ws = $x->sheet(self::s('exp_plan'));
        $row = $x->heading($ws, self::s('exp_plan'), $lines);
        $rows = [];
        $bytype = [];
        $byoutcome = [];
        $overdue = 0;
        foreach ($measures as $m) {
            $uid = (int) $m->userid;
            if (!isset($users[$uid]) || ($overview[$uid]['exp'] ?? null) === null) {
                continue;
            }
            $u = $data['students'][$uid];
            // Same criterion as the screen: overdue if it is still pending after the due day.
            $isoverdue = $m->outcome === 'pending' && $m->duedate && $m->duedate < usergetmidnight($now);
            $overdue += $isoverdue ? 1 : 0;
            $bytype[$m->mtype] = ($bytype[$m->mtype] ?? 0) + 1;
            $byoutcome[$m->outcome] = ($byoutcome[$m->outcome] ?? 0) + 1;
            $rows[] = [$u->lastname, $u->firstname, implode(', ', $usergroups[$uid] ?? []), self::s('mtype_' . $m->mtype),
                $m->measure,
                $m->duedate ? self::d((int) $m->duedate) : '', $isoverdue ? get_string('yes') : '', self::s('moutcome_' .
                    $m->outcome), (string) $m->result,
                (string) $m->progress === '' ? '' : self::s('mprogress_' . $m->progress), (string) $m->assessment];
        }
        usort($rows, fn($a, $b) => strcmp(mb_strtolower($a[0] . $a[1]), mb_strtolower($b[0] . $b[1])));
        $res = $x->table($ws, $row, [self::s('csv_lastname'), self::s('csv_firstname'), self::s('csv_groups'),
            self::s('exp_m_type'), self::s('exp_p_measure'),
            self::s('exp_p_date'), self::s('xl_overdue'), self::s('exp_m_outcome'), self::s('exp_m_result'),
                self::s('exp_m_progress'), self::s('exp_p_assessment')], $rows);
        $ws->getStyle('E' . ($row + 1) . ':E' . max(
            $row + 1,
            $res[2]
        ))->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $ws->getStyle('I' . ($row + 1) . ':K' . max(
            $row + 1,
            $res[2]
        ))->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        if ($rows) {
            $ws->setAutoFilter('A' . $row . ':K' . $res[2]);
        }
        $ws->freezePane('C' . ($row + 1));
        $x->widths($ws, 11, 26);
        foreach (['E', 'I', 'J', 'K'] as $letter) {
            $ws->getColumnDimension($letter)->setWidth(44);
        }
        $nmeasures = count($rows);

        // Summary: figures and distribution of the measures.
        $ws = $x->sheet(self::s('xl_sheet_summary'));
        $row = $x->heading($ws, self::s('xl_expsummary'), $lines);
        // Candidates as on the screen: medium or high risk, without those with a dismissed alert.
        $dismissed = dismissals::active($cid);
        $atrisk = array_filter(
            $users,
            fn($r, $uid) => $r['level'] >= calculator::LEVEL_MEDIUM && !isset($dismissed[$uid]),
            ARRAY_FILTER_USE_BOTH
        );
        $withoutexp = count(array_filter(
            $atrisk,
            fn($r, $uid) => ($overview[$uid]['exp'] ?? null) === null,
            ARRAY_FILTER_USE_BOTH
        ));
        $pendingall = count(array_filter($rows, fn($r) => $r[7] === self::s('moutcome_pending')));
        [$h, $f, $l] = $x->table($ws, $row, [self::s('xl_indicator'), self::s('xl_value')], [
            [self::s('xl_n_exp'), $nexp],
            [self::s('xl_n_measures'), $nmeasures],
            [self::s('xl_n_pending'), $pendingall],
            [self::s('xl_n_overdue'), $overdue],
            [self::s('xl_atrisk_n'), count(array_filter($users, fn($r) => $r['level'] >= calculator::LEVEL_MEDIUM))],
            [self::s('xl_atrisk_noexp'), $withoutexp],
        ]);
        $row = $l + 2;
        $trows = [];
        foreach ($bytype as $type => $n) {
            $trows[] = [self::s('mtype_' . $type), $n];
        }
        if ($trows) {
            $row = $x->section($ws, $row, self::s('xl_bytype'), 3);
            [$h, $f, $l] = $x->table($ws, $row, [self::s('exp_m_type'), self::s('xl_n_measures')], $trows);
            $x->chart($ws, 'bar', self::s('xl_bytype'), $h, $f, $l, 1, [2], 'E' . $row, 'L' . ($row + 14), ['0F6A73']);
            $row = max($l + 2, $row + 16);
        }
        $orows = [];
        foreach ($byoutcome as $outcome => $n) {
            $orows[] = [self::s('moutcome_' . $outcome), $n];
        }
        if ($orows) {
            $row = $x->section($ws, $row, self::s('xl_byoutcome'), 3);
            [$h, $f, $l] = $x->table($ws, $row, [self::s('exp_m_outcome'), self::s('xl_n_measures')], $orows);
            $x->chart($ws, 'pie', self::s('xl_byoutcome'), $h, $f, $l, 1, [2], 'E' . $row, 'L' . ($row + 14));
        }
        $x->widths($ws, 2, 44);

        // Candidates: medium or high risk without a risk file.
        $ws = $x->sheet(self::s('xl_sheet_candidates'));
        $row = $x->heading($ws, self::s('exp_candidates'), $lines);
        uasort($atrisk, fn($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));
        $rows = [];
        $order = [];
        foreach ($atrisk as $uid => $r) {
            if (($overview[$uid]['exp'] ?? null) !== null) {
                continue;
            }
            $u = $data['students'][$uid];
            $fup = $latest[$uid] ?? null;
            $rows[] = [$u->lastname, $u->firstname, implode(', ', $usergroups[$uid] ?? []), (float) $r['score'],
                helper::level_name($r['level']),
                implode('; ', helper::factors($r, 3)), $fup ? helper::status_name($fup->status) : self::s('xl_nofollowup'),
                    self::s('xl_create')];
            $order[] = $uid;
        }
        $res = $x->table($ws, $row, [self::s('csv_lastname'), self::s('csv_firstname'), self::s('csv_groups'), self::s('score'),
            self::s('csv_level'),
            self::s('xl_factors'), self::s('xl_followupstatus'), self::s('exp_create')], $rows, 1, [3 => '0.0']);
        foreach ($order as $i => $uid) {
            $rr = $row + 1 + $i;
            $x->level_fill($ws, 'E' . $rr, (int) $users[$uid]['level']);
            $createurl = new \moodle_url('/local/alertatemprana/expediente.php', ['id' => $cid, 'userid' => $uid, 'action' =>
                'edit']);
            $x->link($ws, 8, $rr, $createurl->out(false), self::s('xl_create'));
        }
        if ($rows) {
            $ws->setAutoFilter('A' . $row . ':H' . $res[2]);
        }
        $ws->freezePane('C' . ($row + 1));
        $x->widths($ws, 8, 24);
        $ws->getColumnDimension('F')->setWidth(48);
        return $x;
    }

    /**
     * Global list: students at risk in all the courses, with the detail of each course.
     *
     * @param string $q
     * @param string $filter
     * @param string $brigade Year or group (see views::brigade_filter()).
     * @return xlsx
     */
    public static function global_list(string $q, string $filter, string $brigade = ''): xlsx {
        $bf = views::brigade_filter($brigade);
        $snaps = views::latest_snapshots();
        $list = views::global_data($q, $filter, $bf['userids'], $snaps);
        $guidenames = guides::guides_of(array_map(fn($item) => (int) $item['u']->id, $list));
        $title = self::s('global_title');
        $x = new xlsx($title);
        $lines = [self::s('xl_generated', self::dt(time())),
            trim($q) !== '' ? get_string('search') . ': ' . trim($q) : self::s('global_filter_' . $filter)];
        if ($bf['label'] !== '') {
            $lines[] = self::s('global_brigade_in', $bf['label']);
        }

        // One row per student.
        $ws = $x->sheet(self::s('global_xl_students'));
        $row = $x->heading($ws, $title, $lines);
        $rows = [];
        $maxlevels = [];
        foreach ($list as $item) {
            $u = $item['u'];
            $risk = [];
            foreach ($item['snaps'] as $s) {
                if ((int) $s->level >= calculator::LEVEL_MEDIUM) {
                    $risk[] = format_string($s->shortname) . ': ' . ($s->score !== null ? round((float) $s->score) : '-')
                        . ' (' . helper::level_name((int) $s->level) . ')';
                }
            }
            $rows[] = [$u->lastname, $u->firstname, (string) $u->idnumber, $item['courses'], $item['nhigh'], $item['nmed'],
                implode("\n", $risk), self::r($item['maxscore']), self::r($item['avgscore']),
                implode(', ', array_map(fn($s) => format_string($s->shortname), $item['failing'])),
                $guidenames[(int) $u->id] ?? '', self::s('xl_open')];
            $max = $item['maxscore'];
            $maxlevels[] = $max === null ? 0 : ($max >= 60 ? 3 : ($max >= 35 ? 2 : 1));
        }
        $header = [self::s('csv_lastname'), self::s('csv_firstname'), get_string('idnumber'), self::s('global_col_courses'),
            self::s('global_xl_nhigh'), self::s('global_xl_nmed'), self::s('global_col_risk'), self::s('global_col_max'),
            self::s('global_col_avg'), self::s('global_col_failing'), self::s('guide_role_guide'), self::s('xl_open')];
        $res = $x->table($ws, $row, $header, $rows, 1, [7 => '0.0', 8 => '0.0']);
        foreach ($list as $i => $item) {
            $rr = $row + 1 + $i;
            if ($maxlevels[$i]) {
                $x->level_fill($ws, 'H' . $rr, $maxlevels[$i]);
            }
            $x->link(
                $ws,
                12,
                $rr,
                (new \moodle_url('/local/alertatemprana/global.php', ['userid' => $item['u']->id]))->out(false),
                self::s('xl_open')
            );
        }
        if ($rows) {
            $ws->setAutoFilter('A' . $row . ':L' . $res[2]);
            $ws->getStyle('G' . ($row + 1) . ':G' .
                $res[2])->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        }
        $ws->freezePane('C' . ($row + 1));
        $x->widths($ws, 12, 24);
        $ws->getColumnDimension('G')->setWidth(48);

        // One row per student and course (all the analysed courses, to filter).
        $ws = $x->sheet(self::s('global_xl_detail'));
        $row = $x->heading($ws, self::s('global_xl_detail'), $lines);
        $rows = [];
        $meta = [];
        foreach ($list as $item) {
            $u = $item['u'];
            foreach ($item['snaps'] as $s) {
                $rows[] = [$u->lastname, $u->firstname, (string) $u->idnumber, format_string($s->shortname),
                    format_string($s->fullname),
                    helper::level_name((int) $s->level), self::r($s->score), self::d((int) $s->snapdate), self::s('xl_open')];
                $meta[] = [(int) $s->level, self::student_url((int) $s->courseid, (int) $u->id)];
            }
        }
        $res = $x->table(
            $ws,
            $row,
            [self::s('csv_lastname'), self::s('csv_firstname'), get_string('idnumber'), self::s('global_col_course'),
            self::s('global_xl_coursename'), self::s('csv_level'), self::s('score'), self::s('global_xl_snapdate'),
                self::s('xl_open')],
            $rows,
            1,
            [6 => '0.0']
        );
        foreach ($meta as $i => [$level, $url]) {
            $rr = $row + 1 + $i;
            if ($level) {
                $x->level_fill($ws, 'F' . $rr, $level);
            }
            $x->link($ws, 9, $rr, $url, self::s('xl_open'));
        }
        if ($rows) {
            $ws->setAutoFilter('A' . $row . ':I' . $res[2]);
        }
        $ws->freezePane('C' . ($row + 1));
        $x->widths($ws, 9, 24);
        $ws->getColumnDimension('E')->setWidth(40);

        // Site overview (of the whole site, even if the list is filtered).
        sitereport::xlsx_sheets($x, sitestats::panorama($snaps));
        return $x;
    }
}
