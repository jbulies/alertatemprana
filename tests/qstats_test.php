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

namespace local_alertatemprana;

use local_alertatemprana\local\decisiontable;
use local_alertatemprana\local\qstats;

/**
 * Análisis por pregunta (contra un ejemplo resuelto a mano) y tablas de decisiones.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\qstats
 * @covers     \local_alertatemprana\local\decisiontable
 */
#[\PHPUnit\Framework\Attributes\CoversClass(qstats::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(decisiontable::class)]
final class qstats_test extends \advanced_testcase {
    /** @var array Cinco estudiantes, tres preguntas de bien (1) o mal (0). */
    private const ROWS = [
        1 => [1 => 1, 2 => 1, 3 => 1],
        2 => [1 => 1, 2 => 1, 3 => 0],
        3 => [1 => 1, 2 => 0, 3 => 0],
        4 => [1 => 0, 2 => 0, 3 => 0],
        5 => [1 => 1, 2 => 1, 3 => 1],
    ];

    /**
     * Mínimos, máximos y aprobado de las tres preguntas.
     *
     * @return array [min, max, pass]
     */
    private function bounds(): array {
        return [array_fill(1, 3, 0.0), array_fill(1, 3, 1.0), array_fill(1, 3, 1.0)];
    }

    /**
     * Medidas calculadas a mano.
     *
     * Varianzas (n - 1): 0,2, 0,3 y 0,3; total 1,7. Alfa = 3/2 · (1 - 0,8/1,7) = 0,7941. Sin la pregunta 1, alfa = 0,8.
     * Correlación de la pregunta 1 con el resto: 1 / √3,2 = 0,5590.
     */
    public function test_measures_against_hand_calculation(): void {
        [$min, $max, $pass] = $this->bounds();
        $r = qstats::analyze(self::ROWS, $min, $max, $pass);
        $this->assertSame(5, $r['n']);
        $this->assertEqualsWithDelta(0.7941, $r['alpha'], 0.0001);
        $q1 = $r['questions'][1];
        $this->assertEqualsWithDelta(0.8, $q1['p'], 1e-9);
        $this->assertEqualsWithDelta(0.2, $q1['var'], 1e-9);
        $this->assertEqualsWithDelta(0.5590, $q1['r'], 0.0001);
        $this->assertEqualsWithDelta(0.8, $q1['alphadel'], 1e-9);
        $this->assertEqualsWithDelta(0.6, $r['questions'][2]['p'], 1e-9);
        $this->assertEqualsWithDelta(0.4, $r['questions'][3]['p'], 1e-9);
        $this->assertEqualsWithDelta(0.8, $q1['passrate'], 1e-9);
        // Con 5 estudiantes no se calcula la discriminación.
        $this->assertNull($q1['d']);
        // Error estándar de medida: √1,7 · √(1 - 0,7941).
        $this->assertEqualsWithDelta(sqrt(1.7) * sqrt(1 - 0.794118), $r['sem'], 0.0001);
    }

    /**
     * Con 10 estudiantes (el mismo grupo dos veces) alfa no cambia y la discriminación compara el 27 % de arriba (3)
     * con el de abajo (3): pregunta 1, 1 - 1/3; preguntas 2 y 3, 1.
     */
    public function test_discrimination_with_ten(): void {
        [$min, $max, $pass] = $this->bounds();
        $rows = self::ROWS;
        foreach (self::ROWS as $uid => $scores) {
            $rows[$uid + 5] = $scores;
        }
        $r = qstats::analyze($rows, $min, $max, $pass);
        $this->assertEqualsWithDelta(0.7941, $r['alpha'], 0.0001);
        $this->assertEqualsWithDelta(2 / 3, $r['questions'][1]['d'], 1e-9);
        $this->assertEqualsWithDelta(1.0, $r['questions'][2]['d'], 1e-9);
        $this->assertEqualsWithDelta(1.0, $r['questions'][3]['d'], 1e-9);
    }

    /**
     * La escala de 2 a 5: la dificultad se mide sobre ese recorrido (todos con 2 = 0; todos con 5 = 1).
     */
    public function test_difficulty_on_two_to_five(): void {
        $rows = [];
        foreach (range(1, 6) as $uid) {
            $rows[$uid] = [1 => 2, 2 => 5, 3 => $uid % 2 ? 3 : 4];
        }
        $r = qstats::analyze($rows, array_fill(1, 3, 2.0), array_fill(1, 3, 5.0), array_fill(1, 3, 3.0));
        $this->assertEqualsWithDelta(0.0, $r['questions'][1]['p'], 1e-9);
        $this->assertEqualsWithDelta(1.0, $r['questions'][2]['p'], 1e-9);
        $this->assertEqualsWithDelta(0.5, $r['questions'][3]['p'], 1e-9);
        $this->assertEqualsWithDelta(0.0, $r['questions'][1]['passrate'], 1e-9);
        $this->assertSame(['3' => 3, '4' => 3], $r['questions'][3]['counts']);
        // Una pregunta que no varía no tiene correlación.
        $this->assertNull($r['questions'][1]['r']);
    }

