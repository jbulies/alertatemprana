// Recesos (0.34.0): suspender las clases, aviso en las pantallas, reanudar y borrar: node receso.js
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const out = path.join(__dirname, 'capturas', 'capturas_receso');
fs.mkdirSync(out, { recursive: true });
let ok = 0;
let fail = 0;
const check = (cond, msg) => { console.log((cond ? 'OK   ' : 'FALLA') + ' ' + msg); cond ? ok++ : fail++; };
const page = cfg.base + '/local/alertatemprana/recess.php';

async function login(b, user, pass) {
  const ctx = await b.createBrowserContext();
  const p = await ctx.newPage();
  p.setDefaultNavigationTimeout(90000);
  p.on('pageerror', (e) => { console.log('ERROR JS: ' + e.message); fail++; });
  await p.setViewport({ width: 1440, height: 900 });
  await p.goto(cfg.base + '/login/index.php', { waitUntil: 'load' });
  await p.type('#username', user);
  await p.type('#password', pass);
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginbtn')]);
  return p;
}
const text = (p) => p.$eval('#page', (e) => e.innerText);
const open = (p, url) => p.goto(url.startsWith('http') ? url : cfg.base + url, { waitUntil: 'load' });
const submit = (p, sel) => Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.$eval(sel, (e) => e.click())]);
const setdate = (p, name, d) => p.evaluate((n, y, m, day) => {
  const set = (k, v) => { const e = document.querySelector(`[name="${n}[${k}]"]`); e.disabled = false; e.value = v; };
  set('day', day); set('month', m); set('year', y);
}, name, d.getFullYear(), d.getMonth() + 1, d.getDate());

(async () => {
  const b = await puppeteer.launch({ executablePath: cfg.chrome, headless: 'new' });
  try {
    const p = await login(b, 'admin', cfg.password('admin'));
    await open(p, page);
    if ((await p.$$('table.lat-table tbody tr')).length) {
      throw new Error('Ya hay recesos registrados: no se tocan. Bórrelos antes de esta prueba.');
    }
    await p.screenshot({ path: path.join(out, '1_vacio.png') });
    const start = new Date(Date.now() - 10 * 864e5);
    await submit(p, 'a.btn-primary[href*="action=edit"]');
    await p.waitForSelector('[id^=fitem_id_categories] .form-autocomplete-selection', { timeout: 20000 });
    check((await p.$eval('[id^=fitem_id_categories]', (e) => e.innerText)).includes('Todo el sitio'), 'formulario: por defecto, todo el sitio');
    await p.screenshot({ path: path.join(out, '2_formulario.png') });
    // Fecha de regreso anterior al inicio: se rechaza.
    await p.$eval('[name="end[enabled]"][type=checkbox]', (e) => { e.click(); });
    await setdate(p, 'start', start);
    await setdate(p, 'end', new Date(Date.now() - 12 * 864e5));
    await submit(p, '#id_submitbutton');
    check((await text(p)).includes('Las clases deben reanudarse después'), 'fechas al revés: se explica el error');
    await p.$eval('[name="end[enabled]"][type=checkbox]', (e) => { e.click(); });
    await submit(p, '#id_submitbutton');
    let t = await text(p);
    check(t.includes('Clases suspendidas desde el') && t.includes('Todo el sitio'), 'receso abierto en todo el sitio');
    await p.screenshot({ path: path.join(out, '3_abierto.png') });
    await p.setViewport({ width: 390, height: 900 });
    await p.screenshot({ path: path.join(out, '4_movil.png') });
    const wide = await p.evaluate(() => document.documentElement.scrollWidth);
    check(wide <= 400, `móvil sin desborde (${wide}px)`);
    await p.setViewport({ width: 1440, height: 900 });

    await open(p, '/local/alertatemprana/mybrigades.php?tab=all');
    check((await text(p)).includes('Clases suspendidas desde el'), 'dirección: aviso en Todos los cursos');
    await p.screenshot({ path: path.join(out, '5_direccion.png') });
    await open(p, '/local/alertatemprana/index.php?id=3');
    check((await text(p)).includes('Los días sin clases no cuentan como inactividad'), 'curso en marcha: aviso');
    await p.screenshot({ path: path.join(out, '6_curso.png') });
    await open(p, '/local/alertatemprana/index.php?id=4');
    check(!(await text(p)).includes('Los días sin clases no cuentan'), 'curso terminado: sin aviso de receso');
    await open(p, '/local/alertatemprana/help.php?for=admin');
    check((await p.$eval('#admin-recesos', (e) => e.textContent)).includes('Suspender las clases'), 'ayuda: sección Recesos');

    const g = await login(b, 'jefeanio', cfg.password('teacher'));
    await open(g, '/local/alertatemprana/mybrigades.php');
    check((await text(g)).includes('Clases suspendidas desde el'), 'Mi año: aviso');
    await open(g, page);
    check(!(await g.$('a[href*="action=edit"]')), 'coordinador: no puede suspender las clases');

    await open(p, page);
    await submit(p, 'a[href*="resume=1"]');
    await submit(p, '#id_submitbutton');
    t = await text(p);
    check(!t.includes('Clases suspendidas desde el') && t.includes('Terminado'), 'reanudar: hoy ya es día de clase');
  } catch (e) {
    check(false, e.message);
  } finally {
    // Se deja como estaba: se borra el receso creado aquí (solo si la prueba llegó a crearlo).
    if (ok) {
      const p = await login(b, 'admin', cfg.password('admin'));
      await open(p, page);
      if (await p.$('a[href*="action=delete"]')) {
        await submit(p, 'a[href*="action=delete"]');
        await submit(p, 'form[action*="recess.php"] button.btn-primary[type=submit]');
        check((await text(p)).includes('No hay ningún receso registrado'), 'borrar: sin recesos');
      }
    }
    await b.close();
  }
  console.log(`${ok} bien, ${fail} mal`);
  process.exit(fail ? 1 : 0);
})();
