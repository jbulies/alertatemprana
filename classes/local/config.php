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
 * Configuración de Alerta temprana por curso (con valores por defecto del sitio).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config {
    /** @var string[] Indicadores del modelo, en el orden en que se muestran. */
    public const COMPONENTS = ['inactivity', 'frequency', 'trend', 'gradeperf', 'gradefail', 'missed', 'assign', 'forum'];

    /** @var array Tipos y límites de cada ajuste: [tipo, mínimo, máximo]. */
    private const SCHEMA = [
        'enabled' => ['bool'],
        'snapshots' => ['bool'],
        'forcelevels' => ['bool'],
        'inactivecap' => ['bool'],
        'forceperf' => ['bool'],
        'perf_red' => ['int', 1, 99],
        'useweights' => ['bool'],
        'forcefail' => ['bool'],
        'fail_amber' => ['int', 1, 100],
        'fail_red' => ['int', 1, 100],
        'fail_min' => ['int', 1, 10],
        'notify_teachers' => ['bool'],
        'notify_students' => ['bool'],
        'window' => ['int', 7, 60],
        'activedays' => ['int', 1, 30],
        'inactive_amber' => ['int', 2, 90],
        'inactive_red' => ['int', 3, 120],
        'passpercent' => ['int', 1, 100],
        'amber' => ['int', 1, 99],
        'red' => ['int', 2, 100],
        'forumposts' => ['int', 1, 20],
        'w_inactivity' => ['int', 0, 100],
        'w_frequency' => ['int', 0, 100],
        'w_trend' => ['int', 0, 100],
        'w_gradeperf' => ['int', 0, 100],
        'w_gradefail' => ['int', 0, 100],
        'w_missed' => ['int', 0, 100],
        'w_assign' => ['int', 0, 100],
        'w_forum' => ['int', 0, 100],
        'studentmessage' => ['text'],
        'excluded' => ['intarray'],
        'excludedgi' => ['intarray'],
        'partialgi' => ['intarray'],
        'appliedpct' => ['int', 10, 100],
        'usecoursedates' => ['bool'],
        'grace_weeks' => ['int', 0, 8],
        'autoreset' => ['bool'],
        'cut4' => ['int', 2, 99],
        'cut5' => ['int', 3, 100],
        'exp_colectivo' => ['text'],
        'exp_curso' => ['text'],
        'exp_hours' => ['int', 0, 3000],
        'notify_reviews' => ['bool'],
        'diag_passmark' => ['int', 0, 1000],
        'diag_scalemax' => ['int', 1, 1000],
    ];

    /**
     * Tipos y límites de todos los ajustes (incluido un interruptor diag_<clave> por cada comprobación del diagnóstico).
     *
     * @return array
     */
    private static function schema(): array {
        $schema = self::SCHEMA;
        foreach (diagnostics::CHECKS as $key) {
            $schema['diag_' . $key] = ['bool'];
        }
        return $schema;
    }

    /** @var array Caché de la petición. */
    private static array $loaded = [];

    /**
     * Valores por defecto (ajustes del sitio + valores fijos del modelo).
     *
     * @param int $courseid Curso (para saber si su categoría está activada por defecto); 0 = valor general del sitio.
     * @return array
     */
    public static function defaults(int $courseid = 0): array {
        $site = fn(string $name, int $fallback): int => (int) (get_config('local_alertatemprana', $name) ?: $fallback);
        return [
            'enabled' => $courseid ? self::course_default($courseid) : self::enabled_by_default(),
            'snapshots' => true,
            'forcelevels' => true,
            'inactivecap' => get_config('local_alertatemprana', 'default_inactivecap') !== '0',
            'forceperf' => true,
            'perf_red' => 30,
            'useweights' => true,
            'forcefail' => true,
            'fail_amber' => 25,
            'fail_red' => 50,
            'fail_min' => 2,
            'notify_teachers' => false,
            'notify_students' => false,
            'window' => $site('default_window', 14),
            'activedays' => $site('default_activedays', 4),
            'inactive_amber' => $site('default_inactive_amber', 7),
            'inactive_red' => $site('default_inactive_red', 14),
            'passpercent' => $site('default_passpercent', 60),
            'amber' => $site('default_amber', 35),
            'red' => $site('default_red', 60),
            'forumposts' => 1,
            'w_inactivity' => 12,
            'w_frequency' => 8,
            'w_trend' => 5,
            'w_gradeperf' => 30,
            'w_gradefail' => 15,
            'w_missed' => 15,
            'w_assign' => 10,
            'w_forum' => 5,
            'studentmessage' => '',
            'excluded' => [],
            'excludedgi' => [],
            'partialgi' => [],
            'appliedpct' => 50,
            'usecoursedates' => true,
            'grace_weeks' => 2,
            'autoreset' => true,
            'cut4' => 75,
            'cut5' => 90,
            'exp_colectivo' => '',
            'exp_curso' => '',
            'exp_hours' => 0,
            'notify_reviews' => true,
            'diag_passmark' => 3,
            'diag_scalemax' => 5,
        ] + array_fill_keys(array_map(fn($k) => 'diag_' . $k, diagnostics::CHECKS), true);
    }

    /**
     * Whether new courses are monitored unless somebody says otherwise.
     *
     * @return bool
     */
    public static function enabled_by_default(): bool {
        $value = get_config('local_alertatemprana', 'enabledbydefault');
        return $value === false ? true : (bool) $value;
    }

    /**
     * Categorías cuyos cursos (y los de todas sus subcategorías) se monitorean por defecto.
     *
     * Solo cuentan si el sitio no monitorea todos los cursos por defecto.
     *
     * @return int[]
     */
    public static function enabled_categories(): array {
        if (self::enabled_by_default()) {
            return [];
        }
        $value = (string) get_config('local_alertatemprana', 'enabledcategories');
        return $value === '' ? [] : array_values(array_filter(array_map('intval', explode(',', $value))));
    }

    /**
     * Si los cursos de una categoría se monitorean por defecto: todos, o los que están dentro de una categoría elegida
     * (directamente o en cualquiera de sus subcategorías). Las categorías superiores a la elegida no se activan.
     *
     * @param int $categoryid
     * @return bool
     */
    public static function category_default(int $categoryid): bool {
        if (self::enabled_by_default()) {
            return true;
        }
        $selected = self::enabled_categories();
        if (!$selected || $categoryid <= 0) {
            return false;
        }
        $category = \core_course_category::get($categoryid, IGNORE_MISSING, true);
        if (!$category) {
            return false;
        }
        // La ruta de la categoría (por ejemplo /3/7/12) contiene a ella misma y a todas las que están por encima.
        $path = array_map('intval', explode('/', trim((string) $category->path, '/')));
        return (bool) array_intersect($path, $selected);
    }

    /**
     * Valor por defecto de un curso según los ajustes del sitio y su categoría.
     *
     * @param int $courseid
     * @return bool
     */
    public static function course_default(int $courseid): bool {
        global $DB;
        if (self::enabled_by_default()) {
            return true;
        }
        if (!self::enabled_categories()) {
            return false;
        }
        return self::category_default((int) $DB->get_field('course', 'category', ['id' => $courseid]));
    }

    /**
     * Cursos con Alerta temprana activada cuando el sitio no la activa para todos por defecto.
     *
     * @return int[]|null Ids de los cursos activados, o null si está activada por defecto (hay que revisar cada curso).
     */
    public static function enabled_courseids(): ?array {
        global $DB;
        if (self::enabled_by_default()) {
            return null;
        }
        // Cursos dentro de las categorías elegidas o de sus subcategorías.
        $ids = [];
        $selected = self::enabled_categories();
        if ($selected) {
            $where = [];
            $params = [];
            foreach ($selected as $i => $catid) {
                $where[] = 'cc.id = :id' . $i;
                $where[] = $DB->sql_like('cc.path', ':p' . $i);
                $params['id' . $i] = $catid;
                $params['p' . $i] = '%/' . $catid . '/%';
            }
            $sql = "SELECT c.id FROM {course} c JOIN {course_categories} cc ON cc.id = c.category WHERE " . implode(' OR ', $where);
            $ids = array_fill_keys(array_map('intval', $DB->get_fieldset_sql($sql, $params)), true);
        }
        // Lo que cada curso decidió por su cuenta manda sobre lo anterior.
        foreach ($DB->get_records('local_alertatemprana_cfg', null, 'courseid', 'id, courseid, config') as $record) {
            $stored = json_decode($record->config, true);
            if (!is_array($stored) || !array_key_exists('enabled', $stored)) {
                continue;
            }
            if ($stored['enabled']) {
                $ids[(int) $record->courseid] = true;
            } else {
                unset($ids[(int) $record->courseid]);
            }
        }
        return array_keys($ids);
    }

    /**
     * Olvida la configuración ya leída en esta petición. Para las pruebas, que cambian los ajustes del sitio y reutilizan
     * los ids de los cursos de una prueba a otra.
     */
    public static function reset_cache(): void {
        self::$loaded = [];
    }

    /**
     * Configuración efectiva de un curso.
     *
     * @param int $courseid
     * @return array
     */
    public static function get(int $courseid): array {
        global $DB;
        if (!isset(self::$loaded[$courseid])) {
            $values = self::defaults($courseid);
            $record = $DB->get_record('local_alertatemprana_cfg', ['courseid' => $courseid]);
            if ($record) {
                $stored = json_decode($record->config, true);
                if (is_array($stored)) {
                    $values = array_merge($values, $stored);
                }
            }
            self::$loaded[$courseid] = self::clean($values);
        }
        return self::$loaded[$courseid];
    }

    /**
     * Whether the course is monitored.
     *
     * @param int $courseid
     * @return bool
     */
    public static function is_enabled(int $courseid): bool {
        return (bool) self::get($courseid)['enabled'];
    }

    /**
     * Guarda la configuración de un curso.
     *
     * @param int $courseid
     * @param array $values
     */
    public static function save(int $courseid, array $values): void {
        global $DB, $USER;
        $clean = self::clean(array_merge(self::get($courseid), $values));
        // La activación solo se guarda si se aparta de lo que le toca por defecto (sitio o categoría): así el curso
        // sigue la regla general aunque el administrador la cambie después.
        if ($clean['enabled'] === self::course_default($courseid)) {
            unset($clean['enabled']);
        }
        $now = time();
        $record = $DB->get_record('local_alertatemprana_cfg', ['courseid' => $courseid]);
        if ($record) {
            $record->config = json_encode($clean);
            $record->timemodified = $now;
            $record->usermodified = $USER->id;
            $DB->update_record('local_alertatemprana_cfg', $record);
        } else {
            $DB->insert_record('local_alertatemprana_cfg', (object) [
                'courseid' => $courseid,
                'config' => json_encode($clean),
                'timemodified' => $now,
                'usermodified' => $USER->id,
            ]);
        }
        unset(self::$loaded[$courseid]);
        self::purge_results($courseid);
    }

    /**
     * Activa o desactiva el monitoreo de un curso sin tocar el resto de sus ajustes.
     *
     * Si el valor pedido coincide con el que le toca por defecto (sitio o categoría), no se guarda: así el curso sigue el valor
     * por defecto aunque el administrador lo cambie después.
     *
     * @param int $courseid
     * @param bool $enabled
     */
    public static function set_enabled(int $courseid, bool $enabled): void {
        global $DB, $USER;
        $record = $DB->get_record('local_alertatemprana_cfg', ['courseid' => $courseid]);
        $default = self::course_default($courseid);
        if (!$record && $enabled === $default) {
            return;
        }
        $stored = $record ? (json_decode($record->config, true) ?: []) : [];
        if ($enabled === $default) {
            unset($stored['enabled']);
        } else {
            $stored['enabled'] = $enabled;
        }
        if ($record) {
            $record->config = json_encode($stored);
            $record->timemodified = time();
            $record->usermodified = $USER->id;
            $DB->update_record('local_alertatemprana_cfg', $record);
        } else {
            $DB->insert_record('local_alertatemprana_cfg', (object) [
                'courseid' => $courseid,
                'config' => json_encode($stored),
                'timemodified' => time(),
                'usermodified' => $USER->id,
            ]);
        }
        unset(self::$loaded[$courseid]);
        self::purge_results($courseid);
    }

    /**
     * Elimina la configuración propia del curso (vuelve a los valores por defecto).
     *
     * @param int $courseid
     */
    public static function reset(int $courseid): void {
        global $DB;
        $DB->delete_records('local_alertatemprana_cfg', ['courseid' => $courseid]);
        unset(self::$loaded[$courseid]);
        self::purge_results($courseid);
    }

    /**
     * Normaliza y limita los valores.
     *
     * @param array $values
     * @return array
     */
    public static function clean(array $values): array {
        $out = [];
        foreach (self::schema() as $key => $rule) {
            $value = $values[$key] ?? null;
            switch ($rule[0]) {
                case 'bool':
                    $out[$key] = (bool) $value;
                    break;
                case 'int':
                    $out[$key] = max($rule[1], min($rule[2], (int) $value));
                    break;
                case 'text':
                    $out[$key] = trim((string) $value);
                    break;
                case 'intarray':
                    $out[$key] = array_values(array_unique(array_map('intval', (array) $value)));
                    break;
            }
        }
        // Coherencia entre umbrales.
        if ($out['red'] <= $out['amber']) {
            $out['red'] = min(100, $out['amber'] + 1);
            if ($out['red'] <= $out['amber']) {
                $out['amber'] = $out['red'] - 1;
            }
        }
        if ($out['perf_red'] >= $out['passpercent']) {
            $out['perf_red'] = max(1, $out['passpercent'] - 1);
        }
        if ($out['fail_red'] <= $out['fail_amber']) {
            $out['fail_red'] = min(100, $out['fail_amber'] + 1);
            if ($out['fail_red'] <= $out['fail_amber']) {
                $out['fail_amber'] = $out['fail_red'] - 1;
            }
        }
        // Cortes de la escala 2-3-4-5: 3 desde la nota de aprobar, 4 y 5 por encima.
        $out['cut4'] = max($out['passpercent'] + 1, $out['cut4']);
        $out['cut5'] = max($out['cut4'] + 1, $out['cut5']);
        if ($out['cut5'] > 100) {
            $out['cut5'] = 100;
            $out['cut4'] = min($out['cut4'], 99);
        }
        $out['exp_colectivo'] = \core_text::substr($out['exp_colectivo'], 0, 120);
        $out['exp_curso'] = \core_text::substr($out['exp_curso'], 0, 20);
        if ($out['inactive_red'] <= $out['inactive_amber']) {
            $out['inactive_red'] = $out['inactive_amber'] + 1;
        }
        return $out;
    }

    /**
     * Pesos de los indicadores.
     *
     * @param array $cfg Configuración.
     * @return int[] Indicador => peso.
     */
    public static function weights(array $cfg): array {
        $weights = [];
        foreach (self::COMPONENTS as $key) {
            $weights[$key] = (int) $cfg['w_' . $key];
        }
        return $weights;
    }

    /**
     * Invalida el resultado en caché de un curso.
     *
     * @param int $courseid
     */
    public static function purge_results(int $courseid): void {
        calculator::bump_version($courseid);
        \cache::make('local_alertatemprana', 'results')->delete('course' . $courseid);
        \cache::make('local_alertatemprana', 'pastresults')->delete('course' . $courseid);
    }

    /**
     * Fecha de inicio a partir de la cual el plugin lee datos del curso (0 = sin límite).
     *
     * Con las fechas del curso activadas, nada anterior al inicio cuenta: todo curso nuevo o reiniciado empieza de cero.
     *
     * @param int $courseid
     * @return int
     */
    public static function minstart(int $courseid): int {
        global $DB;
        $cfg = self::get($courseid);
        if (empty($cfg['usecoursedates'])) {
            return 0;
        }
        return max(0, (int) $DB->get_field('course', 'startdate', ['id' => $courseid]));
    }
}
