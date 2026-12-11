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
 * Notas por pregunta de un examen y datos para su análisis por pregunta.
 *
 * Moodle solo guarda la nota final de un elemento de calificación manual (o de una tarea): las notas de cada pregunta
 * las introduce el profesor aquí. En un cuestionario se leen de las respuestas que guarda Moodle.
 *
 * Dos escalas:
 * - «grades»: cada pregunta se califica con 2, 3, 4 o 5 (Instrucción No. 3 del MINSAP) y la nota del examen sale de la
 *   tabla de decisiones, no de la suma.
 * - «points»: cada pregunta se puntúa de 0 a su máximo.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qexam {
    /** @var string Calificación 2 a 5 por pregunta. */
    public const GRADES = 'grades';

    /** @var string Puntos de 0 al máximo por pregunta. */
    public const POINTS = 'points';

    /** @var int Mínimo de preguntas. */
    public const MINQ = 2;

    /** @var int Máximo de preguntas. */
    public const MAXQ = 20;

    /** @var int[] Números de preguntas habituales (botones rápidos). */
    public const QUICK = [3, 5, 7, 10];

    /**
     * Si el usuario puede introducir notas por pregunta: el mismo permiso que editar el libro de calificaciones.
     *
     * @param \context $context Contexto del curso.
     * @return bool
     */
    public static function can_edit(\context $context): bool {
        return has_capability('moodle/grade:edit', $context);
    }

    /**
     * Examen de un elemento de calificación, con sus preguntas (qnum => registro).
     *
     * @param int $itemid
     * @return \stdClass|null
     */
    public static function get(int $itemid): ?\stdClass {
        global $DB;
        $exam = $DB->get_record('local_alertatemprana_qexam', ['itemid' => $itemid]);
        if (!$exam) {
            return null;
        }
        $exam->questions = [];
        foreach ($DB->get_records('local_alertatemprana_qquest', ['examid' => $exam->id], 'qnum') as $q) {
            if ((int) $q->qnum <= (int) $exam->numq) {
                $exam->questions[(int) $q->qnum] = $q;
            }
        }
        return $exam;
    }

    /**
     * Crea o cambia la configuración del examen. Si se reducen las preguntas, se borran las notas de las que sobran.
     *
     * @param int $courseid
     * @param int $itemid
     * @param string $scale self::GRADES o self::POINTS.
     * @param int $numq
     * @param float[] $maxes qnum => máximo (solo en la escala de puntos).
     * @param string[] $names qnum => nombre opcional.
     * @return \stdClass El examen.
     */
    public static function configure(int $courseid, int $itemid, string $scale, int $numq, array $maxes, array $names): \stdClass {
        global $DB, $USER;
        if (!in_array($scale, [self::GRADES, self::POINTS], true) || $numq < self::MINQ || $numq > self::MAXQ) {
            throw new \invalid_parameter_exception('scale/numq');
        }
        $now = time();
        $transaction = $DB->start_delegated_transaction();
        $exam = $DB->get_record('local_alertatemprana_qexam', ['itemid' => $itemid]);
        if ($exam && (int) $exam->courseid !== $courseid) {
            throw new \invalid_parameter_exception('itemid');
        }
        if (!$exam) {
            $exam = (object) ['courseid' => $courseid, 'itemid' => $itemid, 'timecreated' => $now];
            $exam->id = $DB->insert_record('local_alertatemprana_qexam', (object) ((array) $exam + ['scale' => $scale,
                'numq' => $numq, 'usermodified' => $USER->id, 'timemodified' => $now]));
        }
        $exam->scale = $scale;
        $exam->numq = $numq;
        $exam->usermodified = $USER->id;
        $exam->timemodified = $now;
        $DB->update_record('local_alertatemprana_qexam', $exam);
        $existing = $DB->get_records('local_alertatemprana_qquest', ['examid' => $exam->id], '', 'qnum, id');
        for ($q = 1; $q <= $numq; $q++) {
            $max = $scale === self::GRADES ? 5.0 : (float) ($maxes[$q] ?? 0);
            if ($max <= 0 || $max > 1000) {
                throw new \invalid_parameter_exception('maxscore');
            }
            $name = \core_text::substr(trim(clean_param($names[$q] ?? '', PARAM_TEXT)), 0, 255);
            $record = ['examid' => $exam->id, 'qnum' => $q, 'maxscore' => round($max, 2), 'name' => $name];
            if (isset($existing[$q])) {
                $DB->update_record('local_alertatemprana_qquest', (object) (['id' => $existing[$q]->id] + $record));
            } else {
                $DB->insert_record('local_alertatemprana_qquest', (object) $record);
            }
        }
        // Preguntas que sobran y notas fuera de la nueva escala.
        $DB->delete_records_select('local_alertatemprana_qquest', 'examid = :e AND qnum > :n', ['e' => $exam->id, 'n' => $numq]);
        $DB->delete_records_select('local_alertatemprana_qscore', 'examid = :e AND qnum > :n', ['e' => $exam->id, 'n' => $numq]);
        $saved = self::get($itemid);
        foreach ($saved->questions as $q => $question) {
            [$lo, $hi] = self::range($saved, $q);
            $DB->delete_records_select(
                'local_alertatemprana_qscore',
                'examid = :e AND qnum = :q AND (score < :lo OR score > :hi)',
                ['e' => $exam->id, 'q' => $q, 'lo' => $lo, 'hi' => $hi]
            );
        }
        $transaction->allow_commit();
        return $saved;
    }

    /**
     * Notas mínima y máxima de una pregunta.
     *
     * @param \stdClass $exam
     * @param int $qnum
     * @return float[] [mínimo, máximo]
     */
    public static function range(\stdClass $exam, int $qnum): array {
        if ($exam->scale === self::GRADES) {
            return [2.0, 5.0];
        }
        return [0.0, (float) $exam->questions[$qnum]->maxscore];
    }

    /**
     * Interpreta lo que el profesor escribió en una casilla (acepta coma o punto decimal).
     *
     * @param \stdClass $exam
     * @param int $qnum
     * @param string $raw
     * @return array [ok, valor (null = borrar), clave del error]
     */
    public static function parse_value(\stdClass $exam, int $qnum, string $raw): array {
        if (!isset($exam->questions[$qnum])) {
            return [false, null, 'qs_err_question'];
        }
        $raw = str_replace(',', '.', trim($raw));
        if ($raw === '') {
            return [true, null, ''];
        }
        if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $raw)) {
            return [false, null, 'qs_err_number'];
        }
        $value = (float) $raw;
        [$lo, $hi] = self::range($exam, $qnum);
        if ($exam->scale === self::GRADES && abs($value - round($value)) > 1e-9) {
            return [false, null, 'qs_err_grade'];
        }
        if ($value < $lo || $value > $hi) {
            return [false, null, $exam->scale === self::GRADES ? 'qs_err_grade' : 'qs_err_range'];
        }
        return [true, $value, ''];
    }

    /**
     * Guarda notas (las que cambian). Una casilla vacía borra la nota.
     *
     * @param \stdClass $exam
     * @param array[] $changes Lista de [userid, qnum, value (texto)].
     * @param bool[] $allowed userid => true de los estudiantes que el usuario puede calificar.
     * @return array [saved (número), errors (lista de [userid, qnum, message])]
     */
    public static function save_scores(\stdClass $exam, array $changes, array $allowed): array {
        global $DB, $USER;
        $saved = 0;
        $errors = [];
        $now = time();
        $byuser = [];
        foreach ($changes as $c) {
            $byuser[(int) $c['userid']][(int) $c['qnum']] = (string) $c['value'];
        }
        if (!$byuser) {
            return [0, []];
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($byuser), SQL_PARAMS_NAMED, 'su');
        $current = [];
        foreach (
            $DB->get_recordset_select(
                'local_alertatemprana_qscore',
                "examid = :e AND userid $in",
                $params + ['e' => $exam->id],
                '',
                'id, userid, qnum, score'
            ) as $r
        ) {
            $current[(int) $r->userid][(int) $r->qnum] = $r;
        }
        $transaction = $DB->start_delegated_transaction();
        foreach ($byuser as $uid => $values) {
            foreach ($values as $qnum => $raw) {
                if (empty($allowed[$uid])) {
                    $errors[] = ['userid' => $uid, 'qnum' => $qnum,
                        'message' => get_string('qs_err_student', 'local_alertatemprana')];
                    continue;
                }
                [$ok, $value, $error] = self::parse_value($exam, $qnum, $raw);
                if (!$ok) {
                    $errors[] = ['userid' => $uid, 'qnum' => $qnum, 'message' => get_string($error, 'local_alertatemprana')];
                    continue;
                }
                $old = $current[$uid][$qnum] ?? null;
                if ($value === null) {
                    if ($old) {
                        $DB->delete_records('local_alertatemprana_qscore', ['id' => $old->id]);
                    }
                } else if (!$old) {
                    $DB->insert_record('local_alertatemprana_qscore', (object) ['examid' => $exam->id, 'userid' => $uid,
                        'qnum' => $qnum, 'score' => $value, 'usermodified' => $USER->id, 'timemodified' => $now]);
                } else if (abs((float) $old->score - $value) > 1e-9) {
                    $DB->update_record('local_alertatemprana_qscore', (object) ['id' => $old->id, 'score' => $value,
                        'usermodified' => $USER->id, 'timemodified' => $now]);
                }
                $saved++;
            }
        }
        $transaction->allow_commit();
        return [$saved, $errors];
    }

    /**
     * Notas guardadas.
     *
     * @param int $examid
     * @return array userid => [qnum => nota]
     */
    public static function scores(int $examid): array {
        global $DB;
        $out = [];
        foreach (
            $DB->get_recordset('local_alertatemprana_qscore', ['examid' => $examid], '', 'id, userid, qnum, score') as $r
        ) {
            $out[(int) $r->userid][(int) $r->qnum] = (float) $r->score;
        }
        return $out;
    }

    /**
     * Última nota introducida o corregida: cuándo y quién.
     *
     * @param int $examid
     * @return array|null [time, by]
     */
    public static function last_change(int $examid): ?array {
        global $DB;
        $rows = $DB->get_records(
            'local_alertatemprana_qscore',
            ['examid' => $examid],
            'timemodified DESC, id DESC',
            'id, usermodified, timemodified',
            0,
            1
        );
        $row = reset($rows);
        if (!$row) {
            return null;
        }
        $user = \core_user::get_user((int) $row->usermodified);
        return ['time' => (int) $row->timemodified, 'by' => $user ? fullname($user) : ''];
    }

    /**
     * Borra los exámenes de un curso (al borrar el curso).
     *
     * @param int $courseid
     */
    public static function delete_course(int $courseid): void {
        global $DB;
        $ids = $DB->get_fieldset_select('local_alertatemprana_qexam', 'id', 'courseid = ?', [$courseid]);
        self::delete_exams($ids);
    }

    /**
     * Borra las notas por pregunta de un curso y conserva la configuración de sus exámenes (ciclo nuevo: el mismo
     * examen puede volver a usarse con los estudiantes nuevos).
     *
     * @param int $courseid
     */
    public static function purge_scores(int $courseid): void {
        global $DB;
        $ids = $DB->get_fieldset_select('local_alertatemprana_qexam', 'id', 'courseid = ?', [$courseid]);
        if ($ids) {
            [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'qe');
            $DB->delete_records_select('local_alertatemprana_qscore', "examid $in", $params);
        }
    }

    /**
     * Borra las notas de un usuario (al borrarlo) y desvincula las que él introdujo.
     *
     * @param int $userid
     */
    public static function delete_user(int $userid): void {
        global $DB;
        $DB->delete_records('local_alertatemprana_qscore', ['userid' => $userid]);
        $DB->set_field('local_alertatemprana_qscore', 'usermodified', 0, ['usermodified' => $userid]);
        $DB->set_field('local_alertatemprana_qexam', 'usermodified', 0, ['usermodified' => $userid]);
    }

    /**
     * Borra el examen de un elemento de calificación (al borrar el elemento).
     *
     * @param int $itemid
     */
    public static function delete_item(int $itemid): void {
        global $DB;
        self::delete_exams($DB->get_fieldset_select('local_alertatemprana_qexam', 'id', 'itemid = ?', [$itemid]));
    }

    /**
     * Borra exámenes con sus preguntas y notas.
     *
     * @param int[] $ids
     */
    private static function delete_exams(array $ids): void {
        global $DB;
        if (!$ids) {
            return;
        }
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'qe');
        $DB->delete_records_select('local_alertatemprana_qscore', "examid $in", $params);
        $DB->delete_records_select('local_alertatemprana_qquest', "examid $in", $params);
        $DB->delete_records_select('local_alertatemprana_qexam', "id $in", $params);
    }

    /**
     * Datos de un ítem para el análisis por pregunta: de las notas introducidas o de las respuestas del cuestionario.
     *
     * @param \stdClass $item Elemento de calificación (de itemanalysis::items()).
     * @param int[] $userids Estudiantes que se analizan.
     * @param int $since No cuenta nada anterior (inicio del curso).
     * @param float $passpct Porcentaje de aprobado del ítem (para la escala de puntos).
     * @return array|null Null si el ítem no tiene preguntas (ni es un cuestionario ni se configuró). Si no:
     *     source (quiz o manual), scale, exam, numq, min, max, pass, names (qnum => texto), rows (completos),
     *     partial (userid => preguntas con nota, de los incompletos), random (qnum => true), method.
     */
    public static function data(\stdClass $item, array $userids, int $since, float $passpct): ?array {
        if ($item->itemmodule === 'quiz') {
            return self::quiz_data((int) $item->iteminstance, $userids, $since, $passpct);
        }
        $exam = self::get((int) $item->id);
        if (!$exam || !$exam->questions) {
            return null;
        }
        $min = $max = $pass = $names = [];
        foreach ($exam->questions as $q => $question) {
            [$min[$q], $max[$q]] = self::range($exam, $q);
            $pass[$q] = $exam->scale === self::GRADES ? 3.0 : $min[$q] + $passpct / 100 * ($max[$q] - $min[$q]);
            $names[$q] = (string) $question->name;
        }
        $allowed = array_flip($userids);
        $rows = [];
        $partial = [];
        foreach (self::scores((int) $exam->id) as $uid => $scores) {
            if (!isset($allowed[$uid])) {
                continue;
            }
            $scores = array_intersect_key($scores, $max);
            if (count($scores) === count($max)) {
                ksort($scores);
                $rows[$uid] = $scores;
            } else if ($scores) {
                $partial[$uid] = count($scores);
            }
        }
        $labels = [];
        foreach (array_keys($max) as $q) {
            $labels[$q] = get_string('qa_q', 'local_alertatemprana', $q);
        }
        return ['source' => 'manual', 'scale' => $exam->scale, 'exam' => $exam, 'numq' => count($max), 'min' => $min,
            'max' => $max, 'pass' => $pass, 'names' => $names, 'qnames' => [], 'labels' => $labels, 'rows' => $rows,
            'partial' => $partial, 'random' => [], 'method' => '', 'bank' => false];
    }

    /**
     * Notas por pregunta de un cuestionario: un intento por estudiante, el que cuenta según el método de calificación
     * (el mejor, el primero o el último; con «promedio», el último).
     *
     * @param int $quizid
     * @param int[] $userids
     * @param int $since
     * @param float $passpct
     * @return array|null
     */
    private static function quiz_data(int $quizid, array $userids, int $since, float $passpct): ?array {
        global $DB;
        $quiz = $DB->get_record('quiz', ['id' => $quizid], 'id, grademethod');
        $slots = $DB->get_records_menu('quiz_slots', ['quizid' => $quizid], 'slot', 'slot, maxmark');
        if (!$quiz || count($slots) < 1) {
            return null;
        }
        $min = $max = $pass = $names = [];
        foreach ($slots as $slot => $maxmark) {
            if ((float) $maxmark <= 0) {
                continue; // Las preguntas sin puntuación (descripciones) no cuentan.
            }
            $min[(int) $slot] = 0.0;
            $max[(int) $slot] = (float) $maxmark;
            $pass[(int) $slot] = $passpct / 100 * (float) $maxmark;
        }
        if (!$max) {
            return null;
        }
        $base = ['source' => 'quiz', 'scale' => self::POINTS, 'exam' => null, 'numq' => count($max), 'min' => $min,
            'max' => $max, 'pass' => $pass, 'rows' => [], 'partial' => [], 'random' => [], 'method' => (int) $quiz->grademethod,
            'bank' => false, 'labels' => [], 'qnames' => [], 'names' => []];
        if (!$userids) {
            return $base;
        }
        // Intento que cuenta de cada estudiante.
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'qu');
        $attempts = helper::fetch(
            "SELECT id, userid, attempt, sumgrades, uniqueid
               FROM {quiz_attempts}
              WHERE quiz = :quiz AND userid $in AND state = :state AND preview = 0 AND timefinish >= :since",
            $params + ['quiz' => $quizid, 'state' => 'finished', 'since' => $since]
        );
        $chosen = [];
        foreach ($attempts as $a) {
            $uid = (int) $a->userid;
            $cur = $chosen[$uid] ?? null;
            $better = match ((int) $quiz->grademethod) {
                1 => !$cur || (float) $a->sumgrades > (float) $cur->sumgrades,
                3 => !$cur || (int) $a->attempt < (int) $cur->attempt,
                default => !$cur || (int) $a->attempt > (int) $cur->attempt,
            };
            if ($better) {
                $chosen[$uid] = $a;
            }
        }
        // Respuesta de cada estudiante en cada posición: pregunta que le tocó y nota.
        $got = [];
        $summary = [];
        if ($chosen) {
            $byusage = [];
            foreach ($chosen as $uid => $a) {
                $byusage[(int) $a->uniqueid] = $uid;
            }
            foreach (array_chunk(array_keys($byusage), 1000) as $chunk) {
                [$uin, $uparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'qa');
                $sql = "SELECT qa.id, qa.questionusageid, qa.slot, qa.questionid, qa.questionsummary, qas.fraction
                          FROM {question_attempts} qa
                          JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                         WHERE qa.questionusageid $uin AND qas.fraction IS NOT NULL
                               AND qas.sequencenumber = (SELECT MAX(s2.sequencenumber) FROM {question_attempt_steps} s2
                                                          WHERE s2.questionattemptid = qa.id AND s2.fraction IS NOT NULL)";
                foreach (helper::fetch($sql, $uparams) as $r) {
                    $slot = (int) $r->slot;
                    if (!isset($max[$slot])) {
                        continue;
                    }
                    $qid = (int) $r->questionid;
                    $fraction = max(0.0, min(1.0, (float) $r->fraction));
                    $got[$byusage[(int) $r->questionusageid]][$slot] = [$qid, round($fraction * $max[$slot], 4)];
                    $summary[$qid] ??= (string) $r->questionsummary;
                }
            }
        }
        // Posiciones con preguntas aleatorias: en esa posición, estudiantes distintos vieron preguntas distintas.
        $qidsbyslot = [];
        foreach ($got as $answers) {
            foreach ($answers as $slot => [$qid]) {
                $qidsbyslot[$slot][$qid] = true;
            }
        }
        foreach ($qidsbyslot as $slot => $ids) {
            if (count($ids) > 1) {
                $base['random'][$slot] = true;
            }
        }
        $complete = array_filter($got, fn($answers) => count($answers) === count($max));
        foreach ($chosen as $uid => $unused) {
            if (!isset($complete[$uid])) {
                $base['partial'][$uid] = count($got[$uid] ?? []);
            }
        }
        $allqids = array_unique(array_merge([], ...array_map('array_keys', array_values($qidsbyslot) ?: [[]])));
        $bank = $allqids ? $DB->get_records_list('question', 'id', $allqids, '', 'id, name') : [];
        $text = function (int $qid) use ($summary): string {
            $t = trim(preg_replace('/\s+/', ' ', strip_tags($summary[$qid] ?? '')));
            // El resumen de Moodle añade las opciones tras «: », separadas por «; »: basta el enunciado.
            $t = trim(preg_replace('/:\s[^:]*;[^:]*$/u', '', $t)) ?: $t;
            return \core_text::strlen($t) > 90 ? \core_text::substr($t, 0, 87) . '...' : $t;
        };
        $bankname = fn(int $qid) => isset($bank[$qid]) ? format_string($bank[$qid]->name) : '';
        $base['passtotal'] = array_sum($pass);
        $base['maxtotal'] = array_sum($max);

        if (!$base['random']) {
            // Todos vieron las mismas preguntas: el análisis es por posición (pregunta 1, 2...).
            foreach ($complete as $uid => $answers) {
                ksort($answers);
                $base['rows'][$uid] = array_map(fn($x) => $x[1], $answers);
            }
            foreach ($max as $slot => $unused) {
                $qid = (int) array_key_first($qidsbyslot[$slot] ?? [0 => true]);
                $base['labels'][$slot] = get_string('qa_q', 'local_alertatemprana', $slot);
                $base['qnames'][$slot] = $bankname($qid);
                $base['names'][$slot] = $text($qid);
            }
            return $base;
        }

        // Preguntas aleatorias: se analiza cada pregunta del banco que salió, con quienes la respondieron.
        $base['bank'] = true;
        $base['perstudent'] = count($max);
        $base['responses'] = [];
        $base['totals'] = [];
        $bmin = $bmax = $bpass = [];
        foreach ($complete as $uid => $answers) {
            $base['totals'][$uid] = array_sum(array_map(fn($x) => $x[1], $answers));
            foreach ($answers as $slot => [$qid, $score]) {
                $base['responses'][$qid][$uid] = $score;
                $bmax[$qid] = max($bmax[$qid] ?? 0.0, $max[$slot]);
                $bmin[$qid] = 0.0;
                $bpass[$qid] = $passpct / 100 * $bmax[$qid];
                // Una pregunta fija (su posición no es aleatoria) conserva su número.
                $base['labels'][$qid] = empty($base['random'][$slot]) ? get_string('qa_q', 'local_alertatemprana', $slot)
                    : ($base['labels'][$qid] ?? '');
            }
        }
        $base['min'] = $bmin;
        $base['max'] = $bmax;
        $base['pass'] = $bpass;
        $base['numq'] = count($bmax);
        foreach (array_keys($bmax) as $qid) {
            $base['qnames'][$qid] = $bankname($qid);
            $base['names'][$qid] = $text($qid);
        }
        return $base;
    }

    /**
     * Análisis completo: medidas por pregunta y del examen, nota según la tabla de decisiones (escala 2 a 5),
     * coincidencia con el libro de calificaciones y casos frontera.
     *
     * @param array $data De data().
     * @param array $bookcats userid => calificación 5, 4, 3 o 2 del libro (de itemanalysis::analyze()).
     * @return array stats (de qstats::analyze()), table (userid => resultado de decisiontable::grade()), hastable,
     *     mismatch (userid => [table, book]), frontier (userid => texto de la combinación), approved (según la tabla o
     *     por puntos; los casos del colectivo cuentan con la nota del libro), bytable (aprobados por la tabla sin el
     *     colectivo), collective ([pass, fail, pending]: casos del colectivo según el libro), decisions (qnum => decisión).
     */
    public static function analysis(array $data, array $bookcats): array {
        if (!empty($data['bank'])) {
            $stats = qstats::analyze_bank($data['responses'], $data['totals'], $data['min'], $data['max'], $data['pass']);
        } else {
            $stats = qstats::analyze($data['rows'], $data['min'], $data['max'], $data['pass']);
        }
        $out = ['stats' => $stats, 'table' => [], 'hastable' => false, 'mismatch' => [], 'frontier' => [], 'approved' => null,
            'bytable' => 0, 'collective' => ['pass' => 0, 'fail' => 0, 'pending' => 0], 'decisions' => []];
        foreach ($stats['questions'] as $q => $m) {
            // En un examen corto no se sugiere quitar preguntas para subir la α.
            $out['decisions'][$q] = qstats::decision($m, ($stats['k'] ?? 0) >= qstats::FEWQ ? $stats['alpha'] : null);
        }
        if (!empty($data['bank'])) {
            // Sin alfa no hay error estándar de medida: solo los aprobados por la nota total.
            $out['approved'] = count(array_filter($stats['totals'], fn($t) => $t >= $data['passtotal'] - 1e-9));
            return $out;
        }
        if ($data['scale'] === self::GRADES && decisiontable::has($data['numq'])) {
            $out['hastable'] = true;
            foreach ($data['rows'] as $uid => $scores) {
                $grades = array_map('intval', array_values($scores));
                $result = decisiontable::grade($grades);
                $out['table'][$uid] = $result;
                $book = isset($bookcats[$uid]) ? (int) $bookcats[$uid] : null;
                if (!$result['collective']) {
                    $out['bytable'] += $result['grades'][0] >= 3 ? 1 : 0;
                } else if ($book === null) {
                    // La decide el colectivo y el libro aún no tiene su nota: ni aprobado ni suspenso.
                    $out['collective']['pending']++;
                } else {
                    // La decide el colectivo: su decisión es la nota del libro.
                    $out['collective'][$book >= 3 ? 'pass' : 'fail']++;
                }
                if ($book !== null && $result['options'] && !in_array($book, $result['options'], true)) {
                    $out['mismatch'][$uid] = ['table' => $result['grades'], 'book' => $book];
                }
                // A una pregunta del aprobado: suspende según la tabla y subir una pregunta un punto lo aprueba.
                if ($result['grades'] === [2]) {
                    foreach ($grades as $i => $g) {
                        if ($g < 5) {
                            $try = $grades;
                            $try[$i]++;
                            $r = decisiontable::grade($try);
                            if ($r && $r['grades'] && max($r['grades']) >= 3) {
                                $out['frontier'][$uid] = decisiontable::key($grades);
                                break;
                            }
                        }
                    }
                }
            }
            $out['approved'] = $out['bytable'] + $out['collective']['pass'];
        } else if ($stats['sem'] !== null) {
            $passtotal = array_sum($data['pass']);
            $approved = 0;
            foreach ($stats['totals'] as $uid => $total) {
                $approved += $total >= $passtotal - 1e-9 ? 1 : 0;
                // Suspende, pero la diferencia con el aprobado está dentro del margen de error del examen.
                if ($total < $passtotal - 1e-9 && $passtotal - $total <= $stats['sem']) {
                    $out['frontier'][$uid] = format_float($total, 2) . ' / ' . format_float(array_sum($data['max']), 2);
                }
            }
            $out['approved'] = $approved;
        }
        return $out;
    }
}
