# CURRENT — CV-INC-DISPATCH-DATE-1129 (29-nov-2026)

Base main b8c719b4a589f55864bf79b030c886ec9ab8a542. Petición de cambio a domicilio con «mañana» no persistía fecha: corrección mínima en CVD_Bot_Delivery_Change reutiliza CVD_Delivery_When y valida dry sin efectos. 16/16 comprobaciones PHP8.2.36 en temporales privados sin cargar WP productivo; CI/revisión/Guardian pendientes. Sin instalar, reinicios ni nuevos permisos. Detalle: docs/CV_INC_DISPATCH_DATE_1129.md. No confundir la fecha efectiva con una nota ni estado offered con comprobante WhatsApp. Recepción parcial en backlog separado; conservar hotfixes328/334/335 y bot94–99.

# CURRENT — CV-INC-CAT-001 (2026-11-29)

- PR328 retomado sobre main e7b429 conservando334/335. Fotos de variación por IDs y foto propia; avisos Sales/vale y versión del recurso JS renovada. PHP26/26 y Node27/27; consumidor VivaBot3/3. Auditoría READ ONLY:1179 productos no eliminados,292 variantes,19 sin foto propia,0 SKU/padres/adjuntos inválidos;938 líneas,0 identidad inválida,25 sin foto propia actual. No certifica correspondencia visual de todas las fotos. Ver docs/CV_INC_CAT_001_CERTIFICATION_1129.md. Revisión, CI y Guardian antes de instalar cuatro archivos, no Core completo.
-334 y335 YA INSTALADOS con revisiones y Guardian:79762589… programa,0f6d4830… payouts. VivaBot94/95/96/97 YA INSTALADOS,282/282, WhatsApp reconectado, cinco archivos por manifiesto111ad9c sobre gitHEAD6311a659 intencional. No reset/pull ciego. Ver Registro Maestro7258536003.
- Ajuste de puntos autorizado realizado con referencia única CV-INC-POINTS-6067-20261129; no repetir. Al corregir costo histórico general, reconciliar antes ese ajuste. Base temporal330 YA APLICADA en NEXO por interfaz y verificada audit2812; precios/pagos preservados. La proyección Woo de gastos no se ha sincronizado automáticamente: se mantiene discrepancia documentada, no recalcular ventas históricas.
- Bridge333 sigue pendiente revisión independiente/Grok; release0. VivaBot incidencias04/06/08/09/10 abiertas. Auditoría/transcripción privada en curso, sin datos personales en repositorio ni gastos adicionales.

# PREVIOUS — historial de checkpoint

# CURRENT — CV-INC-CASH-REFERENCE-1129 (2026-11-29)

- Base main0e54668a, rama cv01/payout-cash-reference-1129. Historial administrativo exigía referencia bancaria aun en efectivo; transition bloqueaba el mismo caso. Candidato reutiliza view.cash, guarda referencia documental, conserva recogida posterior y reglas financieras. Transferencias/otros mantienen referencia; rechazar no depende de validación HTML del campo. Fuente instalada verificada y base reproducida;45/45 regresiones sintéticas en PHP remoto. Integración previa ampliada, CI/revisión/instalación pendientes. Ver docs/CV_INC_CASH_REFERENCE_1129.md; no ejecutar pagos reales.
- PR334 integrado0e54668a, revisión independiente sin hallazgos, CI/Guardian posteriores SUCCESS e instalado el29-nov15:05:47Z: programa SHA25679762589d54b3a2984e454e05cc734ad203c0c7f00d4e47faeaa08d4ec8c5d56, respaldo privado/hash, lint y15/15 postinstalación, Woo GET200. Registro Maestro7257824966. No se ejecutó cierre/cálculo/pago real ni cambiaron puntos. Core completo/PR328 no desplegados.
- VivaBot97 parser multimedia CI2/2SUCCESS, sin instalar; PR94/95/96 REVIEW preservados y puente333 pendiente revisión independiente. Cero gastos, flags preservadas y servicios activos.

# PREVIOUS — historial de checkpoint

# CURRENT — CV-INC-PROGRAMA-1129: cron bloqueado por formulario (2026-11-29)

- Rama cv01/programa-nightly-1129, base mainf8b79ba. nightly() tenía interfaz y llamada a $form no definida antes del cierre mensual; fuente instalada SHA256df6c46e9 coincide con main. Se traslada bloque literal a page() tras definir su helper; permisos/nonce y reglas financieras preservados. No cambiar saldos ni ejecutar cron real.
- Regresión con métodos reales y dependencias simuladas: fallo reproducido en base,15/15 candidato en PHP remoto por SSH existente, cambio solo en memoria. CI del SHA final/revisión/integración/Guardian/backup siguen pendientes. Ver docs/CV_INC_PROGRAMA_1129.md. Cero costo, sin instalación ni escritura de datos. PR328 catálogo y VivaBot94/95/96/puente333 siguen independientes.

# PREVIOUS — checkpoint de main

# CURRENT — P0 preservar ofertas al editar pedidos (2026-11-21)

## Infraestructura VPS durante HTTP 402 (2026-11-23)

- Reutiliza el sincronizador y el SSH a Hostinger existentes. Si Supabase responde 402, publica solo el estado local de PM2 y del puente con su propia fecha en `control-private/infrastructure.json`. La instantánea principal, los controles de vigencia y las aprobaciones existentes conservan su fecha y sus permisos.
- Reversión: restaurar sincronizador y archivos web previos. El diagnóstico local queda fuera del directorio público. Verificar HTTP 401 sin sesión y lectura autenticada con fechas distintas antes de cerrar.


## Centro de Control — Infraestructura VPS (2026-11-23)

- Base `a28a3e7145516855e426e68d6593a4568650c8e8`. `/control/` reutiliza el acceso WordPress vigente y la instantánea privada del sincronizador. La vista muestra por separado el receptor y el proceso principal, indica datos vencidos y enlaza a hPanel. Sin credenciales, acciones nuevas ni ampliación de permisos. Estado operativo PM2 no certifica conexión WhatsApp.
- Reversión: restaurar los archivos web y el sincronizador desde el respaldo previo al eventual despliegue. Validar lectura con sesión autorizada, rechazo de usuarios sin acceso y estado contrastado con el VPS antes de cerrar. Costo adicional cero.


## P0 VivaBot — consulta comercial con catálogo real

