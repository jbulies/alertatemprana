// Ajustes del curso: con Alerta temprana activada por la categoría (no por defecto en todo el sitio), la casilla de
// «Editar ajustes del curso» sale marcada y guardar esos ajustes sin tocarla no la desactiva. Cambia dos ajustes del
// plugin durante la prueba y los deja como estaban. node ajustes_curso.js
const puppeteer = require('puppeteer-core');
const path = require('path');
const { execFileSync } = require('child_process');
const cfg = require('./config');
const COURSE = 2;
let ok = 0;
let bad = 0;
const check = (cond, msg) => {
  console.log((cond ? 'bien ' : 'MAL  ') + msg);
  cond ? ok++ : bad++;
};
const cli = (args) => execFileSync(cfg.php, [...cfg.phpargs, path.join(cfg.moodle, 'admin', 'cli', 'cfg.php'),
  '--component=local_alertatemprana', ...args], { cwd: cfg.moodle, encoding: 'utf8' }).trim();
const getcfg = (name) => cli(['--name=' + name]);
const setcfg = (name, value) => cli(['--name=' + name, '--set=' + value]);

(async () => {
  if (!cfg.moodle) {
    console.log('MAL  falta la carpeta de Moodle (AT_MOODLE o moodle en config.local.js)');
    process.exit(1);
  }
  const saved = { enabledbydefault: getcfg('enabledbydefault'), enabledcategories: getcfg('enabledcategories') };
  const b = await puppeteer.launch({ executablePath: cfg.chrome, headless: 'new' });
  try {
    const p = await b.newPage();
    p.setDefaultNavigationTimeout(180000);
    await p.setViewport({ width: 1366, height: 1000 });
    await p.goto(cfg.base + '/login/index.php', { waitUntil: 'load' });
    await p.type('#username', 'admin');
    await p.type('#password', cfg.password('admin'));
    await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginbtn')]);
    const edit = cfg.base + '/course/edit.php?id=' + COURSE;
    await p.goto(edit, { waitUntil: 'load' });
    const category = await p.$eval('[name="category"]', (s) => s.value);
    // Solo activada por la categoría del curso.
    setcfg('enabledbydefault', '0');
    setcfg('enabledcategories', category);
    const checked = async () => {
      await p.goto(edit, { waitUntil: 'load' });
      return p.$eval('input[type=checkbox][name=local_alertatemprana_enabled]', (c) => c.checked);
    };
    check(await checked(), 'activada por la categoría: la casilla sale marcada');
    // Guardar los ajustes del curso sin tocar la casilla.
    // La barra inferior de Moodle entra deslizándose: hasta entonces el botón está fuera de la pantalla.
    await p.waitForFunction(() => {
      const r = document.querySelector('#id_saveanddisplay').getBoundingClientRect();
      return r.height > 0 && r.bottom <= window.innerHeight;
    });
    await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#id_saveanddisplay')]);
    await p.goto(cfg.base + '/local/alertatemprana/index.php?id=' + COURSE, { waitUntil: 'load' });
    const disabled = await p.evaluate(() => !!document.querySelector('.lat-empty .lat-title')
      && !document.querySelector('.lat-kpis'));
    check(!disabled, 'tras guardar los ajustes del curso sin tocar la casilla, sigue activada');
    check(await checked(), 'y la casilla sigue marcada');
  } finally {
    setcfg('enabledbydefault', saved.enabledbydefault);
    setcfg('enabledcategories', saved.enabledcategories);
    await b.close();
  }
  console.log(`\n${ok} bien, ${bad} mal (ajustes del plugin restaurados)`);
  process.exit(bad ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(1); });
