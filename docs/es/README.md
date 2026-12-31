<h1 align="center">Alerta temprana</h1>

<p align="center">
  <strong>Detección oportuna del riesgo académico en Moodle</strong><br>
  Calcula, explica y da seguimiento al riesgo de cada estudiante, y comprueba con estadística si la alerta acierta.
</p>

<p align="center">
  <img alt="Moodle 5.0+" src="https://img.shields.io/badge/Moodle-5.0%2B-f98012?logo=moodle&logoColor=white">
  <img alt="PHP 8.3" src="https://img.shields.io/badge/PHP-8.3-777bb4?logo=php&logoColor=white">
  <img alt="Versión 0.40.0" src="https://img.shields.io/badge/versión-0.40.0%20beta-0e7c7b">
  <a href="https://github.com/jbulies/alertatemprana/actions/workflows/ci.yml"><img alt="Pruebas" src="https://github.com/jbulies/alertatemprana/actions/workflows/ci.yml/badge.svg"></a>
  <img alt="Licencia GPL v3" src="https://img.shields.io/badge/licencia-GPL%20v3-6b7c8a">
  <a href="https://doi.org/10.5281/zenodo.25128498"><img alt="DOI" src="https://zenodo.org/badge/DOI/10.5281/zenodo.25128498.svg"></a>
</p>

<p align="center"><a href="../../README.md">English</a> · <b>Español</b></p>

<p align="center">
  <img src="../img/summary.png" alt="Resumen del curso: estudiantes que requieren atención, factores de riesgo más frecuentes y actividad del grupo" width="820">
</p>

---

## Qué hace

| | |
|---|---|
| **Detecta** | Un puntaje de riesgo de 0 a 100 por estudiante y por asignatura, con los datos que Moodle ya registra: accesos, evaluaciones, tareas y foros. |
| **Explica** | Cada alerta muestra sus razones, indicador por indicador y regla por regla, con el dato real («11 de 12 evaluaciones desaprobadas»). |
| **Acompaña** | Seguimiento con fechas de revisión, mensajes al estudiante, acciones en bloque y el expediente de riesgo en Word o PDF. |
| **Valida** | Compara la alerta con el resultado real: sensibilidad, especificidad, valores predictivos, curva ROC y AUC con intervalos de confianza. |

Es solo para profesores y dirección: el estudiante no ve su puntaje.

## Capturas

<table>
  <tr>
    <td width="50%"><img src="../img/student.png" alt="Ficha del estudiante con el desglose del puntaje"><br><sub><b>Ficha del estudiante.</b> Por qué tiene ese puntaje y su evolución semanal.</sub></td>
    <td width="50%"><img src="../img/follow-up.png" alt="Seguimiento con los estudiantes por atender y el estado de cada caso"><br><sub><b>Seguimiento.</b> La lista de tareas: a quién atender, con sus motivos, y el estado de cada caso.</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="../img/site-overview.png" alt="Panorama del sitio: riesgo por año, seguimiento y lo desaprobado"><br><sub><b>Vista de la dirección.</b> Riesgo por año, estudiantes sin seguimiento y lo desaprobado, con su coordinador de año.</sub></td>
    <td width="50%"><img src="../img/my-year.png" alt="Vista del coordinador de año: cifras, riesgo por asignatura y riesgo por grupo"><br><sub><b>Mi año.</b> El coordinador de año y los tutores ven a sus estudiantes en todas sus asignaturas.</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="../img/item-analysis.png" alt="Análisis de una evaluación: resultados por grupo, aprobados y gráficos"><br><sub><b>Análisis de evaluaciones.</b> Resultados de cualquier evaluación por grupo, con sus gráficos y lo más destacado.</sub></td>
    <td width="50%"><img src="../img/validation.png" alt="Validación con curva ROC y matriz de confusión"><br><sub><b>Validación.</b> ¿Anticipó la alerta a quienes suspendieron? (datos simulados)</sub></td>
  </tr>
</table>

> Las capturas son de un entorno de prueba con estudiantes y datos ficticios.

