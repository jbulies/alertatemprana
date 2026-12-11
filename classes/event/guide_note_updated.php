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

namespace local_alertatemprana\event;

/**
 * El profesor guía o el jefe de año corrigió su nota sobre un estudiante (en las primeras 24 horas).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guide_note_updated extends \core\event\base {
    /**
     * Datos fijos del evento.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'local_alertatemprana_gnote';
    }

    /**
     * Nombre del evento.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_guide_note_updated', 'local_alertatemprana');
    }

    /**
     * Descripción (en inglés, como las de Moodle).
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' corrected the tutor note with id '$this->objectid' about the student with id "
            . "'$this->relateduserid'.";
    }

    /**
     * Enlace a la historia del estudiante.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/local/alertatemprana/global.php', ['userid' => $this->relateduserid]);
    }

    /**
     * Comprobaciones al crear el evento.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('relateduserid must be set.');
        }
    }
}
