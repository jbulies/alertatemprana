// Huecos en blanco: en cada fila de tarjetas puestas lado a lado (rejillas y columnas del plugin), la diferencia de
// alto entre el contenido de la más alta y el de la más baja. Por encima de MAXGAP, una tarjeta deja un hueco grande
// junto a la otra. También comprueba que los gráficos tienen su alto (no salen aplastados). node huecos.js
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const out = path.join(__dirname, 'capturas', 'huecos');
fs.mkdirSync(out, { recursive: true });
const AT = cfg.base + '/local/alertatemprana/';
// El peor caso esperado: «Requieren atención» con sus 8 casos junto a factores y actividad (unos 210 px).
const MAXGAP = 250;
let ok = 0;
let bad = 0;
const check = (cond, msg) => {
  console.log((cond ? 'bien ' : 'MAL  ') + msg);
  cond ? ok++ : bad++;
};

const PAGES = [
  ['profesor', 'teacher', 'curso_resumen', 'index.php?id=2'],
  ['profesor', 'teacher', 'curso_ficha', 'index.php?id=2&view=student&userid=26'],
  ['profesor', 'teacher', 'curso_item', 'index.php?id=2&view=item&item=551'],
  ['jefeanio', 'teacher', 'mi_anio', 'mybrigades.php'],
  ['guia', 'teacher', 'mi_brigada', 'mybrigades.php'],
  ['admin', 'admin', 'todos_los_cursos', 'global.php'],
];

(async () => {
  const b = await puppeteer.launch({ executablePath: cfg.chrome, headless: 'new' });
  const sessions = {};
  const login = async (user, kind) => {
    if (sessions[user]) {
      return sessions[user];
    }
    const ctx = await b.createBrowserContext();
    const p = await ctx.newPage();
    p.setDefaultNavigationTimeout(180000);
    await p.setViewport({ width: 1366, height: 1000 });
    await p.goto(cfg.base + '/login/index.php', { waitUntil: 'load' });
    await p.type('#username', user);
    await p.type('#password', cfg.password(kind));
    await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginbtn')]);
    sessions[user] = p;
    return p;
  };
  for (const [user, kind, name, url] of PAGES) {
    const p = await login(user, kind);
    await p.goto(AT + url, { waitUntil: 'load' });
    await p.evaluate(() => document.querySelectorAll('.lat-wrap details.lat-panorama').forEach((d) => { d.open = true; }));
    await new Promise((r) => setTimeout(r, 1500));
    const res = await p.evaluate(() => {
      const gaps = [];
      const root = document.querySelector('.lat-wrap');
      if (!root) {
        return null;
      }
      root.querySelectorAll('*').forEach((g) => {
        const cs = getComputedStyle(g);
        if (!['grid', 'flex'].includes(cs.display) || (cs.display === 'flex' && cs.flexDirection.startsWith('column'))) {
          return;
        }
        const kids = [...g.children].filter((c) => c.offsetHeight > 120 && c.offsetWidth > 250);
        const rows = {};
        kids.forEach((c) => {
          const top = Math.round(c.getBoundingClientRect().top);
          (rows[top] = rows[top] || []).push(c);
        });
        Object.values(rows).filter((row) => row.length > 1).forEach((row) => {
          // Alto del contenido de cada tarjeta, sin el estiramiento de la fila.
          const hs = row.map((c) => Math.round(Math.max(0, ...[...c.children].map((x) => x.getBoundingClientRect().bottom))
            - c.getBoundingClientRect().top));
          const title = (c) => ((c.querySelector('h4,h5') || {}).textContent || '').trim().slice(0, 30);
          gaps.push({ gap: Math.max(...hs) - Math.min(...hs), cards: row.map(title).join(' | ') });
        });
      });
      const charts = [...root.querySelectorAll('.lat-chart .chart-image')].map((c) => Math.round(c.getBoundingClientRect().height));
      return { gaps, charts };
    });
    if (res === null) {
      check(false, `${name}: no se encontró el contenido del plugin`);
      continue;
    }
    const worst = res.gaps.sort((x, y) => y.gap - x.gap)[0];
    check(!worst || worst.gap <= MAXGAP, `${name}: hueco mayor ${worst ? worst.gap + ' px (' + worst.cards + ')' : 'ninguno'}`);
    check(res.charts.every((h) => h >= 150), `${name}: gráficos con su alto (${res.charts.join(', ') || 'sin gráficos'} px)`);
    await p.screenshot({ path: path.join(out, `${name}.png`), fullPage: true });
  }
  console.log(`\n${ok} bien, ${bad} mal (capturas en capturas/huecos)`);
  await b.close();
  process.exit(bad ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(1); });
