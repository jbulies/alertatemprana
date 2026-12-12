// 0.18.0: lo desaprobado en Mi año, Mi brigada y la vista del año de la dirección: node desaprobado.js
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const out = path.join(__dirname, 'capturas', 'capturas_018');
fs.mkdirSync(out, { recursive: true });
const URL = cfg.base + '/local/alertatemprana/mybrigades.php';
let ok = 0;
let bad = 0;
const errors = [];
const check = (cond, msg) => {
  console.log((cond ? 'bien ' : 'MAL  ') + msg);
  cond ? ok++ : bad++;
};
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

(async () => {
  const b = await puppeteer.launch({ executablePath: cfg.chrome, headless: 'new' });
  const login = async (user, pass) => {
    const ctx = await b.createBrowserContext();
    const p = await ctx.newPage();
    p.setDefaultNavigationTimeout(180000);
    p.on('pageerror', (e) => errors.push(e.message));
    await p.setViewport({ width: 1366, height: 1000 });
    await p.goto(cfg.base + '/login/index.php', { waitUntil: 'load' });
    await p.type('#username', user);
    await p.type('#password', pass);
    await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginbtn')]);
    return p;
  };
  const visible = (p) => p.$$eval('tr[data-lat-name]', (rs) => rs.filter((r) => !r.hidden).length);
  const kpi = (p, flag) => p.$eval(`[data-lat-kpi="${flag}"] .lat-kpi-value`, (e) => parseInt(e.textContent, 10));

  // 1. Jefe de año: las cifras filtran la lista.
  const p = await login('jefeanio', cfg.password('teacher'));
  await p.goto(URL, { waitUntil: 'load' });
  await p.waitForSelector('#lat-gfilter:not([hidden])');
  await p.evaluate(() => window.sessionStorage.clear());
  await p.goto(URL, { waitUntil: 'load' });
  await p.waitForSelector('#lat-gfilter:not([hidden])');
  for (const flag of ['failing', 'failed', 'high', 'unattended', 'overdue']) {
    const n = await kpi(p, flag);
    await p.click(`[data-lat-kpi="${flag}"]`);
    // Esperar a que termine el desplazamiento suave hasta la lista antes del siguiente clic.
    await sleep(1200);
    const shown = await visible(p);
    const sel = await p.$eval('#lat-gfs', (s) => s.value);
    check(sel === flag && shown === n, `cifra «${flag}» (${n}): filtra la lista (${shown}, filtro ${sel})`);
  }
  // Con «Con asignaturas desaprobadas», todos los visibles tienen un «Total» y la lista va de más a menos.
  await p.click('[data-lat-kpi="failing"]');
  await sleep(1200);
  const failing = await p.$$eval('tr[data-lat-name]:not([hidden])', (rs) => rs.map((r) => [r.querySelectorAll('.lat-gtotal').length,
    +r.getAttribute('data-lat-failed')]));
  check(failing.every((f) => f[0] > 0), 'asignaturas desaprobadas: cada estudiante tiene al menos un «Total»');
  check(failing.every((f, i) => i === 0 || failing[i - 1][1] >= f[1]), 'ordenados de más a menos desaprobadas');
  await p.screenshot({ path: path.join(out, 'kpi_failing.png'), fullPage: false });

  // 2. Tabla «Por asignatura»: pulsar una cifra muestra a esos estudiantes, solo con esa asignatura.
  const link = await p.$eval('[data-lat-subject-link][data-lat-status="failed"]', (a) => [a.getAttribute('data-lat-subject-link'),
    parseInt(a.textContent, 10)]);
  await p.click('[data-lat-subject-link][data-lat-status="failed"]');
  await sleep(1200);
  const st = await p.evaluate((cid) => {
    const rows = [...document.querySelectorAll('tr[data-lat-name]')].filter((r) => !r.hidden);
    return {
      n: rows.length,
      subject: document.getElementById('lat-gfc').value,
      status: document.getElementById('lat-gfs').value,
      onlythis: rows.every((r) => [...r.querySelectorAll('.lat-gfail')].every((g) => g.hidden === (g.getAttribute('data-lat-cid') !== cid))),
      counts: rows.map((r) => +r.querySelector(`.lat-gfail[data-lat-cid="${cid}"] .lat-gcount [aria-hidden]`)?.textContent || 0),
      sort: document.querySelector('.lat-gfailhead').getAttribute('aria-sort'),
    };
  }, link[0]);
  check(st.subject === link[0] && st.status === 'failed' && st.n === link[1],
    `panorama: ${link[1]} con evaluaciones desaprobadas en la asignatura → lista con ${st.n}`);
  check(st.onlythis, 'con la asignatura elegida, la columna muestra solo esa');
  check(st.sort === 'descending' && st.counts.every((c, i) => i === 0 || st.counts[i - 1] >= c),
    `ordenados por las desaprobadas de esa asignatura (${st.counts.join(', ')})`);
  await p.screenshot({ path: path.join(out, 'asignatura.png'), fullPage: false });

  // 3. «Con 3 o más» en esa asignatura.
  await p.select('#lat-gfs', 'failed3');
  const three = await p.$$eval(`tr[data-lat-name]:not([hidden]) .lat-gfail[data-lat-cid="${link[0]}"] .lat-gcount [aria-hidden]`, (ps) => ps.map((x) => +x.textContent));
  const n3 = await visible(p);
  check(n3 > 0 && three.length === n3 && three.every((c) => c >= 3), `con 3 o más en la asignatura: ${n3} (${three.join(', ')})`);

  // 4. Las evaluaciones se despliegan, solo las de la asignatura elegida.
  const ev = await p.evaluate((cid) => {
    const d = document.querySelector('tr[data-lat-name]:not([hidden]) .lat-gevals');
    d.open = true;
    const lis = [...d.querySelectorAll('li')].filter((l) => !l.hidden);
    return lis.length > 0 && lis.every((l) => l.getAttribute('data-lat-cid') === cid) ? lis[0].textContent : '';
  }, link[0]);
  check(ev !== '', `«Ver las evaluaciones»: ${ev.slice(0, 80)}`);

  // 5. Al volver de un estudiante, los filtros siguen.
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('tr[data-lat-name]:not([hidden]) .lat-case-name')]);
  await p.goBack({ waitUntil: 'load' });
  await p.waitForSelector('#lat-gfilter:not([hidden])');
  const kept = await p.evaluate(() => [document.getElementById('lat-gfc').value, document.getElementById('lat-gfs').value,
    document.querySelector('.lat-gfailhead').getAttribute('aria-sort')]);
  check(kept[0] === link[0] && kept[1] === 'failed3' && kept[2] === 'descending', `al volver siguen asignatura, situación y orden (${kept.join(', ')})`);
  const n3b = await visible(p);
  check(n3b === n3, `y la misma lista (${n3b})`);

  // 6. Imprimir lista: hoja aparte con la lista filtrada.
  // En un marco oculto, no en una ventana nueva (los bloqueadores de ventanas emergentes no lo impiden).
  const pages0 = (await b.pages()).length;
  await p.click('#lat-gfprint');
  await sleep(800);
  check((await b.pages()).length === pages0, 'imprimir: no abre ventana nueva');
  const pp = await (await p.$('#lat-gprintframe')).contentFrame();
  const printed = await pp.evaluate(() => ({ rows: document.querySelectorAll('tbody tr').length, title: document.title,
    head: [...document.querySelectorAll('th')].map((t) => t.textContent), sub: document.querySelector('p').textContent }));
  check(printed.rows === n3 && /Primer Año/.test(printed.title), `imprimir: ${printed.rows} filas, «${printed.title}»`);
  check(printed.head.join('|') === 'Estudiante|Brigada|Riesgo|Desaprobado', `imprimir: columnas ${printed.head.join(', ')}`);
  check(/Con 3 o más/.test(printed.sub), `imprimir: dice el filtro (${printed.sub})`);
  // 6b. Accesibilidad: el número y el total dicen qué son; la cifra activa queda marcada y el foco va a la lista.
  const sr = await p.evaluate(() => {
    const pill = document.querySelector('.lat-gfail .lat-gcount .visually-hidden');
    const tot = document.querySelector('.lat-gtotal .visually-hidden');
    return [pill ? pill.textContent : '', tot ? tot.textContent : ''];
  });
  check(/Evaluaciones desaprobadas: \d+/.test(sr[0]) && /por debajo del aprobado/.test(sr[1]), `lector de pantalla: «${sr.join(' | ')}»`);
  await p.click('[data-lat-kpi="failing"]');
  await sleep(1200);
  const act = await p.evaluate(() => [...document.querySelectorAll('[aria-current="true"][data-lat-kpi]')]
    .map((a) => a.getAttribute('data-lat-kpi')).concat([document.activeElement.id]));
  check(act.join(',') === 'failing,lat-gstudents', `cifra activa y foco en la lista (${act.join(', ')})`);
  await p.select('#lat-gfs', '');
  await sleep(300);
  const none = await p.$$eval('[aria-current="true"][data-lat-kpi]', (r) => r.length);
  check(none === 0, `al cambiar el filtro deja de estar marcada (${none})`);
  await p.select('#lat-gfs', 'failed3');
  await sleep(300);

  // 7. Quitar filtros: vuelve la lista entera y el orden por riesgo.
  await p.click('#lat-gfclear');
  await p.click('#lat-gfsort');
  const all = await visible(p);
  const total = await p.$$eval('tr[data-lat-name]', (r) => r.length);
  const sortnow = await p.$eval('.lat-gfailhead', (t) => t.getAttribute('aria-sort'));
  check(all === total && sortnow === 'none', `quitar filtro y orden: ${all} de ${total}, orden ${sortnow}`);

  // 8. Profesor guía: asignatura y situación (sin brigada).
  const g = await login('guia', cfg.password('teacher'));
  await g.goto(URL, { waitUntil: 'load' });
  await g.waitForSelector('#lat-gfilter:not([hidden])');
  const gui = await g.evaluate(() => [!!document.getElementById('lat-gfb'), !!document.getElementById('lat-gfs'),
    !!document.querySelector('.lat-gfail-table')]);
  check(!gui[0] && gui[1] && gui[2], 'guía: filtro de situación y tabla «Por asignatura», sin filtro de brigada');
  const gn = await kpi(g, 'failed');
  await g.click('[data-lat-kpi="failed"]');
  check((await visible(g)) === gn, `guía: la cifra «Con evaluaciones desaprobadas» (${gn}) filtra la lista`);

  // 9. Dirección: el año abre su vista, con su informe.
  const a = await login('admin', cfg.password('admin'));
  await a.goto(URL + '?tab=all', { waitUntil: 'load' });
  const yearurl = await a.$eval('.lat-site-table a[href*="mybrigades.php?year="]', (x) => x.href);
  await a.goto(yearurl, { waitUntil: 'load' });
  await a.waitForSelector('#lat-gfilter:not([hidden])');
  const yv = await a.evaluate(() => ({ title: document.querySelector('.lat-title').textContent.trim(),
    rows: document.querySelectorAll('tr[data-lat-name]').length, fail: !!document.querySelector('.lat-gfail-table'),
    tab: [...document.querySelectorAll('.nav-link.active, .active')].map((x) => x.textContent.trim()).join('|'),
    xlsx: document.querySelector('a[href*="report.php"][href*="xlsx"]').href }));
  check(/^Vista del año · Primer Año/.test(yv.title) && yv.rows > 0 && yv.fail, `dirección: vista del año «${yv.title}» con ${yv.rows} estudiantes`);
  check(/Año · Primer Año/.test(yv.tab) && !/Mi año/.test(yv.tab), `dirección: pestaña «${yv.tab}» (no «Mi año»)`);
  // Un año de los datos de volumen (67 estudiantes, 7 asignaturas en marcha).
  await a.goto(URL + '?year=13', { waitUntil: 'load' });
  await a.waitForSelector('#lat-gfilter:not([hidden])');
  const vol = await a.evaluate(() => [document.querySelector('.lat-title').textContent.trim(),
    document.querySelectorAll('tr[data-lat-name]').length, document.querySelectorAll('.lat-gfail-table tbody tr').length]);
  check(vol[1] === 67 && vol[2] >= 7, `dirección: «${vol[0]}», ${vol[1]} estudiantes, ${vol[2]} asignaturas en la tabla «Por asignatura»`);
  await a.screenshot({ path: path.join(out, 'direccion_volumen.png'), fullPage: false });
  // Sin permiso: un profesor guía no abre otro año.
  const g2 = await g.goto(URL + '?year=13', { waitUntil: 'load' });
  const denied = await g.evaluate(() => !document.getElementById('lat-gfilter') && /permiso|permission/i.test(document.body.innerText));
  check(denied && g2, 'un profesor guía no puede abrir la vista de un año');
  check(/categoryid=/.test(yv.xlsx), 'dirección: el informe de la vista del año va por categoría');
  const xl = await a.evaluate(async (u) => { const r = await fetch(u, { credentials: 'same-origin' });
    return [r.status, r.headers.get('content-type'), (await r.arrayBuffer()).byteLength]; }, yv.xlsx);
  check(xl[0] === 200 && /spreadsheet/.test(xl[1]) && xl[2] > 5000, `dirección: Excel del año (${xl[2]} bytes)`);
  const xbuf = await a.evaluate(async (u) => Array.from(new Uint8Array(await (await fetch(u, { credentials: 'same-origin' })).arrayBuffer())), yv.xlsx);
  fs.writeFileSync(path.join(out, 'informe_anio.xlsx'), Buffer.from(xbuf));
  const pbuf = await a.evaluate(async (u) => Array.from(new Uint8Array(await (await fetch(u, { credentials: 'same-origin' })).arrayBuffer())),
    yv.xlsx.replace('format=xlsx', 'format=pdf'));
  fs.writeFileSync(path.join(out, 'informe_anio.pdf'), Buffer.from(pbuf));
  check(pbuf.length > 5000, `dirección: PDF del año (${pbuf.length} bytes)`);
  await a.screenshot({ path: path.join(out, 'direccion_anio.png'), fullPage: false });

  check(errors.length === 0, 'sin errores de JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  console.log(`\n${ok} bien, ${bad} mal`);
  await b.close();
  process.exit(bad ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(1); });
