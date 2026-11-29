# Fecha efectiva al pasar una recogida a mensajería

Base b8c719b4a589f55864bf79b030c886ec9ab8a542. Se conserva Core328/334/335.

La petición «mañana» se copiaba a una nota, pero CVD_Bot_Delivery_Change no actualizaba _cvd_delivery_date ni la franja antes de repartir. El vale podía representar un día distinto del solicitado.

La ruta existente reutiliza CVD_Delivery_When::from_voucher, valida el dato también en dry y guarda fecha/franja canónica y espejo de formulario antes de dispatch_new_order. Una fecha ilegible o fuera de rango devuelve invalid_when sin mutar el pedido. Una petición sin when no inventa otra fecha. Propietaria, estados, tarifa y dry mantienen sus verificaciones. No se añaden endpoints, permisos, modelos ni colas.

23/23 comprobaciones ejecutadas por PHP8.2.36 CLI del hosting sobre archivos temporales privados, sin cargar WordPress ni acceder a la base productiva. Se ejecutaron las clases candidatas reales con dependencias de WordPress simuladas: mañana/franja, cotización sin efectos, datos inválidos/fuera de rango, otra propietaria, ausencia de fecha y fecha guardada antes del despacho. Prueba agregada al workflow existente. PHP local no disponible en el entorno de esta continuación.

Estado: candidato sin instalar; requiere CI exacta, revisión, integración protegida y Guardian antes de despliegue mínimo con preimagen/CAS. No confundir este PR con la corrección operativa individual autorizada, que usa los servicios ya instalados y guarda la fecha explícita antes de cambiar a domicilio. Reversión de código: archivo original respaldado; no borrar fecha de pedidos válidos al revertir código.

La solicitud de recepción parcial conserva backlog propio. No cambia productos, existencias, comisiones ni cobros con este candidato. Costo adicional cero.
