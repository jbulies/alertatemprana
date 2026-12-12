# Pruebas de navegador de Alerta temprana

Recorren el plugin como lo haría cada usuario (profesor, profesor guía, jefe de año y dirección) en un Moodle de pruebas:
pantallas, filtros (también por asignatura), la casilla de los ajustes del curso, descargas de Excel y PDF, historial, anchos de tablas a 1366 y 1280 px, accesibilidad (WCAG 2.1 A y
AA con axe-core), idiomas (inglés y portugués sin restos de español), huecos en blanco entre tarjetas y modo oscuro del tema. Complementan las pruebas PHPUnit de `tests/` y no forman parte del plugin instalado (el ZIP del
repositorio no las incluye).

## Preparación

1. Un Moodle de pruebas (nunca el de producción) con el plugin instalado y la tarea nocturna ejecutada.
2. Los datos de prueba: los scripts de `datos/` crean el curso Bioestadística (BIO-2026), sus estudiantes, brigadas,
   profesores guía, jefes de año, exámenes con notas por pregunta y el volumen de 400 estudiantes. Se ejecutan con el PHP
   del Moodle de pruebas desde la carpeta del plugin (o indicando `AT_MOODLE_CONFIG` con la ruta del `config.php`), con
   las contraseñas en variables de entorno:

   ```bat
   set AT_TEACHER_PASS=...
   set AT_STUDENT_PASS=...
   php tests/e2e/datos/datos_prueba.php
   ```

   El orden habitual: `datos_prueba`, `datos_brigadas`, `datos_guias`, `datos_seguimiento`, `datos_noeditor`,
   `datos_cuestionario_preguntas`, `datos_notas_pregunta`, `datos_cuestionario_aleatorio`, `datos_examen_tres_preguntas`,
   `datos_examen_siete_preguntas`, `datos_volumen` y `datos_sin_evaluaciones` (una asignatura sin evaluaciones en
   Moodle, cuyo riesgo no se calcula). `medir_volumen.php` mide tiempos y consultas.
3. Node.js 20 o superior y Chrome. En esta carpeta: `npm install`. La suite `idiomas` necesita el paquete de idioma
   portugués (`pt`) instalado en el Moodle de pruebas.
4. Copie `config.example.js` como `config.local.js` (no se sube al repositorio) y ponga la dirección del Moodle, la ruta
   de Chrome, de Moodle y de PHP y las contraseñas de prueba. También se pueden dar con variables de entorno (`AT_BASE`,
   `AT_CHROME`, `AT_MOODLE`, `AT_PHP`, `AT_PHPINI`, `AT_ADMIN_PASS`, `AT_TEACHER_PASS`).

## Ejecución

```bash
node todas.js              # todas las suites, con un resumen
node todas.js historial    # solo algunas
node accesibilidad.js      # una suite suelta
```

Cada suite escribe «bien» o «MAL» por comprobación y termina con un resumen; las capturas de pantalla y los archivos
descargados quedan en `capturas/` (fuera del repositorio). Algunas cifras dependen de la fecha (días sin entrar): si la
página global y la vista de un año no coinciden, ejecute antes la tarea nocturna para renovar la instantánea del día.
