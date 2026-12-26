// Tarjetas de la dirección: cada una abre la lista con tantos estudiantes como dice su cifra, queda marcada y solo
// entonces aparece el botón de los filtros que se abren desde ellas. node tarjetas.js
const puppeteer = require('puppeteer-core');
const cfg = require('./config');
let bad = 0;
const check = (cond, msg) => {
  console.log((cond ? 'bien ' : 'MAL  ') + msg);
  bad += cond ? 0 : 1;
};

(async () => {
  const b = await puppeteer.launch({ executablePath: cfg.chrome, headless: 'new' });
  const p = await b.newPage();
  p.setDefaultNavigationTimeout(180000);
  await p.setViewport({ width: 1366, height: 900 });
  await p.goto(cfg.base + '/login/index.php', { waitUntil: 'load' });
  await p.type('#username', 'admin');
  await p.type('#password', cfg.password('admin'));
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginbtn')]);
  for (const page of ['mybrigades.php?tab=all', 'global.php']) {
    await p.goto(cfg.base + '/local/alertatemprana/' + page, { waitUntil: 'load' });
    const cards = await p.$$eval('.lat-site-kpis .lat-kpi', (ks) => ks.map((k) => ({ url: k.href || '',
      n: parseInt(k.querySelector('.lat-kpi-value').textContent, 10), label: k.querySelector('.lat-kpi-label').textContent.trim() })));
    check(cards.length >= 5 && cards.every((c) => c.url), `${page}: ${cards.length} tarjetas, todas con enlace`);
    for (const c of cards) {
      if (!c.url.includes('filter=')) {
        const r = await p.evaluate(async (u) => (await fetch(u, { credentials: 'same-origin' })).status, c.url);
        check(r === 200 && c.url.includes('guides.php'), `${page}: «${c.label}» abre los nombramientos`);
        continue;
      }
      await p.goto(c.url, { waitUntil: 'load' });
      const r = await p.evaluate(() => ({
        total: parseInt(document.querySelector('#lat-glist').nextElementSibling.textContent.replace(/\D+/, ''), 10),
        on: [...document.querySelectorAll('.lat-kpi-on[aria-current="true"] .lat-kpi-label')].map((e) => e.textContent.trim()),
        chip: document.querySelectorAll('.lat-chip.is-active').length,
        open: document.querySelector('details.lat-panorama').open,
      }));
      check(r.total === c.n, `${page}: «${c.label}» ${c.n} = lista ${r.total}`);
      // En el móvil, nada de la lista se sale de su tarjeta (tampoco la línea que explica por qué está el estudiante).
      await p.setViewport({ width: 390, height: 900 });
      const cut = await p.$$eval('.lat-wrap .lat-table.lat-cards td div', (es) => es.filter((e) => e.offsetParent
        && e.scrollWidth > e.clientWidth + 1).length);
      await p.setViewport({ width: 1366, height: 900 });
      check(cut === 0, `${page}: «${c.label}» cabe en el móvil${cut ? ` (${cut} elementos se salen)` : ''}`);
      check(r.on.length === 1 && r.on[0] === c.label && r.chip === 1 && r.open, `${page}: «${c.label}» queda marcada, con su botón`);
    }
    // Al llegar desde una tarjeta en el móvil, la lista queda a la vista aunque las gráficas de arriba se dibujen después.
    await p.setViewport({ width: 390, height: 844 });
    await p.goto('about:blank');
    await p.goto(cards[0].url, { waitUntil: 'load' });
    await new Promise((r) => setTimeout(r, 2500));
    const top = await p.$eval('#lat-glist', (e) => Math.round(e.getBoundingClientRect().top));
    check(top >= 0 && top < 200, `${page}: al pulsar una tarjeta en el móvil se ve la lista (a ${top} px del borde)`);
    await p.setViewport({ width: 1366, height: 900 });
  }
  await b.close();
  process.exit(bad ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(1); });
