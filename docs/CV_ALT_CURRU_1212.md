# CV-ALT-CURRU — alts pisados en productos de Kevin y alt de Curru (12-dic-2026)

**No fusionado, no desplegado.** Necesita la aprobación explícita de Ernesto.

## Causa de los alts reescritos
- Script: VPS `/root/kevin-agotados-1212/retoque.mjs` («Retoque tras publicar: título sin guiones colgando y alt de las fotos = nombre limpio»). Lo lanzó `fin.sh` al terminar la publicación de Kevin; acabó el 12-dic a la 01:00:23 (hora de Cuba, -04:00). Retocó 351 productos.
- Qué hace: `PUT /wp-json/wc/v3/products/<id>` con `images[].alt` = nombre del producto (primera foto) o «nombre – foto N» (las demás). WooCommerce `set_product_images()` hace `update_post_meta( ..., '_wp_attachment_image_alt', ... )`.
- Prueba: en `retoque.jsonl`, la entrada de 8126 guarda como «antes» los alts descriptivos de CV-02 («Soporte magnético con un iPhone y la lista de compatibilidad», …). La copia de CV-02 de las 02:26 (`~/backups-cv/seo-auto/2026-12-12/alts-8126.json`) guarda «… – foto 2/3/4».
- Ahora: no hay proceso retoque en marcha, ni cron, pm2 ni timer que lo lance. Es una ejecución única, ya terminada. Volvería a pisar solo si alguien lo relanza y borra `retoque.jsonl`.
- El script no está en ningún repositorio.

## Arreglo en el PR
- `includes/class-cvd-alt-protegido.php`: filtro `update_post_metadata`. En peticiones REST, si la foto ya tiene un alt no vacío y llega otro distinto, se conserva el que había. Si está vacío, se rellena. Fuera de REST (wp-admin, scripts de CV-02, restaurar versiones) no cambia nada.
- `includes/class-cvd-contextual-assistant.php`: la foto de Curru (botón «Ayuda» y cabecera del asistente) lleva alt «Curru, asistente de Casa Viva».
- Pruebas: `tests/alt-protegido.test.php` (13/13), en CI validate.yml.

## Despliegue futuro (solo con aprobación)
Subir `casa-viva-dropship-core.php`, `includes/class-cvd-alt-protegido.php` y `includes/class-cvd-contextual-assistant.php` partiendo de lo que haya en vivo (comparar antes), con copia previa y purga de LiteSpeed.