## Instalación

**Requisitos:** Moodle 5.0 o superior. Probado en Moodle 5.3.1 con PHP 8.3, sobre MariaDB 11.4 y PostgreSQL 17.

**Idiomas:** inglés, español y portugués de Portugal, en pantallas, mensajes y manuales de ayuda. Cada usuario ve el plugin en el idioma que tiene en Moodle; si es otro, en inglés. El expediente de riesgo, por ser un documento oficial, sale en el idioma del sitio. Si el tema activa el modo oscuro, el plugin lo sigue.

1. Copia la carpeta `alertatemprana` en `local/` de tu Moodle (en Moodle 5.x: `<raíz>/public/local/alertatemprana`).
2. Entra como administrador en *Administración del sitio → Notificaciones* y confirma la instalación.
3. Revisa los ajustes en *Administración del sitio → Extensiones → Extensiones locales → Alerta temprana*. El primero es el **perfil institucional**: *General* (por defecto) o *Educación médica cubana*, que activa el expediente oficial, las notas de 2 a 5 con las tablas de decisiones y los diagnósticos de esa escala.

> [!NOTE]
> **Educación superior cubana.** La [guía de despliegue](despliegue-cuba.md) explica en pocos pasos cómo dejar el plugin como en una facultad de ciencias médicas: perfil, términos (brigada, profesor guía, jefe de año), cohortes por año, nombramientos y escala cualitativa.

> [!IMPORTANT]
> Necesita el **cron de Moodle** (la tarea diaria guarda las instantáneas y envía los avisos) y el **registro estándar** de Moodle activado (de ahí salen los accesos y la actividad).

> [!TIP]
> **Grupos desde las cohortes.** Si tus estudiantes están organizados en **cohortes de categoría** (por ejemplo, las cohortes «Grupo 1.1» y «Grupo 1.2» definidas en la categoría *Primer Año*), el plugin toma de ahí el grupo de cada estudiante en todos los cursos de esa categoría y sus subcategorías: columna, filtro, comparación por grupo, análisis por ítem, expediente y Excel. Cada estudiante debe estar en una sola cohorte de la categoría; las cohortes del sitio no se usan. Si la categoría no tiene cohortes, se usan los grupos del curso. Se cambia en el ajuste *Origen de los grupos*.

Para actualizar, copia la carpeta sobre la anterior y visita *Notificaciones*. Los cambios de cada versión están en [CHANGES.md](../../CHANGES.md) (en inglés).

## Cómo mide el riesgo

El puntaje es la media ponderada de ocho indicadores, agrupados en dos dimensiones. Los pesos se ajustan en cada curso.

| Participación · 30 % | | Rendimiento académico · 70 % | |
|---|---|---|---|
| Inactividad | 12 | Rendimiento en las evaluaciones | 30 |
| Frecuencia de acceso | 8 | Evaluaciones desaprobadas | 15 |
| Tendencia de actividad | 5 | Evaluaciones sin resultado | 15 |
| Participación en foros | 5 | Tareas sin entregar | 10 |

En cuanto hay evaluaciones, las notas predicen el riesgo mucho mejor que los accesos; al principio del curso, sin notas, el puntaje sale solo de la participación (los indicadores sin datos se omiten).

**Niveles:** 🟢 bajo (0–34) · 🟡 medio (35–59) · 🔴 alto (60–100). Tres **reglas** elevan el nivel aunque el puntaje sea bajo cuando hay una señal grave: muchos días sin entrar, promedio por debajo del aprobado o muchas evaluaciones desaprobadas. Si un estudiante del curso ya la desaprobó en un ciclo anterior, se marca **Repite**.

<details>
<summary><b>Detalle del cálculo</b></summary>

<br>

