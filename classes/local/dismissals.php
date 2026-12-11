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
 * Alertas descartadas por el profesor: falsas alarmas y riesgos justificados (baja médica, rotación, etc.).
 *
 * El riesgo se sigue calculando y mostrando; descartar solo saca al estudiante de las listas de casos por atender
 * y de los avisos, y deja constancia del motivo (que además se usa en la validación).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dismissals {
    /** @var string[] Motivos posibles. */
    public const REASONS = ['falsealarm', 'medical', 'rotation', 'repeater', 'leave', 'other'];

    /** @var string Motivo que indica que la alerta estaba equivocada (los demás la justifican). */
    public const FALSEALARM = 'falsealarm';

    /**
     * Descarta la alerta de un estudiante (sustituye cualquier descarte vigente).
     *
     * @param int $courseid
     * @param int $userid
     * @param string $reason
     * @param string $note
     * @param int $until Vigente hasta esta fecha (0 = hasta que se reactive).
     * @param float|null $score Puntaje en ese momento.
     * @param int|null $level Nivel en ese momento.
     * @return int
     */
    public static function add(
        int $courseid,
        int $userid,
        string $reason,
        string $note,
        int $until,
        ?float $score,
        ?int $level
    ): int {
        global $DB, $USER;
        cycle::recorded($courseid);
        self::revoke_all($courseid, $userid);
        return (int) $DB->insert_record('local_alertatemprana_dis', (object) [
            'courseid' => $courseid,
            'userid' => $userid,
            'reason' => in_array($reason, self::REASONS, true) ? $reason : 'other',
            'note' => trim($note),
            'score' => $score,
            'level' => $level,
            'timeuntil' => max(0, $until),
            'active' => 1,
            'authorid' => (int) $USER->id,
            'revokedby' => 0,
            'timecreated' => time(),
            'timerevoked' => 0,
        ]);
    }

    /**
     * Reactiva la alerta (anula el descarte vigente).
     *
     * @param int $courseid
     * @param int $userid
     */
    public static function revoke_all(int $courseid, int $userid): void {
        global $DB, $USER;
        $DB->execute(
            'UPDATE {local_alertatemprana_dis} SET active = 0, revokedby = :by, timerevoked = :t
              WHERE courseid = :c AND userid = :u AND active = 1',
            ['by' => (int) $USER->id, 't' => time(), 'c' => $courseid, 'u' => $userid]
        );
    }

    /**
     * Descartes vigentes del curso (los vencidos dejan de contar solos).
     *
     * @param int $courseid
     * @return \stdClass[] userid => registro
     */
    public static function active(int $courseid): array {
        global $DB;
        $now = time();
        $map = [];
        $rows = $DB->get_records_select(
            'local_alertatemprana_dis',
            'courseid = :c AND active = 1 AND (timeuntil = 0 OR timeuntil >= :now)',
            ['c' => $courseid, 'now' => $now],
            'timecreated ASC'
        );
        foreach ($rows as $row) {
            $map[(int) $row->userid] = $row;
        }
        return $map;
    }

    /**
     * Historial de descartes de un estudiante (el más reciente primero).
     *
     * @param int $courseid
     * @param int $userid
     * @return \stdClass[]
     */
    public static function history(int $courseid, int $userid): array {
        global $DB;
        return $DB->get_records(
            'local_alertatemprana_dis',
            ['courseid' => $courseid, 'userid' => $userid],
            'timecreated DESC, id DESC'
        );
    }

    /**
     * Estudiantes con un riesgo justificado (motivo distinto de falsa alarma) vigente en algún momento del período.
     * Se usan para excluirlos de la validación: su resultado no depende de lo que la alerta mide.
     *
     * @param int $courseid
     * @param int $from
     * @param int $to
     * @return int[] userid => userid
     */
    public static function justified_between(int $courseid, int $from, int $to): array {
        global $DB;
        $sql = "SELECT id, userid FROM {local_alertatemprana_dis}
                 WHERE courseid = :c AND reason <> :fa AND timecreated <= :to
                       AND (timeuntil = 0 OR timeuntil >= :from1)
                       AND (active = 1 OR timerevoked >= :from2)";
        $out = [];
        foreach (
            helper::fetch($sql, ['c' => $courseid, 'fa' => self::FALSEALARM, 'to' => $to, 'from1' => $from, 'from2' =>
            $from]) as $row
        ) {
            $out[(int) $row->userid] = (int) $row->userid;
        }
        return $out;
    }

    /**
     * Estudiantes cuya alerta el profesor marcó como falsa alarma (en cualquier momento del ciclo).
     *
     * @param int $courseid
     * @return int[] userid => userid
     */
    public static function false_alarms(int $courseid): array {
        global $DB;
        $out = [];
        foreach (
            $DB->get_records(
                'local_alertatemprana_dis',
                ['courseid' => $courseid, 'reason' => self::FALSEALARM],
                '',
                'id, userid'
            ) as $row
        ) {
            $out[(int) $row->userid] = (int) $row->userid;
        }
        return $out;
    }

    /**
     * Nombre de un motivo.
     *
     * @param string $reason
     * @return string
     */
    public static function reason_name(string $reason): string {
        return get_string('dis_reason_' . (in_array($reason, self::REASONS, true) ? $reason : 'other'), 'local_alertatemprana');
    }

    /**
     * Opciones del selector de motivo.
     *
     * @return string[]
     */
    public static function reason_options(): array {
        $out = [];
        foreach (self::REASONS as $reason) {
            $out[$reason] = self::reason_name($reason);
        }
        return $out;
    }

    /**
     * Datos de un descarte vigente para las plantillas.
     *
     * @param \stdClass|null $rec
     * @return array
     */
    public static function badge(?\stdClass $rec): array {
        if (!$rec) {
            return ['dismissed' => false];
        }
        return [
            'dismissed' => true,
            'disreason' => self::reason_name($rec->reason),
            'disfalse' => $rec->reason === self::FALSEALARM,
            'disuntil' => $rec->timeuntil ? userdate((int) $rec->timeuntil, get_string('strftimedatefullshort', 'langconfig')) : '',
        ];
    }
}
