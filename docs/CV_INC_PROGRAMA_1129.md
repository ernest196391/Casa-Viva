# CV-INC-PROGRAMA-1129 — formulario dentro del cron

Estado: candidato sin instalar. Base mainf8b79ba30743b3d4e500c407ac9bf390993b64ae; claim Registro Maestro7257486259. Se investiga una consulta de puntos y cobro de red/bono; los datos personales y los importes individuales permanecen privados.

## Fallo reproducido

nightly() contiene el bloque HTML de ajustes de puntos y llama a $form, variable que solo se define dentro de page(). Después del cálculo diario, el cron imprime HTML y termina con Value of type null is not callable. La rama mensual situada después nunca se alcanza. El cálculo diario puede haberse guardado antes del fallo: no inferir que todas las cifras estén obsoletas.

Archivo instalado comprobado por SSH existente de Control Sync: SHA256df6c46e94c1bb1ccb10b70c1f3e477ddb289edfe6a0779975005d7834f3a100e, igual a main. No se invocó nightly(), cierre, cálculo o pago reales.

## Cambio y criterios de aceptación

Actor: cron existente y administrador con manage_woocommerce. El cron calcula sin producir interfaz y alcanza la rama mensual existente; el administrador conserva el formulario de ajustes y reversión en page(), donde ya existe $form. Se traslada el bloque exacto, sin cambiar reglas, importes, umbrales, alertas pendientes, locks, transacciones, nonce, permisos ni persistencia.

Criterios: modo apagado sin trabajo, día ya calculado sin duplicarlo, cálculo diario pendiente, cierre anterior durante1–5, cierre ya existente sin repetir, reintento de cierre que espera revisión después del día5. El formulario solo se muestra con permiso y reutiliza acción/nonce existentes.

## Evidencia

Regresión permanente artifacts/tests/test-programa-nightly-1129.php integrada en validate.yml. Ejecuta los métodos nightly/page extraídos de la fuente real con reloj, DB y operaciones simuladas, sin cargar WordPress. Base instalada: dos comprobaciones y fallo reproducido por $form. Candidato:15/15 aprobadas en PHP del host por SSH, con transformación exclusivamente en memoria y SHA256 final79762589d54b3a2984e454e05cc734ad203c0c7f00d4e47faeaa08d4ec8c5d56. Un primer fixture carecía de t(); completado antes de reproducir y validar; no se omitieron casos.

El entorno local no tiene PHP; diff-check aprobado. CI completa debe validar el SHA final, pruebas previas de cálculo y aplicación. Esto no certifica un cierre ni un saldo productivo. Lecturas canónicas independientes confirmaron que la gestora consultada sí alcanzó su umbral en el último cálculo; no se añadieron puntos ni cambió dinero.

## Implementación y reversión

Revisión independiente, CI exacta, integración protegida, Guardian postmerge y respaldo/hash del archivo real antes de instalar mediante el mecanismo vigente. No ejecutar una tarea de cierre para probar ni activar banderas. Acordar la versión final de Core con los PR abiertos; no duplicar PR328 ni perder sus cambios.

Rollback: restaurar class-cvd-programa.php del respaldo por SHA256 o revertir este cambio. No hay migración ni corrección de datos y los cierres existentes no se reescriben. Costo nuevo0.
