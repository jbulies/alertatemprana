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
 * Peso real de cada evaluación en la nota final del curso, según la configuración del libro de calificaciones.
 *
 * Respeta categorías anidadas y los modos de agregación más usados: media de calificaciones, media ponderada,
 * media ponderada simple, media con crédito extra y natural (suma de calificaciones, con pesos modificados).
 * El resultado de cada evaluación es la fracción (0 a 1) que aporta a la nota final del curso.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradeweights {
    /** @var int Media de calificaciones. */
    private const MEAN = 0;
    /** @var int Media ponderada. */
    private const WEIGHTED_MEAN = 10;
    /** @var int Media ponderada simple (pesa la nota máxima). */
    private const SIMPLE_WEIGHTED_MEAN = 11;
    /** @var int Media con crédito extra. */
    private const MEAN_EXTRACREDIT = 12;
    /** @var int Natural (suma de calificaciones). */
    private const SUM = 13;

    /** @var array Caché de la petición. */
    private static array $cache = [];

    /**
     * Fracción que cada ítem calificable aporta a la nota final del curso.
     *
     * @param int $courseid
     * @return float[] Id del ítem de calificación => fracción (0 a 1). Vacío si el libro no tiene estructura utilizable.
     */
    public static function fractions(int $courseid): array {
        global $DB;
        if (isset(self::$cache[$courseid])) {
            return self::$cache[$courseid];
        }
        $cats = $DB->get_records('grade_categories', ['courseid' => $courseid], '', 'id, parent, aggregation');
        $items = $DB->get_records(
            'grade_items',
            ['courseid' => $courseid],
            'sortorder',
            'id, itemtype, categoryid, iteminstance, gradetype, grademax, grademin, '
                . 'aggregationcoef, aggregationcoef2, weightoverride'
        );
        if (!$cats || !$items) {
            return self::$cache[$courseid] = [];
        }
        // Hijos de cada categoría: ítems sueltos y subcategorías (por su ítem de categoría).
        $children = [];
        $root = 0;
        foreach ($cats as $cat) {
            $children[(int) $cat->id] = [];
            if (empty($cat->parent)) {
                $root = (int) $cat->id;
            }
        }
        $catitem = [];
        foreach ($items as $item) {
            if ($item->itemtype === 'category') {
                $catitem[(int) $item->iteminstance] = $item;
            }
        }
        foreach ($items as $item) {
            if (($item->itemtype === 'mod' || $item->itemtype === 'manual') && isset($children[(int) $item->categoryid])) {
                if ((int) $item->gradetype === 1 && (float) $item->grademax > (float) $item->grademin) {
                    $children[(int) $item->categoryid][] = ['item' => $item, 'cat' => 0];
                }
            }
        }
        foreach ($cats as $cat) {
            if (!empty($cat->parent) && isset($children[(int) $cat->parent]) && isset($catitem[(int) $cat->id])) {
                $children[(int) $cat->parent][] = ['item' => $catitem[(int) $cat->id], 'cat' => (int) $cat->id];
            }
        }
        $result = [];
        if ($root) {
            self::walk($root, 1.0, $cats, $children, $result, 0);
        }
        return self::$cache[$courseid] = $result;
    }

    /**
     * Reparte el peso de una categoría entre sus hijos y baja por el árbol.
     *
     * @param int $catid
     * @param float $share Fracción de la nota final que corresponde a esta categoría.
     * @param array $cats
     * @param array $children
     * @param float[] $result
     * @param int $depth
     * @return void
     */
    private static function walk(int $catid, float $share, array $cats, array $children, array &$result, int $depth): void {
        if ($depth > 10 || empty($children[$catid])) {
            return;
        }
        $kids = $children[$catid];
        $agg = (int) $cats[$catid]->aggregation;
        $raw = [];
        $override = 0.0;
        foreach ($kids as $i => $kid) {
            $item = $kid['item'];
            $range = max(0.0, (float) $item->grademax - (float) $item->grademin);
            $coef = (float) $item->aggregationcoef;
            switch ($agg) {
                case self::WEIGHTED_MEAN:
                    $raw[$i] = max(0.0, $coef);
                    break;
                case self::SIMPLE_WEIGHTED_MEAN:
                    $raw[$i] = $range;
                    break;
                case self::MEAN_EXTRACREDIT:
                    $raw[$i] = $coef > 0 ? 0.0 : 1.0;
                    break;
                case self::SUM:
                    if (abs($coef - 1.0) < 1e-9 && !(int) $item->weightoverride) {
                        $raw[$i] = 0.0; // Crédito extra: no cuenta para el riesgo.
                    } else if ((int) $item->weightoverride) {
                        $raw[$i] = -1.0; // Se resuelve abajo.
                        $override += max(0.0, (float) $item->aggregationcoef2);
                    } else {
                        $raw[$i] = $range;
                    }
                    break;
                default:
                    $raw[$i] = 1.0; // Media, mediana, mínimo, máximo, moda.
            }
        }
        $fractions = [];
        if ($agg === self::SUM) {
            $free = array_sum(array_filter($raw, fn($v) => $v >= 0));
            $left = max(0.0, 1.0 - $override);
            foreach ($raw as $i => $v) {
                if ($v < 0) {
                    $fractions[$i] = max(0.0, (float) $kids[$i]['item']->aggregationcoef2);
                } else {
                    $fractions[$i] = $free > 0 ? $left * $v / $free : 0.0;
                }
            }
        } else {
            $sum = array_sum($raw);
            foreach ($raw as $i => $v) {
                $fractions[$i] = $sum > 0 ? $v / $sum : 1 / count($raw);
            }
        }
        $total = array_sum($fractions);
        foreach ($kids as $i => $kid) {
            $f = $total > 0 ? $fractions[$i] / $total : 1 / count($kids);
            if ($kid['cat']) {
                self::walk($kid['cat'], $share * $f, $cats, $children, $result, $depth + 1);
            } else {
                $result[(int) $kid['item']->id] = $share * $f;
            }
        }
    }

    /**
     * Peso de cada ítem de calificación de un tipo de actividad (cuestionarios, tareas...).
     *
     * @param int $courseid
     * @param string $module Nombre del módulo (quiz, assign...).
     * @return float[] Id de la instancia => fracción.
     */
    public static function by_instance(int $courseid, string $module): array {
        global $DB;
        $fractions = self::fractions($courseid);
        if (!$fractions) {
            return [];
        }
        $out = [];
        $rows = $DB->get_records(
            'grade_items',
            ['courseid' => $courseid, 'itemtype' => 'mod', 'itemmodule' => $module],
            '',
            'id, iteminstance'
        );
        foreach ($rows as $row) {
            if (isset($fractions[(int) $row->id])) {
                $out[(int) $row->iteminstance] = $fractions[(int) $row->id];
            }
        }
        return $out;
    }

    /**
     * Rellena los huecos de una lista de pesos: lo que no tiene peso conocido toma el promedio de los demás, y si ninguno
     * lo tiene, todos pesan igual.
     *
     * @param array $known clave => peso o null.
     * @return float[]
     */
    public static function complete(array $known): array {
        $positive = array_filter($known, fn($w) => $w !== null && $w > 0);
        if (!$positive) {
            return array_fill_keys(array_keys($known), 1.0);
        }
        $mean = array_sum($positive) / count($positive);
        $out = [];
        foreach ($known as $key => $w) {
            $out[$key] = $w === null ? $mean : (float) $w;
        }
        return $out;
    }

    /**
     * Vacía la caché (para pruebas).
     *
     * @return void
     */
    public static function reset(): void {
        self::$cache = [];
    }
}
