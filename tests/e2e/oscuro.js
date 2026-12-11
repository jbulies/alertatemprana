// Modo oscuro: con data-bs-theme="dark" (como lo activa un tema de Moodle con Bootstrap 5.3) el plugin pasa a sus
// colores oscuros, todo el texto mantiene el contraste WCAG AA (axe-core) y no queda ninguna superficie blanca salvo la
// placa de los gráficos. Sin el atributo, los colores claros no cambian. node oscuro.js
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const out = path.join(__dirname, 'capturas', 'oscuro');
fs.mkdirSync(out, { recursive: true });
const AT = cfg.base + '/local/alertatemprana/';
const AXE = require.resolve('axe-core/axe.min.js');
let ok = 0;
let bad = 0;
const check = (cond, msg) => {
  console.log((cond ? 'bien ' : 'MAL  ') + msg);
  cond ? ok++ : bad++;
};

const PAGES = [
  ['profesor', 'teacher', 'curso_resumen', 'index.php?id=2'],
  ['profesor', 'teacher', 'curso_estudiantes', 'index.php?id=2&view=students'],
  ['profesor', 'teacher', 'curso_ficha', 'index.php?id=2&view=student&userid=26'],
  ['profesor', 'teacher', 'curso_seguimiento', 'index.php?id=2&view=followup'],
  ['profesor', 'teacher', 'curso_expedientes', 'index.php?id=2&view=expedientes'],
  ['profesor', 'teacher', 'curso_item', 'index.php?id=2&view=item&item=555'],
  ['profesor', 'teacher', 'curso_diagnostico', 'index.php?id=2&view=diagnostics'],
  ['profesor', 'teacher', 'curso_validacion', 'index.php?id=2&view=validation'],
  ['profesor', 'teacher', 'curso_ayuda', 'index.php?id=2&view=help'],
  ['jefeanio', 'teacher', 'mi_anio', 'mybrigades.php'],
  ['guia', 'teacher', 'mi_brigada', 'mybrigades.php'],
  ['admin', 'admin', 'todos_los_cursos', 'global.php'],
  ['admin', 'admin', 'estudiante_historial', 'global.php?userid=124'],
  ['admin', 'admin', 'ayuda_admin', 'help.php?for=admin'],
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
    // En claro, la superficie de las tarjetas sigue siendo blanca.
    const light = await p.evaluate(() => getComputedStyle(document.body).getPropertyValue('--lat-surface').trim());
    await p.evaluate(() => {
      document.documentElement.setAttribute('data-bs-theme', 'dark');
      document.querySelectorAll('.lat-wrap details').forEach((d) => { d.open = true; });
    });
    // Los gráficos (Chart.js) se dibujan después de cargar la página.
    await p.waitForFunction(() => [...document.querySelectorAll('.lat-wrap .chart-area')].every((c) => c.querySelector('canvas')), { timeout: 20000 }).catch(() => {});
    await new Promise((r) => setTimeout(r, 1500));
    await p.screenshot({ path: path.join(out, `${name}.png`), fullPage: true });
    await p.addScriptTag({ path: AXE });
    const res = await p.evaluate(async () => {
      const root = document.querySelector('.lat-wrap');
      if (!root) {
        return null;
      }
      // Superficies que siguen blancas en oscuro (salvo la placa de los gráficos y los controles del tema).
      const white = [];
      root.querySelectorAll('*').forEach((e) => {
        const bg = getComputedStyle(e).backgroundColor;
        if (/^rgb\(255, 255, 255\)$/.test(bg) && e.tagName !== 'CANVAS' && !e.closest('.chart-area, .form-control, .form-select, .btn, input, select, textarea')) {
          white.push(e.tagName.toLowerCase() + (e.className && typeof e.className === 'string' ? '.' + e.className.trim().split(/\s+/).join('.') : ''));
        }
      });
      const r = await window.axe.run(root, { runOnly: { type: 'rule', values: ['color-contrast', 'link-in-text-block'] } });
      return {
        surface: getComputedStyle(document.body).getPropertyValue('--lat-surface').trim(),
        white: [...new Set(white)].slice(0, 6),
        violations: r.violations.map((v) => ({ id: v.id, n: v.nodes.length,
          nodes: v.nodes.slice(0, 4).map((x) => {
            const d = (x.any[0] && x.any[0].data) || {};
            return `${x.target.join(' ')} ${d.fgColor}/${d.bgColor} ${d.contrastRatio}`;
          }) })),
      };
    });
    if (res === null) {
      check(false, `${name}: no se encontró el contenido del plugin`);
      continue;
    }
    check(light === '#fff', `${name}: en claro la superficie es blanca (${light})`);
    check(res.surface === '#212529', `${name}: en oscuro la superficie es oscura (${res.surface})`);
    check(res.white.length === 0, `${name}: sin superficies blancas${res.white.length ? ': ' + res.white.join(', ') : ''}`);
    check(res.violations.length === 0, `${name}: contraste${res.violations.length ? ' ' + JSON.stringify(res.violations) : ' correcto'}`);
  }
  console.log(`\n${ok} bien, ${bad} mal (capturas en capturas/oscuro)`);
  await b.close();
  process.exit(bad ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(1); });
