// Panorama del sitio, PDF/Excel y «Volver a la lista» (0.15.0): node sitio.js
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const out = path.join(__dirname, 'capturas', 'capturas_sitio');
fs.mkdirSync(out, { recursive: true });
let ok = 0;
let fail = 0;
const check = (cond, msg) => { console.log((cond ? 'OK   ' : 'FALLA') + ' ' + msg); cond ? ok++ : fail++; };

async function login(b, user, pass) {
  const ctx = await b.createBrowserContext();
  const p = await ctx.newPage();
  p.setDefaultNavigationTimeout(180000);
  p.on('pageerror', (e) => { console.log('ERROR JS: ' + e.message); fail++; });
  await p.setViewport({ width: 1440, height: 900 });
  await p.goto(cfg.base + '/login/index.php', { waitUntil: 'load' });
  await p.type('#username', user);
  await p.type('#password', pass);
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginbtn')]);
  return p;
}
// Misma página y mismos parámetros (filter=risk y page=0 son los valores por defecto).
const norm = (u) => {
  const url = new URL(u);
  if (url.searchParams.get('filter') === 'risk') { url.searchParams.delete('filter'); }
  if (url.searchParams.get('page') === '0') { url.searchParams.delete('page'); }
  url.searchParams.sort();
  return url.pathname + '?' + url.searchParams.toString();
};
const same = (a, b) => norm(a) === norm(b);
const go = (p, sel) => Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click(sel)]);
const head = (p, url) => p.evaluate(async (u) => {
  const r = await fetch(u, { credentials: 'same-origin' });
  const buf = new Uint8Array(await r.arrayBuffer());
  return { type: r.headers.get('content-type'), size: buf.length, start: String.fromCharCode(...buf.slice(0, 4)) };
}, url);

