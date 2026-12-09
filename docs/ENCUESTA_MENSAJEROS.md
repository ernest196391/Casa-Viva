# Encuesta de mensajeros (módulo genérico de encuestas con identidad)

**Qué es.** Ernesto pasa el reparto de carreras solo a Pa'llá y el grupo queda para avisos. Los mensajeros fijan las reglas con esta encuesta (reglas de asignación, puntuación, carreras a la vez, parejas/gestoras, penalizaciones, transparencia, app vs grupo).

**Dónde.** `casaviva.company/encuesta-mensajeros/` (ruta configurable en wp-admin). Nace **cerrada**; se abre con un botón.

**Código** (plugin CVD, `wordpress/casa-viva-dropship-core/`):
- `includes/class-cvd-survey.php` — motor genérico: ruta, identificación, token, guardado (una fila por persona, índice único), límites, estadísticas, CSV y página de resultados (wp-admin → Casa Viva → Encuesta mensajeros, `manage_options`).
- `includes/class-cvd-survey-mensajeros-def.php` — definición de la encuesta de mensajeros (slug `mensajeros`, 9 secciones, 37 preguntas) y su lista (`cvd_messenger` aprobados) + verificación (4 últimas cifras del móvil, solo en el servidor).
- Tabla `{prefix}cvd_survey_resp` (`UNIQUE (survey, respondent_id, prueba)`), opciones `cvd_survey_<slug>_{estado,ruta,excluidos,clave_prueba}`.
- Prueba: `artifacts/tests/test-survey.php`.

**Otro comercio.** Copiar `class-cvd-survey-mensajeros-def.php`, cambiar slug, textos, `roster`, `verify` y preguntas, y registrar con el filtro `cvd_survey_definitions`. No hay que tocar el motor.

**Modo anónimo (9-dic, pedido de Ernesto).** La encuesta de mensajeros está abierta a cualquiera: sin lista de nombres, sin cifras, sin enlaces personales (`'anonymous' => true` en la definición; sin esa línea vuelve el modo con identificación de abajo). Cada envío es una fila nueva (`respondent_id` 0); el navegador guarda una clave al azar (solo su hash va a la base, columna `edit_key`) para «Cambiar mi respuesta» o «Enviar otra». Nombre opcional (`q1_0`). Antispam: campo trampa + límite de 60 envíos por IP y hora (no 1 por IP: ETECSA comparte IP). Esquema v2: el índice único pasa a `(survey, respondent_id, prueba, edit_key)`. Resultados: total de respuestas, por día, conteo y % por pregunta, textos, CSV.

**Una respuesta por persona (modo con identificación, reutilizable).** Entra con enlace personal firmado (`?k=`) o nombre + 4 últimas cifras de su móvil (5 fallos = bloqueo 15 min). El guardado actualiza su fila; editable hasta cerrar. Los resultados son del grupo (sin nombres).

**Vuelta atrás.** Script `rollback.sh` en la copia `~/bak-encuesta-mensajeros-<fecha>/` del hosting (`--borrar-datos` borra también tabla y opciones).
