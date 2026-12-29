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
 * Admin settings of Early warning (default values for the whole site).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Global report: students at risk in all the courses (for whoever has the viewglobal permission).
$ADMIN->add('reports', new admin_externalpage(
    'local_alertatemprana_global',
    get_string('global_title', 'local_alertatemprana'),
    new moodle_url('/local/alertatemprana/global.php'),
    'local/alertatemprana:viewglobal'
));
// Year coordinators and class tutors.
$ADMIN->add('reports', new admin_externalpage(
    'local_alertatemprana_guides',
    get_string('guides_title', 'local_alertatemprana'),
    new moodle_url('/local/alertatemprana/guides.php'),
    'local/alertatemprana:manageguides'
));
// Recesses: suspend and resume the classes.
$ADMIN->add('reports', new admin_externalpage(
    'local_alertatemprana_recess',
    get_string('recess_title', 'local_alertatemprana'),
    new moodle_url('/local/alertatemprana/recess.php'),
    'local/alertatemprana:managerecess'
));
// Plugin usage per person (with usage tracking enabled).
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
        // Institutional profile: the parts specific to Cuban medical education. Choosing it counts as confirmed.
        $profile = new admin_setting_configselect(
            'local_alertatemprana/profile',
            get_string('set_profile', 'local_alertatemprana'),
            get_string('set_profile_desc', 'local_alertatemprana'),
            \local_alertatemprana\local\profile::GENERAL,
            [
                \local_alertatemprana\local\profile::GENERAL => get_string('profile_general', 'local_alertatemprana'),
                \local_alertatemprana\local\profile::CUBA => get_string('profile_cuba', 'local_alertatemprana'),
            ]
        );
        $profile->set_updatedcallback([\local_alertatemprana\local\profile::class, 'confirm']);
        $settings->add($profile);
        // With the Cuban profile, the terms (brigada, profesor guía, jefe de año) are imported separately. The links are always
        // there, because a new version can bring more terms; the notice stands out while there are any to import.
        if (
            \local_alertatemprana\local\profile::is_cuba()
            && is_readable(\local_alertatemprana\local\profile::cuban_terms_file())
        ) {
            $pending = count(\local_alertatemprana\local\profile::cuban_terms_pending());
            $terms = get_string('set_cubanterms', 'local_alertatemprana', (object) [
                'download' => (new moodle_url('/local/alertatemprana/terms.php'))->out(),
                // Like Moodle's own "Import custom strings" button: refresh the language pack copy first, so that
                // the strings added by the last upgrade are found, then open the import.
                'import' => (new moodle_url('/admin/tool/customlang/index.php', [
                    'action' => 'checkout', 'lng' => 'es', 'next' => 'import', 'sesskey' => sesskey(),
                ]))->out(),
            ]);
            if ($pending) {
                $terms = html_writer::tag('strong', get_string('set_cubanterms_pending', 'local_alertatemprana', $pending)) .
                    ' ' . $terms;
            }
            $settings->add(new admin_setting_heading(
                'local_alertatemprana/cubanterms',
                '',
                html_writer::div($terms, $pending ? 'alert alert-warning' : 'form-text text-muted mb-3')
            ));
        }
        $settings->add(new admin_setting_configcheckbox(
            'local_alertatemprana/enabledbydefault',
            get_string('set_enabledbydefault', 'local_alertatemprana'),
            get_string('set_enabledbydefault_desc', 'local_alertatemprana'),
            1
        ));
        // Enabling by categories: the courses of each chosen category and of all its subcategories.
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
        // Usage tracking: when enabled, the start date is stored; when disabled, what was tracked is deleted.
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
            '',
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
        // Decision tables of the exams with grades per question from 2 to 5 (question analysis).
        $settings->add(new admin_setting_heading(
            'local_alertatemprana/qaheading',
            get_string('h_qa', 'local_alertatemprana'),
            ''
        ));
        $settings->add(new \local_alertatemprana\admin\setting_decisiontables());
        $settings->hide_if('local_alertatemprana/qaheading', 'local_alertatemprana/profile', 'neq', 'cuba');
        $settings->hide_if('local_alertatemprana/decisiontables', 'local_alertatemprana/profile', 'neq', 'cuba');
    }
}
