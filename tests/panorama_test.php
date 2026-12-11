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

use local_alertatemprana\local\calculator;
use local_alertatemprana\local\guides;
use local_alertatemprana\local\guideviews;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\panorama;
use local_alertatemprana\local\views;

/**
 * Panorama del jefe de año y del guía, regla de «sin seguimiento», marca «Tu brigada», búsqueda y filtro por brigada.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\panorama
 * @covers     \local_alertatemprana\local\guideviews
 * @covers     \local_alertatemprana\local\guides
 * @covers     \local_alertatemprana\local\helper
 * @covers     \local_alertatemprana\local\views
 */
#[\PHPUnit\Framework\Attributes\CoversClass(panorama::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(guideviews::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(guides::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(helper::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(views::class)]
final class panorama_test extends \advanced_testcase {
    /**
     * Guarda una instantánea.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $day Inicio del día.
     * @param int $level
     */
    private function snap(int $courseid, int $userid, int $day, int $level): void {
        global $DB;
        $DB->insert_record('local_alertatemprana_snap', (object) ['courseid' => $courseid, 'userid' => $userid,
            'snapdate' => $day, 'score' => 50, 'level' => $level, 'components' => '{}', 'timecreated' => $day]);
    }

    /**
     * «Sin seguimiento»: 7 días o más en riesgo alto y ningún seguimiento desde que empezó ese riesgo alto.
     */
    public function test_without_followup_needs_seven_days_and_no_followup_since(): void {
        $this->resetAfterTest();
        $today = usergetmidnight(time());
        $cid = 5;
        // 1: alto desde hace 10 días (antes, medio). 2: alto desde hace 3 días. 3: alto 10 días, seguimiento hace 2.
        // 4: alto 10 días, seguimiento de antes del riesgo alto. 5: sin instantáneas (acaba de empezar).
        foreach ([1, 3, 4] as $uid) {
            $this->snap($cid, $uid, $today - 11 * DAYSECS, calculator::LEVEL_MEDIUM);
            for ($d = 10; $d >= 0; $d--) {
                $this->snap($cid, $uid, $today - $d * DAYSECS, calculator::LEVEL_HIGH);
            }
        }
        $this->snap($cid, 2, $today - 4 * DAYSECS, calculator::LEVEL_LOW);
        for ($d = 3; $d >= 0; $d--) {
            $this->snap($cid, 2, $today - $d * DAYSECS, calculator::LEVEL_HIGH);
        }
        $c = fn($fup) => ['short' => 'MET', 'fup' => $fup, 'snapshots' => true];
        $out = guideviews::without_followup([$cid => [1 => $c(0), 2 => $c(0), 3 => $c($today - 2 * DAYSECS),
            4 => $c($today - 30 * DAYSECS), 5 => $c(0)]], $today);
        $this->assertSame([1, 4], array_keys($out));
        $this->assertStringContainsString('10', $out[1][0]);
        // Curso sin instantáneas: cuenta el riesgo alto sin ningún seguimiento.
        $plain = guideviews::without_followup([9 => [7 => ['short' => 'BIO', 'fup' => 0, 'snapshots' => false],
            8 => ['short' => 'BIO', 'fup' => $today - DAYSECS, 'snapshots' => false]]], $today);
        $this->assertSame([7 => ['BIO']], $plain);
    }

    /**
     * Evolución: un punto por semana con los estudiantes en riesgo alto y medio (nivel más alto del día).
     */
    public function test_evolution_one_point_per_week_with_highest_level(): void {
        $this->resetAfterTest();
        $today = usergetmidnight(time());
        for ($d = 20; $d >= 0; $d--) {
            $day = $today - $d * DAYSECS;
            // Estudiante 1: medio en un curso y alto en otro (cuenta como alto). Estudiante 2: medio.
            $this->snap(1, 1, $day, calculator::LEVEL_MEDIUM);
            $this->snap(2, 1, $day, calculator::LEVEL_HIGH);
            $this->snap(1, 2, $day, calculator::LEVEL_MEDIUM);
        }
        $points = panorama::evolution([1, 2]);
        $this->assertCount(3, $points);
        $this->assertSame($today, end($points)['date']);
        $this->assertSame(7 * DAYSECS, $points[2]['date'] - $points[1]['date']);
        $this->assertSame(1, $points[2]['high']);
        $this->assertSame(1, $points[2]['medium']);
    }