(async () => {
  const b = await puppeteer.launch({ executablePath: cfg.chrome, headless: 'new' });
  let p = await login(b, 'admin', cfg.password('admin'));

  // Panorama en la pestaña «Todos los cursos».
  await p.goto(cfg.base + '/local/alertatemprana/mybrigades.php?tab=all', { waitUntil: 'load' });
  check(await p.$eval('details.lat-panorama', (d) => d.open), 'admin: panorama abierto al llegar');
  const asof = await p.$eval('details.lat-panorama p.lat-muted', (e) => e.textContent.trim());
  check(asof.includes('Datos de la instantánea'), `admin: fecha y resumen («${asof.slice(0, 90)}…»)`);
  // Celdas del panorama con tabla, en orden (sin la lista de asignaturas sin evaluaciones, que solo sale si hay alguna).
  const cells = (n) => p.$$eval('details.lat-panorama .lat-pan-cell:not(.lat-noevals)', (cs, i) =>
    [...(cs[i - 1] ? cs[i - 1].querySelectorAll('tbody tr') : [])].map((r) => [...r.children].map((c) => c.textContent.replace(/\s+/g, ' ').trim())), n);
  // La asignatura sin evaluaciones de los datos de prueba (datos_sin_evaluaciones) sale en su lista, no en las cifras.
  const noevals = await p.$eval('details.lat-panorama .lat-noevals', (c) => c.textContent).catch(() => '');
  check(noevals.includes('SINEV-2026'), 'admin: lista de asignaturas sin evaluaciones en Moodle (SINEV-2026)');
  const years = await cells(1);
  check(years.length >= 2, `admin: ${years.length} años en la tabla`);
  // Columnas: año con su jefe debajo, estudiantes, barra (con el % en riesgo), sin seguimiento, desaprobado, brigadas sin guía.
  const primer = years.find((y) => y[0].startsWith('Primer Año') && !y[0].includes('(vol)'));
  // Las cifras de la vista del año (calculadas en el momento) deben coincidir con las de la instantánea de hoy.
  const yearurl = await p.$$eval('details.lat-panorama .lat-pan-cell:nth-child(1) tbody tr', (rows) => {
    const r = rows.find((x) => /^Primer Año(?! \(vol\))/.test(x.querySelector('th a').textContent.trim()));
    return r ? r.querySelector('.lat-row-go a').href : '';
  });
  const here = p.url();
  await p.goto(yearurl, { waitUntil: 'load' });
  const k = await p.$$eval('[data-lat-kpi]', (ks) => Object.fromEntries(ks.map((x) => [x.getAttribute('data-lat-kpi'),
    parseInt(x.querySelector('.lat-kpi-value').textContent, 10)])));
  await p.goto(here, { waitUntil: 'load' });
  const pct = (n) => Math.round(100 * n / 32) + ' %';
  check(primer && primer[1] === '32' && primer[2].startsWith(pct(k.high + k.medium)) && primer[2].includes(pct(k.high))
    && primer[3] === String(k.unattended) && primer[4].startsWith(k.failing + ' ('),
    `admin: Primer Año coincide con su vista del año (${primer && primer.join(' | ')}; vista: ${JSON.stringify(k)})`);
  const cuarto = years.find((y) => y[0].startsWith('Cuarto Año') && !y[0].includes('(vol)'));
  check(cuarto && cuarto[0].includes('Sin jefe de año') && cuarto[6].startsWith('3 /'), `admin: año sin jefe y brigadas sin guía (${cuarto && cuarto.join(' | ')})`);
  const subj = await cells(2);
  check(subj.length === 10, `admin: 10 asignaturas visibles (${subj.map((s) => s[0]).join(', ')})`);
  // Un año sin estudiantes analizados no lleva barra, sino una raya en todas sus cifras.
  const nodata = years.filter((y) => y[2] === '—');
  check(nodata.every((y) => y[3] === '—' && y[4] === '—' && y[5] === '—'), `admin: ${nodata.length} años sin datos, con raya en sus cifras`);
  check((await p.$$('details.lat-panorama .lat-riskbar')).length === years.length - nodata.length + subj.length,
    'admin: una barra por año con datos y por asignatura');
  check(!!(await p.$('details.lat-panorama canvas')), 'admin: gráfico de evolución');
  await p.setViewport({ width: 1440, height: 1700 });
  await new Promise((r) => setTimeout(r, 1500));
  await p.screenshot({ path: path.join(out, 'admin_panorama.png') });
  await p.setViewport({ width: 1440, height: 900 });

  // El nombre del año abre la vista del año; su porcentaje en riesgo filtra la lista y baja a ella (panorama plegado).
  const yearhref = await p.$eval('details.lat-panorama tbody tr th a', (a) => a.href);
  check(/mybrigades\.php\?year=\d+$/.test(yearhref), 'admin: el nombre del año abre la vista del año (' + yearhref.split('/').pop() + ')');
  await go(p, 'details.lat-panorama tbody tr td a[href*="brigade=y"]');
  check(p.url().includes('brigade=y') && p.url().endsWith('#lat-glist'), 'admin: pulsar el porcentaje en riesgo filtra la lista (' + p.url().split('?')[1] + ')');
  check(!(await p.$eval('details.lat-panorama', (d) => d.open)), 'admin: con filtro el panorama queda plegado');
  await p.screenshot({ path: path.join(out, 'admin_anio.png') });

  // Página 2 de la lista completa → estudiante → «Volver a la lista».
  await p.goto(cfg.base + '/local/alertatemprana/mybrigades.php?tab=all&filter=risk&page=1', { waitUntil: 'load' });
  const origin = p.url();
  const first = await p.$eval('.lat-case-name', (a) => a.textContent);
  await go(p, '.lat-case-name');
  const back = await p.$eval('.lat-wrap > p a', (a) => [a.textContent.trim(), a.href]);
  check(back[0] === '← Volver a la lista', `admin: ficha con «${back[0]}»`);
  check(!(await p.$$eval('.lat-wrap > p a', (a) => a.length > 1)), 'admin: sin el enlace duplicado al informe');
  await go(p, '.lat-wrap > p a');
  console.log('   origen: ' + origin + ' | vuelta: ' + p.url());
  check(same(p.url(), origin) && (await p.$eval('.lat-case-name', (a) => a.textContent)) === first,
    'admin: vuelve a la pestaña Todos los cursos, página 2, mismo primer estudiante');

  // Desde el informe de Administración del sitio vuelve al informe, con el filtro.
  await p.goto(cfg.base + '/local/alertatemprana/global.php?filter=high&q=obama', { waitUntil: 'load' });
  const origin2 = p.url();
  await go(p, '.lat-case-name');
  await go(p, '.lat-wrap > p a');
  console.log('   origen: ' + origin2 + ' | vuelta: ' + p.url());
  check(same(p.url(), origin2), 'admin: desde Administración del sitio vuelve allí con su filtro y búsqueda');

  // PDF y Excel.
  await p.goto(cfg.base + '/local/alertatemprana/mybrigades.php?tab=all', { waitUntil: 'load' });
  const pdfurl = await p.$eval('a[href*="export=pdf"]', (a) => a.href);
  const pdf = await head(p, pdfurl);
  check(pdf.start === '%PDF' && pdf.size > 5000, `admin: PDF del panorama (${pdf.size} bytes)`);
  const xl = await head(p, await p.$eval('a[href*="export=xlsx"]', (a) => a.href));
  check(xl.start.startsWith('PK') && xl.size > 5000, `admin: Excel (${xl.size} bytes)`);
  const pdfbuf = await p.evaluate(async (u) => {
    const r = await fetch(u, { credentials: 'same-origin' });
    return Array.from(new Uint8Array(await r.arrayBuffer()));
  }, pdfurl);
  fs.writeFileSync(path.join(out, 'panorama.pdf'), Buffer.from(pdfbuf));
  const xlbuf = await p.evaluate(async (u) => {
    const r = await fetch(u, { credentials: 'same-origin' });
    return Array.from(new Uint8Array(await r.arrayBuffer()));
  }, await p.$eval('a[href*="export=xlsx"]', (a) => a.href));
  fs.writeFileSync(path.join(out, 'global.xlsx'), Buffer.from(xlbuf));

  // Jefa de año: filtra, abre un estudiante, vuelve y el filtro sigue puesto.
  p = await login(b, 'jefeanio', cfg.password('teacher'));
  await p.goto(cfg.base + '/local/alertatemprana/mybrigades.php', { waitUntil: 'load' });
  await p.waitForSelector('#lat-gfilter:not([hidden])');
  const bval = await p.$$eval('#lat-gfb option', (o) => o.filter((x) => x.value).map((x) => x.value)[1]);
  await p.select('#lat-gfb', bval);
  await p.select('#lat-gfs', 'high');
  const shown = await p.$$eval('tr[data-lat-name]', (r) => r.filter((x) => !x.hidden).length);
  await go(p, 'tr[data-lat-name]:not([hidden]) .lat-case-name');
  const jback = await p.$eval('.lat-wrap > p a', (a) => [a.textContent.trim(), a.href]);
  check(jback[0].startsWith('← Volver a') && jback[1].includes('mybrigades.php?a='), `jefa: ficha con «${jback[0]}» a su pestaña`);
  await go(p, '.lat-wrap > p a');
  await p.waitForSelector('#lat-gfilter:not([hidden])');
  const after = await p.evaluate(() => [document.getElementById('lat-gfb').value, document.getElementById('lat-gfs').value,
    [...document.querySelectorAll('tr[data-lat-name]')].filter((x) => !x.hidden).length]);
  check(after[0] === bval && after[1] === 'high' && after[2] === shown, `jefa: al volver sigue el filtro (${after.join(', ')})`);

  await b.close();
  console.log(`\n${ok} correctas, ${fail} fallos`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(1); });
