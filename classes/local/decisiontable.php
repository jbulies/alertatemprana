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
 * Tablas de decisiones: la calificación de un examen (5, 4, 3 o 2) a partir de las calificaciones de sus preguntas.
 *
 * La calificación del examen no es la suma ni el promedio de las preguntas: sale de una tabla con las combinaciones
 * posibles. Las tablas por defecto son las de la Instrucción No. 3 del MINSAP (3, 5 y 7 preguntas) y una de 10
 * preguntas usada en facultades; el administrador puede cambiarlas en la configuración del plugin.
 *
 * Formato (una línea por calificación): «[preguntas] nota: combinaciones», con las combinaciones separadas por espacios.
 * Una combinación con * la decide el colectivo de profesores entre la calificación de la tabla y 2; «>=N» quiere decir
 * «N o más preguntas con 2». Una combinación que aparece en dos calificaciones la decide el colectivo entre las dos.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class decisiontable {
    /** @var string Nombre del ajuste del sitio con las tablas. */
    public const SETTING = 'decisiontables';

    /** @var string Tablas por defecto. */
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

    /** @var array|null Tablas ya leídas en esta petición. */
    private static ?array $cache = null;

    /**
     * Lee el texto de las tablas.
     *
     * @param string $text
     * @return array [tablas (preguntas => [combos (clave => [grades, collective, options]), mal (N o null)]), errores
     *     (líneas)]; options son las calificaciones que puede dar el colectivo (las de grades y, con *, también 2).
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
                // En dos calificaciones a la vez: también la decide el colectivo.
                $entry['collective'] = $entry['collective'] || $collective || count($entry['grades']) > 1;
                $entry['star'] = $entry['star'] || $collective;
                $tables[$size]['combos'][$key] = $entry;
            }
        }
        foreach ($tables as $size => $table) {
            foreach ($table['combos'] as $key => $entry) {
                // Con *, el colectivo decide entre la calificación de la tabla y 2 (aprueba o no).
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
     * Tablas en uso (las del ajuste del sitio o, si está vacío, las de por defecto).
     *
     * @return array preguntas => [combos, mal]
     */
    public static function tables(): array {
        if (self::$cache === null) {
            $text = (string) get_config('local_alertatemprana', self::SETTING);
            [self::$cache] = self::parse(trim($text) === '' ? self::DEFAULT : $text);
        }
        return self::$cache;
    }

    /**
     * Olvida las tablas leídas (tras cambiar el ajuste, y en las pruebas).
     */
    public static function reset(): void {
        self::$cache = null;
    }

    /**
     * Si hay tabla para ese número de preguntas.
     *
     * @param int $size
     * @return bool
     */
    public static function has(int $size): bool {
        return isset(self::tables()[$size]);
    }

    /**
     * Clave de una combinación: de mayor a menor, separada por guiones (el orden de las preguntas no importa).
     *
     * @param int[] $grades
     * @return string
     */
    public static function key(array $grades): string {
        rsort($grades);
        return implode('-', $grades);
    }

    /**
     * Calificación del examen según la tabla.
     *
     * @param int[] $grades Calificación (2 a 5) de cada pregunta.
     * @return array|null [grades (una o dos posibles, de mayor a menor), collective (la decide el colectivo), options
     *     (calificaciones que puede dar el colectivo; vacío si puede dar cualquiera), intable (false si la combinación no
     *     está en la tabla)]; null si no hay tabla para ese número de preguntas o alguna
     *     calificación no es de 2 a 5.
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