| Indicador | Qué mide |
|---|---|
| Inactividad | Días desde el último acceso (0 con ≤ 1 día; 1 al llegar a los días de riesgo alto). |
| Frecuencia de acceso | Días distintos con actividad en la ventana reciente frente a los esperados. |
| Tendencia de actividad | Caída de los días activos respecto del período anterior de igual duración. |
| Participación en foros | Mensajes en la ventana reciente (se ignora si nadie participa). |
| Rendimiento en las evaluaciones | Promedio **ponderado** (en %) de todas las evaluaciones del libro de calificaciones frente a la nota mínima. |
| Evaluaciones desaprobadas | Parte (según el peso) de las evaluaciones ya calificadas por debajo del aprobado. |
| Evaluaciones sin resultado | Parte (según el peso) de las evaluaciones ya aplicadas en las que el estudiante no tiene nota. Una evaluación del libro de calificaciones cuenta como aplicada cuando tiene nota el porcentaje fijado del grupo del estudiante (o del curso, si no tiene grupo); un cuestionario, cuando pasó su fecha de cierre. No cuentan las notas exentas. |
| Tareas sin entregar | Tareas vencidas sin entregar (las tardías cuentan la mitad). |

Cada indicador va de 0 (sin riesgo) a 1 (riesgo máximo). Los que no tienen datos suficientes se omiten y los demás pesos se reparten.

**Todas las evaluaciones del libro.** Se leen los cuestionarios (mejor intento), los elementos manuales (exámenes, seminarios, trabajos de control…) y cualquier actividad calificada. Cada una se compara con su propia «Calificación para aprobar» o, si no la tiene, con el porcentaje del curso (con la escala 0–5, 3 = 60 %). Las evaluaciones con escala de Moodle (por ejemplo, Mal, Regular, Bien, Excelente) cuentan si tienen «Calificación para aprobar»; con el perfil de la educación médica cubana, también una escala de cuatro opciones sin ella, que aprueba desde Regular. Una evaluación cuenta como «aplicada» cuando al menos el 50 % de la clase tiene nota, para no penalizar lo que el profesor aún no ha registrado.

**Pesos del libro de calificaciones.** Se respetan los pesos y las categorías del libro (media ponderada, media simple, natural…), de modo que un examen final pesa más que un seminario. Las evaluaciones con peso 0 y el crédito extra no cuentan.

**Reglas.** Se evalúan por separado y todas las que se cumplen aparecen como motivo:
- *Inactividad*: días sin acceso para riesgo medio y alto. Sola llega como máximo a riesgo medio: al llegar a los días de riesgo alto, el alto exige además una señal académica (regla combinada), o el doble de esos días sin entrar. Donde Moodle acompaña a las clases presenciales, no entrar no es abandono si las notas van bien. En cursos en línea se desactiva (*La inactividad sola llega como máximo a riesgo medio*).
- *Rendimiento*: promedio por debajo del aprobado (medio) o de un umbral más bajo (alto).
- *Evaluaciones desaprobadas*: 25 % del peso desaprobado (medio) o 50 % con al menos dos (alto).

**Fechas del curso.** Nada anterior al inicio del curso se lee. Las primeras semanas son preliminares (la regla de inactividad no actúa ni se envían avisos), y se acortan solas en rotaciones cortas. Con 4 semanas o menos, los casos en rojo se marcan como urgentes. Al terminar, el cálculo se congela en la fecha final.

**Siempre al día.** Las notas, entregas, intentos, mensajes de foro y matrículas se reflejan al momento. Solo el último acceso puede tardar hasta 30 minutos; el botón *Actualizar* recalcula en el acto.

**Como si fuera otra fecha.** Todo el cálculo puede hacerse con los datos que existían en una fecha pasada; por eso la validación funciona de inmediato con el historial de los cursos.

</details>

## Funciones

<details>
<summary><b>Vistas del curso</b></summary>

<br>

La pestaña **Alerta temprana** aparece en cada curso para profesores y gestores.

