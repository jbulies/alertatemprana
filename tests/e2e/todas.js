// Ejecuta todas las pruebas de navegador una tras otra y resume el resultado: node todas.js [suite ...]
const { spawnSync } = require('child_process');
const path = require('path');

const SUITES = ['sitio', 'informes', 'desaprobado', 'direccion', 'tarjetas', 'receso', 'historial', 'ayuda', 'panorama_preguntas', 'notas_pregunta',
  'tamano_examen', 'anchos', 'huecos', 'filtros', 'opciones', 'ajustes_curso', 'accesibilidad', 'idiomas', 'oscuro'];
const chosen = process.argv.slice(2).length ? process.argv.slice(2) : SUITES;
const summary = [];
for (const name of chosen) {
  const started = Date.now();
  const r = spawnSync(process.execPath, [path.join(__dirname, name + '.js')], { encoding: 'utf8', env: process.env });
  const out = (r.stdout || '') + (r.stderr || '');
  const bad = out.split('\n').filter((l) => /^(MAL|FALLA)/.test(l));
  summary.push({ name, ok: r.status === 0 && bad.length === 0, secs: Math.round((Date.now() - started) / 1000), bad });
  console.log(`${r.status === 0 && !bad.length ? 'bien' : 'MAL '}  ${name} (${summary[summary.length - 1].secs} s)`);
  bad.forEach((l) => console.log('      ' + l));
  if (r.status !== 0 && !bad.length) {
    console.log('      ' + out.trim().split('\n').slice(-3).join('\n      '));
  }
}
const failed = summary.filter((s) => !s.ok);
console.log(`\n${summary.length - failed.length} de ${summary.length} suites sin fallos`);
process.exit(failed.length ? 1 : 0);
