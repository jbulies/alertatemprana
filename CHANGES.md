# Cambios

Para actualizar, copia la carpeta del plugin sobre la anterior y visita *Administración del sitio → Notificaciones*.
Entre paréntesis, el número de versión interno que aplica cada paso de actualización.

## 0.27.0 (2026121000)

- **Resumen semanal del sitio** para quien ve el panorama de todo el sitio por su papel (el gestor, por defecto; los
  administradores sin ese papel no lo reciben). Llega los lunes con el resumen de guías y jefes de año: una frase de
  estado (el riesgo alto frente a la semana anterior y cuántos están sin seguimiento), *Requiere atención* (estudiantes
  en riesgo alto sin seguimiento por año, años que empeoran claramente y brigadas sin profesor guía), la tabla por año
  ordenada por riesgo y, con la medición del uso activada, cuántos guías y jefes de año entraron en su pestaña en 7
  días. Solo cifras y nombres de años y brigadas. Sale del resumen diario que ya calcula la tarea nocturna, así que no
  recalcula nada, y no se envía si no hay datos de los últimos 3 días (vacaciones). Ajuste *Resumen semanal del sitio*
  (activado por defecto) y tipo de mensaje propio, que cada persona puede desactivar en sus preferencias.
- **Umbrales para no hacer ruido:** un año empeora o mejora si cambia al menos en 3 estudiantes en riesgo alto y 2
  puntos de porcentaje respecto a 6–8 días antes; el sitio, al menos en 5 estudiantes y 1 punto. Si no, «se mantiene».
- **Resumen de guías y jefes de año: «sin novedades».** Si la brigada o el año no tiene nada que contar, llega una línea
  «sin novedades» con el botón a la pestaña (y cuántos salieron del riesgo alto, si los hay), en vez de nada. Así el
  guía sabe que el resumen funciona. Si aún no hay evaluaciones calificadas o no hay cursos en marcha, no se envía.
  Quien tiene varias asignaciones recibe un solo mensaje: primero las que tienen novedades.
- La tarea semanal se llama ahora *Resúmenes semanales (guías, jefes de año y sitio)* y escribe en su registro cuántos
  envió de cada tipo.
- Ayudas (guía y administración), README y pruebas PHPUnit del resumen del sitio y del «sin novedades».

## 0.26.0 (2026120600)

- **Panorama del sitio más claro.** Las cifras del sitio (riesgo alto, medio, sin seguimiento, con asignaturas y
  evaluaciones desaprobadas y brigadas sin guía) pasan de una frase a tarjetas, como en la vista del año. Las
  asignaturas sin evaluaciones en Moodle son un aviso de una línea. En *Riesgo por año*, el porcentaje en riesgo va
  junto a su barra (la columna aparte desaparece), el año con más riesgo se marca con un fondo suave en vez de una
  etiqueta, y el botón *Ver el año* de cada fila es una flecha (el nombre del año sigue abriendo su vista). Las dos
  listas de asignaturas tienen filas de una línea (asignatura · año) y quedan a la misma altura; la regla del mínimo de
  estudiantes es una nota común debajo.
- **Vista del año y Mi brigada:** *Desaprobado por asignatura* y el gráfico *Riesgo por asignatura* se unen en una
  tabla *Por asignatura* con la barra de riesgo en cada fila. En *Riesgo por brigada*, el gráfico (que repetía los
  porcentajes de la tabla) se sustituye por la barra dentro de la tabla, con el guía bajo el nombre de la brigada. Sin
  tabla de brigadas (profesor guía), la evolución ocupa todo el ancho.
- **Tarjetas de cifras** del panorama, la vista del año y Mi brigada: con color solo cuando el valor es mayor que 0 (con
  0, gris). En las tablas, las cifras van a la derecha, los ceros en gris y el total en riesgo junto a cada barra.
- **Textos más cortos:** cada bloque tiene una línea de descripción; el detalle pasa a la ayuda (?) del panorama, que se
  amplía. Los gráficos aún sin datos muestran una caja del mismo alto.
- Se elimina el gráfico de barras apiladas (`panorama::stacked_chart`): el riesgo por asignatura y por brigada se dibuja
  con la barra HTML que ya usaba el panorama del sitio. Los gráficos de evolución, el mapa de calor y los del curso y
  las evaluaciones no cambian. Los informes en Excel y PDF no cambian.

## 0.25.1 (2026120403)

- **Uso de Alerta temprana:** los profesores con el papel asignado en la categoría (que Moodle hereda en todos sus
  cursos) ya cuentan como profesores de la asignatura. Antes solo se buscaban los papeles asignados en el propio curso,
  y una asignatura cuyo profesor estaba nombrado en la categoría salía sin profesor, y él no aparecía en la lista de
  personas. Ahora cuenta quien está matriculado en el curso y tiene el permiso de registrar seguimientos, venga de
  donde venga el papel; las matrículas vencidas cuentan (un curso recién terminado conserva su profesor) y las cuentas
  suspendidas no.
- Pruebas: PHPUnit del profesor con el papel en la categoría, sin matrícula y con la cuenta suspendida.

## 0.25.0 (2026120402)

- **Uso de Alerta temprana** (Administración del sitio › Informes): una página nueva para el administrador o gestor
  que muestra quién usa el plugin y con qué efecto. Por persona (profesores, guías, jefes de año y quien haya entrado):
  días con acceso, visitas, última visita, lo más usado, seguimientos (y cuántos con mensaje), expediente y medidas,
  notas y avisos, riesgos justificados y, para los profesores, casos sin seguimiento hoy y casos atendidos en 7 días.
  Por asignatura: visitas de sus profesores, acciones, riesgo alto y sin seguimiento hoy, casos nuevos, atendidos en 7
  días y cuántos salieron del riesgo alto. Arriba, las cifras del período (7, 30 o 90 días) y la mediana de días hasta
  la primera acción. Filtro por papel y «solo quien no entró», y exportación a Excel.
- **Ajuste «Medir el uso del plugin»** (desactivado por defecto): sin él no se guarda ninguna visita. Activado, se
  guarda una fila por persona, página, curso y día con el número de visitas (no qué estudiante se miró), que se
  conserva el mismo plazo que las instantáneas. Al desactivarlo se borra todo lo medido. Las acciones y el efecto salen
  de lo que el plugin ya registra, así que están completos desde el primer día. Permiso nuevo
  `local/alertatemprana:viewusage` (gestor). Tabla nueva `local_alertatemprana_usage`, incluida en la API de privacidad.
- **Resumen semanal más útil.** El asunto dice lo importante («Brigada 1.1: 6 en riesgo alto, 2 nuevos, 4 sin
  seguimiento»). El mensaje compara con el resumen anterior, dice cuántos salieron del riesgo alto, nombra a los nuevos
  y a los que están sin seguimiento (con la asignatura), sugiere por dónde empezar y lleva un botón a la pestaña y un
  pie con el enlace a las preferencias de notificación. El jefe de año recibe el desglose por brigada (riesgo alto y
  sin seguimiento, con su guía) en lugar de nombres. Nunca lleva notas, puntajes ni textos de seguimiento.
- **Ajuste «Nombres de estudiantes en el resumen semanal»** (activado por defecto): desactivado, el resumen da solo
  cifras, para las instituciones que no permiten nombres de estudiantes en el correo.
- **Seguridad:** los mensajes al estudiante, de revisiones vencidas y de nuevos rojos escapan el texto antes de
  convertirlo en HTML (antes solo los protegía el filtro de etiquetas al guardar).
- Las notas y avisos del guía con comillas o «&» ya no se muestran como `&quot;` o `&amp;`.
- Pruebas: PHPUnit del registro de uso, su borrado, el informe y el efecto.

## 0.24.5 (2026120401)

