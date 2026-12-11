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
 * Panorama de todo el sitio para la administración: riesgo por año, asignaturas con más riesgo y evolución.
 *
 * Lo pesado (recorrer todas las instantáneas del sitio) se hace una vez al día, en la tarea nocturna, y se guarda en
 * local_alertatemprana_daystat: una fila por año (categoría con cohortes) y día, más una del sitio. Al abrir la página
 * solo se leen esas filas, así que el coste no depende de cuántas personas la abran ni de cuántas veces.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sitestats {
    /** @var string Tabla del resumen diario. */
    private const TABLE = 'local_alertatemprana_daystat';

    /** @var int Días que se guarda el resumen (algo más de un curso académico). */
    public const KEEPDAYS = 400;

    /** @var int Días hacia atrás que se rellenan con las instantáneas ya guardadas (las 12 semanas de la evolución). */
    public const BACKFILLDAYS = 84;

    /** @var int Asignaturas que se muestran en «con más riesgo». */
    public const TOPSUBJECTS = 10;

    /** @var int Estudiantes mínimos de una asignatura para entrar en «con más riesgo» (con menos, el porcentaje engaña). */
    public const MINSTUDENTS = 10;

    /**
     * Tarea nocturna: resumen del último día con instantáneas, días anteriores que falten y limpieza.
     *
     * @param int $budget Segundos como máximo para rellenar días anteriores (lo que falte se hace la noche siguiente).
     * @return int Días calculados.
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
     * Rellena los días de las últimas 12 semanas que tienen instantáneas y aún no tienen resumen (sin «sin seguimiento»:
     * para días pasados no se puede reconstruir).
     *
     * @param int $latest Último día con instantáneas.
     * @param int $deadline Hora límite.
     * @return int Días calculados.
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
     * Calcula y guarda el resumen de un día: estudiantes en riesgo alto y medio (su nivel más alto entre los cursos en
     * marcha, con las alertas descartadas como riesgo bajo, igual que en Mi año) por año y en todo el sitio.
     *
     * @param int $day Inicio del día de las instantáneas.
     * @param bool $unattended Calcular también «sin seguimiento» (solo tiene sentido para el último día).
     * @return bool Si había instantáneas de cursos en marcha ese día.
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
        // Una alerta descartada cuenta como riesgo bajo (constante entera: va escrita en la consulta).
        $low = (int) calculator::LEVEL_LOW;
        $levels = array_map('intval', $DB->get_records_sql_menu(
            "SELECT s.userid, MAX(CASE WHEN d.id IS NULL OR s.level < $low THEN s.level ELSE $low END) AS lvl
               FROM {local_alertatemprana_snap} s
               $dis
              WHERE s.snapdate = :day AND s.courseid $cin
           GROUP BY s.userid",
            $params
        ));
        // Lo desaprobado de cada estudiante ese día: asignaturas con el total desaprobado y si tiene alguna evaluación
        // desaprobada. Los días anteriores a la 0.19.0 no lo tienen (sin dato, -1).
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
        $count = function (array $uids) use ($levels, $without, $fails, $known): array {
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
        };
        $now = time();
        // Todo el sitio: los estudiantes con instantáneas ese día.
        $records = [(object) (['snapdate' => $day, 'categoryid' => 0, 'timecreated' => $now] + $count($levels))];
        // Cada año: todos los estudiantes de sus cohortes, como en Mi año (también los que no tienen cursos analizados).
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
     * Cursos con instantáneas ese día que seguían en marcha y tienen Alerta temprana activada.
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
              WHERE s.snapdate = :day AND (c.enddate = 0 OR c.enddate <= c.startdate OR c.enddate > :day2)",
            ['day' => $day, 'day2' => $day]
        );
        return array_values(array_filter(array_map('intval', $ids), fn($id) => config::is_enabled($id)));
    }

    /**
     * Estudiantes de cada año: los miembros de todas las cohortes de cada categoría con cohortes. Una consulta.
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
     * Estudiantes «sin seguimiento» en algún curso, con la misma regla que Mi año (guideviews::without_followup): riesgo
     * alto al menos 7 días y ningún seguimiento ni expediente desde que empezó.
     *
     * @param \stdClass[] $candidates Filas (courseid, userid) en riesgo alto ese día, sin alerta descartada.
     * @param int $day
     * @return bool[] userid => true
     */
    private static function without_followup(array $candidates, int $day): array {
        $out = [];
        $byuser = [];
        foreach ($candidates as $c) {
            $byuser[(int) $c->userid][] = (int) $c->courseid;
        }
        // Por tandas de estudiantes, para no pasar listas enormes a la base de datos.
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
     * Fecha del último seguimiento de cada estudiante en cada curso o, si no tiene, la de apertura de su expediente. Es la
     * misma regla que casehistory::latest().
     *
     * @param int[] $userids Como mucho unos miles (una lista IN).
     * @return int[][] courseid => userid => fecha
     */
    public static function last_followups(array $userids): array {
        global $DB;
        $fups = [];
        if (!$userids) {
            return $fups;
        }
        [$uin, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'wu');
        $rows = helper::fetch("SELECT courseid, userid, MAX(timecreated) AS t
                                 FROM {local_alertatemprana_fup}
                                WHERE userid $uin
                             GROUP BY courseid, userid", $uparams);
        foreach ($rows as $r) {
            $fups[(int) $r->courseid][(int) $r->userid] = (int) $r->t;
        }
        foreach (
            helper::fetch(
                "SELECT id, courseid, userid, timecreated FROM {local_alertatemprana_exp} WHERE userid $uin",
                $uparams
            ) as $e
        ) {
            $fups[(int) $e->courseid][(int) $e->userid] ??= (int) $e->timecreated;
        }
        return $fups;
    }

    /**
     * Último resumen guardado.
     *
     * @return array [fecha (0 si aún no hay), filas categoryid => (students, high, medium, unattended, failing, failing2,
     *     failed; -1 = sin dato)]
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
     * Evolución semanal de un año o de todo el sitio, leída del resumen diario.
     *
     * @param int $categoryid 0 = todo el sitio.
     * @param int $weeks
     * @return array[] Lista de [date, high, medium, other, students, failing (-1 = sin dato)].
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
     * Asignaturas con más riesgo, a partir de la última instantánea de cada curso (la que ya lee la lista global).
     *
     * @param \stdClass[] $snaps De views::latest_snapshots().
     * @return array[] Lista de [id, short, name, year, students, high, medium], de más a menos riesgo en porcentaje.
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
        return array_slice($by, 0, self::TOPSUBJECTS);
    }

    /**
     * Asignaturas con más desaprobados en todo el sitio, de la última instantánea de cada curso: con el total del curso
     * desaprobado, con evaluaciones desaprobadas y con 3 o más.
     *
     * @param \stdClass[] $snaps De views::latest_snapshots().
     * @return array[] Lista de [id, short, name, year, students, failing, withfailed, failed3], de más a menos con el total
     *     desaprobado (en porcentaje).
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
     * Estudiantes con 2 o más asignaturas desaprobadas (total del curso) en todo el sitio, de más a menos, con su año.
     *
     * @param \stdClass[] $snaps De views::latest_snapshots().
     * @return array[] Lista de [userid, name, idnumber, year, courses (nombres cortos), n].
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
     * Año con el mayor porcentaje de estudiantes en riesgo (alto y medio), para destacarlo en la tabla por año.
     *
     * @param array[] $years De panorama()['years'].
     * @return int Su categoría; 0 si hay menos de dos años con estudiantes o ninguno tiene riesgo.
     */
    public static function riskiest_year(array $years): int {
        $best = 0;
        $bestpct = 0.0;
        $counted = 0;
        foreach ($years as $y) {
            if (empty($y['students'])) {
                continue;
            }
            $counted++;
            $pct = ($y['high'] + $y['medium']) / $y['students'];
            if ($pct > $bestpct) {
                [$best, $bestpct] = [(int) $y['id'], $pct];
            }
        }
        return $counted > 1 ? $best : 0;
    }

    /**
     * Año de un curso: la categoría de año (la que tiene las brigadas) que lo contiene, aunque el curso esté en una
     * subcategoría (por ejemplo, de semestre). Si no está dentro de ningún año, el nombre de su propia categoría.
     *
     * @param int $categoryid Categoría del curso.
     * @param \core_course_category[] $years De guides::cohort_categories().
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
     * Datos del panorama del sitio (para la pantalla, el Excel y el PDF).
     *
     * @param \stdClass[] $snaps De views::latest_snapshots().
     * @return array [date, site (students, high, medium, unattended, failing, failing2, failed), years (lista, con la
     *     evolución de cada año), subjects, failsubjects, failstudents, evolution]
     */
    public static function panorama(array $snaps): array {
        global $DB;
        [$date, $rows] = self::latest();
        $years = [];
        $cats = array_filter(guides::cohort_categories(), fn($cat) => !empty($rows[(int) $cat->id]['students']));
        if ($cats) {
            // Jefes de año vigentes y brigadas sin profesor guía.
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
            // Hora en que se calculó (la tarea nocturna o la actualización que rehízo la instantánea del día).
            'time' => (int) ($rows[0]['timecreated'] ?? 0),
            'site' => $rows[0] ?? null,
            'years' => $years,
            'subjects' => self::subjects($snaps),
            'failsubjects' => self::failed_subjects($snaps),
            'failstudents' => self::failing_students($snaps),
            'evolution' => self::evolution(),
        ];
    }
}
