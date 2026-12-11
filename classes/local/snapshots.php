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
 * Instantáneas diarias del riesgo y avisos a profesores y estudiantes.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class snapshots {
    /**
     * Calcula el riesgo del curso y guarda la instantánea de hoy.
     *
     * @param \stdClass $course
     * @param bool $alerts Enviar avisos de nuevos casos en rojo.
     * @return int Número de estudiantes registrados.
     */
    public static function take(\stdClass $course, bool $alerts = false): int {
        global $DB;
        $cfg = config::get($course->id);
        cycle::recorded((int) $course->id);
        $hash = calculator::cache_hash($course, $cfg);
        $result = calculator::compute($course, $cfg);
        $timeline = $result['meta']['timeline'];
        // Antes de que el curso empiece, o mucho después de que terminó, no hay nada significativo que guardar.
        if ($timeline['phase'] === 'notstarted' || ($timeline['phase'] === 'ended' && time() > $timeline['end'] + 14 * DAYSECS)) {
            return 0;
        }
        // La lista de asignaturas sin evaluaciones de la dirección se renueva cada noche (también con la tarea nocturna).
        calculator::remember_noevals(
            (int) $course->id,
            !empty($result['meta']['noevals']) && !empty($result['students'])
                && in_array($timeline['phase'], ['initial', 'running'], true)
        );
        // Asignatura sin evaluaciones en Moodle: no se guarda (ni cuenta en el panorama de la dirección); si hoy ya se
        // había guardado, se quita.
        if (!empty($result['meta']['noevals'])) {
            $DB->delete_records('local_alertatemprana_snap', ['courseid' => $course->id, 'snapdate' => usergetmidnight(time())]);
            return 0;
        }
        $day = usergetmidnight(time());
        $previous = self::previous_levels((int) $course->id, $day);
        $existing = $DB->get_records(
            'local_alertatemprana_snap',
            ['courseid' => $course->id, 'snapdate' => $day],
            '',
            'userid, id'
        );
        $now = time();
        $newreds = [];
        // Lo desaprobado de cada estudiante (para el panorama de la dirección), con las reglas de Mi año.
        $failed = coursetotals::failed_summary(
            (int) $course->id,
            $result,
            array_keys($result['users']),
            (float) $cfg['passpercent']
        );
        foreach ($result['users'] as $uid => $r) {
            $points = [];
            foreach ($r['components'] as $key => $comp) {
                $points[$key] = $comp['points'];
            }
            $row = (object) [
                'courseid' => $course->id,
                'userid' => $uid,
                'snapdate' => $day,
                'score' => $r['score'],
                'level' => $r['level'],
                'components' => json_encode($points),
                'failedevals' => $failed[$uid]['failedevals'] ?? null,
                'totalfailing' => $failed[$uid]['totalfailing'] ?? null,
                'timecreated' => $now,
            ];
            if (isset($existing[$uid])) {
                $row->id = $existing[$uid]->id;
                $DB->update_record('local_alertatemprana_snap', $row);
            } else {
                $DB->insert_record('local_alertatemprana_snap', $row);
            }
            if ($previous && $r['level'] == calculator::LEVEL_HIGH && ($previous[$uid] ?? null) !== calculator::LEVEL_HIGH) {
                $newreds[$uid] = $r;
            }
        }
        // Se guarda en caché el cálculo recién hecho para que la pantalla no lo repita.
        $result['computed'] = $now;
        \cache::make('local_alertatemprana', 'results')->set(
            'course' . $course->id,
            ['hash' => $hash, 'data' => $result]
        );
        // Los avisos solo se envían con el curso en marcha (no en la fase inicial ni cuando ya terminó).
        // No se avisa de los estudiantes cuya alerta el profesor descartó.
        $newreds = array_diff_key($newreds, dismissals::active((int) $course->id));
        if ($alerts && $newreds && $timeline['phase'] === 'running') {
            self::notify($course, $cfg, $newreds, $result['students']);
            if (get_config('local_alertatemprana', 'guideriskalert')) {
                self::notify_guides($course, $cfg, $newreds, $result['students']);
            }
        }
        return count($result['users']);
    }

    /**
     * Niveles de la última instantánea anterior a la fecha dada.
     *
     * @param int $courseid
     * @param int $before
     * @return int[] userid => nivel
     */
    public static function previous_levels(int $courseid, int $before): array {
        global $DB;
        $date = $DB->get_field_select('local_alertatemprana_snap', 'MAX(snapdate)', 'courseid = :c AND snapdate < :d', ['c' =>
            $courseid, 'd' => $before]);
        if (!$date) {
            return [];
        }
        $levels = [];
        foreach (
            $DB->get_records(
                'local_alertatemprana_snap',
                ['courseid' => $courseid, 'snapdate' => $date],
                '',
                'userid, level'
            ) as $row
        ) {
            $levels[(int) $row->userid] = (int) $row->level;
        }
        return $levels;
    }

    /**
     * Evolución del número de estudiantes por nivel.
     *
     * @param int $courseid
     * @param int[]|null $userids Limitar a estos estudiantes.
     * @param int $limit Máximo de fechas (las más recientes).
     * @return array snapdate => [nivel => cantidad]
     */
    public static function series(int $courseid, ?array $userids = null, int $limit = 16): array {
        global $DB;
        $sql = "SELECT snapdate, level, COUNT(1) AS n
                  FROM {local_alertatemprana_snap}
                 WHERE courseid = :courseid AND snapdate >= :minstart";
        $params = ['courseid' => $courseid, 'minstart' => usergetmidnight(config::minstart($courseid))];
        if ($userids !== null) {
            if (!$userids) {
                return [];
            }
            [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'su');
            $sql .= " AND userid $insql";
            $params += $inparams;
        }
        $sql .= " GROUP BY snapdate, level ORDER BY snapdate";
        $series = [];
        foreach (helper::fetch($sql, $params) as $row) {
            $series[(int) $row->snapdate][(int) $row->level] = (int) $row->n;
        }
        return array_slice($series, -$limit, null, true);
    }

    /**
     * Elimina instantáneas más antiguas que el período de conservación.
     */
    public static function purge_old(): void {
        global $DB;
        $days = (int) (get_config('local_alertatemprana', 'retentiondays') ?: 400);
        $DB->delete_records_select('local_alertatemprana_snap', 'snapdate < :t', ['t' => time() - $days * DAYSECS]);
    }

    /**
     * Aviso diario opcional al profesor guía: estudiantes de su brigada que pasaron a riesgo alto en el curso. No se envía
     * a quien ya recibe el aviso como profesor de ese curso.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param array $newreds userid => resultado
     * @param \stdClass[] $students
     * @return int Mensajes enviados.
     */
    public static function notify_guides(\stdClass $course, array $cfg, array $newreds, array $students): int {
        $cohorts = guides::course_cohorts((int) $course->id, array_keys($newreds));
        $byguide = [];
        $users = [];
        foreach (guides::cohort_guide_users(array_values($cohorts)) as $cid => $guideusers) {
            foreach ($guideusers as $gid => $user) {
                $users[$gid] = $user;
                foreach ($cohorts as $uid => $ucid) {
                    if ($ucid === $cid) {
                        $byguide[$gid][$uid] = $newreds[$uid];
                    }
                }
            }
        }
        $context = \context_course::instance($course->id);
        $sent = 0;
        foreach ($byguide as $gid => $list) {
            $guide = $users[$gid];
            if (!empty($guide->suspended)) {
                continue;
            }
            if (!empty($cfg['notify_teachers']) && is_enrolled($context, $guide, 'local/alertatemprana:receivealerts', true)) {
                continue;
            }
            $lang = !empty($guide->lang) && get_string_manager()->translation_exists($guide->lang)
                ? $guide->lang : current_language();
            $previous = force_current_language($lang);
            $lines = [];
            foreach ($list as $uid => $r) {
                $factors = helper::factors($r, 1);
                $lines[] = '- ' . fullname($students[$uid]) . ' (' . $r['score'] . ')' . ($factors ? ': ' . $factors[0] : '');
            }
            $a = (object) ['n' => count($list), 'course' => format_string($course->fullname)];
            $subject = get_string('guiderisk_subject', 'local_alertatemprana', $a);
            $body = get_string('guiderisk_body', 'local_alertatemprana', $a) . "\n\n" . implode("\n", $lines);
            $linkname = get_string('pluginname', 'local_alertatemprana');
            force_current_language($previous);

            $message = new \core\message\message();
            $message->component = 'local_alertatemprana';
            $message->name = 'guiderisk';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $guide;
            $message->courseid = $course->id;
            $message->subject = $subject;
            $message->fullmessage = $body;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = text_to_html(s($body), false, false, true);
            $message->smallmessage = $subject;
            $message->notification = 1;
            $message->contexturl = (new \moodle_url('/local/alertatemprana/mybrigades.php'))->out(false);
            $message->contexturlname = $linkname;
            message_send($message);
            $sent++;
        }
        return $sent;
    }

    /**
     * Avisa a los profesores (resumen) y, si el curso lo permite, a cada estudiante que pasó a rojo.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param array $newreds userid => resultado
     * @param \stdClass[] $students
     */
    private static function notify(\stdClass $course, array $cfg, array $newreds, array $students): void {
        $context = \context_course::instance($course->id);
        if (!empty($cfg['notify_teachers'])) {
            $recipients = get_enrolled_users($context, 'local/alertatemprana:receivealerts', 0, 'u.*', null, 0, 0, true);
            foreach ($recipients as $teacher) {
                $lang = !empty($teacher->lang) && get_string_manager()->translation_exists($teacher->lang)
                    ? $teacher->lang : current_language();
                // Las frases de los factores se generan en el idioma de quien recibe el aviso.
                $previous = force_current_language($lang);
                $lines = [];
                foreach ($newreds as $uid => $r) {
                    $factors = helper::factors($r, 1);
                    $lines[] = '- ' . fullname($students[$uid]) . ' (' . $r['score'] . ')' . ($factors ? ': ' . $factors[0] : '');
                }
                $sm = get_string_manager();
                $a = (object) ['n' => count($newreds), 'course' => format_string($course->shortname)];
                $body = $sm->get_string('alert_body', 'local_alertatemprana', $a, $lang) . "\n\n" . implode("\n", $lines);
                $subject = $sm->get_string('alert_subject', 'local_alertatemprana', $a, $lang);
                $linkname = $sm->get_string('view_students', 'local_alertatemprana', null, $lang);
                force_current_language($previous);

                $message = new \core\message\message();
                $message->component = 'local_alertatemprana';
                $message->name = 'riskalert';
                $message->userfrom = \core_user::get_noreply_user();
                $message->userto = $teacher;
                $message->courseid = $course->id;
                $message->subject = $subject;
                $message->fullmessage = $body;
                $message->fullmessageformat = FORMAT_PLAIN;
                $message->fullmessagehtml = text_to_html(s($body), false, false, true);
                $message->smallmessage = $subject;
                $message->notification = 1;
                $message->contexturl = helper::url((int) $course->id, 'students', ['level' => calculator::LEVEL_HIGH])->out(false);
                $message->contexturlname = $linkname;
                message_send($message);
            }
        }
        if (!empty($cfg['notify_students'])) {
            $from = \core_user::get_noreply_user();
            foreach ($newreds as $uid => $r) {
                followups::send_student_message($course, $students[$uid], $from, followups::message_text(
                    $course,
                    $students[$uid],
                    $cfg
                ));
            }
        }
    }
}
