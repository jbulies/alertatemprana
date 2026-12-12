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
 * Assessments graded with a Moodle scale (for example Mal, Regular, Bien, Excelente).
 *
 * Moodle stores the chosen option as a number from 1 to n. For the risk, each option is turned into an equivalent
 * percentage that can be averaged with numeric grades:
 * - in the Cuban profile, a four-option scale is worth the same as the 2 to 5 grade over 5 (40, 60, 80 and 100 %);
 * - otherwise, the option from which it passes is worth the pass percentage of the settings, the highest 100 % and
 *   the others are spread linearly in between (the failing ones, between 0 and the pass mark).
 *
 * A scale with "Grade to pass" counts in the risk; in the Cuban profile, also a four-option one
 * without it, which passes from the second option (Regular). The others (for example, forum ratings) do not count.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scales {
    /** @var array Options already read in this request, per scale. */
    private static $cache = [];

    /**
     * Options of a scale, from the lowest to the highest, numbered from 1.
     *
     * @param int $scaleid
     * @return string[]|null value => name; null if the scale does not exist
     */
    public static function options(int $scaleid): ?array {
        global $DB;
        if (!array_key_exists($scaleid, self::$cache)) {
            $scale = $scaleid > 0 ? $DB->get_field('scale', 'scale', ['id' => $scaleid]) : false;
            $options = $scale === false ? [] : array_values(array_filter(
                array_map(fn($o) => format_string(trim($o)), explode(',', (string) $scale)),
                fn($o) => $o !== ''
            ));
            self::$cache[$scaleid] = $options ? array_combine(range(1, count($options)), $options) : null;
        }
        return self::$cache[$scaleid];
    }

    /**
     * Value of the scale from which it passes, or null if the assessment does not count in the risk.
     *
     * @param \stdClass $item Grade item (gradetype, scaleid, gradepass).
     * @return int|null
     */
    public static function pass_value(\stdClass $item): ?int {
        $options = self::options((int) $item->scaleid);
        if ($options === null || count($options) < 2) {
            return null;
        }
        if ((float) ($item->gradepass ?? 0) > 0) {
            return max(1, min(count($options), (int) round((float) $item->gradepass)));
        }
        return profile::is_cuba() && count($options) === 4 ? 2 : null;
    }

    /**
     * Equivalent percentage of a value of the scale.
     *
     * @param float $value Stored value (1 to n).
     * @param int $count Number of options.
     * @param int $pass Value from which it passes.
     * @param float $passpercent Pass percentage of the settings.
     * @return float
     */
    public static function pct(float $value, int $count, int $pass, float $passpercent): float {
        $value = max(1.0, min((float) $count, $value));
        if (profile::is_cuba() && $count === 4) {
            return 20 * ($value + 1);
        }
        if ($value >= $pass) {
            return $pass >= $count ? 100.0 : $passpercent + (100 - $passpercent) * ($value - $pass) / ($count - $pass);
        }
        return $passpercent * ($value - 1) / ($pass - 1);
    }

    /**
     * Grade of a gradebook assessment for display: the option of the scale, or "grade / maximum (percentage)".
     *
     * @param array $item Assessment of the engine (max, scale).
     * @param float $grade Stored value.
     * @param float $pct Percentage (equivalent, if it is a scale).
     * @return string
     */
    public static function result(array $item, float $grade, float $pct): string {
        if (!empty($item['scale'])) {
            $options = $item['scale']['options'];
            return $options[max(1, min(count($options), (int) round($grade)))];
        }
        return round($grade, 2) . ' / ' . round($item['max'], 2) . ' (' . round($pct) . ' %)';
    }

    /**
     * Forgets the scales read (tests).
     */
    public static function reset(): void {
        self::$cache = [];
    }
}
