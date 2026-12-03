# Videos de Pa'llá: cómo publicarlos (Core 3.14.175)

Diez videos de 1 minuto (vertical 720×1280, ~1,2 MB cada uno, voz femenina y subtítulos). Todo ocurre en modo práctica con datos inventados; los pasos fuera de la app llevan la etiqueta «Ejemplo».

## Qué cambia este PR (solo contenido)
- `/palla/guia`: sección «Míralo en video» con un bloque por video (`#v01` … `#v10`). Cada bloque trae una frase que arregla el problema + el video. **Si el archivo no está subido, el bloque sale solo con el texto** (no se rompe nada).
- Bienvenida del mensajero (`CVD_Aprende::steps('mensajero')`): sustituye `tutorial-mensajero` (video de gestoras sobre elegir mensajero) por `palla-01-como-entrar` y `palla-02-suena-una-carrera`. Los ids coinciden con los que usa VivaBot (`known_ids()`).
- Hora de recogida del mensajero en la tarjeta: por defecto 5:00 p. m. (antes 4:00). Alternativa sin código: `wp option update cvd_tarjeta_recogida_horas "de 10:00 a. m. a 5:00 p. m."`. La recogida del cliente (catálogo automático) NO cambia: 4:00 p. m.
- Versión 3.14.175.

## Subir los videos (a mano, después de fusionar o antes: da igual)
Archivos listos en la caja: `/workspace/palla-videos/publicar/web/` (`palla-NN-slug.mp4` + `palla-NN.jpg` de póster).

```bash
# desde la caja (WP está en Hostinger; clave y puerto del acceso existente)
ssh -i ~/.ssh/casa-viva-web -p 65002 u824654880@88.223.85.72 'mkdir -p ~/domains/casaviva.company/public_html/wp-content/uploads/palla'
scp -i ~/.ssh/casa-viva-web -P 65002 /workspace/palla-videos/publicar/web/* \
  u824654880@88.223.85.72:~/domains/casaviva.company/public_html/wp-content/uploads/palla/
# comprobar: debe dar 200 y video/mp4
curl -sI https://casaviva.company/wp-content/uploads/palla/palla-01-como-entrar.mp4 | head -5
```
Van en `uploads/` (fuera del plugin) para que una actualización del plugin no los borre.

## Orden
1. Fusionar este PR y desplegar Core 3.14.175 como siempre (o subir los videos antes).
2. Subir los videos (arriba).
3. Abrir `https://casaviva.company/palla/guia#v09` en el teléfono: debe saltar a «No me suena» y reproducir.
4. Después, el PR de VivaBot (su runbook está en ese PR).

## Rollback
- Videos: `rm ~/domains/casaviva.company/public_html/wp-content/uploads/palla/*` → la guía vuelve a salir solo con texto.
- Código: volver a Core 3.14.174 (revertir el PR / reinstalar el zip anterior).
- Hora de recogida: `wp option delete cvd_tarjeta_recogida_horas` (usa el valor por defecto del código).

## Pendiente de Ernesto (ver README de los videos)
La app no tiene dónde escribir «otra cantidad»: el mensajero entrega y lo avisa por WhatsApp. Quizá una «nota al entregar» más adelante. La lista de «Problema» aún trae «Solo quiso una parte» y «Lo devuelve», que ahora se atienden entregando y avisando.