    /**
     * Banco de preguntas (cuestionario con preguntas aleatorias): cada pregunta se mide con quienes la respondieron,
     * ordenados por su nota total; sin alfa; con menos de 5 respuestas no se valora y con menos de 10 la correlación
     * no decide.
     */
    public function test_bank(): void {
        // 12 estudiantes; nota total de 1 a 12. La pregunta 100 la responden todos y la aciertan los 6 mejores; la 200,
        // solo 4.
        $totals = [];
        $responses = [100 => [], 200 => []];
        foreach (range(1, 12) as $uid) {
            $totals[$uid] = (float) $uid;
            $responses[100][$uid] = $uid > 6 ? 1.0 : 0.0;
        }
        $responses[200] = [1 => 1.0, 2 => 0.0, 3 => 1.0, 4 => 0.0];
        $bounds = fn($v) => [100 => $v, 200 => $v];
        $r = qstats::analyze_bank($responses, $totals, $bounds(0.0), $bounds(1.0), $bounds(1.0));
        $this->assertNull($r['alpha']);
        $this->assertSame(12, $r['n']);
        $this->assertSame(12, $r['questions'][100]['n']);
        $this->assertEqualsWithDelta(0.5, $r['questions'][100]['p'], 1e-9);
        // Grupos de round(0,27 · 12) = 3: los 3 mejores aciertan, los 3 peores fallan.
        $this->assertEqualsWithDelta(1.0, $r['questions'][100]['d'], 1e-9);
        $this->assertSame(4, $r['questions'][200]['n']);
        $this->assertNull($r['questions'][200]['d']);
        $this->assertSame('few', qstats::decision($r['questions'][200], null)['key']);
        // Las medias solo con las preguntas valoradas.
        $this->assertEqualsWithDelta(0.5, $r['meanp'], 1e-9);
        // Con 8 respuestas, una correlación algo negativa no basta para «Revisar ya»; una muy negativa, sí. Sin D no se
        // dice que funcione: faltan datos (salvo que sea muy difícil, que no depende de la D).
        $few = ['n' => 8, 'p' => 0.5, 'd' => null, 'alphadel' => null];
        $this->assertSame('nod', qstats::decision(['r' => -0.4] + $few, null)['key']);
        $this->assertSame('nod', qstats::decision(['r' => 0.3, 'p' => 0.95] + $few, null)['key']);
        $this->assertSame('veryhard', qstats::decision(['r' => 0.3, 'p' => 0.2] + $few, null)['key']);
        $this->assertSame('negative', qstats::decision(['r' => -0.87] + $few, null)['key']);
        $this->assertSame('negative', qstats::decision(['n' => 12, 'p' => 0.5, 'd' => null, 'r' => -0.4,
            'alphadel' => null], null)['key']);
    }

    /**
     * Clasificaciones y decisiones.
     */
    public function test_classes_and_decisions(): void {
        $this->assertSame('veryhard', qstats::p_class(0.31));
        $this->assertSame('hard', qstats::p_class(0.32));
        $this->assertSame('medium', qstats::p_class(0.73));
        $this->assertSame('easy', qstats::p_class(0.86));
        $this->assertSame('veryeasy', qstats::p_class(0.87));
        $this->assertSame('excellent', qstats::d_class(0.40));
        $this->assertSame('fair', qstats::d_class(0.2));
        $this->assertSame('negative', qstats::d_class(-0.01));
        $this->assertSame('questionable', qstats::alpha_class(0.65));
        $this->assertSame('', qstats::alpha_class(null));

        $q = ['p' => 0.6, 'd' => 0.45, 'r' => 0.4, 'alphadel' => 0.7];
        $this->assertSame('keep', qstats::decision($q, 0.8)['key']);
        $this->assertSame('negative', qstats::decision(['d' => -0.1] + $q, 0.8)['key']);
        // Una correlación apenas negativa es cero en la práctica; desde -0,10, alarma.
        $this->assertSame('keep', qstats::decision(['r' => -0.05] + $q, 0.8)['key']);
        $this->assertSame('negative', qstats::decision(['r' => -0.12, 'd' => null] + $q, 0.8)['key']);
        $this->assertSame('negative', qstats::decision(['r' => -0.12, 'd' => 0.0] + $q, 0.8)['key']);
        // Con discriminación positiva, una correlación algo negativa no basta (señales contrarias); una fuerte, sí.
        $this->assertSame('keep', qstats::decision(['r' => -0.12] + $q, 0.8)['key']);
        $this->assertSame('improve', qstats::decision(['p' => 0.93, 'd' => 0.25, 'r' => -0.14] + $q, 0.8)['key']);
        $this->assertSame('negative', qstats::decision(['r' => -0.30] + $q, 0.8)['key']);
        $this->assertSame('veryhard', qstats::decision(['p' => 0.2] + $q, 0.8)['key']);
        $this->assertSame('noinfo', qstats::decision(['p' => 0.95, 'd' => 0.1] + $q, 0.8)['key']);
        $this->assertSame('low', qstats::decision(['d' => 0.1] + $q, 0.8)['key']);
        $this->assertSame('improve', qstats::decision(['d' => 0.25] + $q, 0.8)['key']);
        // Quitarla sube la confiabilidad al menos 0,05: se avisa.
        $this->assertTrue(qstats::decision(['alphadel' => 0.86] + $q, 0.8)['alpha']);
        $this->assertFalse(qstats::decision(['alphadel' => 0.84] + $q, 0.8)['alpha']);
    }