    /**
     * Por asignatura: con la alerta descartada no cuenta como riesgo; primero la de más riesgo.
     */
    public function test_subjects_skip_dismissed_and_sort_by_risk(): void {
        $course = fn($id, $level, $dismissed = '') => ['id' => $id, 'fullname' => 'C' . $id, 'shortname' => 'C' . $id,
            'level' => $level, 'failed' => 0, 'dismissed' => $dismissed];
        $data = [
            1 => ['cohortid' => 10, 'courses' => [$course(1, 3), $course(2, 1)]],
            2 => ['cohortid' => 10, 'courses' => [$course(1, 2), $course(2, 3, 'Baja médica')]],
        ];
        $subjects = panorama::subjects($data);
        $this->assertSame(1, $subjects[0]['id']);
        $this->assertSame([1, 1], [$subjects[0]['high'], $subjects[0]['medium']]);
        $this->assertSame(0, $subjects[1]['high']);
    }

    /**
     * «Tu brigada» solo la ve el profesor guía; el jefe de año no (le saldría en todos sus estudiantes).
     */
    public function test_mine_only_for_guides(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $year = $gen->create_category();
        $cohort = (int) $gen->create_cohort(['contextid' => \context_coursecat::instance($year->id)->id])->id;
        $student = $gen->create_user();
        cohort_add_member($cohort, $student->id);
        $coordinator = $gen->create_user();
        $guide = $gen->create_user();
        $this->setAdminUser();
        guides::assign(guides::ROLE_COORDINATOR, (int) $year->id, (int) $coordinator->id, time() - DAYSECS, 0, false);
        guides::assign(guides::ROLE_GUIDE, $cohort, (int) $guide->id, time() - DAYSECS, 0, false);
        $this->setUser($coordinator);
        $this->assertSame([], guides::mine([(int) $student->id]));
        $this->setUser($guide);
        $this->assertSame([(int) $student->id => true], guides::mine([(int) $student->id]));
    }

    /**
     * La búsqueda no distingue mayúsculas ni acentos y acepta varias palabras en cualquier orden.
     */
    public function test_search_ignores_case_accents_and_word_order(): void {
        $this->assertTrue(helper::matches('José Pérez García 2026001', 'perez'));
        $this->assertTrue(helper::matches('José Pérez García 2026001', 'GARCIA jose'));
        $this->assertTrue(helper::matches('José Pérez García 2026001', '2026001'));
        $this->assertTrue(helper::matches('José Pérez García', '  '));
        $this->assertFalse(helper::matches('José Pérez García', 'perez lopez'));
    }

    /**
     * Lista global: el filtro por brigada y por año limita los estudiantes; las brigadas se agrupan por año.
     */
    public function test_global_list_filters_by_year_and_brigade(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $year = $gen->create_category(['name' => 'Primer año']);
        $ctx = \context_coursecat::instance($year->id)->id;
        $b1 = (int) $gen->create_cohort(['contextid' => $ctx, 'name' => 'Brigada 10'])->id;
        $b2 = (int) $gen->create_cohort(['contextid' => $ctx, 'name' => 'Brigada 2'])->id;
        $course = $gen->create_course();
        $today = usergetmidnight(time());
        $users = [];
        foreach ([$b1, $b1, $b2] as $i => $cohortid) {
            $users[$i] = (int) $gen->create_user()->id;
            cohort_add_member($cohortid, $users[$i]);
            $this->snap((int) $course->id, $users[$i], $today, calculator::LEVEL_HIGH);
        }
        $outside = (int) $gen->create_user()->id;
        $this->snap((int) $course->id, $outside, $today, calculator::LEVEL_HIGH);

        $all = views::brigade_filter('');
        $this->assertNull($all['userids']);
        $this->assertCount(1, $all['groups']);
        // Primero «todo el año» y después las brigadas en orden natural (2 antes que 10).
        $this->assertSame(['y' . $year->id, 'c' . $b2, 'c' . $b1], array_column($all['groups'][0]['options'], 'value'));

        $ids = fn(array $list) => array_map(fn($item) => (int) $item['u']->id, $list);
        $this->assertCount(4, views::global_data('', 'risk'));
        $brigade = views::brigade_filter('c' . $b1);
        $this->assertEqualsCanonicalizing([$users[0], $users[1]], $ids(views::global_data('', 'risk', $brigade['userids'])));
        $whole = views::brigade_filter('y' . $year->id);
        $this->assertEqualsCanonicalizing(array_slice($users, 0, 3), $ids(views::global_data('', 'risk', $whole['userids'])));
        // Un valor que no existe no filtra.
        $this->assertNull(views::brigade_filter('c999999')['userids']);
    }

