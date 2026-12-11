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
 * Evaluaciones de un estudiante para quien no es profesor del curso (profesor guía, jefe de año).
 *
 * Solo se muestran las que el propio estudiante ya puede ver en su libro de calificaciones: una evaluación o una nota
 * ocultas (o con fecha de publicación futura) no aparecen, para que nadie conozca una nota antes que el estudiante.
 *
 * Se leen en lote (dos consultas por curso, sea cual sea el número de estudiantes): las pantallas del guía y del jefe de
 * año muestran a decenas de estudiantes en varias asignaturas.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradeview {
    /**
     * Evaluaciones calificadas del estudiante, visibles para él.
     *
     * @param int $courseid
     * @param array $data Resultado del calculador que incluye al estudiante.
     * @param int $userid
     * @param bool $onlyfailed Solo las desaprobadas.
     * @return array[] name, category, result, pass, date, failed (ordenadas de la más reciente a la más antigua)
     */
    public static function evaluations(int $courseid, array $data, int $userid, bool $onlyfailed): array {
        return self::evaluations_bulk($courseid, $data, [$userid], $onlyfailed)[$userid] ?? [];
    }

    /**
     * Evaluaciones calificadas y visibles de varios estudiantes de un curso.
     *
     * @param int $courseid
     * @param array $data Resultado del calculador del curso.
     * @param int[] $userids
     * @param bool $onlyfailed Solo las desaprobadas.
     * @return array[] userid => evaluaciones (como evaluations())
     */
    public static function evaluations_bulk(int $courseid, array $data, array $userids, bool $onlyfailed): array {
        global $DB;
        $userids = array_values(array_filter(array_map('intval', $userids), fn($u) => isset($data['users'][$u])));
        if (!$userids) {
            return [];
        }
        $now = time();
        $hidden = fn($v) => (int) $v === 1 || (int) $v > $now;
        // Elementos del libro con su categoría y la visibilidad del elemento y de su categoría (una consulta).
        $sql = "SELECT gi.id, gi.itemtype, gi.itemmodule, gi.iteminstance, gi.hidden, gc.fullname AS catname, gc.depth,
                       ci.hidden AS cathidden
                  FROM {grade_items} gi
             LEFT JOIN {grade_categories} gc ON gc.id = gi.categoryid
             LEFT JOIN {grade_items} ci ON ci.itemtype = 'category' AND ci.iteminstance = gi.categoryid
                 WHERE gi.courseid = :courseid";
        $items = [];
        $byquiz = [];
        foreach (helper::fetch($sql, ['courseid' => $courseid]) as $gi) {
            $items[(int) $gi->id] = $gi;
            if ($gi->itemtype === 'mod' && $gi->itemmodule === 'quiz') {
                $byquiz[(int) $gi->iteminstance] = (int) $gi->id;
            }
        }
        if (!$items) {
            return [];
        }
        // Visibilidad y fecha de la nota de cada estudiante (una consulta para todos).
        [$iin, $iparams] = $DB->get_in_or_equal(array_keys($items), SQL_PARAMS_NAMED, 'gi');
        [$uin, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'us');
        $grades = [];
        $gsql = "SELECT id, itemid, userid, hidden, timemodified FROM {grade_grades} WHERE itemid $iin AND userid $uin";
        foreach (helper::fetch($gsql, $iparams + $uparams) as $g) {
            $grades[(int) $g->userid][(int) $g->itemid] = $g;
        }
        $visible = function (?\stdClass $gi, ?\stdClass $gg) use ($hidden): bool {
            return $gi !== null && !$hidden($gi->hidden) && !$hidden($gi->cathidden ?? 0) && !$hidden($gg->hidden ?? 0);
        };
        // La categoría solo informa si el profesor organizó el libro en categorías (la raíz del curso no cuenta).
        $category = fn(?\stdClass $gi) => $gi && (int) $gi->depth > 1 ? format_string($gi->catname) : '';
        $meta = $data['meta'];
        $fmt = get_string('strftimedatefullshort', 'langconfig');
        $strfailed = get_string('evalstate_failed', 'local_alertatemprana');
        $strpassed = get_string('evalstate_passed', 'local_alertatemprana');
        $result = [];
        foreach ($userids as $userid) {
            $r = $data['users'][$userid];
            $mine = $grades[$userid] ?? [];
            $out = [];
            foreach ($meta['quizzes'] as $qid => $qi) {
                $st = $r['items']['q' . $qid] ?? null;
                $iid = $byquiz[(int) $qid] ?? 0;
                $gi = $items[$iid] ?? null;
                $gg = $mine[$iid] ?? null;
                if (!$st || $st['pct'] === null || !$visible($gi, $gg) || ($onlyfailed && $st['state'] !== 'failed')) {
                    continue;
                }
                $out[] = [
                    'name' => $qi['name'],
                    'category' => $category($gi),
                    'result' => round($st['pct']) . ' %',
                    'pass' => round($qi['passpct']) . ' %',
                    'time' => (int) ($gg->timemodified ?? 0),
                    'failed' => $st['state'] === 'failed',
                ];
            }
            foreach ($meta['items'] as $iid => $item) {
                $st = $r['items']['g' . $iid] ?? null;
                $gi = $items[(int) $iid] ?? null;
                $gg = $mine[(int) $iid] ?? null;
                if (!$st || $st['pct'] === null || !$visible($gi, $gg) || ($onlyfailed && $st['state'] !== 'failed')) {
                    continue;
                }
                $out[] = [
                    'name' => $item['name'],
                    'category' => $category($gi),
                    'result' => round((float) $st['grade'], 2) . ' / ' . round($item['max'], 2) . ' (' . round($st['pct']) . ' %)',
                    'pass' => round($item['passpct']) . ' %',
                    'time' => (int) ($gg->timemodified ?? 0),
                    'failed' => $st['state'] === 'failed',
                ];
            }
            usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
            foreach ($out as &$e) {
                $e['date'] = $e['time'] ? userdate($e['time'], $fmt) : '';
                $e['hascategory'] = $e['category'] !== '';
                $e['stateclass'] = $e['failed'] ? 'lat-lv3' : 'lat-lv1';
                $e['state'] = $e['failed'] ? $strfailed : $strpassed;
            }
            unset($e);
            $result[$userid] = $out;
        }
        return $result;
    }
}
