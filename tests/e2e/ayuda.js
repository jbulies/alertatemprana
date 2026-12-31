// 0.10.0: ayuda por papel, ayuda rápida, corregir notas 24 h, diagnóstico de guías, no avisarse a uno mismo, Excel.
// Uso: node ayuda.js <id de un estudiante de 4to - G1 matriculado en INF (id 4)>. Lo que crea se queda (salvo la nota
// que crea y borra él mismo).
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const OUT = path.join(__dirname, 'capturas', 'capturas_ayuda');
fs.mkdirSync(OUT, { recursive: true });
const res = [];
const ok = (n, c, d = '') => { res.push(c); console.log((c ? 'OK    ' : 'FALLA ') + n + (d ? ' - ' + d : '')); };
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const STUDENT = 32; // Pilar, Brigada 1.1 (guía: Gustavo).
const G1 = process.argv[2];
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
    p.text = () => p.evaluate(() => document.body.innerText);
    p.roles = () => p.$$eval('.lat-help-roles a', (a) => a.map((x) => x.textContent.trim()));
    p.helps = () => p.$$eval('.lat-wrap a[data-bs-toggle="popover"], .lat-wrap .btn-link[data-bs-toggle="popover"]', (a) => a.length);
    p.fetchFile = async (url, name) => {
      const r = await p.evaluate(async (u) => {
        const resp = await fetch(u, { credentials: 'include' });
        const buf = new Uint8Array(await resp.arrayBuffer());
        let s = ''; for (let i = 0; i < buf.length; i++) { s += String.fromCharCode(buf[i]); }
        return { status: resp.status, data: btoa(s) };
      }, url);
      fs.writeFileSync(path.join(OUT, name), Buffer.from(r.data, 'base64'));
      return r.status;
    };
    return p;
  };

  // Guía: botón «Ayuda» en Mi brigada, su ayuda sin las demás, buscador e iconos de ayuda rápida.
  let p = await session('guia', cfg.password('teacher'));
  await p.go('/local/alertatemprana/mybrigades.php');
  const helpbtn = await p.$$eval('.lat-hub-actions a', (a) => a.map((x) => [x.textContent.trim(), x.href]));
  ok('Guía: botón «Ayuda» en Mi brigada', helpbtn.some((x) => x[0] === 'Ayuda' && x[1].includes('for=guide')), helpbtn.map((x) => x[0]).join(', '));
  ok('Guía: ayuda rápida en Mi brigada (cifras, estudiantes, informe)', (await p.helps()) >= 3, String(await p.helps()));
  let t = await p.go('/local/alertatemprana/help.php?for=admin');
  ok('Guía: pide la de administración y recibe la suya', /Ayuda para el profesor guía y el jefe de año/.test(t) && !/Ayuda para la administración/.test(t));
  ok('Guía: sin botones de otros papeles fuera del curso', (await p.roles()).length === 0, (await p.roles()).join(', '));
  await p.type('#lat-help-q', 'informe');
  await wait(500);
  const visible = await p.$$eval('details.lat-help-sec', (d) => d.filter((x) => !x.hidden).length);
  ok('Buscador de la ayuda del guía', visible >= 1 && visible < 9, visible + ' secciones visibles');
  await p.screenshot({ path: path.join(OUT, '01_ayuda_guia.png') });
  t = await p.go('/local/alertatemprana/index.php?id=3&view=help');
  ok('Guía en su curso: ayuda del profesor con botón a la del guía', JSON.stringify(await p.roles()) === JSON.stringify(['Profesor', 'Profesor guía y jefe de año']), (await p.roles()).join(', '));
  const guidehref = await p.$$eval('.lat-help-roles a', (a) => a.map((x) => x.href).find((h) => h.includes('for=guide')) || '');
  ok('Guía en su curso: el botón del guía no sale del curso', guidehref.includes('/local/alertatemprana/index.php') && guidehref.includes('id=3'), guidehref);
  t = await p.go(guidehref.replace(cfg.base + '', ''));
  ok('Guía en su curso: ayuda del guía dentro del curso, sin «Volver»', /Ayuda para el profesor guía/.test(t) && (await p.$$('.lat-back')).length === 0 && JSON.stringify(await p.roles()) === JSON.stringify(['Profesor', 'Profesor guía y jefe de año']));
  await p.go('/local/alertatemprana/mybrigades.php');
  const helpurl = (await p.$$eval('.lat-hub-actions a', (a) => a.map((x) => x.href))).find((h) => h.includes('help.php')) || '';
  await p.go(helpurl.replace(cfg.base + '', ''));
  const back = await p.$$eval('.lat-back a', (a) => a.map((x) => [x.textContent.trim(), x.href]));
  ok('Ayuda del guía fuera del curso: «Volver a Mi brigada»', back.length === 1 && /Volver a Mi brigada/.test(back[0][0]) && back[0][1].includes('mybrigades.php'), JSON.stringify(back));
  await p.go('/local/alertatemprana/index.php?id=3&view=help');
  t = await p.evaluate(() => document.getElementById('lat-help').textContent);
  ok('Ayuda del profesor: ya no explica el papel del guía, remite', /Avisar al profesor guía/.test(t) && !/El administrador entra por/.test(t));

  // Guía: nota nueva, corregirla y borrarla (24 horas).
  await p.go('/local/alertatemprana/global.php?userid=' + STUDENT);
  ok('Vista global: línea del profesor guía', /Profesor guía: Gustavo Guía Prueba/.test(await p.text()));
  await p.select('#lat-note-course', '0');
  await p.type('#lat-note-text', 'Nota de prueba para corregir (se borra en la prueba).');
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('.lat-note-form button')]);
  await wait(1200);
  const edit = await p.$('.lat-note-edit summary');
  ok('Nota propia: opción «Corregir o borrar (hasta …)»', !!edit && /Corregir o borrar \(hasta/.test(await p.evaluate((e) => e.textContent, edit)));
  await edit.click();
  const area = await p.$('.lat-note-edit textarea');
  await p.evaluate((a) => { a.value = ''; }, area);
  await area.type('Nota de prueba corregida (se borra en la prueba).');
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('.lat-note-edit button[type=submit]')]);
  await wait(1200);
  t = await p.text();
  ok('Nota corregida y marcada', /Nota corregida/.test(t) && /Nota de prueba corregida/.test(t) && /Corregida el/.test(t));
  const notes = await p.$('#lat-notes');
  if (notes) { await notes.screenshot({ path: path.join(OUT, '02_nota_corregida.png') }); }
  const del = await p.$eval('.lat-note-edit a.text-danger', (a) => a.href);
  t = await p.go(del.replace(cfg.base + '', ''));
  ok('Borrar pide confirmación', /¿Borrar esta nota\?/.test(t));
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('form button.btn-primary[type=submit]')]);
  await wait(1200);
  t = await p.text();
  ok('Nota borrada', /Nota borrada/.test(t) && !/Nota de prueba corregida/.test(t));
  // Notas de prueba que quedaron de un intento anterior a medias: se borran igual.
  for (let i = 0; i < 5; i++) {
    const left = await p.$$eval('.lat-note', (n) => n.filter((x) => /se borra en la prueba/.test(x.textContent))
      .map((x) => (x.querySelector('.lat-note-edit a.text-danger') || {}).href).filter(Boolean));
    if (!left.length) { break; }
    await p.go(left[0].replace(cfg.base + '', ''));
    await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('form button.btn-primary[type=submit]')]);
    await wait(1000);
  }
  const noticeedit = await p.$$eval('.lat-note', (n) => n.filter((x) => x.querySelector('.lat-st-notice') && x.querySelector('.lat-note-edit')).length);
  ok('Los avisos de los profesores no ofrecen corrección', noticeedit === 0);

  // Profesor (Pepe), guía de 4to - G1: en la ficha de su propio guiado no aparece «Avisar al profesor guía».
  p = await session('profesor', cfg.password('teacher'));
  if (G1) {
    await p.go('/local/alertatemprana/index.php?id=4&view=student&userid=' + G1);
    const btns = await p.$$eval('.lat-hero-actions a', (a) => a.map((x) => x.textContent.trim()));
    t = await p.text();
    ok('Pepe, guía del estudiante: sin botón para avisarse a sí mismo', !btns.some((x) => /Avisar/.test(x)) && !/no tiene profesor guía ni jefe/.test(t), btns.join(', '));
  }
  // Diagnóstico de guías: Cuarto Año tiene brigadas sin guía y no tiene jefe de año.
  t = await p.go('/local/alertatemprana/index.php?id=4&view=diagnostics');
  ok('Diagnóstico INF: brigadas sin guía y sin jefe de año', /Sin profesor guía: 4to - G2/.test(t) && /no tiene jefe de año/.test(t));
  await p.go('/local/alertatemprana/index.php?id=2&view=diagnostics');
  t = await p.evaluate(() => document.body.textContent);
  ok('Diagnóstico BIO: todas con guía', /brigadas del curso tienen profesor guía/.test(t));
  // Excel de la lista de estudiantes con la columna del profesor guía.
  const st = await p.fetchFile(cfg.base + '/local/alertatemprana/xlsx.php?id=2&type=students', 'estudiantes_bio.xlsx');
  ok('Excel de estudiantes descargado', st === 200);
  const st2 = await p.fetchFile(cfg.base + '/local/alertatemprana/xlsx.php?id=3&type=expedientes', 'expedientes_met.xlsx');
  ok('Excel de expedientes descargado', st2 === 200);

  // Admin: ayuda de administración, con los botones de sus papeles.
  p = await session('admin', cfg.password('admin'));
  t = await p.go('/local/alertatemprana/help.php?for=admin');
  ok('Admin: ayuda de administración', /Ayuda para la administración/.test(t) && /Al empezar un curso académico/.test(t));
  ok('Admin: botones guía y administración', JSON.stringify(await p.roles()) === JSON.stringify(['Profesor guía y jefe de año', 'Administración']), (await p.roles()).join(', '));
  await p.screenshot({ path: path.join(OUT, '03_ayuda_admin.png') });
  await p.go('/local/alertatemprana/mybrigades.php?tab=all');
  const ab = await p.$$eval('.lat-hub-actions a', (a) => a.map((x) => [x.textContent.trim(), x.href]));
  ok('Admin en Todos los cursos: «Ayuda» lleva a la de administración', ab.some((x) => x[0] === 'Ayuda' && x[1].includes('for=admin')));
  ok('Sin errores de JavaScript', jserr.length === 0, jserr.join(' | '));
  await b.close();
  console.log(res.filter(Boolean).length + '/' + res.length + ' OK');
})().catch((e) => { console.error(e); process.exit(1); });
