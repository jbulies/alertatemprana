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

namespace local_alertatemprana\local;

/**
 * La ayuda en tres bloques según el papel: profesor (desde un curso), profesor guía y jefe de año, y administración.
 * Cada usuario ve solo los bloques de los papeles que tiene; se abre en el del lugar desde el que entró.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helpviews {
    /** @var string Bloque del profesor guía y el jefe de año. */
    public const GUIDE = 'guide';
    /** @var string Bloque de la administración. */
    public const ADMIN = 'admin';

    /**
     * Bloques de ayuda fuera de los cursos que puede ver el usuario.
     *
     * @return bool[] guide, admin
     */
    public static function available(): array {
        global $USER;
        $all = guides::can_view_all() || guides::can_manage_all();
        return [
            self::GUIDE => $all || guides::active((int) $USER->id) || guides::manageable_categories(),
            self::ADMIN => $all || has_capability('moodle/site:config', \context_system::instance()),
        ];
    }

    /** @var string[] Idiomas en los que existen los manuales de ayuda. */
    public const LANGUAGES = ['en', 'es', 'pt'];

    /**
     * Plantilla del manual en el idioma del usuario: el suyo o el idioma del que deriva (es_mx usa el español); si el
     * manual no existe en ese idioma, en inglés, como el resto de Moodle.
     *
     * @param string $base Nombre sin idioma: help, help_guide o help_admin.
     * @return string Nombre completo de la plantilla.
     */
    public static function template(string $base): string {
        $chain = get_string_manager()->get_language_dependencies(current_language());
        return 'local_alertatemprana/' . $base . '_' . self::language($chain);
    }

    /**
     * Idioma del manual para una cadena de idiomas de Moodle (del más general al más concreto, como la devuelve
     * get_language_dependencies): el más concreto que tenga manual; si ninguno, el inglés.
     *
     * @param string[] $chain Por ejemplo ['es', 'es_mx'].
     * @return string en, es o pt.
     */
    public static function language(array $chain): string {
        foreach (array_reverse($chain) as $lang) {
            if (in_array($lang, self::LANGUAGES, true)) {
                return $lang;
            }
        }
        return 'en';
    }

    /**
     * Botones para cambiar de bloque. Solo se muestran si hay más de uno. Dentro de un curso, todos los bloques se
     * ven en la pestaña Ayuda del curso, sin salir de él.
     *
     * @param string $current teacher, guide o admin.
     * @param int $courseid Curso desde el que se ve la ayuda (0 = fuera de un curso).
     * @param array $keep Parámetros que se conservan fuera de un curso (página de origen).
     * @return array ['roles' => [...], 'hasroles' => bool]
     */
    public static function roles(string $current, int $courseid = 0, array $keep = []): array {
        $roles = [];
        if ($courseid) {
            $roles[] = ['label' => get_string('help_for_teacher', 'local_alertatemprana'),
                'url' => helper::url($courseid, 'help')->out(false), 'active' => $current === 'teacher'];
        }
        foreach (self::available() as $key => $can) {
            if ($can) {
                $url = $courseid ? helper::url($courseid, 'help', ['for' => $key])
                    : new \moodle_url('/local/alertatemprana/help.php', ['for' => $key] + $keep);
                $roles[] = ['label' => get_string('help_for_' . $key, 'local_alertatemprana'),
                    'url' => $url->out(false), 'active' => $current === $key];
            }
        }
        return ['roles' => $roles, 'hasroles' => count($roles) > 1];
    }

    /**
     * Datos de la ayuda del profesor guía y el jefe de año.
     *
     * @return array
     */
    public static function guide(): array {
        global $USER;
        $iscoordinator = false;
        foreach (guides::active((int) $USER->id) as $a) {
            $iscoordinator = $iscoordinator || $a->role === guides::ROLE_COORDINATOR;
        }
        $mode = guides::grades_mode();
        return [
            'grace' => guides::grace_days(),
            'gradeslevels' => $mode === 'levels',
            'gradesfailed' => $mode === 'failed',
            'gradesall' => $mode === 'all',
            'digest' => digest::enabled(),
            'iscoordinator' => $iscoordinator,
            'huburl' => (new \moodle_url('/local/alertatemprana/mybrigades.php'))->out(false),
            'prefsurl' => (new \moodle_url('/message/notificationpreferences.php'))->out(false),
        ];
    }

    /**
     * Datos de la ayuda de la administración.
     *
     * @return array
     */
    public static function admin(): array {
        $source = brigades::setting();
        $mode = guides::grades_mode();
        $system = \context_system::instance();
        return [
            'grace' => guides::grace_days(),
            'historydays' => history::REFRESH_DAYS,
            'digest' => digest::enabled(),
            'sitedigest' => sitedigest::enabled(),
            'usage' => usage::enabled(),
            'usageurl' => (new \moodle_url('/local/alertatemprana/usage.php'))->out(false),
            'sourceauto' => $source === brigades::SOURCE_AUTO,
            'sourcecohorts' => $source === brigades::SOURCE_COHORTS,
            'sourcegroups' => $source === brigades::SOURCE_GROUPS,
            'gradeslevels' => $mode === 'levels',
            'gradesfailed' => $mode === 'failed',
            'gradesall' => $mode === 'all',
            'canconfig' => has_capability('moodle/site:config', $system),
            'settingsurl' => (new \moodle_url('/admin/settings.php', ['section' => 'local_alertatemprana']))->out(false),
            'guidesurl' => (new \moodle_url('/local/alertatemprana/guides.php'))->out(false),
            'globalurl' => (new \moodle_url('/local/alertatemprana/mybrigades.php', ['tab' => 'all']))->out(false),
            'cohortsurl' => (new \moodle_url('/cohort/index.php', ['contextid' => $system->id, 'showall' => 1]))->out(false),
            'tasksurl' => (new \moodle_url('/admin/tool/task/scheduledtasks.php'))->out(false),
            'permissionsurl' => (new \moodle_url('/admin/roles/manage.php'))->out(false),
        ];
    }
}
