// 0.17.7: el análisis por pregunta según el tamaño del examen: node tamano_examen.js
// Ítems de Bioestadística: 554 (3 preguntas), 551 (5) y 555 (7, creado con crear7.php).
const puppeteer = require('puppeteer-core');
const cfg = require('./config');
const BASE = cfg.base + '/local/alertatemprana/index.php?id=2&view=item&item=';
let ok = 0;
let bad = 0;
const check = (cond, msg) => {
  console.log((cond ? 'bien ' : 'MAL  ') + msg);
  cond ? ok++ : bad++;
};

(async () => {
  const b = await puppeteer.launch({ executablePath: cfg.chrome, headless: 'new' });
  const p = await b.newPage();
  p.setDefaultNavigationTimeout(180000);
  p.on('pageerror', (e) => console.log('ERROR JS: ' + e.message));
  await p.setViewport({ width: 1366, height: 1000 });
  await p.goto(cfg.base + '/login/index.php', { waitUntil: 'load' });
  await p.type('#username', 'admin');
  await p.type('#password', cfg.password('admin'));
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#loginbtn')]);

  const info = async (item) => {
    await p.goto(BASE + item, { waitUntil: 'load' });
    return p.evaluate(() => {
      const rows = [...document.querySelectorAll('.lat-qa-table tbody tr')];
      const kpis = [...document.querySelectorAll('.lat-qa-kpis .lat-kpi')];
      const dkpi = kpis.find((k) => /Discriminación media/.test(k.innerText));
      return {
        explain: !!document.querySelector('.lat-qa-explain'),
        mid: (document.querySelector('.lat-qa-midnote') || {}).innerText || '',
        dpills: rows.filter((r) => r.children[0] && r.querySelectorAll('td.lat-qa-measure')[1]
          && r.querySelectorAll('td.lat-qa-measure')[1].querySelector('.lat-pill')).length,
        rcolored: [...document.querySelectorAll('.lat-qa-table td.lat-qa-num span')]
          .filter((s) => /lat-lv[123]-text/.test(s.className)).length,
        dkpinote: dkpi ? dkpi.innerText : '',
        dkpiclass: dkpi ? dkpi.className : '',
        hardpills: [...document.querySelectorAll('.lat-qa-table .lat-pill')].filter((s) => s.innerText.trim() === 'Algo difícil')
          .map((s) => s.className + '|' + s.title),
        oldhard: [...document.querySelectorAll('.lat-qa-table .lat-pill')].filter((s) => s.innerText.trim() === 'Difícil').length,
      };
    });
  };

  // 3 preguntas: caja completa; D y r sin color ni calificativo.
  const a = await info(554);
  check(a.explain, '3 preguntas: caja «Cómo leer estos resultados»');
  check(!a.mid, '3 preguntas: sin la nota breve');
  check(a.dpills === 0, `3 preguntas: la D sin calificativo (${a.dpills})`);
  check(a.rcolored === 0, `3 preguntas: la r sin color (${a.rcolored})`);
  check(/Orientativa en un examen de 3 preguntas/.test(a.dkpinote) && /lat-kpi-total/.test(a.dkpiclass),
    'tarjeta de la D: «Orientativa» y sin color');
  check(a.hardpills.length > 0 && a.hardpills.every((h) => /lat-lv1/.test(h) && /no el % de aprobados/.test(h)),
    `«Algo difícil» sin ámbar y con la explicación de p (${a.hardpills.length})`);
  check(a.oldhard === 0, 'ya no aparece «Difícil» a secas');

  // 5 preguntas, α baja: nota breve con la proyección; D con calificativo.
  const c = await info(551);
  check(!c.explain, '5 preguntas: sin la caja completa');
  check(/^Examen de 5 preguntas\./.test(c.mid) && /Spearman-Brown/.test(c.mid) && /discriminación \(D\)/.test(c.mid),
    '5 preguntas: nota breve con la α proyectada y la D');
  check(c.dpills > 0, `5 preguntas: la D con calificativo (${c.dpills})`);
  check(!/Orientativa/.test(c.dkpinote), '5 preguntas: la tarjeta de la D se valora');

  // 7 preguntas, α buena: nota breve solo con la D.
  const d = await info(555);
  check(!d.explain, '7 preguntas: sin la caja completa');
  check(/^Examen de 7 preguntas\./.test(d.mid) && !/Spearman-Brown/.test(d.mid) && /discriminación \(D\)/.test(d.mid),
    '7 preguntas: nota breve solo con la D (la α ya llega a 0,70)');
  check(d.dpills === 7, `7 preguntas: las 7 con calificativo de la D (${d.dpills})`);

  console.log(`\n${ok} bien, ${bad} mal`);
  await b.close();
})().catch((e) => { console.error(e.message); process.exit(1); });
