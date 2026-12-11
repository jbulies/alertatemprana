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
 * Uso del plugin: quién lo usa, dónde y con qué efecto en los estudiantes en riesgo alto.
 *
 * Las visitas se guardan solo con la medición del uso activada en los ajustes del sitio (una fila por persona, página,
 * curso y día, con el número de visitas). Las acciones (seguimientos, expedientes, notas, riesgos justificados) y el
 * efecto salen de las tablas del plugin, que ya guardan autor y fecha.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class usage {
    /** @var string Tabla de visitas. */
    public const TABLE = 'local_alertatemprana_usage';

    /** @var int[] Períodos que se pueden elegir (días). */
    public const PERIODS = [7, 30, 90];

    /** @var string[] Grupo de cada página, para mostrarlas (cadenas usage_page_<grupo>). */
    public const PAGES = [
        'overview' => 'course',
        'students' => 'students',
        'student' => 'students',
        'followup' => 'followup',
        'expedientes' => 'followup',
        'expediente' => 'followup',
        'item' => 'analysis',
        'itemscores' => 'analysis',
        'validation' => 'analysis',
        'diagnostics' => 'setup',
        'settings' => 'setup',
        'help' => 'help',
        'myyear' => 'myyear',
        'global' => 'global',
        'guides' => 'guides',
        'export' => 'exports',
    ];

    /** @var string[] Papeles de las personas, en el orden en que se muestran. */
    public const ROLES = ['teacher', 'guide', 'coordinator', 'other'];

    /**
     * Si la medición del uso está activada.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return (bool) get_config('local_alertatemprana', 'usagetracking');
    }

    /**
     * Inicio del día (zona horaria del servidor, la misma para todos).
     *
     * @param int $time
     * @return int
     */
    public static function day(int $time): int {
        return usergetmidnight($time, \core_date::get_server_timezone());
    }

    /**
     * Anota una visita del usuario actual. No hace nada con la medición desactivada, para invitados ni cuando un
     * administrador entra como otro usuario.
     *
     * @param string $page Clave de PAGES.
     * @param int $courseid 0 en las páginas del sitio.
     * @param int|null $now
     */
    public static function record(string $page, int $courseid = 0, ?int $now = null): void {
        global $DB, $USER;
        if (!self::enabled() || empty($USER->id) || isguestuser() || \core\session\manager::is_loggedinas()) {
            return;
        }
        if (!isset(self::PAGES[$page])) {
            debugging('Página de uso desconocida: ' . $page, DEBUG_DEVELOPER);
            return;
        }
        $now = $now ?? time();
        $key = ['userid' => (int) $USER->id, 'courseid' => $courseid, 'page' => $page, 'day' => self::day($now)];
        try {
            $id = $DB->get_field(self::TABLE, 'id', $key);
            if ($id) {
                $DB->execute(
                    'UPDATE {' . self::TABLE . '} SET hits = hits + 1, timemodified = :now WHERE id = :id',
                    ['now' => $now, 'id' => $id]
                );
            } else {
                $DB->insert_record(self::TABLE, (object) ($key + ['hits' => 1, 'timemodified' => $now]));
            }
        } catch (\dml_exception $e) {
            // Dos peticiones a la vez: la otra creó la fila. Perder una visita no importa; romper la página, sí.
            debugging('No se pudo anotar la visita: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Tarea nocturna: con la medición desactivada se borra todo; si no, lo más antiguo que el plazo de conservación.
     */
    public static function purge_old(): void {
        global $DB;
        if (!self::enabled()) {
            $DB->delete_records(self::TABLE);
            return;
        }
        $days = (int) (get_config('local_alertatemprana', 'retentiondays') ?: 400);
        $DB->delete_records_select(self::TABLE, 'day < :limit', ['limit' => self::day(time()) - $days * DAYSECS]);
    }

    /**
     * Al cambiar el ajuste: al activarlo se guarda desde cuándo se mide; al desactivarlo se borra lo medido.
     *
     * @param string $name Nombre completo del ajuste (lo pasa Moodle; no se usa).
     */
    public static function setting_changed(string $name = ''): void {
        global $DB;
        if (self::enabled()) {
            set_config('usagesince', time(), 'local_alertatemprana');
        } else {
            $DB->delete_records(self::TABLE);
            unset_config('usagesince', 'local_alertatemprana');
        }
    }

    /**
     * Datos del informe de uso de un período.
     *
     * @param int $days Días del período (hoy incluido).
     * @param int|null $now
     * @return array [from, latest (día de la última instantánea o 0), people (userid => fila), courses (courseid => fila),
     *     totals]
     */
    public static function report(int $days, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $from = self::day($now) - ($days - 1) * DAYSECS;
        $visits = self::visits($from);
        $actions = self::actions($from);
        $courses = self::courses($from, $now, array_keys($visits['bycourse'] + $actions['bycourse']));
        $teachers = self::teachers(array_keys($courses));
        $guides = self::guides($from, $now);
        $effect = self::effect(array_keys($courses), $from);

        // Asignaturas.
        foreach ($courses as $cid => &$c) {
            $c['teachers'] = array_keys($teachers['bycourse'][$cid] ?? []);
            $c['visits'] = 0;
            $c['lastvisit'] = 0;
            foreach ($c['teachers'] as $uid) {
                $c['visits'] += $visits['pairs'][$uid][$cid]['hits'] ?? 0;
                $c['lastvisit'] = max($c['lastvisit'], $visits['pairs'][$uid][$cid]['last'] ?? 0);
            }
            $c['actions'] = $actions['bycourse'][$cid] ?? 0;
            $c += $effect['courses'][$cid] ?? self::empty_effect();
        }
        unset($c);

        // Personas: quien tiene un papel, quien entró y quien registró algo.
        $uids = array_keys($teachers['byuser'] + $guides + $visits['byuser'] + $actions['byuser']);
        $users = [];
        foreach (array_chunk($uids, 1000) as $chunk) {
            $users += $DB->get_records_list('user', 'id', $chunk);
        }
        $people = [];
        foreach ($uids as $uid) {
            $user = $users[$uid] ?? null;
            if (!$user || $user->deleted) {
                continue;
            }
            $mycourses = array_keys($teachers['byuser'][$uid] ?? []);
            $roles = [];
            if ($mycourses) {
                $roles[] = 'teacher';
            }
            foreach ($guides[$uid] ?? [] as $a) {
                $roles[] = $a['role'];
            }
            $v = $visits['byuser'][$uid] ?? ['hits' => 0, 'days' => 0, 'last' => 0, 'pages' => []];
            $row = [
                'user' => $user,
                'roles' => $roles ? array_values(array_unique($roles)) : ['other'],
                'courses' => $mycourses,
                'assignments' => array_values(array_unique(array_column($guides[$uid] ?? [], 'label'))),
                'hits' => $v['hits'],
                'days' => $v['days'],
                'last' => $v['last'],
                'pages' => $v['pages'],
                'actions' => $actions['byuser'][$uid] ?? self::empty_actions(),
            ] + self::empty_effect();
            // Efecto en sus asignaturas (solo para profesores).
            foreach ($mycourses as $cid) {
                foreach (array_keys(self::empty_effect()) as $key) {
                    if ($key === 'delays') {
                        $row['delays'] = array_merge($row['delays'], $courses[$cid]['delays']);
                    } else if ($courses[$cid][$key] !== null) {
                        $row[$key] = (int) $row[$key] + $courses[$cid][$key];
                    }
                }
            }
            $people[$uid] = $row;
        }

        // Totales.
        $totals = ['people' => 0, 'active' => 0, 'hits' => 0, 'actions' => 0] + self::empty_effect();
        foreach ($people as $p) {
            if ($p['roles'] !== ['other']) {
                $totals['people']++;
                $totals['active'] += $p['days'] > 0 ? 1 : 0;
            }
            $totals['hits'] += $p['hits'];
            $totals['actions'] += array_sum($p['actions']) - $p['actions']['messages'];
        }
        foreach ($courses as $c) {
            foreach (array_keys(self::empty_effect()) as $key) {
                if ($key === 'delays') {
                    $totals['delays'] = array_merge($totals['delays'], $c['delays']);
                } else if ($c[$key] !== null) {
                    $totals[$key] = (int) $totals[$key] + $c[$key];
                }
            }
        }
        return ['from' => $from, 'latest' => $effect['latest'], 'people' => $people, 'courses' => $courses,
            'totals' => $totals];
    }

    /**
     * Cifras de efecto vacías: high y unattended son null si no hay instantánea reciente.
     *
     * @return array
     */
    private static function empty_effect(): array {
        return ['high' => null, 'unattended' => null, 'cases' => 0, 'due' => 0, 'ontime' => 0, 'left' => 0, 'delays' => []];
    }

    /**
     * Acciones vacías de una persona.
     *
     * @return int[]
     */
    private static function empty_actions(): array {
        return ['followups' => 0, 'messages' => 0, 'expedientes' => 0, 'notes' => 0, 'justified' => 0];
    }

    /**
     * Visitas del período.
     *
     * @param int $from
     * @return array [byuser (hits, days, last, pages grupo => visitas), pairs (userid => courseid => hits, last), bycourse]
     */
    private static function visits(int $from): array {
        $out = ['byuser' => [], 'pairs' => [], 'bycourse' => []];
        $rows = helper::fetch(
            'SELECT userid, courseid, page, day, hits, timemodified FROM {' . self::TABLE . '} WHERE day >= :from',
            ['from' => $from]
        );
        $days = [];
        foreach ($rows as $r) {
            $uid = (int) $r->userid;
            $cid = (int) $r->courseid;
            $hits = (int) $r->hits;
            $u = &$out['byuser'][$uid];
            $u ??= ['hits' => 0, 'days' => 0, 'last' => 0, 'pages' => []];
            $u['hits'] += $hits;
            $u['last'] = max($u['last'], (int) $r->timemodified);
            $group = self::PAGES[$r->page] ?? 'course';
            $u['pages'][$group] = ($u['pages'][$group] ?? 0) + $hits;
            $days[$uid][(int) $r->day] = true;
            unset($u);
            if ($cid) {
                $p = &$out['pairs'][$uid][$cid];
                $p ??= ['hits' => 0, 'last' => 0];
                $p['hits'] += $hits;
                $p['last'] = max($p['last'], (int) $r->timemodified);
                unset($p);
                $out['bycourse'][$cid] = true;
            }
        }
        foreach ($days as $uid => $list) {
            $out['byuser'][$uid]['days'] = count($list);
            arsort($out['byuser'][$uid]['pages']);
        }
        // La última visita de siempre (no solo la del período).
        foreach (
            helper::fetch(
                'SELECT userid, MAX(timemodified) AS t FROM {' . self::TABLE . '} WHERE day < :from GROUP BY userid',
                ['from' => $from]
            ) as $r
        ) {
            $uid = (int) $r->userid;
            $out['byuser'][$uid] ??= ['hits' => 0, 'days' => 0, 'last' => 0, 'pages' => []];
            $out['byuser'][$uid]['last'] = max($out['byuser'][$uid]['last'], (int) $r->t);
        }
        return $out;
    }

    /**
     * Acciones registradas en el período, por autor y por curso.
     *
     * @param int $from
     * @return array [byuser (userid => empty_actions()), bycourse (courseid => número de acciones)]
     */
    private static function actions(int $from): array {
        $out = ['byuser' => [], 'bycourse' => []];
        $add = function (int $uid, int $cid, string $key, int $n) use (&$out): void {
            if ($uid > 0) {
                $out['byuser'][$uid] ??= self::empty_actions();
                $out['byuser'][$uid][$key] += $n;
            }
            if ($cid > 0 && $key !== 'messages') {
                $out['bycourse'][$cid] = ($out['bycourse'][$cid] ?? 0) + $n;
            }
        };
        $p = ['from' => $from];
        foreach (
            helper::fetch('SELECT authorid, courseid, COUNT(1) AS n, SUM(messagesent) AS m
                             FROM {local_alertatemprana_fup}
                            WHERE timecreated >= :from
                         GROUP BY authorid, courseid', $p) as $r
        ) {
            $add((int) $r->authorid, (int) $r->courseid, 'followups', (int) $r->n);
            $add((int) $r->authorid, (int) $r->courseid, 'messages', (int) $r->m);
        }
        // Expedientes y medidas: el registro guarda quién lo modificó por última vez.
        foreach (['local_alertatemprana_exp', 'local_alertatemprana_med'] as $table) {
            foreach (
                helper::fetch("SELECT usermodified, courseid, COUNT(1) AS n
                                 FROM {" . $table . "}
                                WHERE timecreated >= :from
                             GROUP BY usermodified, courseid", $p) as $r
            ) {
                $add((int) $r->usermodified, (int) $r->courseid, 'expedientes', (int) $r->n);
            }
        }
        foreach (
            helper::fetch('SELECT authorid, courseid, COUNT(1) AS n
                             FROM {local_alertatemprana_gnote}
                            WHERE timecreated >= :from
                         GROUP BY authorid, courseid', $p) as $r
        ) {
            $add((int) $r->authorid, (int) $r->courseid, 'notes', (int) $r->n);
        }
        foreach (
            helper::fetch('SELECT authorid, courseid, COUNT(1) AS n
                             FROM {local_alertatemprana_dis}
                            WHERE timecreated >= :from
                         GROUP BY authorid, courseid', $p) as $r
        ) {
            $add((int) $r->authorid, (int) $r->courseid, 'justified', (int) $r->n);
        }
        return $out;
    }

    /**
     * Asignaturas del informe: con Alerta temprana activada, en marcha en algún momento del período y con instantáneas,
     * visitas o acciones en él.
     *
     * @param int $from
     * @param int $now
     * @param int[] $used Cursos con visitas o acciones en el período.
     * @return array courseid => [course]
     */
    private static function courses(int $from, int $now, array $used): array {
        global $DB;
        $ids = array_map('intval', $DB->get_fieldset_sql(
            'SELECT DISTINCT courseid FROM {local_alertatemprana_snap} WHERE snapdate >= :from',
            ['from' => $from]
        ));
        $ids = array_unique(array_merge($ids, $used));
        $out = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'c');
            $records = $DB->get_records_select(
                'course',
                "id $in AND id <> :site AND startdate <= :now AND (enddate = 0 OR enddate <= startdate OR enddate >= :from)",
                $params + ['site' => SITEID, 'now' => $now, 'from' => $from],
                'shortname',
                'id, shortname, fullname, category, startdate, enddate'
            );
            foreach ($records as $course) {
                if (config::is_enabled((int) $course->id)) {
                    $out[(int) $course->id] = ['course' => $course];
                }
            }
        }
        uasort($out, fn($a, $b) => strcmp($a['course']->shortname, $b['course']->shortname));
        return $out;
    }

    /**
     * Profesores de las asignaturas: matriculados en el curso y con permiso para registrar seguimientos, venga su papel
     * del curso o heredado de la categoría (un profesor nombrado en la categoría es profesor de todos sus cursos). Las
     * matrículas suspendidas o vencidas cuentan (un curso recién terminado sigue teniendo su profesor); las cuentas
     * suspendidas, no.
     *
     * @param int[] $courseids
     * @return array [byuser (userid => courseid => true), bycourse (courseid => userid => true)]
     */
    private static function teachers(array $courseids): array {
        $out = ['byuser' => [], 'bycourse' => []];
        foreach ($courseids as $cid) {
            $users = get_enrolled_users(
                \context_course::instance($cid),
                'local/alertatemprana:followup',
                0,
                'u.id, u.suspended',
                null,
                0,
                0,
                false
            );
            foreach ($users as $u) {
                if (!$u->suspended) {
                    $out['byuser'][(int) $u->id][$cid] = true;
                    $out['bycourse'][$cid][(int) $u->id] = true;
                }
            }
        }
        return $out;
    }

    /**
     * Profesores guía y jefes de año vigentes en algún momento del período.
     *
     * @param int $from
     * @param int $now
     * @return array userid => [[role, label]]
     */
    private static function guides(int $from, int $now): array {
        global $DB;
        $out = [];
        $records = $DB->get_records_select(
            guides::TABLE,
            'timestart <= :now AND (timeend = 0 OR timeend >= :from)',
            ['now' => $now, 'from' => $from],
            'role ASC, timestart DESC'
        );
        foreach ($records as $a) {
            $out[(int) $a->userid][] = ['role' => $a->role, 'label' => guideviews::assignment_label($a)];
        }
        return $out;
    }

    /**
     * Efecto en los estudiantes de cada asignatura.
     *
     * - high y unattended: hoy (última instantánea, si es de los dos últimos días), con la regla de Mi año.
     * - cases: casos de riesgo alto que empezaron en el período (el día de la instantánea en que se pasa a riesgo alto).
     * - due: de ellos, los que llevan ya 7 días; ontime: los que tuvieron seguimiento, expediente o riesgo justificado en
     *   esos 7 días; delays: días hasta la primera acción de cada caso atendido; left: casos que ya salieron del riesgo alto.
     *
     * @param int[] $courseids
     * @param int $from
     * @return array [latest, courses (courseid => empty_effect())]
     */
    private static function effect(array $courseids, int $from): array {
        global $DB;
        $out = ['latest' => 0, 'courses' => []];
        if (!$courseids) {
            return $out;
        }
        foreach ($courseids as $cid) {
            $out['courses'][$cid] = self::empty_effect();
        }
        $latest = (int) $DB->get_field_sql('SELECT MAX(snapdate) FROM {local_alertatemprana_snap}');
        $out['latest'] = $latest;
        $high = calculator::LEVEL_HIGH;
        [$cin, $cparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'ec');

        // Hoy: riesgo alto sin alerta justificada y, de ellos, sin seguimiento (la misma regla que Mi año).
        if ($latest >= self::day(time()) - 2 * DAYSECS) {
            foreach ($courseids as $cid) {
                $out['courses'][$cid]['high'] = 0;
                $out['courses'][$cid]['unattended'] = 0;
            }
            $candidates = helper::fetch(
                "SELECT s.id, s.courseid, s.userid
                   FROM {local_alertatemprana_snap} s
              LEFT JOIN {local_alertatemprana_dis} d ON d.courseid = s.courseid AND d.userid = s.userid AND d.active = 1
                        AND (d.timeuntil = 0 OR d.timeuntil >= :now)
                  WHERE s.snapdate = :day AND s.courseid $cin AND s.level = :high AND d.id IS NULL",
                $cparams + ['day' => $latest, 'now' => time(), 'high' => $high]
            );
            $byuser = [];
            foreach ($candidates as $c) {
                $out['courses'][(int) $c->courseid]['high']++;
                $byuser[(int) $c->userid][] = (int) $c->courseid;
            }
            foreach (array_chunk(array_keys($byuser), 1000) as $chunk) {
                $fups = sitestats::last_followups($chunk);
                $list = [];
                foreach ($chunk as $uid) {
                    foreach ($byuser[$uid] as $cid) {
                        $list[$cid][$uid] = ['short' => '', 'fup' => $fups[$cid][$uid] ?? 0, 'snapshots' => true];
                    }
                }
                foreach (guideviews::without_followup($list, $latest, true) as $items) {
                    foreach ($items as $item) {
                        $out['courses'][(int) $item['cid']]['unattended']++;
                    }
                }
            }
        }

        // Acciones de cada estudiante en cada curso desde el inicio del período.
        $acts = [];
        $sources = [
            'SELECT id, courseid, userid, timecreated FROM {local_alertatemprana_fup} WHERE courseid',
            'SELECT id, courseid, userid, timecreated FROM {local_alertatemprana_exp} WHERE courseid',
            'SELECT id, courseid, userid, timecreated FROM {local_alertatemprana_dis} WHERE courseid',
        ];
        foreach ($sources as $sql) {
            foreach (helper::fetch("$sql $cin AND timecreated >= :from", $cparams + ['from' => $from]) as $r) {
                $acts[(int) $r->courseid][(int) $r->userid][] = (int) $r->timecreated;
            }
        }

        // Casos: se recorren las instantáneas de los estudiantes que estuvieron en riesgo alto en el período.
        $rs = $DB->get_recordset_sql(
            "SELECT s.id, s.courseid, s.userid, s.snapdate, s.level
               FROM {local_alertatemprana_snap} s
               JOIN (SELECT DISTINCT courseid, userid
                       FROM {local_alertatemprana_snap}
                      WHERE snapdate >= :f1 AND level = :h1) h ON h.courseid = s.courseid AND h.userid = s.userid
              WHERE s.snapdate >= :f2 AND s.courseid $cin
           ORDER BY s.courseid, s.userid, s.snapdate",
            $cparams + ['f1' => $from, 'h1' => $high, 'f2' => $from - DAYSECS]
        );
        $key = '';
        $prev = null;
        $open = null;
        $close = function (?array $case, bool $left) use (&$out, &$acts, $latest): void {
            if ($case === null) {
                return;
            }
            [$cid, $uid, $start] = $case;
            $c = &$out['courses'][$cid];
            $c['cases']++;
            $c['left'] += $left ? 1 : 0;
            $first = null;
            foreach ($acts[$cid][$uid] ?? [] as $t) {
                if ($t >= $start && ($first === null || $t < $first)) {
                    $first = $t;
                }
            }
            if ($first !== null) {
                $c['delays'][] = ($first - $start) / DAYSECS;
            }
            if ($start + guideviews::HIGHDAYS * DAYSECS <= $latest) {
                $c['due']++;
                $c['ontime'] += $first !== null && $first < $start + guideviews::HIGHDAYS * DAYSECS ? 1 : 0;
            }
            unset($c);
        };
        foreach ($rs as $s) {
            $k = $s->courseid . ':' . $s->userid;
            if ($k !== $key) {
                $close($open, false);
                $open = null;
                $key = $k;
                $prev = null;
            }
            $ishigh = (int) $s->level === $high;
            if ($ishigh && ($prev === null || !$prev) && (int) $s->snapdate >= $from) {
                $open = [(int) $s->courseid, (int) $s->userid, (int) $s->snapdate];
            } else if (!$ishigh && $open !== null) {
                $close($open, true);
                $open = null;
            }
            $prev = $ishigh;
        }
        $close($open, false);
        $rs->close();
        return $out;
    }

    /**
     * Mediana de una lista de números.
     *
     * @param float[] $values
     * @return float|null
     */
    public static function median(array $values): ?float {
        if (!$values) {
            return null;
        }
        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);
        return $n % 2 ? (float) $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
    }
}
