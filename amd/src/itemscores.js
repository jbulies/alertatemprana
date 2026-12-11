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
 * Planilla de notas por pregunta: escribir hacia abajo, pegar desde una hoja de cálculo y guardar solo.
 *
 * Cada casilla se copia primero en el navegador (localStorage) y después se envía al servidor, agrupada con las que se
 * escribieron a la vez. Si se recarga la página, se cierra por error o se va la conexión, lo pendiente se reenvía al
 * volver: lo escrito no se pierde.
 *
 * @module     local_alertatemprana/itemscores
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {getStrings} from 'core/str';

/** @var {Number} Espera antes de enviar (ms): agrupa lo que se escribe seguido. */
const DELAY = 700;

/** @var {Number} Reintento sin conexión (ms). */
const RETRY = 10000;

/** @var {Number} Casillas como máximo por envío. */
const BATCH = 500;

/**
 * Configuración del examen: número de preguntas, escala y máximos.
 */
export const initSetup = () => {
    const form = document.getElementById('lat-qs-setup');
    if (!form) {
        return;
    }
    const numq = form.querySelector('#lat-numq');
    const rows = form.querySelectorAll('[data-lat-qrow]');
    const quick = form.querySelectorAll('[data-lat-numq]');
    const original = parseInt(numq.value, 10);
    const showRows = () => {
        const n = parseInt(numq.value, 10) || 0;
        rows.forEach((row) => {
            row.hidden = parseInt(row.dataset.latQrow, 10) > n;
        });
        quick.forEach((b) => {
            const active = parseInt(b.dataset.latNumq, 10) === n;
            b.classList.toggle('btn-primary', active);
            b.classList.toggle('btn-outline-primary', !active);
            b.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    };
    quick.forEach((b) => b.addEventListener('click', () => {
        numq.value = b.dataset.latNumq;
        showRows();
    }));
    numq.addEventListener('input', showRows);
    const toggleScale = () => {
        const points = form.querySelector('#lat-scale-points').checked;
        form.querySelectorAll('.lat-qs-points-only').forEach((el) => {
            el.hidden = !points;
        });
    };
    form.querySelectorAll('input[name="scale"]').forEach((r) => r.addEventListener('change', toggleScale));
    const maxall = form.querySelector('#lat-maxall');
    maxall.addEventListener('input', () => {
        form.querySelectorAll('.lat-qs-max').forEach((input) => {
            input.value = maxall.value;
        });
    });
    // Reducir preguntas borra las notas de las que sobran: se pide confirmación con el diálogo de Moodle.
    form.addEventListener('submit', (e) => {
        if (form.dataset.confirmed === '1' || form.dataset.hasscores !== '1' || parseInt(numq.value, 10) >= original) {
            return;
        }
        e.preventDefault();
        getStrings([
            {key: 'qs_setup_edit', component: 'local_alertatemprana'},
            {key: 'qs_confirm_reduce', component: 'local_alertatemprana'},
            {key: 'savechanges', component: 'core'},
        ]).then(([title, question, save]) => Notification.saveCancelPromise(title, question, save)).then(() => {
            form.dataset.confirmed = '1';
            form.submit();
            return null;
        }).catch(() => null);
    });
    showRows();
    toggleScale();
};

/**
 * Planilla de notas.
 *
 * @param {Object} cfg courseid, itemid, examid, grades (escala 2 a 5), max (máximo de cada pregunta), table (tabla de
 *     decisiones para este número de preguntas, o null).
 */
export const initGrid = (cfg) => {
    const grid = document.getElementById('lat-qs-grid');
    if (!grid) {
        return;
    }
    // La planilla arranca ya, sin esperar a los textos (en un servidor lento tardan): lo que se escriba desde el primer
    // momento se guarda. Los textos se completan cuando llegan.
    const keys = ['saved', 'saving', 'pending', 'offline', 'error', 'count', 'outside', 'collective', 'mismatch',
        'invalidgrade', 'invalidpoints'];
    const str = {};
    const refresh = start(cfg, grid, str);
    getStrings([
        'qs_status_saved', 'qs_status_saving', 'qs_status_pending', 'qs_status_offline', 'qs_status_error',
        'qs_count', 'qs_outside', 'qs_collective', 'qs_mismatch_title', 'qs_invalid_grade', 'qs_invalid_points',
    ].map((key) => ({key, component: 'local_alertatemprana'}))).then((list) => {
        keys.forEach((k, i) => {
            str[k] = list[i];
        });
        refresh();
        return list;
    }).catch(() => null);
};

/**
 * Pone en marcha la planilla.
 *
 * @param {Object} cfg
 * @param {HTMLElement} grid
 * @param {Object} str Textos (se completan después; mientras tanto, sin texto).
 * @returns {Function} Vuelve a pintar los textos cuando llegan.
 */
const start = (cfg, grid, str) => {
    const tbody = grid.tBodies[0];
    const status = document.getElementById('lat-qs-status');
    const counter = document.getElementById('lat-qs-count');
    const storageKey = 'lat-qs-' + cfg.examid;
    const viewKey = 'lat-qs-view-' + cfg.examid;
    const numq = cfg.max.length;
    const pending = new Map();
    let inflight = false;
    let timer = null;
    let failed = false;

    /**
     * Texto con marcadores {$a->x} o {$a}.
     *
     * @param {String} text
     * @param {Object|String|Number} a
     * @returns {String}
     */
    const fill = (text, a) => (typeof a === 'object'
        ? (text || '').replace(/\{\$a->(\w+)\}/g, (m, k) => a[k])
        : (text || '').replace('{$a}', a));

    const setStatus = (state) => {
        status.dataset.state = state;
        // Hasta que llegan los textos se conserva el que trae la página.
        if (str[state] !== undefined) {
            status.textContent = state === 'pending' ? fill(str.pending, pending.size) : str[state];
        }
    };

    const store = () => {
        try {
            if (pending.size) {
                window.localStorage.setItem(storageKey, JSON.stringify(Object.fromEntries(pending)));
            } else {
                window.localStorage.removeItem(storageKey);
            }
        } catch (e) {
            // Navegador sin almacenamiento: se envía igual.
        }
    };

    /**
     * Valida lo escrito en una casilla.
     *
     * @param {String} raw
     * @param {Number} q Pregunta (1, 2...).
     * @returns {Boolean}
     */
    const valid = (raw, q) => {
        const v = raw.trim().replace(',', '.');
        if (v === '') {
            return true;
        }
        if (!/^\d{1,4}(\.\d{1,2})?$/.test(v)) {
            return false;
        }
        const n = parseFloat(v);
        if (cfg.grades) {
            return Number.isInteger(n) && n >= 2 && n <= 5;
        }
        return n >= 0 && n <= cfg.max[q - 1] + 1e-9;
    };

    const inputs = (row) => Array.from(row.querySelectorAll('.lat-qs-in'));

    /**
     * Calificación según la tabla de decisiones.
     *
     * @param {Number[]} grades
     * @returns {Object|null} {grades, collective, options (notas que puede dar el colectivo), intable}
     */
    const byTable = (grades) => {
        if (!cfg.table) {
            return null;
        }
        const key = grades.slice().sort((a, b) => b - a).join('-');
        const entry = cfg.table.combos[key];
        if (entry) {
            return {
                grades: entry.grades,
                collective: entry.collective,
                options: entry.options || entry.grades,
                intable: true,
            };
        }
        const twos = grades.filter((g) => g === 2).length;
        if (cfg.table.mal !== null && twos >= cfg.table.mal) {
            return {grades: [2], collective: false, options: [2], intable: true};
        }
        return {grades: [], collective: true, options: [], intable: false};
    };

    /**
     * Recalcula la suma o la nota según la tabla de una fila y la compara con el libro.
     *
     * @param {HTMLElement} row
     */
    const compute = (row) => {
        const cells = inputs(row);
        const values = cells.map((i) => i.value.trim().replace(',', '.'));
        const filled = values.filter((v) => v !== '').length;
        const ok = cells.every((i) => !i.classList.contains('is-invalid'));
        const complete = filled === numq && ok;
        row.classList.toggle('lat-qs-partial', filled > 0 && !complete);
        let state = 'empty';
        if (complete) {
            state = 'complete';
        } else if (filled) {
            state = 'partial';
        }
        row.dataset.state = state;
        let mismatch = false;
        const sum = row.querySelector('.lat-qs-sum');
        if (sum) {
            const total = cfg.max.reduce((a, b) => a + b, 0);
            sum.textContent = complete
                ? (Math.round(values.reduce((a, v) => a + parseFloat(v), 0) * 100) / 100) + ' / ' + total : '';
        }
        const cell = row.querySelector('.lat-qs-table');
        if (cell) {
            cell.textContent = '';
            cell.title = '';
            if (complete) {
                const r = byTable(values.map((v) => parseInt(v, 10)));
                if (!r.intable) {
                    cell.textContent = str.outside || '—';
                } else {
                    cell.textContent = r.grades.join(' / ') + (r.collective ? ' *' : '');
                    if (r.collective) {
                        cell.title = str.collective || '';
                    }
                    const book = parseInt(row.dataset.bookcat, 10);
                    mismatch = !isNaN(book) && !r.options.includes(book);
                }
            }
        }
        row.classList.toggle('lat-qs-mismatch', mismatch);
        row.title = mismatch ? (str.mismatch || '') : '';
    };

    const visibleRows = () => Array.from(tbody.rows).filter((r) => !r.hidden);

    const renumber = () => {
        const rows = visibleRows();
        rows.forEach((r, i) => {
            r.querySelector('.lat-qs-n').textContent = i + 1;
        });
        const done = rows.filter((r) => r.dataset.state === 'complete').length;
        counter.textContent = fill(str.count, {done: done, total: rows.length});
    };

    const flush = () => {
        clearTimeout(timer);
        if (inflight || !pending.size) {
            if (!pending.size && !inflight) {
                setStatus(failed ? 'error' : 'saved');
            }
            return;
        }
        inflight = true;
        setStatus('saving');
        const batch = Array.from(pending.entries()).slice(0, BATCH);
        const scores = batch.map(([key, value]) => {
            const [userid, qnum] = key.split(':').map((n) => parseInt(n, 10));
            return {userid, qnum, value};
        });
        Ajax.call([{
            methodname: 'local_alertatemprana_save_item_scores',
            args: {courseid: cfg.courseid, itemid: cfg.itemid, scores},
        }])[0].then((res) => {
            inflight = false;
            failed = false;
            batch.forEach(([key, value]) => {
                // Si mientras tanto se volvió a escribir en la casilla, queda pendiente el valor nuevo.
                if (pending.get(key) === value) {
                    pending.delete(key);
                }
            });
            res.errors.forEach((err) => {
                failed = true;
                const input = tbody.querySelector(`tr[data-userid="${err.userid}"] .lat-qs-in[data-q="${err.qnum}"]`);
                if (input) {
                    input.classList.add('is-invalid');
                    input.title = err.message;
                }
            });
            store();
            if (pending.size) {
                flush();
            } else {
                setStatus(failed ? 'error' : 'saved');
            }
            return res;
        }).catch(() => {
            // Sin conexión o sesión caducada: lo escrito sigue guardado en este equipo y se reintenta.
            inflight = false;
            setStatus('offline');
            timer = setTimeout(flush, RETRY);
        });
    };

    const queue = (input) => {
        const row = input.closest('tr');
        pending.set(row.dataset.userid + ':' + input.dataset.q, input.value.trim());
        store();
        setStatus('pending');
        clearTimeout(timer);
        timer = setTimeout(flush, DELAY);
    };

    /**
     * Comprueba una casilla y, si es válida, la deja pendiente de enviar.
     *
     * @param {HTMLInputElement} input
     * @returns {Boolean} Si es válida.
     */
    const check = (input) => {
        const ok = valid(input.value, parseInt(input.dataset.q, 10));
        input.classList.toggle('is-invalid', !ok);
        let title = '';
        if (!ok) {
            title = cfg.grades ? (str.invalidgrade || '') : fill(str.invalidpoints, cfg.max[input.dataset.q - 1]);
        }
        input.title = title;
        if (ok) {
            queue(input);
        }
        compute(input.closest('tr'));
        return ok;
    };

    /**
     * Mueve el cursor a la misma pregunta de otra fila visible.
     *
     * @param {HTMLInputElement} input
     * @param {Number} step +1 abajo, -1 arriba.
     */
    const move = (input, step) => {
        const rows = visibleRows();
        const i = rows.indexOf(input.closest('tr'));
        const next = rows[i + step];
        if (next) {
            const target = next.querySelector(`.lat-qs-in[data-q="${input.dataset.q}"]`);
            target.focus();
            target.select();
        }
    };

    /**
     * Pasa a la pregunta siguiente del mismo estudiante; tras la última, a la primera del estudiante siguiente
     * (se completa la fila de cada estudiante antes de pasar al otro).
     *
     * @param {HTMLInputElement} input
     */
    const forward = (input) => {
        const row = input.closest('tr');
        const cells = inputs(row);
        const i = cells.indexOf(input);
        let target = cells[i + 1];
        if (!target) {
            const rows = visibleRows();
            const next = rows[rows.indexOf(row) + 1];
            target = next ? inputs(next)[0] : null;
        }
        if (target) {
            target.focus();
            target.select();
        }
    };

    tbody.addEventListener('input', (e) => {
        const input = e.target.closest('.lat-qs-in');
        if (!input) {
            return;
        }
        const ok = check(input);
        // Escala 2 a 5: una tecla por nota; el cursor pasa solo a la pregunta siguiente del estudiante.
        const advance = document.getElementById('lat-qs-advance');
        if (ok && cfg.grades && advance && advance.checked && /^[2-5]$/.test(input.value.trim())) {
            forward(input);
        }
        renumber();
    });

    tbody.addEventListener('keydown', (e) => {
        const input = e.target.closest('.lat-qs-in');
        if (!input) {
            return;
        }
        if (e.key === 'Enter') {
            e.preventDefault();
            forward(input);
        } else if (e.key === 'ArrowDown') {
            e.preventDefault();
            move(input, 1);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            move(input, -1);
        }
    });

    tbody.addEventListener('focusin', (e) => {
        const input = e.target.closest('.lat-qs-in');
        if (input) {
            input.select();
        }
    });

    // Pegar un bloque copiado de una hoja de cálculo: filas hacia abajo y columnas hacia la derecha.
    tbody.addEventListener('paste', (e) => {
        const input = e.target.closest('.lat-qs-in');
        const text = (e.clipboardData || window.clipboardData).getData('text');
        if (!input || !/[\t\n]/.test(text.trim())) {
            return;
        }
        e.preventDefault();
        const lines = text.replace(/\r/g, '').replace(/\n$/, '').split('\n').map((l) => l.split('\t'));
        const rows = visibleRows();
        const r0 = rows.indexOf(input.closest('tr'));
        const q0 = parseInt(input.dataset.q, 10);
        lines.forEach((cells, i) => {
            const row = rows[r0 + i];
            if (!row) {
                return;
            }
            cells.forEach((value, j) => {
                const target = row.querySelector(`.lat-qs-in[data-q="${q0 + j}"]`);
                if (target) {
                    target.value = value.trim();
                    check(target);
                }
            });
        });
        renumber();
    });

    // Filtros y orden (se recuerdan al volver a la planilla).
    const group = document.getElementById('lat-qs-group');
    const sort = document.getElementById('lat-qs-sort');
    const incomplete = document.getElementById('lat-qs-incomplete');
    const apply = () => {
        const key = sort.value === 'first' ? 'first' : 'last';
        Array.from(tbody.rows)
            .sort((a, b) => a.dataset[key].localeCompare(b.dataset[key], undefined, {sensitivity: 'base'}))
            .forEach((r) => tbody.appendChild(r));
        const g = group ? group.value : '';
        Array.from(tbody.rows).forEach((r) => {
            const inGroup = g === '' || r.dataset.groups.split(' ').includes(g);
            r.hidden = !inGroup || (incomplete.checked && r.dataset.state !== 'partial');
        });
        renumber();
        try {
            window.sessionStorage.setItem(viewKey, JSON.stringify({group: g, sort: sort.value}));
        } catch (e) {
            // Sin almacenamiento de sesión.
        }
    };
    [group, sort, incomplete].filter((el) => el).forEach((el) => el.addEventListener('change', apply));
    try {
        const saved = JSON.parse(window.sessionStorage.getItem(viewKey) || 'null');
        if (saved) {
            if (group && Array.from(group.options).some((o) => o.value === saved.group)) {
                group.value = saved.group;
            }
            sort.value = saved.sort === 'first' ? 'first' : 'last';
        }
    } catch (e) {
        // Sin almacenamiento de sesión.
    }

    // Lo que quedó sin enviar la última vez (recarga, cierre o sin conexión) se recupera y se envía.
    let restored = {};
    try {
        restored = JSON.parse(window.localStorage.getItem(storageKey) || '{}') || {};
    } catch (e) {
        restored = {};
    }
    Object.entries(restored).forEach(([key, value]) => {
        const [userid, q] = key.split(':');
        const input = tbody.querySelector(`tr[data-userid="${userid}"] .lat-qs-in[data-q="${q}"]`);
        if (input) {
            input.value = value;
            pending.set(key, value);
        }
    });
    // Lo que se escribiera antes de que arrancara la planilla.
    tbody.querySelectorAll('.lat-qs-in').forEach((input) => {
        if (input.value !== input.defaultValue && !pending.has(input.closest('tr').dataset.userid + ':' + input.dataset.q)) {
            check(input);
        }
    });
    Array.from(tbody.rows).forEach(compute);
    apply();
    if (pending.size) {
        setStatus('pending');
        flush();
    }

    window.addEventListener('online', flush);
    window.addEventListener('beforeunload', (e) => {
        if (pending.size || inflight) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
    grid.dataset.ready = '1';

    return () => {
        setStatus(status.dataset.state);
        Array.from(tbody.rows).forEach(compute);
        renumber();
    };
};
