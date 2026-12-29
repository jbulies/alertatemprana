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

use local_alertatemprana\local\itemanalysis;
use local_alertatemprana\local\profile;
use local_alertatemprana\local\scales;
use local_alertatemprana\local\views;

/**
 * Institutional profile and bands of the item analysis.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\profile
 */
#[\PHPUnit\Framework\Attributes\CoversClass(profile::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(itemanalysis::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(scales::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(views::class)]
final class profile_test extends \advanced_testcase {
    /**
     * A new installation stays in General and without notice; choosing a profile confirms it.
     */
    public function test_profile_defaults_and_confirmation(): void {
        $this->resetAfterTest();
        // New installation: without stored values.
        unset_config('profile', 'local_alertatemprana');
        unset_config('profileconfirmed', 'local_alertatemprana');
        $this->assertSame(profile::GENERAL, profile::get());
        $this->assertFalse(profile::needs_confirmation());
        set_config('profile', profile::CUBA, 'local_alertatemprana');
        set_config('profileconfirmed', 0, 'local_alertatemprana');
        $this->assertTrue(profile::is_cuba());
        $this->assertTrue(profile::needs_confirmation());
        profile::set('otro');
        $this->assertSame(profile::GENERAL, profile::get());
        $this->assertFalse(profile::needs_confirmation());
    }

    /**
     * Bands of a numeric item (letters or 5-2) and of an item with a scale, in each profile.
     */
    public function test_bands(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $cfg = ['cut4' => 75, 'cut5' => 90];
        $numeric = (object) ['gradetype' => 1, 'scaleid' => null];
        $scaleid = $DB->insert_record('scale', (object) ['courseid' => 0, 'userid' => 2, 'name' => 'Cualitativa',
            'scale' => 'Mal,Regular,Bien,Excelente', 'description' => '', 'timemodified' => time()]);
        $scaled = (object) ['gradetype' => 2, 'scaleid' => $scaleid];

        profile::set(profile::GENERAL);
        $b = itemanalysis::bands($context, $numeric, 60, $cfg);
        $this->assertSame(itemanalysis::MODE_LETTERS, $b['mode']);
        $this->assertSame('A', $b['labels'][0]);
        $this->assertSame('F', $b['labels'][$b['band'](0.0, 10.0)]);
        $this->assertFalse($b['quality']);
        $this->assertTrue($b['passes'](0, 60.0));
        $this->assertFalse($b['passes'](0, 59.0));
        $b = itemanalysis::bands($context, $scaled, 60, $cfg);
        $this->assertSame(itemanalysis::MODE_SCALE, $b['mode']);
        $this->assertSame([4 => 'Excelente', 3 => 'Bien', 2 => 'Regular', 1 => 'Mal'], $b['labels']);
        $this->assertSame(3, $b['band'](3.0, 66.67));

        profile::set(profile::CUBA);
        $b = itemanalysis::bands($context, $numeric, 60, $cfg);
        $this->assertSame(itemanalysis::MODE_GRADES, $b['mode']);
        $this->assertSame(5, $b['band'](0.0, 95.0));
        $this->assertSame(2, $b['band'](0.0, 50.0));
        $b = itemanalysis::bands($context, $scaled, 100 / 3, $cfg);
        $this->assertSame(itemanalysis::MODE_GRADES, $b['mode']);
        $this->assertSame('Mal (2)', $b['labels'][2]);
        $this->assertSame(2, $b['band'](1.0, 0.0));
        $this->assertSame(5, $b['band'](4.0, 100.0));
        $this->assertFalse($b['passes'](2, 0.0));
        $this->assertTrue($b['passes'](3, 33.4));
    }