- **Gráfico «Riesgo por asignatura» (y por brigada):** el eje ya no llega a veces hasta 120. Los porcentajes de cada
  barra tenían un decimal y, según las cantidades de estudiantes, su suma en el ordenador daba 100,00000000000001; como
  la versión de Chart.js de Moodle no respeta el máximo de 100 del eje, el gráfico lo estiraba hasta 120. Ahora son
  porcentajes enteros que suman exactamente 100, y una parte con algún estudiante tiene al menos 1 %.
- Las barras de riesgo de los informes PDF usan los mismos porcentajes enteros, que suman exactamente el 100 % del ancho.
- **% alto y % medio que suman bien.** En las tablas de brigadas (Mi año), del panorama del sitio y de los informes
  Excel y PDF de brigada, año y dirección, los dos porcentajes se redondeaban por separado y podían sumar 101 % (6 y 10
  de 16 estudiantes daban 38 % y 63 %). Ahora se reparten como en los gráficos, y «% en riesgo» es siempre su suma.
- **Los gráficos empiezan en 0.** La versión de Chart.js de Moodle tampoco respeta el mínimo del eje: los gráficos de
  líneas (evolución del riesgo del estudiante, evolución de las últimas 12 semanas, riesgo por semana del curso)
  empezaban en el valor más bajo de los datos, y las subidas y bajadas parecían mayores de lo que son. Un módulo JS
  nuevo (`local_alertatemprana/charts`) hace que los ejes numéricos de los gráficos del plugin empiecen en 0; los
  valores negativos se siguen viendo.
- Pruebas: PHPUnit de los porcentajes con todas las combinaciones hasta 80 estudiantes.

## 0.24.4 (2026120400)

- **Análisis por pregunta, «Aprobados según la tabla de decisiones»:** los estudiantes con una combinación que decide
  el colectivo de profesores (las de * y las que no están en la tabla) ya no quedan fuera del conteo. Cuentan con la
  nota del libro de calificaciones, que es la decisión del colectivo; si el libro aún no la tiene, quedan pendientes y
  no cuentan como aprobados ni como suspensos. Antes se restaban de los aprobados sin decirlo, y la tarjeta daba a
  entender que habían suspendido. La tarjeta dice cuántos aprueban por la tabla y cuántos por el colectivo, y la nota
  de abajo, qué decidió el colectivo según el libro.
- En una combinación con *, el colectivo decide entre la nota de la tabla y 2: un 2 en el libro ya no sale como
  diferencia con la tabla (ni en el análisis ni en amarillo en la pantalla de notas por pregunta).
- Pruebas: PHPUnit de las notas posibles de la tabla y del conteo con casos del colectivo.

## 0.24.3 (2026120303)

- **Guardar los ajustes del curso ya no desactiva Alerta temprana.** La casilla «Alerta temprana» de *Editar ajustes
  del curso* mostraba el valor de un curso nuevo (el de su categoría), no el del curso: si el sitio no la activa por
  defecto, salía desmarcada, y cualquiera que guardara esos ajustes por otro motivo (fechas, formato, nombre) la
  desactivaba sin saberlo. Ahora muestra el estado real del curso, y guardar los ajustes solo la cambia si alguien
  cambia la casilla.
- Un curso con Alerta temprana desactivada dice quién cambió por última vez sus ajustes de Alerta temprana y cuándo.
- Pruebas: PHPUnit del formulario de ajustes del curso y prueba de navegador nueva (ajustes_curso).

## 0.24.2 (2026120302)

- **Filtro por asignatura de Mi año y Mi brigada:** con una asignatura elegida, la lista es la de esa asignatura. El
  riesgo, los cursos en riesgo, «Sin seguimiento (7+ días)», lo desaprobado y las situaciones del filtro (riesgo alto,
  medio, sin seguimiento) se refieren solo a ella, y el orden es el de su riesgo. Antes solo «Desaprobado» respetaba la
  asignatura: el riesgo era el más alto entre todas, y «Riesgo alto» con una asignatura mostraba también a quien solo
  estaba en alto en otra. Si el estudiante está peor en otra asignatura, se indica debajo («Riesgo alto en PC»).
- Pulsar una brigada en el panorama muestra solo esa brigada (antes conservaba los demás filtros puestos).
- **Todos los cursos:** una asignatura sin evaluaciones en Moodle ya no sale con el riesgo de su última instantánea
  anterior (hasta tres semanas), ni en la lista ni en «Asignaturas con más riesgo».
- La lista de asignaturas sin evaluaciones de la dirección se renueva también con la tarea nocturna, no solo al abrir
  la asignatura.
- Prueba de navegador nueva (filtros): cada asignatura con cada situación, en Mi año y Mi brigada.

## 0.24.1 (2026120301)

- Documentación del código completa (la comprobación de la CI pedía describir el alto de los gráficos). Sin cambios
  de funcionamiento.

## 0.24.0 (2026120300)

Pantallas sin huecos y gráficos legibles:

- **Gráficos con una altura fija según su tipo**, en todas las pantallas: antes cada uno salía de una altura distinta
  (aplastados, como «Distribución de resultados» o «Dificultad y discriminación», o con huecos al lado). Los de barras
  horizontales crecen con el número de asignaturas o brigadas.
- **Panorama de Mi año, Mi brigada y la dirección en dos columnas al 50 %** (con tres, dos gráficos dejaban un tercio
  vacío). En la dirección, una cuadrícula de 2 × 2: por asignatura (más riesgo, más desaprobados) y en el tiempo
  (evolución del riesgo y de lo desaprobado).
- **Resumen del curso:** sin el gráfico circular «Estudiantes por nivel», que repetía la barra de distribución y las
  cifras clave y dejaba un hueco junto a «Requieren atención». A su derecha, «Factores de riesgo más frecuentes» y
  «Actividad del grupo», cuyo mapa ocupa todo el ancho de su tarjeta.
- **Ficha del estudiante:** sin «Qué aporta cada indicador», que repetía en gráfico las barras de «Por qué tiene este
  puntaje»; a su derecha, «Evolución semanal», «Historial del caso» y «Actividad del estudiante».
- **Análisis de una evaluación:** las cifras en dos filas de 4 (antes 7 y 1).
- Una asignatura sin evaluaciones en Moodle ya no aparece en el panorama de Mi año y Mi brigada (salía con 0 y en
  verde) ni se guarda en las instantáneas.
- Prueba de navegador nueva: avisa si dos tarjetas de una misma fila dejan un hueco grande.
- Capturas del README al día.

## 0.23.3 (2026120203)

- **Aprobado del total del curso:** si el total no tiene «Calificación para aprobar», se toma la de sus evaluaciones
  cuando todas las de la misma escala coinciden (en una escala de 2 a 5, el 3). Antes se usaba el porcentaje del
  plugin sobre el recorrido de la escala, que en una de 2 a 5 exigía un 3,8 y daba por desaprobados a estudiantes con
  3,0 o más. Si no se puede deducir y la escala no empieza en 0, no se marca a nadie y el diagnóstico (Total del curso)
  lo señala como problema, con el enlace al libro.
- Al pasar el ratón sobre el total desaprobado, con qué nota se aprueba («por debajo del aprobado (3,0)»).
- Al actualizar se rehace la instantánea de hoy, para que las cifras de la dirección se corrijan enseguida.

## 0.23.2 (2026120202)

- **Columna «Desaprobado» de la lista, siempre en una línea por asignatura**, sea cual sea el ancho de la pantalla: el
  total va sin la palabra «Total» («3,0 de 5»; la cabecera dice «evaluaciones · total»), con borde rojo si es el
  total de hoy y con fondo rojo si es la nota final que puso el profesor. Al pasar el ratón, al imprimir y para los
  lectores de pantalla, el texto completo («Total 3,0 de 5», «Nota final 3 de 5»).
