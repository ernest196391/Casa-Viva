# CV-MOBILE-001 — Control OS instalable en Android (PWA)

Revisión Work: la confirmación de una instrucción conserva el borrador del otro formulario y cualquier texto nuevo escrito durante la espera. La guarda de doble toque es local a una página: un POST con respuesta perdida todavía requiere comprobar el registro antes de reenviar; no hay idempotencia durable del endpoint certificada.

Estado: implementado en la rama `cv-mobile-001-pwa`. **No desplegado.** Requiere revisión
independiente y certificación antes de usar la acción `deploy_control_web` existente.

## Qué cambia

Todo vive dentro de los tres archivos que ya despliega `action_deploy_control_web`
(`scripts/ops/control-web/index.php`, `app.js`, `style.css`). No hay archivos nuevos en
`/control/`, ni otra app, base de datos, autenticación, puente o Gateway.

| Pieza | Dónde | Notas |
|---|---|---|
| Manifest | `index.php?action=pwa-manifest` | `Control OS Casa Viva`, `standalone`, `scope ./`, iconos 192/512 y maskable 512. |
| Iconos PNG | `index.php?action=pwa-icon&size=192\|512\|maskable-512` | Incrustados en base64 entre `CV-PWA-ICONS`. Se regeneran con `python3 scripts/ops/tools/control-pwa-icons.py --write`. |
| Service worker | `index.php?action=pwa-sw` | Alcance `/control/`. Versión = hash de `app.js`+`style.css`+`index.php`. |
| Registro del SW | final de `app.js` | Solo en contexto seguro (HTTPS). |
| Pantalla **HOY** | vista `home` de `index.php` + `renderHoy()` en `app.js` | Servicios, tareas en ejecución, incidencias, aprobaciones, resultados de agentes, instrucción, enlace al Registro Maestro. |

Los recursos `pwa-*` se responden **antes** de la comprobación de sesión porque no contienen
datos privados (Chrome descarga el manifest e iconos sin sesión). Solo aceptan `GET`.
El resto de acciones (`state`, `task`, `decision`, y `gateway-status` del PR #331) siguen
detrás de la autenticación y permisos existentes de WordPress (usuarios 1 y 14).

## Política del service worker (segura por diseño)

- Solo guarda `/control/style.css` y `/control/app.js` (con o sin `?v=`), si la respuesta es
  200, del mismo origen, sin redirección, con tipo CSS/JS y sin `private`/`no-store`.
- **Nunca** intercepta ni guarda: `?action=` (estado, tareas, decisiones, gateway, el propio
  SW), JSON, otras rutas, peticiones que no sean GET ni otros orígenes.
- La página `/control/` (autenticada, con nonce y nombre del usuario) va siempre a la red. Sin
  conexión se muestra una página genérica “Sin conexión” generada por el SW, sin datos.
- Caché versionada `cv-control-shell-<hash>`; al activar se borran las versiones antiguas.
- `app.js` no usa `localStorage`, `sessionStorage` ni `indexedDB`.

## HOY: actualización y datos desactualizados

- Usa exclusivamente `?action=state` (el snapshot que ya produce `control-os-sync.py`).
- Refresco cada 15 s solo con la pantalla visible; al volver a la app o recuperar la red,
  refresca al momento. Ahorra batería y datos en teléfonos como el Redmi 9A.
- Indicador “Estado hace N min” y aviso rojo si el snapshot supera 3 minutos (mismo umbral que
  `fresh()` y `cv_control_approval_linked`). Con datos viejos, servicios = “Sin estado reciente”.
- La instrucción en lenguaje natural usa el mismo endpoint (`?action=task`, nonce, cola
  `requests.jsonl`) mediante una función única `submitTask()`. Solo aparece con permiso de
  escritura (Ernesto). No ejecuta ni despliega nada por sí sola. Una sola petición en vuelo
  (botones deshabilitados y guarda compartida con el asistente); el texto se conserva hasta que
  el servidor confirma la recepción; el error o la confirmación se ven en HOY (`#hoy-feedback`).
  Si no se puede confirmar la recepción, el texto sigue ahí y se pide revisar la lista antes de
  reenviar (el servidor no deduplica: un reenvío explícito crea otra solicitud).
- Sincronización: se evalúa con `control_sync.at` propio y con la vigencia del snapshot
  principal; los diagnósticos recientes del VPS (`infrastructure.json`) no la validan. Sin
  evidencia propia vigente se muestra «Sin estado reciente» o «Sin comprobar», nunca verde.
- Sin frameworks, imágenes ni fuentes externas: ~5 KB extra de JS y ~2 KB de CSS.

## Pruebas

```bash
php -l scripts/ops/control-web/index.php
php scripts/ops/tests/control-web-access.php     # existentes, sin cambios
php scripts/ops/tests/control-pwa.test.php       # manifest, iconos, frontera pública
node scripts/ops/tests/control-pwa-sw.test.mjs   # SW real con dobles de red/caché + contrato HOY
node scripts/ops/tests/control-pwa-hoy.test.mjs  # app.js real: envío de HOY y vigencia de Sincronización
node --check scripts/ops/control-web/app.js
```

Añadidas al job `validate` de `.github/workflows/validate.yml`.

## Instalar en Android (después del despliegue certificado)

1. Abrir `https://casaviva.company/control/` en Chrome e iniciar sesión.
2. Menú ⋮ → **Instalar aplicación** (o “Añadir a pantalla de inicio”).
3. Se abre como app independiente en la pantalla **Hoy**.

## Pendiente

- Revisión independiente y certificación (Engineering Guardian).
- Despliegue con la acción existente `deploy_control_web` y un SHA aprobado.
- Prueba en un Redmi 9A real tras el despliegue.
- Notificaciones push: fuera de alcance (requerirían otro servicio y claves).
