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
 * Follow-up form: the proposed review date follows the chosen status.
 *
 * Two weeks for any open case and one when the teacher could not talk to the student. Once the teacher changes the
 * date (or turns it off), it is theirs and is no longer moved.
 *
 * @module     local_alertatemprana/followupform
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Starts the form.
 *
 * @param {Object} cfg {days, noreplydays}
 */
export const init = (cfg) => {
    const form = document.querySelector('input[name="status"]')?.form;
    if (!form) {
        return;
    }
    const field = (part) => form.querySelector('[name="nextreview[' + part + ']"]');
    const parts = ['day', 'month', 'year', 'enabled'].map(field).filter((el) => el);
    let touched = false;
    parts.forEach((el) => el.addEventListener('change', (e) => {
        // Only a change made by the teacher counts, not the ones made here.
        if (e.isTrusted) {
            touched = true;
        }
    }));
    form.querySelectorAll('input[name="status"]').forEach((radio) => radio.addEventListener('change', () => {
        if (touched || !radio.checked || radio.value === 'resolved') {
            return;
        }
        const date = new Date();
        date.setDate(date.getDate() + (radio.value === 'noreply' ? cfg.noreplydays : cfg.days));
        const values = {day: date.getDate(), month: date.getMonth() + 1, year: date.getFullYear()};
        Object.keys(values).forEach((part) => {
            const el = field(part);
            if (el && el.querySelector('option[value="' + values[part] + '"]')) {
                el.value = String(values[part]);
                el.dispatchEvent(new Event('change'));
            }
        });
    }));
};
