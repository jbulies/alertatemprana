// Registrar seguimiento, «¿Qué pasó?»: en móvil y en escritorio, cada opción va en su línea, con el texto junto a su
// círculo (no debajo) y la etiqueta detrás, alineada con el texto. node opciones.js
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
  await p.goto(cfg.base + '/login/index.php', { waitUntil: 'load' });
  await p.type('#username', 'profesor');
  await p.type('#password', cfg.password('teacher'));
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginbtn')]);
  await p.goto(cfg.base + '/local/alertatemprana/followup.php?id=2&userid=32', { waitUntil: 'load' });
  for (const width of [320, 360, 412, 768, 1366, 1900]) {
    await p.setViewport({ width, height: 900 });
    const rows = await p.$$eval('#fgroup_id_statusgroup label', (ls) => ls.map((l) => {
      const radio = l.querySelector('input').getBoundingClientRect();
      const lines = [...l.querySelector('span:not(.lat-status)').getClientRects()];
      const state = l.querySelector('.lat-status').getBoundingClientRect();
      const row = l.getBoundingClientRect();
      const middle = radio.top + radio.height / 2;
      return { top: row.top, bottom: row.bottom,
        beside: middle > lines[0].top && middle < lines[0].bottom && radio.right <= lines[0].left,
        aligned: lines.every((x) => Math.abs(x.left - lines[0].left) < 1.5) && state.left >= lines[0].left - 1.5,
        inside: state.right <= row.right + 1 };
    }));
    check(rows.length === 4 && rows.every((r) => r.beside), `${width} px: el texto empieza junto a su círculo`);
    check(rows.every((r) => r.aligned && r.inside), `${width} px: líneas y etiqueta alineadas con el texto`);
    check(rows.every((r, i) => !i || r.top >= rows[i - 1].bottom), `${width} px: una opción por línea`);
  }
  await b.close();
  process.exit(bad ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(1); });
