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
 * Total del curso de cada estudiante, tal como lo ve en su libro de calificaciones: la mejor estimación de la nota
 * final mientras el curso está en marcha (y la nota final, cuando el profesor la edita a mano).
 *
 * El porcentaje se calcula como lo hace Moodle: un total agregado se mide sobre lo calificado hasta hoy para ese
 * estudiante (rawgrademin y rawgrademax de su nota), no sobre el máximo del curso. Con la agregación «Natural» (suma de
 * puntos) y «solo las calificaciones no vacías», leer el total sobre el máximo del curso daría casi a todo el año por
 * desaprobado al principio del curso.
 *
 * No se da total si está pendiente de recalcular (Moodle lo recalcula al abrir el libro; la tarea nocturna lo hace con
 * regrade_if_needed()), ni a quien tiene notas ocultas en el curso, salvo que el profesor haya puesto la nota final.
 *
 * Una consulta por curso, sea cual sea el número de estudiantes.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class coursetotals {
    /** @var int Evaluaciones calificadas que hacen falta para tener en cuenta el total (con una, el total es esa evaluación). */
    public const MIN_EVALS = 2;

    /** @var float Recorrido máximo del total para mostrarlo en su escala («2,6 de 5»); por encima, en porcentaje. */
    private const SCALE_MAX = 10;

    /** @var string Ajuste del plugin con los cursos cuyo libro no se pudo recalcular (JSON courseid => fecha). */
    private const ERRORS = 'regradeerrors';

    /**
     * Totales del curso de varios estudiantes.
     *
     * @param int $courseid
     * @param int[] $userids
     * @param float $defaultpass Porcentaje para aprobar si el total del curso no tiene «calificación para aprobar».
     * @param array|null $info Se rellena con pending ('' si está al día; 'pending' si está pendiente de recalcular;
     *     'error' si el libro no se pudo recalcular), hidden (estudiantes sin total por tener notas ocultas) y nopass (no
     *     se sabe con qué nota se aprueba: ver pass_pct()).
     * @return array[] userid => [pct, text, final (lo editó el profesor), failing, passpct, passtext]; solo los que tienen un total
     *     visible para el estudiante.
     */
    public static function bulk(int $courseid, array $userids, float $defaultpass, ?array &$info = null): array {
        global $DB, $CFG;
        $info = ['pending' => '', 'hidden' => 0, 'nopass' => false];
        if (!$userids) {
            return [];
        }
        require_once($CFG->libdir . '/gradelib.php');
        // El total del curso y las notas de los estudiantes, en una sola consulta; con cuántas notas ocultas tiene cada
        // estudiante en el resto del curso (el total las incluye, pero el estudiante no las ve).
        $now = time();
        [$in, $params] = $DB->get_in_or_equal(array_map('intval', $userids), SQL_PARAMS_NAMED, 'tu');
        $sql = "SELECT gg.id, gg.userid, gg.finalgrade, gg.rawgrademin, gg.rawgrademax, gg.overridden, gg.hidden,
                       gi.grademin, gi.grademax, gi.gradepass, gi.hidden AS itemhidden, gi.calculation, gi.needsupdate,
                       (SELECT COUNT(1)
                          FROM {grade_grades} hg
                          JOIN {grade_items} hi ON hi.id = hg.itemid
                         WHERE hi.courseid = gi.courseid AND hi.itemtype <> 'course' AND hg.userid = gg.userid
                               AND hg.finalgrade IS NOT NULL
                               AND (hi.hidden = 1 OR hi.hidden > :now1 OR hg.hidden = 1 OR hg.hidden > :now2)) AS hiddengrades
                  FROM {grade_items} gi
                  JOIN {grade_grades} gg ON gg.itemid = gi.id
                 WHERE gi.courseid = :courseid AND gi.itemtype = 'course' AND gg.userid $in AND gg.finalgrade IS NOT NULL";
        $grades = $DB->get_records_sql($sql, $params + ['courseid' => $courseid, 'now1' => $now, 'now2' => $now]);
        $item = $grades ? reset($grades) : null;
        $hidden = fn($v) => (int) $v === 1 || (int) $v > $now;
        if (!$item || $hidden($item->itemhidden)) {
            return [];
        }
        // Pendiente de recalcular (tras cambiar ponderaciones, máximos o evaluaciones): el total guardado puede ser viejo.
        // Si la tarea nocturna ya lo intentó y falló, es un error del libro (por ejemplo, una fórmula mal escrita).
        if (!empty($item->needsupdate)) {
            $info['pending'] = self::regrade_failed($courseid) ? 'error' : 'pending';
            return [];
        }
        // Con notas ocultas, Moodle (por defecto) no le muestra el total al estudiante, o se lo muestra sin ellas; solo si
        // el sitio o el curso eligen mostrar el total real, el guardado es el que ve.
        $realtotal = (int) grade_get_setting(
            $courseid,
            'report_user_showtotalsifcontainhidden',
            $CFG->grade_report_user_showtotalsifcontainhidden ?? GRADE_REPORT_HIDE_TOTAL_IF_CONTAINS_HIDDEN
        ) === GRADE_REPORT_SHOW_REAL_TOTAL_IF_CONTAINS_HIDDEN;
        $range = (float) $item->grademax - (float) $item->grademin;
        $passpct = self::pass_pct($courseid, $item, $defaultpass);
        if ($passpct === null) {
            // Escala que no empieza en 0, sin «Calificación para aprobar» ni forma de deducirla: no se sabe quién aprueba
            // (el porcentaje del plugin sobre ese recorrido daría, en una escala de 2 a 5, un 3,8). El total no se usa,
            // como si estuviera oculto: ni aprobado ni desaprobado, también en el historial.
            $info['nopass'] = true;
            return [];
        }
        $passtext = self::pass_text($passpct, $item);
        // Un total calculado con una fórmula se mide sobre el recorrido del elemento (salvo que el curso diga lo contrario),
        // como en grade_grade::get_grade_min_and_max().
        $useitem = !empty($item->calculation)
            && (int) grade_get_setting($courseid, 'minmaxtouse', $CFG->grade_minmaxtouse) !== GRADE_MIN_MAX_FROM_GRADE_GRADE;
        $out = [];
        foreach ($grades as $g) {
            $final = (int) $g->overridden > 0;
            if ($hidden($g->hidden)) {
                continue;
            }
            // Con notas ocultas, el estudiante no ve ese total (o lo ve sin ellas); la nota final del profesor sí cuenta.
            if (!$final && !$realtotal && (int) $g->hiddengrades > 0) {
                $info['hidden']++;
                continue;
            }
            $min = $useitem ? (float) $item->grademin : (float) $g->rawgrademin;
            $max = $useitem ? (float) $item->grademax : (float) $g->rawgrademax;
            if ($max <= $min) {
                continue;
            }
            $pct = max(0.0, min(100.0, 100 * ((float) $g->finalgrade - $min) / ($max - $min)));
            $out[(int) $g->userid] = [
                'pct' => $pct,
                'text' => self::text($pct, $item, $final),
                'final' => $final,
                'failing' => $pct < $passpct - 1e-6,
                'passpct' => $passpct,
                'passtext' => $passtext,
            ];
        }
        return $out;
    }

    /**
     * Porcentaje para aprobar el total del curso: su «Calificación para aprobar»; si no la tiene, la de sus evaluaciones
     * cuando todas las de la misma escala que el total coinciden (en una escala de 2 a 5, el 3 de todas); si tampoco,
     * el porcentaje del plugin, pero solo si la escala empieza en 0. Si empieza más arriba, null: sobre ese recorrido el
     * porcentaje del plugin no tendría sentido.
     *
     * @param int $courseid
     * @param \stdClass $item Total del curso (grademin, grademax, gradepass).
     * @param float $defaultpass Porcentaje para aprobar del plugin.
     * @return float|null
     */
    public static function pass_pct(int $courseid, \stdClass $item, float $defaultpass): ?float {
        $min = (float) $item->grademin;
        $range = (float) $item->grademax - $min;
        if ($range <= 0) {
            return null;
        }
        if ((float) $item->gradepass > 0) {
            return 100 * ((float) $item->gradepass - $min) / $range;
        }
        $deduced = self::deduced_pass($courseid, $min, (float) $item->grademax);
        if ($deduced !== null) {
            return 100 * ($deduced - $min) / $range;
        }
        return $min > 0 ? null : $defaultpass;
    }

    /**
     * «Calificación para aprobar» común a las evaluaciones del curso con la misma escala que el total. Null si ninguna la
     * tiene o si no coinciden.
     *
     * @param int $courseid
     * @param float $min
     * @param float $max
     * @return float|null
     */
    public static function deduced_pass(int $courseid, float $min, float $max): ?float {
        global $DB;
        $values = $DB->get_fieldset_sql(
            "SELECT DISTINCT gradepass
               FROM {grade_items}
              WHERE courseid = :courseid AND itemtype IN ('mod', 'manual') AND gradetype = 1 AND gradepass > 0
                    AND grademin > :min1 AND grademin < :min2 AND grademax > :max1 AND grademax < :max2",
            ['courseid' => $courseid, 'min1' => $min - 1e-4, 'min2' => $min + 1e-4, 'max1' => $max - 1e-4,
                'max2' => $max + 1e-4]
        );
        $values = array_unique(array_map(fn($v) => round((float) $v, 4), $values));
        return count($values) === 1 ? (float) reset($values) : null;
    }

    /**
     * Nota para aprobar en la escala del total si es corta («3,0»), o en porcentaje («60 %»).
     *
     * @param float $passpct
     * @param \stdClass $item Total del curso.
     * @return string
     */
    public static function pass_text(float $passpct, \stdClass $item): string {
        $range = (float) $item->grademax - (float) $item->grademin;
        if ($range > 0 && (float) $item->grademax <= self::SCALE_MAX) {
            return format_float((float) $item->grademin + $passpct / 100 * $range, 1);
        }
        return get_string('total_pct', 'local_alertatemprana', round($passpct));
    }

    /**
     * Lo desaprobado de cada estudiante en el curso, con las mismas reglas que Mi año: evaluaciones desaprobadas que ya
     * ve y si el total del curso está por debajo del aprobado (con al menos MIN_EVALS evaluaciones calificadas).
     * Para la instantánea diaria. Cuatro consultas para todo el curso.
     *
     * @param int $courseid
     * @param array $data Resultado del calculador del curso.
     * @param int[] $userids
     * @param float $defaultpass Porcentaje para aprobar del curso.
     * @return array[] userid => [failedevals, totalfailing (1, 0 o null sin total)]
     */
    public static function failed_summary(int $courseid, array $data, array $userids, float $defaultpass): array {
        $evals = gradeview::evaluations_bulk($courseid, $data, $userids, false);
        $totals = self::bulk($courseid, $userids, $defaultpass);
        $out = [];
        foreach ($userids as $uid) {
            $list = $evals[$uid] ?? [];
            $total = count($list) >= self::MIN_EVALS ? ($totals[$uid] ?? null) : null;
            $out[(int) $uid] = [
                'failedevals' => count(array_filter($list, fn($e) => $e['failed'])),
                'totalfailing' => $total ? (int) $total['failing'] : null,
            ];
        }
        return $out;
    }

    /**
     * Recalcula el libro de calificaciones del curso si Moodle lo dejó pendiente (lo mismo que hace al abrirlo). Para la
     * tarea nocturna: así los informes no esperan a que alguien abra el libro, y la página no carga con ese trabajo.
     *
     * Si Moodle no puede recalcularlo (por ejemplo, por una fórmula mal escrita), se recuerda: la pantalla dice «Error en el
     * libro» en vez de «Pendiente» y el diagnóstico del curso lo explica.
     *
     * @param int $courseid
     * @return array [done (si hizo falta recalcular), errors (mensajes de Moodle si no pudo)]
     */
    public static function regrade_if_needed(int $courseid): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        if (!grade_needs_regrade_final_grades($courseid)) {
            self::set_regrade_failed($courseid, false);
            return ['done' => false, 'errors' => []];
        }
        try {
            $result = grade_regrade_final_grades($courseid);
            $errors = $result === true ? [] : array_map('strval', array_values((array) $result));
        } catch (\Throwable $e) {
            $errors = [$e->getMessage()];
        }
        // Moodle puede terminar sin errores pero dejar algún elemento pendiente: también es un fallo.
        if (!$errors && grade_needs_regrade_final_grades($courseid)) {
            $errors = [get_string('diag_coursetotal_error', 'local_alertatemprana')];
        }
        self::set_regrade_failed($courseid, (bool) $errors);
        return ['done' => true, 'errors' => $errors];
    }

    /**
     * La última vez que la tarea nocturna intentó recalcular el libro del curso, Moodle no pudo.
     *
     * @param int $courseid
     * @return bool
     */
    public static function regrade_failed(int $courseid): bool {
        $errors = json_decode((string) get_config('local_alertatemprana', self::ERRORS), true);
        return is_array($errors) && isset($errors[$courseid]);
    }

    /**
     * Recuerda (o olvida) que el libro del curso no se pudo recalcular. Solo escribe si cambia.
     *
     * @param int $courseid
     * @param bool $failed
     */
    private static function set_regrade_failed(int $courseid, bool $failed): void {
        $errors = json_decode((string) get_config('local_alertatemprana', self::ERRORS), true);
        $errors = is_array($errors) ? $errors : [];
        if ($failed === isset($errors[$courseid])) {
            return;
        }
        if ($failed) {
            $errors[$courseid] = time();
        } else {
            unset($errors[$courseid]);
        }
        set_config(self::ERRORS, $errors ? json_encode($errors) : null, 'local_alertatemprana');
    }

    /**
     * Total en la escala del curso si es corta («2,6 de 5»), o en porcentaje.
     *
     * @param float $pct
     * @param \stdClass $item Total del curso.
     * @param bool $final Nota final puesta por el profesor: si es entera, sin decimales («3 de 5»).
     * @return string
     */
    public static function text(float $pct, \stdClass $item, bool $final = false): string {
        $range = (float) $item->grademax - (float) $item->grademin;
        if ($range > 0 && (float) $item->grademax <= self::SCALE_MAX) {
            $value = (float) $item->grademin + $pct / 100 * $range;
            $decimals = $final && abs($value - round($value)) < 0.005 ? 0 : 1;
            return get_string('total_scale', 'local_alertatemprana', (object) ['value' => format_float($value, $decimals),
                'max' => format_float((float) $item->grademax, 0)]);
        }
        return get_string('total_pct', 'local_alertatemprana', round($pct));
    }
}