| Vista | Para qué sirve |
|---|---|
| **Resumen** | Calendario del curso, distribución por nivel, cifras clave, quién requiere atención, actividad, factores frecuentes, evolución y puntaje medio por grupo. |
| **Estudiantes** | Lista filtrable y ordenable, con acciones en bloque. Cada estudiante abre su **ficha**: motivos, desglose del puntaje, evolución con las intervenciones marcadas, actividad, evaluaciones, tareas e historial del caso. |
| **Seguimiento** | Casos sin atender, estados, revisiones y medidas pendientes, mensajes de apoyo. |
| **Análisis por ítem** | Cualquier evaluación del libro por grupo, repartida por las letras de calificación del curso o las opciones de su escala (con el perfil cubano, la tabla 5, 4, 3 y 2), gráficos y preguntas más difíciles. **Análisis por pregunta**: dificultad, discriminación, correlación, confiabilidad (α de Cronbach) y decisión recomendada para cada pregunta; en cuestionarios se calcula solo, en los demás ítems el profesor introduce la nota de cada pregunta en una planilla que se guarda sola. Con la escala de 2 a 5, la nota según la tabla de decisiones de la Instrucción No. 3 y su comparación con el libro. |
| **Expedientes** | Expediente de riesgo (con el perfil cubano, el modelo oficial), plan de medidas y exportación a Word o PDF. |
| **Validación** | Matriz de confusión, sensibilidad, especificidad, VPP, VPN, curva ROC, AUC, umbral de Youden y texto listo para el informe. |
| **Diagnóstico** | 23 comprobaciones de lo que puede falsear el cálculo (registros, fechas, notas, escalas, tareas, cron…). |
| **Configuración** | Pesos, umbrales, reglas, exclusiones, avisos y datos del expediente, por curso. |
| **Ayuda** | Manual del profesorado con buscador, preguntas frecuentes y glosario, con los valores reales del curso. |

</details>

<details>
<summary><b>Un estudiante en todos sus cursos</b></summary>

<br>

Desde la ficha (*Ver en todos sus cursos*) o el perfil del usuario: nivel, puntaje, motivos, notas, tareas y seguimiento en cada curso en marcha, factores que se repiten, evolución y últimos seguimientos. En la columna *Por qué*, la etiqueta de color es una regla cumplida y la gris, otro indicador que suma puntos. Los cursos terminados aparecen aparte como historial.

**Historial:** las asignaturas ya cerradas del estudiante, de todos los años, aunque el curso se haya reiniciado o borrado: resultado (aprobada o desaprobada según el total del curso o la nota final), evaluaciones desaprobadas, riesgo más alto, semanas en riesgo alto, seguimiento y el expediente completo, que se puede volver a descargar en PDF o Word. Se guarda al terminar cada curso y justo antes de reiniciarlo o borrarlo, y se conserva mientras exista el usuario (o los años que fije el ajuste *Conservar historial*). Lo ven la dirección, el coordinador de año y el profesor tutor; el profesor de la asignatura, solo si se activa *El profesor ve el historial del estudiante*. La marca y el filtro **Con antecedentes** (en *Mi año*, *Mi grupo* y la lista global) señalan a quien tuvo asignaturas desaprobadas o expedientes; son solo informativos.

Con el permiso `local/alertatemprana:viewglobal` (gestor por defecto) se ven todos los cursos y la **lista global** en *Administración del sitio → Informes → Alerta temprana: estudiantes en todos los cursos*: cada estudiante con las asignaturas en las que está en riesgo, su puntaje y su nivel, exportable a Excel. Para un coordinador sin rol de gestor, crea un rol de sistema con ese permiso.

</details>

<details>
<summary><b>Profesor tutor y coordinador de año</b></summary>

<br>

Cada grupo (cohorte de la categoría del año) puede tener un **profesor tutor**, y cada año un **coordinador de año**. El acceso nace de la asignación, con fechas, sin matricularlos en los cursos ni crear roles.

