# CV-AUTO-002 — reconciliar sin perder Hermes

Estado: candidato aislado de repositorio, no instalado. La rama deriva de PR330 y el PR apunta a main para ejecutar también los checks generales; coordinar ambos antes de integrar. Base: PR330 `6feeeb02b283e245785c9dd8fdf76c8becd44d6f`; se apila sobre ese PR y no lo sustituye ni modifica. Decisión del propietario: Registro Maestro7248353462; revisión independiente Grok6100759778.

## Problema

El blob histórico del módulo instalado, `b6a58d8a53c8d2ffdb939b31bf1e8aad98528968`, está en la rama `cv-hermes-crm-recovery`. Contiene siete acciones auxiliares Hermes que faltaban en main. Main añadió local_sql_reconcile, wa_incident_digest y guardian_runtime_evidence. La puerta de release instala el módulo del repositorio y podría borrar las funciones Hermes si se activa sin reconciliación.

## Cambio

La reconciliación conserva los dos conjuntos. Añade al código de PR330 las seis funciones y once constantes de Hermes sin modificar sus fuentes; mantiene los flags existentes desactivados por defecto, TTL máximo de diez minutos para Hermes, comandos fijos, salidas acotadas y `poll(health_only=True)`. En ese modo una solicitud de release no consume su nonce ni se ejecuta. El modo normal conserva el recibo de rechazo de PR330 después de reservar el nonce, de manera que una solicitud rechazada no se ejecuta posteriormente al activar un flag.

Las funciones principales de main (reserva, directorio/lectura privada, SQL con hash, digest e evidencia Guardian) conservan sus fuentes. Un manifiesto fija SHA-256 de doce funciones y once constantes frente a ambos blobs originales; la prueba verifica estas huellas sin acceso a red ni al VPS.

No se modifica cv-ops-bridge.py, el hash del preflight, github_release_gate.py, drop-ins, datos, credenciales ni permisos. No se activa ningún flag. No se integra el polling adicional del worker histórico porque ese artefacto requiere certificación por separado. El worker existente puede usar el método poll sin argumentos y el contrato health_only sigue disponible para el consumidor que ya lo use.

## Evidencia y límites

- 68 pruebas del módulo y worker principal; cinco nuevas de reconciliación; 47 de Hermes (12 probe,12 offline,10 catálogo,13 caja/CRM); tres del digest: 123 casos, 121 aprobados y dos omitidos por exigir fixtures propiedad de root. Esas omisiones no certifican el filesystem productivo.
- Compatibilidad nueva: ambas familias de acciones; TTL de Hermes; autor/argumentos; defaults sin nonce ni ejecución; health_only no consume release; rechazo idempotente tras un cambio de flag; Guardian/digest sobreviven con SQL desactivado.
- Ajuste de fixture principal: Stat también declara st_uid. La prueba fallaba igualmente en main bajo el Python local porque Path.lstat delega en Path.stat y el doble incompleto no tenía propietario; no se modifica producción ni se omite la comprobación.
- Compilación Python y diff sin errores. CI inicial de compatibilidad, digest y pruebas Guardian aprobada sobre 50f41a2; el job evidence productivo quedó omitido por ser PR. El SHA documental final requiere todos los checks generales y revisión independiente. No se han ejecutado estas acciones sobre el VPS.

El candidato VPS histórico `ca49ff67a5d22f0594a723577c5bebd1b0de6db9c4e4efcf0157a119a3b7b78d` es otro artefacto: parte del instalado y solo añade recibos/booleano. Este PR parte del repositorio y preserva además las acciones nuevas de main. Ninguno sustituye la verificación del hash en disco, proceso efectivo, permisos, flags ni rollback real.

## Siguiente puerta

Revisión independiente de este diff, CI del SHA exacto, integración protegida de la dependencia PR330 y este candidato, Guardian postmerge, captura de hashes/backup en el host y autorización del mecanismo productivo existente. Mantener release_enabled=0 hasta cerrar todas esas condiciones. No reenviar la solicitud antigua7231175213 ni emitir un release de prueba. Reversión: conservar el módulo previo por hash, sin borrar nonces/estado; restaurar mediante el operador autorizado si se aprueba una futura instalación. Costo nuevo cero.


## Verificación posterior en host (29-nov-2026)

CI del SHA2248f0c: seis workflows completos SUCCESS. Terminal recuperada; código instalado y flags efectivos contrastados. Sobre copias aisladas del SHA exacto: 123/123 pruebas aprobadas, incluidas las dos que antes se omitían por propiedad root. Seis funciones y once constantes verificadas contra el módulo real b6a58d8. Candidato histórico ca49 certificado separadamente (48/48), sin confundirlo con este PR. VivaBot PR94/95:127/127 sobre copias de fuentes instaladas. Respaldo de cinco originales verificado; no instalación ni reinicio. Evidencia, huellas y límites: [verificación VPS](evidence/CV_AUTO_002_VPS_2026_11_29.md). La revisión independiente, integración protegida y Guardian postmerge siguen pendientes; release=0.
