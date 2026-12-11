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
 * Seguimientos (intervenciones) a estudiantes en riesgo y mensajes de apoyo.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class followups {
    /** @var string[] Estados posibles, del primero al último del proceso. */
    public const STATUSES = ['pending', 'contacted', 'monitoring', 'resolved'];

    /**
     * Registra un seguimiento.
     *
     * @param int $courseid
     * @param int $userid Estudiante.
     * @param string $status
     * @param string $note
     * @param float|null $score Puntaje en ese momento.
     * @param int|null $level Nivel en ese momento.
     * @param bool $messagesent Si se envió mensaje al estudiante.
     * @param int $nextreview Fecha de la próxima revisión (0 = sin fecha).
     * @return int Id del registro.
     */
    public static function add(
        int $courseid,
        int $userid,
        string $status,
        string $note,
        ?float $score,
        ?int $level,
        bool $messagesent = false,
        int $nextreview = 0
    ): int {
        global $DB, $USER;
        cycle::recorded($courseid);
        if (!in_array($status, self::STATUSES, true)) {
            $status = 'pending';
        }
        // Un caso resuelto no necesita revisión.
        if ($status === 'resolved') {
            $nextreview = 0;
        }
        return $DB->insert_record('local_alertatemprana_fup', (object) [
            'nextreview' => max(0, $nextreview),
            'reviewnotified' => 0,
            'courseid' => $courseid,
            'userid' => $userid,
            'authorid' => $USER->id,
            'status' => $status,
            'note' => $note,
            'messagesent' => $messagesent ? 1 : 0,
            'score' => $score,
            'level' => $level,
            'timecreated' => time(),
        ]);
    }

    /**
     * Último seguimiento de cada estudiante.
     *
     * @param int $courseid
     * @return \stdClass[] userid => registro.
     */
    public static function latest(int $courseid): array {
        $sql = "SELECT f.*
                  FROM {local_alertatemprana_fup} f
                  JOIN (SELECT userid, MAX(id) AS maxid
                          FROM {local_alertatemprana_fup}
                         WHERE courseid = :c1
                      GROUP BY userid) m ON m.maxid = f.id
                 WHERE f.courseid = :c2";
        $map = [];
        foreach (helper::fetch($sql, ['c1' => $courseid, 'c2' => $courseid]) as $row) {
            $map[(int) $row->userid] = $row;
        }
        return $map;
    }

    /**
     * Revisiones programadas: el último seguimiento de cada estudiante que tiene próxima revisión.
     *
     * @param int $courseid
     * @param int $until Solo las que vencen hasta esta fecha (0 = todas).
     * @return \stdClass[] userid => registro (ordenadas por fecha de revisión).
     */
    public static function reviews(int $courseid, int $until = 0): array {
        $out = array_filter(self::latest($courseid), fn($r) => (int) $r->nextreview > 0 && ($until === 0 ||
            (int) $r->nextreview <= $until));
        uasort($out, fn($a, $b) => (int) $a->nextreview <=> (int) $b->nextreview);
        return $out;
    }

    /**
     * Historial de seguimientos (el más reciente primero).
     *
     * @param int $courseid
     * @param int $userid 0 = todos.
     * @param int[]|null $allowed Limitar a estos estudiantes.
     * @return \stdClass[]
     */
    public static function history(int $courseid, int $userid = 0, ?array $allowed = null): array {
        global $DB;
        $where = 'courseid = :c';
        $params = ['c' => $courseid];
        if ($userid) {
            $where .= ' AND userid = :u';
            $params['u'] = $userid;
        }
        $rows = $DB->get_records_select('local_alertatemprana_fup', $where, $params, 'timecreated DESC, id DESC');
        if ($allowed !== null) {
            $flip = array_flip($allowed);
            $rows = array_filter($rows, fn($r) => isset($flip[$r->userid]));
        }
        return $rows;
    }

    /**
     * Texto del mensaje de apoyo (plantilla del curso o la predeterminada), en el idioma del estudiante.
     *
     * @param \stdClass $course
     * @param \stdClass $student
     * @param array $cfg
     * @return string
     */
    public static function message_text(\stdClass $course, \stdClass $student, array $cfg): string {
        $lang = !empty($student->lang) ? $student->lang : current_language();
        $text = trim($cfg['studentmessage'] ?? '');
        if ($text === '') {
            $text = get_string_manager()->get_string('studentmessage_default', 'local_alertatemprana', null, $lang);
        }
        return strtr($text, [
            '{name}' => $student->firstname,
            '{course}' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
        ]);
    }

    /**
     * Envía un mensaje de apoyo a un estudiante.
     *
     * @param \stdClass $course
     * @param \stdClass $student
     * @param \stdClass $from Usuario que lo envía.
     * @param string $text
     * @return bool
     */
    public static function send_student_message(\stdClass $course, \stdClass $student, \stdClass $from, string $text): bool {
        $lang = !empty($student->lang) ? $student->lang : current_language();
        $message = new \core\message\message();
        $message->component = 'local_alertatemprana';
        $message->name = 'studentnote';
        $message->userfrom = $from;
        $message->userto = $student;
        $message->courseid = $course->id;
        $message->subject = get_string_manager()->get_string(
            'studentmessage_subject',
            'local_alertatemprana',
            format_string($course->shortname),
            $lang
        );
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($text), false, false, true);
        $message->smallmessage = shorten_text($text, 120);
        $message->notification = 1;
        $message->contexturl = (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
        $message->contexturlname = format_string($course->shortname);
        global $DB;
        $start = time();
        if (message_send($message)) {
            return true;
        }
        // Si un canal (p. ej. el correo) falla, Moodle devuelve false aunque la notificación sí se haya guardado.
        return $DB->record_exists_select(
            'notifications',
            'useridto = :u AND component = :c AND timecreated >= :t',
            ['u' => $student->id, 'c' => 'local_alertatemprana', 't' => $start]
        );
    }
}
