// Configuración de las pruebas de navegador: variables de entorno o config.local.js (que no se sube al repositorio).
// Copie config.example.js como config.local.js y ajústelo a su Moodle de pruebas.
const fs = require('fs');
const path = require('path');

const file = path.join(__dirname, 'config.local.js');
const local = fs.existsSync(file) ? require(file) : {};
const pick = (env, key, fallback) => process.env[env] || local[key] || fallback;

module.exports = {
  // Dirección del Moodle de pruebas, sin barra final.
  base: pick('AT_BASE', 'base', 'http://localhost'),
  // Chrome o Chromium para puppeteer-core.
  chrome: pick('AT_CHROME', 'chrome', 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe'),
  // Carpeta de Moodle (la que tiene admin/cli) y PHP, para las pruebas que cambian un ajuste.
  moodle: pick('AT_MOODLE', 'moodle', ''),
  php: pick('AT_PHP', 'php', 'php'),
  phpargs: local.phpargs || (process.env.AT_PHPINI ? ['-c', process.env.AT_PHPINI] : []),
  // Contraseñas de los usuarios de prueba (administrador; profesores, guías y jefes de año).
  password: (kind) => (kind === 'admin' ? pick('AT_ADMIN_PASS', 'adminpass', '') : pick('AT_TEACHER_PASS', 'teacherpass', '')),
};
