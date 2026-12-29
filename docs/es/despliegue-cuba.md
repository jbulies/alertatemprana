# Alerta temprana en la educación superior cubana

Esta guía deja el plugin como funciona en una facultad de ciencias médicas: brigadas, profesor guía, jefe de año, expediente de riesgo oficial y calificaciones de 2 a 5. Para el resto de las instituciones basta con el [README](README.md).

## 1. Instalar

1. Descarga el ZIP completo de la [última versión](https://github.com/jbulies/alertatemprana/releases) (`alertatemprana_<versión>.zip`, el que trae español y portugués).
2. Copia la carpeta `alertatemprana` en `public/local/` de tu Moodle 5.x (en un hosting con cPanel, sube el ZIP con el administrador de archivos y descomprímelo allí).
3. Entra como administrador en *Administración del sitio → Notificaciones* y confirma.

Para actualizar, sobrescribe la carpeta y vuelve a *Notificaciones*.

## 2. Elegir el perfil

En *Administración del sitio → Extensiones → Extensiones locales → Alerta temprana*, pon **Perfil institucional** en **Educación médica cubana** y guarda.

El perfil activa:

- el expediente de riesgo con el modelo oficial y sus campos propios;
- el análisis de ítem con 5, 4, 3 y 2, la promoción y la calidad;
- las notas por pregunta de 2 a 5 con las tablas de decisiones de la Instrucción No. 3;
- los diagnósticos de la escala de 2 a 5.

En la misma página revisa **Nombre de la institución** (sale en el expediente), **Nota máxima de la escala de la facultad** (5) y **Nota mínima de aprobación (%)** (60 %, es decir, 3 de 5).

Si el sitio ya tenía el plugin de una versión anterior, aparece un aviso amarillo para elegir el perfil: pulsa *Mantener educación médica cubana*.

## 3. Importar los términos

El plugin dice por defecto «grupo», «profesor tutor» y «coordinador de año». Para que diga **brigada**, **profesor guía** y **jefe de año**:

1. En la página de ajustes del plugin, con el perfil cubano, usa el enlace **Descargue el archivo de términos** (también está en el ZIP: `terminology/cuba/local_alertatemprana.php`). El enlace está siempre ahí y, si una versión nueva trae términos sin importar, un aviso amarillo dice cuántos: repite entonces la importación.
2. Pulsa el enlace **Personalización de idioma → Importar cadenas personalizadas** del mismo aviso (o ve a *Administración del sitio → Idioma → Personalización de idioma*, elige **Español (es)** y pulsa **Importar cadenas personalizadas**). Moodle actualiza primero su copia del paquete de idioma, con una barra de progreso, y después abre la importación.
3. Sube el archivo y confirma. Todas las cadenas deben salir en verde; si alguna dice «no encontrada», Moodle no actualizó su copia: vuelve al paso 2.
4. Pulsa **Guardar los cambios en el paquete de idioma**.

Solo cambian los textos de Alerta temprana: el resto de Moodle sigue diciendo «grupo». Al actualizar a una versión nueva, vuelve a importar el archivo, que puede traer cadenas nuevas.

## 4. Organizar los años y las brigadas

El plugin toma las brigadas de las **cohortes de la categoría** de cada año.

1. Crea una categoría por año (por ejemplo *Medicina / Primer Año*). Los cursos pueden estar en ella o en subcategorías de semestre.
2. En cada categoría de año crea una cohorte por brigada (*Administración del sitio → Usuarios → Cohortes*, eligiendo la categoría como contexto): «Brigada 1.1», «Brigada 1.2»…
3. Añade a cada estudiante a **una sola** brigada de su año.

Las cohortes del sitio no se usan. Una cohorte con todo el año (por ejemplo, la que sirve para matricular) no molesta: el plugin la reconoce y no la toma como brigada.

## 5. Nombrar jefes de año y profesores guía

1. El administrador entra en el acceso **Alerta temprana** de la barra superior y pulsa **Jefes de año y profesores guía**.
2. En cada año nombra al **jefe de año**, con fecha de inicio y de fin (recomendado: el último día del curso académico).
3. El jefe de año, desde **Mi año**, nombra al **profesor guía** de cada brigada.

No hace falta matricularlos en los cursos ni crear roles: el acceso nace del nombramiento. El ajuste *Notas que ve el profesor tutor* decide si el guía ve solo el nivel de riesgo, las evaluaciones desaprobadas o todas.

## 6. Evaluaciones cualitativas (opcional)

Los talleres o clases calificados con **Mal, Regular, Bien y Excelente** cuentan en el riesgo si se califican en Moodle con una escala:

1. En *Administración del sitio → Calificaciones → Escalas*, crea una escala estándar con las opciones, de la peor a la mejor, separadas por comas: `Mal, Regular, Bien, Excelente`.
2. En cada taller (o elemento manual del libro de calificaciones), elige *Tipo: Escala* y esa escala.

Con el perfil cubano, una escala de cuatro opciones equivale a 2, 3, 4 y 5 y aprueba desde Regular, sin configurar nada más. Si un taller exige otra cosa, pon su *Calificación para aprobar*.

## 7. Comprobar

- En cada curso, la pestaña **Alerta temprana → Diagnóstico** revisa lo que puede falsear el cálculo: escala, fechas del curso, notas, cron y brigadas sin guía.
- El **cron** de Moodle debe ejecutarse (la tarea diaria guarda el riesgo de cada día y envía los avisos), y el **registro estándar** debe estar activado.