- **Riesgo por año:** la columna «Desaprobado» se divide en «Con asignaturas desaprobadas» y «Con evaluaciones
  desaprobadas», los mismos nombres del filtro de la lista y del informe; antes decía «7 (11 %) con asignaturas».

## 0.23.1 (2026120201)

- **«Sin seguimiento» en lugar de «Seguimiento pendiente»**, que se confundía con el estado «Pendiente» y con las
  medidas pendientes: columna «Sin seguimiento» (al pasar el ratón, «En riesgo alto 7 días o más sin ningún
  seguimiento»), etiqueta «Sin seguimiento (7+ días): SSI» bajo el nivel y filtro «Sin seguimiento (7+ días)».
- **Columna «Caso»:** el estado del último seguimiento dice de qué asignatura es («En seguimiento BIO-2026»), porque
  puede faltar el de otra; «Sin seguimiento» en gris para los estudiantes en riesgo medio o alto sin ningún seguimiento.
- **Panorama de la dirección:** la fecha de la instantánea lleva la hora, y la cifra «Sin seguimiento» avisa de que al
  abrirla pueden ser menos (si después se registró el seguimiento).
- **Al actualizar se rehace la instantánea de hoy** (tarea de una sola vez en el siguiente cron, sin avisos), para que
  el panorama no muestre hasta la noche las cifras calculadas con la versión anterior. La tarea nocturna no cambia.
- La nota bajo la lista ya no habla de un «número rojo» en «Desaprobado».

## 0.23.0 (2026120200)

- **Asignatura sin evaluaciones en Moodle: el riesgo no se calcula.** Si una asignatura en marcha no tiene nada en el
  libro de calificaciones ni tareas con fecha límite, solo quedaba la actividad, y todos sus estudiantes salían en
  riesgo alto por no entrar (puntaje 100), aunque la asignatura no use Moodle. Ahora salen «Sin datos» («sin
  evaluaciones en Moodle»), un aviso en la asignatura y el diagnóstico (comprobación nueva «Evaluaciones en Moodle»)
  lo explican, y no cuentan en Mi año, Mi brigada, la vista de la dirección, el resumen semanal ni las instantáneas.
  La dirección ve la lista de esas asignaturas en el panorama del sitio para completarlas.
- **La actividad sola tampoco lleva el puntaje a riesgo alto** (con *La inactividad sola llega como máximo a riesgo
  medio*, activado por defecto): si el estudiante aún no tiene notas ni tareas vencidas en la asignatura, el puntaje
  se limita a riesgo medio («solo por actividad»), salvo el doble de los días de riesgo alto sin entrar, como ya hacía
  la regla de inactividad.
- Al actualizar bajan las cifras de riesgo alto y de seguimiento pendiente donde había asignaturas así; las
  instantáneas anteriores no cambian, así que la evolución muestra la bajada ese día.
- Incluye los cambios de la 0.22.1, que no se publicó por separado.

## 0.22.1 (2026120101)

- **Dirección, «Riesgo por año»:** el nombre del año abre la vista del año, igual que «Ver el año» (antes filtraba la
  lista de abajo). El porcentaje en riesgo filtra la lista por ese año, y la cifra de seguimiento pendiente abre la
  vista del año con esos estudiantes.
- **«Seguimiento pendiente»** sustituye a «Sin seguimiento» en la lista de estudiantes, el filtro, las columnas y el
  informe: la etiqueta no daba a entender que los demás sí lo tienen. Una sola línea en ámbar con las asignaturas
  («Seguimiento pendiente: CRDR, SSI»); los días en riesgo alto de cada una, en el título.
- **Columna «Desaprobado»:** asignatura, número de evaluaciones desaprobadas y total en columnas alineadas de una fila a
  otra; el número va en gris (no en un círculo rojo, que se confundía con el puntaje de riesgo) y el rojo queda para el
  total desaprobado. «—» cuando no hay nada desaprobado. En pantallas de menos de 1366 px, el número y el total pasan
  juntos a la línea de abajo para que la tabla no se salga.

## 0.22.0 (2026120100)

- **Inglés, español y portugués de Portugal:** todos los textos de pantalla, los mensajes y los tres manuales de
  ayuda (profesor, profesor guía y jefe de año, administración). El idioma es el que Moodle tiene para cada usuario,
  sin selector propio; si el plugin no tiene ese idioma, el inglés, como el resto de Moodle. Las variantes regionales
  usan su idioma base (es_mx, el español).
- **El expediente de riesgo sale en el idioma del sitio**, por ser un documento oficial de la institución (antes,
  siempre en español). Las etiquetas del expediente y el nombre del archivo se traducen.
- **Colores del tema y modo oscuro:** los colores del plugin son variables con los mismos valores de siempre en claro.
  Si el tema de Moodle activa el modo oscuro (Bootstrap 5.3, `data-bs-theme="dark"`), el plugin lo sigue; los
  gráficos se dibujan sobre una placa clara y al imprimir se usan los colores claros.
- La ayuda nombra los botones tal como aparecen en pantalla y ya no menciona versiones.

## 0.21.0 (2026113030)

- **Repite la asignatura:** en la lista de estudiantes y en la ficha del curso, la marca «Repite» para quien la
  desaprobó en un ciclo anterior (el mismo curso reiniciado, un curso con el mismo número ID o, sin él, con el mismo
  nombre en el mismo año). La ve el profesor de la asignatura. El historial guarda el número ID del curso.
- **La inactividad sola llega como máximo a riesgo medio** (ajuste nuevo, activado por defecto): el riesgo alto exige
  además una señal académica (regla combinada) o el doble de días sin entrar. Donde Moodle acompaña a las clases
  presenciales, no entrar no es abandono si las notas van bien. En cursos en línea se desactiva.
- **Pesos por defecto con más peso a las evaluaciones:** participación 30 % (inactividad 12, frecuencia 8, tendencia 5,
  foros 5) y rendimiento académico 70 % (rendimiento 30, desaprobadas 15, sin resultado 15, tareas 10). Los cursos que
  conservaban los pesos de siempre pasan a los nuevos; los que el profesor cambió a mano se respetan.
- **Accesibilidad (WCAG 2.1 AA):** contraste suficiente en las etiquetas de riesgo bajo, sin datos, «Tu brigada» e
  «Información»; los enlaces dentro de un texto se subrayan; la ayuda de los paneles plegables va fuera de su título.
  Revisado con axe-core en 14 pantallas de todos los papeles.
- **Pruebas de navegador en el repositorio** (`tests/e2e`, fuera del ZIP del plugin): 11 suites, los scripts de datos de
  prueba y la configuración aparte, sin contraseñas.
- Base de datos: un campo en el historial (paso de actualización 2026113030).

## 0.20.1 (2026113021)

- **Historial en todos los ciclos nuevos:** correr la fecha de inicio del curso un mes o más, o pulsar «Nuevo ciclo»,
  también guarda el cierre del ciclo que termina (con su fecha de inicio y su expediente) antes de borrar los datos del
  plugin. Antes solo se guardaba al reiniciar el curso con la herramienta de Moodle o al borrarlo.

## 0.20.0 (2026113020)

Historial del estudiante:

- **Una fila por estudiante, asignatura y ciclo** con el cierre de la asignatura: resultado (aprobada o desaprobada según
  el total del curso o la nota final), evaluaciones desaprobadas (también las calificadas después del fin del curso),
  riesgo más alto y semanas en riesgo alto, seguimiento, profesor guía y brigada, y el **expediente completo**, que se
  puede volver a descargar en PDF o Word aunque el curso ya no exista.
- **Cuándo se guarda:** cada noche al terminar el curso (se actualiza 60 días, por si la nota final llega tarde) y, de
  forma definitiva, justo antes de reiniciar o borrar el curso. La primera noche se rellena con los cursos ya terminados
  que aún conservan sus datos.
