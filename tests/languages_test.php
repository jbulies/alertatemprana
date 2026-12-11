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

use local_alertatemprana\local\helpviews;

/**
 * Idiomas: inglés, español y portugués completos, y la ayuda en el idioma del usuario (inglés si no hay manual).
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
     * Cadenas de un idioma del plugin.
     *
     * @param string $lang
     * @return string[]
     */
    private function strings(string $lang): array {
        $string = [];
        include(__DIR__ . '/../lang/' . $lang . '/local_alertatemprana.php');
        return $string;
    }

    /**
     * Marcadores de una cadena ({$a}, {$a->x}, {name}, {course}, {n}), ordenados.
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
     * Los tres idiomas tienen las mismas cadenas, con los mismos marcadores.
     */
    public function test_languages_complete(): void {
        $es = $this->strings('es');
        foreach (['en', 'pt'] as $lang) {
            $other = $this->strings($lang);
            $this->assertSame([], array_values(array_diff(array_keys($es), array_keys($other))), "Faltan en $lang");
            $this->assertSame([], array_values(array_diff(array_keys($other), array_keys($es))), "Sobran en $lang");
            foreach ($es as $key => $text) {
                $this->assertSame($this->placeholders($text), $this->placeholders($other[$key]), "$lang: $key");
            }
        }
    }

    /**
     * El manual en el idioma más concreto que lo tenga; si ninguno, en inglés.
     */
    public function test_help_language(): void {
        $this->assertSame('es', helpviews::language(['es']));
        $this->assertSame('es', helpviews::language(['es', 'es_mx']));
        $this->assertSame('pt', helpviews::language(['pt']));
        $this->assertSame('en', helpviews::language(['pt_br']));
        $this->assertSame('en', helpviews::language(['fr']));
        $this->assertSame('en', helpviews::language(['en']));
        $this->assertSame('en', helpviews::language([]));
    }

    /**
     * Cada manual existe en los tres idiomas y se puede dibujar.
     */
    public function test_help_templates_render(): void {
        global $OUTPUT, $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/local/alertatemprana/help.php');
        $PAGE->set_context(\context_system::instance());
        foreach (['help', 'help_guide', 'help_admin'] as $base) {
            foreach (helpviews::LANGUAGES as $lang) {
                $html = $OUTPUT->render_from_template('local_alertatemprana/' . $base . '_' . $lang, ['cfg' => ['amber' => 40]]);
                $this->assertStringContainsString('id="lat-help"', $html, "$base _$lang");
            }
        }
        // En el entorno de pruebas solo está el inglés.
        $this->assertSame('local_alertatemprana/help_admin_en', helpviews::template('help_admin'));
    }
}
