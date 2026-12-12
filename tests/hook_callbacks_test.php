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

use core_course\hook\after_form_submission;
use local_alertatemprana\local\config;

/**
 * "Early warning" checkbox of the course settings: it shows the real status of the course and saving the settings without
 * touching it does not change it.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(hook_callbacks::class)]
final class hook_callbacks_test extends \advanced_testcase {
    /**
     * Without course configuration read before (these tests change if the site enables it by default).
     */
    protected function setUp(): void {
        parent::setUp();
        config::reset_cache();
    }

    /**
     * The following tests do not inherit what was read with these site settings.
     */
    protected function tearDown(): void {
        config::reset_cache();
        parent::tearDown();
    }

    /**
     * The checkbox of the settings form of an existing course, as course/edit.php builds it.
     *
     * @param \stdClass $course
     * @return bool Whether it comes out checked.
     */
    private function form_checkbox(\stdClass $course): bool {
        global $CFG;
        require_once($CFG->dirroot . '/course/edit_form.php');
        $context = \context_course::instance($course->id);
        $editoroptions = ['maxfiles' => EDITOR_UNLIMITED_FILES, 'maxbytes' => $CFG->maxbytes, 'trusttext' => false,
            'noclean' => true, 'context' => $context, 'subdirs' => 0];
        $data = file_prepare_standard_editor(get_course($course->id), 'summary', $editoroptions, $context, 'course', 'summary', 0);
        $form = new \course_edit_form(null, ['course' => $data, 'category' => \core_course_category::get($course->category),
            'editoroptions' => $editoroptions, 'returnto' => 0,
            'returnurl' => new \moodle_url('/course/view.php', ['id' => $course->id])]);
        $mform = (new \ReflectionProperty($form, '_form'))->getValue($form);
        return (bool) $mform->getElement('local_alertatemprana_enabled')->getChecked();
    }

    /**
     * With the site not enabling it by default: a course enabled by its category or by its own setting comes out checked; a
     * disabled one, unchecked. Before, all came out with the value of a new course.
     */
    public function test_checkbox_shows_the_course_state(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $oncat = $gen->create_category();
        $offcat = $gen->create_category();
        set_config('enabledbydefault', 0, 'local_alertatemprana');
        set_config('enabledcategories', (string) $oncat->id, 'local_alertatemprana');
        $bycategory = $gen->create_course(['category' => $oncat->id]);
        $own = $gen->create_course(['category' => $offcat->id]);
        $off = $gen->create_course(['category' => $offcat->id]);
        config::set_enabled((int) $own->id, true);

        $this->assertTrue(config::is_enabled((int) $bycategory->id));
        $this->assertTrue($this->form_checkbox($bycategory));
        $this->assertTrue($this->form_checkbox($own));
        $this->assertFalse($this->form_checkbox($off));
    }

    /**
     * Saving the course settings with the checkbox as it was changes nothing; changing it, does.
     */
    public function test_saving_without_touching_keeps_the_state(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category();
        set_config('enabledbydefault', 0, 'local_alertatemprana');
        set_config('enabledcategories', '', 'local_alertatemprana');
        $course = $gen->create_course(['category' => $category->id]);
        config::set_enabled((int) $course->id, true);
        $before = $DB->get_record('local_alertatemprana_cfg', ['courseid' => $course->id]);

        $data = (object) ['id' => $course->id, 'local_alertatemprana_enabled' => 1];
        hook_callbacks::course_form_submission(new after_form_submission($data, false));
        $this->assertTrue(config::is_enabled((int) $course->id));
        $this->assertEquals($before, $DB->get_record('local_alertatemprana_cfg', ['courseid' => $course->id]));

        $data->local_alertatemprana_enabled = 0;
        hook_callbacks::course_form_submission(new after_form_submission($data, false));
        $this->assertFalse(config::is_enabled((int) $course->id));
    }
}
