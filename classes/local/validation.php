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
 * Validación del modelo: ¿la alerta anticipó realmente a los estudiantes que suspendieron?
 *
 * Las funciones estadísticas son puras (no dependen de Moodle) para poder probarlas por separado.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class validation {
    /**
     * Elementos calificables del curso que pueden servir como resultado de referencia.
     *
     * @param int $courseid
     * @return \stdClass[] id => elemento (con nombre legible).
     */
    public static function outcome_items(int $courseid): array {
        global $DB;
        $items = $DB->get_records_select(
            'grade_items',
            'courseid = :c AND gradetype = 1 AND grademax > grademin',
            ['c' => $courseid],
            'sortorder',
            'id, itemname, itemtype, itemmodule, iteminstance, grademax, grademin, gradepass, timecreated'
        );
        $categories = $DB->get_records_menu('grade_categories', ['courseid' => $courseid], '', 'id, fullname');
        foreach ($items as $item) {
            if ($item->itemtype === 'course') {
                $item->label = get_string('outcome_coursetotal', 'local_alertatemprana');
            } else if ($item->itemtype === 'category') {
                $item->label = get_string('outcome_category', 'local_alertatemprana') . ': ' .
                    format_string($categories[$item->iteminstance] ?? '');
            } else {
                $prefix = $item->itemmodule ? get_string('modulename', $item->itemmodule) : get_string(
                    'outcome_manual',
                    'local_alertatemprana'
                );
                $item->label = $prefix . ': ' . format_string($item->itemname ?? '');
            }
        }
        return $items;
    }

    /**
     * Resultados de los estudiantes en un elemento calificable.
     *
     * @param \stdClass $item Elemento (de outcome_items).
     * @param int $passpercent Porcentaje mínimo si el elemento no define nota de aprobado.
     * @param int $since Se ignoran las notas anteriores a esta fecha (inicio del curso).
     * @return array ['fail' => [userid => bool], 'pct' => [userid => porcentaje], 'passpct' => float, 'passgrade' => float,
     * 'first' => int|null]
     */
    public static function outcomes(\stdClass $item, int $passpercent, int $since = 0): array {
        global $DB;
        $range = (float) $item->grademax - (float) $item->grademin;
        $passpct = (float) $item->gradepass > 0
            ? 100 * ((float) $item->gradepass - (float) $item->grademin) / $range
            : (float) $passpercent;
        $fail = [];
        $pct = [];
        $first = null;
        $rows = $DB->get_records_select(
            'grade_grades',
            'itemid = :i AND finalgrade IS NOT NULL AND timemodified >= :since',
            ['i' => $item->id, 'since' => $since],
            '',
            'id, userid, finalgrade, timemodified'
        );
        foreach ($rows as $row) {
            $p = 100 * ((float) $row->finalgrade - (float) $item->grademin) / $range;
            $pct[(int) $row->userid] = $p;
            $fail[(int) $row->userid] = $p < $passpct - 1e-6;
            if ($first === null || $row->timemodified < $first) {
                $first = (int) $row->timemodified;
            }
        }
        return [
            'fail' => $fail,
            'pct' => $pct,
            'passpct' => $passpct,
            'passgrade' => (float) $item->grademin + $passpct / 100 * $range,
            'first' => $first,
        ];
    }

    /**
     * Fecha de corte sugerida: unos días antes de que empezara la evaluación.
     *
     * @param \stdClass $item
     * @param int|null $firstgrade Fecha de la primera calificación.
     * @param int $daysbefore
     * @return int
     */
    public static function suggested_cutoff(\stdClass $item, ?int $firstgrade, int $daysbefore = 7): int {
        global $DB;
        $reference = null;
        if ($item->itemtype === 'mod' && $item->itemmodule === 'quiz') {
            $quiz = $DB->get_record('quiz', ['id' => $item->iteminstance], 'id, timeopen');
            $started = $DB->get_field_sql('SELECT MIN(timestart) FROM {quiz_attempts} WHERE quiz = :q AND preview = 0', ['q' =>
                $item->iteminstance]);
            $candidates = array_filter([(int) ($quiz->timeopen ?? 0), (int) $started]);
            $reference = $candidates ? min($candidates) : null;
        } else if ($item->itemtype === 'mod' && $item->itemmodule === 'assign') {
            $assign = $DB->get_record('assign', ['id' => $item->iteminstance], 'id, duedate');
            $reference = !empty($assign->duedate) ? (int) $assign->duedate : null;
        }
        $reference = $reference ?? $firstgrade ?? time();
        return $reference - $daysbefore * DAYSECS;
    }

    /**
     * Intervalo de confianza de Wilson para una proporción.
     *
     * @param int $x Éxitos.
     * @param int $n Total.
     * @param float $z
     * @return array [proporción, inferior, superior] (null si n = 0).
     */
    public static function wilson(int $x, int $n, float $z = 1.96): array {
        if ($n <= 0) {
            return [null, null, null];
        }
        $p = $x / $n;
        $denominator = 1 + $z * $z / $n;
        $centre = ($p + $z * $z / (2 * $n)) / $denominator;
        $half = $z * sqrt($p * (1 - $p) / $n + $z * $z / (4 * $n * $n)) / $denominator;
        return [$p, max(0.0, $centre - $half), min(1.0, $centre + $half)];
    }

    /**
     * Matriz de confusión: positivo de la prueba = puntaje >= umbral; positivo real = suspendió.
     *
     * @param array $scores userid => puntaje.
     * @param array $fail userid => bool (suspendió).
     * @param float $threshold
     * @return int[] ['tp', 'fp', 'fn', 'tn']
     */
    public static function confusion(array $scores, array $fail, float $threshold): array {
        $c = ['tp' => 0, 'fp' => 0, 'fn' => 0, 'tn' => 0];
        foreach ($scores as $uid => $score) {
            if (!isset($fail[$uid])) {
                continue;
            }
            $positive = $score >= $threshold;
            if ($fail[$uid]) {
                $c[$positive ? 'tp' : 'fn']++;
            } else {
                $c[$positive ? 'fp' : 'tn']++;
            }
        }
        return $c;
    }

    /**
     * Medidas de desempeño de una prueba diagnóstica.
     *
     * @param int[] $c Matriz de confusión.
     * @return array
     */
    public static function metrics(array $c): array {
        $n = $c['tp'] + $c['fp'] + $c['fn'] + $c['tn'];
        $sens = self::wilson($c['tp'], $c['tp'] + $c['fn']);
        $spec = self::wilson($c['tn'], $c['tn'] + $c['fp']);
        $ppv = self::wilson($c['tp'], $c['tp'] + $c['fp']);
        $npv = self::wilson($c['tn'], $c['tn'] + $c['fn']);
        $acc = self::wilson($c['tp'] + $c['tn'], $n);
        $prev = self::wilson($c['tp'] + $c['fn'], $n);
        $lrp = ($sens[0] !== null && $spec[0] !== null && $spec[0] < 1) ? $sens[0] / (1 - $spec[0]) : null;
        $lrn = ($sens[0] !== null && $spec[0] !== null && $spec[0] > 0) ? (1 - $sens[0]) / $spec[0] : null;
        return [
            'n' => $n,
            'sens' => $sens, 'spec' => $spec, 'ppv' => $ppv, 'npv' => $npv, 'acc' => $acc, 'prev' => $prev,
            'lrp' => $lrp, 'lrn' => $lrn,
            'youden' => ($sens[0] !== null && $spec[0] !== null) ? $sens[0] + $spec[0] - 1 : null,
        ];
    }

    /**
     * Curva ROC, AUC (con IC 95 % de Hanley y McNeil) y umbral óptimo de Youden.
     *
     * @param array $scores userid => puntaje.
     * @param array $fail userid => bool.
     * @return array|null null si falta alguno de los dos grupos.
     */
    public static function roc(array $scores, array $fail): ?array {
        $pos = [];
        $neg = [];
        foreach ($scores as $uid => $score) {
            if (!isset($fail[$uid])) {
                continue;
            }
            if ($fail[$uid]) {
                $pos[] = $score;
            } else {
                $neg[] = $score;
            }
        }
        $np = count($pos);
        $nn = count($neg);
        if ($np < 1 || $nn < 1) {
            return null;
        }
        $thresholds = array_unique(array_merge($pos, $neg));
        rsort($thresholds);
        $points = [['fpr' => 0.0, 'tpr' => 0.0, 'threshold' => null]];
        $best = null;
        foreach ($thresholds as $t) {
            $tp = count(array_filter($pos, fn($s) => $s >= $t));
            $fp = count(array_filter($neg, fn($s) => $s >= $t));
            $tpr = $tp / $np;
            $fpr = $fp / $nn;
            $points[] = ['fpr' => $fpr, 'tpr' => $tpr, 'threshold' => $t];
            $youden = $tpr - $fpr;
            if ($best === null || $youden > $best['youden'] + 1e-12) {
                $best = ['threshold' => $t, 'youden' => $youden, 'sens' => $tpr, 'spec' => 1 - $fpr];
            }
        }
        $points[] = ['fpr' => 1.0, 'tpr' => 1.0, 'threshold' => null];
        $auc = 0.0;
        for ($i = 1; $i < count($points); $i++) {
            $auc += ($points[$i]['fpr'] - $points[$i - 1]['fpr']) * ($points[$i]['tpr'] + $points[$i - 1]['tpr']) / 2;
        }
        $q1 = $auc / (2 - $auc);
        $q2 = 2 * $auc * $auc / (1 + $auc);
        $var = ($auc * (1 - $auc) + ($np - 1) * ($q1 - $auc * $auc) + ($nn - 1) * ($q2 - $auc * $auc)) / ($np * $nn);
        $se = sqrt(max(0.0, $var));
        return [
            'points' => $points,
            'auc' => $auc,
            'auc_lo' => max(0.0, $auc - 1.96 * $se),
            'auc_hi' => min(1.0, $auc + 1.96 * $se),
            'best' => $best,
            'np' => $np,
            'nn' => $nn,
        ];
    }

    /**
     * Distribución de puntajes por resultado (barras de 10 puntos).
     *
     * @param array $scores
     * @param array $fail
     * @return array ['labels' => [], 'pass' => [], 'fail' => []]
     */
    public static function distribution(array $scores, array $fail): array {
        $labels = [];
        $pass = array_fill(0, 10, 0);
        $failed = array_fill(0, 10, 0);
        for ($i = 0; $i < 10; $i++) {
            $labels[] = ($i * 10) . '-' . ($i === 9 ? 100 : $i * 10 + 9);
        }
        foreach ($scores as $uid => $score) {
            if (!isset($fail[$uid])) {
                continue;
            }
            $bin = min(9, (int) floor($score / 10));
            if ($fail[$uid]) {
                $failed[$bin]++;
            } else {
                $pass[$bin]++;
            }
        }
        return ['labels' => $labels, 'pass' => $pass, 'fail' => $failed];
    }

    /**
     * Dibuja la curva ROC como SVG (sin librerías externas).
     *
     * @param array $roc Resultado de roc().
     * @param float|null $threshold Umbral elegido, para marcar su punto.
     * @param array $strings Textos de los ejes.
     * @return string
     */
    public static function roc_svg(array $roc, ?float $threshold, array $strings): string {
        $size = 360;
        $pad = 44;
        $inner = $size - 2 * $pad;
        $x = fn(float $v): float => round($pad + $v * $inner, 1);
        $y = fn(float $v): float => round($size - $pad - $v * $inner, 1);
        $svg = '<svg class="lat-roc" viewBox="0 0 ' . $size . ' ' . $size . '" role="img" aria-label="' . s($strings['title']) .
            '">';
        for ($i = 0; $i <= 4; $i++) {
            $v = $i / 4;
            $svg .= '<line class="lat-grid" x1="' . $x($v) . '" y1="' . $y(0) . '" x2="' . $x($v) . '" y2="' . $y(1) . '"/>';
            $svg .= '<line class="lat-grid" x1="' . $x(0) . '" y1="' . $y($v) . '" x2="' . $x(1) . '" y2="' . $y($v) . '"/>';
            $svg .= '<text class="lat-tick" x="' . $x($v) . '" y="' . ($size - $pad + 16) . '" text-anchor="middle">' .
                round($v * 100) . '</text>';
            $svg .= '<text class="lat-tick" x="' . ($pad - 8) . '" y="' . ($y($v) + 4) . '" text-anchor="end">' . round($v * 100) .
                '</text>';
        }
        $svg .= '<line class="lat-diag" x1="' . $x(0) . '" y1="' . $y(0) . '" x2="' . $x(1) . '" y2="' . $y(1) . '"/>';
        $path = '';
        $area = 'M' . $x(0) . ' ' . $y(0) . ' ';
        foreach ($roc['points'] as $i => $p) {
            $path .= ($i === 0 ? 'M' : 'L') . $x($p['fpr']) . ' ' . $y($p['tpr']) . ' ';
            $area .= 'L' . $x($p['fpr']) . ' ' . $y($p['tpr']) . ' ';
        }
        $area .= 'L' . $x(1) . ' ' . $y(0) . ' Z';
        $svg .= '<path class="lat-roc-area" d="' . $area . '"/>';
        $svg .= '<path class="lat-roc-line" d="' . trim($path) . '"/>';
        if ($roc['best']) {
            $svg .= '<circle class="lat-roc-best" cx="' . $x(1 - $roc['best']['spec']) . '" cy="' . $y($roc['best']['sens']) .
                '" r="5"/>';
        }
        if ($threshold !== null) {
            foreach ($roc['points'] as $p) {
                if ($p['threshold'] !== null && abs($p['threshold'] - $threshold) < 1e-9) {
                    $svg .= '<circle class="lat-roc-chosen" cx="' . $x($p['fpr']) . '" cy="' . $y($p['tpr']) . '" r="5"/>';
                    break;
                }
            }
        }
        $svg .= '<text class="lat-axis" x="' . ($size / 2) . '" y="' . ($size - 6) . '" text-anchor="middle">' . s($strings['x']) .
            '</text>';
        $svg .= '<text class="lat-axis" transform="translate(12 ' . ($size / 2) . ') rotate(-90)" text-anchor="middle">' .
            s($strings['y']) . '</text>';
        $svg .= '</svg>';
        return $svg;
    }
}
