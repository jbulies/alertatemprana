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
use local_alertatemprana\local\helpviews;
use local_alertatemprana\local\views;

/**
 * Languages: English, Spanish and Portuguese complete, and the help in the user's language.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\helpviews
 */
#[\PHPUnit\Framework\Attributes\CoversClass(helpviews::class)]
final class languages_test extends \advanced_testcase {
    /**
     * Strings of a language of the plugin.
     *
     * @param string $lang
     * @return string[]
     */
    private function strings(string $lang): array {
        $string = [];
        $file = __DIR__ . '/../lang/' . $lang . '/local_alertatemprana.php';
        if (!is_readable($file)) {
            // The Moodle directory package carries only English; the translations come through AMOS.
            $this->markTestSkipped("Language $lang not in the package");
        }
        include($file);
        return $string;
    }

    /**
     * Placeholders of a string ({$a}, {$a->x}, {name}, {course}, {n}), sorted.
     *
     * @param string $text
     * @return string[]
     */
    private function placeholders(string $text): array {
        preg_match_all('/\{\$a(?:->\w+)?\}|\{name\}|\{course\}|\{n\}/', $text, $m);
        sort($m[0]);
        return $m[0];
    }

    /**
     * The three languages have the same strings, with the same placeholders.
     */
    public function test_languages_complete(): void {
        $es = $this->strings('es');
        foreach (['en', 'pt'] as $lang) {
            $other = $this->strings($lang);
            $this->assertSame([], array_values(array_diff(array_keys($es), array_keys($other))), "Missing in $lang");
            $this->assertSame([], array_values(array_diff(array_keys($other), array_keys($es))), "Extra in $lang");
            foreach ($es as $key => $text) {
                $expected = $this->placeholders($text);
                $actual = $this->placeholders($other[$key]);
                if (str_starts_with($key, 'man_')) {
                    // Manual texts: each language uses the grammatical form of the term it needs (t_groups, t_thegroups).
                    $noterms = fn(array $list): array => array_values(preg_grep('/^\{\$a->t_/', $list, PREG_GREP_INVERT));
                    $expected = $noterms($expected);
                    $actual = $noterms($actual);
                }
                $this->assertSame($expected, $actual, "$lang: $key");
            }
        }
    }

    /**
     * The Cuban terminology file only carries strings that exist, carries all those that name the class tutor or
     * the year coordinator, and leaves none of those neutral terms.
     */
    public function test_cuban_terminology(): void {
        $es = $this->strings('es');
        $string = [];
        include(__DIR__ . '/../terminology/cuba/local_alertatemprana.php');
        $this->assertSame([], array_values(array_diff(array_keys($string), array_keys($es))), 'Keys that no longer exist');
        foreach ($es as $key => $text) {
            if (preg_match('/\b(tutor|tutores|coordinador de año|coordinadores de año)\b/iu', $text)) {
                $this->assertArrayHasKey($key, $string, "Missing in the Cuban file: $key");
            }
        }
        foreach ($string as $key => $text) {
            $this->assertDoesNotMatchRegularExpression('/\b(profesor(es)? tutor(es)?|coordinador(es)? de año)\b/iu', $text, $key);
            $this->assertSame($this->placeholders($es[$key]), $this->placeholders($text), $key);
        }
    }

    /**
     * Each manual renders with its texts from the language strings, with every placeholder filled.
     */
    public function test_help_manuals_render(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/local/alertatemprana/help.php');
        $PAGE->set_context(\context_system::instance());
        $course = $this->getDataGenerator()->create_course();
        $ctxs = [
            'help' => views::help($course, \context_course::instance($course->id), config::get((int) $course->id)),
            'help_guide' => helpviews::guide() + helpviews::roles('guide', 0) + helpviews::common(),
            'help_admin' => helpviews::admin() + helpviews::roles('admin', 0) + helpviews::common(),
        ];
        foreach ($ctxs as $base => $ctx) {
            $html = helpviews::render($base, $ctx);
            $this->assertStringContainsString('id="lat-help"', $html, $base);
            $this->assertStringNotContainsString('{$a', $html, $base);
            $this->assertStringNotContainsString('[[man_', $html, $base);
        }
    }
}