> **Terminología.** «Grupo», «profesor tutor» y «coordinador de año» se pueden cambiar por los nombres de tu institución con la *Personalización de idioma* de Moodle, y la ayuda del plugin los usa también. Para la educación superior cubana (brigada, profesor guía y jefe de año) el plugin trae el archivo listo [`terminology/cuba/local_alertatemprana.php`](../../terminology/cuba/local_alertatemprana.php): en *Administración del sitio → Idioma → Personalización de idioma*, elige *Español (es)*, pulsa *Importar cadenas personalizadas*, sube el archivo y guarda los cambios en el paquete de idioma.


- **Quién nombra:** el administrador nombra a los coordinadores de año; el coordinador de año, a los tutores de las cohortes de su categoría. El buscador encuentra a cualquier usuario activo del sitio por nombre, correo o número de identificación. Cada cambio queda en la historia.
- **Dónde:** un solo acceso en la barra superior de Moodle con el nombre del papel más alto: *Alerta temprana* (administrador o gestor: pestaña *Todos los cursos* y botón *Coordinadores de año y profesores tutores*), *Mi año* (coordinador de año: botón *Profesores tutores*) o *Mi grupo* (profesor tutor). Quien tiene varios papeles ve una pestaña por cada uno. La lista global sigue también en *Administración del sitio → Informes*.
- **Qué ven:** sus estudiantes en todas las asignaturas con el plugin activado: riesgo, asignaturas en riesgo, evaluaciones desaprobadas, seguimientos, expedientes y medidas vencidas. Al pulsar un estudiante, la vista de todos sus cursos con la lista de evaluaciones desaprobadas de cada asignatura.
- **Lo desaprobado:** las cifras de arriba filtran la lista al pulsarlas. *Con asignaturas desaprobadas* usa el **total del curso** del libro de calificaciones, leído como lo ve el estudiante (sobre lo calificado hasta hoy, con la calificación para aprobar del total o la del curso, a partir de 2 evaluaciones calificadas; la nota final que pone el profesor se marca como tal). El panorama trae una tabla *Por asignatura* con la barra de riesgo y lo desaprobado de cada una (con evaluaciones desaprobadas, con 3 o más, con el total desaprobado y la evaluación que más desaprueba). Si el libro está pendiente de recalcular, tiene un error de cálculo o el estudiante tiene notas ocultas, el total no se cuenta y se dice por qué. La lista se filtra por asignatura y situación, se ordena por lo desaprobado y se imprime tal como está filtrada.
- **Qué no ven:** notas que el estudiante aún no puede ver (evaluación o nota oculta), contenidos de los cursos, el libro completo, ni la edición de seguimientos o expedientes. El ajuste *Notas que ve el profesor tutor* permite mostrar solo el nivel o todas las evaluaciones calificadas (quien ve todos los cursos ve siempre al menos las desaprobadas).
- **Informes (Excel y PDF):** el tutor descarga el *Informe del grupo* (cifras, una fila por estudiante, evaluaciones desaprobadas y medidas pendientes). El coordinador de año descarga el *Informe del año*, pensado para comparar: una tabla por grupo (tutor, estudiantes, % en riesgo alto y medio, expedientes, medidas vencidas, sin seguimiento; los grupos sin tutor en rojo), otra por asignatura (estudiantes del año en riesgo en cada una y los grupos más afectadas) y los estudiantes en riesgo alto; los dos traen además la hoja o página *Desaprobado*. El administrador y el coordinador de año pueden sacar también el informe de cualquier grupo de su año desde *Coordinadores de año y profesores tutores*. Cada descarga queda en el registro.
- **Avisar al profesor tutor:** desde la ficha del estudiante en su curso, el profesor envía un aviso al tutor del grupo (si no tiene, al coordinador de año). Llega como mensaje de Moodle y queda en la historia del estudiante; en *Mi grupo* se marca el estudiante con avisos recientes.
- **Notas del tutor:** el tutor o el coordinador de año escribe sobre una asignatura; a su profesor le llega un mensaje, lee la nota en el historial del caso y la encuentra al principio de *Seguimiento* hasta que registre algo. La nota privada no la ven los profesores de las asignaturas. La ficha del estudiante reúne seguimientos, medidas, avisos y notas, asignatura por asignatura.
- **Notas del tutor:** en la vista del estudiante en todos sus cursos, el tutor y el coordinador de año escriben notas breves; su autor puede corregirlas o borrarlas durante 24 horas. Avisos y notas los ven el tutor (también el que lo sustituya), el coordinador de año y la administración; no los demás profesores ni el estudiante.
- **Aviso diario (opcional):** si la administración lo activa, el tutor recibe cada noche los estudiantes de su grupo que pasan a riesgo alto.
- **Alertas descartadas:** si el profesor descarta la alerta de un estudiante (baja médica, rotación…), esa asignatura no cuenta como riesgo para el tutor.
- **Resumen semanal:** cada lunes, un mensaje con los estudiantes en riesgo alto y su evolución desde el resumen anterior (quiénes son nuevos, cuántos salieron), quiénes están sin seguimiento, las medidas vencidas y los avisos recibidos; al coordinador de año, el desglose por grupo. Solo nombres y cifras, nunca notas ni textos de seguimiento (los nombres se pueden quitar en los ajustes). Si no hay nada que contar, llega una sola línea «sin novedades»; si aún no hay evaluaciones calificadas, no se envía. Se desactiva en el sitio o en las preferencias de cada usuario.
- **Recesos:** cuando las clases paran durante el curso, el gestor las suspende en todo el sitio o en algunas categorías (*Todos los cursos → Recesos*). Los días sin clases no cuentan como inactividad ni como días sin seguimiento, y no se envían avisos ni resúmenes semanales; las notas siguen contando.
- **Uso del plugin:** con la medición del uso activada (desactivada por defecto), la página *Uso de Alerta temprana* muestra al gestor quién usa el plugin (días, visitas, lo que más usa y lo que registra), por persona y por asignatura, y su efecto: casos nuevos de riesgo alto atendidos en 7 días, días hasta la primera acción y casos sin seguimiento. Al desactivarla se borra lo medido.
- **Período:** al terminar, el tutor conserva la consulta unos días (ajuste, 15 por defecto).
- **Ayuda por papel:** el profesor tiene la ayuda en cada curso; el tutor y el coordinador de año, y la administración, tienen la suya (botón *Ayuda* en *Mi grupo*, *Mi año* y *Todos los cursos*). Cada uno ve solo la de sus papeles.
- **En los cursos:** el profesor ve *Tu grupo* junto a sus estudiantes guiados y la ficha indica el profesor tutor de cada estudiante.
- **Dirección (*Todos los cursos*):** el panorama del sitio resume la institución en tarjetas de cifras, compara los años (riesgo, sin seguimiento, grupos sin tutor y lo desaprobado; la cifra abre la *vista del año*, la misma que ve su coordinador de año, ya filtrada), las asignaturas con más riesgo y con más desaprobados, los estudiantes con 2 o más asignaturas desaprobadas y la evolución semanal del riesgo y de lo desaprobado por año. Se calcula cada noche y se descarga en PDF o Excel. Cada lunes, quien ve el panorama recibe el **resumen semanal del sitio**: riesgo alto frente a la semana anterior, lo que requiere atención (sin seguimiento por año, años que empeoran claramente, grupos sin tutor), la tabla por año y, si se mide, el uso de tutores y coordinadores de año. Solo cifras, sin nombres de estudiantes.