- **Dónde se ve:** en la vista del estudiante en todos sus cursos, agrupado por curso académico, para la dirección, el
  jefe de año y el profesor guía; el profesor de la asignatura, solo si se activa el ajuste nuevo *El profesor ve el
  historial del estudiante* (y solo de sus estudiantes).
- **Con antecedentes:** marca y filtro en *Mi año*, *Mi brigada* y la lista global para quien tuvo asignaturas
  desaprobadas o expedientes en ciclos ya cerrados. Solo informativo: no cambia el riesgo.
- **Conservación:** mientras exista el usuario, o los años del ajuste nuevo *Conservar historial*; al borrar un usuario
  se borra su historial. Declarado en privacidad (exportable y borrable).
- **Cursos terminados: fin real de la actividad.** Si las clases acabaron semanas antes de la fecha de fin (por
  ejemplo, solo queda una presentación presencial y la nota), el curso se calcula cuando terminó la actividad (el día
  en que la mitad de los estudiantes ya había entrado por última vez, si es al menos 7 días antes del fin): esas
  semanas sin clases ya no salen como «sin acceso» ni llenan de rojos el curso ni el historial. Un curso con clases
  hasta el final no cambia. El aviso del curso lo explica.
- *Conservar instantáneas* pasa a 400 días por defecto (los sitios que ya tienen un valor lo conservan).
- Base de datos: tabla nueva de historial (paso de actualización 2026113020).

## 0.19.1 (2026113011)

Revisión antes de producción:

- **La dirección ve siempre lo desaprobado** en la vista del año, sus informes y la vista del estudiante, aunque el
  sitio muestre al guía solo el nivel (antes, la página global daba la cifra y la vista del año la ocultaba).
- **Libro con error de cálculo**: si Moodle no puede recalcularlo (por ejemplo, una fórmula mal escrita), la tarea
  nocturna lo anota en su registro, el panorama dice «Error en el libro» en vez de «Pendiente» y el diagnóstico del
  curso lo explica.
- **Notas ocultas**: se respeta el ajuste de Moodle «Ocultar totales si contienen elementos ocultos» (si el curso
  muestra el total real, cuenta), y el panorama dice cuántos estudiantes quedan «sin total» en vez de callarlo.
- **Diagnóstico**: comprobación nueva «Total del curso» (error de cálculo, pendiente de recalcular o notas ocultas, con
  los elementos afectados).
- Los filtros de lo desaprobado de la lista global aparecen cuando ya hay datos (desde la primera noche).
- La nota final entera se muestra sin decimales («3 de 5»).
- README al día con lo desaprobado, el total del curso y el panorama de la dirección.

## 0.19.0 (2026113010)

Lo desaprobado en la página global de la dirección:

- **Riesgo por año**: nueva columna «Desaprobado» con los estudiantes de cada año con asignaturas desaprobadas
  (cuántos con 2 o más) y con evaluaciones desaprobadas. Al pulsar la cifra se abre la vista del año ya filtrada. El
  jefe de año pasa debajo del nombre del año para que la tabla quepa.
- **Asignaturas con más desaprobados** en toda la institución (al menos 10 estudiantes), con evaluaciones desaprobadas
  y con 3 o más, y enlace a los **estudiantes con 2 o más asignaturas desaprobadas**.
- **Evolución de lo desaprobado**: porcentaje de estudiantes con asignaturas desaprobadas de cada año, semana a semana
  (se llena desde esta versión; el pasado no se puede reconstruir).
- Lista global: filtros «Con asignaturas desaprobadas» y «Con 2 o más desaprobadas», y las asignaturas desaprobadas de
  cada estudiante (también en el Excel).
- PDF y Excel del panorama: columnas por año, hoja/página «Desaprobado» y lista de estudiantes con 2 o más.
- Cálculo: la instantánea nocturna guarda lo desaprobado de cada estudiante con las reglas de Mi año, y el resumen
  diario lo cuenta por año; abrir la página solo lee números ya guardados.
- Base de datos: dos campos en las instantáneas y tres en el resumen diario (paso de actualización 2026113010).

## 0.18.1 (2026113001)

- **Total del curso fiable**: si el libro de calificaciones está pendiente de recalcular (tras cambiar ponderaciones,
  máximos o evaluaciones), el total no se cuenta y el panorama dice «Pendiente»; la tarea nocturna lo recalcula en los
  cursos en marcha, igual que Moodle al abrir el libro. Tampoco cuenta el total de quien tiene notas ocultas en la
  asignatura (el estudiante no lo ve así), salvo la nota final del profesor.
- **Accesibilidad**: el número de evaluaciones desaprobadas y el total se leen completos con lector de pantalla; la
  cifra que filtra la lista queda marcada y el foco pasa a la lista.
- **Imprimir lista** ya no abre una ventana nueva: funciona aunque el navegador bloquee las ventanas emergentes.
- Quitada la nota sobre revalorizaciones bajo la lista de Mi año y Mi brigada.
- Prueba automática de quién puede abrir la vista de un año.

## 0.18.0 (2026113000)

Lo desaprobado en Mi año, Mi brigada y la vista de un año para la dirección:

- **Las cifras de arriba filtran la lista**: al pulsar «Riesgo alto», «Con asignaturas desaprobadas», «Sin
  seguimiento»… la lista muestra exactamente esos estudiantes. Dos cifras nuevas: **con asignaturas desaprobadas** y
  **con evaluaciones desaprobadas**.
- **Asignatura desaprobada según el total del curso**: el total del libro de calificaciones por debajo del aprobado.
  Se lee como lo muestra el libro, sobre lo calificado hasta hoy para cada estudiante (con la agregación «Natural»,
  leerlo sobre el máximo del curso daría casi a todo el año por desaprobado), con la «calificación para aprobar» del
  total o, si no la tiene, el porcentaje de aprobado del plugin. Cuenta a partir de 2 evaluaciones calificadas, solo si
  el estudiante ya ve el total, y dice «Nota final» si el profesor la puso a mano. Solo asignaturas en marcha.
- **Panorama: «Desaprobado por asignatura»**: estudiantes con evaluaciones desaprobadas, con 3 o más y con el total
  desaprobado, y la evaluación que más desaprueba («Clase práctica 2: 11 de 32»). Cada cifra filtra la lista.
- **Lista**: filtro por asignatura (la columna «Desaprobado» cuenta entonces solo esa) y situaciones nuevas (asignaturas
  desaprobadas, evaluaciones desaprobadas, 3 o más, medidas vencidas), también para el profesor guía. Cada estudiante
  muestra lo desaprobado por asignatura y «Ver las evaluaciones» dice cuáles. La cabecera «Desaprobado» ordena de más
  a menos. **Imprimir lista** imprime la lista tal como está filtrada, en una hoja compacta.
- **Dirección**: en «Riesgo por año», «Ver el año» abre la vista del año, la misma que ve su jefe de año, con su
  informe.
- **Informe del año y de la brigada**: las dos cifras nuevas en el resumen, la columna de asignaturas desaprobadas y
  una hoja (y página del PDF) «Desaprobado», con la tabla por asignatura y la lista de estudiantes para una reunión.

Análisis por pregunta:

- **Análisis por pregunta, textos revisados**: «Mejorable» explica que la pregunta separa poco a los que saben más de
  los que saben menos («de forma regular» se podía leer como «con regularidad»). Si la mayoría sacó la misma nota, lo
  dice («40 de 60 con 4») y sugiere qué hacer. La etiqueta de la discriminación entre 0,20 y 0,29 pasa de «Revisar»
  a «Regular». Las ayudas y la guía dan los rangos completos de cada medida.
