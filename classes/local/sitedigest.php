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
 * Weekly site summary for whoever sees the overview of the whole site (viewglobal permission through their role): status
 * of high risk compared with the previous week, what needs attention (no follow-up, years getting worse, groups without
 * tutor), the table per year and, if measured, the usage by tutors and year coordinators.
 *
 * Only figures and names of years and groups, never of students. It comes from the daily summaries (daystat) the
 * nightly task already calculates: it recalculates nothing. If there are no recent data (holidays, site without running
 * courses), it is not sent.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sitedigest {
    /** @var int A year gets worse or better if it changes by at least these students at high risk... */
    public const YEAR_STUDENTS = 3;

    /** @var float ...and by at least these percentage points. */
    public const YEAR_POINTS = 2.0;

    /** @var int The site gets worse or better if it changes by at least these students at high risk... */
    public const SITE_STUDENTS = 5;

    /** @var float ...and by at least these percentage points. */
    public const SITE_POINTS = 1.0;

    /** @var int Maximum years getting worse (or better) that are named. */
    private const MAXYEARS = 3;

    /** @var int Maximum groups without tutor that are named. */
    private const MAXBRIGADES = 5;

    /** @var int Maximum age in days of the last daily summary to send. */
    private const MAXAGE = 3;

    /**
     * The site summary is enabled (yes by default).
     *
     * @return bool
     */
    public static function enabled(): bool {
        $value = get_config('local_alertatemprana', 'sitedigest');
        return $value === false || (bool) $value;
    }

    /**
     * Plugin string.
     *
     * @param string $key
     * @param mixed $a
     * @return string
     */
    private static function s(string $key, $a = null): string {
        return get_string($key, 'local_alertatemprana', $a);
    }

    /**
     * Sends the summary to whoever has the viewglobal permission through their role (administrators without that role do
     * not get it).
     *
     * @param int|null $now
     * @return int Messages sent.
     */
    public static function run(?int $now = null): int {
        $now = $now ?? time();
        // With the classes of the whole site suspended it is not sent.
        if (recess::since(recess::periods(0), $now)) {
            return 0;
        }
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
     * Recipients: with the viewglobal permission on the site through a role, active.
     *
     * @return \stdClass[]
     */
    public static function recipients(): array {
        $users = get_users_by_capability(\context_system::instance(), 'local/alertatemprana:viewglobal', 'u.*', 'u.id');
        return array_filter($users, fn($u) => empty($u->deleted) && empty($u->suspended) && !isguestuser($u));
    }

    /**
     * Change between two weeks: 1 worse, -1 better, 0 the same. Both thresholds must be exceeded at once: in a
     * small group a few students are already many points, in a large one more students are needed.
     *
     * @param int $high
     * @param int $students
     * @param int|null $prevhigh null if there is no previous week.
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
     * Summary data, shared by all the recipients. Null if there is no recent daily summary with students.
     *
     * @param int $now
     * @return array|null [site (students, high, unattended), prev (or null), trend, years (list of id, name, students,
     *     high, pct, prevhigh, change, unattended, trend), noguide (names), usage (null or [entered, total])]
     */
    public static function data(int $now): ?array {
        global $DB;
        [$date, $rows] = sitestats::latest();
        if (!$date || $date < usergetmidnight($now) - self::MAXAGE * DAYSECS || empty($rows[0]['students'])) {
            return null;
        }
        // The previous week: the most recent daily summary between 6 and 8 days before (tolerates daylight saving changes).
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
        $nodata = sitestats::years_without_data($rows, $date);
        foreach ($cats as $catid => $cat) {
            $r = $rows[$catid];
            $p = $prev[$catid] ?? null;
            $years[] = [
                'id' => (int) $catid,
                'name' => $cat->get_formatted_name(),
                'students' => $r['students'],
                'nodata' => isset($nodata[$catid]),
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

        // Groups without a current class tutor, in the years with students (as in the overview).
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
     * Current tutors and year coordinators who entered My group or My year in the last 7 days.
     *
     * @param int $now
     * @return int[] [entered, total]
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
     * Signed change for display: +5, −3 or =.
     *
     * @param int $change
     * @return string
     */
    private static function signed(int $change): string {
        return $change > 0 ? '+' . $change : ($change < 0 ? '−' . abs($change) : '=');
    }

    /**
     * List with "and N more" beyond a maximum.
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
     * Lines of the "Needs attention" block (empty if there is nothing).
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
     * Status sentences: how the site is doing and, if any is clearly improving, which years.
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
        $row = fn($y) => $y['nodata'] ? [$y['name'], '—', '—', '—', '—'] : [
            $y['name'],
            $y['high'],
            $y['pct'] . ' %',
            $y['change'] === null ? '—' : self::signed($y['change']),
            $y['unattended'],
        ];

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

        // HTML with inline styles (email clients ignore style sheets).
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
