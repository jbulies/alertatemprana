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

namespace local_alertatemprana\admin;

use local_alertatemprana\local\decisiontable;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/adminlib.php');

/**
 * Ajuste de las tablas de decisiones: muestra las de por defecto para poder editarlas y comprueba el formato.
 *
 * Si el texto guardado es igual al de por defecto se guarda vacío: así, si una versión del plugin corrige una tabla,
 * el cambio llega a los sitios que no las han modificado.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_decisiontables extends \admin_setting_configtextarea {
    /**
     * Constructor.
     */
    public function __construct() {
        parent::__construct(
            'local_alertatemprana/' . decisiontable::SETTING,
            get_string('decisiontables', 'local_alertatemprana'),
            get_string('decisiontables_desc', 'local_alertatemprana'),
            '',
            PARAM_RAW,
            80,
            16
        );
    }

    /**
     * Valor actual (las tablas por defecto si no se cambiaron).
     *
     * @return string
     */
    public function get_setting() {
        $value = parent::get_setting();
        return $value === null || trim((string) $value) === '' ? decisiontable::DEFAULT : $value;
    }

    /**
     * Comprueba el formato de cada línea.
     *
     * @param string $data
     * @return true|string
     */
    public function validate($data) {
        [, $errors] = decisiontable::parse((string) $data);
        return $errors ? get_string('decisiontables_err', 'local_alertatemprana', implode(', ', $errors)) : true;
    }

    /**
     * Guarda (vacío si coincide con las tablas por defecto).
     *
     * @param string $data
     * @return string Error o cadena vacía.
     */
    public function write_setting($data) {
        $normalize = fn($t) => trim(str_replace("\r\n", "\n", (string) $t));
        if ($normalize($data) === $normalize(decisiontable::DEFAULT)) {
            $data = '';
        } else {
            $valid = $this->validate($data);
            if ($valid !== true) {
                return $valid;
            }
        }
        decisiontable::reset();
        return $this->config_write($this->name, $data) ? '' : get_string('errorsetting', 'admin');
    }
}
