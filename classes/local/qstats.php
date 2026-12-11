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
 * Análisis por pregunta de un examen (teoría clásica de los tests), válido para preguntas puntuadas de un mínimo a un
 * máximo y no solo de bien o mal.
 *
 * - Dificultad p: media de la pregunta sobre su recorrido ((media - mínimo) / (máximo - mínimo)); más alta, más fácil.
 * - Discriminación D: diferencia entre la media del 27 % con mejor nota total y la del 27 % con peor nota total, sobre el
 *   recorrido de la pregunta.
 * - Correlación r: de la pregunta con el total sin esa pregunta (la corregida: con pocas preguntas, la simple sale inflada).
 * - Confiabilidad: alfa de Cronbach (el KR-20 es su caso particular para preguntas de bien o mal) y alfa sin cada pregunta.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qstats {
    /** @var int Estudiantes mínimos para calcular algo. */
    public const MIN_N = 5;

    /** @var int Estudiantes mínimos para la discriminación (con menos, cada grupo del 27 % tiene 2 o 3). */
    public const MIN_D = 10;

    /** @var int Por debajo, los resultados se marcan como orientativos. */
    public const FEW = 20;

    /** @var float Correlación que marca «Revisar ya» aunque la discriminación sea positiva. */
    public const STRONGR = -0.30;

    /** @var float Correlación que marca «Revisar ya» en una pregunta con menos de MIN_D respuestas. */
    public const FEWR = -0.60;

    /** @var int Con menos preguntas, el examen es corto: la α no se juzga con la escala habitual ni se sugiere quitar
     * preguntas para subirla. */
    public const FEWQ = 5;

    /** @var float Confiabilidad mínima aceptable de la escala habitual (para calcular cuántas preguntas harían falta). */
    public const TARGET = 0.70;

    /** @var int Número de preguntas al que se proyecta la α de un examen corto (Spearman-Brown). */
    public const PROJECT = 10;

    /** @var float Proporción de cada grupo extremo para la discriminación (Kelley). */
    public const GROUP = 0.27;

    /**
     * Analiza un examen.
     *
     * @param array $rows userid => [pregunta => nota], solo estudiantes con todas las preguntas.
     * @param float[] $min pregunta => nota mínima posible.
     * @param float[] $max pregunta => nota máxima posible.
     * @param float[] $pass pregunta => nota mínima de aprobado en la pregunta.
     * @return array n, k, questions (pregunta => medidas), alpha, alphaci ([inferior, superior] al 95 %, Feldt),
     *     interr (correlación media entre preguntas), alphaproj (α con PROJECT preguntas como estas), kfortarget
     *     (preguntas para llegar a TARGET), meanp, meand, totalmean, totalsd, sem, order (userid de mejor a peor nota).
     */
    public static function analyze(array $rows, array $min, array $max, array $pass): array {
        $qs = array_keys($max);
        $k = count($qs);
        $n = count($rows);
        $out = ['n' => $n, 'k' => $k, 'questions' => [], 'alpha' => null, 'alphaci' => null, 'interr' => null,
            'alphaproj' => null, 'kfortarget' => null, 'meanp' => null, 'meand' => null, 'totalmean' => null,
            'totalsd' => null, 'sem' => null, 'order' => [], 'totals' => []];
        if ($n < self::MIN_N || $k < 1) {
            return $out;
        }
        $totals = [];
        foreach ($rows as $uid => $scores) {
            $totals[$uid] = array_sum(array_map(fn($q) => (float) $scores[$q], $qs));
        }
        // De mayor a menor nota total; a igualdad, por id (para que el resultado no dependa del orden de lectura).
        $order = array_keys($totals);
        usort($order, fn($a, $b) => ($totals[$b] <=> $totals[$a]) ?: ($a <=> $b));
        $g = max(1, (int) round(self::GROUP * $n));
        $upper = array_slice($order, 0, $g);
        $lower = array_slice($order, -$g);

        $vars = [];
        foreach ($qs as $q) {
            $col = array_map(fn($uid) => (float) $rows[$uid][$q], array_keys($rows));
            $range = (float) $max[$q] - (float) $min[$q];
            $mean = array_sum($col) / $n;
            $var = self::variance($col);
            $vars[$q] = $var;
            $rest = [];
            foreach ($rows as $uid => $scores) {
                $rest[] = $totals[$uid] - (float) $scores[$q];
            }
            $d = null;
            if ($n >= self::MIN_D && $range > 0) {
                $mu = array_sum(array_map(fn($uid) => (float) $rows[$uid][$q], $upper)) / $g;
                $ml = array_sum(array_map(fn($uid) => (float) $rows[$uid][$q], $lower)) / $g;
                $d = ($mu - $ml) / $range;
            }
            $out['questions'][$q] = [
                'mean' => $mean,
                'var' => $var,
                'sd' => sqrt($var),
                'p' => $range > 0 ? ($mean - (float) $min[$q]) / $range : null,
                'd' => $d,
                'r' => $k > 1 ? self::correlation($col, $rest) : null,
                'passrate' => count(array_filter($col, fn($v) => $v >= (float) $pass[$q] - 1e-9)) / $n,
                'counts' => array_count_values(array_map(fn($v) => (string) round($v, 2), $col)),
                'alphadel' => null,
            ];
        }
        $totalvar = self::variance(array_values($totals));
        $out['alpha'] = self::alpha($vars, $totalvar);
        if ($out['alpha'] !== null) {
            $out['alphaci'] = self::feldt($out['alpha'], $n, $k);
            if ($k < self::PROJECT) {
                $out['alphaproj'] = self::spearman_brown($out['alpha'], self::PROJECT / $k);
            }
            if ($out['alpha'] > 0 && $out['alpha'] < self::TARGET) {
                $out['kfortarget'] = (int) ceil($k * self::TARGET * (1 - $out['alpha']) / ($out['alpha'] * (1 - self::TARGET)));
            }
        }
        $cols = [];
        foreach ($qs as $q) {
            $cols[$q] = array_map(fn($uid) => (float) $rows[$uid][$q], array_keys($rows));
        }
        $pairs = [];
        for ($i = 0; $i < $k; $i++) {
            for ($j = $i + 1; $j < $k; $j++) {
                $c = self::correlation($cols[$qs[$i]], $cols[$qs[$j]]);
                if ($c !== null) {
                    $pairs[] = $c;
                }
            }
        }
        $out['interr'] = $pairs ? array_sum($pairs) / count($pairs) : null;
        if ($k >= 3) {
            foreach ($qs as $q) {
                $others = array_diff($qs, [$q]);
                $sub = [];
                foreach ($rows as $uid => $scores) {
                    $sub[] = $totals[$uid] - (float) $scores[$q];
                }
                $others = array_intersect_key($vars, array_flip($others));
                $out['questions'][$q]['alphadel'] = self::alpha($others, self::variance($sub));
            }
        }
        $ps = array_filter(array_column($out['questions'], 'p'), fn($v) => $v !== null);
        $ds = array_filter(array_column($out['questions'], 'd'), fn($v) => $v !== null);
        $out['meanp'] = $ps ? array_sum($ps) / count($ps) : null;
        $out['meand'] = $ds ? array_sum($ds) / count($ds) : null;
        $out['totalmean'] = array_sum($totals) / $n;
        $out['totalsd'] = sqrt($totalvar);
        $out['sem'] = $out['alpha'] !== null ? sqrt($totalvar) * sqrt(max(0.0, 1 - $out['alpha'])) : null;
        $out['order'] = $order;
        $out['totals'] = $totals;
        return $out;
    }

    /**
     * Analiza las preguntas de un banco del que cada estudiante recibió unas al azar (cuestionario con preguntas
     * aleatorias): cada pregunta se mide solo con los estudiantes que la respondieron, comparándolos por su nota total.
     * No hay alfa: cada estudiante respondió preguntas distintas.
     *
     * @param array $responses pregunta => [userid => nota].
     * @param float[] $totals userid => nota total del cuestionario (solo intentos completos).
     * @param float[] $min pregunta => nota mínima.
     * @param float[] $max pregunta => nota máxima.
     * @param float[] $pass pregunta => nota de aprobado.
     * @return array Como analyze(), con n (respuestas) en cada pregunta; alpha, alphadel y sem a null.
     */
    public static function analyze_bank(array $responses, array $totals, array $min, array $max, array $pass): array {
        $out = ['n' => count($totals), 'k' => count($responses), 'questions' => [], 'alpha' => null, 'meanp' => null,
            'meand' => null, 'totalmean' => null, 'totalsd' => null, 'sem' => null, 'order' => [], 'totals' => $totals];
        if (count($totals) < self::MIN_N) {
            return $out;
        }
        foreach ($responses as $q => $byuser) {
            $byuser = array_intersect_key($byuser, $totals);
            $n = count($byuser);
            if (!$n) {
                continue;
            }
            $col = array_map('floatval', array_values($byuser));
            $range = (float) $max[$q] - (float) $min[$q];
            $mean = array_sum($col) / $n;
            $rest = [];
            foreach ($byuser as $uid => $score) {
                $rest[] = $totals[$uid] - (float) $score;
            }
            $d = null;
            if ($n >= self::MIN_D && $range > 0) {
                $uids = array_keys($byuser);
                usort($uids, fn($a, $b) => ($totals[$b] <=> $totals[$a]) ?: ($a <=> $b));
                $g = max(1, (int) round(self::GROUP * $n));
                $mu = array_sum(array_map(fn($u) => (float) $byuser[$u], array_slice($uids, 0, $g))) / $g;
                $ml = array_sum(array_map(fn($u) => (float) $byuser[$u], array_slice($uids, -$g))) / $g;
                $d = ($mu - $ml) / $range;
            }
            $var = self::variance($col);
            $out['questions'][$q] = [
                'n' => $n,
                'mean' => $mean,
                'var' => $var,
                'sd' => sqrt($var),
                'p' => $range > 0 ? ($mean - (float) $min[$q]) / $range : null,
                'd' => $d,
                'r' => self::correlation($col, $rest),
                'passrate' => count(array_filter($col, fn($v) => $v >= (float) $pass[$q] - 1e-9)) / $n,
                'counts' => array_count_values(array_map(fn($v) => (string) round($v, 2), $col)),
                'alphadel' => null,
            ];
        }
        // Medias solo de las preguntas con respuestas suficientes.
        $valued = array_filter($out['questions'], fn($m) => $m['n'] >= self::MIN_N);
        $ps = array_filter(array_column($valued, 'p'), fn($v) => $v !== null);
        $ds = array_filter(array_column($valued, 'd'), fn($v) => $v !== null);
        $out['meanp'] = $ps ? array_sum($ps) / count($ps) : null;
        $out['meand'] = $ds ? array_sum($ds) / count($ds) : null;
        $out['totalmean'] = array_sum($totals) / count($totals);
        return $out;
    }

    /**
     * Varianza muestral (n - 1).
     *
     * @param float[] $values
     * @return float
     */
    public static function variance(array $values): float {
        $n = count($values);
        if ($n < 2) {
            return 0.0;
        }
        $mean = array_sum($values) / $n;
        $sum = 0.0;
        foreach ($values as $v) {
            $sum += ($v - $mean) ** 2;
        }
        return $sum / ($n - 1);
    }

    /**
     * Correlación de Pearson; null si una de las dos variables no varía.
     *
     * @param float[] $x
     * @param float[] $y
     * @return float|null
     */
    public static function correlation(array $x, array $y): ?float {
        $n = count($x);
        if ($n < 3) {
            return null;
        }
        $mx = array_sum($x) / $n;
        $my = array_sum($y) / $n;
        $sxy = $sxx = $syy = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $sxy += ($x[$i] - $mx) * ($y[$i] - $my);
            $sxx += ($x[$i] - $mx) ** 2;
            $syy += ($y[$i] - $my) ** 2;
        }
        if ($sxx < 1e-12 || $syy < 1e-12) {
            return null;
        }
        return $sxy / sqrt($sxx * $syy);
    }

    /**
     * Alfa de Cronbach a partir de las varianzas de las preguntas y la del total.
     *
     * @param float[] $vars
     * @param float $totalvar
     * @return float|null Null con menos de dos preguntas o si el total no varía.
     */
    public static function alpha(array $vars, float $totalvar): ?float {
        $k = count($vars);
        if ($k < 2 || $totalvar < 1e-12) {
            return null;
        }
        return $k / ($k - 1) * (1 - array_sum($vars) / $totalvar);
    }

    /**
     * Intervalo de confianza de la α de Cronbach (Feldt, 1965; Feldt, Woodruff y Salih, 1987): con n estudiantes y k
     * preguntas, (1 - α) / (1 - α̂) sigue una F con n - 1 y (n - 1)(k - 1) grados de libertad.
     *
     * @param float $alpha α calculada.
     * @param int $n Estudiantes.
     * @param int $k Preguntas.
     * @param float $level Nivel de confianza.
     * @return float[]|null [inferior, superior], o null si no se puede calcular.
     */
    public static function feldt(float $alpha, int $n, int $k, float $level = 0.95): ?array {
        if ($n < 3 || $k < 2 || $alpha >= 1) {
            return null;
        }
        $d1 = $n - 1;
        $d2 = ($n - 1) * ($k - 1);
        $tail = (1 - $level) / 2;
        return [1 - (1 - $alpha) * self::f_quantile(1 - $tail, $d1, $d2), 1 - (1 - $alpha) * self::f_quantile($tail, $d1, $d2)];
    }

    /**
     * Profecía de Spearman-Brown: confiabilidad si el examen tuviera factor veces más preguntas que se comporten igual.
     *
     * @param float $alpha
     * @param float $factor
     * @return float
     */
    public static function spearman_brown(float $alpha, float $factor): float {
        return $factor * $alpha / (1 + ($factor - 1) * $alpha);
    }

    /**
     * Cuantil de la distribución F de Snedecor (por bisección sobre la función de distribución).
     *
     * @param float $p Probabilidad acumulada (0 a 1).
     * @param float $d1 Grados de libertad del numerador.
     * @param float $d2 Grados de libertad del denominador.
     * @return float
     */
    public static function f_quantile(float $p, float $d1, float $d2): float {
        $lo = 0.0;
        $hi = 1.0;
        while (self::f_cdf($hi, $d1, $d2) < $p && $hi < 1e6) {
            $hi *= 2;
        }
        for ($i = 0; $i < 200 && $hi - $lo > 1e-10; $i++) {
            $mid = ($lo + $hi) / 2;
            if (self::f_cdf($mid, $d1, $d2) < $p) {
                $lo = $mid;
            } else {
                $hi = $mid;
            }
        }
        return ($lo + $hi) / 2;
    }

    /**
     * Función de distribución de la F de Snedecor.
     *
     * @param float $x
     * @param float $d1
     * @param float $d2
     * @return float
     */
    public static function f_cdf(float $x, float $d1, float $d2): float {
        if ($x <= 0) {
            return 0.0;
        }
        return self::betai($d1 / 2, $d2 / 2, $d1 * $x / ($d1 * $x + $d2));
    }

    /**
     * Función beta incompleta regularizada I_x(a, b).
     *
     * @param float $a
     * @param float $b
     * @param float $x
     * @return float
     */
    private static function betai(float $a, float $b, float $x): float {
        if ($x <= 0) {
            return 0.0;
        }
        if ($x >= 1) {
            return 1.0;
        }
        $bt = exp(self::lgamma($a + $b) - self::lgamma($a) - self::lgamma($b) + $a * log($x) + $b * log(1 - $x));
        if ($x < ($a + 1) / ($a + $b + 2)) {
            return $bt * self::betacf($a, $b, $x) / $a;
        }
        return 1 - $bt * self::betacf($b, $a, 1 - $x) / $b;
    }

    /**
     * Fracción continua de la beta incompleta (método de Lentz).
     *
     * @param float $a
     * @param float $b
     * @param float $x
     * @return float
     */
    private static function betacf(float $a, float $b, float $x): float {
        $tiny = 1e-300;
        $qab = $a + $b;
        $qap = $a + 1;
        $qam = $a - 1;
        $c = 1.0;
        $d = 1 - $qab * $x / $qap;
        $d = abs($d) < $tiny ? $tiny : $d;
        $d = 1 / $d;
        $h = $d;
        for ($m = 1; $m <= 500; $m++) {
            $m2 = 2 * $m;
            $aa = $m * ($b - $m) * $x / (($qam + $m2) * ($a + $m2));
            $d = 1 + $aa * $d;
            $d = abs($d) < $tiny ? $tiny : $d;
            $c = 1 + $aa / $c;
            $c = abs($c) < $tiny ? $tiny : $c;
            $d = 1 / $d;
            $h *= $d * $c;
            $aa = -($a + $m) * ($qab + $m) * $x / (($a + $m2) * ($qap + $m2));
            $d = 1 + $aa * $d;
            $d = abs($d) < $tiny ? $tiny : $d;
            $c = 1 + $aa / $c;
            $c = abs($c) < $tiny ? $tiny : $c;
            $d = 1 / $d;
            $del = $d * $c;
            $h *= $del;
            if (abs($del - 1) < 3e-14) {
                break;
            }
        }
        return $h;
    }

    /**
     * Logaritmo de la función gamma (aproximación de Lanczos, g = 7).
     *
     * @param float $x Mayor que 0.
     * @return float
     */
    private static function lgamma(float $x): float {
        $c = [0.99999999999980993, 676.5203681218851, -1259.1392167224028, 771.32342877765313, -176.61502916214059,
            12.507343278686905, -0.13857109526572012, 9.9843695780195716e-6, 1.5056327351493116e-7];
        if ($x < 0.5) {
            return log(M_PI / abs(sin(M_PI * $x))) - self::lgamma(1 - $x);
        }
        $x -= 1;
        $a = $c[0];
        $t = $x + 7.5;
        for ($i = 1; $i < 9; $i++) {
            $a += $c[$i] / ($x + $i);
        }
        return 0.5 * log(2 * M_PI) + ($x + 0.5) * log($t) - $t + log($a);
    }

    /**
     * Clasificación de la dificultad (Backhoff, Larrazolo y Rosas, 2000).
     *
     * @param float|null $p
     * @return string Clave: veryhard, hard, medium, easy, veryeasy o '' sin dato.
     */
    public static function p_class(?float $p): string {
        if ($p === null) {
            return '';
        }
        $p = round($p, 2);
        return $p < 0.32 ? 'veryhard' : ($p < 0.53 ? 'hard' : ($p <= 0.73 ? 'medium' : ($p <= 0.86 ? 'easy' : 'veryeasy')));
    }

    /**
     * Clasificación de la discriminación (Ebel y Frisbie).
     *
     * @param float|null $d
     * @return string Clave: excellent, good, fair, poor, negative o '' sin dato.
     */
    public static function d_class(?float $d): string {
        if ($d === null) {
            return '';
        }
        $d = round($d, 2);
        return $d >= 0.40 ? 'excellent' : ($d >= 0.30 ? 'good' : ($d >= 0.20 ? 'fair' : ($d >= 0 ? 'poor' : 'negative')));
    }

    /**
     * Clasificación de la correlación pregunta-resto.
     *
     * @param float|null $r
     * @return string Clave: good, fair, low, negative o '' sin dato.
     */
    public static function r_class(?float $r): string {
        if ($r === null) {
            return '';
        }
        $r = round($r, 2);
        return $r >= 0.30 ? 'good' : ($r >= 0.20 ? 'fair' : ($r >= 0 ? 'low' : 'negative'));
    }

    /**
     * Clasificación de la confiabilidad (George y Mallery).
     *
     * @param float|null $alpha
     * @return string Clave: excellent, good, acceptable, questionable, poor, unacceptable o '' sin dato.
     */
    public static function alpha_class(?float $alpha): string {
        if ($alpha === null) {
            return '';
        }
        $a = round($alpha, 2);
        return $a >= 0.9 ? 'excellent' : ($a >= 0.8 ? 'good' : ($a >= 0.7 ? 'acceptable' : ($a >= 0.6 ? 'questionable'
            : ($a >= 0.5 ? 'poor' : 'unacceptable'))));
    }

    /**
     * Decisión recomendada para una pregunta.
     *
     * @param array $q Medidas de la pregunta (de analyze()).
     * @param float|null $alpha Alfa del examen.
     * @return array [key (few, negative, veryhard, nod, noinfo, low, improve, keep), severity (3 rojo, 2 ámbar, 1 verde,
     *     0 gris), alpha (si quitarla sube la confiabilidad al menos 0,05)]
     */
    public static function decision(array $q, ?float $alpha): array {
        // Pregunta del banco que respondieron muy pocos estudiantes: no se valora.
        if (isset($q['n']) && $q['n'] < self::MIN_N) {
            return ['key' => 'few', 'severity' => 0, 'alpha' => false];
        }
        $d = $q['d'] === null ? null : round($q['d'], 2);
        $r = $q['r'] === null ? null : round($q['r'], 2);
        // Con menos de MIN_D respuestas (pregunta del banco) solo cuenta una correlación muy negativa: con 8 o 9
        // respuestas, -0,60 es significativa (unilateral, p < 0,05); -0,20 sería ruido.
        $few = isset($q['n']) && $q['n'] < self::MIN_D;
        $rlimit = $few ? self::FEWR : -0.10;
        $p = $q['p'] === null ? null : round($q['p'], 2);
        $up = $alpha !== null && $q['alphadel'] !== null && $q['alphadel'] - $alpha >= 0.05;
        // Una correlación algo negativa con discriminación positiva son señales contrarias (suele pasar en preguntas
        // muy fáciles, donde un solo estudiante mueve la correlación): solo cuenta si llega a STRONGR.
        $rneg = $r !== null && $r <= $rlimit && ($d === null || $d <= 0 || $r <= self::STRONGR);
        if (($d !== null && $d < 0) || $rneg) {
            return ['key' => 'negative', 'severity' => 3, 'alpha' => $up];
        }
        if ($p !== null && $p < 0.32) {
            return ['key' => 'veryhard', 'severity' => 3, 'alpha' => $up];
        }
        // Sin discriminación (pocos estudiantes) no se puede decir si funciona ni si distingue: solo valen las
        // señales anteriores, que no dependen de la D.
        if ($d === null) {
            return ['key' => 'nod', 'severity' => 0, 'alpha' => $up];
        }
        if ($p !== null && $p > 0.86 && $d < 0.20) {
            return ['key' => 'noinfo', 'severity' => 2, 'alpha' => $up];
        }
        if ($d < 0.20) {
            return ['key' => 'low', 'severity' => 2, 'alpha' => $up];
        }
        if ($d < 0.30) {
            return ['key' => 'improve', 'severity' => 2, 'alpha' => $up];
        }
        return ['key' => 'keep', 'severity' => $up ? 2 : 1, 'alpha' => $up];
    }
}
