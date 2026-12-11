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
 * Expediente de riesgo de cada estudiante: datos que el plugin no obtiene solo (asistencia, evaluaciones
 * presenciales, medidas y su valoración) y plan de medidas.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class expedientes {
    /** @var string[] Tipos de medida. */
    public const TYPES = ['consult', 'retest', 'extra', 'other'];

    /** @var string[] Resultado de una medida. */
    public const OUTCOMES = ['pending', 'passed', 'failed'];

    /** @var string[] Valoración de la evolución. */
    public const PROGRESS = ['', 'advance', 'same', 'setback'];

    /** @var string[] Campos numéricos de asistencia (horas) y de evaluación (cantidades). */
    public const HOURS = ['abs_total', 'abs_unjust', 'abs_conf', 'abs_taller', 'abs_practice', 'abs_seminar', 'abs_et'];

    /** @var string[] */
    public const COUNTS = ['eval_total', 'eval_fail', 'freq_total', 'freq_fail', 'part_total', 'part_fail'];

    /**
     * Expediente de un estudiante (null si todavía no existe).
     *
     * @param int $courseid
     * @param int $userid
     * @return \stdClass|null
     */
    public static function get(int $courseid, int $userid): ?\stdClass {
        global $DB;
        return $DB->get_record('local_alertatemprana_exp', ['courseid' => $courseid, 'userid' => $userid]) ?: null;
    }

    /**
     * Guarda (crea o actualiza) los datos generales del expediente.
     *
     * @param int $courseid
     * @param int $userid
     * @param array $values Campos de la tabla.
     * @return int Id del expediente.
     */
    public static function save(int $courseid, int $userid, array $values): int {
        global $DB, $USER;
        cycle::recorded($courseid);
        $now = time();
        $record = self::get($courseid, $userid);
        $row = [
            'number' => isset($values['number']) ? \core_text::substr(trim((string) $values['number']), 0, 20) : null,
            'datemade' => (int) ($values['datemade'] ?? 0) ?: ($record->datemade ?? $now),
            'notes' => isset($values['notes']) ? trim((string) $values['notes']) : null,
            'usermodified' => (int) $USER->id,
            'timemodified' => $now,
        ];
        foreach (self::HOURS as $field) {
            $row[$field] = self::number($values[$field] ?? null, true);
        }
        foreach (self::COUNTS as $field) {
            $row[$field] = self::number($values[$field] ?? null, false);
        }
        if ($record) {
            $row['id'] = $record->id;
            $DB->update_record('local_alertatemprana_exp', (object) $row);
            return (int) $record->id;
        }
        // La brigada y el profesor guía se guardan al abrir el expediente: el documento no cambia si después se
        // renombra la cohorte o se nombra otro guía.
        $row += ['courseid' => $courseid, 'userid' => $userid, 'seq' => self::next_seq($courseid), 'timecreated' => $now,
            'brigade' => \core_text::substr(brigades::label($courseid, $userid), 0, 255),
            'guide' => \core_text::substr(guides::guides_in_course($courseid, [$userid])[$userid] ?? '', 0, 255)];
        return (int) $DB->insert_record('local_alertatemprana_exp', (object) $row);
    }

    /**
     * Siguiente número consecutivo de expediente del curso. Nunca se reutiliza un número, aunque se borre su
     * expediente: el contador se guarda aparte y solo se reinicia al empezar una nueva edición del curso.
     *
     * @param int $courseid
     * @return int
     */
    public static function next_seq(int $courseid): int {
        global $DB;
        $stored = (int) get_config('local_alertatemprana', 'expseq_' . $courseid);
        $max = (int) $DB->get_field_sql('SELECT MAX(seq) FROM {local_alertatemprana_exp} WHERE courseid = ?', [$courseid]);
        $next = max($stored, $max) + 1;
        set_config('expseq_' . $courseid, $next, 'local_alertatemprana');
        return $next;
    }

    /**
     * Reinicia el contador de expedientes del curso (nueva edición o curso borrado).
     *
     * @param int $courseid
     */
    public static function reset_seq(int $courseid): void {
        unset_config('expseq_' . $courseid, 'local_alertatemprana');
    }

    /**
     * Código visible del expediente: id del curso, guion y consecutivo con tres cifras (por ejemplo, 245-007).
     *
     * @param int $courseid
     * @param int $seq
     * @return string Vacío si el expediente aún no tiene número.
     */
    public static function code(int $courseid, int $seq): string {
        return $seq > 0 ? $courseid . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT) : '';
    }

    /**
     * Valor numérico o null si está vacío.
     *
     * @param mixed $value
     * @param bool $decimal
     * @return float|int|null
     */
    private static function number($value, bool $decimal) {
        if ($value === null || $value === '' || !is_numeric(str_replace(',', '.', (string) $value))) {
            return null;
        }
        $number = max(0.0, (float) str_replace(',', '.', (string) $value));
        return $decimal ? round($number, 1) : (int) round($number);
    }

    /**
     * Medidas del plan de un estudiante, de la más antigua a la más reciente.
     *
     * @param int $courseid
     * @param int $userid
     * @return \stdClass[]
     */
    public static function measures(int $courseid, int $userid): array {
        global $DB;
        return $DB->get_records('local_alertatemprana_med', ['courseid' => $courseid, 'userid' => $userid], 'duedate ASC, id ASC');
    }

    /**
     * Una medida (verificando que pertenece al estudiante y al curso).
     *
     * @param int $id
     * @param int $courseid
     * @param int $userid
     * @return \stdClass|null
     */
    public static function measure(int $id, int $courseid, int $userid): ?\stdClass {
        global $DB;
        return $DB->get_record('local_alertatemprana_med', ['id' => $id, 'courseid' => $courseid, 'userid' => $userid]) ?: null;
    }

    /**
     * Guarda una medida (crea o actualiza).
     *
     * @param int $courseid
     * @param int $userid
     * @param array $values
     * @param int $id 0 para crear.
     * @return int
     */
    public static function save_measure(int $courseid, int $userid, array $values, int $id = 0): int {
        global $DB, $USER;
        cycle::recorded($courseid);
        $now = time();
        $row = (object) [
            'mtype' => in_array($values['mtype'] ?? '', self::TYPES, true) ? $values['mtype'] : 'other',
            'measure' => trim((string) ($values['measure'] ?? '')),
            'duedate' => (int) ($values['duedate'] ?? 0),
            'result' => \core_text::substr(trim((string) ($values['result'] ?? '')), 0, 100),
            'outcome' => in_array($values['outcome'] ?? '', self::OUTCOMES, true) ? $values['outcome'] : 'pending',
            'progress' => in_array((string) ($values['progress'] ?? ''), self::PROGRESS, true) ? (string) ($values['progress'] ??
                '') : '',
            'assessment' => trim((string) ($values['assessment'] ?? '')),
            'usermodified' => (int) $USER->id,
            'timemodified' => $now,
        ];
        // Se avisa del vencimiento una vez; si al guardar ya está vencida, quien la guarda ya lo sabe.
        $row->notified = ($row->duedate > 0 && $row->duedate < usergetmidnight($now)) ? 1 : 0;
        if ($id && self::measure($id, $courseid, $userid)) {
            $row->id = $id;
            $DB->update_record('local_alertatemprana_med', $row);
            return $id;
        }
        $row->courseid = $courseid;
        $row->userid = $userid;
        $row->timecreated = $now;
        return (int) $DB->insert_record('local_alertatemprana_med', $row);
    }

    /**
     * Elimina una medida.
     *
     * @param int $id
     * @param int $courseid
     * @param int $userid
     */
    public static function delete_measure(int $id, int $courseid, int $userid): void {
        global $DB;
        $DB->delete_records('local_alertatemprana_med', ['id' => $id, 'courseid' => $courseid, 'userid' => $userid]);
    }

    /**
     * Resumen de los expedientes del curso (para la lista).
     *
     * @param int $courseid
     * @return array userid => ['exp' => registro|null, 'measures' => n, 'pending' => n, 'last' => timestamp, 'retests' => n]
     */
    public static function overview(int $courseid): array {
        global $DB;
        $out = [];
        foreach ($DB->get_records('local_alertatemprana_exp', ['courseid' => $courseid]) as $exp) {
            $out[(int) $exp->userid] = ['exp' => $exp, 'measures' => 0, 'pending' => 0, 'last' => (int) $exp->timemodified,
                'retests' => 0];
        }
        foreach ($DB->get_records('local_alertatemprana_med', ['courseid' => $courseid]) as $m) {
            $uid = (int) $m->userid;
            $out[$uid] = $out[$uid] ?? ['exp' => null, 'measures' => 0, 'pending' => 0, 'last' => 0, 'retests' => 0];
            $out[$uid]['measures']++;
            if ($m->outcome === 'pending') {
                $out[$uid]['pending']++;
            }
            if ($m->mtype === 'retest') {
                $out[$uid]['retests']++;
            }
            $out[$uid]['last'] = max($out[$uid]['last'], (int) $m->timemodified);
        }
        return $out;
    }

    /**
     * Datos de evaluación sugeridos con el libro de calificaciones: total de evaluaciones del estudiante, de ellas con 2,
     * y el mismo desglose en frecuentes y parciales (según los ítems marcados como parciales en la configuración).
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param int $userid
     * @return array
     */
    public static function suggest(\stdClass $course, array $cfg, int $userid): array {
        global $DB;
        $cid = (int) $course->id;
        $out = array_fill_keys(self::COUNTS, 0);
        $excluded = array_map('intval', $cfg['excludedgi']);
        $partial = array_map('intval', $cfg['partialgi']);
        $items = [];
        foreach (validation::outcome_items($cid) as $item) {
            if (in_array($item->itemtype, ['manual', 'mod'], true) && !in_array((int) $item->id, $excluded, true)) {
                $items[(int) $item->id] = $item;
            }
        }
        if (!$items) {
            return $out;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($items), SQL_PARAMS_NAMED, 'ex');
        $sql = "SELECT id, itemid, finalgrade FROM {grade_grades}
                 WHERE itemid $insql AND userid = :u AND finalgrade IS NOT NULL AND excluded = 0 AND timemodified >= :since";
        foreach (helper::fetch($sql, $params + ['u' => $userid, 'since' => config::minstart($cid)]) as $g) {
            $item = $items[(int) $g->itemid];
            $range = (float) $item->grademax - (float) $item->grademin;
            $pct = 100 * ((float) $g->finalgrade - (float) $item->grademin) / $range;
            $passpct = (float) $item->gradepass > 0
                ? 100 * ((float) $item->gradepass - (float) $item->grademin) / $range
                : (float) $cfg['passpercent'];
            $failed = $pct < $passpct - 1e-6;
            $kind = in_array((int) $item->id, $partial, true) ? 'part' : 'freq';
            $out['eval_total']++;
            $out[$kind . '_total']++;
            if ($failed) {
                $out['eval_fail']++;
                $out[$kind . '_fail']++;
            }
        }
        return $out;
    }

    /**
     * Año académico por defecto a partir de la fecha de inicio del curso (p. ej. 2026-2027).
     *
     * @param \stdClass $course
     * @return string
     */
    public static function default_academic_year(\stdClass $course): string {
        $start = (int) $course->startdate ?: time();
        $year = (int) userdate($start, '%Y', 99, false);
        $month = (int) userdate($start, '%m', 99, false);
        return $month >= 8 ? $year . '-' . ($year + 1) : ($year - 1) . '-' . $year;
    }

    /**
     * Datos completos del expediente listos para mostrar y exportar.
     *
     * @param \stdClass $course
     * @param \stdClass $student
     * @param array $cfg
     * @return array
     */
    public static function document(\stdClass $course, \stdClass $student, array $cfg): array {
        $cid = (int) $course->id;
        $uid = (int) $student->id;
        $exp = self::get($cid, $uid);
        $groups = helper::user_groups($cid)[$uid] ?? [];
        $hours = (float) $cfg['exp_hours'];
        $num = fn($v) => $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
        $measures = [];
        foreach (self::measures($cid, $uid) as $m) {
            $measures[] = [
                'id' => (int) $m->id,
                'type' => get_string('mtype_' . $m->mtype, 'local_alertatemprana'),
                'typecode' => $m->mtype,
                'measure' => $m->measure,
                'duedate' => (int) $m->duedate,
                'duedatetext' => $m->duedate ? userdate($m->duedate, get_string('strftimedateshort', 'langconfig')) : '',
                'result' => (string) $m->result,
                'outcome' => $m->outcome,
                'outcometext' => $m->outcome === 'pending' ? '' : get_string('moutcome_' . $m->outcome, 'local_alertatemprana'),
                'progress' => (string) $m->progress,
                'progresstext' => (string) $m->progress === '' ? '' : get_string(
                    'mprogress_' . $m->progress,
                    'local_alertatemprana'
                ),
                'assessment' => (string) $m->assessment,
            ];
        }
        return [
            'faculty' => get_config('local_alertatemprana', 'facultyname') ?: get_string(
                'exp_faculty_default',
                'local_alertatemprana'
            ),
            'colectivo' => $cfg['exp_colectivo'] !== '' ? $cfg['exp_colectivo'] : format_string($course->fullname),
            'curso' => $cfg['exp_curso'] !== '' ? $cfg['exp_curso'] : self::default_academic_year($course),
            'student' => fullname($student),
            'brigade' => $exp && (string) $exp->brigade !== '' ? (string) $exp->brigade : implode(', ', $groups),
            'guide' => $exp && (string) ($exp->guide ?? '') !== '' ? (string) $exp->guide
                : (guides::guides_in_course($cid, [$uid])[$uid] ?? ''),
            'number' => $exp ? (string) $exp->number : '',
            'seq' => $exp ? self::code((int) $course->id, (int) $exp->seq) : '',
            'datemade' => $exp ? (int) $exp->datemade : 0,
            'datemadetext' => $exp && $exp->datemade ? userdate($exp->datemade, get_string('strftimedaydate', 'langconfig')) : '',
            'hours_total' => $hours > 0 ? $num($hours) : '',
            'hours_20' => $hours > 0 ? $num($hours * 0.2) : '',
            'abs_total' => $exp ? $num($exp->abs_total) : '',
            'abs_unjust' => $exp ? $num($exp->abs_unjust) : '',
            'fod' => [
                'conf' => $exp ? $num($exp->abs_conf) : '',
                'taller' => $exp ? $num($exp->abs_taller) : '',
                'practice' => $exp ? $num($exp->abs_practice) : '',
                'seminar' => $exp ? $num($exp->abs_seminar) : '',
                'et' => $exp ? $num($exp->abs_et) : '',
            ],
            'over20' => $exp && $hours > 0 && $exp->abs_total !== null && (float) $exp->abs_total > $hours * 0.2,
            'eval_total' => $exp ? (string) ($exp->eval_total ?? '') : '',
            'eval_fail' => $exp ? (string) ($exp->eval_fail ?? '') : '',
            'freq_total' => $exp ? (string) ($exp->freq_total ?? '') : '',
            'freq_fail' => $exp ? (string) ($exp->freq_fail ?? '') : '',
            'part_total' => $exp ? (string) ($exp->part_total ?? '') : '',
            'part_fail' => $exp ? (string) ($exp->part_fail ?? '') : '',
            'notes' => $exp ? (string) $exp->notes : '',
            'measures' => $measures,
            'exists' => (bool) $exp,
            'updated' => $exp ? (int) $exp->timemodified : 0,
        ];
    }
}
