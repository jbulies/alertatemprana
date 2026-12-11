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
 * Avisos de los profesores al profesor guía y notas del guía sobre un estudiante.
 *
 * Avisos y notas forman la historia del estudiante para quien lo guía: los ven el guía actual (también el que llega
 * después), el jefe de año y quien ve todos los cursos. No los ven los demás profesores ni el estudiante.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guidenotes {
    /** @var string Tabla. */
    public const TABLE = 'local_alertatemprana_gnote';
    /** @var string Aviso de un profesor. */
    public const KIND_NOTICE = 'notice';
    /** @var string Nota del guía (o del jefe de año). */
    public const KIND_NOTE = 'note';
    /** @var int Largo máximo del texto. */
    public const MAXLENGTH = 2000;
    /** @var int Tiempo durante el que el autor puede corregir o borrar su nota. */
    public const EDITWINDOW = DAYSECS;

    /**
     * A quién llega un aviso sobre el estudiante: sus profesores guía vigentes o, si no tiene, el jefe de año.
     * Desde un curso, el de la brigada del estudiante en ese curso (la cohorte de la categoría del curso): un estudiante
     * que también está en una cohorte de otro año no hace llegar el aviso al guía de ese otro año.
     *
     * @param int $studentid
     * @param int $exclude Usuario que no debe recibirlo (quien avisa); 'self' indica si era el destinatario.
     * @param int $courseid Curso desde el que se avisa (0: todas las cohortes del estudiante).
     * @return array ['role' => guide|coordinator|'', 'users' => userid => user, 'self' => bool, 'nobrigade' => bool]
     */
    public static function recipients(int $studentid, int $exclude = 0, int $courseid = 0): array {
        global $DB;
        if ($courseid && brigades::uses_cohorts($courseid)) {
            $cohortids = array_values(guides::course_cohorts($courseid, [$studentid]));
        } else {
            $cohortids = $DB->get_fieldset_select('cohort_members', 'cohortid', 'userid = :u', ['u' => $studentid]);
        }
        if (!$cohortids) {
            return ['role' => '', 'users' => [], 'self' => false, 'nobrigade' => true];
        }
        $now = time();
        $live = "timestart <= :now1 AND (timeend = 0 OR timeend >= :now2)";
        [$in, $params] = $DB->get_in_or_equal($cohortids, SQL_PARAMS_NAMED, 'co');
        $params += ['now1' => $now, 'now2' => $now, 'role' => guides::ROLE_GUIDE];
        $ids = $DB->get_fieldset_select(guides::TABLE, 'userid', "role = :role AND cohortid $in AND $live", $params);
        $role = guides::ROLE_GUIDE;
        if (!$ids) {
            $catids = array_unique(array_filter(array_map(fn($c) => guides::cohort_category((int) $c), $cohortids)));
            if ($catids) {
                [$cin, $cparams] = $DB->get_in_or_equal(array_values($catids), SQL_PARAMS_NAMED, 'ca');
                $ids = $DB->get_fieldset_select(
                    guides::TABLE,
                    'userid',
                    "role = :role AND categoryid $cin AND $live",
                    $cparams + ['now1' => $now, 'now2' => $now, 'role' => guides::ROLE_COORDINATOR]
                );
            }
            $role = guides::ROLE_COORDINATOR;
        }
        $users = [];
        if ($ids) {
            [$uin, $uparams] = $DB->get_in_or_equal(array_unique($ids), SQL_PARAMS_NAMED, 'us');
            $users = $DB->get_records_select('user', "deleted = 0 AND suspended = 0 AND id $uin", $uparams);
        }
        $self = $exclude && isset($users[$exclude]);
        unset($users[$exclude]);
        return ['role' => $users ? $role : '', 'users' => $users, 'self' => $self, 'nobrigade' => false];
    }

    /**
     * Texto de los destinatarios: «Gustavo Pérez (profesor guía)».
     *
     * @param array $recipients De recipients().
     * @return string
     */
    public static function recipients_text(array $recipients): string {
        if (!$recipients['users']) {
            return '';
        }
        $role = \core_text::strtolower(get_string('guide_role_' . $recipients['role'], 'local_alertatemprana'));
        return implode(', ', array_map(fn($u) => fullname($u), $recipients['users'])) . ' (' . $role . ')';
    }

    /**
     * Envía un aviso desde un curso y lo guarda en la historia del estudiante.
     *
     * @param \stdClass $course
     * @param \stdClass $student
     * @param string $text
     * @return string Destinatarios (vacío si no hay a quién avisar).
     */
    public static function notify(\stdClass $course, \stdClass $student, string $text): string {
        global $DB, $USER;
        $recipients = self::recipients((int) $student->id, (int) $USER->id, (int) $course->id);
        if (!$recipients['users']) {
            return '';
        }
        $text = \core_text::substr(trim($text), 0, self::MAXLENGTH);
        $names = self::recipients_text($recipients);
        $id = $DB->insert_record(self::TABLE, (object) [
            'userid' => (int) $student->id,
            'authorid' => (int) $USER->id,
            'courseid' => (int) $course->id,
            'kind' => self::KIND_NOTICE,
            'message' => $text,
            'recipients' => \core_text::substr($names, 0, 255),
            'timecreated' => time(),
        ]);
        $url = new \moodle_url('/local/alertatemprana/global.php', ['userid' => $student->id]);
        foreach ($recipients['users'] as $to) {
            $lang = !empty($to->lang) && get_string_manager()->translation_exists($to->lang) ? $to->lang : current_language();
            $previous = force_current_language($lang);
            $a = (object) ['teacher' => fullname($USER), 'student' => fullname($student),
                'course' => format_string($course->fullname), 'brigade' => brigades::label((int) $course->id, (int) $student->id)];
            $subject = get_string('notice_subject', 'local_alertatemprana', $a);
            $body = get_string('notice_body', 'local_alertatemprana', $a) . "\n\n" . $text;
            $linkname = get_string('notice_link', 'local_alertatemprana');
            force_current_language($previous);

            $message = new \core\message\message();
            $message->component = 'local_alertatemprana';
            $message->name = 'guidenotice';
            $message->userfrom = $USER;
            $message->userto = $to;
            $message->courseid = (int) $course->id;
            $message->subject = $subject;
            $message->fullmessage = $body;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = text_to_html(s($body), false, false, true);
            $message->smallmessage = $subject;
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = $linkname;
            // El aviso ya está guardado en la historia: si falla el envío (por ejemplo, el correo), se advierte.
            try {
                message_send($message);
            } catch (\Throwable $e) {
                \core\notification::warning(get_string('notice_sendfailed', 'local_alertatemprana', fullname($to)));
            }
        }
        \local_alertatemprana\event\guide_note_created::create([
            'context' => \context_course::instance((int) $course->id),
            'objectid' => $id,
            'relateduserid' => (int) $student->id,
            'other' => ['kind' => self::KIND_NOTICE],
        ])->trigger();
        return $names;
    }

    /**
     * Puede ver los avisos y notas del estudiante: quien ve todos los cursos, o su guía o jefe de año (también en los
     * días de consulta tras terminar).
     *
     * @param int $studentid
     * @return bool
     */
    public static function can_view(int $studentid): bool {
        global $USER;
        return guides::can_view_all() || guides::can_view_student((int) $USER->id, $studentid);
    }

    /**
     * Puede escribir notas: su guía o jefe de año vigente, o quien tiene el permiso de escribirlas en cualquier
     * estudiante (gestor y administración). Ver todos los cursos no basta: la dirección las lee, pero las notas son el
     * registro de quien acompaña al estudiante.
     *
     * @param int $studentid
     * @return bool
     */
    public static function can_write(int $studentid): bool {
        global $USER;
        return has_capability('local/alertatemprana:writenotes', \context_system::instance())
            || guides::can_view_student((int) $USER->id, $studentid, false);
    }

    /**
     * Guarda una nota del guía.
     *
     * @param int $studentid
     * @param string $text
     * @return int
     */
    public static function add_note(int $studentid, string $text): int {
        global $DB, $USER;
        $id = (int) $DB->insert_record(self::TABLE, (object) [
            'userid' => $studentid,
            'authorid' => (int) $USER->id,
            'courseid' => 0,
            'kind' => self::KIND_NOTE,
            'message' => \core_text::substr(trim($text), 0, self::MAXLENGTH),
            'timecreated' => time(),
        ]);
        \local_alertatemprana\event\guide_note_created::create([
            'context' => \context_system::instance(),
            'objectid' => $id,
            'relateduserid' => $studentid,
            'other' => ['kind' => self::KIND_NOTE],
        ])->trigger();
        return $id;
    }

    /**
     * El usuario puede corregir o borrar la nota: es suya, es una nota (no un aviso, que ya se envió), no han pasado
     * 24 horas y sigue siendo guía o jefe de año del estudiante.
     *
     * @param \stdClass $note
     * @return bool
     */
    public static function can_edit(\stdClass $note): bool {
        global $USER;
        return $note->kind === self::KIND_NOTE && (int) $note->authorid === (int) $USER->id
            && time() - (int) $note->timecreated < self::EDITWINDOW && self::can_write((int) $note->userid);
    }

    /**
     * Nota que el usuario puede corregir o borrar (excepción si no puede).
     *
     * @param int $id
     * @return \stdClass
     */
    public static function editable(int $id): \stdClass {
        global $DB;
        $note = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        if (!self::can_edit($note)) {
            throw new \moodle_exception('gnote_noedit', 'local_alertatemprana');
        }
        return $note;
    }

    /**
     * Corrige una nota propia.
     *
     * @param int $id
     * @param string $text
     * @return void
     */
    public static function update_note(int $id, string $text): void {
        global $DB;
        $note = self::editable($id);
        $DB->update_record(self::TABLE, (object) ['id' => $note->id, 'timemodified' => time(),
            'message' => \core_text::substr(trim($text), 0, self::MAXLENGTH)]);
        \local_alertatemprana\event\guide_note_updated::create([
            'context' => \context_system::instance(),
            'objectid' => (int) $note->id,
            'relateduserid' => (int) $note->userid,
        ])->trigger();
    }

    /**
     * Borra una nota propia.
     *
     * @param int $id
     * @return int Estudiante de la nota.
     */
    public static function delete_note(int $id): int {
        global $DB;
        $note = self::editable($id);
        $DB->delete_records(self::TABLE, ['id' => $note->id]);
        \local_alertatemprana\event\guide_note_deleted::create([
            'context' => \context_system::instance(),
            'objectid' => (int) $note->id,
            'relateduserid' => (int) $note->userid,
        ])->trigger();
        return (int) $note->userid;
    }

    /**
     * Avisos y notas del estudiante, del más reciente al más antiguo, listos para mostrar.
     *
     * @param int $studentid
     * @return array[]
     */
    public static function timeline(int $studentid): array {
        global $DB;
        $records = $DB->get_records(self::TABLE, ['userid' => $studentid], 'timecreated DESC, id DESC');
        if (!$records) {
            return [];
        }
        $authors = $DB->get_records_list('user', 'id', array_unique(array_column($records, 'authorid')));
        $courseids = array_filter(array_unique(array_column($records, 'courseid')));
        $courses = $courseids ? $DB->get_records_list('course', 'id', $courseids, '', 'id, shortname') : [];
        $out = [];
        $fmt = get_string('strftimedatetimeshort', 'langconfig');
        foreach ($records as $r) {
            $notice = $r->kind === self::KIND_NOTICE;
            $canedit = self::can_edit($r);
            $out[] = [
                'id' => (int) $r->id,
                'canedit' => $canedit,
                'raw' => $r->message,
                'until' => $canedit ? userdate((int) $r->timecreated + self::EDITWINDOW, $fmt) : '',
                'edited' => (int) ($r->timemodified ?? 0) > 0 ? userdate((int) $r->timemodified, $fmt) : '',
                'notice' => $notice,
                'kind' => get_string('gnote_kind_' . $r->kind, 'local_alertatemprana'),
                'author' => isset($authors[$r->authorid]) ? fullname($authors[$r->authorid]) : '-',
                'course' => isset($courses[$r->courseid]) ? format_string($courses[$r->courseid]->shortname) : '',
                'date' => userdate((int) $r->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
                'text' => format_text((string) $r->message, FORMAT_PLAIN),
                'recipients' => (string) $r->recipients,
            ];
        }
        return $out;
    }

    /**
     * Avisos recibidos desde una fecha, por estudiante.
     *
     * @param int[] $studentids
     * @param int $since
     * @return int[] studentid => número de avisos
     */
    public static function recent_notices(array $studentids, int $since): array {
        global $DB;
        if (!$studentids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($studentids, SQL_PARAMS_NAMED, 'u');
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT userid, COUNT(1) FROM {" . self::TABLE . "}
              WHERE kind = :kind AND timecreated >= :since AND userid $in
           GROUP BY userid",
            $params + ['kind' => self::KIND_NOTICE, 'since' => $since]
        ));
    }

    /**
     * Último aviso enviado desde el curso sobre el estudiante (para la ficha del curso).
     *
     * @param int $courseid
     * @param int $studentid
     * @return \stdClass|null
     */
    public static function last_notice(int $courseid, int $studentid): ?\stdClass {
        global $DB;
        $records = $DB->get_records(
            self::TABLE,
            ['courseid' => $courseid, 'userid' => $studentid, 'kind' => self::KIND_NOTICE],
            'timecreated DESC, id DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }
}