    /**
     * Scales in the risk: when they count and their equivalent percentage in each profile.
     */
    public function test_scales(): void {
        global $DB;
        $this->resetAfterTest();
        scales::reset();
        $scaleid = $DB->insert_record('scale', (object) ['courseid' => 0, 'userid' => 2, 'name' => 'Cualitativa',
            'scale' => 'Mal,Regular,Bien,Excelente', 'description' => '', 'timemodified' => time()]);
        $nopass = (object) ['gradetype' => 2, 'scaleid' => $scaleid, 'gradepass' => 0];
        $withpass = (object) ['gradetype' => 2, 'scaleid' => $scaleid, 'gradepass' => 3];

        profile::set(profile::GENERAL);
        $this->assertNull(scales::pass_value($nopass));
        $this->assertSame(3, scales::pass_value($withpass));
        $this->assertSame([0.0, 30.0, 60.0, 100.0], array_map(fn($v) => round(scales::pct($v, 4, 3, 60), 2), [1, 2, 3, 4]));
        $this->assertSame('Bien', scales::result(['scale' => ['options' => scales::options($scaleid)]], 3, 60));

        profile::set(profile::CUBA);
        $this->assertSame(2, scales::pass_value($nopass));
        $this->assertSame([40.0, 60.0, 80.0, 100.0], array_map(fn($v) => (float) scales::pct($v, 4, 2, 60), [1, 2, 3, 4]));
    }
    /**
     * Each band of the item analysis has its own colour, whatever the order and the number of bands.
     */
    public function test_band_colors(): void {
        // Letters: dark green to amber if they pass, red if not.
        $colors = views::band_colors(['A' => 90.0, 'B' => 80.0, 'C' => 70.0, 'D' => 60.0, 'F' => 0.0], 60);
        $this->assertSame(['A' => '#14633f', 'B' => '#2f8f5b', 'C' => '#a9c64a', 'D' => '#e8a317', 'F' => '#c8372d'], $colors);
        // A scale, from the lowest to the highest option: the same order as it came.
        $colors = views::band_colors([1 => 0.0, 2 => 50.0, 3 => 100.0], 50);
        $this->assertSame([1 => '#c8372d', 2 => '#e8a317', 3 => '#14633f'], $colors);
        $this->assertSame([1 => '#c8372d', 2 => '#2f8f5b'], views::band_colors([1 => 0.0, 2 => 100.0], 60));
        // The eleven default letters of Moodle, and several failing bands: none repeated.
        $letters = [93.0, 90.0, 87.0, 83.0, 80.0, 77.0, 73.0, 70.0, 67.0, 60.0, 0.0];
        foreach ([60, 75, 100] as $passpct) {
            $colors = views::band_colors($letters, $passpct);
            $this->assertCount(11, array_unique($colors));
            foreach ($colors as $color) {
                $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $color);
            }
        }
    }

    /**
     * Cuban terms to import: the ones still with the text of the plugin, not the imported ones nor those the site
     * customised with its own text.
     */
    public function test_pending_terms(): void {
        $original = ['a' => 'grupo', 'b' => 'tutor', 'c' => 'nota', 'd' => 'igual'];
        $terms = ['a' => 'brigada', 'b' => 'guía', 'c' => 'evaluación', 'd' => 'igual', 'e' => 'retirado'];
        $this->assertSame(['a', 'b', 'c'], profile::pending_terms($terms, $original, $original));
        // One imported and one customised by the site.
        $current = ['a' => 'brigada', 'b' => 'mentor'] + $original;
        $this->assertSame(['c'], profile::pending_terms($terms, $original, $current));
        $this->assertSame([], profile::pending_terms($terms, $original, $terms));
    }

    /**
     * In a site that has not imported anything, all the terms of the file that change a text are to be imported.
     */
    public function test_cuban_terms_pending(): void {
        if (!is_readable(__DIR__ . '/../lang/es/local_alertatemprana.php')) {
            $this->markTestSkipped('Spanish not in the package');
        }
        $pending = profile::cuban_terms_pending();
        $this->assertContains('term_group', $pending);
        $this->assertContains('fup_note_desc', $pending);
    }
}
