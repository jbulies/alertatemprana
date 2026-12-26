// 0.16.1: año de cada asignatura, % en riesgo por año y enlaces a las preguntas del cuestionario: node panorama_preguntas.js
const puppeteer = require('puppeteer-core');
const path = require('path');
const fs = require('fs');
const cfg = require('./config');
const out = path.join(__dirname, 'capturas', 'capturas_0161');
fs.mkdirSync(out, { recursive: true });
let ok = 0;
let bad = 0;
const check = (cond, msg) => {
  console.log((cond ? 'bien ' : 'MAL  ') + msg);
  cond ? ok++ : bad++;
};
(async () => {
  const b = await puppeteer.launch({ executablePath: cfg.chrome, headless: 'new' });
  const login = async (user, pass) => {
    const p = await (await b.createBrowserContext()).newPage();
    p.setDefaultNavigationTimeout(180000);
    p.on('pageerror', (e) => console.log('ERROR JS: ' + e.message));
    await p.setViewport({ width: 1366, height: 1600 });
    await p.goto(cfg.base + '/login/index.php', { waitUntil: 'load' });
    await p.type('#username', user);
    await p.type('#password', pass);
    await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginbtn')]);
    return p;
  };

  // Panorama del sitio (admin).
  const a = await login('admin', cfg.password('admin'));
  await a.goto(cfg.base + '/local/alertatemprana/mybrigades.php?tab=all', { waitUntil: 'load' });
  const pan = await a.evaluate(() => {
    const tables = [...document.querySelectorAll('.lat-site-table')];
    const years = tables[0];
    const heads = [...years.querySelectorAll('thead th')].map((t) => t.textContent.trim());
    const rows = [...years.querySelectorAll('tbody tr')].map((r) => [...r.children].map((c) => c.textContent.trim().replace(/\s+/g, ' ')));
    const subj = [...tables[1].querySelectorAll('tbody th')].map((t) => t.innerText.replace(/\n/g, ' | '));
    return { heads, rows, subj, most: [...years.querySelectorAll('tbody tr')].map((r) => r.classList.contains('lat-row-riskiest')) };
  });
  console.log(JSON.stringify(pan, null, 1));
  check(pan.rows.some((r) => r[2] !== '—') && pan.rows.every((r) => r[2] === '—' || /^\d+ %/.test(r[2])),
    'el % en riesgo junto a la barra de cada año con datos');
  // Los del porcentaje más alto, todos si empatan; ninguno si todos los años con datos tienen el mismo.
  const pcts = pan.rows.map((r) => (r[2] === '—' ? null : parseInt(r[2], 10)));
  const known = pcts.filter((v) => v !== null);
  const max = Math.max(...known);
  const differ = known.some((v) => v !== max);
  check(differ ? pan.most.some(Boolean) && pan.most.every((m, i) => !m || pcts[i] === max) : !pan.most.some(Boolean),
    `«Mayor riesgo» solo en los años del máximo (${pan.most.filter(Boolean).length} marcados)`);
  check(pan.subj.length > 0 && pan.subj.every((t) => t.includes(' · ')), 'cada asignatura muestra su año en la misma línea');
  const sec = await a.$('.lat-site-grid');
  await sec.screenshot({ path: path.join(out, 'panorama.png') });

  // Excel y PDF del panorama se descargan sin error.
  for (const url of ['/local/alertatemprana/global.php?export=pdf', '/local/alertatemprana/global.php?export=xlsx']) {
    const r = await a.evaluate(async (u) => {
      const res = await fetch(u, { credentials: 'same-origin' });
      return [res.status, res.headers.get('content-type'), (await res.arrayBuffer()).byteLength];
    }, cfg.base + '' + url);
    check(r[0] === 200 && !/html/.test(r[1]) && r[2] > 3000, `descarga ${url}: ${r.join(' ')}`);
  }

  // Preguntas del cuestionario: texto normal (sin enlaces) con el nombre en el banco y el enunciado sin las opciones.
  const p = await login('profesor', cfg.password('teacher'));
  await p.goto(cfg.base + '/local/alertatemprana/index.php?id=2&view=item&item=550', { waitUntil: 'load' });
  const qrows = await p.$$eval('.lat-qrow', (rs) => rs.map((r) => [r.querySelectorAll('a').length, r.textContent.replace(/\s+/g, ' ').trim()]));
  console.log(qrows.map((r) => r[1]).join('\n'));
  check(qrows.length >= 2 && qrows.every((r) => r[0] === 0), 'las preguntas más fáciles y difíciles son texto, sin enlaces');
  check(qrows.every((r) => / · P\d+ — /.test(r[1])), 'cada una muestra su nombre en el banco y el enunciado');
  check(qrows.every((r) => !/: (One|Two|Three|Four);/.test(r[1])), 'sin las opciones de respuesta al final');
  const tlinks = await p.$$eval('.lat-qa-table a', (as) => as.length);
  check(tlinks === 0, 'la tabla por pregunta no tiene enlaces');
  // Cuestionario con preguntas aleatorias (ítem 553): análisis por pregunta del banco, no por posición.
  await p.goto(cfg.base + '/local/alertatemprana/index.php?id=2&view=item&item=553', { waitUntil: 'load' });
  const bank = await p.evaluate(() => {
    const qa = document.getElementById('lat-qa');
    const heads = [...qa.querySelectorAll('.lat-qa-table thead th')].map((t) => t.textContent.trim());
    const rows = [...qa.querySelectorAll('.lat-qa-table tbody tr')].map((r) => ({
      name: r.querySelector('th').innerText.split('\n')[0],
      dec: r.querySelector('.lat-qa-dec .lat-pill').textContent.trim(),
    }));
    const list = [...document.querySelectorAll('.lat-qrow')].map((r) => r.textContent.replace(/\s+/g, ' ').trim());
    return { heads, rows, list, kpi: qa.querySelector('.lat-kpi .lat-kpi-label').textContent.trim(),
      chart: !!qa.querySelector('canvas'), matrix: !!qa.querySelector('.lat-qa-matrix'), text: qa.innerText };
  });
  console.log(bank.rows.map((r) => r.name + ' → ' + r.dec).join('\n'));
  check(bank.rows.length >= 15 && bank.rows.some((r) => /^Banco \d+/.test(r.name)), `una fila por pregunta del banco (${bank.rows.length})`);
  check(bank.heads.includes('Respondieron') && !bank.heads.includes('α sin ella'), 'columna «Respondieron» y sin «α sin ella»');
  check(/Preguntas del banco/.test(bank.kpi) && /La confiabilidad \(α\) no se calcula/.test(bank.text), 'sin α, y se explica');
  check(!bank.chart && !bank.matrix, 'sin gráfico ni tabla por brigada (preguntas distintas por estudiante)');
  check(bank.rows[0].dec === 'Revisar ya', `primero lo más grave (${bank.rows[0].name}: ${bank.rows[0].dec})`);
  const b13 = bank.rows.find((r) => r.name.startsWith('Banco 13'));
  check(b13 && b13.dec === 'Revisar ya', `la pregunta mal planteada se detecta (${b13 && b13.dec})`);
  check(bank.rows.some((r) => r.dec === 'Pocas respuestas'), 'las de menos de 5 respuestas: «Pocas respuestas»');
  check(bank.list.length >= 2 && bank.list.every((t) => /Banco \d+|Pregunta \d+/.test(t)), 'más fáciles y difíciles por pregunta del banco');
  check(bank.list.every((t) => !/Banco 16/.test(t)), 'en la lista no entran las de menos de 5 respuestas');
  await p.goto(cfg.base + '/local/alertatemprana/index.php?id=2&view=item&item=550', { waitUntil: 'load' });

  await p.bringToFront();
  const sec2 = await p.evaluateHandle(() => document.querySelector('.lat-qrow').closest('section'));
  await sec2.asElement().screenshot({ path: path.join(out, 'preguntas.png') });
  console.log(`\n${ok} bien, ${bad} mal`);
  await b.close();
})().catch((e) => { console.error(e.message); process.exit(1); });
