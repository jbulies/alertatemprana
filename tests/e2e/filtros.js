// Filtros de la lista de Mi año y Mi brigada: con una asignatura elegida, la fila es la de esa asignatura (riesgo,
// cursos en riesgo, seguimiento) y las situaciones del filtro se evalúan en ella; la brigada del panorama y las cifras de
// arriba muestran exactamente lo suyo (limpian los demás filtros). node filtros.js
const puppeteer = require('puppeteer-core');
const cfg = require('./config');
const AT = cfg.base + '/local/alertatemprana/';
let ok = 0;
let bad = 0;
const check = (cond, msg) => {
  console.log((cond ? 'bien ' : 'MAL  ') + msg);
  cond ? ok++ : bad++;
};

(async () => {
  const b = await puppeteer.launch({ executablePath: cfg.chrome, headless: 'new' });
  for (const [user, who] of [['jefeanio', 'jefe de año'], ['guia', 'profesor guía']]) {
    const ctx = await b.createBrowserContext();
    const p = await ctx.newPage();
    p.setDefaultNavigationTimeout(180000);
    await p.setViewport({ width: 1366, height: 1000 });
    await p.goto(cfg.base + '/login/index.php', { waitUntil: 'load' });
    await p.type('#username', user);
    await p.type('#password', cfg.password('teacher'));
    await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginbtn')]);
    await p.goto(AT + 'mybrigades.php', { waitUntil: 'load' });
    // Empezar sin filtros recordados.
    await p.evaluate(() => window.sessionStorage.clear());
    await p.goto(AT + 'mybrigades.php', { waitUntil: 'load' });

    const set = (sel, value) => p.evaluate((s, v) => {
      const el = document.querySelector(s);
      if (el) {
        el.value = v;
        el.dispatchEvent(new Event('change'));
      }
    }, sel, value);
    // Estado de la lista: filas visibles con su nivel mostrado y lo que debería ser según sus datos.
    const state = (c) => p.evaluate((cid) => {
      const lv = { 'lat-lv3': 3, 'lat-lv2': 2, 'lat-lv1': 1, 'lat-lv0': 0 };
      const rows = [...document.querySelectorAll('tr[data-lat-name]')];
      return rows.map((tr) => {
        const levels = JSON.parse(tr.getAttribute('data-lat-levels') || '{}');
        const pill = tr.querySelector('.lat-col-risk div:not([hidden]) > .lat-pill');
        const shownlevel = pill ? Object.keys(lv).filter((k) => pill.classList.contains(k)).map((k) => lv[k])[0] : null;
        const courses = [...tr.querySelectorAll('.lat-gcourse:not([hidden])')].map((d) => d.getAttribute('data-lat-cid'));
        const due = [...tr.querySelectorAll('.lat-col-risk div:not([hidden]) > .lat-due')].length;
        return { hidden: tr.hidden, enrolled: (' ' + tr.getAttribute('data-lat-courses') + ' ').indexOf(' ' + cid + ' ') !== -1,
          level: cid ? (levels[cid] ? levels[cid][0] : -1) : null, shownlevel, courses,
          unatt: (' ' + tr.getAttribute('data-lat-unatt') + ' ').indexOf(' ' + cid + ' ') !== -1, due,
          flags: ' ' + tr.getAttribute('data-lat-flags') + ' ' };
      });
    }, c);
    const subjects = await p.$$eval('#lat-gfc option', (os) => os.map((o) => o.value).filter(Boolean));
    check(subjects.length >= 1, `${who}: ${subjects.length} asignaturas en el filtro`);
    for (const c of subjects) {
      await set('#lat-gfs', '');
      await set('#lat-gfc', c);
      let rows = await state(c);
      const shown = rows.filter((r) => !r.hidden);
      check(shown.length > 0 && shown.every((r) => r.enrolled), `${who}, asignatura ${c}: ${shown.length} filas, todas la cursan`);
      check(shown.every((r) => r.shownlevel === Math.max(0, r.level)), `${who}, asignatura ${c}: el riesgo mostrado es el de esa asignatura`);
      check(shown.every((r) => r.courses.every((x) => x === c)), `${who}, asignatura ${c}: «Cursos en riesgo» solo muestra esa`);
      check(shown.every((r) => (r.due > 0) === r.unatt), `${who}, asignatura ${c}: «Sin seguimiento» solo si falta en esa`);
      for (const [s, want] of [['high', (r) => r.level === 3], ['medium', (r) => r.level === 2], ['unattended', (r) => r.unatt]]) {
        await set('#lat-gfs', s);
        rows = await state(c);
        const vis = rows.filter((r) => !r.hidden).length;
        const expected = rows.filter((r) => r.enrolled && want(r)).length;
        check(vis === expected, `${who}, asignatura ${c} + ${s}: ${vis} filas (esperadas ${expected})`);
      }
    }
    // Sin asignatura: el riesgo vuelve a ser el más alto de todas.
    await set('#lat-gfc', '');
    await set('#lat-gfs', 'high');
    let rows = await state('');
    const vis = rows.filter((r) => !r.hidden);
    check(vis.length === rows.filter((r) => r.flags.indexOf(' high ') !== -1).length && vis.every((r) => r.shownlevel === 3),
      `${who}: sin asignatura, «Riesgo alto» = nivel más alto entre todas (${vis.length})`);
    // Una cifra de arriba limpia los demás filtros.
    await set('#lat-gfc', subjects[0]);
    const kpi = await p.$('[data-lat-kpi="high"]');
    if (kpi) {
      await kpi.click();
      await new Promise((r) => setTimeout(r, 800));
      const st = await p.evaluate(() => [document.getElementById('lat-gfc').value, document.getElementById('lat-gfs').value]);
      check(st[0] === '' && st[1] === 'high', `${who}: la cifra «Riesgo alto» limpia la asignatura (${st.join(' / ')})`);
    }
    // Pulsar una brigada del panorama: solo esa brigada, sin los demás filtros.
    const blink = await p.$('[data-lat-brigade-link]');
    if (blink && await p.$('#lat-gfb')) {
      await set('#lat-gfc', subjects[0]);
      await set('#lat-gfs', 'medium');
      await p.evaluate(() => document.querySelector('details.lat-panorama, .lat-panorama').setAttribute('open', ''));
      await blink.click();
      await new Promise((r) => setTimeout(r, 800));
      const st = await p.evaluate(() => [document.getElementById('lat-gfb').value, document.getElementById('lat-gfc').value,
        document.getElementById('lat-gfs').value]);
      check(st[0] !== '' && st[1] === '' && st[2] === '', `${who}: la brigada del panorama deja solo ese filtro (${st.join(' / ')})`);
    }
    await ctx.close();
  }
  console.log(`\n${ok} bien, ${bad} mal`);
  await b.close();
  process.exit(bad ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(1); });
