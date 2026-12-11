// 0.17.0: planilla de notas por pregunta y análisis por pregunta: node notas_pregunta.js
// Usa el ítem «Examen parcial (prueba de planilla)» de Bioestadística (scripts/datos_notas_pregunta.php).
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const out = path.join(__dirname, 'capturas', 'capturas_017');
fs.mkdirSync(out, { recursive: true });
const BASE = cfg.base + '/local/alertatemprana/index.php?id=2';
let ok = 0;
let bad = 0;
const check = (cond, msg) => {
  console.log((cond ? 'bien ' : 'MAL  ') + msg);
  cond ? ok++ : bad++;
};
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
// Como pulsar la casilla (el clic de puppeteer puede caer en la cabecera fija de la tabla).
const ready = (page) => page.waitForSelector('#lat-qs-grid[data-ready="1"]', { timeout: 60000 });
const focusCell = (page, sel) => page.$eval(sel, (i) => { i.scrollIntoView({ block: 'center' }); i.focus(); i.select(); });

(async () => {
  const b = await puppeteer.launch({ executablePath: cfg.chrome, headless: 'new' });
  const login = async (user, pass) => {
    const ctx = await b.createBrowserContext();
    const p = await ctx.newPage();
    p.setDefaultNavigationTimeout(180000);
    p.on('pageerror', (e) => console.log('ERROR JS: ' + e.message));
    p.on('dialog', (d) => d.accept());
    await p.setViewport({ width: 1366, height: 1000 });
    await p.goto(cfg.base + '/login/index.php', { waitUntil: 'load' });
    await p.type('#username', user);
    await p.type('#password', pass);
    await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginbtn')]);
    return p;
  };
  const p = await login('profesor', cfg.password('teacher'));
  const itemid = await (async () => {
    await p.goto(BASE + '&view=item', { waitUntil: 'load' });
    return p.$$eval('#lat-itemsel option', (os) => os.find((o) => o.textContent.includes('Examen parcial (prueba de planilla)')).value);
  })();
  const grid = `${BASE}&view=itemscores&item=${itemid}`;

  // 1. Configuración: 3 preguntas de 2 a 5.
  await p.goto(grid + '&setup=1', { waitUntil: 'load' });
  check(!!(await p.$('#lat-qs-setup')), 'se abre la configuración del examen');
  await p.click('[data-lat-numq="3"]');
  const visible = await p.$$eval('[data-lat-qrow]', (rs) => rs.filter((r) => !r.hidden).length);
  check(visible === 3, `el botón «3» deja 3 filas de preguntas (${visible})`);
  await p.click('#lat-scale-grades');
  await p.$eval('details.lat-qs-details', (d) => { d.open = true; });
  await p.$eval('input[name="name1"]', (i) => { i.value = ''; });
  await p.type('input[name="name1"]', 'Conceptos');
  await p.screenshot({ path: path.join(out, 'configurar.png'), fullPage: true });
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#lat-qs-setup button[type="submit"]')]);
  await ready(p);
  const cols = await p.$$eval('#lat-qs-grid thead .lat-qs-qcol', (t) => t.length);
  check(cols === 3, `la planilla tiene 3 preguntas (${cols})`);

  // Borrar lo que dejara una ejecución anterior (como haría el profesor): vaciar las casillas con contenido.
  await p.evaluate(() => window.localStorage.clear());
  const filled = await p.$$('.lat-qs-in');
  for (const input of filled) {
    if (await input.evaluate((i) => i.value !== '')) {
      await input.evaluate((i) => { i.scrollIntoView({ block: 'center' }); i.focus(); i.select(); });
      await p.keyboard.press('Backspace');
    }
  }
  await p.waitForFunction(() => document.getElementById('lat-qs-status').dataset.state === 'saved', { timeout: 30000 });

  // 2. Brigada y orden por apellidos; escribir hacia abajo en la pregunta 1 (una tecla por nota).
  await p.select('#lat-qs-group', await p.$eval('#lat-qs-group option:nth-child(2)', (o) => o.value));
  await p.select('#lat-qs-sort', 'last');
  const rows = await p.$$eval('#lat-qs-grid tbody tr', (rs) => rs.filter((r) => !r.hidden).map((r) => r.dataset.userid));
  const names = await p.$$eval('#lat-qs-grid tbody tr', (rs) => rs.filter((r) => !r.hidden).map((r) => r.dataset.last));
  check(names.join('|') === [...names].sort((a, b) => a.localeCompare(b, undefined, { sensitivity: 'base' })).join('|'), 'ordenados por apellidos');
  await focusCell(p, `tr[data-userid="${rows[0]}"] .lat-qs-in[data-q="1"]`);
  // Se completa la fila del estudiante: 5, 5, 4 y el cursor pasa al estudiante siguiente.
  for (const k of ['5', '5', '4']) {
    await p.keyboard.type(k);
  }
  const at = await p.evaluate(() => [document.activeElement.closest('tr').dataset.userid, document.activeElement.dataset.q]);
  check(at[0] === rows[1] && at[1] === '1', `al terminar la fila, el cursor pasa a la primera pregunta del siguiente (${at})`);
  // Dentro de la fila avanza a la pregunta siguiente.
  await p.keyboard.type('4');
  const at2 = await p.evaluate(() => [document.activeElement.closest('tr').dataset.userid, document.activeElement.dataset.q]);
  check(at2[0] === rows[1] && at2[1] === '2', `tras una nota, la pregunta siguiente del mismo estudiante (${at2})`);
  // Las flechas recorren la columna (para corregir).
  await p.keyboard.press('ArrowDown');
  const at3 = await p.evaluate(() => [document.activeElement.closest('tr').dataset.userid, document.activeElement.dataset.q]);
  check(at3[0] === rows[2] && at3[1] === '2', `la flecha abajo baja en la misma pregunta (${at3})`);
  // Valor no válido: en rojo y sin guardar.
  await focusCell(p, `tr[data-userid="${rows[1]}"] .lat-qs-in[data-q="2"]`);
  await p.keyboard.type('7');
  const invalid = await p.$eval(`tr[data-userid="${rows[1]}"] .lat-qs-in[data-q="2"]`, (i) => i.classList.contains('is-invalid'));
  check(invalid, 'un 7 queda en rojo (escala de 2 a 5)');
  await p.waitForFunction(() => document.getElementById('lat-qs-status').dataset.state === 'saved', { timeout: 30000 });
  const table = await p.$eval(`tr[data-userid="${rows[0]}"] .lat-qs-table`, (c) => c.textContent.trim());
  check(table === '5', `5-5-4 da 5 según la tabla (${table})`);
  await p.screenshot({ path: path.join(out, 'planilla.png'), fullPage: false });

  // 3. Recargar: lo escrito sigue ahí (y el 7 no se guardó).
  await p.reload({ waitUntil: 'load' });
  await ready(p);
  const after = await p.$$eval(`tr[data-userid="${rows[0]}"] .lat-qs-in`, (is) => is.map((i) => i.value).join('-'));
  check(after === '5-5-4', `tras recargar, la fila sigue 5-5-4 (${after})`);
  const seven = await p.$eval(`tr[data-userid="${rows[1]}"] .lat-qs-in[data-q="2"]`, (i) => i.value);
  check(seven === '', 'el 7 no se guardó');
  const kept = await p.$eval('#lat-qs-group', (s) => s.value !== '');
  check(kept, 'la brigada elegida se recuerda al recargar');

  // 4. Sin conexión: se guarda en el equipo y se envía al volver, aunque se cierre la página.
  await p.setOfflineMode(true);
  await focusCell(p, `tr[data-userid="${rows[2]}"] .lat-qs-in[data-q="2"]`);
  await p.keyboard.type('3');
  await p.waitForFunction(() => document.getElementById('lat-qs-status').dataset.state === 'offline', { timeout: 30000 });
  const statusText = await p.$eval('#lat-qs-status', (s) => s.textContent);
  check(/Sin conexión/.test(statusText), 'sin conexión, el estado lo dice');
  const local = await p.evaluate(() => Object.keys(localStorage).filter((k) => k.startsWith('lat-qs-')).map((k) => localStorage.getItem(k)).join());
  check(local.includes('"3"'), 'la nota queda guardada en el equipo');
  await p.setOfflineMode(false);
  const p2 = await p.browserContext().newPage();
  await p.close({ runBeforeUnload: false });
  await p2.goto(grid, { waitUntil: 'load' });
  await ready(p2);
  await p2.waitForFunction(() => document.getElementById('lat-qs-status').dataset.state === 'saved', { timeout: 30000 });
  await p2.reload({ waitUntil: 'load' });
  await ready(p2);
  const recovered = await p2.$eval(`tr[data-userid="${rows[2]}"] .lat-qs-in[data-q="2"]`, (i) => i.value);
  check(recovered === '3', `al volver se envió lo pendiente (${recovered})`);

  // 5. Pegar un bloque copiado de una hoja de cálculo (3 filas × 3 preguntas) desde la fila 4.
  await p2.$eval(`tr[data-userid="${rows[3]}"] .lat-qs-in[data-q="1"]`, (input) => {
    const dt = new DataTransfer();
    dt.setData('text/plain', '4\t4\t3\n5\t3\t3\n2\t2\t3\n');
    input.dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true }));
  });
  await p2.waitForFunction(() => document.getElementById('lat-qs-status').dataset.state === 'saved', { timeout: 30000 });
  const pasted = await p2.$$eval('#lat-qs-grid tbody tr', (rs, ids) => ids.map((id) => [...rs.find((r) => r.dataset.userid === id).querySelectorAll('.lat-qs-in')].map((i) => i.value).join('-')), rows.slice(3, 6));
  check(pasted.join(' ') === '4-4-3 5-3-3 2-2-3', `pegado: ${pasted.join(' ')}`);
  const outside = await p2.$eval(`tr[data-userid="${rows[5]}"] .lat-qs-table`, (c) => c.textContent.trim());
  check(/^2/.test(outside), `2-2-3 da 2 (${outside})`);

  // 6. El análisis refleja lo introducido.
  await p2.goto(`${BASE}&view=item&item=${itemid}`, { waitUntil: 'load' });
  const qa = await p2.$eval('#lat-qa', (s) => s.innerText);
  check(/Introducir o corregir notas por pregunta/.test(qa), 'el análisis ofrece corregir las notas');
  check(/con todas las preguntas/.test(qa), 'el análisis cuenta los estudiantes con todas las preguntas');

  // 6b. Reducir preguntas con notas ya puestas: diálogo de Moodle para confirmar; al aceptar, quedan 2.
  await p2.goto(grid + '&setup=1', { waitUntil: 'load' });
  await p2.click('#lat-qs-setup [data-lat-numq]');
  await p2.$eval('#lat-numq', (i) => { i.value = '2'; i.dispatchEvent(new Event('input')); });
  await p2.click('#lat-qs-setup button[type="submit"]');
  const modal = await p2.waitForSelector('.modal.show [data-action="save"]', { timeout: 30000 }).catch(() => null);
  check(!!modal, 'reducir preguntas pide confirmación con el diálogo de Moodle');
  if (modal) {
    await Promise.all([p2.waitForNavigation({ waitUntil: 'load' }), modal.click()]);
    await ready(p2);
    const cols2 = await p2.$$eval('#lat-qs-grid thead .lat-qs-qcol', (t) => t.length);
    check(cols2 === 2, `al confirmar, la planilla queda con 2 preguntas (${cols2})`);
  }

  // 7. Profesor sin permiso de edición: no ve el botón y no puede abrir la planilla.
  const n = await login('noeditor', cfg.password('teacher'));
  await n.goto(`${BASE}&view=item&item=${itemid}`, { waitUntil: 'load' });
  const nbtn = await n.$$eval('#lat-qa a.btn-primary', (as) => as.length);
  check(nbtn === 0, 'sin edición: no aparece el botón de introducir notas');
  await n.goto(grid, { waitUntil: 'load' });
  const denied = await n.evaluate(() => !document.getElementById('lat-qs-grid') && /permiso|permission/i.test(document.body.innerText));
  check(denied, 'sin edición: la planilla da error de permisos');

  console.log(`\n${ok} bien, ${bad} mal`);
  await b.close();
})().catch((e) => { console.error(e.message); process.exit(1); });
