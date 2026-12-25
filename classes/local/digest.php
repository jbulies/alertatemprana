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
 * Weekly summary for each current class tutor and year coordinator: high risk and its evolution since the previous
 * summary, who is new, who has no follow-up, overdue measures and notices from teachers. For the year coordinator, also
 * the breakdown per group. If there is nothing to report, the appointment goes as "no news" in one line; if there are no
 * graded assessments yet (or no running courses), nothing is sent.
 *
 * It only carries student names (if the site allows it) and figures: no grades, no scores, no follow-up texts,
 * because the email leaves Moodle.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class digest {
    /** @var string Preference with the students at high risk in the previous summary (per appointment). */
    private const PREF = 'local_alertatemprana_digest_';

    /** @var int Maximum names shown in each list. */
    private const MAXNAMES = 10;

    /**
     * The summary is enabled on the site (yes by default).
     *
     * @return bool
     */
    public static function enabled(): bool {
        $value = get_config('local_alertatemprana', 'guidedigest');
        return $value === false || (bool) $value;
    }

    /**
     * The summary may carry student names (yes by default).
     *
     * @return bool
     */
    public static function names_allowed(): bool {
        $value = get_config('local_alertatemprana', 'digestnames');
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
     * Sends the summary to all current tutors and year coordinators.
     *
     * @param int|null $now
     * @return int Messages sent.
     */
    public static function run(?int $now = null): int {
        global $DB;
        $now = $now ?? time();
        $records = $DB->get_records_select(
            guides::TABLE,
            'timestart <= :now1 AND (timeend = 0 OR timeend >= :now2)',
            ['now1' => $now, 'now2' => $now],
            'userid, role ASC, timestart DESC, id DESC'
        );
        $byuser = [];
        foreach ($records as $a) {
            $byuser[(int) $a->userid][] = $a;
        }
        $sent = 0;
        foreach ($byuser as $uid => $list) {
            $user = \core_user::get_user($uid);
            if (!$user || $user->deleted || $user->suspended) {
                continue;
            }
            $lang = !empty($user->lang) && get_string_manager()->translation_exists($user->lang) ? $user->lang
                : current_language();
            $previous = force_current_language($lang);
            $sections = [];
            foreach ($list as $a) {
                // Without classes there is nothing to attend this week.
                if (recess::since(recess::periods((int) $a->categoryid), $now)) {
                    continue;
                }
                $section = self::section($a, $now);
                if ($section !== null) {
                    $sections[] = $section;
                }
            }
            $message = $sections ? self::compose($user, $sections) : null;
            force_current_language($previous);
            if (!$message) {
                continue;
            }
            $message->userto = $user;
            message_send($message);
            $sent++;
        }
        return $sent;
    }

    /**
     * Summary data of an appointment (null if there is nothing to report). It stores who is at high risk to
     * compare with the next summary.
     *
     * @param \stdClass $a
     * @param int $now
     * @return array|null [label, name, url, coordinator, quiet (nothing to report), high, before (null in the first
     *     summary), new, left, unattended (userid => courses), overdue, notices, brigades]; null if there is nothing to
     *     report and there are no graded assessments yet.
     */
    public static function section(\stdClass $a, int $now): ?array {
        $data = guideviews::brigade_data($a);
        $high = [];
        $overdue = 0;
        $unattended = [];
        foreach ($data as $uid => $d) {
            if ($d['maxlevel'] === calculator::LEVEL_HIGH) {
                $high[] = (int) $uid;
            }
            $overdue += $d['overdue'] > 0 ? 1 : 0;
            if ($d['unattended']) {
                $unattended[(int) $uid] = $d['unattendedcourses'] ?? [];
            }
        }
        $notices = array_sum(guidenotes::recent_notices(array_keys($data), $now - 7 * DAYSECS));
        $pref = self::PREF . $a->id;
        // In the first summary there is nothing to compare with: nobody is marked as new and no evolution is given.
        $saved = get_user_preferences($pref, null, (int) $a->userid);
        $before = $saved === null ? null : json_decode((string) $saved, true);
        $before = is_array($before) ? array_map('intval', $before) : null;
        set_user_preference($pref, json_encode($high), (int) $a->userid);
        $quiet = !$high && !$overdue && !$unattended && !$notices;
        // With nothing to report and no graded assessment (or no running courses), not even "no news".
        if ($quiet && !array_filter($data, fn($d) => $d['maxlevel'] > calculator::LEVEL_NONE)) {
            return null;
        }
        $coordinator = $a->role === guides::ROLE_COORDINATOR;
        return [
            'label' => guideviews::assignment_label($a),
            'name' => self::short_name($a),
            'url' => (new \moodle_url('/local/alertatemprana/mybrigades.php', ['a' => $a->id]))->out(false),
            'coordinator' => $coordinator,
            'quiet' => $quiet,
            'data' => $data,
            'high' => count($high),
            'before' => $before === null ? null : count($before),
            'new' => $before === null ? [] : array_values(array_diff($high, $before)),
            // Those who were at high risk and no longer are (and are still in the group or the year).
            'left' => $before === null ? null : count(array_filter(array_diff($before, $high), fn($u) => isset($data[$u]))),
            'unattended' => $unattended,
            'overdue' => $overdue,
            'notices' => $notices,
            'brigades' => $coordinator && $high ? self::brigades($data) : [],
        ];
    }

    /**
     * Short name of the appointment: that of the group or of the year.
     *
     * @param \stdClass $a
     * @return string
     */
    private static function short_name(\stdClass $a): string {
        global $DB;
        $name = $a->role === guides::ROLE_GUIDE
            ? $DB->get_field('cohort', 'name', ['id' => $a->cohortid])
            : $DB->get_field('course_categories', 'name', ['id' => $a->categoryid]);
        return format_string($name ?: (string) $a->name, true, ['escape' => false]);
    }

    /**
     * Breakdown per group for the year coordinator: high risk and no follow-up, with its class tutor. Only the groups with
     * something to report, from more to fewer cases without follow-up.
     *
     * @param array $data guideviews::brigade_data()
     * @return array[] [name, guide, high, unattended]
     */
    private static function brigades(array $data): array {
        global $DB;
        $rows = [];
        foreach ($data as $d) {
            $cid = (int) $d['cohortid'];
            $rows[$cid] ??= ['name' => '', 'guide' => '', 'high' => 0, 'unattended' => 0];
            $rows[$cid]['high'] += $d['maxlevel'] === calculator::LEVEL_HIGH ? 1 : 0;
            $rows[$cid]['unattended'] += $d['unattended'] ? 1 : 0;
        }
        $rows = array_filter($rows, fn($r) => $r['high'] || $r['unattended']);
        if (!$rows) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($rows), SQL_PARAMS_NAMED, 'bc');
        $names = $DB->get_records_select_menu('cohort', "id $in", $params, '', 'id, name');
        $now = time();
        $guides = $DB->get_records_select(
            guides::TABLE,
            "role = :role AND cohortid $in AND timestart <= :now1 AND (timeend = 0 OR timeend >= :now2)",
            $params + ['role' => guides::ROLE_GUIDE, 'now1' => $now, 'now2' => $now]
        );
        $users = $guides ? $DB->get_records_list('user', 'id', array_unique(array_column($guides, 'userid'))) : [];
        $byguide = [];
        foreach ($guides as $g) {
            if (isset($users[$g->userid])) {
                $byguide[(int) $g->cohortid][] = fullname($users[$g->userid]);
            }
        }
        foreach ($rows as $cid => &$r) {
            $r['name'] = format_string($names[$cid] ?? '', true, ['escape' => false]);
            $r['guide'] = isset($byguide[$cid]) ? implode(', ', array_unique($byguide[$cid])) : self::s('digest_noguide');
        }
        unset($r);
        uasort($rows, fn($x, $y) => ($y['unattended'] <=> $x['unattended']) ?: ($y['high'] <=> $x['high'])
            ?: strcmp($x['name'], $y['name']));
        return array_values($rows);
    }

    /**
     * List of names, at most MAXNAMES, with "and N more".
     *
     * @param string[] $names
     * @return string
     */
    private static function names(array $names): string {
        $text = implode(', ', array_slice($names, 0, self::MAXNAMES));
        if (count($names) > self::MAXNAMES) {
            $text .= ' ' . self::s('digest_andmore', count($names) - self::MAXNAMES);
        }
        return $text;
    }

    /**
     * Lines of a section: [text, detail (list of names or null)].
     *
     * @param array $sec section()
     * @return array[]
     */
    private static function lines(array $sec): array {
        if ($sec['quiet']) {
            $lines = [[self::s($sec['coordinator'] ? 'digest_quiet_year' : 'digest_quiet_brigade'), null]];
            if ($sec['left']) {
                $lines[] = [self::s('digest_left', $sec['left']), null];
            }
            return $lines;
        }
        $names = self::names_allowed() && !$sec['coordinator'];
        $lines = [];
        $text = self::s('digest_high', $sec['high']);
        if ($sec['before'] !== null) {
            $text .= ' ' . self::s('digest_before', $sec['before']);
        }
        $lines[] = [$text, null];
        if ($sec['new']) {
            $detail = $names ? self::names(array_map(fn($u) => fullname($sec['data'][$u]['user']), $sec['new'])) : null;
            $lines[] = [self::s('digest_new', count($sec['new'])), $detail];
        }
        if ($sec['left']) {
            $lines[] = [self::s('digest_left', $sec['left']), null];
        }
        if ($sec['unattended']) {
            $detail = null;
            if ($names) {
                $list = [];
                foreach ($sec['unattended'] as $uid => $courses) {
                    $list[] = fullname($sec['data'][$uid]['user']) . ($courses ? ' (' . implode(', ', $courses) . ')' : '');
                }
                $detail = self::names($list);
            }
            $lines[] = [self::s('digest_unattended', count($sec['unattended'])), $detail];
        }
        if ($sec['overdue']) {
            $lines[] = [self::s('digest_overdue', $sec['overdue']), null];
        }
        if ($sec['notices']) {
            $lines[] = [self::s('digest_notices', $sec['notices']), null];
        }
        return $lines;
    }

    /**
     * Complete message (text and HTML) with all the sections of a user.
     *
     * @param \stdClass $user
     * @param array[] $sections
     * @return \core\message\message
     */
    public static function compose(\stdClass $user, array $sections): \core\message\message {
        // First what has news; the appointments without news, at the end.
        usort($sections, fn($x, $y) => $x['quiet'] <=> $y['quiet']);
        $quiet = !array_filter($sections, fn($s) => !$s['quiet']);
        $high = array_sum(array_column($sections, 'high'));
        $unattended = array_sum(array_map(fn($s) => count($s['unattended']), $sections));
        $new = array_sum(array_map(fn($s) => count($s['new']), $sections));
        $summary = [self::s('digest_sum_high', $high)];
        if ($new) {
            $summary[] = self::s('digest_sum_new', $new);
        }
        if ($unattended) {
            $summary[] = self::s('digest_sum_unattended', $unattended);
        }
        $summary = $quiet ? self::s('digest_sum_quiet') : implode(', ', $summary);
        $subject = count($sections) === 1
            ? self::s('digest_subject_one', (object) ['name' => $sections[0]['name'], 'summary' => $summary])
            : self::s('digest_subject_many', $summary);
        $prefsurl = (new \moodle_url('/message/notificationpreferences.php'))->out(false);
        $greeting = self::s('digest_greeting', $user->firstname);
        $intro = self::s($quiet ? 'digest_body_quiet' : 'digest_body');
        $footer = self::s('digest_footer');

        // Texto plano.
        $text = $greeting . "\n\n" . $intro . "\n";
        foreach ($sections as $sec) {
            $text .= "\n" . $sec['label'] . "\n";
            foreach (self::lines($sec) as [$line, $detail]) {
                $text .= '- ' . $line . ($detail ? ' — ' . $detail : '') . "\n";
            }
            if ($sec['brigades']) {
                $text .= self::s('digest_bybrigade') . "\n";
                foreach ($sec['brigades'] as $b) {
                    $text .= '  ' . self::s('digest_brigade_line', (object) $b) . "\n";
                }
            }
            if ($sec['unattended']) {
                $text .= self::s($sec['coordinator'] ? 'digest_tip_coordinator' : 'digest_tip_guide') . "\n";
            }
            $text .= self::s('digest_open', $sec['url']) . "\n";
        }
        $text .= "\n--\n" . $footer . ' ' . $prefsurl;

        // HTML: the same, with inline styles (email clients ignore style sheets).
        $muted = 'color:#5f6b7a;font-size:13px';
        $html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.45;color:#1d2125;'
            . 'max-width:640px">';
        $html .= '<p>' . s($greeting) . '</p><p>' . s($intro) . '</p>';
        foreach ($sections as $sec) {
            $html .= '<div style="border:1px solid #d5dae0;border-radius:6px;padding:12px 16px;margin:12px 0">';
            $html .= '<h3 style="margin:0 0 8px;font-size:16px;color:#0f6a73">' . s($sec['label']) . '</h3>'
                . '<ul style="margin:0;padding-left:20px">';
            foreach (self::lines($sec) as [$line, $detail]) {
                $html .= '<li>' . s($line)
                    . ($detail ? '<br><span style="' . $muted . '">' . s($detail) . '</span>' : '') . '</li>';
            }
            $html .= '</ul>';
            if ($sec['brigades']) {
                $cell = 'padding:4px 8px;border-bottom:1px solid #e4e7eb;text-align:left';
                $html .= '<table style="border-collapse:collapse;margin-top:10px;font-size:13px"><tr>';
                foreach (['digest_col_brigade', 'digest_col_guide', 'digest_col_high', 'digest_col_unattended'] as $h) {
                    $html .= '<th style="' . $cell . ';color:#5f6b7a">' . s(self::s($h)) . '</th>';
                }
                $html .= '</tr>';
                foreach ($sec['brigades'] as $b) {
                    $html .= '<tr><td style="' . $cell . '">' . s($b['name']) . '</td><td style="' . $cell . '">' . s($b['guide'])
                        . '</td><td style="' . $cell . '">' . $b['high'] . '</td><td style="' . $cell
                        . ($b['unattended'] ? ';color:#b3261e;font-weight:bold' : '') . '">' . $b['unattended'] . '</td></tr>';
                }
                $html .= '</table>';
            }
            if ($sec['unattended']) {
                $html .= '<p style="margin:10px 0 0;' . $muted . '">'
                    . s(self::s($sec['coordinator'] ? 'digest_tip_coordinator' : 'digest_tip_guide')) . '</p>';
            }
            $html .= '<p style="margin:12px 0 0"><a href="' . s($sec['url']) . '" style="display:inline-block;background:#0f6a73;'
                . 'color:#ffffff;text-decoration:none;padding:8px 14px;border-radius:4px">'
                . s(self::s($sec['coordinator'] ? 'digest_button_year' : 'digest_button_brigade')) . '</a></p></div>';
        }
        $html .= '<p style="' . $muted . '">' . s($footer) . ' <a href="' . s($prefsurl) . '">'
            . s(self::s('digest_prefs')) . '</a></p></div>';

        $message = new \core\message\message();
        $message->component = 'local_alertatemprana';
        $message->name = 'guidedigest';
        $message->userfrom = \core_user::get_noreply_user();
        $message->courseid = SITEID;
        $message->subject = $subject;
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = $html;
        $message->smallmessage = $subject;
        $message->notification = 1;
        $message->contexturl = (new \moodle_url('/local/alertatemprana/mybrigades.php'))->out(false);
        $message->contexturlname = self::s('pluginname');
        return $message;
    }
}
