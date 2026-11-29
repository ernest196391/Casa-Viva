# CV-INC-CAT-001 — foto de variación y aviso (29-nov-2026)

## Alcance verificable

Continúa PR328 existente; claim Registro Maestro7258661701. Actor: dependienta y mensajero que preparan/entregan una línea de pedido autorizada. Si product_id/variation_id no corresponden al producto resuelto, o la variación carece de foto propia, no usar la imagen heredada del padre. Mantener cantidades/precios del pedido y mostrar aviso antes de preparar. Permisos REST, asignaciones, stock, costos, comisiones y pagos no cambian. WooCommerce sigue siendo autoridad; contrato NEXO v0 consultado.

photo_url usa get_image_id('edit') para variaciones y comprueba ambos IDs/padre. Sales y BotBridge consumen la misma función. BotBridge adjunta el aviso a itemLines; no cambia el contrato de images ni envía una imagen sustituta. Sales muestra aviso en móvil sin imagen rota. La versión de sales.js cambia de CVD_VERSION-252 a CVD_VERSION-252-cat001 para invalidar caché sin instalar Core completo ni sobrescribir hotfixes334/335. Los pedidos ya guardados o vales ya enviados no se reescriben.

## Evidencia previa a revisión

- PHP real8.2 en carpeta privada fuera de public_html por SSH existente: lint de dos clases y26/26 casos. Fixtures cargan clases reales con productos/pedidos simulados, sin WordPress/DB/red. Incluyen foto propia, herencia bloqueada, producto borrado, padre/ID incorrecto, simple correcto, cantidades/precios, métodos reales images y verified_item_lines, sin mutación, vacío compatible.
- Node:27/27 pruebas del renderizador productLinks real (foto, color, escape, aviso solo al faltar imagen y payload antiguo).
- Consumidor VivaBot productLines real del blob884c470b12083a226909d5180ca46316ae7b239e:3/3 comprobaciones de preservación de aviso y compatibilidad. dispatch usa únicamente images retornadas por Core; no sustituye con foto de catálogo.
- Auditoría productiva SOLO SELECT en transacción READ ONLY,29-nov16:11:35Z:1179 productos no eliminados (incluye no publicados),292 variaciones,19 sin foto propia,0 padres inválidos,0 adjuntos de imagen inexistentes,0 SKU duplicados.938 líneas históricas:0 relaciones product_id/variation_id inválidas o variantes ausentes;25 líneas con variante actualmente sin foto propia. Estos25 casos no certifican qué foto se envió originalmente.
- No certifica visualmente que cada foto propia corresponda a su color. No deducir que0IDs inválidos descarta fotografías mal asignadas. Detalle privado conserva IDs y resultados; ningún dato de clientes publicado.

## Migración y vigencia

scripts/catalog/biznecubano-sync.php conserva identidad por SKU BC derivado del ID de imagen de origen; productos existentes se buscan por SKU. No es evidencia de identidad semántica correcta en todas las importaciones. Las variantes de color se crean/sincronizan por atributo, pero esta ruta no asigna foto propia a cada variante nueva: sin foto propia debe prevalecer advertencia, nunca inventar una asociación. No se ejecutó sync apply, ni se renombró/unió producto alguno.

CVD_Catalog_Version ya observa guardado de producto/variación y stock, sube versión y cambia el padre; GET cambios es no-store. La corrección de vales se calcula al leer la línea y no depende del caché de catálogo del bot. No se modifica masivamente la versión ni se reenvían vales históricos.

## Entrega y reversión

Pendientes: CI del HEAD final, revisión independiente, merge protegido y Guardian; no instalado todavía. Instalar solo cuatro archivos runtime con preimagen/hash y respaldo privado: order-lines.php, bot-bridge.php, sales.php y assets/sales.js. Conservar programa79762589… y payouts0f6d4830…. Verificar lector real y recurso JS con versión nueva antes de cerrar. Revertir esas cuatro preimágenes si falla; sin migración ni cambios financieros. Issue327 permanece abierto para identidad semántica/migración y fotos faltantes hasta reconciliarlas con evidencia.
