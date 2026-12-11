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

use local_alertatemprana\local\expedientes;
use local_alertatemprana\local\guidereports;
use local_alertatemprana\local\guides;

/**
 * Informes de brigada y de año, y el profesor guía guardado en el expediente.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\guidereports
 */
#[\PHPUnit\Framework\Attributes\CoversClass(guidereports::class)]
final class guidereports_test extends \advanced_testcase {
    /** @var \stdClass Categoría del año. */
    private $year;
    /** @var int Cohorte Brigada 1.1. */
    private $b11;
    /** @var int Cohorte Brigada 1.2. */
    private $b12;
    /** @var \stdClass Profesor guía de la 1.1. */
    private $guide;
    /** @var \stdClass Estudiante de la 1.1. */
    private $student;

    /**
     * Año con dos brigadas (tres estudiantes) y guía solo en la primera.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $this->year = $gen->create_category(['name' => 'Primer Año']);
        $ctx = \context_coursecat::instance($this->year->id);
        $this->b11 = (int) $gen->create_cohort(['name' => 'Brigada 1.1', 'contextid' => $ctx->id])->id;
        $this->b12 = (int) $gen->create_cohort(['name' => 'Brigada 1.2', 'contextid' => $ctx->id])->id;
        $this->student = $gen->create_user();
        cohort_add_member($this->b11, $this->student->id);
        cohort_add_member($this->b11, $gen->create_user()->id);
        cohort_add_member($this->b12, $gen->create_user()->id);
        $this->guide = $gen->create_user(['firstname' => 'Gustavo', 'lastname' => 'Guía']);
        guides::assign(guides::ROLE_GUIDE, $this->b11, (int) $this->guide->id, time() - DAYSECS, 0, false);
    }

    /**
     * El informe del año compara todas las brigadas y marca la que no tiene guía; sale en Excel y en PDF.
     */
    public function test_year_report_lists_every_brigade(): void {
        $r = guidereports::build(guidereports::target(guides::ROLE_COORDINATOR, (int) $this->year->id));
        $this->assertTrue($r['year']);
        $this->assertSame(3, $r['kpi']['students']);
        $byname = array_column($r['brigades'], null, 'name');
        $this->assertSame(2, $byname['Brigada 1.1']['students']);
        $this->assertSame(fullname($this->guide), $byname['Brigada 1.1']['guide']);
        $this->assertSame(1, $byname['Brigada 1.2']['students']);
        $this->assertSame('', $byname['Brigada 1.2']['guide']);

        $this->assertStringStartsWith('PK', guidereports::xlsx($r)->content());
        $this->assertStringStartsWith('%PDF', guidereports::pdf($r));
    }

    /**
     * El informe de la brigada solo trae a sus estudiantes.
     */
    public function test_brigade_report_only_its_students(): void {
        $a = guides::active((int) $this->guide->id);
        $r = guidereports::build(reset($a));
        $this->assertFalse($r['year']);
        $this->assertSame(2, $r['kpi']['students']);
        $this->assertCount(1, $r['brigades']);
        $this->assertStringStartsWith('%PDF', guidereports::pdf($r));
    }

    /**
     * Sin estar nombrado, solo sacan el informe de un año quien ve todo y su jefe de año; el guía no.
     */
    public function test_who_can_report_a_category(): void {
        $catid = (int) $this->year->id;
        $this->assertTrue(guidereports::can_report_category($catid));
        $coord = $this->getDataGenerator()->create_user();
        guides::assign(guides::ROLE_COORDINATOR, $catid, (int) $coord->id, time() - DAYSECS, 0, false);
        $this->setUser($coord);
        $this->assertTrue(guidereports::can_report_category($catid));
        $this->assertFalse(guidereports::can_report_category((int) $this->getDataGenerator()->create_category()->id));
        $this->setUser($this->guide);
        $this->assertFalse(guidereports::can_report_category($catid));
    }

    /**
     * La vista de un año (?year=) la abren la dirección y su jefe de año; ni el guía, ni un profesor, ni el jefe de otro
     * año. Un año sin brigadas no tiene vista.
     */
    public function test_year_view_permission(): void {
        $gen = $this->getDataGenerator();
        $catid = (int) $this->year->id;
        $view = guidereports::year_view($catid);
        $this->assertSame(guides::ROLE_COORDINATOR, $view->role);
        $this->assertSame($catid, (int) $view->categoryid);
        $this->assertNull(guidereports::year_view((int) $gen->create_category()->id));
        $this->assertNull(guidereports::year_view(0));

        // Dirección: un rol con «ver todo» en el sistema, sin ser administrador.
        $director = $gen->create_user();
        $roleid = $gen->create_role();
        assign_capability('local/alertatemprana:viewglobal', CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $director->id, \context_system::instance()->id);
        $this->setUser($director);
        $this->assertNotNull(guidereports::year_view($catid));

        $other = $gen->create_category();
        $othercoord = $gen->create_user();
        guides::assign(guides::ROLE_COORDINATOR, (int) $other->id, (int) $othercoord->id, time() - DAYSECS, 0, false);
        $this->setUser($othercoord);
        $this->assertNull(guidereports::year_view($catid));
        $this->setUser($this->guide);
        $this->assertNull(guidereports::year_view($catid));
        $this->setUser($gen->create_user());
        $this->assertNull(guidereports::year_view($catid));
    }

    /**
     * El expediente guarda el guía que tenía el estudiante al abrirse, aunque después cambie.
     */
    public function test_expediente_keeps_guide(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['category' => $this->year->id]);
        $gen->enrol_user($this->student->id, $course->id, 'student');
        $uid = (int) $this->student->id;
        expedientes::save((int) $course->id, $uid, []);
        $new = $gen->create_user();
        guides::assign(guides::ROLE_GUIDE, $this->b11, (int) $new->id, time(), 0, true);
        $this->assertSame(fullname($new), guides::guides_of([$uid])[$uid]);
        $this->assertSame(fullname($this->guide), expedientes::get((int) $course->id, $uid)->guide);
    }
}
