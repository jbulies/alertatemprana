// Busca tablas que se desbordan y celdas apretadas en todas las pantallas del plugin: node anchos.js
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const out = path.join(__dirname, 'capturas', 'capturas_anchos');
fs.mkdirSync(out, { recursive: true });
const USERS = { profesor: ['profesor', cfg.password('teacher')], admin: ['admin', cfg.password('admin')], jefe: ['jefeanio', cfg.password('teacher')], guia: ['guia', cfg.password('teacher')] };
const PAGES = [
  ['curso_resumen', 'profesor', '/local/alertatemprana/index.php?id=2'],
  ['curso_estudiantes', 'profesor', '/local/alertatemprana/index.php?id=2&view=students'],
  ['curso_ficha', 'profesor', '/local/alertatemprana/index.php?id=2&view=student&userid=32'],
  ['curso_seguimiento', 'profesor', '/local/alertatemprana/index.php?id=2&view=followup'],
  ['curso_expedientes', 'profesor', '/local/alertatemprana/index.php?id=2&view=expedientes'],
  ['curso_expediente', 'profesor', '/local/alertatemprana/expediente.php?id=2&userid=32'],
  ['curso_item_pregunta', 'profesor', '/local/alertatemprana/index.php?id=2&view=item&item=551'],
  ['curso_item_cuestionario', 'profesor', '/local/alertatemprana/index.php?id=2&view=item&item=550'],
  ['curso_item_aleatorio', 'profesor', '/local/alertatemprana/index.php?id=2&view=item&item=553'],
  ['curso_planilla', 'profesor', '/local/alertatemprana/index.php?id=2&view=itemscores&item=551'],
  ['curso_validacion', 'profesor', '/local/alertatemprana/index.php?id=2&view=validation&item=24&cutoff=2026-10-17'],
  ['curso_diagnostico', 'profesor', '/local/alertatemprana/index.php?id=2&view=diagnostics'],
  ['curso_estudiantes_jefe', 'jefe', '/local/alertatemprana/index.php?id=2&view=students'],
  ['mi_brigada', 'guia', '/local/alertatemprana/mybrigades.php'],
  ['mi_anio', 'jefe', '/local/alertatemprana/mybrigades.php'],
  ['ficha_global_guia', 'guia', '/local/alertatemprana/global.php?userid=32'],
  ['todos_los_cursos', 'admin', '/local/alertatemprana/mybrigades.php?tab=all'],
  ['ficha_global_admin', 'admin', '/local/alertatemprana/global.php?userid=32'],
  ['nombramientos', 'admin', '/local/alertatemprana/guides.php?categoryid=9'],
  ['recesos', 'admin', '/local/alertatemprana/recess.php'],
];

(async () => {
  const b = await puppeteer.launch({ executablePath: cfg.chrome, headless: 'new' });
  const pages = {};
  const page = async (who) => {
    if (!pages[who]) {
      const p = await (await b.createBrowserContext()).newPage();
      p.setDefaultNavigationTimeout(180000);
      await p.goto(cfg.base + '/login/index.php', { waitUntil: 'load' });
      await p.type('#username', USERS[who][0]);
      await p.type('#password', USERS[who][1]);
      await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginbtn')]);
      pages[who] = p;
    }
    return pages[who];
  };
  for (const width of [1366, 1280]) {
    console.log(`\n=== ${width} px`);
    for (const [name, who, url] of PAGES) {
      const p = await page(who);
      await p.setViewport({ width, height: 900 });
      await p.goto(cfg.base + '' + url, { waitUntil: 'load' });
      await new Promise((r) => setTimeout(r, 800));
      const res = await p.evaluate(() => {
        const issues = [];
        // Tablas más anchas que su contenedor (aparece barra horizontal).
        document.querySelectorAll('.lat-wrap .lat-scroll').forEach((s) => {
          if (s.scrollWidth > s.clientWidth + 2) {
            const head = [...s.querySelectorAll('thead th')].map((th) => th.textContent.trim()).filter(Boolean).slice(0, 3).join(' / ');
            issues.push(`tabla desbordada ${s.scrollWidth - s.clientWidth}px (${head})`);
          }
        });
        // Nombres de estudiante partidos en 3 o más líneas.
        let squeezed = 0;
        document.querySelectorAll('.lat-wrap .lat-case-name, .lat-wrap .lat-person a').forEach((a) => {

          if (a.getClientRects().length >= 3) {
            squeezed++;
          }
        });
        if (squeezed) {
          issues.push(`${squeezed} nombres en 3+ líneas`);
        }
        // Página entera más ancha que la ventana.
        if (document.documentElement.scrollWidth > window.innerWidth + 2) {
          issues.push(`página desbordada ${document.documentElement.scrollWidth - window.innerWidth}px`);
        }
        return issues;
      });
      console.log((res.length ? 'MAL  ' : 'bien ') + name + (res.length ? ': ' + res.join('; ') : ''));
      if (res.length) {
        await p.screenshot({ path: path.join(out, `${width}_${name}.png`), fullPage: true });
      }
    }
  }
  await b.close();
})().catch((e) => { console.error(e.message); process.exit(1); });
