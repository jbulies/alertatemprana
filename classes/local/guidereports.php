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
 * Informes del profesor guía (una brigada) y del jefe de año (todas las brigadas de su año), en Excel y PDF.
 *
 * Los datos son los del momento en que se genera el informe (la fecha queda impresa) y salen de los mismos
 * resultados que ven el guía y el jefe de año en su pestaña.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guidereports {
    /**
     * Asignación provisional para quien saca el informe sin estar nombrado (administrador o gestor).
     *
     * @param string $role guides::ROLE_GUIDE (con la cohorte) o guides::ROLE_COORDINATOR (con la categoría).
     * @param int $targetid
     * @return \stdClass
     */
    public static function target(string $role, int $targetid): \stdClass {
        return (object) ['id' => 0, 'role' => $role, 'userid' => 0, 'timestart' => 0, 'timeend' => 0, 'name' => '',
            'cohortid' => $role === guides::ROLE_GUIDE ? $targetid : 0,
            'categoryid' => $role === guides::ROLE_GUIDE ? guides::cohort_category($targetid) : $targetid];
    }

    /**
     * Puede sacar el informe de esa categoría (o de una de sus brigadas) sin estar nombrado en ella:
     * quien ve todos los cursos, quien nombra en todo el sitio o el jefe de año de esa categoría.
     *
     * @param int $categoryid
     * @return bool
     */
    public static function can_report_category(int $categoryid): bool {
        global $USER;
        if (guides::can_view_all() || guides::can_manage_all()) {
            return true;
        }
        foreach (guides::active((int) $USER->id) as $a) {
            if ($a->role === guides::ROLE_COORDINATOR && (int) $a->categoryid === $categoryid) {
                return true;
            }
        }
        return false;
    }

    /**
     * Vista de un año para quien no está nombrado jefe de ese año (la dirección): solo si el año tiene brigadas y el
     * usuario actual puede sacar su informe.
     *
     * @param int $categoryid
     * @return \stdClass|null Asignación provisional del año, o null si no puede verlo.
     */
    public static function year_view(int $categoryid): ?\stdClass {
        if ($categoryid <= 0 || !guides::category_cohorts($categoryid) || !self::can_report_category($categoryid)) {
            return null;
        }
        return self::target(guides::ROLE_COORDINATOR, $categoryid);
    }

    /**
     * Nombres de los profesores guía vigentes de cada cohorte.
     *
     * @param int[] $cohortids
     * @return string[] cohortid => nombres
     */
    public static function cohort_guides(array $cohortids): array {
        return self::current_names(guides::ROLE_GUIDE, 'cohortid', $cohortids);
    }

    /**
     * Nombres de las personas vigentes en un papel, por destino.
     *
     * @param string $role
     * @param string $field cohortid o categoryid.
     * @param int[] $ids
     * @return string[] id => nombres separados por comas
     */
    private static function current_names(string $role, string $field, array $ids): array {
        global $DB;
        if (!$ids) {
            return [];
        }
        $now = time();
        [$in, $params] = $DB->get_in_or_equal(array_map('intval', $ids), SQL_PARAMS_NAMED, 'id');
        $records = $DB->get_records_select(
            'local_alertatemprana_guide',
            "role = :role AND $field $in AND timestart <= :now1 AND (timeend = 0 OR timeend >= :now2)",
            $params + ['role' => $role, 'now1' => $now, 'now2' => $now],
            'timestart ASC, id ASC'
        );
        $users = $records ? $DB->get_records_list('user', 'id', array_unique(array_column($records, 'userid'))) : [];
        $out = [];
        foreach ($records as $r) {
            if (isset($users[$r->userid])) {
                $out[(int) $r->$field][] = fullname($users[$r->userid]);
            }
        }
        return array_map(fn($names) => implode(', ', array_unique($names)), $out);
    }

    /**
     * Datos del informe, comunes al Excel y al PDF.
     *
     * @param \stdClass $a Asignación (real o la de target()).
     * @return array
     */
    public static function build(\stdClass $a): array {
        global $DB, $USER;
        $year = $a->role === guides::ROLE_COORDINATOR;
        $data = guideviews::brigade_data($a);
        $mode = guides::grades_mode_for_user();
        $category = \core_course_category::get((int) $a->categoryid, IGNORE_MISSING, true);
        $categoryname = $category ? $category->get_nested_name(false) : '';

        // Brigadas del informe: la del guía o todas las de la categoría (aunque no tengan estudiantes).
        if ($year) {
            $cohorts = guides::brigade_cohorts((int) $a->categoryid);
        } else {
            $cohorts = $DB->get_records('cohort', ['id' => $a->cohortid], '', 'id, name, idnumber');
        }
        $cohortnames = array_map(fn($c) => format_string($c->name), $cohorts);
        $guidenames = self::cohort_guides(array_keys($cohorts));

        if ($year) {
            $title = get_string('rep_title_year', 'local_alertatemprana', format_string($category ? $category->name : $a->name));
            $people = self::current_names(guides::ROLE_COORDINATOR, 'categoryid', [(int) $a->categoryid]);
            $who = get_string('guide_role_coordinator', 'local_alertatemprana') . ': '
                . ($people[(int) $a->categoryid] ?? get_string('rep_nobody', 'local_alertatemprana'));
        } else {
            $title = get_string('rep_title_brigade', 'local_alertatemprana', $cohortnames[(int) $a->cohortid] ?? $a->name);
            $who = get_string('guide_role_guide', 'local_alertatemprana') . ': '
                . ($guidenames[(int) $a->cohortid] ?? get_string('rep_nobody', 'local_alertatemprana'));
        }
        $generated = get_string('rep_generated', 'local_alertatemprana', (object) [
            'date' => userdate(time(), get_string('strftimedatetimeshort', 'langconfig')),
            'user' => fullname($USER),
        ]);
        $lines = array_values(array_filter([$categoryname, $who, $generated,
            get_string('rep_grades_' . $mode, 'local_alertatemprana')]));

        $showfailed = $mode !== 'levels';
        $kpi = ['students' => count($data), 'high' => 0, 'medium' => 0];
        if ($showfailed) {
            $kpi += ['failing' => 0, 'failed' => 0];
        }
        $kpi += ['exp' => 0, 'overdue' => 0, 'unattended' => 0];
        // Estudiantes con algo desaprobado, de más a menos evaluaciones desaprobadas (para llevar a una reunión).
        $failedlist = [];
        $students = [];
        $evals = [];
        $high = [];
        // Avisos de los profesores en las dos últimas semanas.
        $recent = guidenotes::recent_notices(array_keys($data), time() - 14 * DAYSECS);
        foreach ($data as $uid => $d) {
            $notices = (int) ($recent[$uid] ?? 0);
            $u = $d['user'];
            $bid = (int) $d['cohortid'];
            $bname = $cohortnames[$bid] ?? '';
            $level = $d['maxlevel'];
            $kpi['high'] += $level === calculator::LEVEL_HIGH ? 1 : 0;
            $kpi['medium'] += $level === calculator::LEVEL_MEDIUM ? 1 : 0;
            $kpi['exp'] += $d['exp'] > 0 ? 1 : 0;
            $kpi['overdue'] += $d['overdue'] > 0 ? 1 : 0;
            $kpi['unattended'] += $d['unattended'] ? 1 : 0;
            if ($showfailed) {
                $kpi['failing'] += $d['failing'] > 0 ? 1 : 0;
                $kpi['failed'] += $d['failed'] > 0 ? 1 : 0;
            }
            $risk = [];
            $failing = [];
            $detail = [];
            foreach ($d['courses'] as $c) {
                // Con la alerta descartada, la asignatura no cuenta como riesgo.
                if ($c['level'] >= calculator::LEVEL_MEDIUM && $c['dismissed'] === '') {
                    $risk[] = $c['shortname'] . ' (' . helper::level_name($c['level']) . ')';
                }
                foreach ($c['evals'] as $e) {
                    $evals[] = [$u->lastname, $u->firstname, $bname, $c['shortname'], $e['name'], $e['category'] ?? '',
                        $e['result'], $e['pass'], $e['time'] ? self::date($e['time']) : ''];
                }
                $total = !empty($c['total']['failing'])
                    ? self::s($c['total']['final'] ? 'guide_total_final' : 'guide_total', $c['total']['text']) : '';
                if ($total !== '') {
                    $failing[] = $c['shortname'] . ' (' . $total . ')';
                }
                if ($c['failed'] || $total !== '') {
                    $nfailed = '';
                    if ($c['failed']) {
                        $nfailed = self::s($c['failed'] === 1 ? 'rep_failed_one' : 'rep_failed_n', $c['failed']);
                    }
                    $parts = array_filter([$nfailed, $total]);
                    $detail[] = [$c['failed'], $c['shortname'] . ': ' . implode(', ', $parts)
                        . ($c['evals'] ? ' — ' . implode(', ', array_column($c['evals'], 'name')) : '')];
                }
            }
            if ($detail) {
                usort($detail, fn($x, $y) => $y[0] <=> $x[0]);
                $failedlist[] = ['name' => $u->lastname . ', ' . $u->firstname, 'brigade' => $bname, 'failed' => $d['failed'],
                    'failing' => $d['failing'], 'detail' => implode("\n", array_column($detail, 1))];
            }
            $row = [
                'lastname' => $u->lastname,
                'firstname' => $u->firstname,
                'brigade' => $bname,
                'level' => $level,
                'levelname' => $level >= 0 ? helper::level_name($level) : get_string('guide_nocourses', 'local_alertatemprana'),
                'risk' => implode(', ', $risk),
                'ncourses' => count($d['courses']),
                'failed' => $d['failed'],
                'failing' => implode(', ', $failing),
                'status' => $d['status'] !== null ? helper::status_name($d['status']) : '',
                'unattended' => implode(', ', $d['unattended']),
                'exp' => $d['exp'],
                'pending' => $d['pending'],
                'overdue' => $d['overdue'],
                'notices' => $notices,
            ];
            $students[] = $row;
            if ($level === calculator::LEVEL_HIGH) {
                $high[] = $row;
            }
        }

        // Brigadas y asignaturas: las mismas cifras que el panorama de la pestaña.
        $brig = panorama::brigades($data, $cohortnames, $guidenames, $recent);
        $subjects = panorama::subjects($data);
        foreach ($subjects as &$s) {
            arsort($s['bybrigade']);
            $s['top'] = implode(', ', array_map(
                fn($bid, $n) => ($cohortnames[$bid] ?? '?') . ' (' . $n . ')',
                array_keys($s['bybrigade']),
                $s['bybrigade']
            ));
        }
        unset($s);

        usort($failedlist, fn($x, $y) => ($y['failing'] <=> $x['failing']) ?: ($y['failed'] <=> $x['failed'])
            ?: strcmp($x['name'], $y['name']));

        return [
            'year' => $year,
            'title' => $title,
            'lines' => $lines,
            'category' => $category ? format_string($category->name) : '',
            'filename' => clean_filename(str_replace(' ', '_', $title) . '_' . userdate(time(), '%Y%m%d', 99, false)),
            'showfailed' => $showfailed,
            'failrows' => $showfailed ? guideviews::failed_by_subject($data) : [],
            'failedlist' => $failedlist,
            'kpi' => $kpi,
            'students' => $students,
            'high' => $high,
            'evals' => $evals,
            'measures' => self::measures(array_keys($data), $data, $cohortnames),
            'brigades' => array_values($brig),
            'cohortnames' => $cohortnames,
            'subjects' => array_values($subjects),
            'subjectcohorts' => array_map(fn($s) => $s['bybrigade'], array_values($subjects)),
            'evolution' => panorama::evolution(array_keys($data)),
        ];
    }

    /**
     * Medidas pendientes de los estudiantes, de cualquier curso.
     *
     * @param int[] $uids
     * @param array $data De guideviews::brigade_data().
     * @param string[] $cohortnames
     * @return array[]
     */
    private static function measures(array $uids, array $data, array $cohortnames): array {
        global $DB;
        if (!$uids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($uids, SQL_PARAMS_NAMED, 'u');
        $sql = "SELECT m.id, m.userid, m.mtype, m.measure, m.duedate, c.shortname
                  FROM {local_alertatemprana_med} m
                  JOIN {course} c ON c.id = m.courseid
                 WHERE m.outcome = :pending AND m.userid $in
              ORDER BY m.duedate, m.id";
        $today = usergetmidnight(time());
        $out = [];
        foreach ($DB->get_records_sql($sql, $params + ['pending' => 'pending']) as $m) {
            $u = $data[(int) $m->userid]['user'];
            $overdue = (int) $m->duedate > 0 && (int) $m->duedate < $today;
            $out[] = [$u->lastname, $u->firstname, $cohortnames[(int) $data[(int) $m->userid]['cohortid']] ?? '',
                format_string($m->shortname), get_string('mtype_' . $m->mtype, 'local_alertatemprana'),
                shorten_text(trim(strip_tags($m->measure)), 200), self::date((int) $m->duedate),
                $overdue ? get_string('yes') : ''];
        }
        return $out;
    }

    /**
     * Fecha corta.
     *
     * @param int $time
     * @return string
     */
    private static function date(int $time): string {
        return $time > 0 ? userdate($time, get_string('strftimedatefullshort', 'langconfig')) : '';
    }

    /**
     * Texto de una cadena del plugin.
     *
     * @param string $key
     * @param mixed $a
     * @return string
     */
    private static function s(string $key, $a = null): string {
        return get_string($key, 'local_alertatemprana', $a);
    }

    /**
     * Porcentaje entero (vacío si no hay base).
     *
     * @param int $n
     * @param int $total
     * @return int|string
     */
    private static function pct(int $n, int $total) {
        return $total > 0 ? (int) round(100 * $n / $total) : '';
    }

    /**
     * Fila de la tabla «Por brigada».
     *
     * @param array $b
     * @return array
     */
    private static function brigade_row(array $b): array {
        // Vacío si no hay estudiantes, como los demás porcentajes del informe.
        [$hpct, $mpct] = $b['students'] > 0 ? helper::risk_pcts($b['high'], $b['medium'], $b['students']) : ['', ''];
        return [$b['name'], $b['guide'] !== '' ? $b['guide'] : self::s('guide_noguide'), $b['students'], $b['high'], $hpct,
            $b['medium'], $mpct, $b['exp'],
            $b['overdue'], $b['unattended'], $b['notices']];
    }

    /**
     * Encabezado de la tabla «Por brigada».
     *
     * @return string[]
     */
    private static function brigade_header(): array {
        return [self::s('csv_groups'), self::s('guide_role_guide'), self::s('students'), self::s('guide_kpi_high'),
            self::s('rep_pct_high'), self::s('guide_kpi_medium'), self::s('rep_pct_medium'), self::s('guide_kpi_exp'),
            self::s('guide_kpi_overdue'), self::s('guide_kpi_unattended'), self::s('rep_col_notices')];
    }

    /**
     * Fila de la tabla «Por asignatura».
     *
     * @param array $s
     * @param bool $showfailed
     * @return array
     */
    private static function subject_row(array $s, bool $showfailed): array {
        $row = [$s['short'], $s['name'], $s['students'], $s['high'], $s['medium'],
            self::pct($s['high'] + $s['medium'], $s['students'])];
        if ($showfailed) {
            $row[] = $s['failed'];
        }
        return $row;
    }

    /**
     * Encabezado de la tabla «Por asignatura».
     *
     * @param bool $showfailed
     * @return string[]
     */
    private static function subject_header(bool $showfailed): array {
        $header = [self::s('rep_col_short'), self::s('rep_col_subject'), self::s('rep_col_yearstudents'),
            self::s('guide_kpi_high'), self::s('guide_kpi_medium'), self::s('rep_pct_risk')];
        if ($showfailed) {
            $header[] = self::s('rep_col_failedevals');
        }
        return $header;
    }

    /**
     * Fila de la tabla «Desaprobado por asignatura».
     *
     * @param array $f De guideviews::failed_by_subject().
     * @return array
     */
    private static function fail_row(array $f): array {
        return [$f['short'], $f['fullname'], $f['students'], $f['withfailed'], $f['withfailedpct'], $f['failed3'],
            self::failing_cell($f), $f['top']];
    }

    /**
     * Celda «Con el total desaprobado» de una asignatura: la cifra, o por qué no la hay.
     *
     * @param array $f Fila de guideviews::failed_by_subject().
     * @return int|string
     */
    private static function failing_cell(array $f) {
        if ($f['pending']) {
            return self::s($f['pendingerror'] ? 'pan_fail_error' : 'pan_fail_pending');
        }
        return $f['nototal'] ? $f['failing'] . ' (' . self::s('pan_fail_nototal', $f['nototal']) . ')' : $f['failing'];
    }

    /**
     * Encabezado de la tabla «Desaprobado por asignatura».
     *
     * @return string[]
     */
    private static function fail_header(): array {
        return [self::s('rep_col_short'), self::s('rep_col_subject'), self::s('students'), self::s('pan_fail_withfailed'),
            self::s('rep_col_pct'), self::s('pan_fail_three'), self::s('pan_fail_failing'), self::s('pan_fail_topcol')];
    }

    /**
     * Libro de Excel del informe.
     *
     * @param array $r De build().
     * @return xlsx
     */
    public static function xlsx(array $r): xlsx {
        $x = new xlsx($r['title']);

        // Resumen.
        $ws = $x->sheet(self::s('rep_sheet_summary'));
        $row = $x->heading($ws, $r['title'], $r['lines']);
        $kpis = [];
        foreach ($r['kpi'] as $key => $value) {
            $kpis[] = [self::s($key === 'students' ? 'rep_kpi_students' : 'guide_kpi_' . $key), $value];
        }
        [, , $last] = $x->table($ws, $row, [self::s('rep_col_indicator'), self::s('rep_col_value')], $kpis);
        $row = $last + 2;
        $row = $x->paragraph($ws, $row, self::s($r['year'] ? 'rep_note_year' : 'rep_note_brigade'), 6);
        $x->widths($ws, 2, 60);

        if ($r['year']) {
            // Por brigada, con gráfico de estudiantes en riesgo.
            $ws = $x->sheet(self::s('rep_sheet_brigades'));
            $row = $x->heading($ws, self::s('rep_bybrigade'), [$r['category']]);
            $rows = array_map([self::class, 'brigade_row'], $r['brigades']);
            [$head, $first, $last] = $x->table($ws, $row, self::brigade_header(), $rows);
            if ($last >= $first) {
                $x->traffic($ws, 'E' . $first . ':E' . $last, 10, 25, true);
                foreach ($r['brigades'] as $i => $b) {
                    if ($b['guide'] === '') {
                        $ws->getStyle('B' . ($first + $i))->getFont()->setBold(true)->getColor()->setRGB('C8372D');
                    }
                }
                $x->statrow($ws, $last + 1, self::s('rep_total'), 'SUM', [3, 4, 6, 8, 9, 10, 11], $first, $last, '0');
                $x->widths($ws, 11, 30);
                $x->chart(
                    $ws,
                    'stacked',
                    self::s('rep_chart_brigades'),
                    $head,
                    $first,
                    $last,
                    1,
                    [4, 6],
                    'A' . ($last + 4),
                    'H' . ($last + 22),
                    ['C8372D', 'E8A317']
                );
            }
        }

        // Por asignatura (en el del año, con el reparto por brigada de los estudiantes en riesgo), con gráfico.
        $ws = $x->sheet(self::s('rep_sheet_subjects'));
        $row = $x->heading($ws, self::s('rep_bysubject'), [$r['year'] ? $r['category'] : $r['title'],
            self::s($r['year'] ? 'rep_bysubject_help' : 'pan_subjects_desc')]);
        $header = self::subject_header($r['showfailed']);
        $bids = $r['year'] ? array_keys($r['cohortnames']) : [];
        foreach ($bids as $bid) {
            $header[] = $r['cohortnames'][$bid];
        }
        $rows = [];
        foreach ($r['subjects'] as $i => $s) {
            $line = self::subject_row($s, $r['showfailed']);
            foreach ($bids as $bid) {
                $line[] = (int) ($r['subjectcohorts'][$i][$bid] ?? 0);
            }
            $rows[] = $line;
        }
        [$head, $first, $last] = $x->table($ws, $row, $header, $rows);
        if ($last >= $first) {
            $x->traffic($ws, 'F' . $first . ':F' . $last, 15, 30, true);
            $x->chart(
                $ws,
                'stacked',
                self::s('rep_chart_subjects'),
                $head,
                $first,
                $last,
                1,
                [4, 5],
                'A' . ($last + 3),
                'H' . ($last + 3 + max(14, 2 * count($rows))),
                ['C8372D', 'E8A317']
            );
        }
        $x->widths($ws, count($header), 40);

        // Evolución semanal, con gráfico.
        $ws = $x->sheet(self::s('rep_sheet_evolution'));
        $row = $x->heading($ws, self::s('rep_evolution'), [$r['title'], self::s('rep_evolution_help')]);
        $rows = array_map(fn($p) => [self::date($p['date']), $p['high'], $p['medium'], $p['other']], $r['evolution']);
        [$head, $first, $last] = $x->table($ws, $row, [self::s('rep_col_week'),
            helper::level_name(calculator::LEVEL_HIGH), helper::level_name(calculator::LEVEL_MEDIUM),
            self::s('pan_other')], $rows);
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
        } else if (!$rows) {
            $x->paragraph($ws, $row + 2, self::s('rep_noevolution'), 4);
        }
        $x->widths($ws, 4, 25);

        if ($r['year']) {
            // Estudiantes en riesgo alto.
            $ws = $x->sheet(self::s('rep_sheet_high'));
            $row = $x->heading($ws, self::s('rep_high'), [$r['category']]);
            $x->table($ws, $row, [get_string('lastname'), get_string('firstname'), self::s('csv_groups'),
                self::s('global_col_risk'), self::s('guide_col_case')], array_map(
                    fn($s) => [$s['lastname'], $s['firstname'], $s['brigade'], $s['risk'], $s['status']],
                    $r['high']
                ));
            $x->widths($ws, 5, 60);
        }

        // Estudiantes.
        $ws = $x->sheet(self::s('rep_sheet_students'));
        $row = $x->heading($ws, self::s('rep_students'), [$r['title']]);
        $header = [get_string('lastname'), get_string('firstname')];
        if ($r['year']) {
            $header[] = self::s('csv_groups');
        }
        $header = array_merge($header, [self::s('col_risk'), self::s('global_col_risk'), self::s('rep_col_ncourses')]);
        if ($r['showfailed']) {
            $header[] = self::s('rep_col_failedevals');
            $header[] = self::s('rep_col_failing');
        }
        $header = array_merge($header, [self::s('guide_col_case'), self::s('rep_col_unattended'), self::s('rep_col_exp'),
            self::s('rep_col_pending'), self::s('rep_col_overdue'), self::s('rep_col_notices')]);
        $rows = [];
        foreach ($r['students'] as $s) {
            $line = [$s['lastname'], $s['firstname']];
            if ($r['year']) {
                $line[] = $s['brigade'];
            }
            $line = array_merge($line, [$s['levelname'], $s['risk'], $s['ncourses']]);
            if ($r['showfailed']) {
                $line[] = $s['failed'];
                $line[] = $s['failing'];
            }
            $rows[] = array_merge($line, [$s['status'], $s['unattended'], $s['exp'], $s['pending'], $s['overdue'],
                $s['notices']]);
        }
        [, $first] = $x->table($ws, $row, $header, $rows);
        $levelcol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($r['year'] ? 4 : 3);
        foreach ($r['students'] as $i => $s) {
            $x->level_fill($ws, $levelcol . ($first + $i), $s['level']);
        }
        $ws->freezePane('C' . $first);
        $x->widths($ws, count($header), 45);

        // Lo desaprobado: por asignatura y por estudiante, y el detalle de cada evaluación.
        if ($r['showfailed']) {
            $ws = $x->sheet(self::s('rep_sheet_fail'));
            $row = $x->heading($ws, self::s('pan_fail'), [$r['title'], self::s('rep_fail_help')]);
            [, , $last] = $x->table($ws, $row, self::fail_header(), array_map([self::class, 'fail_row'], $r['failrows']));
            $row = $x->section($ws, $last + 2, self::s('rep_failedlist'), 5);
            $header = [self::s('col_student')];
            if ($r['year']) {
                $header[] = self::s('csv_groups');
            }
            $header = array_merge($header, [self::s('rep_col_failedevals'), self::s('rep_col_failingn'),
                self::s('rep_col_faildetail')]);
            $rows = [];
            foreach ($r['failedlist'] as $f) {
                $rows[] = array_merge([$f['name']], $r['year'] ? [$f['brigade']] : [], [$f['failed'], $f['failing'], $f['detail']]);
            }
            [, $first, $last] = $x->table($ws, $row, $header, $rows);
            if ($last >= $first) {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($header));
                $ws->getStyle($col . $first . ':' . $col . $last)->getAlignment()->setWrapText(true);
            }
            $x->widths($ws, count($header), 90);

            $ws = $x->sheet(self::s('rep_sheet_evals'));
            $row = $x->heading($ws, self::s('rep_col_failedevals'), [$r['title'], self::s('rep_evals_help')]);
            $x->table($ws, $row, [get_string('lastname'), get_string('firstname'), self::s('csv_groups'), self::s('rep_col_short'),
                self::s('rep_col_eval'), self::s('rep_col_evalcat'), self::s('rep_col_result'), self::s('rep_col_pass'),
                self::s('rep_col_date')], $r['evals']);
            $x->widths($ws, 9, 45);
        }

        // Medidas pendientes.
        $ws = $x->sheet(self::s('rep_sheet_measures'));
        $row = $x->heading($ws, self::s('rep_measures'), [$r['title']]);
        $x->table(
            $ws,
            $row,
            [get_string('lastname'), get_string('firstname'), self::s('csv_groups'), self::s('rep_col_short'),
            self::s('rep_col_mtype'), self::s('rep_col_measure'), self::s('rep_col_due'), self::s('rep_col_isoverdue')],
            $r['measures']
        );
        $x->widths($ws, 8, 60);
        return $x;
    }

    /**
     * Tabla HTML para el PDF.
     *
     * @param string[] $header
     * @param array[] $rows
     * @param int[] $widths Anchos relativos.
     * @param array $shades Fila => color de fondo.
     * @return string
     */
    public static function htable(array $header, array $rows, array $widths, array $shades = []): string {
        $sum = array_sum($widths);
        $html = '<table border="1" cellpadding="3" cellspacing="0" width="100%" style="font-size:8pt;border-color:#c9d0d8">';
        $html .= '<thead><tr style="background-color:#0f6a73;color:#ffffff;font-weight:bold">';
        foreach ($header as $i => $h) {
            $html .= '<th width="' . round(100 * $widths[$i] / $sum, 2) . '%">' . s($h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $n => $row) {
            $html .= '<tr nobr="true">';
            foreach (array_values($row) as $i => $value) {
                $bg = $shades[$n][$i] ?? '';
                $html .= '<td width="' . round(100 * $widths[$i] / $sum, 2) . '%"' . ($bg ? ' bgcolor="#' . $bg . '"' : '')
                    . (is_int($value) ? ' align="center"' : '') . '>' . nl2br(s((string) $value)) . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table>';
    }

    /**
     * Barra apilada para el PDF (alto, medio y resto en proporción), dibujada con una tabla: sirve en cualquier visor
     * e impresora y no necesita imágenes.
     *
     * @param int $high
     * @param int $medium
     * @param int $total
     * @param string $rest Color del resto (verde: sin riesgo; blanco: espacio vacío de la escala).
     * @return string
     */
    public static function bar(int $high, int $medium, int $total, string $rest = '9FD4B3'): string {
        if ($total <= 0) {
            return '';
        }
        $parts = [[$high, 'C8372D'], [$medium, 'E8A317'], [max(0, $total - $high - $medium), $rest]];
        // Anchos enteros que suman exactamente 100 %.
        $widths = helper::percentages(array_column($parts, 0));
        $cells = '';
        foreach ($parts as $i => [$n, $color]) {
            if ($n > 0 && $widths[$i] > 0) {
                $cells .= '<td width="' . $widths[$i] . '%" bgcolor="#' . $color . '"'
                    . ' style="font-size:7pt;line-height:1.2">&nbsp;</td>';
            }
        }
        return '<table cellpadding="0" cellspacing="0" width="100%"><tr>' . $cells . '</tr></table>';
    }

    /**
     * Tabla HTML para el PDF cuya última columna es HTML ya preparado (la barra).
     *
     * @param string[] $header
     * @param array[] $rows
     * @param string[] $bars HTML de la última columna, por fila.
     * @param int[] $widths Anchos relativos (incluida la última columna).
     * @return string
     */
    public static function htable_bars(array $header, array $rows, array $bars, array $widths): string {
        $sum = array_sum($widths);
        $w = fn($i) => round(100 * $widths[$i] / $sum, 2);
        $html = '<table border="1" cellpadding="3" cellspacing="0" width="100%" style="font-size:8pt;border-color:#c9d0d8">';
        $html .= '<thead><tr style="background-color:#0f6a73;color:#ffffff;font-weight:bold">';
        foreach ($header as $i => $h) {
            $html .= '<th width="' . $w($i) . '%">' . s($h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        $last = count($header) - 1;
        foreach ($rows as $n => $row) {
            $html .= '<tr nobr="true">';
            foreach (array_values($row) as $i => $value) {
                $html .= '<td width="' . $w($i) . '%"' . (is_int($value) ? ' align="center"' : '') . '>'
                    . s((string) $value) . '</td>';
            }
            $html .= '<td width="' . $w($last) . '%">' . $bars[$n] . '</td></tr>';
        }
        return $html . '</tbody></table>';
    }

    /**
     * Leyenda de las barras del PDF: un cuadro de cada color con su nombre.
     *
     * @return string
     */
    public static function pdf_legend(): string {
        $legend = '<table cellpadding="2" style="font-size:8pt"><tr>';
        foreach (
            [['C8372D', helper::level_name(calculator::LEVEL_HIGH)], ['E8A317', helper::level_name(calculator::LEVEL_MEDIUM)],
            ['9FD4B3', self::s('pan_other')]] as [$color, $label]
        ) {
            $legend .= '<td width="2%" bgcolor="#' . $color . '">&nbsp;</td><td width="16%">' . s($label) . '</td>';
        }
        return $legend . '</tr></table>';
    }

    /**
     * Documento PDF apaisado (A4) con el HTML dado: el formato común de los informes.
     *
     * @param string $title
     * @param string $html
     * @return string Contenido del PDF.
     */
    public static function pdf_document(string $title, string $html): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $pdf = new \pdf('L', 'mm', 'A4', true, 'UTF-8');
        $pdf->SetCreator('Alerta temprana');
        $pdf->SetTitle($title);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 14);
        $pdf->SetFont('freesans', '', 9);
        $pdf->AddPage();
        $pdf->writeHTML($html, true, false, true, false, '');
        return $pdf->Output('', 'S');
    }

    /**
     * Sección «Panorama» del PDF: riesgo por asignatura, por brigada (año) y evolución semanal.
     *
     * @param array $r De build().
     * @return string
     */
    private static function pdf_panorama(array $r): string {
        $h3 = fn($key) => '<h3 style="color:#0f6a73">' . s(self::s($key)) . '</h3>';
        $note = fn($text) => '<div style="font-size:8pt;color:#5f6b7a">' . s($text) . '</div>';
        $legend = self::pdf_legend();
        $html = '';
        if ($r['year']) {
            $html .= $h3('pan_brigades') . $note(self::s('pan_brigades_desc'));
            $rows = [];
            $bars = [];
            foreach ($r['brigades'] as $b) {
                $rows[] = [$b['name'], $b['guide'] !== '' ? $b['guide'] : self::s('guide_noguide'), $b['students'],
                    ...($b['students'] > 0 ? helper::risk_pcts($b['high'], $b['medium'], $b['students']) : ['', ''])];
                $bars[] = self::bar($b['high'], $b['medium'], $b['students']);
            }
            $html .= self::htable_bars([self::s('csv_groups'), self::s('guide_role_guide'), self::s('students'),
                self::s('rep_pct_high'), self::s('rep_pct_medium'), self::s('pan_title')], $rows, $bars, [14, 20, 8, 9, 9, 40]);
            $html .= $legend;
        }
        $html .= $h3('pan_subjects') . $note(self::s('pan_subjects_desc'));
        $rows = [];
        $bars = [];
        foreach ($r['subjects'] as $s) {
            $rows[] = [$s['short'], $s['students'], $s['high'], $s['medium'], self::pct($s['high'] + $s['medium'], $s['students'])];
            $bars[] = self::bar($s['high'], $s['medium'], $s['students']);
        }
        $html .= $rows ? self::htable_bars([self::s('rep_col_short'), self::s('students'), self::s('guide_kpi_high'),
            self::s('guide_kpi_medium'), self::s('rep_pct_risk'), self::s('pan_title')], $rows, $bars, [16, 9, 9, 9, 9, 48])
            : '<p>' . s(self::s('pan_nodata')) . '</p>';
        $html .= $legend;

        $html .= $h3('rep_evolution') . $note(self::s('rep_evolution_help'));
        if (count($r['evolution']) < 2) {
            return $html . '<p>' . s(self::s('rep_noevolution')) . '</p>';
        }
        // Barras de la misma escala: la semana con más estudiantes en riesgo ocupa todo el ancho.
        $max = max(array_map(fn($p) => $p['high'] + $p['medium'], $r['evolution'])) ?: 1;
        $rows = [];
        $bars = [];
        foreach ($r['evolution'] as $p) {
            $rows[] = [self::date($p['date']), $p['high'], $p['medium']];
            $bars[] = self::bar($p['high'], $p['medium'], $max, 'FFFFFF');
        }
        return $html . self::htable_bars([self::s('rep_col_week'), helper::level_name(calculator::LEVEL_HIGH),
            helper::level_name(calculator::LEVEL_MEDIUM), self::s('rep_chart_evolution')], $rows, $bars, [14, 9, 9, 68]);
    }

    /**
     * PDF del informe: resumen y tablas principales, para imprimir o llevar a una reunión.
     *
     * @param array $r De build().
     * @return string
     */
    public static function pdf(array $r): string {
        $colors = [calculator::LEVEL_HIGH => 'F6C9C4', calculator::LEVEL_MEDIUM => 'FBE7B5', calculator::LEVEL_LOW => 'CDEBD8'];
        $html = '<h2 style="color:#0f6a73">' . s($r['title']) . '</h2>';
        $html .= '<div style="color:#5f6b7a;font-size:9pt">' . implode('<br/>', array_map('s', $r['lines'])) . '</div>';
        $kpis = [];
        foreach ($r['kpi'] as $key => $value) {
            $kpis[] = '<td align="center"><span style="font-size:16pt;font-weight:bold">' . $value . '</span><br/>'
                . '<span style="font-size:8pt">' . s(self::s($key === 'students' ? 'rep_kpi_students' : 'guide_kpi_' . $key))
                . '</span></td>';
        }
        $html .= '<br/><table cellpadding="4" border="1" style="border-color:#c9d0d8"><tr>' . implode('', $kpis)
            . '</tr></table>';
        $html .= self::pdf_panorama($r);

        if ($r['year']) {
            // El detalle empieza en página nueva: la primera queda como resumen visual para una reunión.
            $html .= '<br pagebreak="true"/>';
            $html .= '<h3 style="color:#0f6a73">' . s(self::s('rep_bybrigade')) . '</h3>';
            $rows = array_map([self::class, 'brigade_row'], $r['brigades']);
            $shades = [];
            foreach ($r['brigades'] as $i => $b) {
                if ($b['guide'] === '') {
                    $shades[$i][1] = 'F6C9C4';
                }
            }
            $html .= self::htable(self::brigade_header(), $rows, [13, 17, 8, 7, 6, 7, 6, 8, 9, 10, 9], $shades);

            $html .= '<h3 style="color:#0f6a73">' . s(self::s('rep_bysubject')) . '</h3>';
            $html .= '<div style="font-size:8pt;color:#5f6b7a">' . s(self::s('rep_bysubject_help')) . '</div>';
            $header = array_merge(self::subject_header($r['showfailed']), [self::s('rep_col_topbrigades')]);
            $rows = array_map(fn($s) => array_merge(self::subject_row($s, $r['showfailed']), [$s['top']]), $r['subjects']);
            $widths = $r['showfailed'] ? [9, 22, 8, 7, 7, 7, 9, 31] : [9, 24, 9, 8, 8, 8, 34];
            $html .= self::htable($header, $rows, $widths);

            $html .= '<h3 style="color:#0f6a73">' . s(self::s('rep_high')) . ' (' . count($r['high']) . ')</h3>';
            $rows = array_map(
                fn($s) => [$s['lastname'] . ', ' . $s['firstname'], $s['brigade'], $s['risk'], $s['status']],
                $r['high']
            );
            $html .= $rows ? self::htable([self::s('col_student'), self::s('csv_groups'), self::s('global_col_risk'),
                self::s('guide_col_case')], $rows, [25, 14, 45, 16]) : '<p>' . s(self::s('rep_none')) . '</p>';
        } else {
            $html .= '<br pagebreak="true"/>';
            $html .= '<h3 style="color:#0f6a73">' . s(self::s('rep_students')) . '</h3>';
            $header = [self::s('col_student'), self::s('col_risk'), self::s('global_col_risk')];
            $widths = [22, 9, 27];
            if ($r['showfailed']) {
                $header[] = self::s('rep_col_failedshort');
                $widths[] = 8;
            }
            $header = array_merge($header, [self::s('guide_col_case'), self::s('rep_col_exp'), self::s('rep_col_pending'),
                self::s('rep_col_overdue'), self::s('rep_col_noticesshort')]);
            $widths = array_merge($widths, [12, 7, 8, 7, 7]);
            $rows = [];
            $shades = [];
            foreach ($r['students'] as $i => $s) {
                $line = [$s['lastname'] . ', ' . $s['firstname'], $s['levelname'], $s['risk']];
                if ($r['showfailed']) {
                    $line[] = $s['failed'];
                }
                $rows[] = array_merge($line, [$s['status'], $s['exp'], $s['pending'], $s['overdue'], $s['notices']]);
                if (isset($colors[$s['level']])) {
                    $shades[$i][1] = $colors[$s['level']];
                }
            }
            $html .= $rows ? self::htable($header, $rows, $widths, $shades) : '<p>' . s(self::s('rep_none')) . '</p>';
        }

        if ($r['showfailed']) {
            // Lo desaprobado, en página aparte: la lista que se lleva a una reunión.
            $html .= '<br pagebreak="true"/>';
            $html .= '<h3 style="color:#0f6a73">' . s(self::s('pan_fail')) . '</h3>';
            $html .= '<div style="font-size:8pt;color:#5f6b7a">' . s(self::s('rep_fail_help')) . '</div>';
            $failrows = array_map([self::class, 'fail_row'], $r['failrows']);
            $widths = [9, 21, 8, 11, 6, 8, 10, 27];
            $html .= $failrows ? self::htable(self::fail_header(), $failrows, $widths) : '<p>' . s(self::s('rep_none')) . '</p>';
            $html .= '<h3 style="color:#0f6a73">' . s(self::s('rep_failedlist')) . ' (' . count($r['failedlist']) . ')</h3>';
            $header = [self::s('col_student')];
            $widths = [22];
            if ($r['year']) {
                $header[] = self::s('csv_groups');
                $widths[] = 10;
            }
            $header[] = self::s('rep_col_faildetail');
            $widths[] = $r['year'] ? 68 : 78;
            $rows = [];
            foreach ($r['failedlist'] as $f) {
                $rows[] = array_merge([$f['name']], $r['year'] ? [$f['brigade']] : [], [$f['detail']]);
            }
            $html .= $rows ? self::htable($header, $rows, $widths) : '<p>' . s(self::s('rep_none')) . '</p>';
        }

        return self::pdf_document($r['title'], $html);
    }
}
