# CV-INC-CASH-REFERENCE-1129

Estado: candidato sin instalar; claim Registro Maestro7257882470. Base main0e54668a56106d2b5cfbb3feabf9915a0d2e31b2. Una queja administrativa repetida denuncia referencia bancaria obligatoria al pagar en efectivo. Datos y conversaciones se mantienen fuera del repositorio.

## Requisitos

Actor: administración autorizada en el historial existente. Una liquidación aprobada en efectivo CUP, USD, mixto o método cash heredado se puede dejar lista para recoger sin referencia bancaria ni captura. La recogida posterior continúa en received_at con la acción existente de la gestora. Transferencias y métodos desconocidos conservan referencia obligatoria; rechazar no debe quedar bloqueado por validación HTML de ese campo. No cambiar importes, comisiones, conversión, permisos, nonce, locks, transacciones, libro, eventos ni reintentos.

## Cambio

transition() reutiliza la clasificación de view()['cash'] únicamente cuando falta referencia al pagar. Solo en efectivo genera el comprobante documental «Efectivo listo en la tienda»; conserva actor, hora e historial existentes. render_history muestra «Listo para recoger» sin campos bancarios para efectivo aprobado; transferencia conserva sus campos. Rechazar usa formnovalidate, manteniendo validación y autorización del servidor. No declara efectivo recibido.

## Evidencia

Archivo vivo por SSH existente: blob5067196355a7025150de739b8d2bf343f2567db9 y SHA2566a32ea1442a71e8c10b6b7c5bbe74d7e71d520849a8bbde056b200e9112b6bbd, idéntico a main. Candidato SHA2560f6d483088d525f1beef2a10d55e1792360a146d345663e74052e150e0021c07. Lint aprobado. Nueva regresión con clase real y dependencias simuladas en artifacts/tests/test-payout-cash-reference-1129.php: base falla en primer pago efectivo vacío; candidato45/45. Prueba en carpeta privada aislada, sin WordPress/DB/correos/WhatsApp reales. Reutiliza cálculo payout-math real, efectivo moderno/heredado, métodos no efectivo, evento único, actor, COMMIT/ROLLBACK/RELEASE_LOCK y vista administrativa/gestora.

Regresión de integración existente payouts-1015.php ampliada para transferencia vacía bloqueada sin liquidar deuda, efectivo vacío exitoso, reintento y estado por recoger. CI completa/DB sintética del SHA final pendientes. No usar producción para ejecutar este fixture: crea pedidos y pagos sintéticos exclusivamente en el entorno de integración.

## Entrega y reversión

Revisión independiente, CI exacta, integración protegida y Guardian, respaldo verificado y archivo de origen idéntico antes de instalación mínima. No ejecutar un pago real para certificar. Reversión: restaurar class-cvd-payouts.php cuyo hash sea6a32ea…; no hay migración ni cambios de datos. Cero costo y sin reinicios. PR334 ya instalado por separado: Registro Maestro7257824966; no sobrescribir class-cvd-programa.php ni instalar Core completo con PR328 pendiente.
