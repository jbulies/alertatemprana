// Idiomas: las pantallas del plugin en inglés y portugués sin textos en español (y en portugués, sin inglés de
// reserva), y la ayuda en el idioma del usuario. node idiomas.js
// El idioma se elige con el parámetro estándar de Moodle ?lang=, que dura toda la sesión; necesita el paquete de
// idioma portugués instalado en el Moodle de pruebas.
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const out = path.join(__dirname, 'capturas', 'idiomas');
fs.mkdirSync(out, { recursive: true });
const AT = cfg.base + '/local/alertatemprana/';
let ok = 0;
let bad = 0;
const check = (cond, msg) => {
  console.log((cond ? 'bien ' : 'MAL  ') + msg);
  cond ? ok++ : bad++;
};

// Palabras de la interfaz que solo existen en español (no aparecen en los datos de prueba: nombres de cursos,
// estudiantes o brigadas).
const SPANISH = /\b(Seguimiento|Configuración|Expedientes?|puntaje|Desaprobad[oa]s?|asignaturas?|Ayuda|Riesgo (?:alto|medio|bajo)|Estudiantes|Resumen|Evaluaciones|Último acceso|Sin datos|Volver|Ver detalle)\b/;
// Inglés de reserva en una pantalla en portugués.
const ENGLISH = /\b(Students|Follow-up|Risk file|Settings|Overview|High risk|Medium risk|No data|View detail|Help for)\b/;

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
  ['guia', 'teacher', 'ayuda del guía', 'help.php?for=guide'],
  ['admin', 'admin', 'Todos los cursos', 'global.php'],
  ['admin', 'admin', 'estudiante con historial', 'global.php?userid=124'],
  ['admin', 'admin', 'ayuda de la administración', 'help.php?for=admin'],
];
const TITLES = { en: 'Help', pt: 'Ajuda' };

(async () => {
  const b = await puppeteer.launch({ executablePath: cfg.chrome, headless: 'new' });
  for (const lang of ['en', 'pt']) {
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
      await p.goto(cfg.base + '/my/?lang=' + lang, { waitUntil: 'load' });
      sessions[user] = p;
      return p;
    };
    for (const [user, kind, name, url] of PAGES) {
      const p = await login(user, kind);
      await p.goto(AT + url, { waitUntil: 'load' });
      const res = await p.evaluate(() => {
        const root = document.querySelector('.lat-wrap');
        if (!root) {
          return null;
        }
        root.querySelectorAll('details').forEach((d) => { d.open = true; });
        // Fuera del texto: nombres de personas, cursos y brigadas (datos, no interfaz).
        const clone = root.cloneNode(true);
        clone.querySelectorAll('select option, .lat-name, .lat-usertext, a[href*="user/view.php"], a[href*="userid="]').forEach((e) => e.remove());
        return { text: clone.innerText, lang: document.documentElement.lang, h3: (root.querySelector('h3') || {}).innerText };
      });
      if (res === null) {
        check(false, `${lang} ${name}: no se encontró el contenido del plugin`);
        continue;
      }
      const es = res.text.match(SPANISH);
      const en = lang === 'pt' ? res.text.match(ENGLISH) : null;
      const ctx = (m) => (m ? res.text.substr(Math.max(0, m.index - 40), 100).replace(/\s+/g, ' ') : '');
      check(res.lang.startsWith(lang), `${lang} ${name}: página en ${res.lang}`);
      check(!es, `${lang} ${name}: sin español${es ? ` («${es[0]}» en: …${ctx(es)}…)` : ''}`);
      if (lang === 'pt') {
        check(!en, `${lang} ${name}: sin inglés${en ? ` («${en[0]}» en: …${ctx(en)}…)` : ''}`);
      }
      if (/ayuda/.test(name)) {
        check((res.h3 || '').startsWith(TITLES[lang]), `${lang} ${name}: manual en su idioma («${res.h3}»)`);
      }
      await p.screenshot({ path: path.join(out, `${lang}_${name.replace(/[^a-z0-9]+/gi, '_')}.png`), fullPage: false });
    }
  }
  console.log(`\n${ok} bien, ${bad} mal (capturas en capturas/idiomas)`);
  await b.close();
  process.exit(bad ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(1); });
