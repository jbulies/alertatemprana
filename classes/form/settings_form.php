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

namespace local_alertatemprana\form;

use local_alertatemprana\local\config;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Early warning settings form for a course.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $course = $this->_customdata['course'];

        $mform->addElement('hidden', 'id', $course->id);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'view', 'settings');
        $mform->setType('view', PARAM_ALPHA);

        $number = function (string $name, string $label, ?string $desc = null) use ($mform) {
            $mform->addElement('text', $name, get_string($label, 'local_alertatemprana'), ['size' => 5, 'inputmode' => 'numeric']);
            $mform->setType($name, PARAM_INT);
            $mform->addRule($name, null, 'numeric', null, 'client');
            $mform->addRule($name, get_string('required'), 'required', null, 'client');
            if ($desc) {
                $mform->addElement('static', $name . '_desc', '', \html_writer::div(
                    get_string($desc, 'local_alertatemprana'),
                    'form-text text-muted'
                ));
            }
        };

        $help = function (string $element, string $identifier) use ($mform) {
            $mform->addHelpButton($element, $identifier, 'local_alertatemprana');
        };

        // General.
        $mform->addElement('header', 'generalhdr', get_string('cfg_general', 'local_alertatemprana'));
        $mform->addElement(
            'advcheckbox',
            'enabled',
            get_string('cfg_enabled', 'local_alertatemprana'),
            get_string('cfg_enabled_desc', 'local_alertatemprana')
        );
        $mform->addElement(
            'advcheckbox',
            'snapshots',
            get_string('cfg_snapshots', 'local_alertatemprana'),
            get_string('cfg_snapshots_desc', 'local_alertatemprana')
        );
        $help('enabled', 'cfg_enabled');
        $help('snapshots', 'cfg_snapshots');
        $number('window', 'cfg_window', 'cfg_window_desc');
        $help('window', 'cfg_window');
        $number('passpercent', 'cfg_passpercent', 'cfg_passpercent_desc');
        $help('passpercent', 'cfg_passpercent');
        // The 4 and 5 cut-offs of the item analysis and the 2 to 5 scale of the diagnostics belong to the Cuban profile;
        // without it they are kept hidden.
        $cuba = \local_alertatemprana\local\profile::is_cuba();
        $hidden = function (string $name) use ($mform) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, PARAM_INT);
        };
        if ($cuba) {
            $number('cut4', 'cfg_cut4', 'cfg_cut4_desc');
            $help('cut4', 'cfg_cut4');
            $number('cut5', 'cfg_cut5', 'cfg_cut5_desc');
            $help('cut5', 'cfg_cut5');
        } else {
            $hidden('cut4');
            $hidden('cut5');
        }

        // Course dates.
        $mform->addElement('header', 'dateshdr', get_string('cfg_dates', 'local_alertatemprana'));
        $mform->addElement('static', 'dates_info', '', $this->course_dates_info($course));
        $mform->addElement(
            'advcheckbox',
            'usecoursedates',
            get_string('cfg_usecoursedates', 'local_alertatemprana'),
            get_string('cfg_usecoursedates_desc', 'local_alertatemprana')
        );
        $help('usecoursedates', 'cfg_usecoursedates');
        $number('grace_weeks', 'cfg_grace_weeks', 'cfg_grace_weeks_desc');
        $help('grace_weeks', 'cfg_grace_weeks');
        $mform->hideIf('grace_weeks', 'usecoursedates', 'notchecked');
        $mform->addElement(
            'advcheckbox',
            'autoreset',
            get_string('cfg_autoreset', 'local_alertatemprana'),
            get_string('cfg_autoreset_desc', 'local_alertatemprana')
        );
        $help('autoreset', 'cfg_autoreset');

        // Pesos.
        $mform->addElement('header', 'weightshdr', get_string('cfg_weights', 'local_alertatemprana'));
        $mform->addElement('static', 'weights_desc', '', get_string('cfg_weights_desc', 'local_alertatemprana'));
        foreach (config::COMPONENTS as $key) {
            $mform->addElement('text', 'w_' . $key, get_string('comp_' . $key, 'local_alertatemprana'), ['size' => 5,
                'inputmode' => 'numeric']);
            $mform->setType('w_' . $key, PARAM_INT);
            $mform->addRule('w_' . $key, null, 'numeric', null, 'client');
            $mform->addHelpButton('w_' . $key, 'comp_' . $key, 'local_alertatemprana');
            $mform->addElement('static', 'w_' . $key . '_desc', '', \html_writer::div(get_string(
                'comp_' . $key . '_desc',
                'local_alertatemprana'
            ), 'form-text text-muted'));
        }

        // Umbrales.
        $mform->addElement('header', 'thresholdshdr', get_string('cfg_thresholds', 'local_alertatemprana'));
        $number('amber', 'cfg_amber', 'cfg_amber_desc');
        $help('amber', 'cfg_amber');
        $number('red', 'cfg_red', 'cfg_red_desc');
        $help('red', 'cfg_red');
        $mform->addElement(
            'advcheckbox',
            'forcelevels',
            get_string('cfg_forcelevels', 'local_alertatemprana'),
            get_string('cfg_forcelevels_desc', 'local_alertatemprana')
        );
        $help('forcelevels', 'cfg_forcelevels');
        $number('inactive_amber', 'cfg_inactive_amber');
        $number('inactive_red', 'cfg_inactive_red');
        $mform->addElement(
            'advcheckbox',
            'inactivecap',
            get_string('cfg_inactivecap', 'local_alertatemprana'),
            get_string('cfg_inactivecap_desc', 'local_alertatemprana')
        );
        $help('inactivecap', 'cfg_inactivecap');
        $mform->hideIf('inactive_amber', 'forcelevels', 'notchecked');
        $mform->hideIf('inactive_red', 'forcelevels', 'notchecked');
        $mform->hideIf('inactivecap', 'forcelevels', 'notchecked');

        $mform->addElement(
            'advcheckbox',
            'forceperf',
            get_string('cfg_forceperf', 'local_alertatemprana'),
            get_string('cfg_forceperf_desc', 'local_alertatemprana')
        );
        $help('forceperf', 'cfg_forceperf');
        $number('perf_red', 'cfg_perf_red');
        $mform->hideIf('perf_red', 'forceperf', 'notchecked');

        $mform->addElement(
            'advcheckbox',
            'forcefail',
            get_string('cfg_forcefail', 'local_alertatemprana'),
            get_string('cfg_forcefail_desc', 'local_alertatemprana')
        );
        $help('forcefail', 'cfg_forcefail');
        $number('fail_amber', 'cfg_fail_amber');
        $number('fail_red', 'cfg_fail_red');
        $number('fail_min', 'cfg_fail_min');
        foreach (['fail_amber', 'fail_red', 'fail_min'] as $name) {
            $mform->hideIf($name, 'forcefail', 'notchecked');
        }

        // Indicadores.
        $mform->addElement('header', 'indicatorshdr', get_string('cfg_indicators', 'local_alertatemprana'));
        $number('activedays', 'cfg_activedays', 'cfg_activedays_desc');
        $help('activedays', 'cfg_activedays');
        $number('forumposts', 'cfg_forumposts', 'cfg_forumposts_desc');
        $help('forumposts', 'cfg_forumposts');
        $mform->addElement(
            'advcheckbox',
            'useweights',
            get_string('cfg_useweights', 'local_alertatemprana'),
            get_string('cfg_useweights_desc', 'local_alertatemprana')
        );
        $help('useweights', 'cfg_useweights');
        $number('appliedpct', 'cfg_appliedpct', 'cfg_appliedpct_desc');
        $help('appliedpct', 'cfg_appliedpct');
        $mform->addElement(
            'autocomplete',
            'excluded',
            get_string('cfg_excluded', 'local_alertatemprana'),
            $this->activity_options($course),
            [
            'multiple' => true,
            'noselectionstring' => get_string('cfg_excluded_none', 'local_alertatemprana'),
            ]
        );
        $mform->setType('excluded', PARAM_INT);
        $help('excluded', 'cfg_excluded');
        $mform->addElement(
            'autocomplete',
            'excludedgi',
            get_string('cfg_excludedgi', 'local_alertatemprana'),
            $this->gradeitem_options($course),
            [
            'multiple' => true,
            'noselectionstring' => get_string('cfg_excluded_none', 'local_alertatemprana'),
            ]
        );
        $mform->setType('excludedgi', PARAM_INT);
        $help('excludedgi', 'cfg_excludedgi');

        // Risk file.
        $mform->addElement('header', 'exphdr', get_string('cfg_exp', 'local_alertatemprana'));
        $mform->addElement('text', 'exp_colectivo', get_string('cfg_exp_colectivo', 'local_alertatemprana'), ['size' => 50,
            'maxlength' => 120]);
        $mform->setType('exp_colectivo', PARAM_TEXT);
        $mform->addElement('static', 'exp_colectivo_desc', '', \html_writer::div(get_string(
            'cfg_exp_colectivo_desc',
            'local_alertatemprana'
        ), 'form-text text-muted'));
        $help('exp_colectivo', 'cfg_exp_colectivo');
        $mform->addElement('text', 'exp_curso', get_string('cfg_exp_curso', 'local_alertatemprana'), ['size' => 12, 'maxlength' =>
            20]);
        $mform->setType('exp_curso', PARAM_TEXT);
        $mform->addElement('static', 'exp_curso_desc', '', \html_writer::div(get_string(
            'cfg_exp_curso_desc',
            'local_alertatemprana'
        ), 'form-text text-muted'));
        $help('exp_curso', 'cfg_exp_curso');
        $number('exp_hours', 'cfg_exp_hours', 'cfg_exp_hours_desc');
        $help('exp_hours', 'cfg_exp_hours');
        $mform->addElement(
            'autocomplete',
            'partialgi',
            get_string('cfg_partialgi', 'local_alertatemprana'),
            $this->all_gradeitem_options($course),
            [
            'multiple' => true,
            'noselectionstring' => get_string('cfg_excluded_none', 'local_alertatemprana'),
            ]
        );
        $mform->setType('partialgi', PARAM_INT);
        $help('partialgi', 'cfg_partialgi');

        // Avisos.
        $mform->addElement('header', 'alertshdr', get_string('cfg_alerts', 'local_alertatemprana'));
        $mform->addElement(
            'advcheckbox',
            'notify_teachers',
            get_string('cfg_notify_teachers', 'local_alertatemprana'),
            get_string('cfg_notify_teachers_desc', 'local_alertatemprana')
        );
        $help('notify_teachers', 'cfg_notify_teachers');
        $mform->addElement(
            'advcheckbox',
            'notify_students',
            get_string('cfg_notify_students', 'local_alertatemprana'),
            get_string('cfg_notify_students_desc', 'local_alertatemprana')
        );
        $help('notify_students', 'cfg_notify_students');
        $mform->addElement('textarea', 'studentmessage', get_string('cfg_studentmessage', 'local_alertatemprana'), ['rows' => 6,
            'cols' => 60]);
        $mform->setType('studentmessage', PARAM_TEXT);
        $mform->addElement('static', 'studentmessage_desc', '', \html_writer::div(get_string(
            'cfg_studentmessage_desc',
            'local_alertatemprana'
        ), 'form-text text-muted'));
        $mform->addElement(
            'advcheckbox',
            'notify_reviews',
            get_string('cfg_notify_reviews', 'local_alertatemprana'),
            get_string('cfg_notify_reviews_desc', 'local_alertatemprana')
        );
        $help('notify_reviews', 'cfg_notify_reviews');

        // Diagnostics.
        $mform->addElement('header', 'diaghdr', get_string('cfg_diag', 'local_alertatemprana'));
        $mform->addElement('static', 'diag_desc', '', get_string('cfg_diag_desc', 'local_alertatemprana'));
        if ($cuba) {
            $number('diag_scalemax', 'cfg_diag_scalemax', 'cfg_diag_scalemax_desc');
            $help('diag_scalemax', 'cfg_diag_scalemax');
            $number('diag_passmark', 'cfg_diag_passgrade', 'cfg_diag_passgrade_desc');
            $help('diag_passmark', 'cfg_diag_passgrade');
        } else {
            $hidden('diag_scalemax');
            $hidden('diag_passmark');
        }
        foreach (\local_alertatemprana\local\diagnostics::CHECKS as $key) {
            if ($key === 'scale' && !$cuba) {
                $mform->addElement('hidden', 'diag_scale');
                $mform->setType('diag_scale', PARAM_INT);
                continue;
            }
            $mform->addElement(
                'advcheckbox',
                'diag_' . $key,
                get_string('diag_' . $key . '_title', 'local_alertatemprana'),
                get_string('cfg_diag_check', 'local_alertatemprana')
            );
        }

        $this->add_action_buttons(false, get_string('savechanges'));
    }

    /**
     * Activities that can be excluded from the calculation.
     *
     * @param \stdClass $course
     * @return string[] cmid => label
     */
    private function activity_options(\stdClass $course): array {
        $modinfo = get_fast_modinfo($course, -1);
        $options = [];
        foreach ($modinfo->get_cms() as $cm) {
            if ($cm->deletioninprogress) {
                continue;
            }
            if ($cm->modname === 'forum' || plugin_supports('mod', $cm->modname, FEATURE_GRADE_HAS_GRADE, false)) {
                $options[$cm->id] = get_string('modulename', $cm->modname) . ': ' . $cm->get_formatted_name();
            }
        }
        return $options;
    }

    /**
     * Gradebook items (manual and from activities) that can be excluded from the calculation.
     *
     * @param \stdClass $course
     * @return string[] item id => label
     */
    private function gradeitem_options(\stdClass $course): array {
        $options = [];
        foreach (\local_alertatemprana\local\validation::counted_items((int) $course->id) as $item) {
            if (in_array($item->itemtype, ['manual', 'mod'], true) && $item->itemmodule !== 'quiz') {
                $options[$item->id] = $item->label;
            }
        }
        return $options;
    }

    /**
     * All items with a numeric grade (quizzes included).
     *
     * @param \stdClass $course
     * @return string[] item id => label
     */
    private function all_gradeitem_options(\stdClass $course): array {
        $options = [];
        foreach (\local_alertatemprana\local\validation::counted_items((int) $course->id) as $item) {
            if (in_array($item->itemtype, ['manual', 'mod'], true)) {
                $options[$item->id] = $item->label;
            }
        }
        return $options;
    }

    /**
     * Text with the start and end dates of the course (set in the course settings).
     *
     * @param \stdClass $course
     * @return string
     */
    private function course_dates_info(\stdClass $course): string {
        $fmt = fn(int $t): string => userdate($t, get_string('strftimedaydate', 'langconfig'));
        if ((int) $course->startdate <= 0) {
            return get_string('cfg_dates_none', 'local_alertatemprana');
        }
        $end = (int) $course->enddate > (int) $course->startdate ? $fmt((int) $course->enddate) : get_string(
            'cfg_dates_noend',
            'local_alertatemprana'
        );
        return get_string('cfg_dates_info', 'local_alertatemprana', (object) ['start' => $fmt((int) $course->startdate), 'end' =>
            $end]);
    }

    /**
     * Server-side validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $sum = 0;
        foreach (config::COMPONENTS as $key) {
            if ($data['w_' . $key] < 0 || $data['w_' . $key] > 100) {
                $errors['w_' . $key] = get_string('err_weightrange', 'local_alertatemprana');
            }
            $sum += max(0, (int) $data['w_' . $key]);
        }
        if ($sum <= 0) {
            $errors['w_inactivity'] = get_string('err_weightsum', 'local_alertatemprana');
        }
        if ($data['amber'] < 1 || $data['amber'] > 99) {
            $errors['amber'] = get_string('err_threshold', 'local_alertatemprana');
        }
        if ($data['red'] <= $data['amber'] || $data['red'] > 100) {
            $errors['red'] = get_string('err_redamber', 'local_alertatemprana');
        }
        if (!empty($data['forcelevels']) && $data['inactive_red'] <= $data['inactive_amber']) {
            $errors['inactive_red'] = get_string('err_inactive', 'local_alertatemprana');
        }
        if (!empty($data['forceperf']) && ($data['perf_red'] < 1 || $data['perf_red'] >= $data['passpercent'])) {
            $errors['perf_red'] = get_string('err_perfred', 'local_alertatemprana');
        }
        if (!empty($data['forcefail'])) {
            if ($data['fail_amber'] < 1 || $data['fail_amber'] > 99) {
                $errors['fail_amber'] = get_string('err_percent', 'local_alertatemprana');
            }
            if ($data['fail_red'] <= $data['fail_amber'] || $data['fail_red'] > 100) {
                $errors['fail_red'] = get_string('err_failred', 'local_alertatemprana');
            }
            if ($data['fail_min'] < 1 || $data['fail_min'] > 10) {
                $errors['fail_min'] = get_string('err_failmin', 'local_alertatemprana');
            }
        }
        if ($data['passpercent'] < 1 || $data['passpercent'] > 100) {
            $errors['passpercent'] = get_string('err_percent', 'local_alertatemprana');
        }
        // Hidden without the Cuban profile: an error there could not be seen (config keeps them coherent).
        if (!\local_alertatemprana\local\profile::is_cuba()) {
            return $errors;
        }
        if ($data['cut4'] <= $data['passpercent'] || $data['cut4'] > 99) {
            $errors['cut4'] = get_string('err_cut4', 'local_alertatemprana');
        }
        if ($data['cut5'] <= $data['cut4'] || $data['cut5'] > 100) {
            $errors['cut5'] = get_string('err_cut5', 'local_alertatemprana');
        }
        if ($data['diag_scalemax'] < 1 || $data['diag_scalemax'] > 1000) {
            $errors['diag_scalemax'] = get_string('err_scalemax', 'local_alertatemprana');
        }
        if ($data['diag_passmark'] < 0 || $data['diag_passmark'] > $data['diag_scalemax']) {
            $errors['diag_passmark'] = get_string('err_passgrade', 'local_alertatemprana');
        }
        return $errors;
    }
}