- VPS run-u34758 exit 0. Receptor b4c6477d…a92f y diálogo df60609d…77f8. Base: la pregunta compuesta daba null; Woo Store API vacía en plural. Candidato aplica cambio en memoria, preserva saludo y clasifica traspaso de carrera sin ejecutarlo.
- GET público WooCommerce reproducido desde VPS; el fetch inyectado en Node aislado validó la URL y reprodujo los datos reales. El formateador real devolvió 72.00 USD y bajo pedido para Royal RA12RSL. El parser de confirmación mediante OK se sustituyó por stub, no se ejecutó respond, chatAllowed o envío de WhatsApp. Sin cambios persistentes VPS. Reversión de eventual cambio: restaurar natural-dialog.mjs desde copia verificada. Pendiente desplegar por separado y certificar adaptador completo.

## P0 VivaBot — prueba sintética del clasificador

- Buzón: `receiver_classification` acepta únicamente SHA-256 del módulo más el sobre habitual del propietario. Opt-in independiente `CV_GITHUB_RECEIVER_CLASSIFICATION_ENABLED=1`. La acción verifica SHA-256 del ejecutor y éste la de la prueba Node. Resultados enumerados y sin salida cruda. El instalador vigente solo instala `github_contingency.py`: antes de activar se requieren ambos auxiliares certificados, privados, propiedad del usuario efectivo del puente en `/root/supervisor/`, y validación de aislamiento en VPS. Reversión: desactivar opt-in. Prueba de buzón y proceso simulados: entrada, huella incorrecta, filtrado y opt-in aprobados.

- El PR incluye un ejecutor transitorio `systemd-run` que exige la huella esperada y entrega el archivo por stdin a Node. Usuario dinámico, red privada, familias de socket limitadas y límites de tiempo y memoria. Respuesta limitada a resultados enumerados. Cuatro comprobaciones locales con datos ficticios, Node real y lanzador systemd simulado. El entorno Work carece de systemd como PID 1. Validación pendiente: prueba de las restricciones en el host y conexión al buzón mediante una acción fija autorizada.

- El VPS devolvió la huella `b4c6477d…a92f` por el buzón de solo lectura. El nuevo diagnóstico offline simula dos sobres Baileys y devuelve clasificación y huella, con catálogo y respuesta expresamente pendientes.
- Pruebas locales sobre código ficticio: saludo detectado, ventiladores sin intención, dependencia externa no soportada y módulo completo no ejecutado. Ejecutar solo sobre fuente propia y en entorno de pruebas aislado; `node:vm` no es una frontera de seguridad. El diagnóstico aún no se instaló ni se conectó al VPS.

## P0 VivaBot — versión del receptor por el puente

- PR #277 añade `receiver_contract`, acción de solo lectura del buzón privado con opt-in local. Devuelve SHA-256 e indicadores de código sin ejecutar el módulo. Prueba de contrato añadida para opt-in y permisos del archivo.
- Inventario del VPS confirmado por el resultado 7083571245. Pendiente CI del último commit, confirmar lectura con propietario y permisos válidos e instalar el diagnóstico con reversión. Sin despliegue ni pruebas conversacionales sobre el VPS en este bloque.

- Base fb5bdce6b324a6e1719b2c7a604e5f293d627015. Incidente #6790: guardar datos administrativos podía resetear una oferta abierta a «Por ofertar» por selección 0 sin cambio. Usuario confirmó liberación y republicación automática; conservar esa ruta.
- Candidato: formulario conserva valor inicial, no escribe si no hay cambio, rechaza selección inválida o mensajero inicial desactualizado; mantiene opción de mensajero actual si no figura en listado. Sin cambios en pagos, inventario, pedidos ni WhatsApp reales.
- Regresión en test-order-transition-service-1c.php: oferta abierta, asignación existente, formulario antiguo, campos ausentes/invalidos. Pendiente CI, revisión, despliegue y verificación funcional. Reversión: revertir commit.
- Puente health confirma receptor recovery online, vivabot anterior stopped, bridge active; no certifica socket ni versión. Siguiente: validar receptor y variantes YO, sin mensajes de prueba reales.

# CURRENT — P0 comisión pendiente después de corrección de precio (2026-11-20)

- #273 integrado con tres CI verdes. #6790 corregido por administrador WooCommerce, 57,75 USD y pago efectivo 57,75 verificados; comisión pendiente aún obsoleta. Candidato: al guardar estado pendiente por vía administrativa existente, reconciliar únicamente línea que coincide con precio acordado, propietario, base y cantidad históricos, sin extra, conflicto, payout o devolución. Conserva comisión base, registra nota e idempotencia. Prueba 4E. CI pendiente, no desplegado; no cambia cobro, stock, reparto ni comisión aprobada. Próximo: certificar, desplegar y guardar pendiente; verificar comisión 8,75 antes del vale. Costo cero. Rollback revertir PR.

---

# CURRENT — P0 #272 precio de gestora (2026-11-20)

- Base main 94da7384. Pedido histórico #6790: 55 × 1,05 = 57,75 USD, pero get_price vuelve a aplicar margen tras set_price → 60,64. Candidato: marca por instancia WeakMap, no por ID; conserva filtros de catálogo y regular/sale, restauración de precio original al desbloquear; recalculación repetible. Regresión integración 4E con precio bloqueado, cambio, aislamiento y salida. CI pendiente; sin despliegue, sin modificación histórica ni mensajería. Reversión: revertir PR. Próximo: certificar CI, corregir el pedido y su snapshot de comisión por transición autorizada antes de asignación. Costo adicional cero.

---

# CURRENT — CV-RECOVERY-009: búsqueda de pedidos y señales de audio (2026-11-20)

- Puente remoto #270 instalado y confirmado por buzón 7054815743 (changed:true). Se agrega order_lookup de solo lectura en copia local, producto limitado, 72h, un único negocio, chats privados, IDs explícitos de pedido en mensajes coincidentes y conteo de señales de audio en chats relacionados. Sin textos, nombres, teléfonos, archivos, transcripciones, SQL libre ni cambios de pedidos/cobros. 21/21 pruebas Python locales; PostgreSQL real y CI pendientes. No equivale a lectura del vale ni a escucha del audio, requiere un canal privado autorizado distinto de GitHub para contenido. Rollback módulo previo; cero costo adicional. Siguiente: certificar CI, instalar vía release_apply y validar consulta real; luego consultar Core y habilitar vista privada.

