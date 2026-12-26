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
 * Site overview in documents: sheets of the "All courses" Excel file and PDF for a management meeting.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sitereport {
    /**
     * Plugin string.
     *
     * @param string $key
     * @param mixed $a
     * @return string
     */
    private static function s(string $key, $a = null): string {
        return get_string($key, 'local_alertatemprana', $a);
    }

    /**
     * Porcentaje entero.
     *
     * @param int $n
     * @param int $total
     * @return int
     */
    private static function pct(int $n, int $total): int {
        return $total > 0 ? (int) round(100 * $n / $total) : 0;
    }

    /**
     * Columns % high, % medium and % at risk: the third is the sum of the first two.
     *
     * @param int $high
     * @param int $medium
     * @param int $total
     * @return int[]
     */
    private static function risk_columns(int $high, int $medium, int $total): array {
        [$h, $m] = helper::risk_pcts($high, $medium, $total);
        return [$h, $m, $h + $m];
    }

    /**
     * Fecha corta.
     *
     * @param int $time
     * @return string
     */
    private static function date(int $time): string {
        return userdate($time, get_string('strftimedatefullshort', 'langconfig'));
    }

    /**
     * "Data of the snapshot of …" line.
     *
     * @param array $p From sitestats::panorama().
     * @return string
     */
    public static function asof(array $p): string {
        if (!$p['date']) {
            return self::s('site_pending');
        }
        $date = userdate($p['date'], get_string('strftimedate', 'langconfig'));
        return empty($p['time']) ? self::s('site_asof', $date) : self::s('site_asof_time', (object) [
            'date' => $date,
            'time' => userdate($p['time'], get_string('strftimetime', 'langconfig')),
        ]);
    }

    /**
     * Rows of the table per year.
     *
     * @param array $p
     * @return array[]
     */
    private static function year_rows(array $p): array {
        return array_map(fn($y) => [
            $y['name'],
            $y['coordinator'] !== '' ? $y['coordinator'] : self::s('site_nocoordinator'),
            $y['students'],
            ...($y['nodata'] ? ['—', '—', '—'] : self::risk_columns($y['high'], $y['medium'], $y['students'])),
            $y['unattended'] >= 0 && !$y['nodata'] ? $y['unattended'] : '—',
            $y['noguide'] . ' / ' . $y['brigades'],
            $y['failing'] >= 0 && !$y['nodata'] ? $y['failing'] . ' (' . self::pct($y['failing'], $y['students']) . ' %)' : '—',
            $y['failing2'] >= 0 && !$y['nodata'] ? $y['failing2'] : '—',
            $y['failed'] >= 0 && !$y['nodata'] ? $y['failed'] . ' (' . self::pct($y['failed'], $y['students']) . ' %)' : '—',
        ], $p['years']);
    }

    /**
     * What was failed is already in the snapshot (since the first night with 0.19.0).
     *
     * @param array $p
     * @return bool
     */
    private static function has_failed(array $p): bool {
        return !empty($p['site']) && ($p['site']['failing'] ?? -1) >= 0;
    }

    /**
     * Rows of "Failed by course" of the site.
     *
     * @param array $p
     * @return array[]
     */
    private static function failsubject_rows(array $p): array {
        return array_map(fn($c) => [$c['short'], $c['name'], $c['year'], $c['students'],
            $c['failing'] . ' (' . self::pct($c['failing'], $c['students']) . ' %)',
            $c['withfailed'] . ' (' . self::pct($c['withfailed'], $c['students']) . ' %)', $c['failed3']], $p['failsubjects']);
    }

    /**
     * Header of "Failed by course" of the site.
     *
     * @return string[]
     */
    private static function failsubject_header(): array {
        return [self::s('rep_col_short'), self::s('global_xl_coursename'), self::s('site_col_year'), get_string('students'),
            self::s('pan_fail_failing'), self::s('pan_fail_withfailed'), self::s('pan_fail_three')];
    }

    /**
     * Rows of the students with 2 or more failed courses.
     *
     * @param array $p
     * @return array[]
     */
    private static function failstudent_rows(array $p): array {
        return array_map(fn($f) => [$f['name'], $f['idnumber'], $f['year'], $f['n'], $f['courses']], $p['failstudents']);
    }

    /**
     * Header of the students with 2 or more failed courses.
     *
     * @return string[]
     */
    private static function failstudent_header(): array {
        return [self::s('col_student'), get_string('idnumber'), self::s('site_col_year'), self::s('site_col_nfailing'),
            self::s('global_col_failing')];
    }

    /**
     * Header of the table per year.
     *
     * @return string[]
     */
    private static function year_header(): array {
        return [self::s('site_col_year'), self::s('guide_role_coordinator'), get_string('students'), self::s('rep_pct_high'),
            self::s('rep_pct_medium'), self::s('rep_pct_risk'), self::s('pan_col_unattended'), self::s('site_col_noguide'),
            self::s('site_col_failing'), self::s('site_col_failing2'), self::s('site_col_failed')];
    }

    /**
     * Overview sheets in the Excel file of the global list: per year, courses with most risk and evolution.
     *
     * @param xlsx $x
     * @param array $p From sitestats::panorama().
     */
    public static function xlsx_sheets(xlsx $x, array $p): void {
        $asof = self::asof($p);
        // Per year.
        $ws = $x->sheet(self::s('site_sheet_years'));
        $row = $x->heading($ws, self::s('site_years'), [$asof, self::s('site_years_doc')]);
        [$head, $first, $last] = $x->table($ws, $row, self::year_header(), self::year_rows($p));
        if ($last >= $first) {
            $x->chart(
                $ws,
                'stacked',
                self::s('site_chart_years'),
                $head,
                $first,
                $last,
                1,
                [4, 5],
                'A' . ($last + 3),
                'H' . ($last + 3 + max(14, 2 * count($p['years']))),
                ['C8372D', 'E8A317']
            );
        }
        $x->widths($ws, 11, 40);

        // What was failed: by course and students with 2 or more failed courses.
        if (self::has_failed($p)) {
            $ws = $x->sheet(self::s('site_sheet_fail'));
            $row = $x->heading($ws, self::s('site_failsubjects'), [$asof,
                self::s('site_failsubjects_desc', sitestats::MINSTUDENTS)]);
            $rows = self::failsubject_rows($p);
            [, , $last] = $x->table($ws, $row, self::failsubject_header(), $rows);
            if (!$rows) {
                $x->paragraph($ws, $row + 2, self::s('pan_nodata'), 4);
                $last = $row + 2;
            }
            $row = $x->section($ws, $last + 2, self::s('site_failstudents_title'), 5);
            $row = $x->paragraph($ws, $row, self::s('site_failstudents_doc'), 5);
            $rows = self::failstudent_rows($p);
            $x->table($ws, $row, self::failstudent_header(), $rows);
            if (!$rows) {
                $x->paragraph($ws, $row + 2, self::s('rep_none'), 4);
            }
            $x->widths($ws, 7, 30);
        }

        // Courses with most risk.
        $ws = $x->sheet(self::s('site_sheet_subjects'));
        $row = $x->heading($ws, self::s('site_subjects'), [$asof, self::s('site_subjects_desc', sitestats::MINSTUDENTS)]);
        $rows = array_map(fn($c) => [$c['short'], $c['name'], $c['year'], $c['students'],
            ...helper::risk_pcts($c['high'], $c['medium'], $c['students']), $c['high'], $c['medium']], $p['subjects']);
        [$head, $first, $last] = $x->table($ws, $row, [self::s('rep_col_short'), self::s('global_xl_coursename'),
            self::s('site_col_year'), get_string('students'), self::s('rep_pct_high'), self::s('rep_pct_medium'),
            self::s('guide_kpi_high'), self::s('guide_kpi_medium')], $rows);
        if ($last >= $first) {
            $x->chart(
                $ws,
                'stacked',
                self::s('site_chart_subjects'),
                $head,
                $first,
                $last,
                1,
                [5, 6],
                'A' . ($last + 3),
                'H' . ($last + 3 + max(14, 2 * count($rows))),
                ['C8372D', 'E8A317']
            );
        } else {
            $x->paragraph($ws, $row + 2, self::s('pan_nodata'), 4);
        }
        $x->widths($ws, 8, 40);

        // Evolution.
        $ws = $x->sheet(self::s('rep_sheet_evolution'));
        $row = $x->heading($ws, self::s('rep_evolution'), [$asof, self::s('site_evolution_desc')]);
        $rows = array_map(fn($e) => [self::date($e['date']), $e['high'], $e['medium'], $e['other']], $p['evolution']);
        [$head, $first, $last] = $x->table($ws, $row, [self::s('rep_col_week'), helper::level_name(calculator::LEVEL_HIGH),
            helper::level_name(calculator::LEVEL_MEDIUM), self::s('pan_other')], $rows);
        if ($last > $first) {
            $x->chart(
                $ws,
                'line',
                self::s('rep_chart_evolution'),
                $head,
                $first,
                $last,
                1,
                [2, 3],
                'F' . $row,
                'N' . ($row + 18),
                ['C8372D', 'E8A317']
            );
        } else {
            $x->paragraph($ws, $row + 2, self::s('rep_noevolution'), 4);
        }
        $x->widths($ws, 4, 25);
    }

    /**
     * PDF of the site overview: figures, risk per year (with coordinators and groups without tutor), courses with most risk
     * and evolution, to take to a meeting.
     *
     * @param array $p From sitestats::panorama().
     * @return string PDF content.
     */
    public static function pdf(array $p): string {
        $title = self::s('site_pdf_title');
        $h3 = fn($text) => '<h3 style="color:#0f6a73">' . s($text) . '</h3>';
        $note = fn($text) => '<div style="font-size:8pt;color:#5f6b7a">' . s($text) . '</div>';
        $html = '<h2 style="color:#0f6a73">' . s($title) . '</h2>';
        $html .= '<div style="color:#5f6b7a;font-size:9pt">' . s(self::s('xl_generated', self::date(time()))) . '<br/>'
            . s(self::asof($p)) . '</div>';
        if (!$p['date']) {
            return guidereports::pdf_document($title, $html);
        }
        $site = $p['site'] ?? ['students' => 0, 'high' => 0, 'medium' => 0, 'unattended' => -1];
        $kpis = [[$site['students'], self::s('rep_kpi_students')], [$site['high'], self::s('guide_kpi_high')],
            [$site['medium'], self::s('guide_kpi_medium')], [max(0, $site['unattended']), self::s('guide_kpi_unattended')]];
        if (self::has_failed($p)) {
            $kpis[] = [$site['failing'], self::s('guide_kpi_failing')];
            $kpis[] = [$site['failing2'], self::s('site_col_failing2')];
        }
        $html .= '<br/><table cellpadding="4" border="1" style="border-color:#c9d0d8"><tr>';
        foreach ($kpis as [$value, $label]) {
            $html .= '<td align="center"><span style="font-size:16pt;font-weight:bold">' . $value . '</span><br/>'
                . '<span style="font-size:8pt">' . s($label) . '</span></td>';
        }
        $html .= '</tr></table>';
        $legend = guidereports::pdf_legend();

        if ($p['years']) {
            $html .= $h3(self::s('site_years')) . $note(self::s('site_years_doc'));
            $bars = array_map(fn($y) => $y['nodata'] ? ''
                : guidereports::bar($y['high'], $y['medium'], $y['students']), $p['years']);
            $pct = fn($v) => is_int($v) ? $v . ' %' : $v;
            $pcts = fn($r) => [$r[0], $r[1], $r[2], $pct($r[3]), $pct($r[4]), $pct($r[5]), $r[6], $r[7], $r[8], $r[9],
                $r[10]];
            $rows = array_map($pcts, self::year_rows($p));
            $html .= guidereports::htable_bars(
                array_merge(self::year_header(), [self::s('pan_title')]),
                $rows,
                $bars,
                [10, 11, 7, 6, 6, 6, 8, 7, 9, 9, 9, 12]
            ) . $legend;
            // The courses and the evolution, on the next page: the first one is kept to compare the years.
            $html .= '<br pagebreak="true"/>';
        }

        $html .= $h3(self::s('site_subjects')) . $note(self::s('site_subjects_desc', sitestats::MINSTUDENTS));
        if ($p['subjects']) {
            $rows = array_map(fn($c) => [$c['short'], $c['name'], $c['year'], $c['students'], $c['high'], $c['medium'],
                self::pct($c['high'] + $c['medium'], $c['students']) . ' %'], $p['subjects']);
            $bars = array_map(fn($c) => guidereports::bar($c['high'], $c['medium'], $c['students']), $p['subjects']);
            $html .= guidereports::htable_bars(
                [self::s('rep_col_short'), self::s('global_xl_coursename'), self::s('site_col_year'), get_string('students'),
                self::s('guide_kpi_high'), self::s('guide_kpi_medium'), self::s('rep_pct_risk'), self::s('pan_title')],
                $rows,
                $bars,
                [10, 20, 11, 8, 7, 7, 8, 29]
            ) . $legend;
        } else {
            $html .= '<p>' . s(self::s('pan_nodata')) . '</p>';
        }

        if (self::has_failed($p)) {
            $html .= '<br pagebreak="true"/>' . $h3(self::s('site_failsubjects'))
                . $note(self::s('site_failsubjects_desc', sitestats::MINSTUDENTS));
            $rows = self::failsubject_rows($p);
            $html .= $rows ? guidereports::htable(self::failsubject_header(), $rows, [10, 26, 14, 9, 14, 15, 12])
                : '<p>' . s(self::s('pan_nodata')) . '</p>';
            $html .= $h3(self::s('site_failstudents_title')) . $note(self::s('site_failstudents_doc'));
            $rows = self::failstudent_rows($p);
            $html .= $rows ? guidereports::htable(self::failstudent_header(), $rows, [26, 12, 14, 8, 40])
                : '<p>' . s(self::s('rep_none')) . '</p>';
            $html .= '<br pagebreak="true"/>';
        }

        $html .= $h3(self::s('rep_evolution')) . $note(self::s('site_evolution_desc'));
        if (count($p['evolution']) < 2) {
            return guidereports::pdf_document($title, $html . '<p>' . s(self::s('rep_noevolution')) . '</p>');
        }
        // Same scale for all the weeks: the one with most students at risk takes the whole width.
        $max = max(array_map(fn($e) => $e['high'] + $e['medium'], $p['evolution'])) ?: 1;
        $rows = array_map(fn($e) => [self::date($e['date']), $e['high'], $e['medium']], $p['evolution']);
        $bars = array_map(fn($e) => guidereports::bar($e['high'], $e['medium'], $max, 'FFFFFF'), $p['evolution']);
        $html .= guidereports::htable_bars([self::s('rep_col_week'), helper::level_name(calculator::LEVEL_HIGH),
            helper::level_name(calculator::LEVEL_MEDIUM), self::s('rep_chart_evolution')], $rows, $bars, [14, 9, 9, 68]);
        return guidereports::pdf_document($title, $html);
    }
}
