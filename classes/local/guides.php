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
 * Profesores guía (de una cohorte) y jefes de año (de una categoría con cohortes).
 *
 * El acceso nace de la asignación y dura lo que dura su período (más unos días de margen para consultar): no se
 * matricula a nadie ni se asignan roles de Moodle. Las asignaciones nunca se borran: quedan como historia.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guides {
    /** @var string Profesor guía de una cohorte. */
    public const ROLE_GUIDE = 'guide';
    /** @var string Jefe de año de una categoría. */
    public const ROLE_COORDINATOR = 'coordinator';

    /** @var string Tabla de asignaciones. */
    public const TABLE = 'local_alertatemprana_guide';
    /** @var int Días tras los que un nombramiento sin fecha de fin se señala para revisarlo. */
    public const OLDDAYS = 300;

    /**
     * Días que el guía conserva la consulta después de terminar su período.
     *
     * @return int
     */
    public static function grace_days(): int {
        $days = get_config('local_alertatemprana', 'guidegrace');
        return $days === false || $days === '' ? 15 : max(0, (int) $days);
    }

    /**
     * Qué notas ve el guía: levels (solo nivel y motivos), failed (también las evaluaciones desaprobadas) o all.
     *
     * @return string
     */
    public static function grades_mode(): string {
        $mode = (string) get_config('local_alertatemprana', 'guidegrades');
        return in_array($mode, ['levels', 'all'], true) ? $mode : 'failed';
    }

    /**
     * Qué notas ve el usuario actual en Mi año, Mi brigada, la vista de un año, sus informes y la vista global del
     * estudiante: el ajuste del sitio, salvo que quien ve todo (la dirección) ve siempre al menos lo desaprobado, igual que
     * en la página global.
     *
     * @return string levels, failed o all
     */
    public static function grades_mode_for_user(): string {
        $mode = self::grades_mode();
        return $mode === 'levels' && self::can_view_all() ? 'failed' : $mode;
    }

    /**
     * La asignación está en vigor (con margen para consultar o sin él, para gestionar).
     *
     * @param \stdClass $a
     * @param bool $grace
     * @param int|null $now
     * @return bool
     */
    public static function is_live(\stdClass $a, bool $grace = true, ?int $now = null): bool {
        $now = $now ?? time();
        if ((int) $a->timestart > $now) {
            return false;
        }
        $end = (int) $a->timeend;
        return $end === 0 || $now <= $end + ($grace ? self::grace_days() * DAYSECS : 0);
    }

    /**
     * Asignaciones en vigor de un usuario.
     *
     * @param int $userid
     * @param bool $grace Contar los días de margen tras el fin del período.
     * @return \stdClass[]
     */
    public static function active(int $userid, bool $grace = true): array {
        global $DB;
        // Primero los de jefe de año y, dentro de cada papel, el más reciente primero.
        $records = $DB->get_records(self::TABLE, ['userid' => $userid], 'role ASC, timestart DESC, id DESC');
        // Un mismo papel en la misma cohorte o categoría cuenta una sola vez, aunque se haya nombrado dos veces.
        $seen = [];
        $live = [];
        foreach ($records as $id => $a) {
            $key = $a->role . ':' . ($a->role === self::ROLE_GUIDE ? (int) $a->cohortid : (int) $a->categoryid);
            if (!isset($seen[$key]) && self::is_live($a, $grace) && self::target_exists($a)) {
                $seen[$key] = true;
                $live[$id] = $a;
            }
        }
        return $live;
    }

    /**
     * El usuario actual ve a los estudiantes de todos los cursos (gestor o administrador).
     *
     * @return bool
     */
    public static function can_view_all(): bool {
        return has_capability('local/alertatemprana:viewglobal', \context_system::instance());
    }

    /**
     * Nombre del acceso en la barra superior según el papel más alto del usuario actual ('' = sin acceso).
     *
     * @return string
     */
    public static function nav_label(): string {
        global $USER;
        if (self::can_view_all() || self::can_manage_all()) {
            return get_string('pluginname', 'local_alertatemprana');
        }
        $roles = array_map(fn($a) => $a->role, self::active((int) $USER->id));
        if (in_array(self::ROLE_COORDINATOR, $roles, true)) {
            return get_string('nav_myyear', 'local_alertatemprana');
        }
        return $roles ? get_string('nav_mybrigade', 'local_alertatemprana') : '';
    }

    /**
     * La cohorte o categoría de la asignación sigue existiendo.
     *
     * @param \stdClass $a
     * @return bool
     */
    private static function target_exists(\stdClass $a): bool {
        global $DB;
        if ($a->role === self::ROLE_GUIDE) {
            return $DB->record_exists('cohort', ['id' => $a->cohortid]);
        }
        return $DB->record_exists('course_categories', ['id' => $a->categoryid]);
    }

    /**
     * El usuario puede nombrar jefes de año y guías en todas las categorías.
     *
     * @return bool
     */
    public static function can_manage_all(): bool {
        return has_capability('local/alertatemprana:manageguides', \context_system::instance());
    }

    /**
     * El usuario actual puede nombrar guías en la categoría (administrador o jefe de año en vigor de esa categoría).
     *
     * @param int $categoryid
     * @return bool
     */
    public static function can_manage_category(int $categoryid): bool {
        global $USER;
        if (self::can_manage_all()) {
            return true;
        }
        foreach (self::active((int) $USER->id, false) as $a) {
            if ($a->role === self::ROLE_COORDINATOR && (int) $a->categoryid === $categoryid) {
                return true;
            }
        }
        return false;
    }

    /**
     * Categorías que tienen cohortes definidas (las que se gestionan aquí), ordenadas como en Moodle.
     *
     * @return \core_course_category[] id => categoría
     */
    public static function cohort_categories(): array {
        global $DB;
        $sql = "SELECT DISTINCT ctx.instanceid
                  FROM {cohort} c
                  JOIN {context} ctx ON ctx.id = c.contextid AND ctx.contextlevel = :level";
        $ids = $DB->get_fieldset_sql($sql, ['level' => CONTEXT_COURSECAT]);
        $out = [];
        foreach ($ids as $id) {
            $cat = \core_course_category::get((int) $id, IGNORE_MISSING, true);
            if ($cat) {
                $out[(int) $id] = $cat;
            }
        }
        uasort($out, fn($a, $b) => (int) $a->sortorder <=> (int) $b->sortorder);
        return $out;
    }

    /**
     * Categorías que el usuario actual puede gestionar.
     *
     * @return \core_course_category[]
     */
    public static function manageable_categories(): array {
        $all = self::cohort_categories();
        if (self::can_manage_all()) {
            return $all;
        }
        return array_filter($all, fn($cat) => self::can_manage_category((int) $cat->id));
    }

    /**
     * Cohortes definidas en una categoría.
     *
     * @param int $categoryid
     * @return \stdClass[] id => cohorte (id, name, idnumber)
     */
    public static function category_cohorts(int $categoryid): array {
        global $DB;
        $context = \context_coursecat::instance($categoryid, IGNORE_MISSING);
        if (!$context) {
            return [];
        }
        return $DB->get_records('cohort', ['contextid' => $context->id], 'name', 'id, name, idnumber');
    }

    /**
     * Categoría donde está definida una cohorte (0 si es del sitio).
     *
     * @param int $cohortid
     * @return int
     */
    public static function cohort_category(int $cohortid): int {
        global $DB;
        $sql = "SELECT ctx.instanceid
                  FROM {cohort} c
                  JOIN {context} ctx ON ctx.id = c.contextid AND ctx.contextlevel = :level
                 WHERE c.id = :id";
        return (int) $DB->get_field_sql($sql, ['level' => CONTEXT_COURSECAT, 'id' => $cohortid]);
    }

    /**
     * Estudiantes que abarca una asignación: los de su cohorte o los de todas las cohortes de su categoría.
     *
     * @param \stdClass $a
     * @return int[] userid => cohortid (la más pequeña si está en varias)
     */
    public static function students(\stdClass $a): array {
        global $DB;
        $cohortids = $a->role === self::ROLE_GUIDE ? [(int) $a->cohortid]
            : array_map('intval', array_keys(self::category_cohorts((int) $a->categoryid)));
        if (!$cohortids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($cohortids, SQL_PARAMS_NAMED, 'co');
        $sizes = $DB->get_records_sql_menu(
            "SELECT cohortid, COUNT(1) FROM {cohort_members} WHERE cohortid $in GROUP BY cohortid",
            $params
        );
        $sql = "SELECT cm.id, cm.cohortid, cm.userid
                  FROM {cohort_members} cm
                  JOIN {user} u ON u.id = cm.userid AND u.deleted = 0
                 WHERE cm.cohortid $in";
        $out = [];
        foreach (helper::fetch($sql, $params) as $m) {
            $uid = (int) $m->userid;
            $cid = (int) $m->cohortid;
            if (!isset($out[$uid]) || (int) ($sizes[$cid] ?? 0) < (int) ($sizes[$out[$uid]] ?? 0)) {
                $out[$uid] = $cid;
            }
        }
        return $out;
    }

    /**
     * El usuario puede ver a ese estudiante como guía o jefe de año.
     *
     * @param int $viewerid
     * @param int $studentid
     * @param bool $grace Contar los días de consulta tras terminar (false: solo asignaciones vigentes).
     * @return bool
     */
    public static function can_view_student(int $viewerid, int $studentid, bool $grace = true): bool {
        foreach (self::active($viewerid, $grace) as $a) {
            if (isset(self::students($a)[$studentid])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Brigada (cohorte) de cada estudiante en un curso: la cohorte más pequeña de la categoría del curso.
     *
     * @param int $courseid
     * @param int[] $uids
     * @return int[] userid => cohortid (solo los que tienen brigada de cohorte en ese curso)
     */
    public static function course_cohorts(int $courseid, array $uids): array {
        if (!brigades::uses_cohorts($courseid)) {
            return [];
        }
        $byuser = brigades::resolve($courseid)['byuser'];
        $out = [];
        foreach ($uids as $uid) {
            $ids = (array) ($byuser[(int) $uid] ?? []);
            if ($ids) {
                $out[(int) $uid] = (int) reset($ids);
            }
        }
        return $out;
    }

    /**
     * Profesores guía vigentes de cada cohorte.
     *
     * @param int[] $cohortids
     * @return \stdClass[][] cohortid => [userid => usuario]
     */
    public static function cohort_guide_users(array $cohortids): array {
        global $DB;
        $cohortids = array_values(array_unique(array_map('intval', $cohortids)));
        if (!$cohortids) {
            return [];
        }
        $now = time();
        [$in, $params] = $DB->get_in_or_equal($cohortids, SQL_PARAMS_NAMED, 'co');
        $records = $DB->get_records_select(
            self::TABLE,
            "role = :role AND cohortid $in AND timestart <= :now1 AND (timeend = 0 OR timeend >= :now2)",
            $params + ['role' => self::ROLE_GUIDE, 'now1' => $now, 'now2' => $now],
            'timestart ASC, id ASC'
        );
        if (!$records) {
            return [];
        }
        [$uin, $uparams] = $DB->get_in_or_equal(array_unique(array_column($records, 'userid')), SQL_PARAMS_NAMED, 'us');
        $users = $DB->get_records_select('user', "deleted = 0 AND id $uin", $uparams);
        $out = [];
        foreach ($records as $r) {
            if (isset($users[$r->userid])) {
                $out[(int) $r->cohortid][(int) $r->userid] = $users[$r->userid];
            }
        }
        return $out;
    }

    /**
     * Profesores guía de cada estudiante en un curso: los de su brigada en ese curso. Si las brigadas del curso no salen
     * de cohortes, los de cualquiera de sus cohortes.
     *
     * @param int $courseid
     * @param int[] $uids
     * @return string[] userid => nombres
     */
    public static function guides_in_course(int $courseid, array $uids): array {
        if (!brigades::uses_cohorts($courseid)) {
            return self::guides_of($uids);
        }
        $cohorts = self::course_cohorts($courseid, $uids);
        $guides = self::cohort_guide_users(array_values($cohorts));
        $out = [];
        foreach ($cohorts as $uid => $cid) {
            if (!empty($guides[$cid])) {
                $out[$uid] = implode(', ', array_map(fn($u) => fullname($u), $guides[$cid]));
            }
        }
        return $out;
    }

    /**
     * Cohortes «contenedor» de una categoría: tienen miembros, pero todos están también en otra cohorte más pequeña de la
     * categoría (por ejemplo, una cohorte con todo el año). No son brigadas: no se listan para nombrar guías ni en los
     * informes. Las cohortes vacías sí se listan (una brigada nueva aún sin estudiantes).
     *
     * @param int $categoryid
     * @return bool[] cohortid => true
     */
    public static function container_cohorts(int $categoryid): array {
        $cohorts = self::category_cohorts($categoryid);
        if (count($cohorts) < 2) {
            return [];
        }
        $primary = self::students((object) ['role' => self::ROLE_COORDINATOR, 'categoryid' => $categoryid]);
        $withprimary = array_flip(array_values($primary));
        global $DB;
        [$in, $params] = $DB->get_in_or_equal(array_keys($cohorts), SQL_PARAMS_NAMED, 'co');
        $sizes = $DB->get_records_sql_menu(
            "SELECT cohortid, COUNT(1) FROM {cohort_members} WHERE cohortid $in GROUP BY cohortid",
            $params
        );
        $out = [];
        foreach ($cohorts as $id => $c) {
            if (!empty($sizes[$id]) && !isset($withprimary[(int) $id])) {
                $out[(int) $id] = true;
            }
        }
        return $out;
    }

    /**
     * Cohortes de la categoría que son brigadas (sin las «contenedor»).
     *
     * @param int $categoryid
     * @return \stdClass[] cohortid => cohorte
     */
    public static function brigade_cohorts(int $categoryid): array {
        return array_diff_key(self::category_cohorts($categoryid), self::container_cohorts($categoryid));
    }

    /**
     * Brigadas de todas las categorías a la vez, con la misma regla que brigade_cohorts() pero en dos consultas en
     * total (para el filtro de la lista global, que se muestra en cada visita).
     *
     * @return \stdClass[][] categoryid => (cohortid => cohorte con id, name), sin las categorías sin brigadas
     */
    public static function all_brigade_cohorts(): array {
        global $DB;
        $level = ['level' => CONTEXT_COURSECAT];
        $cohorts = $DB->get_records_sql(
            "SELECT c.id, c.name, ctx.instanceid AS categoryid
               FROM {cohort} c
               JOIN {context} ctx ON ctx.id = c.contextid AND ctx.contextlevel = :level
           ORDER BY c.name",
            $level
        );
        if (!$cohorts) {
            return [];
        }
        // Tamaño de cada cohorte y cohorte principal (la más pequeña) de cada estudiante dentro de cada categoría.
        $members = helper::fetch(
            "SELECT cm.id, cm.cohortid, cm.userid, u.deleted
               FROM {cohort_members} cm
               JOIN {cohort} c ON c.id = cm.cohortid
               JOIN {context} ctx ON ctx.id = c.contextid AND ctx.contextlevel = :level
               JOIN {user} u ON u.id = cm.userid",
            $level
        );
        $sizes = [];
        foreach ($members as $m) {
            $sizes[(int) $m->cohortid] = ($sizes[(int) $m->cohortid] ?? 0) + 1;
        }
        $primary = [];
        foreach ($members as $m) {
            if ((int) $m->deleted) {
                continue;
            }
            $cid = (int) $m->cohortid;
            $key = (int) $cohorts[$cid]->categoryid . ':' . (int) $m->userid;
            if (!isset($primary[$key]) || $sizes[$cid] < $sizes[$primary[$key]]) {
                $primary[$key] = $cid;
            }
        }
        $isprimary = array_flip(array_values($primary));
        $bycat = [];
        foreach ($cohorts as $id => $c) {
            $bycat[(int) $c->categoryid][(int) $id] = $c;
        }
        $out = [];
        foreach ($bycat as $catid => $list) {
            // Como container_cohorts(): con una sola cohorte no hay contenedor; con varias, lo es la que tiene
            // estudiantes y no es la principal de ninguno.
            if (count($list) > 1) {
                $list = array_filter($list, fn($c) => empty($sizes[(int) $c->id]) || isset($isprimary[(int) $c->id]));
            }
            if ($list) {
                $out[$catid] = $list;
            }
        }
        return $out;
    }

    /**
     * Profesores guía vigentes de un estudiante (para mostrarlos en los cursos).
     *
     * @param int[] $studentids
     * @return string[] studentid => nombres de sus guías
     */
    public static function guides_of(array $studentids): array {
        global $DB;
        if (!$studentids) {
            return [];
        }
        $now = time();
        $sql = "SELECT g.id, g.userid AS guideid, g.timestart, g.timeend, cm.userid AS studentid
                  FROM {local_alertatemprana_guide} g
                  JOIN {cohort_members} cm ON cm.cohortid = g.cohortid
                 WHERE g.role = :role AND g.timestart <= :now1 AND (g.timeend = 0 OR g.timeend >= :now2)";
        $byid = [];
        $guideids = [];
        $wanted = array_flip(array_map('intval', $studentids));
        foreach (helper::fetch($sql, ['role' => self::ROLE_GUIDE, 'now1' => $now, 'now2' => $now]) as $r) {
            if (isset($wanted[(int) $r->studentid])) {
                $byid[(int) $r->studentid][(int) $r->guideid] = true;
                $guideids[(int) $r->guideid] = true;
            }
        }
        if (!$byid) {
            return [];
        }
        $users = $DB->get_records_list('user', 'id', array_keys($guideids));
        $out = [];
        foreach ($byid as $sid => $gids) {
            $names = [];
            foreach (array_keys($gids) as $gid) {
                if (isset($users[$gid])) {
                    $names[] = fullname($users[$gid]);
                }
            }
            $out[$sid] = implode(', ', $names);
        }
        return $out;
    }

    /**
     * Estudiantes de un curso que el usuario actual guía (para marcarlos como «Tu brigada»). Solo cuenta el papel de
     * profesor guía: al jefe de año le saldrían todos los estudiantes de su año, y una marca en todos no informa.
     *
     * @param int[] $studentids
     * @return bool[] userid => true
     */
    public static function mine(array $studentids): array {
        global $USER;
        $out = [];
        $wanted = array_flip(array_map('intval', $studentids));
        foreach (self::active((int) $USER->id, false) as $a) {
            if ($a->role !== self::ROLE_GUIDE) {
                continue;
            }
            foreach (array_keys(self::students($a)) as $uid) {
                if (isset($wanted[$uid])) {
                    $out[$uid] = true;
                }
            }
        }
        return $out;
    }

    /**
     * Nombra un guía (cohorte) o un jefe de año (categoría).
     *
     * @param string $role
     * @param int $targetid Cohorte (guía) o categoría (jefe de año).
     * @param int $userid
     * @param int $timestart
     * @param int $timeend 0 = sin fecha de fin.
     * @param bool $replace Cerrar hoy las asignaciones vigentes del mismo rol en ese destino.
     * @return int Id de la asignación.
     */
    public static function assign(string $role, int $targetid, int $userid, int $timestart, int $timeend, bool $replace): int {
        global $DB, $USER;
        $now = time();
        if ($role === self::ROLE_GUIDE) {
            $cohort = $DB->get_record('cohort', ['id' => $targetid], 'id, name', MUST_EXIST);
            $categoryid = self::cohort_category($targetid);
            $name = $cohort->name;
            $where = ['role' => $role, 'cohortid' => $targetid];
        } else {
            $category = \core_course_category::get($targetid, MUST_EXIST, true);
            $categoryid = $targetid;
            $name = $category->name;
            $where = ['role' => $role, 'categoryid' => $targetid];
        }
        if ($replace) {
            foreach ($DB->get_records(self::TABLE, $where) as $old) {
                if (self::is_live($old, false) && (int) $old->userid !== $userid) {
                    self::finish((int) $old->id, max((int) $old->timestart, $timestart - 1));
                }
            }
        }
        // Si la persona ya está nombrada ahí (vigente), no se duplica: se actualiza la fecha de fin.
        foreach ($DB->get_records(self::TABLE, $where + ['userid' => $userid]) as $same) {
            if (self::is_live($same, false)) {
                $DB->update_record(self::TABLE, (object) ['id' => $same->id, 'timeend' => $timeend,
                    'usermodified' => (int) $USER->id, 'timemodified' => $now]);
                return (int) $same->id;
            }
        }
        $id = (int) $DB->insert_record(self::TABLE, (object) [
            'role' => $role,
            'cohortid' => $role === self::ROLE_GUIDE ? $targetid : 0,
            'categoryid' => $categoryid,
            'userid' => $userid,
            'name' => \core_text::substr(format_string($name), 0, 255),
            'timestart' => $timestart,
            'timeend' => $timeend,
            'usermodified' => (int) $USER->id,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        \local_alertatemprana\event\guide_assigned::create([
            'context' => \context_system::instance(),
            'objectid' => $id,
            'relateduserid' => $userid,
            'other' => ['role' => $role],
        ])->trigger();
        return $id;
    }

    /**
     * Termina una asignación (queda en la historia).
     *
     * @param int $id
     * @param int|null $when Fecha de fin (por defecto, ahora).
     */
    public static function finish(int $id, ?int $when = null): void {
        global $DB, $USER;
        $a = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        $DB->update_record(self::TABLE, (object) [
            'id' => $id,
            'timeend' => $when ?? time(),
            'usermodified' => (int) $USER->id,
            'timemodified' => time(),
        ]);
        \local_alertatemprana\event\guide_unassigned::create([
            'context' => \context_system::instance(),
            'objectid' => $id,
            'relateduserid' => (int) $a->userid,
            'other' => ['role' => $a->role],
        ])->trigger();
    }

    /**
     * Asignaciones de una categoría (jefes de año de la categoría y guías de sus cohortes), vigentes primero.
     *
     * @param int $categoryid
     * @return \stdClass[]
     */
    public static function for_category(int $categoryid): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['categoryid' => $categoryid], 'timeend ASC, timestart DESC, id DESC');
    }
}
