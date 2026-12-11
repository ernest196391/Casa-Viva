# Zonas de mensajería: tarifa, «zona mal puesta» y pago del mensajero

Decisiones de Ernesto del 11-dic-2026 (caso #7411, aviso de Pedri). Código: `includes/class-cvd-zona-dudosa.php`.

## Tarifas
- **Boyeros · Miraflores Nuevos = 3.500 CUP**, con fila propia en `data/shipping-rates.csv` (y en la opción `cvd_shipping_rates` de la web).
- Boyeros · Miraflores Viejos = 2.800 CUP (sin cambios).
- Ya no hay alias silencioso «Miraflores nuevo(s)» → «Miraflores Viejos». Quedan solo `miraflores` y `miraflores viejo` → Viejos (`CVD_Shipping_Rates::ZONE_ALIASES`).
- Si se sube `CVD_Shipping_Rates::VERSION`, `install_defaults()` recarga el CSV: la fila ya está en él.

## Regla de pago (opción `cvd_zona_pago_regla`)
1. **El mensajero cobra siempre la zona real** del pedido, no la que quedó mal puesta.
2. **Casa Viva cubre la diferencia la primera vez** que una gestora pone mal una zona (ventana de 90 días).
3. **Si la gestora repite** (ya tiene una zona mal puesta confirmada en los últimos 90 días), la diferencia se **descuenta de su comisión**. Lo decide Operaciones al revisar.
4. Al cliente solo se le cobra más si se avisa antes de salir y lo acepta.
5. El código **nunca mueve dinero**: solo avisa, deja el texto de la regla aplicable y registra. Pagar o descontar lo hace Operaciones a mano.

## Flujo «Zona mal puesta»
1. El mensajero toca **📍 Zona mal puesta** en su tarjeta de carrera, escribe la zona real y (si quiere) un comentario. Se guarda en el pedido (`_cvd_zona_reporte`), con nota y sin cambiar tarifa ni ganancia. Un solo reporte abierto por pedido.
2. Cada 5 min un cron del VPS lee `GET /bot/zona-reportes` y crea una **alerta urgente** para Operaciones en `/root/supervisor/alertas-niveles.json` (clave `evt:zona-mal-puesta-<pedido>-<n>`). No manda WhatsApp.
3. Operaciones revisa: mira la dirección, la tabla, y decide. Cierra con `POST /bot/zona-reportes/{pedido}/revisado {confirmada, nota}` (o corrigiendo el reparto en `/vales/`, que cierra el reporte como confirmado). Confirmada = cuenta para «repite».
4. El ajuste de dinero se **anota** con `CVD_Zona_Dudosa::log_adjustment()` (opción `cvd_ajustes_mensajeros` y meta del pedido): sin asiento en `cvd_messenger_ledger`.
5. El panel `/vales/` muestra «Zona reportada por el mensajero» mientras haya un reporte abierto.

## Aviso «zona dudosa» y resumen diario
- `/vales/` y el vale del bot muestran «La dirección dice X pero se cobró Y» (reglas variante/otro reparto). Interruptor: opción `cvd_zona_dudosa = no`.
- `GET /bot/zonas-dudosas?days=1` devuelve los pedidos del día con aviso y los reportes abiertos. El cron del VPS de las **8:20 (hora de Cuba)** lo guarda en un log y en la cola de alertas (nivel resumen). No envía mensajes.

## Registro de ajustes a mensajeros (11-dic)
- #7411 · Pedri (usuario 44): **+700 CUP** (Miraflores Nuevos 3.500 en vez de 2.800). Estado «registrado», sin mover dinero.
