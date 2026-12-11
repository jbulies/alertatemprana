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
 * Origen de resultados del autocompletado de usuarios: busca entre todos los usuarios activos del sitio.
 *
 * @module     local_alertatemprana/user_selector
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {getString} from 'core/str';

/**
 * Escapa un texto para mostrarlo dentro de la lista.
 *
 * @param {String} text
 * @returns {String}
 */
const escape = (text) => {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
};

/**
 * Pide al servidor los usuarios que coinciden con lo escrito.
 *
 * @param {String} selector Selector del elemento original.
 * @param {String} query Texto escrito.
 * @param {Function} success Recibe los resultados.
 * @param {Function} failure Recibe el error.
 */
export const transport = (selector, query, success, failure) => {
    if (query.trim().length < 2) {
        getString('guide_f_user_type', 'local_alertatemprana').then((text) => {
            success({users: [], more: false, hint: text});
            return text;
        }).catch(failure);
        return;
    }
    Ajax.call([{
        methodname: 'local_alertatemprana_search_users',
        args: {query: query},
    }])[0].then(success).catch(failure);
};

/**
 * Convierte la respuesta en opciones del autocompletado.
 *
 * @param {String} selector Selector del elemento original.
 * @param {Object} results Respuesta del servidor.
 * @returns {Array|String} Opciones, o un texto cuando no hay que mostrar opciones.
 */
export const processResults = (selector, results) => {
    if (results.hint) {
        return results.hint;
    }
    return results.users.map((user) => ({
        value: user.id,
        label: escape(user.fullname) + (user.identity ? ' <small class="text-muted">' + escape(user.identity) + '</small>' : ''),
    }));
};
