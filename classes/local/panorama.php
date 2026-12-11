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
 * Panorama de una brigada o de un año: dónde se concentra el riesgo (por asignatura y por brigada) y cómo evoluciona.
 *
 * Lo usan la pestaña «Mi año / Mi brigada» y los informes en Excel y PDF, para que muestren las mismas cifras. Las
 * agregaciones salen de los datos que la pestaña ya calcula (guideviews::brigade_data); solo la evolución hace una
 * consulta propia, agrupada en la base de datos.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class panorama {
    /** @var int Semanas de la evolución. */
    public const WEEKS = 12;

    /** @var string[] Colores de alto, medio y resto (los de los niveles del plugin). */
    public const COLORS = ['#c8372d', '#e8a317', '#2f8f5b'];

    /**
     * Estudiantes de la brigada o del año en cada asignatura en marcha, por nivel. Con la alerta descartada la
     * asignatura no cuenta como riesgo. Primero las que tienen más estudiantes en riesgo.
     *
     * @param array $data De guideviews::brigade_data().
     * @return array[] Lista de [id, name, short, students, high, medium, failed, bybrigade (cohortid => en riesgo)]
     */
    public static function subjects(array $data): array {
        $subjects = [];
        foreach ($data as $d) {
            $bid = (int) $d['cohortid'];
            foreach ($d['courses'] as $c) {
                $atrisk = $c['level'] >= calculator::LEVEL_MEDIUM && $c['dismissed'] === '';
                $s = &$subjects[$c['id']];
                $s = $s ?? ['id' => (int) $c['id'], 'name' => $c['fullname'], 'short' => $c['shortname'], 'students' => 0,
                    'high' => 0, 'medium' => 0, 'failed' => 0, 'bybrigade' => []];
                $s['students']++;
                $s['high'] += $atrisk && $c['level'] === calculator::LEVEL_HIGH ? 1 : 0;
                $s['medium'] += $atrisk && $c['level'] === calculator::LEVEL_MEDIUM ? 1 : 0;
                $s['failed'] += $c['failed'];
                if ($atrisk) {
                    $s['bybrigade'][$bid] = ($s['bybrigade'][$bid] ?? 0) + 1;
                }
                unset($s);
            }
        }
        uasort($subjects, fn($x, $y) => ($y['high'] + $y['medium']) <=> ($x['high'] + $x['medium'])
            ?: $y['high'] <=> $x['high'] ?: strcmp($x['short'], $y['short']));
        return array_values($subjects);
    }

    /**
     * Cifras de cada brigada (todas las de la lista, aunque no tengan estudiantes).
     *
     * @param array $data De guideviews::brigade_data().
     * @param string[] $cohortnames cohortid => nombre.
     * @param string[] $guidenames cohortid => guías vigentes.
     * @param int[] $notices userid => avisos recientes.
     * @return array[] cohortid => [name, guide, students, high, medium, exp, overdue, unattended, failed, notices]
     */
    public static function brigades(array $data, array $cohortnames, array $guidenames, array $notices): array {
        $brig = [];
        foreach ($cohortnames as $cid => $name) {
            $brig[$cid] = ['name' => $name, 'guide' => $guidenames[$cid] ?? '', 'students' => 0, 'high' => 0,
                'medium' => 0, 'exp' => 0, 'overdue' => 0, 'unattended' => 0, 'failed' => 0, 'notices' => 0];
        }
        foreach ($data as $uid => $d) {
            $bid = (int) $d['cohortid'];
            if (!isset($brig[$bid])) {
                continue;
            }
            $b = &$brig[$bid];
            $b['students']++;
            $b['high'] += $d['maxlevel'] === calculator::LEVEL_HIGH ? 1 : 0;
            $b['medium'] += $d['maxlevel'] === calculator::LEVEL_MEDIUM ? 1 : 0;
            $b['exp'] += $d['exp'] > 0 ? 1 : 0;
            $b['overdue'] += $d['overdue'] > 0 ? 1 : 0;
            $b['unattended'] += $d['unattended'] ? 1 : 0;
            $b['failed'] += $d['failed'];
            $b['notices'] += (int) ($notices[$uid] ?? 0);
            unset($b);
        }
        return $brig;
    }

    /**
     * Evolución semanal: cuántos estudiantes estaban en riesgo alto y medio (su nivel más alto entre las asignaturas
     * con instantáneas ese día). Una consulta, agrupada en la base de datos.
     *
     * @param int[] $userids
     * @param int $weeks
     * @return array[] Lista de [date, high, medium, other], de la más antigua a la más reciente (una fecha por semana).
     */
    public static function evolution(array $userids, int $weeks = self::WEEKS): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        $since = usergetmidnight(time()) - ($weeks * 7) * DAYSECS;
        $byday = [];
        foreach (array_chunk(array_values($userids), 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'ev');
            $sql = "SELECT t.snapdate, t.lvl, COUNT(1) AS n
                      FROM (SELECT snapdate, userid, MAX(level) AS lvl
                              FROM {local_alertatemprana_snap}
                             WHERE userid $in AND snapdate >= :since
                          GROUP BY snapdate, userid) t
                  GROUP BY t.snapdate, t.lvl";
            foreach (helper::fetch($sql, $params + ['since' => $since]) as $row) {
                $byday[(int) $row->snapdate][(int) $row->lvl] = ($byday[(int) $row->snapdate][(int) $row->lvl] ?? 0)
                    + (int) $row->n;
            }
        }
        return self::weekly(array_map(fn($levels) => [
            'high' => $levels[calculator::LEVEL_HIGH] ?? 0,
            'medium' => $levels[calculator::LEVEL_MEDIUM] ?? 0,
            'other' => ($levels[calculator::LEVEL_LOW] ?? 0) + ($levels[calculator::LEVEL_NONE] ?? 0),
        ], $byday));
    }

    /**
     * Una fecha por semana: la más reciente de cada tramo de 7 días, contando hacia atrás desde la última.
     *
     * @param array[] $byday día => [high, medium, other]
     * @return array[] Lista de [date, high, medium, other], de la más antigua a la más reciente.
     */
    public static function weekly(array $byday): array {
        krsort($byday);
        $points = [];
        $limit = null;
        foreach ($byday as $day => $counts) {
            if ($limit !== null && $day > $limit) {
                continue;
            }
            $points[] = ['date' => (int) $day] + $counts;
            $limit = $day - 7 * DAYSECS;
        }
        return array_reverse($points);
    }

    /**
     * Gráfico de líneas de la evolución (riesgo alto y medio).
     *
     * @param array[] $points De evolution().
     * @return string HTML del gráfico ('' si hay menos de dos semanas).
     */
    public static function evolution_chart(array $points): string {
        if (count($points) < 2) {
            return '';
        }
        $chart = new \core\chart_line();
        $labels = array_map(fn($p) => userdate($p['date'], get_string('strftimedateshort', 'langconfig')), $points);
        foreach (['high' => calculator::LEVEL_HIGH, 'medium' => calculator::LEVEL_MEDIUM] as $key => $level) {
            $s = new \core\chart_series(helper::level_name($level), array_column($points, $key));
            $s->set_color(self::COLORS[$key === 'high' ? 0 : 1]);
            $chart->add_series($s);
        }
        $chart->set_labels($labels);
        $chart->get_yaxis(0, true)->set_min(0);
        $chart->set_legend_options(['position' => 'bottom']);
        return helper::chart($chart);
    }

    /** @var string[] Colores de las líneas de cada año (distinguibles también para daltónicos y en gris). */
    public const YEARCOLORS = ['#0e6f74', '#c8372d', '#6a4c93', '#e8a317', '#1f78b4', '#5f6b7a', '#2f8f5b', '#b15928'];

    /**
     * Gráfico de líneas del porcentaje de estudiantes con asignaturas desaprobadas, una línea por año.
     *
     * @param array[] $byyear Nombre del año => evolución semanal (de sitestats::evolution(), con students y failing).
     * @return string HTML del gráfico ('' si aún no hay dos semanas con el dato).
     */
    public static function failing_chart(array $byyear): string {
        $dates = [];
        $values = [];
        foreach ($byyear as $name => $points) {
            foreach ($points as $pt) {
                if (($pt['failing'] ?? -1) < 0 || empty($pt['students'])) {
                    continue;
                }
                $dates[$pt['date']] = true;
                $values[$name][$pt['date']] = round(100 * $pt['failing'] / $pt['students'], 1);
            }
        }
        if (count($dates) < 2) {
            return '';
        }
        ksort($dates);
        $chart = new \core\chart_line();
        $i = 0;
        foreach ($values as $name => $byday) {
            $series = array_map(fn($d) => $byday[$d] ?? null, array_keys($dates));
            $line = new \core\chart_series((string) $name, $series);
            $line->set_color(self::YEARCOLORS[$i++ % count(self::YEARCOLORS)]);
            $chart->add_series($line);
        }
        $chart->set_labels(array_map(fn($d) => userdate($d, get_string('strftimedateshort', 'langconfig')), array_keys($dates)));
        $axis = $chart->get_yaxis(0, true);
        $axis->set_min(0);
        $axis->set_label(get_string('site_failevolution_axis', 'local_alertatemprana'));
        $chart->set_legend_options(['position' => 'bottom']);
        return helper::chart($chart);
    }

    /**
     * Mínimo de estudiantes de la brigada o del año en una asignatura para mostrarla en el gráfico: con 1 o 2
     * estudiantes (por ejemplo, alguien que repite una asignatura de otro año) el porcentaje engaña.
     *
     * @param int $total Estudiantes de la brigada o del año.
     * @return int
     */
    public static function min_students(int $total): int {
        return max(1, min(5, (int) ceil($total / 4)));
    }
}