- **Dificultad entre 0,32 y 0,52: «Algo difícil»** (Backhoff la llama «medianamente difícil»), sin color ámbar: no es
  un defecto. La ayuda y la etiqueta aclaran que p no es el % de aprobados: con la escala de 2 a 5, p 0,47 es una
  media de unos 3,4 aunque aprueben casi todos.
- **El tamaño del examen cuenta**: con menos de 5 preguntas, la discriminación y la correlación se muestran sin color
  ni calificativo, porque son orientativas (como ya la α). De 5 a 9 preguntas, una nota breve bajo las tarjetas dice
  cuánto sería la α con 10 preguntas como esas (si no llega a 0,70) y que la D puede salir algo alta. También en el
  Excel. En un examen corto, «Conservar» o «Mejorable» con una correlación baja piden confirmarlo con la r.
- **Corrección: preguntas sin discriminación**: con menos de 10 estudiantes ya no se marcan «Conservar: funciona
  bien» ni «Sustituir: no distingue», porque sin la D no se puede saber: se marcan «Faltan datos» (salvo «Revisar ya»
  o «Muy difícil», que no dependen de la D).
- **Corrección: Excel del análisis**: en una pregunta para conservar decía «Además, quitarla subiría la confiabilidad»;
  ahora lleva el mismo texto que la pantalla.

## 0.17.6 (2026112929)

- **Etiquetas de nivel cortas**: la etiqueta dice solo el nivel («Riesgo medio»), con el mismo ancho en cada fila. En
  las tablas, debajo y en gris, el puntaje («puntaje 42») o, si el nivel lo fijó una regla, el motivo («por
  desaprobadas»). En las listas de casos no se repite: el motivo ya está en las viñetas.
- **Análisis por pregunta, notas más claras**: en un examen corto, la explicación bajo las tarjetas pasa a un recuadro
  con cuatro puntos en lenguaje llano (por qué la α sale baja, cuánto subiría con más preguntas, cómo leer la D y la
  r, por qué no quitar preguntas). Los datos para informes de investigación van en un desplegable, con una frase que
  explica cada valor (intervalo de Feldt, correlación media, error estándar de medida con su margen al 95 %) y la línea
  completa para copiar. Más espacio entre las tarjetas y las notas.

## 0.17.5 (2026112928)

- **Corrección: evaluaciones sin resultado**: el indicador contaba solo las evaluaciones sin nota y los cuestionarios,
  no las demás evaluaciones con nota. Con 24 notas y una sola evaluación sin nota marcaba «1 de 1» (100 % de riesgo en
  ese indicador). Ahora cuenta todas las aplicadas: «1 de 25». En cursos con notas introducidas a mano, el puntaje baja.

## 0.17.4 (2026112927)

- **Las señales se suman**: quien a la vez lleva días sin entrar (regla de inactividad) y tiene un resultado académico
  bajo (regla de rendimiento o de desaprobadas) sube a riesgo alto. Rendimiento y desaprobadas juntas no suman: las dos
  salen de las notas.
- **El motivo en lugar del número**: cuando el nivel lo fija una regla, la etiqueta dice «Riesgo medio · por
  desaprobadas» (o por días sin entrar, por promedio bajo, por varias señales) en vez de un puntaje que solo es el
  umbral de la regla.

## 0.17.3 (2026112926)

- **Confiabilidad en exámenes cortos**: con menos de 5 preguntas la α ya no se califica de «Inaceptable» en rojo (la
  escala habitual es para exámenes largos). Se explica qué significa, cuánto sería con 10 preguntas como esas
  (Spearman-Brown) y cuántas harían falta para llegar a 0,70; y por qué la discriminación sale más alta y la
  correlación más baja con tan pocas preguntas. En un examen corto no se sugiere quitar preguntas para subir la α.
- **Datos para investigaciones**: bajo las tarjetas, y en el Excel, n, k, α con su intervalo de confianza al 95 %
  (Feldt), correlación media entre preguntas, nota total media con su desviación estándar y error estándar de medida.
- «1 estudiante» en singular en los avisos del análisis por pregunta.

## 0.17.2 (2026112925)

- **«Revisar ya» sin señales contrarias**: una correlación algo negativa ya no marca «Revisar ya» si la discriminación
  es positiva (pasaba en preguntas muy fáciles, donde un solo estudiante mueve la correlación). Con discriminación
  positiva, solo una correlación de −0,30 o menos.
- Al actualizar se vacían las cachés: se ven los textos nuevos del análisis del banco y las etiquetas de dificultad y
  discriminación con su ancho (con la hoja de estilos anterior el texto se salía de la etiqueta).

## 0.17.1 (2026112924)

- **Cuestionarios con preguntas aleatorias**: el análisis por pregunta se hace por cada pregunta del banco que salió, solo
  con los estudiantes que la respondieron (columna *Respondieron*), y no por posición (una posición aleatoria mezclaba
  preguntas distintas y sus medidas no describían ninguna). Primero las que conviene revisar. Sin confiabilidad (α), sin
  «α sin ella», sin gráfico y sin la tabla por brigada, porque cada estudiante respondió preguntas distintas; se explica
  en la pantalla. Con menos de 5 respuestas, *Pocas respuestas* (sin valorar); con menos de 10 no se calcula la
  discriminación y solo una correlación de -0,60 o menos marca «Revisar ya». En el Excel, igual (sin la hoja de notas
  por estudiante).
- *Preguntas más fáciles y más difíciles*: por pregunta del banco, no por posición, con al menos 5 respuestas.
- Preguntas de los cuestionarios (más fáciles y difíciles, y tabla del análisis por pregunta): ya no son enlaces. Muestran
  el número, el nombre de la pregunta en el banco y el principio del enunciado (sin las opciones de respuesta), para
  encontrarla en el banco y revisarla.
- Decisión recomendada: «Revisar ya» solo con discriminación negativa o con una correlación de -0,10 o menos (una
  correlación de -0,01 es cero en la práctica y antes la marcaba).
- Planilla de notas por pregunta: al reducir el número de preguntas con notas ya puestas, la confirmación usa el diálogo
  de Moodle. Código JavaScript sin avisos del verificador de Moodle (la 0.17.0 no pasaba la integración continua por
  tres avisos de estilo; el funcionamiento no cambia).

## 0.17.0 (2026112923)

**Análisis por pregunta.** En *Análisis por ítem*, debajo de lo que ya había, cómo funcionó cada pregunta del examen.

- **Medidas de cada pregunta** (teoría clásica de los tests, válida para preguntas puntuadas y no solo de bien o mal):
  dificultad (p) con la clasificación de Backhoff, discriminación (D, 27 % superior frente a 27 % inferior) con la de
  Ebel, correlación con el resto del examen (corregida), varianza, confiabilidad del examen sin la pregunta y una
  **decisión recomendada** (conservar, mejorable, reformular, sustituir, revisar). Con la escala de 2 a 5, cuántos
  sacaron 5, 4, 3 y 2 y el porcentaje de aprobados en cada pregunta.
- **El examen en conjunto**: alfa de Cronbach con su clasificación, dificultad y discriminación medias y, con la escala
  de 2 a 5, los aprobados según la tabla de decisiones; con puntos, el error estándar de medida.
- **Media de cada pregunta por brigada**, gráfico de dificultad y discriminación, estudiantes **a un paso del aprobado**
  y, con la escala de 2 a 5, los que tienen en el libro una nota distinta de la que da la tabla (casi siempre un error
  al teclear). Filtro por brigada. Con menos de 20 estudiantes se avisa de que es orientativo; con menos de 10 no se
  calcula la discriminación.
- En los **cuestionarios** se calcula solo con las respuestas guardadas en Moodle (un intento por estudiante, según el
  método de calificación); las posiciones con preguntas aleatorias se indican.
