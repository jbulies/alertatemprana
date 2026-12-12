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
 * Real weight of each assessment in the final grade of the course, according to the gradebook setup.
 *
 * It honours nested categories and the most used aggregation methods: mean of grades, weighted mean,
 * simple weighted mean, mean with extra credit and natural (sum of grades, with modified weights).
 * The result for each assessment is the fraction (0 to 1) it contributes to the final grade of the course.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradeweights {
    /** @var int Mean of grades. */
    private const MEAN = 0;
    /** @var int Media ponderada. */
    private const WEIGHTED_MEAN = 10;
    /** @var int Simple weighted mean (the maximum grade weighs). */
    private const SIMPLE_WEIGHTED_MEAN = 11;
    /** @var int Mean with extra credit. */
    private const MEAN_EXTRACREDIT = 12;
    /** @var int Natural (sum of grades). */
    private const SUM = 13;

    /** @var array Request cache. */
    private static array $cache = [];

    /**
     * Fraction each gradable item contributes to the final grade of the course.
     *
     * @param int $courseid
     * @return float[] Grade item id => fraction (0 to 1). Empty if the gradebook has no usable structure.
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
        // Children of each category: single items and subcategories (by their category item).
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
     * Shares the weight of a category among its children and goes down the tree.
     *
     * @param int $catid
     * @param float $share Fraction of the final grade that belongs to this category.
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
                        $raw[$i] = 0.0; // Extra credit: it does not count for the risk.
                    } else if ((int) $item->weightoverride) {
                        $raw[$i] = -1.0; // Resolved below.
                        $override += max(0.0, (float) $item->aggregationcoef2);
                    } else {
                        $raw[$i] = $range;
                    }
                    break;
                default:
                    $raw[$i] = 1.0; // Mean, median, minimum, maximum, mode.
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
     * Weight of each grade item of an activity type (quizzes, assignments...).
     *
     * @param int $courseid
     * @param string $module Module name (quiz, assign...).
     * @return float[] Instance id => fraction.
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
     * Fills the gaps of a list of weights: whatever has no known weight takes the average of the others, and if none
     * has it, all weigh the same.
     *
     * @param array $known key => weight or null.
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
     * Empties the cache (for tests).
     *
     * @return void
     */
    public static function reset(): void {
        self::$cache = [];
    }
}
