// 0.20.0: historial del estudiante: node historial.js
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const { execFileSync } = require('child_process');
const out = path.join(__dirname, 'capturas', 'capturas_020');
fs.mkdirSync(out, { recursive: true });
const BASE = cfg.base + '/local/alertatemprana/';
const setcfg = (name, value) => execFileSync(cfg.php, [...cfg.phpargs, path.join(cfg.moodle, 'admin', 'cli', 'cfg.php'),
  '--component=local_alertatemprana', '--name=' + name, '--set=' + value], { cwd: cfg.moodle });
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
  const history = (p) => p.evaluate(() => {
    const sec = document.getElementById('lat-history');
    if (!sec) {
      return null;
    }
    return { text: sec.innerText, rows: [...sec.querySelectorAll('tbody tr')].map((r) => r.innerText.replace(/\s+/g, ' ')),
      pdf: (sec.querySelector('a[href*="histexp"][href*="format=pdf"]') || {}).href || '' };
  });
  try {
    setcfg('teacherhistory', 0);

    // 1. Dirección: ficha con el historial agrupado por curso académico.
    const a = await login('admin', cfg.password('admin'));
    await a.goto(BASE + 'global.php?userid=26', { waitUntil: 'load' });
    const h26 = await history(a);
    check(h26 && h26.rows.some((r) => /INF-2026/.test(r) && /Desaprobada/.test(r)), `dirección: historial con INF-2026 desaprobada (${h26 && h26.rows[0]})`);
    check(h26 && /Con antecedentes/.test(h26.text), 'dirección: marca «Con antecedentes»');
    await a.goto(BASE + 'global.php?userid=124', { waitUntil: 'load' });
    const h124 = await history(a);
    check(h124 && h124.rows.length === 7 && /2025-2026/.test(h124.text), `ficha con 7 asignaturas de 2025-2026 (${h124 && h124.rows.length})`);
    await a.screenshot({ path: path.join(out, 'ficha_historial.png'), fullPage: true });
    // Expediente archivado, de nuevo en PDF.
    const pdf = await a.evaluate(async (u) => { const r = await fetch(u, { credentials: 'same-origin' });
      const buf = new Uint8Array(await r.arrayBuffer()); return [r.status, r.headers.get('content-type'), buf.length,
        String.fromCharCode(...buf.slice(0, 4))]; }, h124.pdf);
    check(pdf[0] === 200 && pdf[3] === '%PDF' && pdf[2] > 3000, `expediente archivado en PDF (${pdf[2]} bytes)`);
    // Otro estudiante no puede pedir ese expediente con su id.
    const other = await a.evaluate(async (u) => (await fetch(u, { credentials: 'same-origin' })).headers.get('content-type'),
      h124.pdf.replace('userid=124', 'userid=26'));
    check(!/pdf/.test(other || ''), 'el expediente archivado solo se descarga desde la ficha de su estudiante');

    // 2. Vista del año (volumen): marca en la fila y filtro «Con antecedentes».
    await a.goto(BASE + 'mybrigades.php?year=13&s=history', { waitUntil: 'load' });
    await a.waitForSelector('#lat-gfilter:not([hidden])');
    await sleep(500);
    const yv = await a.evaluate(() => ({ s: document.getElementById('lat-gfs').value,
      shown: [...document.querySelectorAll('tr[data-lat-name]')].filter((r) => !r.hidden).length,
      total: document.querySelectorAll('tr[data-lat-name]').length,
      pills: [...document.querySelectorAll('tr[data-lat-name]:not([hidden]) .lat-histpill')].length,
      link: (document.querySelector('.lat-histpill') || {}).href || '' }));
    check(yv.s === 'history' && yv.shown > 0 && yv.shown === yv.pills, `vista del año: «Con antecedentes» ${yv.shown} de ${yv.total}, todos con la marca`);
    check(/#lat-history$/.test(yv.link), 'la marca lleva al historial de la ficha');

    // 3. Lista global: filtro «Con antecedentes».
    await a.goto(BASE + 'global.php?filter=history', { waitUntil: 'load' });
    const gl = await a.evaluate(() => [document.querySelector('.lat-chip.is-active').textContent.trim(),
      document.querySelectorAll('.lat-wrap > .lat-scroll tbody tr').length, document.querySelectorAll('.lat-histpill').length]);
    check(gl[0] === 'Con antecedentes' && gl[1] > 0 && gl[1] === gl[2], `lista global «${gl[0]}»: ${gl[1]} filas con la marca`);

    // 4. Profesor guía: ve el historial de su brigada; en Mi brigada, la marca.
    const g = await login('guia', cfg.password('teacher'));
    await g.goto(BASE + 'global.php?userid=26', { waitUntil: 'load' });
    const hg = await history(g);
    check(hg && hg.rows.some((r) => /INF-2026/.test(r)), 'guía: ve el historial de su estudiante');
    await g.goto(BASE + 'mybrigades.php', { waitUntil: 'load' });
    const gm = await g.$$eval('tr[data-lat-name] .lat-histpill', (r) => r.length);
    check(gm > 0, `Mi brigada: ${gm} estudiantes con antecedentes marcados`);

    // 5. Profesor de la asignatura: sin el ajuste no ve el historial; con él, sí.
    const t = await login('noeditor', cfg.password('teacher'));
    await t.goto(BASE + 'global.php?userid=26&courseid=2', { waitUntil: 'load' });
    check(!(await history(t)), 'profesor: sin el ajuste, no ve el historial');
    setcfg('teacherhistory', 1);
    await t.goto(BASE + 'global.php?userid=26&courseid=2', { waitUntil: 'load' });
    const ht = await history(t);
    check(ht && ht.rows.some((r) => /INF-2026/.test(r)), 'profesor: con el ajuste, ve el historial');
    // Un estudiante que no es suyo: ni con el ajuste (124 no está en sus cursos).
    await t.goto(BASE + 'global.php?userid=124', { waitUntil: 'load' });
    check(!(await history(t)), 'profesor: no ve el historial de estudiantes que no son suyos');
  } finally {
    setcfg('teacherhistory', 0);
  }

  check(errors.length === 0, 'sin errores de JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  console.log(`\n${ok} bien, ${bad} mal`);
  await b.close();
  process.exit(bad ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(1); });