- En los demás ítems, **planilla de notas por pregunta** (la abre quien puede editar el libro de calificaciones): escala
  de 2 a 5 (Instrucción No. 3 del MINSAP) o puntos, de 2 a 20 preguntas con nombre opcional, filtro por brigada, orden
  por apellidos o nombre con la numeración de la lista, completar la fila de cada estudiante (con 2 a 5, un dígito por
  nota: el cursor pasa solo a la pregunta siguiente y, al terminar la fila, al estudiante siguiente) y pegar desde una
  hoja de cálculo. **Cada nota se guarda sola**; antes se copia en el navegador, de modo
  que lo escrito no se pierde al recargar, cerrar por error o quedarse sin conexión: se envía al volver.
- **Tablas de decisiones** de la Instrucción No. 3 (3, 5 y 7 preguntas) y una de 10 preguntas usada en facultades,
  editables en los ajustes del plugin. Las combinaciones que la tabla deja al colectivo, o que no están en ella, se
  marcan como tales.
- Excel del ítem con dos hojas nuevas: *Análisis por pregunta* y *Notas por pregunta*.
- Tablas nuevas `local_alertatemprana_qexam`, `qquest` y `qscore`. Se borran con el curso, con el elemento de
  calificación o con el usuario; al empezar un ciclo nuevo se borran las notas y se conserva la configuración del
  examen. Incluidas en la privacidad (exportar y borrar). Las notas por pregunta no viajan en las copias de seguridad
  del curso.

**Otras mejoras**

- *Panorama del sitio*: cada asignatura de *Asignaturas con más riesgo* muestra su año debajo del nombre (la categoría
  de año que la contiene, aunque esté en una subcategoría de semestre). También en el Excel y el PDF, como columna *Año*.
- La tabla *Riesgo por año* tiene la columna *% en riesgo* (alto más medio) y destaca el año con el porcentaje más alto.
  También en el Excel y el PDF.
- *Análisis de ítems* de un cuestionario: las preguntas más fáciles y más difíciles son enlaces a la vista previa de la
  pregunta (o, para quien no puede usar las preguntas, a su página del informe de estadísticas del cuestionario).

## 0.16.0 (2026112921)

- Nuevo permiso **Escribir notas de acompañamiento en cualquier estudiante** (`local/alertatemprana:writenotes`, por
  defecto el gestor). Ver todos los cursos ya no basta para escribir notas: la dirección las lee, pero las escriben el
  guía y el jefe de año del estudiante, o quien tenga este permiso. Si un rol de dirección debe poder escribirlas,
  hay que darle este permiso.
- La sección pasa a llamarse *Avisos y notas de acompañamiento* (escriben el guía y el jefe de año, y los avisos son de
  los profesores) y su texto dice quién la ve, incluida la dirección. La ayuda explica la diferencia con la nota de
  *Registrar seguimiento*, que es el registro del caso en la asignatura.

## 0.15.2 (2026112920)

- Las tablas de estudiantes caben en un portátil (comprobado a 1366 y 1280 píxeles de ancho en todas las pantallas del
  plugin). En *Estudiantes* del curso, los botones de cada fila van uno debajo del otro y la columna *Por qué* tiene un
  ancho mínimo legible; antes se apretaba hasta ocupar diez líneas por estudiante. En *Mi año* y *Mi brigada*,
  «Sin seguimiento en …» va en una línea por asignatura y puede partirse; antes, con varias asignaturas, ensanchaba la
  tabla hasta cortar la columna *Caso*. Los nombres de estudiante no pasan de dos líneas y las cabeceras de las tablas
  pueden partirse cuando falta espacio.

## 0.15.1 (2026112919)

- Los buscadores de estudiantes dicen «Buscar por nombre». Antes decían «por nombre o número» y confundía en los
  sitios que no usan el *número de ID* del perfil de Moodle; si un sitio lo usa, la búsqueda sigue encontrándolo.

## 0.15.0 (2026112918)

- *Todos los cursos* (administración y gestor): **panorama del sitio** encima de la lista, plegable. Muestra el riesgo
  por año en porcentaje, con su jefe de año, los estudiantes en riesgo alto sin seguimiento y las brigadas sin profesor
  guía; pulsar un año filtra la lista. Debajo, las 10 asignaturas con mayor porcentaje de estudiantes en riesgo (de al
  menos 10 estudiantes) y la evolución de todo el sitio en las últimas 12 semanas.
- El panorama se calcula **cada noche**, en la tarea de las instantáneas, y se guarda resumido en una tabla nueva (una
  fila por año y día): abrir la página solo lee esas filas, sin recorrer las instantáneas, aunque la consulten muchas
  personas. La primera noche rellena también las 12 semanas anteriores con las instantáneas ya guardadas.
- Nuevo **PDF del panorama** (dos páginas, para una reunión) y hojas *Por año*, *Asignaturas con más riesgo* y
  *Evolución*, con gráficos, en el Excel de la lista.
- Al abrir a un estudiante desde *Todos los cursos*, *Volver a la lista* regresa exactamente a donde estaba (misma
  pestaña, filtros, búsqueda y página), también después de guardar una nota; antes llevaba siempre al informe de
  *Administración del sitio*. Desde *Mi año* y *Mi brigada* vuelve a la misma pestaña, y el navegador recuerda los
  filtros mientras siga abierto.

## 0.14.0 (2026112917)

- *Mi año* y *Mi brigada*: buscador por nombre o número encima de la lista de estudiantes, sin importar mayúsculas ni
  acentos y con varias palabras en cualquier orden. En *Mi año*, además, filtros por brigada y por situación (riesgo
  alto, riesgo medio, sin seguimiento, con expediente), combinables, con el número de estudiantes mostrados. Pulsar una
  brigada en la tabla del panorama la filtra en la lista. Se filtra en el navegador, sin recargar la página ni volver a
  calcular nada en el servidor; las cifras, el panorama y los informes siguen siendo de todo el año.
- *Todos los cursos* (administración y gestor): filtro por año o por brigada (las cohortes de cada categoría,
  agrupadas por año), que también respeta la exportación a Excel. La búsqueda por nombre ya no distingue acentos y
  admite varias palabras en cualquier orden.

## 0.13.0 (2026112916)

- *Panorama* en *Mi año* y *Mi brigada* (plegable, encima de la lista): riesgo por asignatura (barras en porcentaje: si
  una asignatura concentra el riesgo, el problema puede estar en la asignatura), riesgo por brigada para el jefe de año
  (en porcentaje, con su guía, sin seguimiento y expedientes) y evolución de las últimas 12 semanas según las
  instantáneas diarias. Las asignaturas con muy pocos estudiantes de la brigada o del año no se dibujan.
- Los informes traen el mismo panorama adaptado al documento: en el Excel, hojas *Por asignatura* (también en el de la
  brigada) y *Evolución*, con sus gráficos; en el PDF, una primera página de resumen con barras de color en las tablas
  y el detalle en las siguientes.
- «Sin atender» pasa a ser **«Sin seguimiento»** y cambia su regla: cuenta solo el riesgo **alto** mantenido al menos
  **7 días**, sin ningún seguimiento ni expediente desde que empezó ese riesgo alto (un seguimiento anterior ya no lo
  silencia). El riesgo medio («conviene vigilarlo») no cuenta. Si el curso no guarda instantáneas, cuenta el riesgo alto
  sin ningún seguimiento. Se aplica igual en *Mi año*, *Mi brigada*, el resumen semanal y los informes, y la lista indica
  los días: «Sin seguimiento en MET-2026 (12 días en riesgo alto)».
- La marca *Tu brigada* de la lista de estudiantes de un curso ya no le sale al jefe de año (le salía en todos sus
  estudiantes); solo al profesor guía, en los de su brigada.