---

# CURRENT — CV-RECOVERY-008: señales urgentes (2026-11-20)

- Puerta release certificada no-op 7054628844, main protegido; snapshot 7049450593 certificado. Ernesto solicita priorizar dinero/pedidos y bot. Acción urgent_triage fija, solo conteos de escalaciones abiertas, estados de errores y señales de texto en copia local; coincidencias no equivalen a casos confirmados, WhatsApp fecha ISO solamente. No mensajes privados, SQL libre, cobros, pedidos ni envíos. Pruebas añadidas; CI y despliegue pendientes. Próximo certificar y reconciliar Core/Caja. Rollback módulo previo.

---

# CURRENT — CV-RECOVERY-007: diagnóstico agregado PostgreSQL (2026-11-20)

- Inventario remoto confirmado 7048899873; contenedor vivabot-recovery-db aislado, copia poblada. Acción fija db_snapshot sin argumentos, Docker/psql de solo lectura, conteos y fechas UTC, sin datos personales, secretos, SQL libre, puertos nuevos ni reinicios. No implica frescura ni permiso vigente. Pruebas de contrato y redacción añadidas; CI pendiente, sin instalar. Rollback: restaurar módulo previo. Próximo: certificar snapshot y puerta de actualización, luego reconciliar Caja y reparto.

---

# CURRENT — P0 NEXO Caja: reconciliación lectura Core (2026-11-20)

- Zahymi no ve pedidos: fallo documentado de ruta dependiente de Supabase HTTP402. Corrección #264 CI anterior verde, conflicto con main por documentación/CI. Reconciliado sobre 3e177084 conservando exactamente clase PHP blob fe90597d y test #264; workflow mantiene pruebas existentes del puente. Sin cambio a pedidos/cobros ni credenciales, ruta desactivada por defecto hasta autorización y configuración legítima.
- Cliente #151 bloquea cobros/vuelto en recuperación (CI previa verde); falta enlace autenticado, aprobación/dispositivos y prueba real. No declarar operativo por CI. Costo cero. Próximo: certificar CI y release Core, preparar adaptador autorizado Caja, proteger SQLite offline; #267 puente control remoto en paralelo, sin reiniciar VivaBot.

---

# CURRENT — CV-RECOVERY-006: actualización remota certificada (2026-11-20)

- Ernesto pide una instalación permanente para operar desde móvil/chat/voz. Reutiliza puente certificado y supervisor, no shell root remoto. Candidato: inventario fijo de agentes y `release_apply` opt-in, puerta local inmutable que verifica SHA exacto de main protegido, tres CI push exitosas y artefacto único; copia previa por hash, reemplazo atómico, sin tocar servicio/credenciales/cobros. Token separado Actions/Metadata Read, no ampliar Issues.
- 15/15 pruebas locales, py_compile PASS. CI pendiente. No instalado ni permisos nuevos. #266 integrado 3e177084, preflight aún no instalado/configurado. Ver docs/CV_RECOVERY_006_REMOTE_CONTROL_GATE.md. Próximo: CI y una sola instalación controlada para habilitar diagnóstico, inventario y actualización. Coste cero; sin cambios de pedido ni cobros.

---

# CURRENT — CV-RECOVERY-005: reparto diagnóstico remoto (2026-11-20)

- Puente GitHub–VPS certificado: #265 main 269f4285, solicitud 7047216297 respondida en buzón privado #3; servicio active, receptor recovery online, VivaBot principal stopped. Backoff #263 preservado en VPS. No envíos ni cobros.
- Candidato opt-in `CV_GITHUB_DISPATCH_PREFLIGHT_ENABLED=1`: acción fija sin argumentos, reutiliza VivaBot #85 main 6ce7a0e (blob 5dfafab9), script local con permisos privados, configuración dedicada `.dispatch-preflight.env`, seis claves allowlist, Node fijo con ambiente limpio y timeout, solo GET y respuesta de booleanos/conteos. Conserva propietario/TTL/nonce, no repite reservas, no ejecuta comandos arbitrarios ni expone datos. No cambia servicio existente hasta instalar módulo revisado, script exacto y configuración local legítima.
- 10/10 pruebas locales PASS; CI pendiente. Costo adicional 0. Próximo: validar CI, revisar e instalar de forma reversible con acceso SSH, comprobar reconciliación real; sin reactivar sockets ni publicar pedidos hasta certificar. Rollback: desactivar flag y restaurar módulo anterior, conservar estado/nonce.

---

# CURRENT — EVO-FLUX-PILOT: vista previa gratuita aislada (2026-11-19)

- Base main 0bc7570b3d7ed4543212586d120e2638f7965bf1. Cuenta Cloudflare autenticada: Workers Free, 0/10.000 neuronas al observar el dashboard; Klein 4B en catálogo. No se han revelado claves ni invocado inferencia. Producción no modificada ni reconsultada en este bloque.
- Candidato: método CLI exclusivo `CVD_Photo_AI::cloudflare_free_pilot()`, sin REST, prompt sintético fijo de fondo, formato 1024×1024, sin imagen privada. Reutiliza almacenamiento de claves y transporte del Core. Attestation privada del operador (plan Free, hash de cuenta coincidente, uso conocido ≤9750, antigüedad ≤1 h, aprobación estricta). Reserva persistente por cuenta de un solo piloto; no se libera ni cambia con el día. Sin gateway, fallback, reintentos, publicación ni alteración de catálogo. No habilita generate/poll/vps_image/suggest.
- La attestation representa comprobación humana, no consulta automática de facturación (requiere permiso Billing Read). No usar si el plan cambió. La futura ejecución diaria necesitará verificación automatizada y revisión separada. No ampliar permisos.
- Pruebas con transporte sintético: bloqueo sin CLI/attestation, plan pago, evidencia vencida, cuenta diferente, cuota, falta de aprobación, respuesta válida y repetición; CI pendiente. No certificar token o modelo real hasta smoke autorizado con el Core instalado y evidencia fresca. No se instala código en producción aún. Coste nuevo cero, alternativa montaje local.
- Siguiente: certificar CI y revisar candidato; el despliegue/ensayo productivo requiere aprobación del SHA y evidencia de plan fresca mediante canal privado. No publicar imágenes ni iniciar radar/proveedores.

