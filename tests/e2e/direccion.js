// 0.19.0: lo desaprobado en la página global de la dirección: node direccion.js
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const out = path.join(__dirname, 'capturas', 'capturas_019');
fs.mkdirSync(out, { recursive: true });
const GLOBAL = cfg.base + '/local/alertatemprana/global.php';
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
  const a = await login('admin', cfg.password('admin'));
  await a.goto(GLOBAL, { waitUntil: 'load' });

  // 1. Riesgo por año: columna «Desaprobado» con enlaces a la vista del año ya filtrada.
  const years = await a.$$eval('.lat-site-years-fail tbody tr', (rs) => rs.map((r) => {
    const link = r.querySelector('.lat-yearfail a.lat-gfail-red');
    return { name: r.querySelector('th a').textContent.trim(), n: link ? +link.textContent : 0, url: link ? link.href : '' };
  }));
  check(years.length >= 2, `tabla por año con lo desaprobado (${years.length} años)`);
  const first = years.find((y) => /^Primer Año$/.test(y.name));
  check(first && first.n === 9 && /year=\d+/.test(first.url) && /s=failing/.test(first.url),
    `Primer Año: 9 con asignaturas desaprobadas, enlace a su vista filtrada (${first && first.url})`);

  // 2. Al pulsar: la vista del año abre con «Con asignaturas desaprobadas» y muestra esos 9.
  await a.goto(first.url, { waitUntil: 'load' });
  await a.waitForSelector('#lat-gfilter:not([hidden])');
  await sleep(500);
  const st = await a.evaluate(() => [document.getElementById('lat-gfs').value,
    [...document.querySelectorAll('tr[data-lat-name]')].filter((r) => !r.hidden).length, location.search,
    document.querySelector('.lat-gfailhead').getAttribute('aria-sort')]);
  check(st[0] === 'failing' && st[1] === 9, `la vista del año abre filtrada: ${st[0]}, ${st[1]} estudiantes`);
  check(!/s=failing/.test(st[2]), `la dirección del navegador ya no lleva el filtro (${st[2]})`);
  check(st[3] === 'descending', 'ordenada de más a menos desaprobado');
  await a.screenshot({ path: path.join(out, 'anio_filtrado.png'), fullPage: false });

  // 3. Asignaturas con más desaprobados y enlace a los de 2 o más.
  await a.goto(GLOBAL, { waitUntil: 'load' });
  const subj = await a.$$eval('.lat-sitefail-table tbody tr', (rs) => rs.map((r) => r.querySelector('th a').textContent.trim()));
  check(subj.length > 0 && subj.length <= 10, `asignaturas con más desaprobados: ${subj.slice(0, 3).join(', ')}…`);
  const link2 = await a.$eval('a[href*="filter=failing2"]', (l) => [l.textContent, l.href]);
  const n2 = parseInt(link2[0].replace(/\D+/g, ' ').trim().split(' ')[0], 10);
  await a.goto(link2[1], { waitUntil: 'load' });
  const count = await a.$eval('.lat-chip.is-active', (c) => c.textContent.trim());
  const shown = await a.$$eval('.lat-gfailing', (r) => r.length);
  const total = await a.$eval('#lat-glist + p', (e) => (e.textContent.match(/\d+/) || [])[0]);
  check(count === 'Con 2 o más desaprobadas' && +total === n2, `lista global «${count}»: ${total} (enlace decía ${n2})`);
  check(shown > 0, `cada fila dice sus asignaturas desaprobadas (${shown} en esta página)`);
  const pills = await a.$eval('.lat-gfailing', (d) => d.querySelectorAll('.lat-gtotal').length);
  check(pills >= 2, `con 2 o más: la primera fila tiene ${pills} asignaturas`);
  await a.screenshot({ path: path.join(out, 'lista_2omas.png'), fullPage: false });

  // 4. Excel de la lista (columna nueva) y PDF del panorama con la página de lo desaprobado.
  const xl = await a.$eval('a[href*="export=xlsx"]', (l) => l.href);
  const xbuf = await a.evaluate(async (u) => Array.from(new Uint8Array(await (await fetch(u, { credentials: 'same-origin' })).arrayBuffer())), xl);
  fs.writeFileSync(path.join(out, 'global_2omas.xlsx'), Buffer.from(xbuf));
  check(xbuf.length > 5000, `Excel de la lista (${xbuf.length} bytes)`);
  const pdf = await a.$eval('a[href*="export=pdf"]', (l) => l.href);
  const pbuf = await a.evaluate(async (u) => Array.from(new Uint8Array(await (await fetch(u, { credentials: 'same-origin' })).arrayBuffer())), pdf);
  fs.writeFileSync(path.join(out, 'panorama.pdf'), Buffer.from(pbuf));
  check(pbuf.length > 5000, `PDF del panorama (${pbuf.length} bytes)`);

  // 5. Un profesor guía no ve la página global.
  const g = await login('guia', cfg.password('teacher'));
  await g.goto(GLOBAL, { waitUntil: 'load' });
  const denied = await g.evaluate(() => !document.querySelector('.lat-site-table'));
  check(denied, 'un profesor guía no ve el panorama del sitio');

  check(errors.length === 0, 'sin errores de JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  console.log(`\n${ok} bien, ${bad} mal`);
  await b.close();
  process.exit(bad ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(1); });