- Rendimiento medido con 400 estudiantes: *Mi año* hace 56 consultas (0,05 s con caché); el panorama añade una consulta
  agrupada para la evolución y otra para «sin seguimiento».

## 0.12.2 (2026112915)

- *Jefes de año y profesores guía* y la ayuda fuera de un curso tienen un enlace «← Volver a …» que lleva a la página de
  la que se vino: el curso (desde sus comprobaciones), *Mi año*, *Mi brigada* o *Alerta temprana*. Se conserva al pasar
  de la lista a una categoría o al nombrar a alguien.
- Ayuda dentro de un curso: los botones *Profesor guía y jefe de año* y *Administración* muestran esa ayuda en la misma
  pestaña, sin salir del curso.
- Diseño independiente del tema: el plugin fija la altura de sus buscadores, selectores, botones y fichas, que antes
  dependía del tema y de su CSS personalizado y podía quedar desigual. *Ayuda para:* se muestra como fichas, igual que
  los filtros de nivel.
- Nombrar otra vez a quien ya es guía o jefe de año vigente de esa cohorte o categoría ya no crea un nombramiento
  duplicado (ni una pestaña repetida en *Mi brigada*): se actualiza la fecha de fin. Los duplicados ya existentes
  cuentan una sola vez.

## 0.12.1 (2026112914)

- Comprobaciones del curso: si en la categoría aún no se ha nombrado ningún profesor guía ni jefe de año, *Profesores
  guía* ya no sale como «Correcto», sino como «Información», con lo que aportan los guías y un enlace a los nombramientos.
  Quien no los use puede marcar «No volver a revisar».

## 0.12.0 (2026112913)

Rendimiento, medido con una carrera de prueba de 6 años, 400 estudiantes, 77 asignaturas (42 en marcha), 22 000 notas
y 100 000 registros de actividad:

- *Mi año* del jefe de año: de 514 a 46 consultas a la base de datos; *Mi brigada*: de 282 a 45; informe del año: de
  595 a 57; resumen semanal de todos los guías y jefes: de 8 300 a 3 100. Las evaluaciones desaprobadas de todos los
  estudiantes de una asignatura se leen en dos consultas en vez de una por estudiante.
- Estudiante en todos sus cursos: de 298 a 23 consultas. Usa el resultado de cada curso compartido en caché (el mismo de
  *Mi brigada*), y solo consulta seguimientos, expedientes, medidas y descartes de los cursos en los que tiene alguno.
- Los resultados de los cursos ya terminados se guardan una semana en una caché propia (se invalidan igual al instante si
  cambian sus datos), en vez de recalcularse cada media hora.
- Con 20 usuarios simultáneos, las páginas del plugin responden igual que el Área personal de Moodle.

## 0.11.0 (2026112912)

- **Evaluaciones sin resultado por brigada:** una evaluación del libro de calificaciones cuenta como aplicada para un
  estudiante cuando tiene nota el porcentaje fijado de **su brigada** (o del curso, si no tiene brigada). Calificar
  primero una brigada ya no deja «sin resultado» a las demás. Cambia el puntaje en esos casos; los resultados guardados
  se recalculan al actualizar.
- **Notas exentas:** una nota marcada como exenta en el libro de calificaciones ya no cuenta como «sin resultado».
- **Alertas descartadas en las vistas del guía:** una asignatura con la alerta descartada por el profesor no cuenta como
  riesgo ni como «sin atender» en *Mi brigada*, *Mi año*, los informes ni el resumen semanal; se indica «Alerta
  descartada en …».
- **Guía de la brigada del curso:** la ficha, el expediente y los Excel muestran el profesor guía de la brigada del
  estudiante en ese curso (antes, el de cualquiera de sus cohortes, incluidas las de otro año).
- **Aviso diario opcional al profesor guía** con los estudiantes de su brigada que pasan a riesgo alto (ajuste del sitio,
  desactivado por defecto; no se duplica si ya lo recibe como profesor del curso).
- Gestión de guías: los nombramientos sin fecha de fin de hace más de 10 meses se marcan *Revisar*; las cohortes
  «contenedor» (todos sus miembros están en otra más pequeña) no se listan como brigadas ni en los informes.
- Mensaje correcto cuando el estudiante no tiene brigada en el curso. Ayudas, pruebas automáticas, README y CHANGES.

## 0.10.0 (2026112911)

- **Avisar al profesor guía:** botón en la ficha del estudiante del curso. El aviso llega como mensaje de Moodle al guía
  de la brigada (o, si no tiene, al jefe de año) y queda en la historia del estudiante. La ficha muestra el último aviso
  enviado; *Mi brigada* marca a los estudiantes con avisos en las dos últimas semanas.
- **Notas del guía** en la vista del estudiante en todos sus cursos, junto con los avisos recibidos. Las ven el guía
  (también el siguiente), el jefe de año y la administración; no los demás profesores ni el estudiante. Su autor puede
  corregirlas o borrarlas durante 24 horas; los avisos no se cambian.
- **Resumen semanal** (lunes por la mañana) para guías y jefes de año: riesgo alto y quiénes son nuevos, sin atender,
  medidas vencidas y avisos. Solo si hay algo que contar. Ajuste *Resumen semanal* y preferencias de notificación.
- **Ayuda por papel:** la del profesor (desde cada curso), la del profesor guía y el jefe de año, y la de la
  administración (nueva página, también desde *Mi brigada*, *Mi año* y *Todos los cursos*). Cada usuario ve solo las
  de sus papeles. Ayuda rápida en las pantallas de guías, notas e informes.
- Profesor guía en los Excel de la lista de estudiantes, la ficha, los expedientes (el que tenía al abrirse) y la lista
  global, y en la vista del estudiante en todos sus cursos. Columna de avisos en los informes de brigada y del año.
- Diagnóstico *Profesores guía*: brigadas del curso sin guía y año sin jefe de año (solo si en la categoría ya se
  nombran guías).
- Correcciones: al borrar un usuario se borran sus nombramientos y avisos o notas (antes su nombramiento seguía
  vigente); un profesor que es el guía del estudiante ya no puede avisarse a sí mismo.
- Tabla nueva con paso de actualización, dos tipos de mensaje, tarea programada, eventos, privacidad (incluida la
  preferencia del resumen), pruebas automáticas, README y CHANGES.

## 0.9.0 (2026112909)

- **Informe de la brigada** (profesor guía) en Excel y PDF desde *Mi brigada*: cifras, una fila por estudiante con
  nivel, asignaturas en riesgo, evaluaciones desaprobadas, seguimiento, expedientes y medidas; hojas de evaluaciones
  desaprobadas y de medidas pendientes.
- **Informe del año** (jefe de año) en Excel y PDF desde *Mi año*: comparación por brigada (guía, % en riesgo alto y
  medio, expedientes, medidas vencidas, sin atender; brigadas sin guía resaltadas, con gráfico), por asignatura
  (estudiantes del año en riesgo en cada una y brigadas más afectadas) y estudiantes en riesgo alto, además del detalle.
  El administrador y el jefe de año lo sacan también, junto con el de cada brigada, desde *Jefes de año y profesores
  guía*. Cada descarga queda en el registro.
- **Profesor guía en el expediente:** al abrirse se guarda el guía del estudiante y el documento (pantalla, Word y PDF)
  añade la línea *Profesor guía*, solo si lo tiene. Campo nuevo en la tabla de expedientes.

## 0.8.0 (2026112908)

- **Profesor guía y jefe de año:** el profesor guía de una brigada (cohorte) y el jefe de año (categoría) ven a sus
  estudiantes en todas sus asignaturas con Alerta temprana, sin estar matriculados en ellas. Un solo acceso en la barra superior según el papel más
  alto (*Alerta temprana*, *Mi año* o *Mi brigada*), con una pestaña por papel; *Todos los cursos* para el gestor.
  Cifras de la brigada y una fila por estudiante: asignaturas en
  riesgo, evaluaciones desaprobadas, seguimiento, expedientes y medidas pendientes o vencidas.