    /**
     * El texto de la decisión explica cuándo la mayoría sacó la misma nota y no contradice el «consérvela».
     */
    public function test_decision_text(): void {
        $c = 'local_alertatemprana';
        $improve = ['key' => 'improve', 'severity' => 2, 'alpha' => false];
        $text = local\qviews::decision_text($improve, ['5' => 9, '4' => 40, '3' => 10, '2' => 1], 60);
        $this->assertStringStartsWith(get_string('qa_dec_improve', $c), $text);
        $high = get_string('qa_dec_same_high', $c, (object) ['n' => 40, 'total' => 60, 'grade' => 4]);
        $this->assertStringContainsString($high, $text);
        // Notas repartidas: sin pista.
        $spread = local\qviews::decision_text($improve, ['5' => 15, '4' => 20, '3' => 15, '2' => 10], 60);
        $this->assertSame(get_string('qa_dec_improve', $c), $spread);
        // Concentradas abajo: la otra pista.
        $low = get_string('qa_dec_same_low', $c, (object) ['n' => 45, 'total' => 60, 'grade' => 2]);
        $text = local\qviews::decision_text(['key' => 'low'] + $improve, ['5' => 2, '4' => 5, '3' => 8, '2' => 45], 60);
        $this->assertStringContainsString($low, $text);
        // Conservar y quitarla sube la α: el aviso empieza con «Aun así».
        $keep = local\qviews::decision_text(['key' => 'keep', 'severity' => 2, 'alpha' => true], [], 60);
        $this->assertStringEndsWith(get_string('qa_dec_alpha_keep', $c), $keep);
        // Examen corto: «Conservar» con una r baja pide confirmarlo; con r buena, o en un examen largo, no.
        $keepdec = ['key' => 'keep', 'severity' => 1, 'alpha' => false];
        $short = local\qviews::decision_text($keepdec, [], 32, 0.07);
        $this->assertStringEndsWith(get_string('qa_dec_short_r', $c), $short);
        $this->assertSame(get_string('qa_dec_keep', $c), local\qviews::decision_text($keepdec, [], 32, 0.35));
        $this->assertSame(get_string('qa_dec_keep', $c), local\qviews::decision_text($keepdec, [], 32));
    }

    /**
     * Intervalo de Feldt, cuantiles de la F y Spearman-Brown, contra valores de tablas.
     */
    public function test_reliability_extras(): void {
        $this->assertEqualsWithDelta(3.3258, qstats::f_quantile(0.95, 5, 10), 1e-4);
        $this->assertEqualsWithDelta(2.7737, qstats::f_quantile(0.975, 10, 20), 1e-4);
        $this->assertEqualsWithDelta(1 / 4.7351, qstats::f_quantile(0.05, 5, 10), 1e-4);
        [$lo, $hi] = qstats::feldt(0.29, 60, 3);
        $this->assertTrue($lo < 0.29 && 0.29 < $hi);
        $this->assertEqualsWithDelta(-0.09, $lo, 0.01);
        $this->assertEqualsWithDelta(0.55, $hi, 0.01);
        $this->assertNull(qstats::feldt(0.5, 60, 1));
        $this->assertEqualsWithDelta(0.577, qstats::spearman_brown(0.29, 10 / 3), 1e-3);
        // Un examen de 3 preguntas: proyección, preguntas para 0,70 y correlación media entre preguntas.
        $rows = [];
        $data = [[5, 4, 3], [4, 4, 2], [3, 5, 4], [2, 3, 2], [5, 5, 3], [4, 2, 2], [3, 3, 3], [5, 4, 4], [2, 2, 2], [4, 5, 5]];
        foreach ($data as $i => $g) {
            $rows[$i + 1] = [1 => $g[0], 2 => $g[1], 3 => $g[2]];
        }
        $st = qstats::analyze($rows, [1 => 2, 2 => 2, 3 => 2], [1 => 5, 2 => 5, 3 => 5], [1 => 3, 2 => 3, 3 => 3]);
        $this->assertNotNull($st['alpha']);
        $this->assertEqualsWithDelta(qstats::spearman_brown($st['alpha'], 10 / 3), $st['alphaproj'], 1e-9);
        $this->assertNotNull($st['interr']);
        $this->assertCount(2, $st['alphaci']);
        if ($st['alpha'] < 0.70) {
            $this->assertGreaterThan(3, $st['kfortarget']);
        }
    }

