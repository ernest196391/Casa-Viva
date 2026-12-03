# Pa'llá · descarga de la app Android (Core 3.14.177)

- El archivo NO va en git. Vive en el host WordPress: `public_html/descargas/Palla.apk` → https://casaviva.company/descargas/Palla.apk
- Es `palla-1.4.apk` (el mismo que se mandó al grupo «Mensajerías CASA Viva»), sha256 `ebe2a840200fb56393630e0b2b8153da43b54aa82b02207b45a63b906da9fb22`, 806 002 bytes. Servido como `application/vnd.android.package-archive`.
- Copia de origen en el VPS: `/root/archivos/palla/palla-1.4.apk` (VivaBot la usa si alguien pide el archivo).
- `/palla/guia`: el botón de práctica se cambió por «Descargar la app (Android)» ({{D}} en `assets/palla/guia.html`). `/palla/?practica=1` sigue funcionando, pero ya no se enlaza.
- Para subir una versión nueva: copiar el APK nuevo sobre `descargas/Palla.apk` y actualizar este sha256 y el tamaño («0,8 MB») en `guia.html`.
