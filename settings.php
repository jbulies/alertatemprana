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

/**
 * Admin settings of Alerta temprana (valores por defecto para todo el sitio).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Informe global: estudiantes en riesgo en todos los cursos (para quien tenga el permiso viewglobal).
$ADMIN->add('reports', new admin_externalpage(
    'local_alertatemprana_global',
    get_string('global_title', 'local_alertatemprana'),
    new moodle_url('/local/alertatemprana/global.php'),
    'local/alertatemprana:viewglobal'
));
// Jefes de año y profesores guía.
$ADMIN->add('reports', new admin_externalpage(
    'local_alertatemprana_guides',
    get_string('guides_title', 'local_alertatemprana'),
    new moodle_url('/local/alertatemprana/guides.php'),
    'local/alertatemprana:manageguides'
));
// Uso del plugin por persona (con la medición del uso activada).
$ADMIN->add('reports', new admin_externalpage(
    'local_alertatemprana_usage',
    get_string('usage_title', 'local_alertatemprana'),
    new moodle_url('/local/alertatemprana/usage.php'),
    'local/alertatemprana:viewusage'
));

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_alertatemprana', get_string('pluginname', 'local_alertatemprana'));
    $ADMIN->add('localplugins', $settings);

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_configcheckbox(
            'local_alertatemprana/enabledbydefault',
            get_string('set_enabledbydefault', 'local_alertatemprana'),
            get_string('set_enabledbydefault_desc', 'local_alertatemprana'),
            1
        ));
        // Activación por categorías: los cursos de cada categoría elegida y de todas sus subcategorías.
        $settings->add(new admin_setting_configmultiselect(
            'local_alertatemprana/enabledcategories',
            get_string('set_enabledcategories', 'local_alertatemprana'),
            get_string('set_enabledcategories_desc', 'local_alertatemprana'),
            [],
            core_course_category::make_categories_list('', 0, ' / ')
        ));
        $settings->hide_if('local_alertatemprana/enabledcategories', 'local_alertatemprana/enabledbydefault', 'checked');
        $settings->add(new admin_setting_configselect(
            'local_alertatemprana/tabposition',
            get_string('set_tabposition', 'local_alertatemprana'),
            get_string('set_tabposition_desc', 'local_alertatemprana'),
            'tab',
            [
                'tab' => get_string('set_tabposition_tab', 'local_alertatemprana'),
                'more' => get_string('set_tabposition_more', 'local_alertatemprana'),
            ]
        ));
        $settings->add(new admin_setting_configselect(
            'local_alertatemprana/groupsource',
            get_string('set_groupsource', 'local_alertatemprana'),
            get_string('set_groupsource_desc', 'local_alertatemprana'),
            'auto',
            [
                'auto' => get_string('set_groupsource_auto', 'local_alertatemprana'),
                'cohorts' => get_string('set_groupsource_cohorts', 'local_alertatemprana'),
                'groups' => get_string('set_groupsource_groups', 'local_alertatemprana'),
            ]
        ));
        $settings->add(new admin_setting_configselect(
            'local_alertatemprana/guidegrades',
            get_string('set_guidegrades', 'local_alertatemprana'),
            get_string('set_guidegrades_desc', 'local_alertatemprana'),
            'failed',
            [
                'levels' => get_string('set_guidegrades_levels', 'local_alertatemprana'),
                'failed' => get_string('set_guidegrades_failed', 'local_alertatemprana'),
                'all' => get_string('set_guidegrades_all', 'local_alertatemprana'),
            ]
        ));
        $settings->add(new admin_setting_configtext(
            'local_alertatemprana/guidegrace',
            get_string('set_guidegrace', 'local_alertatemprana'),
            get_string('set_guidegrace_desc', 'local_alertatemprana'),
            15,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_alertatemprana/guideriskalert',
            get_string('set_guideriskalert', 'local_alertatemprana'),
            get_string('set_guideriskalert_desc', 'local_alertatemprana'),
            0
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_alertatemprana/guidedigest',
            get_string('set_guidedigest', 'local_alertatemprana'),
            get_string('set_guidedigest_desc', 'local_alertatemprana'),
            1
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_alertatemprana/digestnames',
            get_string('set_digestnames', 'local_alertatemprana'),
            get_string('set_digestnames_desc', 'local_alertatemprana'),
            1
        ));
        $settings->hide_if('local_alertatemprana/digestnames', 'local_alertatemprana/guidedigest');
        $settings->add(new admin_setting_configcheckbox(
            'local_alertatemprana/sitedigest',
            get_string('set_sitedigest', 'local_alertatemprana'),
            get_string('set_sitedigest_desc', 'local_alertatemprana'),
            1
        ));
        // Medición del uso: al activarla se guarda desde cuándo; al desactivarla se borra lo medido.
        $usagetracking = new admin_setting_configcheckbox(
            'local_alertatemprana/usagetracking',
            get_string('set_usagetracking', 'local_alertatemprana'),
            get_string(
                'set_usagetracking_desc',
                'local_alertatemprana',
                (new moodle_url('/local/alertatemprana/usage.php'))->out()
            ),
            0
        );
        $usagetracking->set_updatedcallback([\local_alertatemprana\local\usage::class, 'setting_changed']);
        $settings->add($usagetracking);
        $settings->add(new admin_setting_configtext(
            'local_alertatemprana/retentiondays',
            get_string('set_retentiondays', 'local_alertatemprana'),
            get_string('set_retentiondays_desc', 'local_alertatemprana'),
            400,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configtext(
            'local_alertatemprana/historyyears',
            get_string('set_historyyears', 'local_alertatemprana'),
            get_string('set_historyyears_desc', 'local_alertatemprana'),
            0,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_alertatemprana/teacherhistory',
            get_string('set_teacherhistory', 'local_alertatemprana'),
            get_string('set_teacherhistory_desc', 'local_alertatemprana'),
            0
        ));

        $settings->add(new admin_setting_configtext(
            'local_alertatemprana/facultyname',
            get_string('set_facultyname', 'local_alertatemprana'),
            get_string('set_facultyname_desc', 'local_alertatemprana'),
            get_string('exp_faculty_default', 'local_alertatemprana'),
            PARAM_TEXT
        ));

        $settings->add(new admin_setting_heading(
            'local_alertatemprana/defaultshdr',
            get_string('set_defaultshdr', 'local_alertatemprana'),
            get_string('set_defaultshdr_desc', 'local_alertatemprana')
        ));
        $defaults = [
            'default_window' => 14,
            'default_activedays' => 4,
            'default_passpercent' => 60,
            'default_amber' => 35,
            'default_red' => 60,
            'default_inactive_amber' => 7,
            'default_inactive_red' => 14,
        ];
        $settings->add(new admin_setting_configcheckbox(
            'local_alertatemprana/default_inactivecap',
            get_string('cfg_inactivecap', 'local_alertatemprana'),
            get_string('set_default_inactivecap_desc', 'local_alertatemprana'),
            1
        ));
        foreach ($defaults as $name => $value) {
            $settings->add(new admin_setting_configtext(
                'local_alertatemprana/' . $name,
                get_string('set_' . $name, 'local_alertatemprana'),
                get_string('set_' . $name . '_desc', 'local_alertatemprana'),
                $value,
                PARAM_INT
            ));
        }
        // Tablas de decisiones de los exámenes con notas por pregunta de 2 a 5 (análisis por pregunta).
        $settings->add(new admin_setting_heading(
            'local_alertatemprana/qaheading',
            get_string('h_qa', 'local_alertatemprana'),
            ''
        ));
        $settings->add(new \local_alertatemprana\admin\setting_decisiontables());
    }
}
