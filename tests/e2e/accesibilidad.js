// Accesibilidad (WCAG 2.1 A y AA) de las páginas del plugin con axe-core: node accesibilidad.js
// Se revisa solo el contenido del plugin (.lat-wrap), no el tema de Moodle.
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const out = path.join(__dirname, 'capturas', 'accesibilidad');
fs.mkdirSync(out, { recursive: true });
const AT = cfg.base + '/local/alertatemprana/';
const AXE = require.resolve('axe-core/axe.min.js');
let ok = 0;
let bad = 0;
const check = (cond, msg) => {
  console.log((cond ? 'bien ' : 'MAL  ') + msg);
  cond ? ok++ : bad++;
};

// Páginas por papel: [usuario, contraseña, nombre, dirección, acción opcional antes de revisar].
const PAGES = [
  ['profesor', 'teacher', 'curso: resumen', 'index.php?id=2'],
  ['profesor', 'teacher', 'curso: estudiantes', 'index.php?id=2&view=students'],
  ['profesor', 'teacher', 'curso: ficha', 'index.php?id=2&view=student&userid=26'],
  ['profesor', 'teacher', 'curso: seguimiento', 'index.php?id=2&view=followup'],
  ['profesor', 'teacher', 'curso: expedientes', 'index.php?id=2&view=expedientes'],
  ['profesor', 'teacher', 'curso: análisis de una evaluación', 'index.php?id=2&view=item&item=555'],
  ['profesor', 'teacher', 'curso: diagnóstico', 'index.php?id=2&view=diagnostics'],
  ['profesor', 'teacher', 'curso: ayuda', 'index.php?id=2&view=help'],
  ['jefeanio', 'teacher', 'Mi año', 'mybrigades.php'],
  ['guia', 'teacher', 'Mi brigada', 'mybrigades.php'],
  ['admin', 'admin', 'Todos los cursos', 'global.php'],
  ['admin', 'admin', 'estudiante con historial', 'global.php?userid=124'],
  ['admin', 'admin', 'vista de un año', 'mybrigades.php?year=13'],
  ['admin', 'admin', 'ayuda de la administración', 'help.php?for=admin'],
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
  const report = [];
  for (const [user, kind, name, url] of PAGES) {
    const p = await login(user, kind);
    await p.goto(AT + url, { waitUntil: 'load' });
    // Los <details> se abren para revisar también su contenido.
    await p.evaluate(() => document.querySelectorAll('.lat-wrap details').forEach((d) => { d.open = true; }));
    await p.addScriptTag({ path: AXE });
    const res = await p.evaluate(async () => {
      const root = document.querySelector('.lat-wrap');
      if (!root) {
        return null;
      }
      const r = await window.axe.run(root, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] } });
      return r.violations.map((v) => ({ id: v.id, impact: v.impact, help: v.help, n: v.nodes.length,
        nodes: v.nodes.map((x) => {
          const d = (x.any[0] && x.any[0].data) || {};
          return { target: x.target.join(' '), html: x.html.slice(0, 140), fg: d.fgColor, bg: d.bgColor, ratio: d.contrastRatio,
            need: d.expectedContrastRatio };
        }) }));
    });
    if (res === null) {
      check(false, `${name}: no se encontró el contenido del plugin`);
      continue;
    }
    report.push({ name, url, violations: res });
    check(res.length === 0, `${name}: ${res.length ? res.map((v) => `${v.id} (${v.impact}, ${v.n})`).join('; ') : 'sin problemas'}`);
  }
  fs.writeFileSync(path.join(out, 'informe.json'), JSON.stringify(report, null, 2));
  console.log(`\n${ok} bien, ${bad} mal (detalle en capturas/accesibilidad/informe.json)`);
  await b.close();
  process.exit(bad ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(1); });
