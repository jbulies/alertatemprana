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
 * Página y Excel del uso del plugin (para el administrador o gestor del sitio).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class usagereport {
    /**
     * Cadena del plugin.
     *
     * @param string $key
     * @param mixed $a
     * @return string
     */
    private static function s(string $key, $a = null): string {
        return get_string($key, 'local_alertatemprana', $a);
    }

    /**
     * Fecha corta, o «Nunca» si no hay.
     *
     * @param int $time
     * @return string
     */
    private static function date(int $time): string {
        return $time ? userdate($time, get_string('strftimedatefullshort', 'langconfig')) : self::s('usage_never');
    }

    /**
     * Texto «a de b» o «—».
     *
     * @param int $a
     * @param int $b
     * @return string
     */
    private static function ratio(int $a, int $b): string {
        return $b ? self::s('usage_ratio', (object) ['a' => $a, 'b' => $b]) : '—';
    }

    /**
     * Días con un decimal, o «—».
     *
     * @param float|null $days
     * @return string
     */
    private static function days(?float $days): string {
        return $days === null ? '—' : format_float($days, 1, true, true);
    }

    /**
     * Papeles de una persona: «Profesor (3 asignaturas) · Profesor guía · Brigada 1.1».
     *
     * @param array $p Fila de usage::report().
     * @return string
     */
    private static function roles(array $p): string {
        $parts = [];
        if (in_array('teacher', $p['roles'], true)) {
            $parts[] = self::s('usage_role_teacher_n', count($p['courses']));
        }
        foreach ($p['assignments'] as $label) {
            $parts[] = $label;
        }
        return $parts ? implode(' · ', $parts) : self::s('usage_role_none');
    }

    /**
     * Páginas más usadas (las dos primeras).
     *
     * @param int[] $pages grupo => visitas, de más a menos.
     * @return string
     */
    private static function pages(array $pages): string {
        $names = array_map(fn($g) => self::s('usage_page_' . $g), array_slice(array_keys($pages), 0, 2));
        return $names ? implode(', ', $names) : '—';
    }

    /**
     * Personas del informe filtradas por papel y ordenadas: primero quien tiene casos sin seguimiento, después quien
     * menos días entró, y por nombre.
     *
     * @param array $report usage::report().
     * @param string $role '' (todas) o un papel de usage::ROLES.
     * @param bool $inactive Solo quien tiene un papel y no entró en el período.
     * @return array[]
     */
    public static function people(array $report, string $role = '', bool $inactive = false): array {
        $out = array_filter($report['people'], function ($p) use ($role, $inactive) {
            if ($role !== '' && !in_array($role, $p['roles'], true)) {
                return false;
            }
            return !$inactive || ($p['days'] === 0 && $p['roles'] !== ['other']);
        });
        uasort($out, fn($a, $b) => ((int) $b['unattended'] <=> (int) $a['unattended']) ?: ($a['days'] <=> $b['days'])
            ?: strcmp(fullname($a['user']), fullname($b['user'])));
        return $out;
    }

    /**
     * Contexto de la plantilla usage.
     *
     * @param int $days
     * @param string $role
     * @param bool $inactive
     * @return array
     */
    public static function page(int $days, string $role, bool $inactive): array {
        $url = new \moodle_url('/local/alertatemprana/usage.php');
        $ctx = [
            'enabled' => usage::enabled(),
            'settingsurl' => (new \moodle_url(
                '/admin/settings.php',
                ['section' => 'local_alertatemprana'],
                'admin-usagetracking'
            ))->out(false),
            'action' => $url->out(false),
            'help' => helper::helps(['usage', 'usage_people', 'usage_courses', 'usage_effect']),
        ];
        if (!$ctx['enabled']) {
            return $ctx;
        }
        $report = usage::report($days);
        $since = (int) get_config('local_alertatemprana', 'usagesince');
        $ctx['sincenote'] = $since > $report['from'] ? self::s('usage_since', self::date($since)) : '';
        $ctx['periods'] = array_map(fn($d) => ['value' => $d, 'label' => self::s('usage_period_days', $d),
            'selected' => $d === $days], usage::PERIODS);
        $ctx['roles'] = array_merge(
            [['value' => '', 'label' => self::s('usage_role_all'), 'selected' => $role === '']],
            array_map(fn($r) => ['value' => $r, 'label' => self::s('usage_role_' . $r), 'selected' => $r === $role], usage::ROLES)
        );
        $ctx['inactive'] = $inactive;
        $ctx['xlsxurl'] = (new \moodle_url('/local/alertatemprana/usage.php', ['days' => $days, 'role' => $role,
            'inactive' => (int) $inactive, 'download' => 1]))->out(false);
        $ctx['latest'] = $report['latest'] ? self::s('usage_latest', self::date($report['latest'])) : '';

        $t = $report['totals'];
        $median = usage::median($t['delays']);
        $ctx['kpis'] = [
            ['value' => self::ratio($t['active'], $t['people']), 'label' => self::s('usage_kpi_active'),
                'class' => $t['people'] && $t['active'] < $t['people'] ? 'lat-lv2' : 'lat-lv1'],
            ['value' => $t['hits'], 'label' => self::s('usage_kpi_visits'), 'class' => 'lat-kpi-total'],
            ['value' => $t['actions'], 'label' => self::s('usage_kpi_actions'), 'class' => 'lat-kpi-total'],
            ['value' => $t['due'] ? round(100 * $t['ontime'] / $t['due']) . ' %' : '—',
                'label' => self::s('usage_kpi_ontime', (object) ['a' => $t['ontime'], 'b' => $t['due']]),
                'class' => $t['due'] && $t['ontime'] < $t['due'] ? 'lat-lv2' : 'lat-lv1'],
            ['value' => self::days($median), 'label' => self::s('usage_kpi_delay'), 'class' => 'lat-kpi-total'],
            ['value' => $t['unattended'] ?? '—', 'label' => self::s('usage_kpi_unattended'),
                'class' => $t['unattended'] ? 'lat-lv3' : 'lat-lv1'],
        ];

        $ctx['people'] = [];
        foreach (self::people($report, $role, $inactive) as $uid => $p) {
            $isteacher = in_array('teacher', $p['roles'], true);
            $ctx['people'][] = [
                'name' => fullname($p['user']),
                'url' => (new \moodle_url('/user/profile.php', ['id' => $uid]))->out(false),
                'roles' => self::roles($p),
                'days' => $p['days'],
                'hits' => $p['hits'],
                'last' => self::date($p['last']),
                'nouse' => $p['days'] === 0 && $p['roles'] !== ['other'],
                'pages' => self::pages($p['pages']),
                'followups' => $p['actions']['followups'],
                'messages' => $p['actions']['messages'],
                'expedientes' => $p['actions']['expedientes'],
                'notes' => $p['actions']['notes'],
                'justified' => $p['actions']['justified'],
                'unattended' => $isteacher && $p['unattended'] !== null ? $p['unattended'] : '—',
                'hasunattended' => $isteacher && $p['unattended'] > 0,
                'ontime' => $isteacher ? self::ratio($p['ontime'], $p['due']) : '—',
            ];
        }
        $ctx['haspeople'] = (bool) $ctx['people'];

        $courses = $report['courses'];
        uasort($courses, fn($a, $b) => ((int) $b['unattended'] <=> (int) $a['unattended'])
            ?: ((int) $b['high'] <=> (int) $a['high']) ?: strcmp($a['course']->shortname, $b['course']->shortname));
        $names = self::teacher_names($courses, $report['people']);
        $ctx['courses'] = [];
        foreach ($courses as $cid => $c) {
            $ctx['courses'][] = [
                'short' => format_string($c['course']->shortname),
                'fullname' => format_string($c['course']->fullname),
                'url' => helper::url($cid)->out(false),
                'teachers' => $names[$cid] ?: '—',
                'visits' => $c['visits'],
                'last' => self::date($c['lastvisit']),
                'nouse' => $c['visits'] === 0,
                'actions' => $c['actions'],
                'high' => $c['high'] ?? '—',
                'unattended' => $c['unattended'] ?? '—',
                'hasunattended' => $c['unattended'] > 0,
                'cases' => $c['cases'],
                'ontime' => self::ratio($c['ontime'], $c['due']),
                'left' => $c['left'],
            ];
        }
        $ctx['hascourses'] = (bool) $ctx['courses'];
        return $ctx;
    }

    /**
     * Nombres de los profesores de cada asignatura.
     *
     * @param array $courses
     * @param array $people
     * @return string[] courseid => «Ana Pérez, Luis Gómez»
     */
    private static function teacher_names(array $courses, array $people): array {
        $out = [];
        foreach ($courses as $cid => $c) {
            $names = [];
            foreach ($c['teachers'] as $uid) {
                if (isset($people[$uid])) {
                    $names[] = fullname($people[$uid]['user']);
                }
            }
            sort($names);
            $out[$cid] = implode(', ', $names);
        }
        return $out;
    }

    /**
     * Libro Excel con las dos tablas.
     *
     * @param int $days
     * @param string $role
     * @param bool $inactive
     * @return xlsx
     */
    public static function xlsx(int $days, string $role, bool $inactive): xlsx {
        $ctx = self::page($days, $role, $inactive);
        $book = new xlsx(self::s('usage_title'));
        $lines = [self::s('usage_period_days', $days), userdate(time())];
        if ($ctx['sincenote']) {
            $lines[] = $ctx['sincenote'];
        }

        $ws = $book->sheet(self::s('usage_people'));
        $row = $book->heading($ws, self::s('usage_title'), $lines);
        $header = [self::s('usage_col_person'), self::s('usage_col_roles'), self::s('usage_col_days'),
            self::s('usage_col_visits'), self::s('usage_col_last'), self::s('usage_col_pages'), self::s('usage_col_followups'),
            self::s('usage_col_messages'), self::s('usage_col_expedientes'), self::s('usage_col_notes'),
            self::s('usage_col_justified'), self::s('usage_col_unattended'), self::s('usage_col_ontime')];
        $rows = array_map(fn($p) => [$p['name'], $p['roles'], $p['days'], $p['hits'], $p['last'], $p['pages'],
            $p['followups'], $p['messages'], $p['expedientes'], $p['notes'], $p['justified'], $p['unattended'],
            $p['ontime']], $ctx['people']);
        $book->table($ws, $row, $header, $rows);
        $book->widths($ws, count($header));

        $ws = $book->sheet(self::s('usage_courses'));
        $row = $book->heading($ws, self::s('usage_courses'), $lines);
        $header = [self::s('rep_col_short'), self::s('usage_col_course'), self::s('usage_col_teachers'),
            self::s('usage_col_visits'), self::s('usage_col_last'), self::s('usage_col_actions'), self::s('usage_col_high'),
            self::s('usage_col_unattended'), self::s('usage_col_cases'), self::s('usage_col_ontime'), self::s('usage_col_left')];
        $rows = array_map(fn($c) => [$c['short'], $c['fullname'], $c['teachers'], $c['visits'], $c['last'], $c['actions'],
            $c['high'], $c['unattended'], $c['cases'], $c['ontime'], $c['left']], $ctx['courses']);
        $book->table($ws, $row, $header, $rows);
        $book->widths($ws, count($header));
        return $book;
    }
}
