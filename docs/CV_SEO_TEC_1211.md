# CV-SEO-TEC — arreglos SEO técnicos de la auditoría de CV-02 (11-dic-2026)

Pedido por CV-02 (bot Catálogo y SEO), auditoría `auditoria-seo-2026-12-11.md`. Ernesto autorizó el 11-dic a las 22:59 (hora de Cuba): los arreglos de código van por PR y él lo aprueba. **No fusionado, no desplegado, producción intacta.**

No hay plugin de SEO (ni Yoast ni Rank Math). robots.txt es el virtual de WordPress (+ reglas de WooCommerce) y el sitemap es el de WordPress (`wp-sitemap.xml`). Todo va en el plugin, sin tocar el tema `casa-viva-storefront` (no está en git).

## Qué hace (`includes/class-cvd-seo-tecnico.php` + cuentas puras en `class-cvd-seo-tecnico-math.php`)
1. **Canonical** a sí misma en /tienda/, /tienda/page/N/, categorías y etiquetas, sin `?orderby`, `?filter_*` ni otros parámetros. La portada sigue con la de CVD_Launch_Polish; fichas y páginas con la de WordPress.
2. **H1 de la ficha** = `_cvd_seo_h1` si existe, si no el nombre. Sustituye a `woocommerce_template_single_title` (mismo hueco, mismas clases): un solo H1.
3. **/llms.txt** desde `data/llms.txt` (propuesta de CV-02) o la opción `cvd_llms_txt` si se rellena. **robots.txt**: el grupo `*` añade `/carrito/`, `/finalizar-compra/`, `/mi-cuenta/`, `/*?s=`, `/*?orderby=`; grupos con `Allow: /` para GPTBot, OAI-SearchBot, PerplexityBot y Google-Extended (repiten las rutas bloqueadas, porque un bot con grupo propio ignora el `*`); se conserva `Sitemap: …/wp-sitemap.xml` y se añade `…/sitemap-imagenes.xml`.
4. **Sitemap**: fuera y con `noindex, follow` carrito, finalizar compra, mi cuenta (por ID de WooCommerce y por slug), area-gestoras, registro-gestora, registro-mensajero, area-mensajeros, seguimiento y también `vales` (panel interno, mismo caso). Categorías con `lastmod` (último producto cambiado); productos ya lo traían. **/sitemap-imagenes.xml**: hasta 5 fotos por producto publicado (caché 6 h).
5. **Product**: `brand` (texto → Brand), `model`, `mpn` desde `_cvd_schema_extra` (acepta también `marca`/`modelo`), `gtin` solo si es válido (8/12/13/14 cifras, de `_cvd_schema_extra` o el GTIN de WooCommerce). Sin `aggregateRating`/`review` si el producto no tiene reseñas reales.
6. **Portada**: un @graph con Organization + Store (LocalBusiness, areaServed La Habana, dirección y punto del mapa que ya existían) + WebSite con SearchAction (`/?s=…&post_type=product`). Sustituye al Store suelto de la portada (CVD_Site_Privacy lo sigue poniendo en «Cómo llegar» y «Cómo comprar»). Los datos del negocio salen de la opción `cvd_seo_negocio`: **vacía por defecto, nada inventado, lo vacío no sale**. Las 141 fotos de las filas de portada tenían `alt=""`: ahora llevan el alt de la foto o, si falta, el nombre del producto.
7. **Categorías**: texto largo del término (`_cvd_texto_largo`, HTML) debajo de los productos (solo página 1); CollectionPage + BreadcrumbList + ItemList; título «{Categoría} en La Habana: precios y entrega a domicilio» o el propio `_cvd_seo_title_categoria`. Categorías con 0 productos: fuera de menús, widget y subcategorías de la tienda, y con noindex (no se borran).
8. **Blog**: los H1 del contenido de la página Blog y de las entradas pasan a H2 (el tema ya pinta el H1). Meta description (`_cvd_meta_description` → extracto → texto) y Article en entradas.
9. **Migas visibles** en ficha (mismas que el BreadcrumbList que ya había: `CVD_Site_Privacy::product_trail`) y en categorías. Los productos relacionados ya salían: sin cambios.

## Datos que rellena Ernesto (opción `cvd_seo_negocio`, JSON)
```
wp option update cvd_seo_negocio '{"telefono":"","email":"","horario":["Mo-Sa 09:00-17:00"],"redes":["https://…"],"logo":"https://…","precios":"$$"}' --format=json
```
Claves: nombre, telefono, email, horario (formato schema.org openingHours), redes (solo https), logo, zona (por defecto La Habana), precios. Sin rellenar, se usa el icono del sitio como logo y no sale teléfono, horario ni redes.

## Pruebas
`php wordpress/casa-viva-dropship-core/tests/seo-tecnico.test.php` → 81/81 (canonical, H1, robots, páginas privadas, sitemap de imágenes, schema de producto sin AggregateRating, portada con vacíos omitidos, categorías, blog, migas). En CI: paso «Validar SEO técnico» de validate.yml.

## Despliegue (solo cuando Ernesto apruebe)
Subir los 5 archivos del plugin (`casa-viva-dropship-core.php`, `includes/class-cvd-seo-tecnico.php`, `includes/class-cvd-seo-tecnico-math.php`, `includes/class-cvd-site-privacy.php`, `includes/class-cvd-home-rails.php`) y `data/llms.txt` sobre el plugin en vivo, con copia previa; purgar la caché de LiteSpeed. Verificar: /robots.txt, /llms.txt, /sitemap-imagenes.xml, canonical en /tienda/?orderby=price, H1 de una ficha con `_cvd_seo_h1`, un solo H1 en /blog/, JSON-LD de la portada en el Rich Results Test. Reversión: restaurar los archivos de la copia.