</details>

<details>
<summary><b>Seguimiento, descartes y expediente de riesgo</b></summary>

<br>

- **Seguimiento:** «¿Qué pasó?» en palabras del profesor (contactado, sin respuesta, en seguimiento, resuelto), nota de lo hablado, una fecha de revisión propuesta y mensaje al estudiante. La pantalla Seguimiento es una lista de tareas: estudiantes por atender (también las recaídas), casos para revisar y casos abiertos. Las revisiones y medidas vencidas se marcan, generan un aviso y las ve el profesor tutor.
- **Historial del caso:** seguimientos, apertura del expediente, medidas del plan (con su resultado y valoración) y alertas descartadas en una sola línea de tiempo, en la ficha, en Seguimiento y en la vista global. Un estudiante con expediente abierto cuenta como atendido aunque no tenga seguimientos propios. Si un caso se marca como resuelto con medidas pendientes, el plugin lo advierte; si el plan termina con avance, sugiere cerrarlo.
- **Evolución e intervenciones:** la gráfica de evolución de la ficha marca las semanas en que se actuó, para ver cómo cambió el riesgo después de cada intervención (también en el Excel de la ficha).
- **Descartar una alerta:** por falsa alarma, baja médica, rotación, repitente, licencia u otro motivo, con fecha de vigencia opcional. El puntaje se sigue calculando, pero el estudiante sale de las listas de atención y de los avisos. Se puede reactivar.
- **Acciones en bloque:** registrar seguimiento, enviar mensaje, crear expedientes o descartar alertas a varios estudiantes a la vez.
- **Expediente de riesgo:** datos generales, situación docente (con las evaluaciones precargadas desde Moodle) y plan de medidas con la valoración del avance. Código único por curso que no se reutiliza (por ejemplo, `2-001`). Si el estudiante tiene profesor tutor, el documento añade la línea *Profesor tutor* con el que tenía al abrirse el expediente. Se exporta a Word (editable) o PDF. Con el perfil de la educación médica cubana sigue el modelo oficial, con sus campos propios. La *Hoja de continuación* imprime solo las medidas elegidas, para añadirlas a un expediente ya firmado.

