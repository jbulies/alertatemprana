// Fase C (0.9.0): informes de brigada y de año, y guía en el expediente. Los archivos se guardan en capturas_informes.
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const OUT = path.join(__dirname, 'capturas', 'capturas_informes');
fs.mkdirSync(OUT, { recursive: true });
const res = [];
const ok = (n, c, d = '') => { res.push(c); console.log((c ? 'OK    ' : 'FALLA ') + n + (d ? ' - ' + d : '')); };
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
(async () => {
  const b = await puppeteer.launch({ executablePath: cfg.chrome, headless: 'new' });
  const jserr = [];
  const session = async (user, pass) => {
    const ctx = await b.createBrowserContext();
    const p = await ctx.newPage();
    p.setDefaultNavigationTimeout(180000);
    await p.setViewport({ width: 1440, height: 1500 });
    p.on('pageerror', (e) => jserr.push(user + ' ' + p.url() + ' :: ' + e.message));
    await p.goto(cfg.base + '/login/index.php', { waitUntil: 'load' });
    await p.type('#username', user); await p.type('#password', pass);
    await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginbtn')]);
    p.go = async (u) => { await p.goto(cfg.base + '' + u, { waitUntil: 'load' }); await wait(1500); return p.evaluate(() => document.body.innerText); };
    // Descarga con la sesión del navegador y guarda el archivo.
    p.fetchFile = async (url, name) => {
      const r = await p.evaluate(async (u) => {
        const resp = await fetch(u, { credentials: 'include' });
        const buf = new Uint8Array(await resp.arrayBuffer());
        let s = ''; for (let i = 0; i < buf.length; i++) { s += String.fromCharCode(buf[i]); }
        return { status: resp.status, type: resp.headers.get('content-type') || '', data: btoa(s) };
      }, url);
      const buf = Buffer.from(r.data, 'base64');
      fs.writeFileSync(path.join(OUT, name), buf);
      return { status: r.status, type: r.type, size: buf.length, head: buf.slice(0, 4).toString('latin1') };
    };
    p.links = (sel) => p.$$eval(sel, (a) => a.map((x) => x.href));
    return p;
  };
  // Guía: botones en «Mi brigada» y descargas.
  let p = await session('guia', cfg.password('teacher'));
  await p.go('/local/alertatemprana/mybrigades.php');
  let links = await p.links('.lat-head-actions a[href*="report.php"]');
  ok('Guía: botones Excel y PDF del informe de la brigada', links.length === 2 && links[0].includes('format=xlsx'), links.join(' '));
  await p.screenshot({ path: path.join(OUT, '01_guia.png') });
  let f = await p.fetchFile(links[0], 'brigada_guia.xlsx');
  ok('Guía: Excel de la brigada', f.status === 200 && f.head.startsWith('PK') && f.size > 5000, f.type + ' ' + f.size);
  f = await p.fetchFile(links[1], 'brigada_guia.pdf');
  ok('Guía: PDF de la brigada', f.status === 200 && f.head === '%PDF', f.type + ' ' + f.size);
  // El guía no puede sacar el informe del año ni el de otra brigada.
  f = await p.fetchFile(links[0].replace(/a=\d+/, 'a=999999'), 'nada1.html');
  ok('Guía: no descarga con una asignación ajena', f.head !== 'PK', f.status + ' ' + f.type);
  // Jefa: informe del año.
  p = await session('jefeanio', cfg.password('teacher'));
  await p.go('/local/alertatemprana/mybrigades.php');
  links = await p.links('.lat-head-actions a[href*="report.php"]');
  const txt = await p.$eval('.lat-head-actions', (d) => d.innerText);
  ok('Jefa: botones «Informe del año»', /Informe del año/.test(txt) && links.length === 2, txt.replace(/\s+/g, ' '));
  await p.screenshot({ path: path.join(OUT, '02_jefa.png') });
  f = await p.fetchFile(links[0], 'anio_jefa.xlsx');
  ok('Jefa: Excel del año', f.status === 200 && f.head.startsWith('PK'), f.size + ' bytes');
  f = await p.fetchFile(links[1], 'anio_jefa.pdf');
  ok('Jefa: PDF del año', f.status === 200 && f.head === '%PDF', f.size + ' bytes');
  // Jefa en la gestión: informe de cada brigada de su año.
  await p.go('/local/alertatemprana/guides.php');
  const cohortlinks = (await p.links('a')).filter((h) => h.includes('report.php?cohortid='));
  ok('Jefa: enlaces de informe por brigada en la gestión', cohortlinks.length >= 4, cohortlinks.length + ' enlaces');
  f = await p.fetchFile(cohortlinks.find((h) => h.includes('format=pdf')), 'brigada_desde_jefa.pdf');
  ok('Jefa: PDF de una brigada de su año', f.head === '%PDF');
  await p.screenshot({ path: path.join(OUT, '03_gestion_jefa.png') });
  // Admin: informes desde el índice de jefes y guías (sin estar nombrado jefe).
  p = await session('admin', cfg.password('admin'));
  await p.go('/local/alertatemprana/guides.php');
  const catlinks = (await p.links('a')).filter((h) => h.includes('report.php?categoryid='));
  ok('Admin: informe del año en cada categoría', catlinks.length >= 4, catlinks.length + ' enlaces');
  await p.screenshot({ path: path.join(OUT, '04_admin_indice.png') });
  f = await p.fetchFile(catlinks.find((h) => h.includes('format=xlsx')), 'anio_admin.xlsx');
  ok('Admin: Excel de un año', f.head.startsWith('PK'), f.size + ' bytes');
  // Expediente con la línea del profesor guía (MET, estudiante con expediente).
  const t = await p.go('/local/alertatemprana/index.php?id=3&view=expedientes');
  const exp = (await p.links('a')).find((h) => h.includes('expediente.php') && h.includes('userid='));
  let expok = false; let detail = 'sin expedientes';
  if (exp) {
    const et = await p.go(exp.replace(cfg.base + '', ''));
    expok = /Profesor guía:/.test(et); detail = exp;
    await p.screenshot({ path: path.join(OUT, '05_expediente.png') });
    const pdf = (await p.links('a')).find((h) => h.includes('expediente_export.php') && h.includes('format=pdf'));
    if (pdf) { f = await p.fetchFile(pdf, 'expediente.pdf'); detail += ' pdf ' + f.size; }
  }
  ok('Expediente: línea «Profesor guía»', expok, detail);
  ok('Sin errores de JavaScript', jserr.length === 0, jserr.join(' | '));
  await b.close();
  console.log(res.filter(Boolean).length + '/' + res.length + ' OK');
})().catch((e) => { console.error(e); process.exit(1); });