    /**
     * all_brigade_cohorts() (dos consultas para todas las categorías) da lo mismo que brigade_cohorts() en cada una:
     * sin la cohorte «contenedor» con todo el año, con las brigadas vacías y con la cohorte única de una categoría.
     */
    public function test_all_brigade_cohorts_matches_per_category_rule(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $cohort = fn($cat, $name) => (int) $gen->create_cohort(['contextid' => \context_coursecat::instance($cat->id)->id,
            'name' => $name])->id;
        $year1 = $gen->create_category();
        $b1 = $cohort($year1, 'Brigada 1');
        $b2 = $cohort($year1, 'Brigada 2');
        $container = $cohort($year1, 'Todo el año');
        $cohort($year1, 'Brigada vacía');
        foreach ([$b1, $b1, $b2, $b2] as $bid) {
            $uid = (int) $gen->create_user()->id;
            cohort_add_member($bid, $uid);
            cohort_add_member($container, $uid);
        }
        $year2 = $gen->create_category();
        $single = $cohort($year2, 'Única');
        cohort_add_member($single, (int) $gen->create_user()->id);
        $gen->create_category();

        $all = guides::all_brigade_cohorts();
        foreach ([$year1, $year2] as $cat) {
            $this->assertEqualsCanonicalizing(
                array_keys(guides::brigade_cohorts((int) $cat->id)),
                array_keys($all[(int) $cat->id])
            );
        }
        $this->assertArrayNotHasKey($container, $all[(int) $year1->id]);
        $this->assertCount(3, $all[(int) $year1->id]);
        $this->assertSame([$single], array_keys($all[(int) $year2->id]));
    }

    /**
     * Porcentajes de las barras apiladas: enteros que suman exactamente 100 (con decimales, la suma en coma flotante
     * podía pasar de 100 y el eje del gráfico llegaba a 120), y una parte con alguien no se queda en 0 %.
     */
    public function test_percentages_sum_exactly_100(): void {
        for ($total = 1; $total <= 80; $total++) {
            for ($high = 0; $high <= $total; $high++) {
                for ($medium = 0; $high + $medium <= $total; $medium++) {
                    $counts = [$high, $medium, $total - $high - $medium];
                    $pct = helper::percentages($counts);
                    $this->assertSame(100, array_sum($pct));
                    foreach ($counts as $i => $n) {
                        $this->assertIsInt($pct[$i]);
                        $this->assertSame($n > 0, $pct[$i] > 0);
                        $this->assertLessThanOrEqual(2, abs($pct[$i] - 100 * $n / $total));
                    }
                }
            }
        }
        $this->assertSame([1, 0, 99], helper::percentages([1, 0, 299]));
        // 6 y 10 de 16 (37,5 % y 62,5 %): redondeados por separado daban 38 % + 63 % = 101 %.
        $this->assertSame(100, array_sum(helper::risk_pcts(6, 10, 16)));
        $this->assertSame([0, 0], helper::risk_pcts(0, 0, 0));
        $this->assertSame([0, 0, 0], helper::percentages([0, 0, 0]));
    }
}