</details>

<details>
<summary><b>Exportaciones</b></summary>

<br>

Casi todas las vistas tienen **Exportar a Excel**: libros con gráficos nativos editables, filtros, encabezados fijos, colores por nivel y enlaces que abren la ficha o el expediente en Moodle.

| Libro | Contenido |
|---|---|
| Resumen | Cifras clave, calendario y parámetros, requieren atención, niveles, indicadores, grupos, actividad y evolución. |
| Estudiantes | Tabla completa con los filtros de la pantalla, matriz de evaluaciones y estado de las tareas. |
| Seguimiento | Cobertura, estudiantes en seguimiento, revisiones pendientes, casos sin atender, estados por grupo e historial. |
| Análisis por ítem | Tabla de la facultad con fórmulas, gráficos, estadísticas por grupo y preguntas; análisis por pregunta y notas por pregunta de cada estudiante. |
| Estudiante | Ficha (reglas cumplidas y otros factores), indicadores frente al grupo, evolución, actividad, evaluaciones y tareas. |
| Expedientes | Expedientes, plan de medidas con las vencidas y candidatos sin expediente. |
| Validación | Parámetros, matriz, métricas con IC, curva ROC por umbral y datos por estudiante. |
| Lista global | Estudiantes en riesgo en todos los cursos y detalle por curso. |

También hay **CSV** (estudiantes y validación, para R o SPSS) y el expediente en **Word** y **PDF**.

</details>

<details>
<summary><b>Validación estadística</b></summary>

<br>

1. Elige una evaluación calificada (cuestionario, tarea o elemento manual).
2. Elige una fecha de corte anterior a la evaluación (se sugiere una semana antes).
3. Elige el umbral de alerta (por defecto, el de riesgo medio).

El plugin calcula el riesgo con los datos de esa fecha y lo compara con quién suspendió. Los intervalos de las proporciones son de Wilson (95 %) y el del AUC, de Hanley y McNeil. Con pocos estudiantes los intervalos son amplios. Validar sobre los mismos cursos usados para ajustar pesos y umbrales es optimista: para una conclusión sólida, ajusta con un curso o semestre y valida con otro.

</details>

<details>
<summary><b>Activación por sitio, categoría o curso</b></summary>

<br>

- **Todo el sitio:** *Monitorear los cursos por defecto* (activado al instalar).
- **Por categorías:** si desactivas lo anterior, puedes elegir categorías. Se activan sus cursos y los de todas sus subcategorías, nunca los de las categorías superiores.
- **Por curso:** el profesor lo activa o desactiva en *Ajustes del curso* o en *Configuración* del plugin, y eso manda sobre la regla general.

