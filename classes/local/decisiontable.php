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
 * Decision tables: the grade of an exam (5, 4, 3 or 2) from the grades of its questions.
 *
 * The exam grade is neither the sum nor the average of the questions: it comes from a table with the possible
 * combinations. The default tables are those of Instruction No. 3 of the Cuban Ministry of Public Health (MINSAP)
 * (3, 5 and 7 questions) and one of 10 questions used in faculties; the administrator can change them in the plugin
 * settings.
 *
 * Format (one line per grade): "[questions] grade: combinations", with the combinations separated by spaces.
 * A combination with * is decided by the board of teachers between the table grade and 2; ">=N" means
 * "N or more questions with 2". A combination that appears in two grades is decided by the board between the two.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class decisiontable {
    /** @var string Name of the site setting with the tables. */
    public const SETTING = 'decisiontables';

    /** @var string Default tables. */
    public const DEFAULT = <<<'TABLES'
# Instrucción No. 3 del MINSAP (2015), anexo único. * = la valora el colectivo de profesores.
[3] 5: 5-5-5 5-5-4
[3] 4: 5-5-3 5-4-4 5-4-3 4-4-4 4-4-3
[3] 3: 5-5-2 5-4-2 5-3-3 5-3-2 4-4-2 4-3-3 4-3-2 3-3-3 3-3-2*
[3] 2: >=2
[5] 5: 5-5-5-5-5 5-5-5-5-4 5-5-5-4-4 5-5-5-5-3
[5] 4: 5-5-5-5-2 5-5-5-4-3 5-5-5-4-2 5-5-5-3-3 5-5-5-3-2 5-5-4-4-4 5-5-4-4-3 5-5-4-3-3 5-5-3-3-3 5-5-4-4-2
[5] 4: 5-5-4-3-2 5-4-4-4-4 5-4-4-4-3 5-4-4-4-2 5-4-4-3-3 5-4-4-3-2 4-4-4-4-4 4-4-4-4-3 4-4-4-3-3 4-4-4-4-2
[5] 3: 5-5-3-3-3 5-5-5-2-2* 5-5-4-2-2* 5-5-3-3-2 5-4-3-3-3 5-4-3-3-2 5-3-3-3-3 5-3-3-3-2 4-4-4-3-2 4-4-3-3-3
[5] 3: 4-4-3-3-2 4-3-3-3-3 4-3-3-3-2 3-3-3-3-3 3-3-3-3-2
[5] 2: 5-5-3-2-2 4-4-4-2-2 4-3-3-2-2 4-4-3-2-2 5-4-3-2-2 3-3-3-2-2 5-4-4-2-2 >=3
[7] 5: 5-5-5-5-5-5-5 5-5-5-5-5-5-4 5-5-5-5-5-4-4 5-5-5-5-4-4-4 5-5-5-5-5-5-3
[7] 4: 5-5-5-5-5-5-2 5-5-5-5-5-4-3 5-5-5-5-5-4-2 5-5-5-5-5-3-3 5-5-5-5-5-3-2 5-5-5-5-4-4-3 5-5-5-5-4-4-2
[7] 4: 5-5-5-5-4-3-3 5-5-5-5-4-3-2 5-5-5-5-3-3-3 5-5-5-5-3-3-2 5-5-5-4-4-4-4 5-5-5-4-4-4-3 5-5-5-4-4-4-2
[7] 4: 5-5-5-4-4-3-3 5-5-5-4-4-3-2 5-5-5-4-3-3-3 5-5-4-4-4-4-4 5-5-4-4-4-4-3 5-5-4-4-3-3-3 5-5-4-4-4-4-2
[7] 4: 5-5-4-4-4-3-3 5-4-4-4-4-4-4 5-4-4-4-4-4-3 5-4-4-4-4-3-3 4-4-4-4-4-4-4 4-4-4-4-4-4-3 4-4-4-4-4-3-3
[7] 4: 4-4-4-4-3-3-3
[7] 3: 5-5-5-4-3-3-2 5-5-4-4-3-3-2 5-5-5-5-5-2-2 5-5-5-5-3-2-2 5-5-5-4-3-2-2 5-5-5-3-3-3-3 5-5-5-3-3-3-2
[7] 3: 5-5-5-3-3-2-2 5-5-3-3-3-3-3 5-5-4-3-3-3-3 5-5-4-3-3-3-2 5-5-4-3-3-2-2 5-4-4-4-3-3-2 5-4-4-4-3-2-2
[7] 3: 5-4-4-3-3-3-3 5-4-4-3-3-3-2 5-4-4-3-3-2-2 5-4-3-3-3-3-3 5-4-3-3-3-3-2 5-4-3-3-3-2-2 5-3-3-3-3-3-3
[7] 3: 5-3-3-3-3-3-2 5-3-3-3-3-2-2 4-4-4-4-4-3-2 4-4-4-4-3-3-2 4-4-4-3-3-3-3 4-4-4-3-3-3-2 4-4-3-3-3-3-3
[7] 3: 4-4-3-3-3-3-2 4-4-3-3-3-2-2 4-3-3-3-3-3-2 4-3-3-3-3-3-3 4-3-3-3-3-2-2 3-3-3-3-3-3-3 3-3-3-3-3-3-2
[7] 3: 3-3-3-3-3-2-2*
[7] 2: >=3
# 10 preguntas: tabla usada en facultades (no forma parte de la Instrucción No. 3).
[10] 5: 5-5-5-5-5-5-5-5-5-5 5-5-5-5-5-5-5-5-5-4 5-5-5-5-5-5-5-5-5-3 5-5-5-5-5-5-5-5-4-4 5-5-5-5-5-5-5-5-4-3
[10] 5: 5-5-5-5-5-5-5-5-3-3 5-5-5-5-5-5-5-4-4-4
[10] 4: 5-5-5-5-5-5-5-5-5-2 5-5-5-5-5-5-5-5-4-2 5-5-5-5-5-5-5-5-3-2 5-5-5-5-5-5-5-5-2-2 5-5-5-5-5-5-5-4-4-3
[10] 4: 5-5-5-5-5-5-5-4-3-3 5-5-5-5-5-5-5-4-3-2 5-5-5-5-5-5-5-4-2-2 5-5-5-5-5-5-5-3-3-3 5-5-5-5-5-5-5-3-3-2
[10] 4: 5-5-5-5-5-5-5-3-2-2 5-5-5-5-5-5-5-2-2-2 5-5-5-5-5-5-4-4-4-4 5-5-5-5-5-4-3-3-2-2 5-5-5-5-5-4-3-2-2-2
[10] 4: 5-5-5-5-5-3-3-3-3-3 5-5-5-5-5-3-3-3-3-2 5-5-5-5-5-3-3-3-2-2 5-5-5-5-5-3-3-2-2-2 5-5-5-5-4-4-4-4-4-4
[10] 4: 5-5-5-5-4-4-4-4-4-3 5-5-5-5-4-4-4-4-4-2 5-5-5-5-4-4-4-4-3-3 5-5-5-5-4-4-4-4-3-2 5-5-5-5-4-4-4-4-2-2
[10] 4: 5-5-5-5-4-4-4-3-3-3 5-5-5-5-4-4-4-3-3-2 5-5-5-5-5-5-4-4-4-3 5-5-5-5-5-5-4-4-4-2 5-5-5-5-5-5-4-4-3-3
[10] 4: 5-5-5-5-5-5-4-4-3-2 5-5-5-5-5-5-4-4-2-2 5-5-5-5-5-5-4-3-3-3 5-5-5-5-5-5-4-3-3-2 5-5-5-5-5-5-4-3-2-2
[10] 4: 5-5-5-5-5-5-4-2-2-2 5-5-5-5-5-5-3-3-3-3 5-5-5-5-5-5-3-3-3-2 5-5-5-5-5-5-3-3-2-2 5-5-5-5-5-4-3-2-2-2
[10] 4: 5-5-5-5-5-4-4-4-4-4 5-5-5-5-5-4-4-4-4-3 5-5-5-5-5-4-4-4-4-2 5-5-5-5-5-4-4-4-3-3 5-5-5-5-5-4-4-4-3-2
[10] 4: 5-5-5-5-5-4-4-4-2-2 5-5-5-5-5-4-4-3-3-3 5-5-5-5-5-4-4-3-3-2 5-5-5-5-5-4-4-3-2-2 5-5-5-5-5-4-4-2-2-2
[10] 4: 5-5-5-5-5-4-3-3-3-3 5-5-5-5-5-4-3-3-3-2 5-4-4-4-4-4-4-3-3-3 5-4-4-4-4-4-4-3-3-2 5-4-4-4-4-4-4-3-2-2
[10] 4: 5-5-5-5-4-4-4-3-2-2 5-5-5-5-4-4-4-2-2-2 5-5-5-5-4-4-3-3-3-3 5-5-5-5-4-4-3-3-3-2 5-5-5-5-4-4-3-3-2-2
[10] 4: 5-5-5-5-4-4-3-2-2-2 5-5-5-5-4-3-3-3-3-3 5-5-5-5-4-3-3-3-3-2 5-5-5-5-4-3-3-3-2-2 5-5-5-5-4-3-3-2-2-2
[10] 4: 5-5-5-5-3-3-3-3-3-3 5-5-5-5-3-3-3-3-3-2 5-5-5-5-3-3-3-3-2-2 5-5-5-4-4-4-4-4-4-4 5-5-5-4-4-4-4-4-4-3
[10] 4: 5-5-5-4-4-4-4-4-4-2 5-5-5-4-4-4-4-4-3-3 5-5-5-4-4-4-4-4-3-2 5-5-5-4-4-4-4-4-2-2 5-5-5-4-4-4-4-3-3-3
[10] 4: 5-5-5-4-4-4-4-3-3-2 5-5-5-4-4-4-4-3-2-2 5-5-5-4-4-4-4-2-2-2 5-5-4-4-4-4-4-4-4-4 5-5-4-4-4-4-4-4-4-3
[10] 4: 5-5-4-4-4-4-4-4-4-2 5-5-4-4-4-4-4-4-3-3 5-4-4-4-4-4-4-2-2-2 5-4-4-4-4-4-3-3-3-3 5-4-4-4-4-4-3-3-3-2
[10] 4: 4-4-4-4-4-4-4-4-4-4 4-4-4-4-4-4-4-4-4-3 4-4-4-4-4-4-4-4-4-2 4-4-4-4-4-4-4-4-3-3 4-4-4-4-4-4-4-4-3-2
[10] 4: 4-4-4-4-4-4-4-4-2-2 4-4-4-4-4-4-4-3-3-3 4-4-4-4-4-4-4-3-3-2 4-4-4-4-4-4-3-3-3-3 5-5-4-4-4-4-4-4-3-2
[10] 4: 5-5-4-4-4-4-4-4-2-2 5-5-4-4-4-4-4-3-3-3 5-5-4-4-4-4-4-3-3-2 5-5-4-4-4-4-4-3-2-2 5-5-4-4-4-4-4-2-2-2
[10] 4: 5-4-4-4-4-4-4-4-4-4 5-4-4-4-4-4-4-4-4-3 5-4-4-4-4-4-4-4-4-2 5-4-4-4-4-4-4-4-3-3 5-4-4-4-4-4-4-4-3-2
[10] 4: 5-4-4-4-4-4-4-4-2-2
[10] 3: 5-5-5-5-5-5-2-2-2-2 5-5-5-5-5-4-2-2-2-2 5-5-5-5-5-3-2-2-2-2 5-5-5-5-4-4-2-2-2-2 5-5-5-5-4-3-2-2-2-2
[10] 3: 5-5-5-5-3-3-2-2-2-2 5-5-5-4-4-4-2-2-2-2 5-5-5-4-4-3-2-2-2-2 5-5-5-4-3-3-2-2-2-2 5-5-5-3-3-3-2-2-2-2
[10] 3: 5-5-4-4-4-4-2-2-2-2 5-5-4-4-4-3-2-2-2-2 5-5-4-4-3-3-2-2-2-2 5-5-4-3-3-3-2-2-2-2 5-5-3-3-3-3-2-2-2-2
[10] 3: 5-4-4-4-4-4-2-2-2-2 5-4-4-4-4-3-2-2-2-2 5-4-4-4-3-3-2-2-2-2 5-4-4-3-3-3-2-2-2-2 4-4-4-4-4-4-2-2-2-2
[10] 3: 4-4-4-4-4-3-2-2-2-2 4-4-4-4-3-3-2-2-2-2 4-4-4-4-4-3-3-3-3-3 3-3-3-3-3-3-3-3-3-3
[10] 2: 5-4-3-3-3-3-2-2-2-2 5-3-3-3-3-3-2-2-2-2 4-4-4-3-3-3-2-2-2-2 4-4-3-3-3-3-2-2-2-2 4-3-3-3-3-3-2-2-2-2
[10] 2: 3-3-3-3-3-3-2-2-2-2 3-3-3-3-3-3-3-2-2-2 3-3-3-3-3-3-3-3-2-2 3-3-3-3-3-3-3-3-3-2 >=5
TABLES;

    /** @var array|null Tables already read in this request. */
    private static ?array $cache = null;

    /**
     * Reads the text of the tables.
     *
     * @param string $text
     * @return array [tables (questions => [combos (key => [grades, collective, options]), mal (N or null)]), errors
     *     (lines)]; options are the grades the board may give (those of grades and, with *, also 2).
     */
    public static function parse(string $text): array {
        $tables = [];
        $errors = [];
        foreach (preg_split('/\R/', $text) as $i => $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (!preg_match('/^\[(\d{1,2})\]\s*([2-5])\s*:\s*(.+)$/u', $line, $m)) {
                $errors[] = $i + 1;
                continue;
            }
            $size = (int) $m[1];
            $grade = (int) $m[2];
            if ($size < 2 || $size > 20) {
                $errors[] = $i + 1;
                continue;
            }
            $tables[$size] ??= ['combos' => [], 'mal' => null];
            foreach (preg_split('/[\s,;]+/', trim($m[3])) as $token) {
                if (preg_match('/^>=(\d{1,2})$/', $token, $r)) {
                    $tables[$size]['mal'] = (int) $r[1];
                    continue;
                }
                $collective = str_ends_with($token, '*');
                $digits = preg_replace('/[^0-9]/', '', $token);
                if (strlen($digits) !== $size || preg_match('/[^2-5]/', $digits)) {
                    $errors[] = $i + 1;
                    continue;
                }
                $key = self::key(array_map('intval', str_split($digits)));
                $entry = $tables[$size]['combos'][$key] ?? ['grades' => [], 'collective' => false, 'star' => false];
                $entry['grades'][] = $grade;
                $entry['grades'] = array_values(array_unique($entry['grades']));
                rsort($entry['grades']);
                // In two grades at once: the board decides it too.
                $entry['collective'] = $entry['collective'] || $collective || count($entry['grades']) > 1;
                $entry['star'] = $entry['star'] || $collective;
                $tables[$size]['combos'][$key] = $entry;
            }
        }
        foreach ($tables as $size => $table) {
            foreach ($table['combos'] as $key => $entry) {
                // With *, the board decides between the table grade and 2 (passes or not).
                $options = $entry['grades'];
                if ($entry['star'] && !in_array(2, $options, true)) {
                    $options[] = 2;
                }
                unset($entry['star']);
                $tables[$size]['combos'][$key] = $entry + ['options' => $options];
            }
        }
        return [$tables, array_values(array_unique($errors))];
    }

    /**
     * Tables in use (those of the site setting or, if it is empty, the default ones).
     *
     * @return array questions => [combos, mal]
     */
    public static function tables(): array {
        if (self::$cache === null) {
            $text = (string) get_config('local_alertatemprana', self::SETTING);
            [self::$cache] = self::parse(trim($text) === '' ? self::DEFAULT : $text);
        }
        return self::$cache;
    }

    /**
     * Forgets the tables read (after changing the setting, and in the tests).
     */
    public static function reset(): void {
        self::$cache = null;
    }

    /**
     * Whether there is a table for that number of questions.
     *
     * @param int $size
     * @return bool
     */
    public static function has(int $size): bool {
        return isset(self::tables()[$size]);
    }

    /**
     * Key of a combination: from highest to lowest, separated by hyphens (the order of the questions does not matter).
     *
     * @param int[] $grades
     * @return string
     */
    public static function key(array $grades): string {
        rsort($grades);
        return implode('-', $grades);
    }

    /**
     * Exam grade according to the table.
     *
     * @param int[] $grades Grade (2 to 5) of each question.
     * @return array|null [grades (one or two possible, from highest to lowest), collective (decided by the board), options
     *     (grades the board may give; empty if it may give any), intable (false if the combination is not
     *     in the table)]; null if there is no table for that number of questions or some
     *     grade is not from 2 to 5.
     */
    public static function grade(array $grades): ?array {
        $tables = self::tables();
        $size = count($grades);
        if (!isset($tables[$size])) {
            return null;
        }
        foreach ($grades as $g) {
            if (!in_array($g, [2, 3, 4, 5], true)) {
                return null;
            }
        }
        $key = self::key($grades);
        if (isset($tables[$size]['combos'][$key])) {
            return $tables[$size]['combos'][$key] + ['intable' => true];
        }
        $twos = count(array_filter($grades, fn($g) => $g === 2));
        if ($tables[$size]['mal'] !== null && $twos >= $tables[$size]['mal']) {
            return ['grades' => [2], 'collective' => false, 'options' => [2], 'intable' => true];
        }
        return ['grades' => [], 'collective' => true, 'options' => [], 'intable' => false];
    }
}
