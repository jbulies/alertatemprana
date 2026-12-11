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
 * Funciones de apoyo: estudiantes, grupos, textos, navegación y mapa de actividad.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helper {
    /** @var string[] Vistas del selector (navegación terciaria). */
    public const VIEWS = ['overview', 'students', 'item', 'followup', 'expedientes', 'validation', 'diagnostics', 'settings',
        'help'];

    /**
     * Ejecuta una consulta y devuelve todas las filas como lista (sin depender de la primera columna como clave).
     *
     * @param string $sql
     * @param array $params
     * @return \stdClass[]
     */
    public static function fetch(string $sql, array $params = []): array {
        global $DB;
        $rows = [];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $row) {
            $rows[] = $row;
        }
        $rs->close();
        return $rows;
    }

    /**
     * Texto para comparar en una búsqueda: sin mayúsculas ni acentos («Pérez» y «perez» coinciden).
     *
     * @param string $text
     * @return string
     */
    public static function fold(string $text): string {
        return \core_text::strtolower(\core_text::specialtoascii($text));
    }

    /**
     * Si el texto contiene todas las palabras buscadas, en cualquier orden y sin mirar mayúsculas ni acentos.
     *
     * @param string $text
     * @param string $q
     * @return bool
     */
    public static function matches(string $text, string $q): bool {
        $text = self::fold($text);
        foreach (preg_split('/\s+/u', self::fold($q), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (strpos($text, $word) === false) {
                return false;
            }
        }
        return true;
    }

    /**
     * Estudiantes matriculados (activos) del curso.
     *
     * @param \context_course $context
     * @param int $groupid
     * @param int[]|null $userids Limitar a estos usuarios.
     * @return \stdClass[] Indexados por id.
     */
    public static function get_students(\context_course $context, int $groupid = 0, ?array $userids = null): array {
        $users = get_enrolled_users(
            $context,
            'moodle/course:isincompletionreports',
            $groupid,
            'u.*',
            'u.lastname, u.firstname',
            0,
            0,
            true
        );
        if ($userids !== null) {
            $users = array_intersect_key($users, array_flip($userids));
        }
        return $users;
    }

    /**
     * Estudiantes que el usuario actual puede ver (respeta el modo de grupos separados).
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @return int[]|null null = todos.
     */
    public static function allowed_userids(\stdClass $course, \context_course $context): ?array {
        global $USER;
        if (
            groups_get_course_groupmode($course) != SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $context)
        ) {
            return null;
        }
        $ids = [];
        foreach (array_keys(groups_get_all_groups($course->id, $USER->id, 0, 'g.id')) as $groupid) {
            foreach (self::group_member_ids((int) $groupid) as $uid) {
                $ids[$uid] = $uid;
            }
        }
        return array_values($ids);
    }

    /**
     * Brigadas (cohortes de la categoría o grupos del curso) que el usuario actual puede elegir.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @return \stdClass[]
     */
    public static function visible_groups(\stdClass $course, \context_course $context): array {
        return brigades::visible($course, $context);
    }

    /**
     * Identificadores de los miembros de un grupo de Moodle (para el modo de grupos separados).
     *
     * @param int $groupid
     * @return int[]
     */
    public static function group_member_ids(int $groupid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select('groups_members', 'userid', 'groupid = :g', ['g' => $groupid]));
    }

    /**
     * Brigada de cada estudiante (cohorte de la categoría o grupos del curso).
     *
     * @param int $courseid
     * @return string[][] userid => [nombres]
     */
    public static function user_groups(int $courseid): array {
        return brigades::labels($courseid);
    }

    /**
     * Nombre del nivel de riesgo.
     *
     * @param int $level
     * @return string
     */
    public static function level_name(int $level): string {
        return get_string('level_' . $level, 'local_alertatemprana');
    }

    /**
     * Nota corta bajo la etiqueta de nivel: el motivo («por desaprobadas») si el nivel lo fijó una regla, porque entonces
     * el puntaje es solo el umbral de la regla y no una medida; si no, el puntaje («puntaje 42»).
     *
     * @param array|null $r Resultado de un estudiante.
     * @return string Vacío si no hay puntaje.
     */
    public static function level_note(?array $r): string {
        if (!empty($r['noevals'])) {
            return get_string('noevals_tag', 'local_alertatemprana');
        }
        if (!empty($r['forced'])) {
            return get_string('forcedtag_' . $r['forced'], 'local_alertatemprana');
        }
        if (!isset($r['score']) || empty($r['level'])) {
            return '';
        }
        return get_string('scoretag', 'local_alertatemprana', round((float) $r['score']));
    }

    /**
     * Clase CSS del nivel de riesgo.
     *
     * @param int $level
     * @return string
     */
    public static function level_class(int $level): string {
        return 'lat-lv' . $level;
    }

    /**
     * Nombre de un estado de seguimiento.
     *
     * @param string $status
     * @return string
     */
    public static function status_name(string $status): string {
        return get_string('status_' . $status, 'local_alertatemprana');
    }

    /**
     * Nombre corto de un indicador.
     *
     * @param string $key
     * @return string
     */
    public static function component_name(string $key): string {
        return get_string('comp_' . $key, 'local_alertatemprana');
    }

    /**
     * Firma discreta que se muestra al final de todas las pantallas del plugin.
     *
     * @return string
     */
    public static function footer(): string {
        $credit = \html_writer::div(
            get_string('developedby', 'local_alertatemprana') . ' ' .
            \html_writer::link('https://www.instagram.com/pepebulies', 'jbulies', ['target' => '_blank', 'rel' =>
                'noopener noreferrer']),
            'footer-left'
        );
        return \html_writer::div($credit, 'lat-credit');
    }

    /**
     * Icono de ayuda "?" (el mismo de Moodle): al pulsarlo o tocarlo muestra una explicación.
     * Usa las cadenas h_<nombre> (título) y h_<nombre>_help (texto).
     *
     * @param string $name
     * @return string
     */
    public static function help(string $name): string {
        global $OUTPUT;
        return $OUTPUT->help_icon('h_' . $name, 'local_alertatemprana');
    }

    /**
     * Gráfico renderizado con su alto: Moodle lo dibuja para que llene el alto de su contenedor, y sin un alto fijo
     * cada gráfico salía de una altura distinta (aplastado o con huecos al lado). La primera vez en la página carga el
     * módulo que hace empezar en 0 los ejes numéricos (Chart.js 4 ignora el mínimo que pone Moodle).
     *
     * @param \core\chart_base $chart
     * @param float $height Alto en rem.
     * @return string HTML
     */
    public static function chart(\core\chart_base $chart, float $height = 16.0): string {
        global $OUTPUT, $PAGE;
        static $axesready = false;
        if (!$axesready) {
            $PAGE->requires->js_call_amd('local_alertatemprana/charts', 'init');
            $axesready = true;
        }
        return '<div class="lat-chart" style="--lat-chart-h: ' . sprintf('%.2f', $height) . 'rem">' .
            $OUTPUT->render($chart) . '</div>';
    }

    /**
     * Porcentajes enteros que suman exactamente 100 (método del mayor resto): las partes con más decimales perdidos
     * reciben el punto que falta, y una parte con alguien tiene al menos 1 %. Con decimales, la suma en coma flotante
     * puede pasar de 100 por una millonésima, y el gráfico estira el eje hasta 120 (Chart.js ignora el máximo que pone
     * Moodle).
     *
     * @param int[] $counts Cantidad de cada parte.
     * @return int[] Porcentaje de cada parte, en el mismo orden (todos 0 si no hay ninguna).
     */
    public static function percentages(array $counts): array {
        $total = array_sum($counts);
        if ($total <= 0) {
            return array_map(fn() => 0, $counts);
        }
        $out = [];
        $rest = [];
        foreach ($counts as $i => $n) {
            $exact = 100 * $n / $total;
            $out[$i] = (int) floor($exact);
            $rest[$i] = $exact - $out[$i];
        }
        arsort($rest);
        foreach (array_slice(array_keys($rest), 0, 100 - array_sum($out)) as $i) {
            $out[$i]++;
        }
        // Una parte con alguien no se queda en 0 %: el punto sale de la parte más grande.
        foreach ($counts as $i => $n) {
            if ($n > 0 && $out[$i] === 0) {
                $out[$i] = 1;
                $out[array_search(max($out), $out, true)]--;
            }
        }
        return $out;
    }

    /**
     * Porcentajes enteros de riesgo alto y medio de un grupo, repartidos con percentages() para que alto + medio + el
     * resto sumen 100 y alto + medio sea el porcentaje en riesgo (redondeados por separado podían sumar 101).
     *
     * @param int $high
     * @param int $medium
     * @param int $total Estudiantes del grupo.
     * @return int[] [alto, medio]
     */
    public static function risk_pcts(int $high, int $medium, int $total): array {
        [$h, $m] = self::percentages([$high, $medium, max(0, $total - $high - $medium)]);
        return [$h, $m];
    }

    /**
     * Barra de riesgo de una fila (plantilla risk_bar): anchos con decimales para que la barra sea fiel, y textos en
     * enteros que suman bien.
     *
     * @param int $high
     * @param int $medium
     * @param int $total Estudiantes de la fila.
     * @return array [barhigh, barmedium, high, medium, bartotal, bartext]
     */
    public static function risk_bar(int $high, int $medium, int $total): array {
        [$hpct, $mpct] = self::risk_pcts($high, $medium, $total);
        return [
            'barhigh' => $total ? round(100 * $high / $total, 1) : 0,
            'barmedium' => $total ? round(100 * $medium / $total, 1) : 0,
            'high' => $hpct,
            'medium' => $mpct,
            'bartotal' => ($hpct + $mpct) . ' %',
            'bartext' => get_string('site_bar', 'local_alertatemprana', (object) ['high' => $hpct, 'medium' => $mpct]),
        ];
    }

    /**
     * Clase de una tarjeta de cifras de alerta: su color solo cuando hay algo (con 0, gris).
     *
     * @param int $value
     * @param string $class Clase con valor (lat-lv3, lat-lv2…).
     * @return string
     */
    public static function kpi_class(int $value, string $class): string {
        return $value > 0 ? $class : 'lat-lv0';
    }

    /**
     * Varios iconos de ayuda para las plantillas.
     *
     * @param string[] $names
     * @return string[] nombre => HTML
     */
    public static function helps(array $names): array {
        $out = [];
        foreach ($names as $name) {
            $out[$name] = self::help($name);
        }
        return $out;
    }

    /**
     * Icono de ayuda de un indicador (cadenas comp_<indicador> y comp_<indicador>_help).
     *
     * @param string $key
     * @return string
     */
    public static function component_help(string $key): string {
        global $OUTPUT;
        return $OUTPUT->help_icon('comp_' . $key, 'local_alertatemprana');
    }

    /**
     * Frase que explica el valor de un indicador para un estudiante.
     *
     * @param string $key
     * @param array $comp Datos del indicador.
     * @return string
     */
    public static function describe(string $key, array $comp): string {
        $d = $comp['data'] ?? [];
        $s = fn(string $id, $a = null) => get_string($id, 'local_alertatemprana', $a);
        if (($comp['risk'] ?? null) === null) {
            return $s('desc_nodata');
        }
        switch ($key) {
            case 'inactivity':
                if (!empty($d['never'])) {
                    return $s((int) $d['days'] === 1 ? 'desc_inactivity_never_one' : 'desc_inactivity_never', $d['days']);
                }
                return $d['days'] <= 1 ? $s('desc_inactivity_recent') : $s('desc_inactivity', $d['days']);
            case 'frequency':
                return $s((int) $d['days'] === 1 ? 'desc_frequency_one' : 'desc_frequency', (object) $d);
            case 'trend':
                return $s('desc_trend', (object) $d);
            case 'gradeperf':
                return $s('desc_gradeperf', (object) $d);
            case 'gradefail':
                return $s((int) $d['total'] === 1 ? 'desc_gradefail_one' : 'desc_gradefail', (object) $d);
            case 'missed':
                return $s((int) $d['total'] === 1 ? 'desc_missed_one' : 'desc_missed', (object) $d);
            case 'assign':
                if ($d['late'] > 0) {
                    return $s('desc_assign_late', (object) $d);
                }
                return $s((int) $d['total'] === 1 ? 'desc_assign_one' : 'desc_assign', (object) $d);
            case 'forum':
                return $s((int) $d['posts'] === 1 ? 'desc_forum_one' : 'desc_forum', (object) $d);
        }
        return '';
    }

    /** @var string[] Indicadores de participación (acceso a la plataforma). */
    private const ACCESS_KEYS = ['inactivity', 'frequency', 'trend', 'forum'];

    /** @var string[] Regla => indicador que la explica. */
    private const RULE_COMPONENT = ['failures' => 'gradefail', 'performance' => 'gradeperf', 'inactivity' => 'inactivity'];

    /**
     * Principales factores de riesgo de un estudiante. Se elige el mejor indicador de acceso y el mejor académico
     * (calificaciones, evaluaciones sin resultado, tareas) antes de completar por aporte, para que el acceso, que suele
     * pesar más, no oculte las notas; y los indicadores que activan una regla de riesgo siempre tienen prioridad.
     *
     * @param array $result Resultado de calculator para un estudiante.
     * @param int $max
     * @return string[] Frases.
     */
    public static function factors(array $result, int $max = 3): array {
        return array_map(fn($key) => self::describe($key, $result['components'][$key]), self::factor_keys($result, $max));
    }

    /**
     * Factores de riesgo que no son ya motivo de una regla cumplida, con el nombre de su indicador.
     *
     * @param array $result Resultado de calculator para un estudiante.
     * @param int $max
     * @return array[] [['key', 'label', 'text']]
     */
    public static function extra_factor_items(array $result, int $max = 2): array {
        $rulekeys = [];
        foreach (array_keys($result['reasons'] ?? []) as $rule) {
            if (isset(self::RULE_COMPONENT[$rule])) {
                $rulekeys[] = self::RULE_COMPONENT[$rule];
            }
        }
        $keys = array_values(array_diff(self::factor_keys($result, $max + count($rulekeys)), $rulekeys));
        return array_map(fn($key) => [
            'key' => $key,
            'label' => self::component_name($key),
            'text' => self::describe($key, $result['components'][$key]),
        ], array_slice($keys, 0, $max));
    }

    /**
     * Indicadores que más explican el riesgo, en orden (ver factors()).
     *
     * @param array $result
     * @param int $max
     * @return string[] Claves de indicador.
     */
    private static function factor_keys(array $result, int $max): array {
        $points = [];
        foreach ($result['components'] as $key => $comp) {
            if ($comp['risk'] !== null && $comp['risk'] >= 0.5 && ($comp['points'] ?? 0) > 0) {
                $points[$key] = (float) $comp['points'];
            }
        }
        // Los indicadores de una regla cumplida cuentan aunque su riesgo sea moderado.
        $forced = [];
        foreach (array_keys($result['reasons'] ?? []) as $rule) {
            $key = self::RULE_COMPONENT[$rule] ?? null;
            if ($key !== null && isset($result['components'][$key]) && $result['components'][$key]['risk'] !== null) {
                $points[$key] = max($points[$key] ?? 0.0, (float) ($result['components'][$key]['points'] ?? 0));
                $forced[$key] = true;
            }
        }
        $rank = fn(string $key): float => $points[$key] + (isset($forced[$key]) ? 1000 : 0);
        $access = array_filter(array_keys($points), fn($k) => in_array($k, self::ACCESS_KEYS, true));
        $academic = array_diff(array_keys($points), $access);
        usort($access, fn($x, $y) => $rank($y) <=> $rank($x));
        usort($academic, fn($x, $y) => $rank($y) <=> $rank($x));
        $chosen = [];
        $pools = [$academic, $access];
        // Primero el mejor de cada grupo; después, lo que falte por orden de aporte.
        foreach ($max >= 2 ? $pools : [] as $pool) {
            if ($pool && count($chosen) < $max) {
                $chosen[] = array_shift($pool);
            }
        }
        $rest = array_values(array_diff(array_merge($academic, $access), $chosen));
        usort($rest, fn($x, $y) => $rank($y) <=> $rank($x));
        $chosen = array_merge($chosen, array_slice($rest, 0, max(0, $max - count($chosen))));
        usort($chosen, fn($x, $y) => $rank($y) <=> $rank($x));
        return $chosen;
    }

    /**
     * Reglas de riesgo que se cumplen para un estudiante, cada una con su nivel y la frase que la explica. Se muestran todas,
     * aunque el puntaje ya supere el umbral de la regla.
     *
     * @param array $result Resultado de calculator para un estudiante.
     * @return array[] Lista de ['label', 'text', 'levelclass', 'levelname'], de mayor a menor nivel.
     */
    public static function reason_items(array $result): array {
        $items = [];
        foreach ($result['reasons'] ?? [] as $rule => $level) {
            $key = self::RULE_COMPONENT[$rule] ?? null;
            if ($key === null || !isset($result['components'][$key])) {
                continue;
            }
            $items[] = [
                'level' => (int) $level,
                'label' => get_string('reason_' . $rule, 'local_alertatemprana'),
                'text' => self::describe($key, $result['components'][$key]),
                'levelclass' => self::level_class((int) $level),
                'levelname' => self::level_name((int) $level),
            ];
        }
        usort($items, fn($x, $y) => $y['level'] <=> $x['level']);
        return $items;
    }

    /**
     * Enlace «Volver» de las páginas que no están dentro de un curso (nombramientos, ayuda del guía y de la
     * administración). Vuelve a la página de la que se vino (parámetro returnurl); si no hay, a «Mi año / Mi brigada»
     * o a «Alerta temprana», según el papel.
     *
     * @return array ['url' => string, 'label' => string, 'returnurl' => string] o [] si no hay a dónde volver.
     */
    public static function back_link(): array {
        global $DB, $USER;
        $return = optional_param('returnurl', '', PARAM_LOCALURL);
        if ($return !== '') {
            $url = new \moodle_url($return);
            $label = get_string('back', 'local_alertatemprana');
            $path = $url->get_path(false);
            $courseid = (int) $url->get_param('id');
            if (str_ends_with($path, '/local/alertatemprana/index.php') && $courseid) {
                $name = $DB->get_field('course', 'fullname', ['id' => $courseid]);
                if ($name !== false) {
                    $label = get_string('back_to', 'local_alertatemprana', format_string($name));
                }
            } else if (
                str_ends_with($path, '/local/alertatemprana/global.php')
                || (str_ends_with($path, '/local/alertatemprana/mybrigades.php') && $url->get_param('tab') === 'all')
            ) {
                $label = get_string('back_to_list', 'local_alertatemprana');
            } else if (str_ends_with($path, '/local/alertatemprana/mybrigades.php') && guides::nav_label() !== '') {
                $label = get_string('back_to', 'local_alertatemprana', guides::nav_label());
            }
            return ['url' => $url->out(false), 'label' => $label, 'returnurl' => $url->out_as_local_url(false)];
        }
        if (guides::can_view_all() || guides::active((int) $USER->id)) {
            return ['url' => (new \moodle_url('/local/alertatemprana/mybrigades.php'))->out(false),
                'label' => get_string('back_to', 'local_alertatemprana', guides::nav_label()), 'returnurl' => ''];
        }
        return [];
    }

    /**
     * Dirección de una vista del plugin.
     *
     * @param int $courseid
     * @param string $view
     * @param array $extra Parámetros adicionales.
     * @return \moodle_url
     */
    public static function url(int $courseid, string $view = 'overview', array $extra = []): \moodle_url {
        return new \moodle_url('/local/alertatemprana/index.php', ['id' => $courseid, 'view' => $view] + $extra);
    }

    /**
     * Barra de navegación terciaria: selector de vistas y acciones.
     *
     * @param int $courseid
     * @param string $current Vista actual.
     * @param \context_course $context
     * @param string $actions HTML de acciones a la derecha.
     * @return string
     */
    public static function tertiary_navigation(
        int $courseid,
        string $current,
        \context_course $context,
        string $actions = ''
    ): string {
        global $OUTPUT;
        $options = [];
        $selected = null;
        foreach (self::VIEWS as $view) {
            if ($view === 'settings' && !has_capability('local/alertatemprana:configure', $context)) {
                continue;
            }
            $url = self::url($courseid, $view)->out(false);
            $options[$url] = get_string('view_' . $view, 'local_alertatemprana');
            if ($view === $current) {
                $selected = $url;
            }
        }
        $select = new \core\output\select_menu('alertaview', $options, $selected);
        $select->set_label(get_string('viewselector', 'local_alertatemprana'), ['class' => 'visually-hidden']);
        $html = \html_writer::tag(
            'div',
            $OUTPUT->render_from_template('core/tertiary_navigation_selector', $select->export_for_template($OUTPUT)),
            ['class' => 'navitem']
        );
        if ($actions !== '') {
            $html .= \html_writer::div($actions, 'navitem ms-auto lat-actions');
        }
        return \html_writer::tag(
            'div',
            $html,
            ['class' => 'tertiary-navigation full-width-bottom-border ms-0 d-flex align-items-center', 'id' =>
                'tertiary-navigation']
        );
    }

    /**
     * Eventos por día de un grupo de estudiantes.
     *
     * @param int $courseid
     * @param int[] $userids
     * @param int $since
     * @param int $until
     * @return int[] Índice de día (días desde 1970 en la zona horaria del usuario) => eventos.
     */
    public static function day_counts(int $courseid, array $userids, int $since, int $until): array {
        global $DB;
        if (!$userids || !$DB->get_manager()->table_exists('logstore_standard_log')) {
            return [];
        }
        $offset = calculator::tz_offset($until);
        // Los días ya cerrados (con una hora de margen para los registros que se escriben al final de una petición)
        // no cambian: se guardan en caché. El primer día (parcial) y los recientes se cuentan siempre en directo.
        $first = (int) floor(($since + $offset) / DAYSECS) + 1;
        $today = (int) floor(($until + $offset) / DAYSECS);
        $closed = $until - ($today * DAYSECS - $offset) >= HOURSECS ? $today : $today - 1;
        if ($first >= $closed) {
            return self::count_days($courseid, $userids, $offset, $since, $until);
        }
        $edge1 = $first * DAYSECS - $offset - 1;
        $edge2 = $closed * DAYSECS - $offset - 1;
        $ids = array_map('intval', $userids);
        sort($ids);
        $key = 'd' . md5($courseid . '|' . implode(',', $ids) . '|' . $first . '|' . $closed . '|' . $offset);
        $cache = \cache::make('local_alertatemprana', 'activity');
        $middle = $cache->get($key);
        if (!is_array($middle)) {
            $middle = self::count_days($courseid, $userids, $offset, $edge1, $edge2);
            $cache->set($key, $middle);
        }
        // Los tres tramos no se solapan: cada día sale de uno solo.
        return self::count_days($courseid, $userids, $offset, $since, $edge1) + $middle
            + self::count_days($courseid, $userids, $offset, $edge2, $until);
    }

    /**
     * Cuenta los eventos por día en el intervalo (desde, hasta].
     *
     * @param int $courseid
     * @param int[] $userids
     * @param int $offset Desfase horario.
     * @param int $from Exclusivo.
     * @param int $to Inclusivo.
     * @return int[] Índice de día => eventos.
     */
    private static function count_days(int $courseid, array $userids, int $offset, int $from, int $to): array {
        global $DB;
        if ($to <= $from) {
            return [];
        }
        [$uinsql, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'dc');
        $expr = "FLOOR((timecreated + $offset) / 86400.0)";
        $sql = "SELECT $expr AS day, COUNT(1) AS n
                  FROM {logstore_standard_log}
                 WHERE courseid = :courseid AND anonymous = 0 AND timecreated > :since AND timecreated <= :until
                       AND userid $uinsql
              GROUP BY $expr";
        $counts = [];
        foreach (self::fetch($sql, ['courseid' => $courseid, 'since' => $from, 'until' => $to] + $uparams) as $row) {
            $counts[(int) $row->day] = (int) $row->n;
        }
        return $counts;
    }

    /**
     * Construye el mapa de calor semanal (filas = días de la semana, columnas = semanas).
     *
     * @param int[] $counts Resultado de day_counts().
     * @param int $weeks Número de semanas.
     * @param int|null $until Instante final (por defecto, ahora).
     * @param int $coursestart Inicio del curso (0 = no numerar las semanas).
     * @return array Contexto para la plantilla.
     */
    public static function heatmap(array $counts, int $weeks = 12, ?int $until = null, int $coursestart = 0): array {
        $until = $until ?? time();
        $offset = calculator::tz_offset($until);
        $today = (int) floor(($until + $offset) / DAYSECS);
        $monday = $today - (($today + 3) % 7);
        $first = $monday - 7 * ($weeks - 1);
        $max = $counts ? max($counts) : 0;
        $rows = [];
        for ($wd = 0; $wd < 7; $wd++) {
            $cells = [];
            for ($w = 0; $w < $weeks; $w++) {
                $day = $first + 7 * $w + $wd;
                if ($day > $today) {
                    $cells[] = ['future' => true];
                    continue;
                }
                $n = $counts[$day] ?? 0;
                $level = $n <= 0 || $max <= 0 ? 0 : max(1, (int) ceil(4 * $n / $max));
                $date = userdate($day * DAYSECS - $offset + 3600, get_string('strftimedatefullshort', 'langconfig'));
                $cells[] = [
                    'future' => false,
                    'level' => $level,
                    'title' => get_string('heat_cell', 'local_alertatemprana', (object) ['date' => $date, 'n' => $n]),
                ];
            }
            $rows[] = ['label' => get_string('wd' . $wd, 'local_alertatemprana'), 'cells' => $cells];
        }
        $labels = [];
        for ($w = 0; $w < $weeks; $w++) {
            $number = 0;
            if ($coursestart > 0) {
                $weekstart = ($first + 7 * $w) * DAYSECS - $offset + 3600;
                $number = (int) floor(($weekstart - $coursestart) / WEEKSECS) + 1;
            }
            $labels[] = ['text' => $number >= 1 ? (string) $number : ''];
        }
        return [
            'rows' => $rows,
            'total' => array_sum($counts),
            'has' => $max > 0,
            'weeks' => $weeks,
            'weeklabels' => $labels,
            'hasweeklabels' => $coursestart > 0,
        ];
    }

    /**
     * HTML de la foto de un usuario.
     *
     * @param \stdClass $user
     * @param int $courseid
     * @param int $size
     * @return string
     */
    public static function picture(\stdClass $user, int $courseid, int $size = 36): string {
        global $OUTPUT;
        return $OUTPUT->user_picture($user, ['size' => $size, 'courseid' => $courseid, 'link' => false, 'class' => 'lat-avatar']);
    }

    /**
     * Fecha corta y legible.
     *
     * @param int|null $time
     * @return string
     */
    public static function date(?int $time): string {
        return $time ? userdate($time, get_string('strftimedatetimeshort', 'langconfig')) : '-';
    }
}