---

# CURRENT — CV-INC-250: ajuste de puntos (2026-11-18)

- Fase 0, corrección operativa aislada. Comisión ya aclarada; solo puntos. No se modifica pedido, comisión, cobro, inventario ni liquidaciones. Producción no cambiada por esta unidad; último SHA certificado según registro anterior.
- Candidato: registro administrativo por mes vigente, referencia idempotente, actor, motivo y reversión auditada; cálculo puro incorpora puntos al equipo y piedra, excluyéndolos del fondo monetario. El detalle de gestora distingue ajuste de venta. Cierre mensual inmutable. Reintento no duplica.
- Pruebas nuevas en test-programa-gestoras.php; PHP no disponible localmente, CI pendiente. No fusionar/desplegar ni acreditar en producción hasta certificación y puerta de producción. Después aplicar exclusivamente 4 puntos a la gestora autorizada en #250 y verificar dos cálculos y panel. Reversión: acción administrativa con referencia y motivo antes del cierre. Costo incremental 0 USD.

# CURRENT — EVO-LOCAL-001 E3: evaluación de límites (2026-11-17)

- #251: evaluador documental cgroup v2 para memory.max, pids.max y cpu.max; falla si faltan, son ilimitados, inválidos o superan umbrales aprobados. CLI --cgroup-evidence con presupuesto explícito, no ejecuta sandbox ni modifica host. Tres regresiones añadidas. CI pendiente. NO configura límites ni certifica que el proceso y sus descendientes estén en ese cgroup: validar pertenencia, mediciones y terminación en el VPS, tras autorización E2. Sin cambio productivo; coste nuevo cero.

---

# CURRENT — EVO-LOCAL-001 E3: configuración npm aislada (2026-11-17)

- #251: HOME y cache npm desechables por workspace, userconfig/globalconfig /dev/null, PATH fijo, se ignoran variables npm heredadas y se rechaza .npmrc o HOME npm preexistente/incluso symlink colgante. Regresión de configuración y rutas negativas añadida. Esto reduce exposición accidental, NO impide que un proceso npm con red lea archivos del host: falta aislamiento de instalación y límites efectivos de recursos, canarios E3 y prueba en VPS. CI pendiente. E2/E4 sin autorización nueva, interruptor no activado, gasto adicional cero.

---

# CURRENT — EVO-LOCAL-001 E3: verificador fail-closed (2026-11-17)

- #251: arnés verify-sandbox v2 rechaza salida no cero, JSON de otra prueba, booleano no estricto, comando inválido; runner real no hereda entorno y se niega a correr como root. Modo explícito --dev-worker selecciona binario y raíz de E2. Cuatro regresiones añadidas sin ejecutar bwrap. CI pendiente; no certificación en VPS. Falta aislamiento npm y límites efectivos, pruebas de canarios y E2 autorizado. CV_DEV_SANDBOX no activado, costo adicional cero.

---

# CURRENT — EVO-LOCAL-001 E2/E3: preparación documental (2026-11-17)

- E1 candidato #251 SHA 602b64d701bb60e1749dc7400c0447e0a7922d18: CI aplicación 44228082919, release 44228082935 y staging 44228084707 completadas success. Incluye regresión de enlaces colgantes. No integrado ni instalado.
- Runbook E2 revisado: SHA integrado verificable, respaldo con manifiesto y hashes de tres destinos, reversión ante fallo intermedio, comprobación efectiva del interruptor apagado. Criterios E3 ampliados para canarios sintéticos, npm aislado, límites cgroup y checkout confiable intacto. Sin ejecución VPS; CI de cambios documentales pendiente. E2 y E4 requieren aprobación explícita; E3 no certificado. Costo adicional cero, infraestructura existente, sin compra de créditos.

---

# CURRENT — EVO-LOCAL-001 E1: reconciliación con main (2026-11-17)

- Se conserva el código del PR #241 SHA aeca5e5, con tres workflows verdes (43992655160, 43992655264, 43992655176). Main bf1398d avanzó 19 commits; se incorporan los cambios E1 conservando los cambios de CI y checkpoint de main. Candidato de revisión; CI conjunto pendiente. No se fusiona ni despliega, CV_DEV_SANDBOX=0, E2/E3 pendientes y E4 bloqueada. Costo adicional cero.

---

# CURRENT — EVO-LOCAL-001 E1: corrección P1 en revisión (2026-11-16)

- PR #241: separación de checkout Git confiable y copia de pruebas sin meta…21344 tokens truncated…nconfined. Capacidades AppArmor limitadas al bootstrap de los namespaces de bwrap: no confieren capacidades de host al usuario cvdev. Montajes siguen sujetos a kernel/userns y sandbox nativo; hijos heredan perfil, red IP y credenciales denegadas.
- Acción control_codex_sandbox: install/verify/rollback de rutas fijas; comprueba sintaxis antes de cargar, rechaza perfiles ajenos, pruebas nativas sin modelos para bootstrap, escritura en workspace, lectura de canario privado, escritura fuera y red IP. No relanzar modelo si falla verificación.
- Pendiente: CI, instalación supervisada, verificar aislamiento real y registrar evidencia/denegaciones si procede. Política global preservada. Coste de modelos durante diagnóstico: 0.

## CURRENT — Compatibilidad del recurso bwrap (2026-11-14)