    /**
     * Tablas de decisiones de la Instrucción No. 3: combinaciones, «a criterio del colectivo», reglas de «N o más
     * doses» y combinaciones que no están en la tabla.
     */
    public function test_decision_tables(): void {
        $this->resetAfterTest();
        decisiontable::reset();
        $this->assertSame([5], decisiontable::grade([4, 5, 5])['grades']);
        $this->assertSame([3], decisiontable::grade([3, 3, 3])['grades']);
        $r = decisiontable::grade([3, 3, 2]);
        $this->assertSame([3], $r['grades']);
        $this->assertTrue($r['collective']);
        // Con *, el colectivo decide entre la nota de la tabla y 2.
        $this->assertSame([3, 2], $r['options']);
        $this->assertSame([3], decisiontable::grade([3, 3, 3])['options']);
        $this->assertSame([2], decisiontable::grade([5, 2, 2])['grades']);
        // En la tabla de 5 aparece en «Bien» y en «Regular»: la decide el colectivo.
        $r = decisiontable::grade([5, 5, 3, 3, 3]);
        $this->assertSame([4, 3], $r['grades']);
        $this->assertTrue($r['collective']);
        $this->assertSame([4, 3], $r['options']);
        $r = decisiontable::grade([5, 3, 3, 2, 2]);
        $this->assertFalse($r['intable']);
        $this->assertSame([], $r['options']);
        $this->assertSame([2], decisiontable::grade([5, 5, 5, 5, 2, 2, 2])['grades']);
        $this->assertSame([4], decisiontable::grade([5, 5, 5, 5, 5, 4, 3, 2, 2, 2])['grades']);
        $this->assertSame([2], decisiontable::grade([5, 5, 5, 5, 5, 2, 2, 2, 2, 2])['grades']);
        // Sin tabla para 4 preguntas, o con una calificación fuera de 2 a 5.
        $this->assertNull(decisiontable::grade([5, 5, 5, 5]));
        $this->assertNull(decisiontable::grade([5, 5, 1]));
        $this->assertTrue(decisiontable::has(7));
        $this->assertFalse(decisiontable::has(4));

        // El administrador las cambia: valen las suyas.
        set_config(decisiontable::SETTING, "[4] 5: 5-5-5-5\n[4] 2: >=1", 'local_alertatemprana');
        decisiontable::reset();
        $this->assertSame([5], decisiontable::grade([5, 5, 5, 5])['grades']);
        $this->assertSame([2], decisiontable::grade([5, 5, 5, 2])['grades']);
        $this->assertFalse(decisiontable::grade([5, 5, 5, 4])['intable']);
        $this->assertNull(decisiontable::grade([5, 5, 5]));
        decisiontable::reset();

        [, $errors] = decisiontable::parse("[3] 5: 5-5-5\nbasura\n[3] 4: 5-5-6\n[3] 7: 5-5-5");
        $this->assertSame([2, 3, 4], $errors);
    }

    /**
     * Las tablas por defecto no tienen errores de formato y el ajuste del administrador las guarda vacías si no cambian.
     */
    public function test_default_tables_and_setting(): void {
        global $CFG;
        $this->resetAfterTest();
        require_once($CFG->libdir . '/adminlib.php');
        [$tables, $errors] = decisiontable::parse(decisiontable::DEFAULT);
        $this->assertSame([], $errors);
        $this->assertSame([3, 5, 7, 10], array_keys($tables));
        $setting = new \local_alertatemprana\admin\setting_decisiontables();
        $this->assertSame('', $setting->write_setting(decisiontable::DEFAULT));
        $this->assertSame('', get_config('local_alertatemprana', decisiontable::SETTING));
        $this->assertSame(decisiontable::DEFAULT, $setting->get_setting());
        $this->assertNotSame('', $setting->write_setting("[3] 5: 5-5-9"));
        $this->assertSame('', $setting->write_setting("[3] 5: 5-5-5"));
        $this->assertSame("[3] 5: 5-5-5", get_config('local_alertatemprana', decisiontable::SETTING));
        decisiontable::reset();
    }
}