- **Evaluaciones desaprobadas** de cada asignatura en la vista de todos sus cursos (nombre, categoría del libro, nota,
  nota para aprobar y fecha), solo las que el estudiante ya puede ver. Ajuste *Notas que ve el profesor guía*.
- **Nombramientos con fechas e historia** y buscador de usuarios sobre todo el sitio (por nombre, correo o número):
  el administrador nombra jefes de año; el jefe de año, los guías de sus
  cohortes (*Administración del sitio → Informes → Jefes de año y profesores guía*). Al terminar, el guía conserva la
  consulta unos días (ajuste). Permiso nuevo local/alertatemprana:manageguides.
- En los cursos: marca *Tu brigada* para los estudiantes guiados y profesor guía en la ficha del estudiante.
- Registro de nombramientos y consultas de brigada; API de privacidad de las asignaciones; pruebas automáticas (31).

## 0.7.0 (2026112906)

- **Brigadas desde las cohortes de la categoría:** si la categoría del curso (o una superior) tiene cohortes, la brigada
  de cada estudiante es su cohorte de esa categoría, sin crear grupos en el curso. Se usa en la lista, el filtro, el
  puntaje medio por brigada, el análisis por ítem, el seguimiento, los expedientes y las exportaciones. Sin cohortes se
  siguen usando los grupos del curso. Nuevo ajuste *Origen de las brigadas* (automático, solo cohortes o solo grupos).
- Los nombres se leen al momento: renombrar las cohortes al empezar un curso académico no requiere nada más. El
  expediente guarda la brigada que tenía el estudiante al abrirse.
- Diagnóstico de brigadas: estudiantes sin brigada o en más de una, con enlace a las cohortes de la categoría.
- Pruebas automáticas de las brigadas (26 en total).

## 0.6.0 (2026112905)

- **Historial del caso:** seguimientos, apertura del expediente, medidas del plan con su resultado y valoración, y
  alertas descartadas o reactivadas en una sola línea de tiempo (ficha, Seguimiento, vista global y Excel). Se construye
  a partir de las tablas existentes, sin duplicar datos.
- Un estudiante con expediente abierto cuenta como atendido aunque no tenga seguimientos propios: ya no aparece en
  «En riesgo sin ningún seguimiento» y figura en «Estudiantes en seguimiento».
- Cierre coherente: aviso al marcar como resuelto un caso con medidas del expediente pendientes (también en las acciones
  en bloque) y sugerencia de cerrar el caso cuando el plan de medidas termina con avance.
- La evolución semanal de la ficha marca las intervenciones (seguimientos, expediente y medidas realizadas); el Excel
  de la ficha incluye la columna «Intervenciones».
- Corregido: la lista «Estudiantes en seguimiento» mostraba «Medidas · Pendientes» sin las cantidades.

## 0.5.0 (2026112904)

- Código revisado con el verificador oficial de Moodle (normas `moodle` y `moodle-extra`): 0 errores y 0 avisos.
  Solo cambios de forma (líneas, espaciado, nombres de variable, comentarios); el comportamiento no cambia.
- Pruebas automáticas (PHPUnit): cálculo del riesgo y sus reglas, cálculo de un solo estudiante, invalidación inmediata
  de la caché al cambiar una nota, cursos desactivados, evolución histórica, activación por sitio, categorías y curso,
  numeración de expedientes y API de privacidad.
- Integración continua en GitHub (`moodle-plugin-ci`): en cada cambio se revisan el código y se ejecutan las pruebas.

## 0.4.9 (2026112903)

- Vista global del estudiante: la columna «Por qué» ya no repite motivos. Las reglas cumplidas llevan la etiqueta del color
  de su nivel y, aparte, hasta dos indicadores más que suman puntos llevan una etiqueta gris con su nombre. Leyenda bajo la tabla.
- «Puntaje medio» en lugar de «Riesgo medio» cuando la cifra es la media del puntaje (resumen, vista global, gráfico por grupo,
  ayuda y Excel). En los Excel, «puntuación» pasa a «puntaje».
- Textos en singular cuando la cantidad es 1 («1 día activo», «1 de 1 tarea vencida»…).
- Excel de la ficha del estudiante: «Otros factores» sin repetir las reglas cumplidas.
- Ayuda actualizada: actualización inmediata del cálculo, puntaje medio, etiquetas de la vista global y activación por categorías.

## 0.4.6 (2026112900)

- **Activación por categorías:** con *Monitorear los cursos por defecto* desactivado, se eligen categorías cuyos cursos (y los de
  todas sus subcategorías) se monitorean. La decisión manual en cada curso tiene prioridad.
- Guardar los ajustes de un curso ya no deja fijada su activación. La actualización quita esa marca donde coincidía con el
  valor del sitio, sin que ningún curso cambie de estado.

## 0.4.5 (2026112800)

- **Rendimiento con datos siempre al día:** la caché de cada curso se invalida al instante cuando cambian calificaciones,
  entregas, intentos, foros, matrículas, actividades o ajustes. La evolución de la ficha y la actividad de los días cerrados
  se calculan una sola vez. La vista global de un estudiante calcula solo a ese estudiante.
- La tarea nocturna solo lee los cursos activados y deja su cálculo en caché para la primera visita del día.
- Índice por fecha en las instantáneas para su borrado nocturno.

## 0.4.4

- Lista global: botón *Exportar a Excel* y, en «Cursos en riesgo», cada asignatura con su puntaje y su nivel.
- Los cursos desactivados no aparecen en la lista global.

## 0.4.2 – 0.4.3 (2026112700, 2026112701)

- Código único y consecutivo por expediente, con el id del curso (por ejemplo `2-001`), que no se reutiliza mientras dure el
  curso. Los expedientes existentes se numeran por fecha de creación.
- El campo «Número» del expediente pasa a «Número en la lista (C1)».

## 0.4.1 (2026112601)

- Cada cuestionario se compara con su propia «Calificación para aprobar» del libro (antes, el mínimo del curso). Se vacía la
  caché de resultados.
- Correcciones en las exportaciones a Excel y CSV.

## 0.4.0 (2026112600)

- **Descartar una alerta** (falsa alarma, baja médica, rotación, repitente, licencia u otro), con vigencia opcional y opción de
  excluir los riesgos justificados en la validación. Tabla nueva `local_alertatemprana_dis`.
- **Próxima revisión** en los seguimientos y aviso de revisiones y medidas vencidas (sin avisos retroactivos al actualizar).
- **Acciones en bloque** en la lista de estudiantes.
- **Un estudiante en todos sus cursos** y lista global, con el permiso nuevo `local/alertatemprana:viewglobal`.
- **Registro de consultas** en el log de Moodle (ficha, expediente, descarga, vista global).
- **Diagnóstico del curso** con 19 comprobaciones.

## 0.3.5

- Vista **Ayuda**: manual del profesorado con buscador, índice, preguntas frecuentes y glosario.

## 0.3.4

- Las tres reglas (inactividad, rendimiento y evaluaciones desaprobadas) se evalúan siempre por separado y todas las que se
  cumplen aparecen como motivo.

## Versiones anteriores

- 2026112400: ajustes de pesos del libro de calificaciones y de la regla de evaluaciones desaprobadas (con sus valores por
  defecto en los cursos ya configurados).
- 2026112300: corrige el nombre de la facultad (solo si no se había cambiado).
- 2026112020: tablas de expedientes y medidas.
- 2026112010: conserva los pesos configurados (los de cuestionarios pasan a «rendimiento en evaluaciones» y «evaluaciones sin
  resultado») y prohíbe el acceso al rol estudiante.