- Perfil dedicado cargó en enforce (#181) y sysctl global permanece 1. Prueba nativa #180 sigue RTM_NEWADDR; no se llamó modelo.
- Revisión del launcher de Codex rust-v0.169.0: exige --perms y --as-pid-1; si el sistema no los soporta, ignora ese binario y usa el incluido sin perfil. Se propone copiar exclusivamente el recurso codex-resources/bwrap del paquete oficial instalado; exige candidato único, comprobación de help y rechazo de binarios previos desconocidos.
- No cambia perfil, permisos, capacidades ni límites; conserva pruebas negativas. Se ejecuta help como cvdev y la copia queda root-owned 0755 sin setuid/filecaps. Pendiente prueba real; diagnóstico sin consumo de modelos.

## CURRENT — Acceso al directorio público del sandbox (2026-11-14)

- #183 falló bootstrap sin modelos. La revisión encontró que main() fija umask 077: folder.mkdir(mode=0755) genera 0700 y no se normalizaba después. cvdev no puede recorrer ese directorio y Codex escoge otro bwrap sin perfil; kernel #184 sigue mostrando unprivileged_userns, no el perfil dedicado.
- Corrección: comprobar propietario root y ausencia de escritura de grupo/otros, luego chmod 0755 explícito al directorio que solo guarda bwrap. Los archivos de autenticación permanecen 0700/0600. Se añade prueba directa del binario como cvdev antes de la prueba Codex, diferenciando permisos de ruta y selección del helper.
- Pendiente CI y verificación real; no afirmar corrección hasta controles positivos/negativos verdes. No se amplían capacidades ni permisos del perfil. Cero llamadas a modelo durante diagnóstico.


### Control OS — staging privado de Bubblewrap

PR #220 resolvió el directorio root 0700 causado por umask 077; prueba directa dedicada superada. Bridge #187 llegó al ejecutor nativo, pero AppArmor bloqueó mkdir/mknod en /newroot/dev/null (auditoría #188). Se permite el staging /newroot del tmpfs privado previo a pivot_root, con denegaciones explícitas equivalentes para root, autenticación, SSH y claves privadas en esa ruta. No se añaden capabilities ni se cambia el sysctl global. La actualización acepta exclusivamente el perfil anterior exacto o el nuevo; deben pasar las pruebas positivas de escritura del workspace y negativas de secretos/escritura/red antes de ejecutar el modelo.


### Control OS — sintaxis del diagnóstico Codex 0.169

Bridge #190 superó las restricciones previas de Bubblewrap y llegó al exec del comando interno. La prueba conservaba `codex sandbox linux -- ...`; en rust-v0.169.0 `SandboxCommand` aplana `HostSandboxArgs` y pasa `linux` como nombre de ejecutable, provocando `Failed to execvp linux`. Se corrigen las tres pruebas a `codex sandbox -- ...` según codex-rs/cli/src/main.rs oficial. Sin cambios de permisos ni nuevas llamadas al modelo. La certificación exige de nuevo arranque nativo, escritura permitida y lectura/escritura/red prohibidas antes de reintentar la tarea de desarrollo.

## PREPARE — Control OS: resultados Supabase transaccionales (2026-11-14)

- Alcance único: recepción de resultados y solicitud de revisión humana, sin promoción. Base local inspeccionada `085b27a35880bdab1585da3d0d9b6cf3fb765ec9`. Producción y CI remoto no consultados; sin red, SQL real, credenciales, commits, push, despliegues ni servicios activados.
- Consumidor separado `scripts/ops/opencode-supabase-result-consumer.py`: reutiliza contrato del consumidor simulado sin modificarlo; cliente Supabase inyectado, una única RPC por resultado. CLI sin activación. Verifica bigint/UUID canónicos, identidad del nombre de archivo, límites, tiempos y lectura sin seguir symlinks; conserva archivo ante error RPC o respuesta perdida.
- Migración propuesta en `scripts/ops/sql/opencode-result-receipts.sql`, NO aplicada: recibos por run con paquete completo (diff/base_sha/changed_paths), RLS, RPC SECURITY INVOKER y grants internos solo service_role. No presupone columnas diff/result en ops_dev_runs. Conciliación y bloqueo run/tarea, estados, modo IA, auto_merge=false, SHA y allowlist persistidos; rechaza otras runs activas de la tarea. Duplicado exacto sin efectos adicionales; conflicto rechazado.
- Una transacción crea recibo, aprobación real pendiente en ops_approvals, actualiza estados a waiting_approval y audita evento. Fallos del ejecutor cierran failed sin aprobación aceptada. No existe decisión humana automática ni ejecución de comandos del modelo, integración, push o deploy. SimStore conserva su demostración independiente.
- Pruebas locales: 295 casos OK (adaptador 46, demo 18, ejecutor 47, propuestas 44, consumidor simulado 28, sandbox 76, consumidor Supabase mock 6, worker 30). py_compile y git diff --check OK. No se ejecutaron suites npm: cambio exclusivamente Python/SQL/documentación sin modificación de aplicación.
- Fixture `scripts/ops/sql/opencode-result-receipts.fixture.sql`: base vacía desechable, negativos de conciliación/estados/límites, duplicados y fallo tardío para probar rollback total, termina ROLLBACK. NO ejecutada por prohibición de SQL real. Los mocks comprueban cliente/reintentos, no certifican atomicidad PostgreSQL.
- Bloqueo para activación: revisar DDL real de ops_tasks/ops_approvals/ops_events (tipos, defaults, enums, rol owner/status pending, logs y permisos existentes), aplicar migración transaccional y ejecutar fixtures en entorno autorizado. No se certifica concurrencia ni permisos reales. Guía Supabase de skill inaccesible por permisos del entorno; sin conector utilizado.
- Documento: `docs/CONTROL_OS_SUPABASE_RESULTS.md`. Siguiente acción: revisión del esquema y pruebas SQL autorizadas; promoción e instalación de servicios siguen fuera de alcance. Costo nuevo requerido: 0; infraestructura existente, sin escalado requerido por esta preparación.


### Auditoría posterior de la propuesta Codex

- PR #223, tarea real en cvdev completada y publicada sin force: bridge #193/#200, head inicial 2745006e9491314abb216ca2fa397c1641c7c392. Aislamiento #192: escritura workspace permitida y lecturas auth/escrituras auth-root/red denegadas; AppArmor global sigue 1.
- Revisión del esquema real detectó y corrigió estado de run (waiting_approval) e impact JSONB; recibo conciliado por run_id/estado. Cuarentena con descriptores fijados, rechazo de enlaces y notas únicas sin sobrescritura.
- CHECK crm_ops_bridge_action_chk conservada y ampliada exclusivamente con control_codex_consumer_publish (migración allow_fixed_control_codex_consumer_publish), verificada con convalidated=true.
- Se añaden al CI la suite Python real y PostgreSQL 17 desechable con fixtures de negativos, duplicación y atomicidad. La migración de recibos no se ha aplicado y el servicio no se ha activado; pendiente validación CI y revisión de permisos.

- PostgreSQL desechable del primer head auditado 4274ad2 pasó (job 132576605470). Se refuerzan después permisos de recibos y aislamiento por business_id/executor; nuevo head requiere repetir CI.
- Gate identificado antes de activar: ops_decide_approval genérico devuelve a triaged; falta decisión de resultado IA que no reprograme el trabajo aprobado. No aplicar esta migración ni activar consumidor hasta certificar ese paso. PR permanece draft y producción sin cambios de ese consumidor.

- Gate de decisión resuelto en propuesta: aprobar un recibo IA deja tarea verifying/executor human y run blocked para PR/CI/promoción, nunca triaged. Rechazo sin aplicar diff, replay idempotente, aprobaciones ordinarias preservadas. Fixture ampliada y rollback no destructivo incluidos; locks tarea→run coherentes. Pendiente nuevo CI antes de cualquier migración.


## CURRENT — Panel limpio desde hoy (2026-11-14)

- Base verificada: e6838cdf7ae4eb93af7e28bfee7bd699d07c68b3. Producción: panel anterior auditado mediante navegador; consultas #138/#139 terminadas, presentación confusa. Costo nuevo necesario: 0.
- La migración control_os_transactional_ai_results_with_review_gate SÍ está aplicada: prueba con service_role y rollback real superada, evento ops_events #368. No quedan datos sintéticos. Consumidor y promoción automática siguen pendientes.
- Petición de Ernesto: arreglar el panel y empezar de cero hoy. Se implementa limpieza de presentación desde 2026-11-14T22:24:32.392Z; no se borran ni se cierran tareas, aprobaciones, pedidos, dinero o conversaciones. El historial sigue accesible.
- Interfaz con Mis solicitudes, Aprobaciones y Sistema. Solicitudes nuevas primero, buscador, estados claros, detalles desplegables, consultas rápidas sin IA, seguimiento del número por source_ref y timeout de lectura. Todas las aprobaciones reales se muestran sin aplicar el corte temporal.
- Se retiran de la portada los mensajes sueltos de Lennys y el historial técnico; conservados en secciones desplegables del historial/sistema. La programación incompleta se informa explícitamente. La aprobación no promete aplicar ni desplegar.
- Snapshot añade created_at/request_id/executor/task_type y reserva solicitudes recientes del propietario para que las tareas legacy no las oculten. Solo se resumen outputs allowlist wp_status/vivabot_git_status ya completados; no se exponen credenciales.
- Validación pendiente: CI, despliegue allowlist deploy_control_web/update_control_sync con SHA certificado y auditoría real de escritorio/móvil. Rollback: archivos anteriores conservados por el despliegue del panel y posibilidad de redeplegar SHA base; sync conserva .legacy y puede reinstalarse desde el SHA base.


### Verificación real del panel limpio y conexión lenta

- PR #225 fusionado y desplegado en 99a35ceb1ea19456ff557d7ec5ac403845cb0839. Bridge #204 actualizó sync con primera ejecución OK; #205 instaló panel, PHP lint y checksums OK. Backup control-20261114T223535Z-99a35ceb1ea1 conservado.
- Navegador real: vista limpia con 0 solicitudes anteriores, botón Salud crea #140 y muestra el número; historial encuentra #139 y muestra resumen legible del código del bot. No se borró ni se canceló el historial.
- Observación: el timeout de lectura de 10s genera avisos prematuros en conexión lenta. Se amplía a 30s y se conserva el último estado de menos de 3 minutos durante dos reintentos; se informa Reintentando. Tres fallos consecutivos o estado viejo mantienen aviso visible. No se reenvían instrucciones automáticamente.
- Pendiente CI de este ajuste y revalidación de resultado final/móvil. Costo nuevo: 0.


## CURRENT — Solicitudes desde el panel y consulta automática de errores (2026-11-14)

- Base 49502dfcdc9e2e46634059a16b1838d53dd3d662; panel limpio auditado y operativo, evento #384. Ernesto solicita ejemplo real desde el panel. Coste adicional: 0.
- Envío real mediante navegador: #141 revisar errores del bot; #142 preparar vista de pedidos para Lennys con WooCommerce/Core canónico, permisos por diseñar y aprobación previa. #142 queda revisión pendiente, no se afirma construida ni automática.
- Nueva regla exacta revisar errores del bot / revisa los errores del bot / errores del bot usa errors_open ya allowlisted. Reutiliza la única ops_tasks y el cierre read-only ligado a bridge_id. Conserva identidad owner/WhatsApp, riesgo, aprobación y duplicación. No analiza chats nuevos con IA: muestra incidencias abiertas ya registradas y lo declara en el informe.
- Botón de consulta en el panel. Assets JS/CSS versionados por hash de contenido para que las siguientes versiones no queden obsoletas en caché (se observó texto anterior en navegador tras redeploy).
- Pruebas PostgreSQL desechables: ruta/cierre/síntesis, duplicados, instrucción ambigua, riesgo sensible, aprobación, actor distinto, legacy, owner_change de WhatsApp, fallo y bridge incorrecto. Pendiente CI, migración y cierre real de #141; rollback de las tres funciones incluido. No se habilita programación autónoma ni se amplían permisos de Lennys.

- Preflight real errors_open #208: returncode 0, 21 incidencias abiertas, salida legible de 6123 caracteres. No es análisis IA nuevo. Informes largos se muestran con resumen y Leer informe completo para conservar la portada limpia. La prueba SQL incorpora además identidades nulas y las rechaza explícitamente.


## CURRENT — EVO-001: estabilización preparada y verificada, sin desplegar (2026-11-15)

- Rama independiente `evo/evo-001-content-studio`, [PR #230](https://github.com/ernest196391/Casa-Viva/pull/230), base `8f3e525985c6e1a4ebf8f249925672a6d8956aa5`. El servidor de #224 (`bbd10f21d82fd53fc8e6d1aed7d904e3ce8001e0`) queda reconciliado como segundo padre, preservando main posterior, pantalla `page()` y assets actuales byte a byte. Core candidato 3.14.171. Diseño v2/suite visual de #224 reservados para Stitch.
- Corregidos y probados: resultado aplazado conserva corrección del supervisor (dato/texto/foto); restaurar/rechazar HERO conserva altas y bajas posteriores de galería; URL-only respeta HERO/web y LIFESTYLE-BENEFICIO/anuncios. Clases, REST, prioridades, recorte, snapshots y pruebas anteriores reutilizados.
- Política fija de gasto adicional 0: generación/poll/texto externo y escalados bloqueados con credenciales/flags. Recorte gratuito permanece. Publicación autónoma deshabilitada incluso por llamada directa; aprobación humana existente preservada. Handoffs declaran budget_usd=0 y billable_allowed=false.
- Complemento [VivaBot #42](https://github.com/ernest196391/vivabot/pull/42), SHA `d95b31801b58578da93a478ec33ee0f37a75a814`: QA visual humana con/sin --sin-pago; bloqueo panel/lote antes de proveedor; sin cambios a imágenes ordinarias de WhatsApp. CI completo 43744354065 y Pedidos/vales 43744354087 en success. Aún no instalado.
- Core código `89abd45b001560ec04324d031bff68bb5598ae27`: CI 43744444152 success en los cinco jobs, release/staging success. PHP local: contratos anteriores, 94 comprobaciones v2 y política con red espía; Node 7/7. Integración WordPress/MariaDB y navegador: Content Studio 14/14; general 39 pass, 13 skip reservadas al job dedicado. No pruebas con proveedores pagados.
- Recorte real verificado por SSH existente/WordPress → VPS, sin instalar nada: smoke 43744911546 sobre `52fd70ee8ccd2379b5c20bd65b7f92278eba4a95`, producto 52/adjunto 6490, PNG 377×872, 33,24 s; hashes y evidencia en docs/evidence/EVO_001_RECORTE.json. Temporales remotos borrados; catálogo y servicios sin cambios. Bridge #217 había confirmado que no expone recorte, limitación superada por workflow acotado.
- Revisión visual del PNG: quedan restos claros de fondo inferior/halo; no aprobar publicación aunque la máscara diga fiable=true. No bloquea certificar el transporte/recorte real, sí impide declarar calidad fotográfica automática. Se mantiene revisión humana y autonomía desactivada.
- Estado: implementación estabilizada y verificada, PRs en borrador para revisión del propietario. Ningún merge ni despliegue. `costo_actual`: infraestructura existente; `costo_nuevo_requerido`: 0; `alternativa_gratuita`: recorte local y revisión humana; `momento_de_escalar`: fase posterior expresamente aprobada.
- Evidencias, archivos y reversión: docs/EVO_001_CONTENT_STUDIO.md. Siguiente: aprobación explícita de ambos PR/SHA y despliegue controlado con rollback; después EVO-002 de auditoría/score/cola. No incorporar interfaces ni activar publicaciones autónomas.


## CURRENT — CV-RECOVERY-004: canal GitHub de contingencia (20-nov-2026)

- P0 operativo: Supabase devuelve HTTP 402; último VPS verificado tenía receptor recovery activo y bot principal intencionadamente detenido. GitHub permanece operativo; #85/#86 VivaBot CI 4/4 aprobada, sin desplegar. Este bloque no cambia pedidos ni WhatsApp.
- Reutiliza `cv-ops-bridge` y su lock: solo ante HTTP 402 en **primera lectura** del buzón remoto, entra a `github_contingency.py` si está explícitamente habilitado. Reintento Supabase a 300 s; GitHub cada 60 s máximo. No reintenta una escritura incierta ni convierte el transporte en shell. Fuente canónica Core preservada.
- Buzón privado dedicado: https://github.com/ernest196391/casa-viva-centro-control/issues/3. Solo comentario nuevo del propietario exacto y actor OWNER, acción health, nonce 16–64 caracteres y expiración UTC ≤30 min. Rechaza editados, replay, inputs adicionales, repositorio público o issue equivocado. Respuesta solo estados PM2 de tres procesos conocidos y estado systemd del bridge. Reserva persistente y fail-closed ante timeout; ningún dato personal/secretos.
- Configuración VPS, opt-in después de CI y revisión: instalar juntos los dos archivos Python desde SHA exacto certificado (el actual updater solo descarga un archivo; no usarlo para esta instalación), conservar backup y runner existente. Variables `CV_GITHUB_CONTINGENCY_ENABLED=0` inicialmente, `CV_GITHUB_CONTINGENCY_ISSUE=3`, credencial dedicada `CV_GITHUB_CONTINGENCY_TOKEN` únicamente en configuración privada del supervisor. Verificar autorización preexistente de lectura del repo privado y escritura de comentarios; si no existe, solicitar provisión explícita con mínimo alcance, nunca extraer/copiar tokens. No mostrar secretos ni abrir nuevos puertos.
- Smoke aislado con API simulada: 6/6 PASS, py_compile PASS; CI nueva pendiente. Al instalar, validar config, modo 0700 y persistencia en /var/lib/cv-ops-bridge-contingency, activar solo el diagnóstico, enviar un comando health con TTL y nonce únicos, confirmar recibo y retorno al flujo normal. No habilitar mutaciones, despliegue ni reinicio remoto: fase separada con controles y aprobación. Rollback: flag=0 y restaurar bridge previo conservando reservas; no borrar historial.
- Coste nuevo 0, alternativa gratuita GitHub + VPS existentes; si cuota GitHub falla, mantener VPS mediante SSH legítimo. Bloqueo real actual: acceso VPS y credencial autorizada no verificados; no afirmar instalado.


## CV-AUTO-002 — Guardian SQL local (26-nov-2026)

- PR [#308](https://github.com/ernest196391/Casa-Viva/pull/308), rama `cv-auto-002-local-sql-reconcile` (reutilizada, sin nuevas ramas).
- Adaptador `local_sql_reconcile`: consultas PostgreSQL `BEGIN READ ONLY` con timeout, tenant fijo `casa-viva`, comprobación del blob original JS por hash; sin habilitar WhatsApp, despliegue ni mutaciones CRM.
- Guardian: restricciones explícitas de parámetros, proyecciones y negocio en el adaptador REST simulado; validación de esquema incluyendo `business_id`; comprobación de `X-VivaBot-Key` y `GET` en peticiones Core; pruebas de regresión añadidas en `scripts/ops/tests/github-contingency.test.py`.
- La ruta SQL **no certifica** autenticación PostgREST. El preflight original `BUNDLED_RECOVERY_PREFLIGHT` y su hash fijo deben permanecer inalterados. Verificar ese invariante en CI.
- Estado: commits correctivos en PR #308; nueva CI pendiente de conclusión en este checkpoint. No hay certificación de integración ni autorización para transición del receptor principal.
- Próximo bloque: revisar resultados CI, equivalencia REST/SQL y caso de duplicados/ambigüedad con fixtures; ejecutar piloto reversible **solo** por receptor/puente autorizado existente con evidencia de aislamiento, permisos y rollback; preservar Hermes, coste adicional cero. La conexión GitHub por sí sola no acredita ejecución en VPS.


### PR #309 — CI de fixtures (26-nov-2026)

- PR #308 fusionado en `main` (`f6f53bbcf8499ea4d9cfe99a977c1a174e3df941`). PR #309 usa la misma rama y agrega test de ejecución del JS pinned con fixtures sin acceso real al VPS.
- CI `45847573001` (head `0d6244d`) detectó `reconcile_offers.ok=false` con business/group/dispatch_schema/outbox_schema/Core todos `ok=true`.
- Defecto localizado en decodificación del filtro PostgREST `order_id=in.(...)` del wrapper simulado. Correcciones commit `6372ff0` y reemplazo por parser numérico estricto en `f529a43e8f9ade243b1970d80e18f26d9f6472e8`. Preflight original intacto; conservar prueba funcional y mantener rechazo de input no numérico.
- CI de `f529a43`: contrato staging y fundación release PASS; validación aplicación en ejecución al guardar este checkpoint. **NO fusionar** hasta 3/3 PASS; no certificar piloto real hasta evidencia desde puente/receptor autorizado, rollback, aislamiento y permisos. Coste adicional cero, sin cambios de producción ni Hermes.


### CV-AUTO-002 — contingencia GitHub SQL local (26-nov-2026)

- Main inicial de este bloque: `43fa538a7eee098410877301609c3c7a1c26ad9a`; PR #309 fusionado, tres CI y Guardian aprobados. Se reutilizó la rama `cv-auto-002-local-sql-reconcile` mediante fast-forward al main, sin nuevas ramas.
- `github_contingency.py` ahora reconoce `local_sql_reconcile` como comando sin argumentos arbitrarios y exige `CV_GITHUB_LOCAL_SQL_RECONCILE_ENABLED=1` **en la máquina**; por defecto está desactivado. Hereda comprobación estricta de OWNER, comentario no editado, nonce único persistente, expiración <= 30 min, throttle, repo privado, issue fijo y emisión de acuse auditado.
- Ejecución: utiliza el `action_local_sql_reconcile({})` del bridge existente en `/root/supervisor/cv-ops-bridge.py`, no duplica SQL ni preflight; limita y vuelve a validar el resumen sin exfiltrar output crudo. Bloquea versiones antiguas sin la acción. No modifica `BUNDLED_RECOVERY_PREFLIGHT` ni su SHA fijo. Release vía `github_release_gate.py` existente: hash exacto main, checks push, backup y sustitución atómica del módulo contingente.
- Tests: rechazo de args/ediciones/otros autores/expiración, opt-in desactivado, nonce único, receipt redactado y fallo cerrado. PR y CI pendientes de certificar antes de actualizar módulo en VPS. No activar VivaBot principal, no modificar Hermes, no lanzar piloto real sin comprobar versión instalada, autorización local y reversión. Coste adicional cero.


#### CV-AUTO-002 Guardian — pin criptográfico del worker (26-nov-2026)

- PR #310, misma rama `cv-auto-002-local-sql-reconcile`: se corrigió la comprobación de integridad antes de ejecutar el worker de reconciliación SQL local. Se fija el **Git blob SHA-1 completo** `84bc0eb4a57a3dc5c4f1ea5377c50eb952446a3a` correspondiente al archivo `scripts/ops/cv-ops-bridge.py` certificado en `main 43fa538a7eee098410877301609c3c7a1c26ad9a`.
- `github_contingency.local_sql_reconcile` usa `private_bytes` de un único archivo privado, calcula el hash del contenido completo y **compila/ejecuta exactamente esos mismos bytes**, sin recargar la ruta mediante `importlib` ni una segunda lectura del worker. Si el blob no coincide, falla cerrado con razón fija `bridge_integrity_mismatch` y no ejecuta código.
- Regresiones agregadas: integridad y bytes verificables, rechazo de alteración, una sola lectura sin reimportación por ruta, rechazo de salida sensible, retorno mínimo auditable. Se conservan las pruebas existentes de identidad/nonce/expiración/argumentos, y el hash original del JS preflight permanece intacto.
- Bloqueo operativo: aún requiere 3/3 CI Guardian, fusión protegida, verificación local de worker y activación expresa de la bandera de autorización. **Ninguna orden enviada al VPS, ni cambio de Hermes/VivaBot principal**. Cero gastos.


### CV-AUTO-002 — Guardian runtime evidence (26-nov-2026)

- Desde main `8c373e6824ab3fd534d0bb2168c69c671040d103`, PR #310 fusionado, tres checks push PASS. Se reutiliza la rama `cv-auto-002-local-sql-reconcile` y la cola existente `nexo-production.public.crm_ops_bridge`, sin crear otro ejecutor.
- Medición real: tarea `bridge_status` #1327 confirmó worker en VPS versión 4.1.11; tarea `update_bridge` #1328 terminó done/rc0 hacia el SHA de main, con respaldo `/root/supervisor/cv-ops-bridge.py.prev`; nueva tarea `bridge_status` #1329 verificó versión efectiva 4.1.12, ruta fija y acción local_sql_reconcile disponible en el worker.
- Nuevo adaptador propuesto `guardian_runtime_evidence` versión 4.1.13: acepta exclusivamente `{}`, lee únicamente los dos ficheros de worker/predecesor de modo privado, devuelve hashes blob Git y presencia de backup, informa indicadores booleanos de tres flags de contingencia y estado de cuatro servicios fijos. No devuelve claves, valores env, texto de servicios, código ni secretos. Pruebas de integridad, alteración, argumentación y redacción. Solo activar mediante PR/CI y habilitación de la acción metadata-only en cola existente tras revisión Guardian.
- La solicitud anterior de buzón `release_apply` #7196928916 continúa sin acuse. **No reenviar.** `github_release_gate.py` solo actualiza `github_contingency.py`, no el worker.
- **Bloqueo de piloto:** la restricción `crm_ops_bridge_action_chk` no permite `local_sql_reconcile`; flags locales, aislamiento de Hermes y blob in situ no certificados. No ejecutar reconciliación SQL, no modificar Hermes ni iniciar VivaBot principal; cero gastos y sin infraestructura adicional.
