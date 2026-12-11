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

use core\hook\navigation\primary_extend;
use core\hook\navigation\secondary_extend;
use core_course\hook\after_form_definition;
use core_course\hook\before_course_deleted;
use core_course\hook\after_form_submission;
use local_alertatemprana\local\config;
use core\navigation\views\secondary;

/**
 * Callbacks de hooks de Moodle.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Mantiene la pestaña "Alerta temprana" visible en la navegación secundaria del curso.
     *
     * Moodle muestra como máximo 5 pestañas y manda el resto al menú "Más". Si el administrador
     * eligió la opción "pestaña visible" (valor por defecto), la pestaña se coloca en la 5.ª posición
     * y la última pestaña estándar pasa al menú "Más".
     *
     * @param secondary_extend $hook
     */
    public static function secondary_extend(secondary_extend $hook): void {
        if ((get_config('local_alertatemprana', 'tabposition') ?: 'tab') !== 'tab') {
            return;
        }
        $secondary = $hook->get_secondaryview();
        $node = $secondary->get('alertatemprana');
        if (!$node) {
            return;
        }
        $keys = $secondary->children->get_key_list();
        $position = array_search('alertatemprana', $keys, true);
        $max = secondary::MAX_DISPLAYED_NAV_NODES;
        if ($position === false || $position < $max) {
            return; // Ya es visible.
        }
        $node->remove();
        $secondary->add_node($node, $keys[$max - 1]);
    }

    /**
     * Añade al formulario de ajustes del curso (y al de creación) el interruptor para activar o desactivar Alerta temprana.
     *
     * @param after_form_definition $hook
     */
    public static function course_form_definition(after_form_definition $hook): void {
        $mform = $hook->mform;
        // El curso que se edita, del propio formulario: al definirse, sus campos aún no tienen los datos del curso (el id
        // salía vacío y la casilla mostraba el valor de un curso nuevo, de modo que guardar los ajustes del curso
        // desactivaba Alerta temprana sin que nadie tocara la casilla).
        $course = self::form_course($hook);
        $courseid = $course && !empty($course->id) ? (int) $course->id : 0;
        if ($courseid && !has_capability('local/alertatemprana:configure', \context_course::instance($courseid))) {
            return;
        }
        $mform->addElement('header', 'local_alertatemprana_header', get_string('pluginname', 'local_alertatemprana'));
        $mform->addElement(
            'advcheckbox',
            'local_alertatemprana_enabled',
            get_string('cfg_enabled', 'local_alertatemprana'),
            get_string('course_form_desc', 'local_alertatemprana')
        );
        $mform->setDefault(
            'local_alertatemprana_enabled',
            (int) ($courseid ? config::is_enabled($courseid) : self::new_course_default($mform, $course))
        );
        $mform->setExpanded('local_alertatemprana_header', false);
    }

    /**
     * El curso del formulario de ajustes del curso (null si todavía no hay ninguno, al crearlo).
     *
     * @param after_form_definition $hook
     * @return \stdClass|null
     */
    private static function form_course(after_form_definition $hook): ?\stdClass {
        try {
            $course = $hook->formwrapper->get_course();
        } catch (\Throwable $e) {
            return null;
        }
        return is_object($course) ? $course : null;
    }

    /**
     * Valor por defecto para un curso nuevo según la categoría en la que se crea.
     *
     * @param \MoodleQuickForm $mform
     * @param \stdClass|null $course Curso del formulario, si ya trae la categoría.
     * @return bool
     */
    private static function new_course_default(\MoodleQuickForm $mform, ?\stdClass $course = null): bool {
        if (config::enabled_by_default()) {
            return true;
        }
        $category = !empty($course->category) ? $course->category
            : ($mform->elementExists('category') ? $mform->getElementValue('category') : 0);
        if (is_array($category)) {
            $category = reset($category);
        }
        return config::category_default((int) ($category ?: optional_param('category', 0, PARAM_INT)));
    }

    /**
     * Guarda el interruptor al crear o editar un curso.
     *
     * @param after_form_submission $hook
     */
    public static function course_form_submission(after_form_submission $hook): void {
        $data = $hook->get_data();
        if (!isset($data->local_alertatemprana_enabled) || empty($data->id)) {
            return; // El campo no se mostró (por ejemplo, el usuario no tiene permiso para configurar).
        }
        if (!$hook->isnewcourse && !has_capability('local/alertatemprana:configure', \context_course::instance((int) $data->id))) {
            return;
        }
        // Guardar los ajustes del curso solo cambia Alerta temprana si alguien cambió la casilla.
        if (!$hook->isnewcourse && (bool) $data->local_alertatemprana_enabled === config::is_enabled((int) $data->id)) {
            return;
        }
        config::set_enabled((int) $data->id, (bool) $data->local_alertatemprana_enabled);
    }

    /**
     * «Alerta temprana» en la barra superior para profesores guía, jefes de año y quien nombra guías.
     *
     * Así el guía llega a su brigada aunque no esté matriculado en ninguno de sus cursos.
     *
     * @param primary_extend $hook
     */
    public static function primary_extend(primary_extend $hook): void {
        global $USER;
        if (!isloggedin() || isguestuser() || during_initial_install()) {
            return;
        }
        try {
            // Un solo acceso con el nombre del papel más alto: gestor, jefe de año («Mi año») o guía («Mi brigada»).
            $label = \local_alertatemprana\local\guides::nav_label();
        } catch (\Throwable $e) {
            // Antes de actualizar la base de datos la tabla puede no existir todavía.
            return;
        }
        if ($label === '') {
            return;
        }
        $hook->get_primaryview()->add(
            $label,
            new \moodle_url('/local/alertatemprana/mybrigades.php'),
            \navigation_node::TYPE_CUSTOM,
            null,
            'local_alertatemprana_mybrigades'
        );
    }

    /**
     * Antes de borrar un curso: se guarda el cierre de sus estudiantes en el historial (el historial es del estudiante y
     * sobrevive al curso). Nunca impide el borrado.
     *
     * @param before_course_deleted $hook
     */
    public static function before_course_deleted(before_course_deleted $hook): void {
        try {
            \local_alertatemprana\local\history::capture($hook->course, true);
        } catch (\Throwable $e) {
            debugging('local_alertatemprana: historial no guardado antes de borrar el curso: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
