<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Terminology of Cuban higher education for Alerta temprana (Spanish): brigada, profesor guía and jefe de año.
 *
 * Import it in Site administration > Language > Language customisation > Import custom strings, choosing the
 * Spanish language pack (es). It is not loaded by the plugin.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Long lines, as in the language files of the plugin.
// phpcs:disable moodle.Files.LineLength

defined('MOODLE_INTERNAL') || die();

$string['alertatemprana:manageguides'] = 'Nombrar jefes de año y profesores guía';
$string['allgroups'] = 'Todas las brigadas';
$string['banner_noevals'] = 'Esta asignatura no tiene ninguna evaluación en Moodle: el libro de calificaciones está vacío y no hay tareas con fecha límite. Sin evaluaciones solo quedaría la actividad, que no basta para decir quién está en riesgo, así que el riesgo de sus estudiantes no se calcula y no cuenta en Mi año, Mi brigada ni en la vista de la dirección. Añada las evaluaciones de la asignatura (las presenciales, como elementos manuales del libro) y el cálculo empezará solo.';
$string['cfg_appliedpct_help'] = 'Las evaluaciones manuales (por ejemplo, las de clases presenciales) no tienen fecha. Se considera que ya se aplicaron a un estudiante cuando tiene nota al menos este porcentaje de su brigada (si no tiene brigada, del curso). Los estudiantes sin nota en una evaluación ya aplicada cuentan como «sin resultado», salvo si su nota está marcada como exenta. Si calificas por tandas dentro de una misma brigada, sube este valor para evitar falsos avisos.';
$string['cfg_exp_colectivo'] = 'Colectivo de asignatura';
$string['cfg_exp_colectivo_desc'] = 'Nombre que aparece tras «Colectivo de asignatura» en el expediente (por ejemplo, Bioestadística).';
$string['cfg_exp_colectivo_help'] = 'Texto que se escribe en el encabezado del expediente exportado, después de «COLECTIVO DE ASIGNATURA». Si lo dejas vacío se usa el nombre del curso.';
$string['chart_groups'] = 'Puntaje medio por brigada';
$string['csv_groups'] = 'Brigada';
$string['diag_coursetotal_ok'] = 'El total del curso está al día y lo ven los estudiantes: cuenta en Mi año, Mi brigada y los informes.';
$string['diag_coursetotal_problem'] = 'El total del curso no cuenta para todos los estudiantes en Mi año, Mi brigada y los informes.';
$string['diag_groups_none'] = 'Ni la categoría del curso tiene cohortes ni el curso tiene grupos: no habrá análisis por brigada.';
$string['diag_groups_ok'] = '{$a->n} brigadas ({$a->source}); todos los estudiantes están en una.';
$string['diag_groups_problem'] = 'Hay que revisar las brigadas del curso.';
$string['diag_groups_several'] = 'En más de una brigada: {$a}';
$string['diag_groups_title'] = 'Brigadas';
$string['diag_groups_why'] = 'El análisis por ítem, el expediente, los filtros y la comparación por brigada usan la brigada de cada estudiante. Las brigadas salen de las cohortes de la categoría del curso o, si no hay, de los grupos del curso. Cada estudiante debe estar en una sola brigada.';
$string['diag_groups_without'] = 'Sin brigada: {$a}';
$string['diag_guides_all'] = 'Las {$a} brigadas del curso tienen profesor guía y el año tiene jefe de año.';
$string['diag_guides_nocohorts'] = 'No aplica: las brigadas de este curso no salen de cohortes de la categoría.';
$string['diag_guides_nocoordinator'] = 'El año no tiene jefe de año vigente.';
$string['diag_guides_noguide'] = 'Sin profesor guía: {$a->name} ({$a->n} estudiantes del curso)';
$string['diag_guides_problem'] = 'Hay brigadas del curso sin profesor guía o el año no tiene jefe de año.';
$string['diag_guides_title'] = 'Profesores guía';
$string['diag_guides_unused'] = 'En esta categoría aún no se ha nombrado ningún profesor guía ni jefe de año.';
$string['diag_guides_unused_why'] = 'Es opcional. Si se nombran, cada profesor guía recibe los avisos de los estudiantes de su brigada y los sigue en «Mi brigada», y el jefe de año ve todo el año en «Mi año». Se nombran en «Jefes de año y profesores guía». Si en esta carrera no se usan, pulse «No volver a revisar».';
$string['diag_guides_why'] = 'En esta categoría ya se nombran profesores guía, pero no todas las brigadas del curso tienen uno vigente: sus estudiantes no tienen a quién avisar y no aparecen en ninguna «Mi brigada». Lo resuelve el jefe de año o la administración en «Jefes de año y profesores guía».';
$string['digest_brigade_line'] = '{$a->name} (guía: {$a->guide}): {$a->high} · {$a->unattended}';
$string['digest_button_brigade'] = 'Abrir Mi brigada';
$string['digest_bybrigade'] = 'Por brigada (riesgo alto · sin seguimiento):';
$string['digest_col_brigade'] = 'Brigada';
$string['digest_col_guide'] = 'Profesor guía';
$string['digest_footer'] = 'Recibes este resumen los lunes porque eres profesor guía o jefe de año en Alerta temprana. Puedes elegir cómo recibirlo en tus preferencias de notificaciones.';
$string['digest_noguide'] = 'sin guía';
$string['digest_quiet_brigade'] = 'Ningún estudiante de la brigada está en riesgo alto y no hay casos pendientes.';
$string['digest_tip_coordinator'] = 'Por dónde empezar: las brigadas con más estudiantes sin seguimiento. Su profesor guía puede ayudar a que los profesores de esas asignaturas actúen.';
$string['err_exp_fail'] = 'Las evaluaciones con 2 no pueden superar el total.';
$string['event_brigade_viewed'] = 'Brigada consultada por su profesor guía o jefe de año';
$string['event_guide_assigned'] = 'Profesor guía o jefe de año nombrado';
$string['event_guide_note_created'] = 'Aviso al profesor guía o nota del guía';
$string['event_guide_note_deleted'] = 'Nota del profesor guía borrada';
$string['event_guide_note_updated'] = 'Nota del profesor guía corregida';
$string['event_guide_report_exported'] = 'Informe de brigada o de año descargado';
$string['event_guide_unassigned'] = 'Asignación de profesor guía o jefe de año terminada';
$string['exp_col_fail'] = 'Evaluaciones con 2';
$string['exp_col_guide'] = 'Profesor guía (al abrir)';
$string['exp_colectivo'] = 'Colectivo de asignatura:';
$string['exp_f_eval_fail'] = 'De ellas con Mal (2)';
$string['exp_l_brigade'] = 'Brigada:';
$string['exp_l_evalfail'] = 'De ellas con evaluación de Mal (2):';
$string['exp_l_guide'] = 'Profesor guía:';
$string['exp_pdf_colectivo'] = 'COLECTIVO DE ASIGNATURA:';
$string['fup_note_desc'] = 'Qué se habló o se acordó. La leen también el profesor guía y el jefe de año del estudiante, la dirección y la administración. No se muestra al estudiante.';
$string['global_brigade'] = 'Año o brigada';
$string['global_brigade_all'] = 'Todos los años y brigadas';
$string['gnote_intro'] = 'Lo que se ha hecho con el estudiante en cada asignatura: seguimientos y medidas de los profesores, avisos al guía y notas del guía o del jefe de año. El estudiante no lo ve.';
$string['gnote_kind_note_coordinator'] = 'Nota del jefe de año';
$string['gnote_kind_note_guide'] = 'Nota del guía';
$string['gnote_kind_notice'] = 'Aviso al guía';
$string['guide_coordinator_assign'] = 'Nombrar jefe de año';
$string['guide_coordinator_assign_desc'] = 'El jefe de año ve a todos los estudiantes de las cohortes de esta categoría en todas sus asignaturas y nombra a los profesores guía de cada cohorte. Su permiso dura lo que dure su período.';
$string['guide_f_to_help'] = 'Recomendado: el último día del curso académico. Así, si la cohorte se reutiliza el curso siguiente con otros estudiantes, este guía no los verá sin que nadie lo decida. Al terminar, el profesor conserva la consulta unos días más (ajuste del sitio) y queda en la historia.';
$string['guide_f_user_help'] = 'Busca entre todos los usuarios activos del sitio por nombre, apellidos, correo o número de identificación (hasta 50 resultados; si no aparece, escriba más). No hace falta que esté matriculado en los cursos de la brigada: el acceso nace de esta asignación.';
$string['guide_filter_allbrigades'] = 'Todas las brigadas';
$string['guide_guide_assign'] = 'Nombrar profesor guía';
$string['guide_guide_assign_desc'] = 'El profesor guía ve a los estudiantes de esta cohorte en todas sus asignaturas con Alerta temprana: riesgo, motivos, evaluaciones desaprobadas, seguimientos y expedientes. No necesita estar matriculado en esos cursos.';
$string['guide_mine'] = 'Tu brigada';
$string['guide_noassignment'] = 'No tiene ninguna brigada ni año asignado como profesor guía o jefe de año.';
$string['guide_nocoordinator'] = 'Sin jefe de año.';
$string['guide_noguide'] = 'Sin profesor guía';
$string['guide_of_student'] = 'Profesor guía: {$a}';
$string['guide_old_help'] = 'Sin fecha de fin desde hace más de 10 meses. Si la cohorte se reutiliza en el nuevo curso académico con otros estudiantes, este guía los vería. Póngale fecha de fin o confírmelo.';
$string['guide_role_coordinator'] = 'Jefe de año';
$string['guide_role_guide'] = 'Profesor guía';
$string['guiderisk_body'] = 'Estos estudiantes de tu brigada acaban de pasar a riesgo alto en {$a->course}:';
$string['guiderisk_subject'] = '{$a->n} estudiantes de tu brigada en riesgo alto en {$a->course}';
$string['guides_cat_intro'] = 'El jefe de año ve todo el año y nombra a los profesores guía de cada cohorte. Cada cambio queda en la historia.';
$string['guides_cohorts_title'] = 'Profesores guía por cohorte';
$string['guides_col_guided'] = 'Cohortes con guía';
$string['guides_intro'] = 'Categorías con cohortes definidas. En cada una se nombra al jefe de año (solo el administrador) y a los profesores guía de sus cohortes (el administrador o el jefe de año).';
$string['guides_title'] = 'Jefes de año y profesores guía';
$string['guides_title_coordinator'] = 'Profesores guía';
$string['h_exp_export_help'] = 'Genera el expediente con la plantilla oficial de la facultad a partir de lo registrado: en Word (editable) o en PDF. Al ser un documento oficial, sale en el idioma del sitio.';
$string['h_exp_list_help'] = 'Estudiantes con riesgo medio o alto y los que ya tienen expediente. Se muestran sus horas de ausencia, las evaluaciones con 2 y cuántas medidas hay registradas y pendientes.';
$string['h_global_list_help'] = 'Cada fila es un estudiante con su número de cursos analizados, cuántos están en riesgo alto o medio y su puntaje más alto. Un curso cuya alerta descartó el profesor cuenta como riesgo bajo. Se puede filtrar por año o por brigada y buscar por nombre (sin importar mayúsculas ni acentos); la exportación respeta el filtro. Los datos salen de la instantánea nocturna; al abrir a un estudiante, el detalle se calcula en ese momento.';
$string['h_gnote_help'] = 'Todo lo que se ha hecho con el estudiante, agrupado por asignatura. Los profesores registran los seguimientos y las medidas, y envían los avisos con el botón «Avisar al profesor guía». Las notas las escriben el guía y el jefe de año del estudiante; también quien tenga el permiso «Escribir notas de acompañamiento en cualquier estudiante» (por defecto, el gestor). La nota sobre una asignatura le llega como mensaje al profesor que lleva el caso (el último que registró algo o avisó) o, si no lo lleva nadie, a los profesores que reciben las alertas del curso; no cuenta como seguimiento. La nota privada solo la ven el guía (también el siguiente), el jefe de año, la dirección y la administración. El estudiante no ve nada de esto en el plugin; si pide sus datos personales con la herramienta de privacidad de Moodle, las notas se incluyen.';
$string['h_groups'] = 'Puntaje medio por brigada';
$string['h_groups_help'] = 'Promedio del puntaje de los estudiantes de cada brigada. El color indica el nivel que corresponde a ese promedio. Ayuda a comparar brigadas y a detectar dónde concentrar el apoyo.';
$string['h_guide_kpis'] = 'Cifras de la brigada o del año';
$string['h_guide_panorama_help'] = 'Dónde se concentra el riesgo y cómo evoluciona. Por asignatura: el porcentaje de estudiantes en riesgo alto y medio (la barra, con el total a la derecha) y, si se ven las notas, los estudiantes con evaluaciones desaprobadas, con 3 o más y con el total del curso por debajo del aprobado, y la evaluación que más desaprueba; cada cifra filtra la lista. Si una asignatura tiene muchos estudiantes en riesgo, el problema puede estar más en la asignatura que en los estudiantes; si una sola evaluación desaprueba a muchos, conviene hablarlo con su profesor. Las asignaturas con muy pocos estudiantes no muestran el porcentaje en riesgo, porque engaña. Riesgo por brigada (jefe de año): en porcentaje, porque las brigadas no tienen el mismo tamaño; sirve para saber dónde hace falta más ayuda, no para calificar a los guías. Pulse una brigada para ver sus estudiantes en la lista. Evolución: estudiantes en riesgo alto y medio cada semana (su nivel más alto entre sus asignaturas ese día), según las instantáneas diarias; sirve para ver si lo que se hace da resultado. Los informes en Excel y PDF traen las mismas cifras.';
$string['h_guide_report_help'] = 'Descarga el informe con los datos de este momento. Los dos traen el panorama (riesgo por asignatura, por brigada en el del año y evolución semanal). El PDF es un resumen para imprimir o llevar a una reunión; el Excel trae además gráficos, las evaluaciones desaprobadas y las medidas pendientes.';
$string['h_guide_students_help'] = 'Una fila por estudiante, primero los de mayor riesgo: nivel más alto, asignaturas en riesgo con su puntaje (0 a 100), lo desaprobado en cada asignatura (evaluaciones desaprobadas que el estudiante ya puede ver y, si está por debajo del aprobado, el total del curso; «Ver las evaluaciones» dice cuáles), estado del caso (seguimiento, expedientes, medidas) y avisos recientes de sus profesores. «Ver detalle» abre al estudiante en todas sus asignaturas. Encima de la lista se puede buscar por nombre (sin importar mayúsculas ni acentos) y filtrar por asignatura y por situación (riesgo, asignaturas o evaluaciones desaprobadas, sin seguimiento, expediente, medidas vencidas); en Mi año, también por brigada. Con una asignatura elegida, la lista es la de esa asignatura: el riesgo, los cursos en riesgo, el seguimiento, lo desaprobado y las situaciones del filtro se refieren solo a ella (si el estudiante está peor en otra, se indica debajo, por ejemplo «Riesgo alto en PC»). Pulsar la cabecera «Desaprobado» ordena de más a menos. «Imprimir lista» imprime la lista tal como está filtrada. Pulsar una brigada en el panorama la filtra en la lista.';
$string['h_guides_cohorts'] = 'Profesores guía por cohorte';
$string['h_guides_cohorts_help'] = 'Cada cohorte es una brigada. Su profesor guía ve a esos estudiantes en todas sus asignaturas. Al cambiar de guía, «Sustituir» termina la asignación del anterior; «Terminar» la cierra hoy. Nada se borra. Los enlaces Excel y PDF descargan el informe de esa brigada.';
$string['h_guides_coordinator'] = 'Jefe de año';
$string['h_guides_coordinator_help'] = 'Ve todas las brigadas de la categoría, nombra a sus profesores guía y descarga el informe del año. Lo nombra la administración, con fecha de inicio y, si se sabe, de fin.';
$string['h_guides_history_help'] = 'Las asignaciones terminadas, con sus fechas. Sirven para saber quién era el guía o el jefe de año en cada momento.';
$string['h_guides_index'] = 'Jefes de año y profesores guía';
$string['h_guides_index_help'] = 'Las categorías con cohortes definidas. En cada una, la administración nombra al jefe de año y el jefe de año (o la administración) a los profesores guía de sus cohortes. «Cohortes con guía» indica cuántas brigadas tienen guía vigente. Desde aquí también se descarga el informe del año.';
$string['h_history_help'] = 'Todo lo que se ha hecho con este estudiante, del más reciente al más antiguo: seguimientos (estado, nota, mensaje y próxima revisión), apertura del expediente de riesgo, medidas del plan con su resultado y su valoración, alertas descartadas o reactivadas, avisos al guía y notas que el guía o el jefe de año escribieron sobre esta asignatura. El texto de un aviso solo lo ve aquí quien lo envió. Lo ven los profesores del curso y, en la vista del estudiante en todas sus asignaturas, su profesor guía, su jefe de año, la dirección y la administración. No se muestra al estudiante.';
$string['h_item_chart_cats'] = 'Notas por brigada';
$string['h_item_chart_cats_help'] = 'Cuántos estudiantes de cada brigada obtuvieron 5, 4, 3 y 2 en el ítem.';
$string['h_item_chart_rates'] = 'Promoción y calidad';
$string['h_item_chart_rates_help'] = 'Compara por brigada la promoción sobre la matrícula, la promoción sobre los presentados y la calidad (en %).';
$string['h_item_highlights_help'] = 'Observaciones que el plugin deduce de los resultados: mejor y peor brigada, estudiantes sin resultado, suspensos que ya estaban en riesgo y entregas de la tarea.';
$string['h_item_kpis_help'] = 'Resumen de las notas de quienes se presentaron: media, mediana, mínima y máxima, junto con las tasas de promoción y calidad del total.';
$string['h_item_table_help'] = 'Una fila por brigada (grupo) y el total. Matrícula: estudiantes del curso. Presentados: los que tienen resultado. Después, cuántos sacaron 5, 4, 3 y 2, y las tres razones de la facultad: promoción sobre la matrícula, promoción sobre los presentados y calidad.';
$string['h_qa_matrix'] = 'Cada pregunta por brigada';
$string['h_qa_matrix_help'] = 'Media de cada pregunta en cada brigada, como porcentaje de su recorrido (0 % = todos con la nota mínima; 100 % = todos con la máxima). En rojo, por debajo del 32 %; en ámbar, del 32 al 52 %. Sirve para ver qué brigada no entendió qué contenido.';
$string['h_qs_grid_help'] = '<p>Elija la brigada y ordene por apellidos o por nombre, como su lista en papel: el número de la izquierda coincide con el de la lista. Complete la fila de cada estudiante: con la escala de 2 a 5, cada dígito se guarda y el cursor pasa solo a la pregunta siguiente; al terminar la fila, a la primera pregunta del estudiante siguiente. Con puntos, Intro hace lo mismo. Las flechas arriba y abajo recorren la columna, para corregir.</p><p>Cada nota se guarda sola a los pocos segundos. Antes de enviarse se copia en este equipo: si se recarga la página, se cierra por error o se va la conexión, al volver se envía lo pendiente.</p><p>También puede pegar un bloque copiado de una hoja de cálculo. Una casilla vacía significa sin nota; una fila vacía, que el estudiante no se presentó.</p><p>A la derecha, la nota del libro de calificaciones (para comprobar que escribe en la fila correcta) y, con la escala de 2 a 5, la que da la tabla de decisiones. En amarillo, las filas donde no coinciden.</p>';
$string['h_site_panorama_help'] = 'Dónde se concentra el riesgo en toda la institución. El riesgo de cada estudiante es el de la última instantánea, que se toma cada noche; los seguimientos y los descartes que registran los profesores cuentan desde ese momento. Los filtros de la lista no cambian estas cifras. Las tarjetas resumen todo el sitio: tienen color solo cuando hay algo que atender y, al pulsar una, la lista de abajo muestra a esos estudiantes. Riesgo por año: los estudiantes de todas las cohortes de la categoría de cada año, con su jefe de año; el porcentaje en riesgo suma el alto y el medio, y la fila destacada es el año con el porcentaje más alto. «Sin seguimiento» cuenta a los que llevan al menos 7 días en riesgo alto sin seguimiento ni expediente. Pulse un año para abrir su vista (la misma que ve su jefe de año), el porcentaje en riesgo para ver sus estudiantes en la lista de abajo y las cifras de desaprobados para abrir la vista del año ya filtrada. Asignaturas sin evaluaciones en Moodle: en marcha, con el libro de calificaciones vacío y sin tareas con fecha límite; el riesgo de sus estudiantes no se calcula ni cuenta en estas cifras hasta que tengan evaluaciones, y la lista se actualiza cada vez que se calcula la asignatura y cada noche. Asignaturas con más riesgo y con más desaprobados: solo cuentan las que tienen estudiantes suficientes para que el porcentaje no engañe (el mínimo se indica debajo). Si una asignatura desaprueba a muchos, conviene revisarla con su departamento; qué evaluación desaprueba más se ve en la vista del año. Evolución: los estudiantes en riesgo alto y medio y, por año, el porcentaje con alguna asignatura desaprobada (total del curso), semana a semana, para ver si las medidas funcionan. Lo desaprobado se guarda cada noche desde la instalación del plugin y las semanas anteriores no se pueden reconstruir.';
$string['h_tnotes'] = 'Notas recientes del guía';
$string['h_tnotes_help'] = 'Lo que el guía o el jefe de año escribieron sobre estudiantes de esta asignatura en los últimos 14 días. Cada nota sale de esta lista cuando se registra algo sobre el estudiante (un seguimiento, una medida, un aviso al guía); después sigue en el historial del caso.';
$string['h_usage_people_help'] = 'Profesores de las asignaturas, profesores guía y jefes de año vigentes, y cualquier otra persona que entró o registró algo en el período. Primero salen quienes tienen casos sin seguimiento en sus asignaturas y después quienes menos días entraron. Los expedientes y medidas se atribuyen a quien los modificó por última vez. «Sin seguimiento hoy» y «Atendidos en 7 días» se calculan solo para profesores, con sus asignaturas.';
$string['help_for_guide'] = 'Profesor guía y jefe de año';
$string['help_title_guide'] = 'Ayuda para el profesor guía y el jefe de año';
$string['item_brigade'] = 'Brigada';
$string['item_f_groups'] = 'Las brigadas se toman de las cohortes de la categoría del curso o, si no hay, de los grupos del curso.';
$string['item_f_promo_enrolled'] = 'Promoción / Matrícula = (estudiantes con 5, 4 y 3) ÷ matrícula × 100.';
$string['item_f_promo_present'] = 'Promoción / Presentados = (estudiantes con 5, 4 y 3) ÷ presentados × 100.';
$string['item_hl_best'] = 'Mejor brigada: {$a->name}, con {$a->q} de calidad.';
$string['item_hl_risk'] = '{$a->risk} de los {$a->failed} estudiantes con 2 ya estaban en riesgo medio o alto.';
$string['item_hl_worst'] = 'Brigada con menor calidad: {$a->name}, con {$a->q}.';
$string['item_intro'] = 'Elige una evaluación y mira sus resultados por brigada, con sus gráficos y lo más destacado de la prueba.';
$string['item_nogroup'] = 'Sin brigada';
$string['item_promo_enrolled'] = 'Promoción / Matrícula (%)';
$string['item_promo_present'] = 'Promoción / Presentados (%)';
$string['messageprovider:guidedigest'] = 'Resumen semanal de tu brigada o de tu año';
$string['messageprovider:guidenotice'] = 'Aviso de un profesor sobre un estudiante de tu brigada o de tu año';
$string['messageprovider:guiderisk'] = 'Estudiantes de tu brigada que pasan a riesgo alto';
$string['messageprovider:tutornote'] = 'Nota del guía o del jefe de año sobre un estudiante de tu asignatura';
$string['nav_mybrigade'] = 'Mi brigada';
$string['notice_button'] = 'Avisar al profesor guía';
$string['notice_button_coordinator'] = 'Avisar al jefe de año';
$string['notice_intro'] = 'El aviso llega como mensaje de Moodle al profesor guía de la brigada del estudiante (si la brigada no tiene guía, al jefe de año) y queda en la historia del estudiante, que ven el guía y el jefe de año.';
$string['notice_message_help'] = 'Qué observó y qué le pide al guía. Por ejemplo: «No asiste desde hace dos semanas y no responde los mensajes; ¿puede hablar con él?». No lo ve el estudiante.';
$string['notice_nobody'] = 'La brigada de este estudiante no tiene profesor guía ni jefe de año nombrado: no hay a quién avisar.';
$string['notice_nobrigade'] = 'Este estudiante no está en ninguna brigada (cohorte) de la categoría del curso: no hay profesor guía a quien avisar.';
$string['notice_title'] = 'Avisar al profesor guía';
$string['pan_brigades'] = 'Riesgo por brigada';
$string['pan_brigades_desc'] = 'Porcentaje de los estudiantes de cada brigada en riesgo alto y medio. Las brigadas no tienen el mismo tamaño: compare porcentajes. Sirve para saber dónde hace falta más ayuda, no para calificar a los guías.';
$string['pan_brigades_short'] = 'Compare porcentajes, porque las brigadas no tienen el mismo tamaño. Sirve para saber dónde hace falta ayuda, no para calificar a los guías.';
$string['privacy:metadata:exp:brigade'] = 'Brigada del estudiante cuando se abrió el expediente.';
$string['privacy:metadata:exp:evals'] = 'Cantidad de evaluaciones y de evaluaciones con 2.';
$string['privacy:metadata:exp:guide'] = 'Profesor guía del estudiante cuando se abrió el expediente.';
$string['privacy:metadata:gnote'] = 'Avisos de los profesores al profesor guía y notas del guía sobre un estudiante.';
$string['privacy:metadata:gnote:kind'] = 'Tipo: aviso de un profesor o nota del guía.';
$string['privacy:metadata:guide'] = 'Profesores nombrados como guía de una cohorte o jefe de año de una categoría.';
$string['privacy:metadata:guide:role'] = 'Profesor guía o jefe de año.';
$string['qa_allbrigades'] = 'Todas las brigadas';
$string['qs_intro_grades'] = 'Elija la brigada y ordene como su lista. Escriba las notas de cada estudiante (2, 3, 4 o 5): cada una se guarda sola y el cursor pasa a la pregunta siguiente; al terminar la fila, al estudiante siguiente.';
$string['qs_intro_points'] = 'Elija la brigada y ordene como su lista. Escriba las notas de cada estudiante: cada una se guarda sola. Intro pasa a la pregunta siguiente y, al terminar la fila, al estudiante siguiente; las flechas arriba y abajo recorren la columna.';
$string['rep_brigade'] = 'Informe de la brigada';
$string['rep_bybrigade'] = 'Por brigada';
$string['rep_bysubject_help'] = 'Estudiantes del año en riesgo en cada asignatura. Si una asignatura tiene riesgo en todas las brigadas, el problema está más en la asignatura que en las brigadas.';
$string['rep_chart_brigades'] = 'Estudiantes en riesgo por brigada';
$string['rep_col_topbrigades'] = 'Brigadas con más estudiantes en riesgo';
$string['rep_note_year'] = 'Las hojas «Por brigada» y «Por asignatura» permiten comparar: qué brigadas necesitan más atención y si el riesgo se concentra en alguna asignatura. El nivel de cada estudiante es el más alto entre sus asignaturas en marcha con Alerta temprana.';
$string['rep_sheet_brigades'] = 'Por brigada';
$string['rep_title_brigade'] = 'Informe de brigada: {$a}';
$string['set_digestnames_desc'] = 'El resumen del profesor guía nombra a los estudiantes nuevos en riesgo alto y a los que están sin seguimiento (con la asignatura). Nunca lleva notas, puntajes ni textos de seguimiento. Desactívelo si las normas de su institución no permiten nombres de estudiantes en el correo: el resumen dará solo las cifras. Al jefe de año nunca se le envían nombres, sino el desglose por brigada.';
$string['set_facultyname'] = 'Nombre de la facultad';
$string['set_facultyname_desc'] = 'Aparece en el encabezado de los expedientes de riesgo exportados.';
$string['set_groupsource'] = 'Origen de las brigadas';
$string['set_groupsource_desc'] = 'De dónde sale la brigada (grupo de clase) de cada estudiante. Con cohortes, el plugin sube desde la categoría del curso hasta la primera categoría que tenga cohortes definidas y usa esas (las cohortes del sitio no cuentan). Cada estudiante debe estar en una sola de ellas; si también existe una cohorte del año en la misma categoría, se toma la más pequeña. Los nombres se leen al momento, así que renombrar las cohortes al cambiar de curso académico no requiere nada más. El nombre «Brigada» se puede cambiar con la personalización de idioma de Moodle.';
$string['set_guidedigest_desc'] = 'Cada lunes por la mañana, los profesores guía y jefes de año vigentes reciben un mensaje con sus estudiantes en riesgo alto y su evolución desde el resumen anterior: quiénes son nuevos, cuántos salieron, quiénes están sin seguimiento, las medidas vencidas y los avisos recibidos. El jefe de año recibe además el desglose por brigada. Si no hay nada que contar, recibe una línea «sin novedades»; si aún no hay evaluaciones calificadas, no se envía. Cada usuario puede desactivarlo en sus preferencias de notificaciones.';
$string['set_guidegrace_desc'] = 'Cuando termina el período de un profesor guía o jefe de año, conserva la consulta de su brigada estos días (para cerrar casos o entregar). Gestionar guías termina el mismo día.';
$string['set_guidegrades'] = 'Notas que ve el profesor guía';
$string['set_guidegrades_desc'] = 'Lo que ven el profesor guía y el jefe de año de cada asignatura. En todos los casos solo aparecen las evaluaciones que el estudiante ya puede ver en su libro de calificaciones. Quien ve todos los cursos (la dirección) ve siempre al menos las evaluaciones desaprobadas.';
$string['set_guideriskalert'] = 'Aviso diario al profesor guía';
$string['set_guideriskalert_desc'] = 'Cada noche, el profesor guía recibe los estudiantes de su brigada que acaban de pasar a riesgo alto en alguna asignatura (no se le envía si ya lo recibe como profesor de ese curso). Desactivado por defecto: el guía ya tiene el resumen semanal. Cada usuario puede desactivarlo en sus preferencias de notificación.';
$string['set_sitedigest_desc'] = 'Cada lunes por la mañana, quien puede ver el panorama de todo el sitio por su papel (por defecto, el gestor) recibe un mensaje con el riesgo alto frente a la semana anterior, lo que requiere atención (estudiantes en riesgo alto sin seguimiento por año, años que empeoran claramente y brigadas sin profesor guía), la tabla por año y, si se mide el uso, cuántos guías y jefes de año entraron en su pestaña. Solo lleva cifras y nombres de años y brigadas, nunca de estudiantes. No se envía si no hay datos recientes. Cada usuario puede desactivarlo en sus preferencias de notificaciones.';
$string['set_teacherhistory_desc'] = 'Si se activa, el profesor de una asignatura ve también el historial completo de sus estudiantes (las asignaturas cerradas de todos los años) en la vista del estudiante en todos sus cursos. Sin activarlo, el historial lo ven la dirección, el jefe de año y el profesor guía.';
$string['site_col_noguide'] = 'Brigadas sin guía';
$string['site_nocoordinator'] = 'Sin jefe de año';
$string['site_openyear_title'] = 'Abrir {$a} como lo ve su jefe de año: estudiantes, evaluaciones desaprobadas y asignaturas desaprobadas';
$string['site_years_doc'] = 'Porcentaje de los estudiantes de cada año (todas las cohortes de su categoría) en riesgo alto y medio, con su jefe de año, los que llevan al menos 7 días en riesgo alto sin seguimiento y las brigadas sin profesor guía. «% en riesgo» suma el alto y el medio.';
$string['sitedigest_att_noguide'] = 'Brigadas sin profesor guía ({$a->n}): {$a->list}';
$string['sitedigest_usage'] = 'Uso en los últimos 7 días: {$a->n} de {$a->total} profesores guía y jefes de año entraron en Mi brigada o Mi año.';
$string['tab_mybrigade'] = 'Mi brigada · {$a}';
$string['task_digest'] = 'Resúmenes semanales (guías, jefes de año y sitio)';
$string['term_agroup'] = 'una brigada';
$string['term_allgroups'] = 'todas las brigadas';
$string['term_coordinator'] = 'jefe de año';
$string['term_coordinators'] = 'jefes de año';
$string['term_group'] = 'brigada';
$string['term_groups'] = 'brigadas';
$string['term_ofthegroup'] = 'de la brigada';
$string['term_ofthegroups'] = 'de las brigadas';
$string['term_thegroup'] = 'la brigada';
$string['term_thegroups'] = 'las brigadas';
$string['term_tutor'] = 'profesor guía';
$string['term_tutors'] = 'profesores guía';
$string['term_tutorshort'] = 'guía';
$string['term_tutorsshort'] = 'guías';
$string['tnote_title'] = 'Notas recientes del guía';
$string['usage_page_myyear'] = 'Mi año y Mi brigada';
$string['usage_role_coordinator'] = 'Jefes de año';
$string['usage_role_guide'] = 'Profesores guía';
$string['xl_brigadestats'] = 'Estadísticas por brigada (% de la nota máxima)';
$string['xl_bybrigade'] = 'Resultados por brigada';
$string['xl_followup_groups'] = 'Seguimiento por brigada';
$string['xl_group'] = 'Brigada';
$string['xl_sheet_groups'] = 'Por brigada';
