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
 * Historial del estudiante: una fila por estudiante, asignatura y ciclo con el cierre de esa asignatura (resultado,
 * evaluaciones desaprobadas, riesgo, seguimiento y expediente completo).
 *
 * Sobrevive al reinicio y al borrado del curso, y al borrado de las instantáneas: se guarda al terminar el curso (y se
 * actualiza unos días, por si la nota final llega tarde) y justo antes de reiniciarlo o borrarlo. Se conserva mientras
 * exista el usuario, o los años que diga el ajuste «Conservar historial».
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class history {
    /** @var string Tabla. */
    public const TABLE = 'local_alertatemprana_hist';

    /** @var int Días tras el fin del curso en que el cierre se sigue actualizando cada noche (notas finales tardías). */
    public const REFRESH_DAYS = 60;

    /**
     * Guarda (o actualiza) el cierre de la asignatura de todos sus estudiantes en el ciclo actual.
     *
     * @param \stdClass $course
     * @param bool $close Cierre definitivo (antes de reiniciar o borrar el curso): después ya no se actualiza.
     * @return int Estudiantes guardados.
     */
    public static function capture(\stdClass $course, bool $close = false): int {
        global $DB;
        $cid = (int) $course->id;
        $cfg = config::get($cid);
        if (!$cfg['enabled'] || (int) $course->startdate > time()) {
            return 0;
        }
        // El total del curso debe estar al día antes de guardarlo (los cursos terminados no los recalcula nadie).
        coursetotals::regrade_if_needed($cid);
        $data = calculator::get_course_result($course);
        $uids = array_map('intval', array_keys($data['users']));
        if (!$uids) {
            return 0;
        }
        $cyclestart = (int) $course->startdate;
        $existing = [];
        foreach ($DB->get_records(self::TABLE, ['courseid' => $cid, 'cyclestart' => $cyclestart], '', 'userid, id, closed') as $r) {
            $existing[(int) $r->userid] = $r;
        }
        $evals = self::evaluations($cid, $data, $uids);
        $totals = coursetotals::bulk($cid, $uids, (float) $cfg['passpercent']);
        // El riesgo más alto, solo hasta que terminó de verdad la actividad (las semanas sin clases no cuentan).
        $risk = self::risk_summary($cid, (int) ($data['meta']['timeline']['activityend'] ?? 0));
        $fups = $DB->get_records_sql_menu(
            "SELECT userid, COUNT(1) FROM {local_alertatemprana_fup} WHERE courseid = :c GROUP BY userid",
            ['c' => $cid]
        );
        $latest = casehistory::latest($cid);
        $exps = $DB->get_records('local_alertatemprana_exp', ['courseid' => $cid], '', 'userid, id, seq');
        $dismissed = dismissals::active($cid);
        $cohorts = guides::course_cohorts($cid, $uids);
        $cohortnames = $cohorts ? $DB->get_records_list('cohort', 'id', array_unique(array_values($cohorts)), '', 'id, name') : [];
        $guides = $cohorts ? guidereports::cohort_guides(array_unique(array_values($cohorts))) : [];
        $years = guides::cohort_categories();
        $yearname = sitestats::course_year((int) $course->category, $years);
        $period = expedientes::default_academic_year($course);
        $now = time();
        $end = (int) $course->enddate > (int) $course->startdate ? min((int) $course->enddate, $now) : $now;
        $count = 0;
        foreach ($uids as $uid) {
            $old = $existing[$uid] ?? null;
            if ($old && !empty($old->closed)) {
                continue;
            }
            $r = $data['users'][$uid];
            $ev = $evals[$uid] ?? ['total' => 0, 'failed' => 0];
            $total = $ev['total'] >= coursetotals::MIN_EVALS ? ($totals[$uid] ?? null) : null;
            $exp = $exps[$uid] ?? null;
            $doc = $exp && isset($data['students'][$uid]) ? expedientes::document($course, $data['students'][$uid], $cfg) : null;
            $cohortid = $cohorts[$uid] ?? 0;
            $brigade = isset($cohortnames[$cohortid]) ? format_string($cohortnames[$cohortid]->name) : '';
            $row = (object) [
                'userid' => $uid,
                'courseid' => $cid,
                'cyclestart' => $cyclestart,
                'cycleend' => $end,
                'shortname' => \core_text::substr(format_string($course->shortname), 0, 255),
                'fullname' => \core_text::substr(format_string($course->fullname), 0, 255),
                'courseidnumber' => \core_text::substr(trim((string) ($course->idnumber ?? '')), 0, 100),
                'yearname' => \core_text::substr($yearname, 0, 255),
                'period' => \core_text::substr($period, 0, 20),
                'brigade' => \core_text::substr($brigade, 0, 255),
                'guide' => \core_text::substr($guides[$cohortid] ?? '', 0, 255),
                'passed' => $total ? ($total['failing'] ? 0 : 1) : null,
                'totaltext' => $total ? \core_text::substr($total['text'], 0, 50) : null,
                'isfinal' => $total && $total['final'] ? 1 : 0,
                'evalstotal' => $ev['total'],
                'evalsfailed' => $ev['failed'],
                'levelfinal' => (int) $r['level'],
                'scorefinal' => $r['score'] !== null ? round((float) $r['score'], 2) : null,
                'levelmax' => max((int) $r['level'], (int) ($risk[$uid]->maxlevel ?? 0)),
                'highdays' => (int) ($risk[$uid]->highdays ?? 0),
                'followups' => (int) ($fups[$uid] ?? 0),
                'laststatus' => isset($latest[$uid]) ? (string) $latest[$uid]->status : null,
                'expcode' => $exp ? expedientes::code($cid, (int) $exp->seq) : null,
                'expdoc' => $doc ? json_encode($doc) : null,
                'measures' => $doc ? json_encode(self::measure_counts($doc['measures'])) : null,
                'dismissed' => isset($dismissed[$uid]) ? (string) $dismissed[$uid]->reason : null,
                'closed' => $close ? 1 : 0,
                'timemodified' => $now,
            ];
            if ($old) {
                $row->id = $old->id;
                $DB->update_record(self::TABLE, $row);
            } else {
                $row->timecreated = $now;
                $DB->insert_record(self::TABLE, $row);
            }
            $count++;
        }
        return $count;
    }

    /**
     * Evaluaciones calificadas y desaprobadas de cada estudiante, leídas del libro de calificaciones sin corte por fecha:
     * en un curso terminado el riesgo se calcula a su fecha de fin, pero una nota puesta después (el examen final calificado
     * días más tarde) también es parte del cierre. Las mismas evaluaciones y el mismo aprobado que el cálculo del riesgo, y
     * solo las que el estudiante ve. Dos consultas.
     *
     * @param int $courseid
     * @param array $data Resultado del calculador del curso.
     * @param int[] $userids
     * @return array[] userid => [total, failed]
     */
    private static function evaluations(int $courseid, array $data, array $userids): array {
        global $DB;
        $meta = $data['meta'];
        $pass = [];
        foreach ($meta['items'] as $iid => $item) {
            $pass[(int) $iid] = (float) $item['passpct'];
        }
        if (!empty($meta['quizzes'])) {
            $quizitems = $DB->get_records_menu(
                'grade_items',
                ['courseid' => $courseid, 'itemtype' => 'mod', 'itemmodule' => 'quiz'],
                '',
                'iteminstance, id'
            );
            foreach ($meta['quizzes'] as $qid => $qi) {
                if (isset($quizitems[$qid])) {
                    $pass[(int) $quizitems[$qid]] = (float) $qi['passpct'];
                }
            }
        }
        if (!$pass || !$userids) {
            return [];
        }
        $now = time();
        $hidden = fn($v) => (int) $v === 1 || (int) $v > $now;
        [$iin, $iparams] = $DB->get_in_or_equal(array_keys($pass), SQL_PARAMS_NAMED, 'hi');
        [$uin, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'hu');
        $sql = "SELECT gg.id, gg.userid, gg.itemid, gg.finalgrade, gg.hidden, gi.grademin, gi.grademax, gi.hidden AS itemhidden,
                       ci.hidden AS cathidden
                  FROM {grade_grades} gg
                  JOIN {grade_items} gi ON gi.id = gg.itemid
             LEFT JOIN {grade_items} ci ON ci.itemtype = 'category' AND ci.iteminstance = gi.categoryid
                 WHERE gg.itemid $iin AND gg.userid $uin AND gg.finalgrade IS NOT NULL";
        $out = [];
        foreach (helper::fetch($sql, $iparams + $uparams) as $g) {
            $range = (float) $g->grademax - (float) $g->grademin;
            if ($range <= 0 || $hidden($g->hidden) || $hidden($g->itemhidden) || $hidden($g->cathidden ?? 0)) {
                continue;
            }
            $pct = 100 * ((float) $g->finalgrade - (float) $g->grademin) / $range;
            $uid = (int) $g->userid;
            $out[$uid] = $out[$uid] ?? ['total' => 0, 'failed' => 0];
            $out[$uid]['total']++;
            $out[$uid]['failed'] += $pct < $pass[(int) $g->itemid] - 1e-6 ? 1 : 0;
        }
        return $out;
    }

    /**
     * Riesgo de cada estudiante en el ciclo, de las instantáneas del curso (al reiniciarse se borran, así que todas son
     * de este ciclo): nivel más alto y días en riesgo alto.
     *
     * @param int $courseid
     * @param int $until Fin real de la actividad (0 = todas las instantáneas).
     * @return \stdClass[] userid => (maxlevel, highdays)
     */
    private static function risk_summary(int $courseid, int $until = 0): array {
        global $DB;
        $high = (int) calculator::LEVEL_HIGH;
        return $DB->get_records_sql(
            "SELECT userid, MAX(level) AS maxlevel, SUM(CASE WHEN level = $high THEN 1 ELSE 0 END) AS highdays
               FROM {local_alertatemprana_snap}
              WHERE courseid = :c AND (:until = 0 OR snapdate <= :until2)
           GROUP BY userid",
            ['c' => $courseid, 'until' => $until, 'until2' => $until]
        );
    }

    /**
     * Medidas del plan por resultado.
     *
     * @param array[] $measures De expedientes::document().
     * @return int[] total, passed, failed, pending
     */
    private static function measure_counts(array $measures): array {
        $out = ['total' => count($measures), 'passed' => 0, 'failed' => 0, 'pending' => 0];
        foreach ($measures as $m) {
            $key = in_array($m['outcome'], ['passed', 'failed'], true) ? $m['outcome'] : 'pending';
            $out[$key]++;
        }
        return $out;
    }

    /**
     * Tarea nocturna: guarda el cierre de los cursos terminados (y lo actualiza los primeros días, por si la nota final
     * llega tarde); la primera vez, también el de los cursos que terminaron antes de instalar el historial.
     *
     * @param \stdClass $course
     * @return int Estudiantes guardados (0 si no tocaba).
     */
    public static function nightly(\stdClass $course): int {
        global $DB;
        $now = time();
        $end = (int) $course->enddate;
        if ($end <= (int) $course->startdate || $end > $now) {
            return 0;
        }
        $recent = $now <= $end + self::REFRESH_DAYS * DAYSECS;
        if (!$recent && $DB->record_exists(self::TABLE, ['courseid' => $course->id, 'cyclestart' => $course->startdate])) {
            return 0;
        }
        return self::capture($course);
    }

    /**
     * Historial de un estudiante, del más reciente al más antiguo.
     *
     * @param int $userid
     * @return \stdClass[]
     */
    public static function for_user(int $userid): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE, ['userid' => $userid], 'cycleend DESC, shortname ASC'));
    }

    /**
     * Antecedentes de varios estudiantes: asignaturas desaprobadas y expedientes en ciclos ya cerrados. Una consulta.
     *
     * @param int[] $userids
     * @param bool $grades Contar las asignaturas desaprobadas (si quien mira no ve notas, solo los expedientes).
     * @return array[] userid => [failed, exp]; solo los que tienen alguno.
     */
    public static function antecedents(array $userids, bool $grades = true): array {
        global $DB;
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $userids))), 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'hu');
            $rows = $DB->get_records_sql(
                "SELECT userid, SUM(CASE WHEN passed = 0 THEN 1 ELSE 0 END) AS failed,
                        SUM(CASE WHEN expcode IS NOT NULL THEN 1 ELSE 0 END) AS exp
                   FROM {" . self::TABLE . "}
                  WHERE userid $in
               GROUP BY userid",
                $params
            );
            foreach ($rows as $r) {
                $failed = $grades ? (int) $r->failed : 0;
                if ($failed > 0 || (int) $r->exp > 0) {
                    $out[(int) $r->userid] = ['failed' => $failed, 'exp' => (int) $r->exp];
                }
            }
        }
        return $out;
    }

    /**
     * Estudiantes que repiten la asignatura: la desaprobaron en un ciclo anterior. Es la misma asignatura si es el mismo
     * curso reutilizado, si tiene el mismo número ID (el código oficial que Moodle reserva para ello) o, sin número ID, si
     * tiene el mismo nombre completo en el mismo año (así no se confunden asignaturas homónimas de otras carreras). Lo ve el
     * profesor de la asignatura, aunque no vea el resto del historial. Una consulta.
     *
     * @param \stdClass $course
     * @param int[] $userids
     * @return string[] userid => «Repite la asignatura: desaprobada en 2025-2026»
     */
    public static function repeats(\stdClass $course, array $userids): array {
        global $DB;
        $userids = array_values(array_unique(array_map('intval', $userids)));
        if (!$userids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'ru');
        $params += ['cid' => (int) $course->id, 'start' => (int) $course->startdate,
            'fullname' => \core_text::substr(format_string($course->fullname), 0, 255),
            'yearname' => \core_text::substr(sitestats::course_year((int) $course->category, guides::cohort_categories()), 0, 255)];
        $same = ['courseid = :cid', '(fullname = :fullname AND yearname = :yearname)'];
        $idnumber = trim((string) ($course->idnumber ?? ''));
        if ($idnumber !== '') {
            $same[] = 'courseidnumber = :idnumber';
            $params['idnumber'] = \core_text::substr($idnumber, 0, 100);
        }
        $rows = $DB->get_records_select(
            self::TABLE,
            "userid $in AND passed = 0 AND cyclestart < :start AND (" . implode(' OR ', $same) . ")",
            $params,
            'cyclestart ASC',
            'id, userid, period'
        );
        $periods = [];
        foreach ($rows as $r) {
            $periods[(int) $r->userid][(string) $r->period] = true;
        }
        $out = [];
        foreach ($periods as $uid => $list) {
            $out[$uid] = get_string('hist_repeat_text', 'local_alertatemprana', implode(', ', array_keys($list)));
        }
        return $out;
    }

    /**
     * Texto de los antecedentes («2 asignaturas desaprobadas y 1 expediente en ciclos anteriores»).
     *
     * @param array $a De antecedents().
     * @return string
     */
    public static function antecedents_text(array $a): string {
        $parts = [];
        if ($a['failed']) {
            $key = $a['failed'] === 1 ? 'hist_ante_failed_one' : 'hist_ante_failed';
            $parts[] = get_string($key, 'local_alertatemprana', $a['failed']);
        }
        if ($a['exp']) {
            $parts[] = get_string($a['exp'] === 1 ? 'hist_ante_exp_one' : 'hist_ante_exp', 'local_alertatemprana', $a['exp']);
        }
        $list = implode(get_string('hist_and', 'local_alertatemprana'), $parts);
        return get_string('hist_ante_text', 'local_alertatemprana', $list);
    }

    /**
     * Borra el historial más antiguo que el ajuste «Conservar historial (años)» (0 = mientras exista el usuario).
     */
    public static function purge_old(): void {
        global $DB;
        $years = (int) get_config('local_alertatemprana', 'historyyears');
        if ($years > 0) {
            $DB->delete_records_select(self::TABLE, 'cycleend < :t', ['t' => time() - $years * 365 * DAYSECS]);
        }
    }

    /**
     * Expediente archivado de una fila del historial, listo para exportar (expediente_export::pdf/docx).
     *
     * @param int $id
     * @param int $userid Estudiante (la fila debe ser suya).
     * @return array|null
     */
    public static function archived_document(int $id, int $userid): ?array {
        global $DB;
        $json = $DB->get_field(self::TABLE, 'expdoc', ['id' => $id, 'userid' => $userid]);
        $doc = $json ? json_decode($json, true) : null;
        return is_array($doc) ? $doc : null;
    }
}
