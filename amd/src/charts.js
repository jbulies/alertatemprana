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
 * Numeric chart axes from 0.
 *
 * Moodle passes the axis minimum to Chart.js in a format that Chart.js 4 ignores, and line charts started
 * at the lowest value of the data, which exaggerates rises and falls. Here Chart.js is asked to start numeric
 * axes at 0 (negative values are still shown).
 *
 * @module     local_alertatemprana/charts
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Chart from 'core/chartjs';

/**
 * Axes from 0 for the charts drawn from now on and for those already drawn on the page.
 */
export const init = () => {
    Chart.defaults.scales.linear.beginAtZero = true;
    Object.values(Chart.instances).forEach((chart) => {
        if (!chart.canvas || !chart.canvas.closest('.lat-chart')) {
            return;
        }
        let changed = false;
        Object.values(chart.scales).forEach((scale) => {
            const options = chart.options.scales[scale.id];
            if (scale.type === 'linear' && options && !options.beginAtZero) {
                options.beginAtZero = true;
                changed = true;
            }
        });
        if (changed) {
            chart.update();
        }
    });
};