En un curso desactivado no se calcula ni se guarda nada y la tarea nocturna lo omite. Lo ya guardado no se borra.

**Nuevo ciclo:** al reiniciar el curso con la herramienta de Moodle (quitando matrículas o notas), o si la fecha de inicio se corre 30 días o más cuando el ciclo anterior ya terminó, el plugin borra lo suyo de ese ciclo y empieza de cero (su cierre queda en el historial). Si el ciclo seguía en marcha, no se borra nada: el curso pregunta si es un ciclo nuevo o una corrección. Se puede pasar a manual en *Configuración*.

</details>

<details>
<summary><b>Permisos, privacidad y rendimiento</b></summary>

<br>

- **Permisos:** `view`, `followup`, `configure` y `receivealerts` para profesor, profesor sin edición y gestor; el rol estudiante los tiene **prohibidos**. `viewglobal` (sitio) para la vista institucional, `manageguides` (sitio) para nombrar coordinadores de año y profesores tutores y `managerecess` (sitio) para suspender y reanudar las clases. Con grupos separados, cada profesor ve solo a sus estudiantes.
- **Trazabilidad:** quedan en el registro de Moodle las consultas de fichas, expedientes, vistas globales y grupos, las descargas de expedientes y cada nombramiento de tutores.
- **Privacidad:** implementa la API de privacidad de Moodle (exportar y borrar datos). Si se borra un curso o un usuario, se borran sus datos. Al desinstalar se elimina todo lo propio del plugin (incluidas las notas de seguimiento: exporta antes lo que quieras conservar).
- **Calidad:** el código cumple las normas oficiales de Moodle y tiene pruebas automáticas (PHPUnit) del cálculo, la caché, la activación, los grupos, los profesores tutores, el historial del caso, los expedientes y la privacidad; GitHub las ejecuta en cada cambio.
- **Rendimiento:** los resultados se guardan en caché (media hora los cursos en marcha, una semana los terminados) y se invalidan al instante cuando cambian sus datos; la evolución y la actividad de los días pasados se calculan una sola vez. Las vistas del tutor y del coordinador de año leen las notas de toda una asignatura en dos consultas. Hay dos tareas programadas: la diaria (02:30, solo en los cursos activados) y el resumen de los lunes. Probado con una carrera de 400 estudiantes y 77 asignaturas: el cálculo de una asignatura de 67 estudiantes tarda menos de 0,1 s, la tarea diaria completa unos 8 s y, con 20 usuarios simultáneos, las páginas del plugin responden igual que el Área personal de Moodle.

</details>

<details>
<summary><b>Límites conocidos</b></summary>

<br>

- El último acceso y la actividad salen del registro estándar de Moodle; si se limpian registros antiguos, no hay frecuencia ni tendencia para esas fechas.
- Las tareas en equipo y las que no tienen fecha límite no cuentan. Cada estudiante se mide con su propio plazo: las prórrogas individuales y las excepciones por usuario o grupo, en tareas y cuestionarios.
- Los elementos calculados (categorías, total del curso) no se usan; de los cuestionarios se toma el mejor intento.
- Moodle muestra como máximo 5 pestañas en la barra del curso; esta ocupa la quinta y la última estándar pasa a «Más» (se puede cambiar en los ajustes del sitio).

</details>

---

<p align="center"><sub>Licencia GNU GPL v3 o posterior · Desarrollado por jbulies</sub></p>

## Cómo citar / How to cite

Si usas Alerta temprana en un trabajo académico, cítalo con los datos de [CITATION.cff](../../CITATION.cff). GitHub los muestra en el botón *Cite this repository*.

If you use Alerta temprana in academic work, please cite it using the metadata in [CITATION.cff](../../CITATION.cff). GitHub shows them under *Cite this repository*.

[![DOI](https://zenodo.org/badge/DOI/10.5281/zenodo.25128498.svg)](https://doi.org/10.5281/zenodo.25128498)
