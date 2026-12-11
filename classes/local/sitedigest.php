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
 * Resumen semanal del sitio para quien ve el panorama de todo el sitio (permiso viewglobal por su papel): estado del
 * riesgo alto frente a la semana anterior, lo que requiere atención (sin seguimiento, años que empeoran, brigadas sin
 * guía), la tabla por año y, si se mide, el uso de los guías y jefes de año.
 *
 * Solo cifras y nombres de años y brigadas, nunca de estudiantes. Sale de los resúmenes diarios (daystat) que ya calcula
 * la tarea nocturna: no recalcula nada. Si no hay datos recientes (vacaciones, sitio sin cursos en marcha), no se envía.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sitedigest {
    /** @var int Un año empeora o mejora si cambia al menos en estos estudiantes en riesgo alto... */
    public const YEAR_STUDENTS = 3;

    /** @var float ...y al menos en estos puntos de porcentaje. */
    public const YEAR_POINTS = 2.0;

    /** @var int El sitio empeora o mejora si cambia al menos en estos estudiantes en riesgo alto... */
    public const SITE_STUDENTS = 5;

    /** @var float ...y al menos en estos puntos de porcentaje. */
    public const SITE_POINTS = 1.0;

    /** @var int Años que empeoran (o mejoran) que se nombran como mucho. */
    private const MAXYEARS = 3;

    /** @var int Brigadas sin guía que se nombran como mucho. */
    private const MAXBRIGADES = 5;

    /** @var int Días de antigüedad máxima del último resumen diario para enviar. */
    private const MAXAGE = 3;

    /**
     * El resumen del sitio está activado (por defecto sí).
     *
     * @return bool
     */
    public static function enabled(): bool {
        $value = get_config('local_alertatemprana', 'sitedigest');
        return $value === false || (bool) $value;
    }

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
     * Envía el resumen a quien tiene el permiso viewglobal por su papel (los administradores sin ese papel no lo reciben).
     *
     * @param int|null $now
     * @return int Mensajes enviados.
     */
    public static function run(?int $now = null): int {
        $now = $now ?? time();
        $data = self::data($now);
        if ($data === null) {
            return 0;
        }
        $sent = 0;
        foreach (self::recipients() as $user) {
            $lang = !empty($user->lang) && get_string_manager()->translation_exists($user->lang) ? $user->lang
                : current_language();
            $previous = force_current_language($lang);
            $message = self::compose($user, $data);
            force_current_language($previous);
            $message->userto = $user;
            message_send($message);
            $sent++;
        }
        return $sent;
    }

    /**
     * Destinatarios: con el permiso viewglobal en el sitio por un papel, activos.
     *
     * @return \stdClass[]
     */
    public static function recipients(): array {
        $users = get_users_by_capability(\context_system::instance(), 'local/alertatemprana:viewglobal', 'u.*', 'u.id');
        return array_filter($users, fn($u) => empty($u->deleted) && empty($u->suspended) && !isguestuser($u));
    }

    /**
     * Cambio entre dos semanas: 1 empeora, -1 mejora, 0 se mantiene. Hace falta superar los dos umbrales a la vez: en un
     * grupo pequeño unos pocos estudiantes ya son muchos puntos, en uno grande hacen falta más estudiantes.
     *
     * @param int $high
     * @param int $students
     * @param int|null $prevhigh null si no hay semana anterior.
     * @param int $prevstudents
     * @param int $minstudents
     * @param float $minpoints
     * @return int
     */
    public static function trend(
        int $high,
        int $students,
        ?int $prevhigh,
        int $prevstudents,
        int $minstudents,
        float $minpoints
    ): int {
        if ($prevhigh === null || $students <= 0 || $prevstudents <= 0) {
            return 0;
        }
        $diff = $high - $prevhigh;
        $points = 100 * $high / $students - 100 * $prevhigh / $prevstudents;
        if ($diff >= $minstudents && $points >= $minpoints) {
            return 1;
        }
        if (-$diff >= $minstudents && -$points >= $minpoints) {
            return -1;
        }
        return 0;
    }

    /**
     * Datos del resumen, comunes a todos los destinatarios. Null si no hay resumen diario reciente con estudiantes.
     *
     * @param int $now
     * @return array|null [site (students, high, unattended), prev (o null), trend, years (lista de id, name, students,
     *     high, pct, prevhigh, change, unattended, trend), noguide (nombres), usage (null o [entered, total])]
     */
    public static function data(int $now): ?array {
        global $DB;
        [$date, $rows] = sitestats::latest();
        if (!$date || $date < usergetmidnight($now) - self::MAXAGE * DAYSECS || empty($rows[0]['students'])) {
            return null;
        }
        // La semana anterior: el resumen diario más reciente entre 6 y 8 días antes (tolera el cambio de horario).
        $prevdate = (int) $DB->get_field_sql(
            'SELECT MAX(snapdate) FROM {local_alertatemprana_daystat} WHERE snapdate >= :from AND snapdate <= :to',
            ['from' => $date - 8 * DAYSECS, 'to' => $date - 6 * DAYSECS]
        );
        $prev = [];
        if ($prevdate) {
            $records = $DB->get_records(
                'local_alertatemprana_daystat',
                ['snapdate' => $prevdate],
                '',
                'categoryid, students, high'
            );
            foreach ($records as $r) {
                $prev[(int) $r->categoryid] = ['students' => (int) $r->students, 'high' => (int) $r->high];
            }
        }
        $site = $rows[0];
        $siteprev = $prev[0] ?? null;

        $years = [];
        $cats = array_filter(guides::cohort_categories(), fn($cat) => !empty($rows[(int) $cat->id]['students']));
        foreach ($cats as $catid => $cat) {
            $r = $rows[$catid];
            $p = $prev[$catid] ?? null;
            $years[] = [
                'id' => (int) $catid,
                'name' => $cat->get_formatted_name(),
                'students' => $r['students'],
                'high' => $r['high'],
                'pct' => round(100 * $r['high'] / $r['students']),
                'prevhigh' => $p ? $p['high'] : null,
                'change' => $p ? $r['high'] - $p['high'] : null,
                'unattended' => max(0, $r['unattended']),
                'trend' => $p ? self::trend(
                    $r['high'],
                    $r['students'],
                    $p['high'],
                    $p['students'],
                    self::YEAR_STUDENTS,
                    self::YEAR_POINTS
                ) : 0,
            ];
        }
        usort($years, fn($x, $y) => ($y['pct'] <=> $x['pct']) ?: ($y['high'] <=> $x['high']) ?: strcmp($x['name'], $y['name']));

        // Brigadas sin profesor guía vigente, en los años con estudiantes (como en el panorama).
        $brigades = guides::all_brigade_cohorts();
        $names = [];
        foreach ($cats as $catid => $unused) {
            foreach ($brigades[$catid] ?? [] as $bid => $b) {
                $names[(int) $bid] = format_string($b->name, true, ['escape' => false]);
            }
        }
        $guided = $names ? guidereports::cohort_guides(array_keys($names)) : [];
        $noguide = array_values(array_filter($names, fn($bid) => empty($guided[$bid]), ARRAY_FILTER_USE_KEY));
        sort($noguide);

        return [
            'site' => ['students' => $site['students'], 'high' => $site['high'], 'unattended' => $site['unattended']],
            'prev' => $siteprev,
            'trend' => $siteprev ? self::trend(
                $site['high'],
                $site['students'],
                $siteprev['high'],
                $siteprev['students'],
                self::SITE_STUDENTS,
                self::SITE_POINTS
            ) : 0,
            'years' => $years,
            'noguide' => $noguide,
            'usage' => usage::enabled() ? self::usage($now) : null,
        ];
    }

    /**
     * Guías y jefes de año vigentes que entraron en Mi brigada o Mi año en los últimos 7 días.
     *
     * @param int $now
     * @return int[] [entraron, total]
     */
    private static function usage(int $now): array {
        global $DB;
        $userids = $DB->get_fieldset_select(
            guides::TABLE,
            'DISTINCT userid',
            'timestart <= :now1 AND (timeend = 0 OR timeend >= :now2)',
            ['now1' => $now, 'now2' => $now]
        );
        if (!$userids) {
            return [0, 0];
        }
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'gu');
        $entered = $DB->count_records_select(
            usage::TABLE,
            "userid $in AND page = :page AND day >= :since",
            $params + ['page' => 'myyear', 'since' => usage::day($now) - 6 * DAYSECS],
            'COUNT(DISTINCT userid)'
        );
        return [(int) $entered, count($userids)];
    }

    /**
     * Cambio con signo para mostrar: +5, −3 o =.
     *
     * @param int $change
     * @return string
     */
    private static function signed(int $change): string {
        return $change > 0 ? '+' . $change : ($change < 0 ? '−' . abs($change) : '=');
    }

    /**
     * Lista con «y N más» a partir de un máximo.
     *
     * @param string[] $items
     * @param int $max
     * @return string
     */
    private static function listed(array $items, int $max): string {
        $text = implode(', ', array_slice($items, 0, $max));
        if (count($items) > $max) {
            $text .= ' ' . self::s('digest_andmore', count($items) - $max);
        }
        return $text;
    }

    /**
     * Líneas del bloque «Requiere atención» (vacío si no hay nada).
     *
     * @param array $data data()
     * @return string[]
     */
    private static function attention(array $data): array {
        $lines = [];
        $unattended = array_filter($data['years'], fn($y) => $y['unattended'] > 0);
        usort($unattended, fn($x, $y) => $y['unattended'] <=> $x['unattended']);
        if ($unattended) {
            $list = array_map(fn($y) => $y['name'] . ' ' . $y['unattended'], $unattended);
            $lines[] = self::s('sitedigest_att_unattended', implode(', ', $list));
        }
        $worse = array_filter($data['years'], fn($y) => $y['trend'] > 0);
        usort($worse, fn($x, $y) => $y['change'] <=> $x['change']);
        foreach (array_slice($worse, 0, self::MAXYEARS) as $y) {
            $lines[] = self::s('sitedigest_att_worse', (object) ['name' => $y['name'], 'from' => $y['prevhigh'],
                'to' => $y['high']]);
        }
        if ($data['noguide']) {
            $lines[] = self::s('sitedigest_att_noguide', (object) ['n' => count($data['noguide']),
                'list' => self::listed($data['noguide'], self::MAXBRIGADES)]);
        }
        return $lines;
    }

    /**
     * Frases de estado: cómo va el sitio y, si alguno mejora claramente, qué años.
     *
     * @param array $data data()
     * @return string[]
     */
    private static function status(array $data): array {
        $site = $data['site'];
        $a = (object) ['high' => $site['high'], 'prev' => $data['prev']['high'] ?? 0,
            'unattended' => max(0, $site['unattended']), 'pct' => round(100 * $site['high'] / $site['students']),
            'students' => $site['students']];
        if ($data['prev'] === null) {
            $key = 'sitedigest_status_first';
        } else {
            $key = ['sitedigest_status_better', 'sitedigest_status_same', 'sitedigest_status_worse'][$data['trend'] + 1];
        }
        $lines = [self::s($key, $a)];
        $better = array_filter($data['years'], fn($y) => $y['trend'] < 0);
        usort($better, fn($x, $y) => $x['change'] <=> $y['change']);
        if ($better) {
            $list = array_map(fn($y) => self::s('sitedigest_fromto', (object) ['name' => $y['name'], 'from' => $y['prevhigh'],
                'to' => $y['high']]), array_slice($better, 0, self::MAXYEARS));
            $lines[] = self::s('sitedigest_better', implode('; ', $list));
        }
        return $lines;
    }

    /**
     * Mensaje completo (texto y HTML).
     *
     * @param \stdClass $user
     * @param array $data data()
     * @return \core\message\message
     */
    public static function compose(\stdClass $user, array $data): \core\message\message {
        global $SITE;
        $site = $data['site'];
        $sitename = format_string($SITE->shortname, true, ['escape' => false]);
        $summary = self::s('digest_sum_high', $site['high']);
        if ($data['prev'] !== null) {
            $summary .= ' (' . self::signed($site['high'] - $data['prev']['high']) . ')';
        }
        if ($site['unattended'] > 0) {
            $summary .= ', ' . self::s('digest_sum_unattended', $site['unattended']);
        }
        $subject = self::s('digest_subject_one', (object) ['name' => $sitename, 'summary' => $summary]);
        $status = self::status($data);
        $attention = self::attention($data);
        $usage = $data['usage'] && $data['usage'][1]
            ? self::s('sitedigest_usage', (object) ['n' => $data['usage'][0], 'total' => $data['usage'][1]]) : null;
        $url = (new \moodle_url('/local/alertatemprana/global.php'))->out(false);
        $prefsurl = (new \moodle_url('/message/notificationpreferences.php'))->out(false);
        $greeting = self::s('digest_greeting', $user->firstname);
        $footer = self::s('sitedigest_footer');
        $cols = ['sitedigest_col_year', 'digest_col_high', 'sitedigest_col_pct', 'sitedigest_col_change',
            'digest_col_unattended'];
        $row = fn($y) => [$y['name'], $y['high'], $y['pct'] . ' %', $y['change'] === null ? '—' : self::signed($y['change']),
            $y['unattended']];

        // Texto plano.
        $text = $greeting . "\n\n" . implode("\n", $status) . "\n\n" . self::s('sitedigest_attention') . "\n";
        foreach ($attention ?: [self::s('sitedigest_att_none')] as $line) {
            $text .= '- ' . $line . "\n";
        }
        if ($data['years']) {
            $text .= "\n" . self::s('sitedigest_byyear') . ' (' . implode(' · ', array_map(fn($c) => self::s($c), $cols))
                . ")\n";
            foreach ($data['years'] as $y) {
                $text .= '  ' . implode(' · ', $row($y)) . "\n";
            }
        }
        if ($usage) {
            $text .= "\n" . $usage . "\n";
        }
        $text .= "\n" . self::s('digest_open', $url) . "\n\n--\n" . $footer . ' ' . $prefsurl;

        // HTML con estilos en línea (los clientes de correo ignoran las hojas de estilo).
        $muted = 'color:#5f6b7a;font-size:13px';
        $box = 'border:1px solid #d5dae0;border-radius:6px;padding:12px 16px;margin:12px 0';
        $h3 = 'margin:0 0 8px;font-size:16px;color:#0f6a73';
        $html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.45;color:#1d2125;'
            . 'max-width:640px">';
        $html .= '<p>' . s($greeting) . '</p>';
        foreach ($status as $i => $line) {
            $html .= '<p>' . ($i === 0 ? '<strong>' . s($line) . '</strong>' : s($line)) . '</p>';
        }
        $html .= '<div style="' . $box . '"><h3 style="' . $h3 . '">' . s(self::s('sitedigest_attention')) . '</h3>';
        if ($attention) {
            $html .= '<ul style="margin:0;padding-left:20px">';
            foreach ($attention as $line) {
                $html .= '<li>' . s($line) . '</li>';
            }
            $html .= '</ul>';
        } else {
            $html .= '<p style="margin:0">' . s(self::s('sitedigest_att_none')) . '</p>';
        }
        $html .= '</div>';
        if ($data['years']) {
            $cell = 'padding:4px 8px;border-bottom:1px solid #e4e7eb';
            $html .= '<div style="' . $box . '"><h3 style="' . $h3 . '">' . s(self::s('sitedigest_byyear')) . '</h3>'
                . '<table style="border-collapse:collapse;font-size:13px"><tr>';
            foreach ($cols as $i => $c) {
                $html .= '<th style="' . $cell . ';color:#5f6b7a;text-align:' . ($i ? 'right' : 'left') . '">'
                    . s(self::s($c)) . '</th>';
            }
            $html .= '</tr>';
            foreach ($data['years'] as $y) {
                $html .= '<tr>';
                foreach ($row($y) as $i => $value) {
                    $style = $cell . ';text-align:' . ($i ? 'right' : 'left');
                    if (($i === 3 && $y['trend'] > 0) || ($i === 4 && $y['unattended'] > 0)) {
                        $style .= ';color:#b3261e;font-weight:bold';
                    }
                    $html .= '<td style="' . $style . '">' . s((string) $value) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</table></div>';
        }
        if ($usage) {
            $html .= '<p>' . s($usage) . '</p>';
        }
        $html .= '<p style="margin:12px 0"><a href="' . s($url) . '" style="display:inline-block;background:#0f6a73;'
            . 'color:#ffffff;text-decoration:none;padding:8px 14px;border-radius:4px">'
            . s(self::s('sitedigest_button')) . '</a></p>';
        $html .= '<p style="' . $muted . '">' . s($footer) . ' <a href="' . s($prefsurl) . '">'
            . s(self::s('digest_prefs')) . '</a></p></div>';

        $message = new \core\message\message();
        $message->component = 'local_alertatemprana';
        $message->name = 'sitedigest';
        $message->userfrom = \core_user::get_noreply_user();
        $message->courseid = SITEID;
        $message->subject = $subject;
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = $html;
        $message->smallmessage = $subject;
        $message->notification = 1;
        $message->contexturl = $url;
        $message->contexturlname = self::s('pluginname');
        return $message;
    }
}
