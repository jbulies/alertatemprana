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
 * Análisis de los resultados de un ítem de evaluación por brigada (grupo).
 *
 * Modelo de tabla de la facultad: matrícula, presentados, número de estudiantes con 5, 4, 3 y 2, promoción
 * sobre la matrícula, promoción sobre los presentados y calidad.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class itemanalysis {
    /** @var int[] Categorías de la escala de la facultad, de mayor a menor. */
    public const CATEGORIES = [5, 4, 3, 2];

    /**
     * Ítems que se pueden analizar (con nota numérica).
     *
     * @param int $courseid
     * @return \stdClass[] id => elemento con la propiedad label
     */
    public static function items(int $courseid): array {
        return validation::outcome_items($courseid);
    }

    /**
     * Categoría 5, 4, 3 o 2 de un porcentaje de la nota máxima.
     *
     * @param float $pct
     * @param float $passpct Porcentaje mínimo para aprobar (3).
     * @param array $cfg
     * @return int
     */
    public static function category(float $pct, float $passpct, array $cfg): int {
        $eps = 1e-6;
        $cut4 = max($passpct + 1e-3, (float) $cfg['cut4']);
        $cut5 = max($cut4 + 1e-3, (float) $cfg['cut5']);
        if ($pct < $passpct - $eps) {
            return 2;
        }
        if ($pct < $cut4 - $eps) {
            return 3;
        }
        if ($pct < $cut5 - $eps) {
            return 4;
        }
        return 5;
    }

    /**
     * Porcentaje o razón (0-100) con dos decimales; null si no se puede calcular.
     *
     * @param int $num
     * @param int $den
     * @return float|null
     */
    private static function rate(int $num, int $den): ?float {
        return $den > 0 ? round(100 * $num / $den, 2) : null;
    }

    /**
     * Fila de la tabla para un conjunto de estudiantes.
     *
     * @param string $name
     * @param int[] $members Estudiantes del conjunto.
     * @param array $cats userid => categoría de quienes se presentaron
     * @return array
     */
    private static function row(string $name, array $members, array $cats): array {
        $present = array_intersect_key($cats, array_flip($members));
        $count = array_fill_keys(self::CATEGORIES, 0);
        foreach ($present as $cat) {
            $count[$cat]++;
        }
        $enrolled = count($members);
        $took = count($present);
        $approved = $count[5] + $count[4] + $count[3];
        return [
            'name' => $name,
            'enrolled' => $enrolled,
            'present' => $took,
            'c5' => $count[5],
            'c4' => $count[4],
            'c3' => $count[3],
            'c2' => $count[2],
            'promo_enrolled' => self::rate($approved, $enrolled),
            'promo_present' => self::rate($approved, $took),
            'quality' => self::rate($count[5] + $count[4], $took),
        ];
    }

    /**
     * Calcula el análisis de un ítem.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @param \stdClass $item Elemento de calificación (de items()).
     * @return array
     */
    public static function analyze(\stdClass $course, \context_course $context, array $cfg, \stdClass $item): array {
        global $DB;
        $cid = (int) $course->id;
        $allowed = helper::allowed_userids($course, $context);
        $students = helper::get_students($context, 0, $allowed);
        $range = (float) $item->grademax - (float) $item->grademin;
        $passpct = (float) $item->gradepass > 0
            ? 100 * ((float) $item->gradepass - (float) $item->grademin) / $range
            : (float) $cfg['passpercent'];

        // Notas del ítem (nada anterior al inicio del curso).
        $values = [];
        $pct = [];
        $cats = [];
        if ($students) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($students), SQL_PARAMS_NAMED, 'ia');
            $sql = "SELECT id, userid, finalgrade
                      FROM {grade_grades}
                     WHERE itemid = :item AND userid $insql AND finalgrade IS NOT NULL AND excluded = 0 AND timemodified >= :since";
            foreach (helper::fetch($sql, $params + ['item' => $item->id, 'since' => config::minstart($cid)]) as $g) {
                $uid = (int) $g->userid;
                $p = max(0.0, min(100.0, 100 * ((float) $g->finalgrade - (float) $item->grademin) / $range));
                $values[$uid] = (float) $g->finalgrade;
                $pct[$uid] = $p;
                $cats[$uid] = self::category($p, $passpct, $cfg);
            }
        }

        // Tabla por brigada (grupo) y total.
        $rows = [];
        $grouped = [];
        foreach (helper::visible_groups($course, $context) as $group) {
            $members = array_values(array_intersect(brigades::members((int) $course->id, (int) $group->id), array_keys($students)));
            if (!$members) {
                continue;
            }
            $grouped = array_merge($grouped, $members);
            $rows[] = self::row(format_string($group->name), $members, $cats);
        }
        $nogroup = array_values(array_diff(array_keys($students), $grouped));
        if ($nogroup && $rows) {
            $rows[] = self::row(get_string('item_nogroup', 'local_alertatemprana'), $nogroup, $cats);
        }
        $total = self::row(get_string('item_total', 'local_alertatemprana'), array_keys($students), $cats);
        if (!$rows) {
            $rows[] = self::row(get_string('item_nogroup', 'local_alertatemprana'), array_keys($students), $cats);
        }

        // Estadística descriptiva de los presentados.
        $stats = null;
        if ($pct) {
            $sorted = array_values($pct);
            sort($sorted);
            $n = count($sorted);
            $mean = array_sum($sorted) / $n;
            $median = $n % 2 ? $sorted[intdiv($n, 2)] : ($sorted[$n / 2 - 1] + $sorted[$n / 2]) / 2;
            $var = 0.0;
            foreach ($sorted as $v) {
                $var += ($v - $mean) ** 2;
            }
            $sd = $n > 1 ? sqrt($var / ($n - 1)) : 0.0;
            $ratio = $range / 100;
            $stats = [
                'n' => $n,
                'mean' => round((float) $item->grademin + $mean * $ratio, 2),
                'meanpct' => round($mean, 1),
                'median' => round((float) $item->grademin + $median * $ratio, 2),
                'sd' => round($sd * $ratio, 2),
                'min' => round(min($values), 2),
                'max' => round(max($values), 2),
            ];
        }

        // Histograma por rangos de 10 puntos porcentuales.
        $bins = array_fill(0, 10, 0);
        foreach ($pct as $p) {
            $bins[min(9, (int) floor($p / 10))]++;
        }

        // Estudiantes: lista con su resultado.
        $usergroups = helper::user_groups($cid);
        $list = [];
        foreach ($students as $uid => $user) {
            $list[$uid] = [
                'user' => $user,
                'groups' => implode(', ', $usergroups[$uid] ?? []),
                'value' => $values[$uid] ?? null,
                'pct' => $pct[$uid] ?? null,
                'cat' => $cats[$uid] ?? null,
            ];
        }

        $extra = [];
        if ($item->itemmodule === 'quiz') {
            $extra['questions'] = self::quiz_questions((int) $item->iteminstance, array_keys($students), config::minstart($cid));
        } else if ($item->itemmodule === 'assign') {
            $extra['assign'] = self::assign_stats((int) $item->iteminstance, array_keys($students));
        }

        return [
            'item' => $item,
            'passpct' => $passpct,
            'passgrade' => (float) $item->grademin + $passpct / 100 * $range,
            'rows' => $rows,
            'total' => $total,
            'stats' => $stats,
            'bins' => $bins,
            'list' => $list,
            'cats' => $cats,
            'extra' => $extra,
            'enrolled' => count($students),
        ];
    }

    /**
     * Rendimiento de cada pregunta de un cuestionario (porcentaje medio de puntos obtenidos).
     *
     * @param int $quizid
     * @param int[] $userids
     * @param int $since
     * @return array[] Una por pregunta del banco: slot (0 si salió al azar), text, n, pct, name (nombre en el banco), random
     */
    private static function quiz_questions(int $quizid, array $userids, int $since): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'qq');
        $sql = "SELECT qa.id, qa.slot, qa.questionid, qa.questionsummary, qas.fraction
                  FROM {quiz_attempts} quiza
                  JOIN {question_attempts} qa ON qa.questionusageid = quiza.uniqueid
                  JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                 WHERE quiza.quiz = :quiz AND quiza.userid $insql AND quiza.state = :state AND quiza.preview = 0
                       AND quiza.timefinish >= :since AND qas.fraction IS NOT NULL
                       AND qas.sequencenumber = (SELECT MAX(s2.sequencenumber) FROM {question_attempt_steps} s2
                                                  WHERE s2.questionattemptid = qa.id AND s2.fraction IS NOT NULL)";
        // Por pregunta del banco (no por posición): con preguntas aleatorias, en una misma posición cada estudiante pudo
        // ver una pregunta distinta, y mezclarlas no dice nada de ninguna.
        $per = [];
        $qidsbyslot = [];
        foreach (helper::fetch($sql, $params + ['quiz' => $quizid, 'state' => 'finished', 'since' => $since]) as $row) {
            $qid = (int) $row->questionid;
            $per[$qid]['text'] = $per[$qid]['text'] ?? $row->questionsummary;
            $per[$qid]['sum'] = ($per[$qid]['sum'] ?? 0) + max(0.0, min(1.0, (float) $row->fraction));
            $per[$qid]['n'] = ($per[$qid]['n'] ?? 0) + 1;
            $per[$qid]['slots'][(int) $row->slot] = true;
            $qidsbyslot[(int) $row->slot][$qid] = true;
        }
        // Nombre en el banco de las preguntas (para encontrarlas allí).
        $names = $per ? $DB->get_records_list('question', 'id', array_keys($per), '', 'id, name') : [];
        $out = [];
        foreach ($per as $qid => $q) {
            $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $q['text'])));
            // El resumen de Moodle añade las opciones tras «: », separadas por «; »: basta el enunciado.
            $text = trim(preg_replace('/:\s[^:]*;[^:]*$/u', '', $text)) ?: $text;
            // Salió al azar si alguna de sus posiciones tiene varias preguntas; si no, conserva su número.
            $random = false;
            foreach (array_keys($q['slots']) as $slot) {
                $random = $random || count($qidsbyslot[$slot]) > 1;
            }
            $out[] = [
                'slot' => !$random && count($q['slots']) === 1 ? (int) array_key_first($q['slots']) : 0,
                'text' => \core_text::strlen($text) > 110 ? \core_text::substr($text, 0, 107) . '...' : $text,
                'n' => $q['n'],
                'pct' => round(100 * $q['sum'] / $q['n'], 1),
                'name' => isset($names[$qid]) ? format_string($names[$qid]->name) : '',
                'random' => $random,
            ];
        }
        usort($out, fn($a, $b) => ($a['slot'] ?: PHP_INT_MAX) <=> ($b['slot'] ?: PHP_INT_MAX) ?: strcmp($a['name'], $b['name']));
        return $out;
    }

    /**
     * Entregas de una tarea: a tiempo, tardías y sin entregar.
     *
     * @param int $assignid
     * @param int[] $userids
     * @return array|null
     */
    private static function assign_stats(int $assignid, array $userids): ?array {
        global $DB;
        $assign = $DB->get_record('assign', ['id' => $assignid], 'id, duedate');
        if (!$assign || !$userids) {
            return null;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'as');
        $rows = helper::fetch(
            "SELECT id, userid, timemodified FROM {assign_submission}
              WHERE assignment = :a AND status = :s AND latest = 1 AND userid $insql",
            $params + ['a' => $assignid, 's' => 'submitted']
        );
        $late = 0;
        foreach ($rows as $row) {
            if ($assign->duedate > 0 && (int) $row->timemodified > (int) $assign->duedate) {
                $late++;
            }
        }
        return [
            'submitted' => count($rows),
            'ontime' => count($rows) - $late,
            'late' => $late,
            'missing' => count($userids) - count($rows),
            'hasdue' => $assign->duedate > 0,
        ];
    }
}
