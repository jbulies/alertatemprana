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
 * Tests of the enabling of the plugin by site, by categories and by course.
 *
 * @package    local_alertatemprana
 * @category   test
 * @covers     \local_alertatemprana\local\config
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(config::class)]
final class config_test extends \advanced_testcase {
    /** @var int[] Test courses: key => id. */
    private array $courses = [];

    /** @var \core_course_category[] Test categories. */
    private array $cats = [];

    /**
     * Tree Undergraduate / First year / First semester, Second year and Postgraduate, with a course in each category.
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
     * Empties the configuration kept in memory.
     */
    private static function reset(): void {
        $prop = new \ReflectionProperty(config::class, 'loaded');
        $prop->setValue(null, []);
    }

    /**
     * Which courses stay enabled, checked course by course and with the list used by the nightly task.
     *
     * @return bool[] key => enabled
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
     * Chooses the categories enabled by default.
     *
     * @param string[] $keys
     */
    private function choose(array $keys): void {
        set_config('enabledbydefault', 0, 'local_alertatemprana');
        set_config('enabledcategories', implode(',', array_map(fn($k) => $this->cats[$k]->id, $keys)), 'local_alertatemprana');
    }

    /**
     * With the general setting enabled, all the courses are monitored; disabled and without categories, none.
     */
    public function test_site_default(): void {
        set_config('enabledbydefault', 1, 'local_alertatemprana');
        $this->assertSame(['pre' => true, 'a1' => true, 's1' => true, 'a2' => true, 'pos' => true], $this->state());
        $this->choose([]);
        $this->assertSame(['pre' => false, 'a1' => false, 's1' => false, 'a2' => false, 'pos' => false], $this->state());
    }

    /**
     * A category enables its courses and those of all its subcategories, but never those of the upper ones.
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
     * What the teacher decides in their course prevails over the categories rule.
     */
    public function test_manual_choice_wins(): void {
        $this->choose(['a1']);
        config::set_enabled($this->courses['s1'], false);
        config::set_enabled($this->courses['a2'], true);
        $this->assertSame(['pre' => false, 'a1' => true, 's1' => false, 'a2' => true, 'pos' => false], $this->state());
    }

    /**
     * Saving the settings of a course, or re-enabling what the rule already gives, does not leave the enabling fixed.
     */
    public function test_saving_does_not_freeze_activation(): void {
        global $DB;
        $this->choose(['a1']);
        config::save($this->courses['a1'], ['window' => 21]);
        $stored = json_decode($DB->get_field('local_alertatemprana_cfg', 'config', ['courseid' => $this->courses['a1']]), true);
        $this->assertArrayNotHasKey('enabled', $stored);
        $this->assertSame(21, config::get($this->courses['a1'])['window']);

        // When the rule changes, the course follows it.
        $this->choose(['pos']);
        $this->assertFalse($this->state()['a1']);

        // Disabling and enabling again what the rule gives leaves no manual mark.
        config::set_enabled($this->courses['pos'], false);
        self::reset();
        config::set_enabled($this->courses['pos'], true);
        $json = $DB->get_field('local_alertatemprana_cfg', 'config', ['courseid' => $this->courses['pos']]);
        $stored = json_decode((string) $json, true);
        $this->assertArrayNotHasKey('enabled', $stored ?: []);
    }

    /**
     * A course moved to another category follows the rule of the new one.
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
