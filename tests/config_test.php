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

use local_alertatemprana\local\config;

/**
 * Pruebas de la activación del plugin por sitio, por categorías y por curso.
 *
 * @package    local_alertatemprana
 * @category   test
 * @covers     \local_alertatemprana\local\config
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(config::class)]
final class config_test extends \advanced_testcase {
    /** @var int[] Cursos de prueba: clave => id. */
    private array $courses = [];

    /** @var \core_course_category[] Categorías de prueba. */
    private array $cats = [];

    /**
     * Árbol Pregrado / Primer año / Primer semestre, Segundo año y Posgrado, con un curso en cada categoría.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $this->cats['pre'] = $gen->create_category(['name' => 'Pregrado']);
        $this->cats['a1'] = $gen->create_category(['name' => 'Primer año', 'parent' => $this->cats['pre']->id]);
        $this->cats['s1'] = $gen->create_category(['name' => 'Primer semestre', 'parent' => $this->cats['a1']->id]);
        $this->cats['a2'] = $gen->create_category(['name' => 'Segundo año', 'parent' => $this->cats['pre']->id]);
        $this->cats['pos'] = $gen->create_category(['name' => 'Posgrado']);
        foreach ($this->cats as $key => $cat) {
            $this->courses[$key] = (int) $gen->create_course(['category' => $cat->id])->id;
        }
        self::reset();
    }

    /**
     * Vacía la configuración guardada en memoria.
     */
    private static function reset(): void {
        $prop = new \ReflectionProperty(config::class, 'loaded');
        $prop->setValue(null, []);
    }

    /**
     * Qué cursos quedan activados, comprobado curso a curso y con la lista que usa la tarea nocturna.
     *
     * @return bool[] clave => activado
     */
    private function state(): array {
        self::reset();
        $list = config::enabled_courseids();
        $out = [];
        foreach ($this->courses as $key => $id) {
            $enabled = config::is_enabled($id);
            $this->assertSame($enabled, $list === null || in_array($id, $list, true), "Lista nocturna incoherente en $key");
            $out[$key] = $enabled;
        }
        return $out;
    }

    /**
     * Elige las categorías activadas por defecto.
     *
     * @param string[] $keys
     */
    private function choose(array $keys): void {
        set_config('enabledbydefault', 0, 'local_alertatemprana');
        set_config('enabledcategories', implode(',', array_map(fn($k) => $this->cats[$k]->id, $keys)), 'local_alertatemprana');
    }

    /**
     * Con el ajuste general activado, todos los cursos se monitorean; desactivado y sin categorías, ninguno.
     */
    public function test_site_default(): void {
        set_config('enabledbydefault', 1, 'local_alertatemprana');
        $this->assertSame(['pre' => true, 'a1' => true, 's1' => true, 'a2' => true, 'pos' => true], $this->state());
        $this->choose([]);
        $this->assertSame(['pre' => false, 'a1' => false, 's1' => false, 'a2' => false, 'pos' => false], $this->state());
    }

    /**
     * Una categoría activa sus cursos y los de todas sus subcategorías, pero nunca los de las superiores.
     */
    public function test_categories_and_subcategories(): void {
        $this->choose(['pre']);
        $this->assertSame(['pre' => true, 'a1' => true, 's1' => true, 'a2' => true, 'pos' => false], $this->state());
        $this->choose(['a1']);
        $this->assertSame(['pre' => false, 'a1' => true, 's1' => true, 'a2' => false, 'pos' => false], $this->state());
        $this->choose(['s1', 'pos']);
        $this->assertSame(['pre' => false, 'a1' => false, 's1' => true, 'a2' => false, 'pos' => true], $this->state());
    }

    /**
     * Lo que decide el profesor en su curso manda sobre la regla de categorías.
     */
    public function test_manual_choice_wins(): void {
        $this->choose(['a1']);
        config::set_enabled($this->courses['s1'], false);
        config::set_enabled($this->courses['a2'], true);
        $this->assertSame(['pre' => false, 'a1' => true, 's1' => false, 'a2' => true, 'pos' => false], $this->state());
    }

    /**
     * Guardar los ajustes de un curso, o reactivar lo que ya da la regla, no deja fijada la activación.
     */
    public function test_saving_does_not_freeze_activation(): void {
        global $DB;
        $this->choose(['a1']);
        config::save($this->courses['a1'], ['window' => 21]);
        $stored = json_decode($DB->get_field('local_alertatemprana_cfg', 'config', ['courseid' => $this->courses['a1']]), true);
        $this->assertArrayNotHasKey('enabled', $stored);
        $this->assertSame(21, config::get($this->courses['a1'])['window']);

        // Al cambiar la regla, el curso la sigue.
        $this->choose(['pos']);
        $this->assertFalse($this->state()['a1']);

        // Desactivar y volver a activar lo que da la regla no deja marca manual.
        config::set_enabled($this->courses['pos'], false);
        self::reset();
        config::set_enabled($this->courses['pos'], true);
        $json = $DB->get_field('local_alertatemprana_cfg', 'config', ['courseid' => $this->courses['pos']]);
        $stored = json_decode((string) $json, true);
        $this->assertArrayNotHasKey('enabled', $stored ?: []);
    }

    /**
     * Un curso movido a otra categoría sigue la regla de la nueva.
     */
    public function test_moved_course_follows_new_category(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->choose(['pos']);
        $this->assertFalse($this->state()['pre']);
        move_courses([$this->courses['pre']], $this->cats['pos']->id);
        $this->assertTrue($this->state()['pre']);
    }
}
