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
 * Brigadas (grupos de estudiantes) de un curso.
 *
 * Se toman de las cohortes de la categoría del curso: desde la categoría del curso se sube hasta la primera que tenga
 * cohortes definidas (las cohortes del sitio no cuentan). Si no hay, o el sitio lo indica, se usan los grupos del curso.
 * Todo se lee al momento, así que los cambios de nombre o de miembros de las cohortes se ven enseguida.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class brigades {
    /** @var string Cohortes de la categoría y, si no hay, grupos del curso. */
    public const SOURCE_AUTO = 'auto';
    /** @var string Solo cohortes de la categoría. */
    public const SOURCE_COHORTS = 'cohorts';
    /** @var string Solo grupos del curso. */
    public const SOURCE_GROUPS = 'groups';

    /** @var array Datos ya resueltos en esta petición, por curso. */
    private static $cache = [];

    /**
     * Olvida lo resuelto en esta petición (pruebas o cambios de cohortes dentro de la misma petición).
     */
    public static function reset(): void {
        self::$cache = [];
    }

    /**
     * Origen configurado en el sitio.
     *
     * @return string
     */
    public static function setting(): string {
        $value = (string) get_config('local_alertatemprana', 'groupsource');
        return in_array($value, [self::SOURCE_COHORTS, self::SOURCE_GROUPS], true) ? $value : self::SOURCE_AUTO;
    }

    /**
     * Cohortes que valen para un curso: las de la categoría más cercana (subiendo desde la del curso) que tenga alguna.
     *
     * @param int $categoryid
     * @return string[] cohortid => nombre
     */
    public static function category_cohorts(int $categoryid): array {
        global $DB;
        $category = $categoryid > 0 ? \core_course_category::get($categoryid, IGNORE_MISSING, true) : null;
        if (!$category) {
            return [];
        }
        $path = array_reverse(array_map('intval', explode('/', trim((string) $category->path, '/'))));
        $contexts = [];
        foreach ($path as $catid) {
            $ctx = \context_coursecat::instance($catid, IGNORE_MISSING);
            if ($ctx) {
                $contexts[(int) $ctx->id] = $catid;
            }
        }
        if (!$contexts) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($contexts), SQL_PARAMS_NAMED, 'cx');
        $bycontext = [];
        foreach ($DB->get_records_select('cohort', "contextid $in", $params, 'name', 'id, contextid, name') as $c) {
            $bycontext[(int) $c->contextid][(int) $c->id] = format_string($c->name);
        }
        foreach (array_keys($contexts) as $ctxid) {
            if (!empty($bycontext[$ctxid])) {
                return $bycontext[$ctxid];
            }
        }
        return [];
    }

    /**
     * Brigadas del curso resueltas.
     *
     * @param int $courseid
     * @return array source (cohorts|groups), names (id => nombre), members (id => userids), byuser (userid => ids)
     */
    public static function resolve(int $courseid): array {
        if (isset(self::$cache[$courseid])) {
            return self::$cache[$courseid];
        }
        $setting = self::setting();
        $data = null;
        if ($setting !== self::SOURCE_GROUPS) {
            $data = self::from_cohorts($courseid);
            if ($setting === self::SOURCE_AUTO && !$data['names']) {
                $data = null;
            }
        }
        if ($data === null) {
            $data = self::from_groups($courseid);
        }
        return self::$cache[$courseid] = $data;
    }

    /**
     * Brigadas a partir de las cohortes de la categoría (solo las que tienen estudiantes matriculados en el curso).
     *
     * @param int $courseid
     * @return array
     */
    private static function from_cohorts(int $courseid): array {
        global $DB;
        $data = ['source' => self::SOURCE_COHORTS, 'names' => [], 'members' => [], 'byuser' => []];
        $categoryid = (int) $DB->get_field('course', 'category', ['id' => $courseid]);
        $cohorts = self::category_cohorts($categoryid);
        if (!$cohorts) {
            return $data;
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($cohorts), SQL_PARAMS_NAMED, 'co');
        $sql = "SELECT DISTINCT cm.cohortid, cm.userid
                  FROM {cohort_members} cm
                  JOIN {user_enrolments} ue ON ue.userid = cm.userid
                  JOIN {enrol} e ON e.id = ue.enrolid AND e.courseid = :courseid
                 WHERE cm.cohortid $in";
        $rs = $DB->get_recordset_sql($sql, $params + ['courseid' => $courseid]);
        foreach ($rs as $row) {
            $data['members'][(int) $row->cohortid][] = (int) $row->userid;
        }
        $rs->close();
        foreach ($cohorts as $id => $name) {
            if (!empty($data['members'][$id])) {
                $data['names'][$id] = $name;
            }
        }
        $data['members'] = array_intersect_key($data['members'], $data['names']);
        // Brigada de cada estudiante: la cohorte más pequeña a la que pertenece (si también está la del año, gana la brigada).
        $sizes = $DB->get_records_sql_menu(
            "SELECT cohortid, COUNT(1) FROM {cohort_members} WHERE cohortid $in GROUP BY cohortid",
            $params
        );
        foreach ($data['members'] as $id => $uids) {
            foreach ($uids as $uid) {
                $data['byuser'][$uid][] = $id;
            }
        }
        foreach ($data['byuser'] as $uid => $ids) {
            usort($ids, fn($a, $b) => ((int) ($sizes[$a] ?? 0) <=> (int) ($sizes[$b] ?? 0)) ?: strcmp(
                $data['names'][$a],
                $data['names'][$b]
            ));
            $data['byuser'][$uid] = $ids;
        }
        return $data;
    }

    /**
     * Brigadas a partir de los grupos del curso.
     *
     * @param int $courseid
     * @return array
     */
    private static function from_groups(int $courseid): array {
        $data = ['source' => self::SOURCE_GROUPS, 'names' => [], 'members' => [], 'byuser' => []];
        foreach (groups_get_all_groups($courseid, 0, 0, 'g.id, g.name') as $g) {
            $data['names'][(int) $g->id] = format_string($g->name);
        }
        $sql = "SELECT gm.id, gm.userid, gm.groupid
                  FROM {groups_members} gm
                  JOIN {groups} g ON g.id = gm.groupid
                 WHERE g.courseid = :courseid";
        foreach (helper::fetch($sql, ['courseid' => $courseid]) as $row) {
            $data['members'][(int) $row->groupid][] = (int) $row->userid;
        }
        foreach ($data['names'] as $id => $name) {
            foreach ($data['members'][$id] ?? [] as $uid) {
                $data['byuser'][$uid][] = $id;
            }
        }
        foreach ($data['byuser'] as $uid => $ids) {
            usort($ids, fn($a, $b) => strcmp($data['names'][$a], $data['names'][$b]));
            $data['byuser'][$uid] = $ids;
        }
        return $data;
    }

    /**
     * Las brigadas salen de cohortes.
     *
     * @param int $courseid
     * @return bool
     */
    public static function uses_cohorts(int $courseid): bool {
        return self::resolve($courseid)['source'] === self::SOURCE_COHORTS;
    }

    /**
     * Brigadas que el usuario actual puede elegir en el filtro (con grupos separados, solo las suyas).
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @return \stdClass[] id => (id, name)
     */
    public static function visible(\stdClass $course, \context_course $context): array {
        $data = self::resolve((int) $course->id);
        $allowed = helper::allowed_userids($course, $context);
        $out = [];
        foreach ($data['names'] as $id => $name) {
            $members = $data['members'][$id] ?? [];
            if ($allowed !== null && !array_intersect($members, $allowed)) {
                continue;
            }
            $out[$id] = (object) ['id' => $id, 'name' => $name];
        }
        return $out;
    }

    /**
     * Estudiantes de una brigada del curso.
     *
     * @param int $courseid
     * @param int $id
     * @return int[]
     */
    public static function members(int $courseid, int $id): array {
        return self::resolve($courseid)['members'][$id] ?? [];
    }

    /**
     * Brigada de cada estudiante. Con cohortes, solo la más pequeña (su brigada); con grupos, todos sus grupos.
     *
     * @param int $courseid
     * @return string[][] userid => [nombres]
     */
    public static function labels(int $courseid): array {
        $data = self::resolve($courseid);
        $out = [];
        foreach ($data['byuser'] as $uid => $ids) {
            $ids = $data['source'] === self::SOURCE_COHORTS ? array_slice($ids, 0, 1) : $ids;
            $out[$uid] = array_map(fn($id) => $data['names'][$id], $ids);
        }
        return $out;
    }

    /**
     * Brigada de un estudiante como texto.
     *
     * @param int $courseid
     * @param int $userid
     * @return string
     */
    public static function label(int $courseid, int $userid): string {
        return implode(', ', self::labels($courseid)[$userid] ?? []);
    }

    /**
     * Estudiantes que están en más de una brigada de la categoría (con cohortes).
     *
     * @param int $courseid
     * @return int[]
     */
    public static function in_several(int $courseid): array {
        $data = self::resolve($courseid);
        if ($data['source'] !== self::SOURCE_COHORTS) {
            return [];
        }
        // Estar en una cohorte y en otra que la contiene (el año y su brigada) es lo normal; se avisa solo si las dos
        // cohortes no están una dentro de la otra.
        $sets = array_map('array_flip', $data['members']);
        $inside = fn(int $a, int $b) => !array_diff_key($sets[$a], $sets[$b]);
        $out = [];
        foreach ($data['byuser'] as $uid => $ids) {
            foreach ($ids as $i => $a) {
                foreach (array_slice($ids, $i + 1) as $b) {
                    if (!$inside($a, $b) && !$inside($b, $a)) {
                        $out[] = $uid;
                        continue 3;
                    }
                }
            }
        }
        return $out;
    }
}
