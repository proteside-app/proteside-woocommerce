# Proteside para WooCommerce

> [English](README.md) · [Português (Brasil)](README.pt-BR.md)

**Descarga:** el paquete para instalar está adjunto a la [versión más reciente](https://github.com/proteside-app/proteside-woocommerce/releases/latest). Este repositorio lo publica el equipo de Proteside solo para descarga y no acepta contribuciones. Dudas: [team@proteside.com](mailto:team@proteside.com).

Plugin de WordPress/WooCommerce que carga la protección client-side de checkout de **Proteside**
(PCI DSS 4.0, requisitos 6.4.3 y 11.6.1) en tus páginas de pago usando tu clave pública del SDK.

- Versión del plugin: **1.1.4** · bootstrapper incluido: **1.1.3**
- Requiere WordPress 6.7+, PHP 7.4+, WooCommerce 7.1+ (probado hasta WP 7.2 / WC 11.4)
- Licencia: GPLv2 o posterior

## Qué hace

Proteside es un servicio de seguridad client-side que vigila tu checkout **en el navegador del
comprador** frente a e-skimming / Magecart, manipulación del pago (Pix, tarjeta, cripto), inyección de
scripts maliciosos, secuestro de formularios y fraude por overlay. Este plugin reproduce la instalación
canónica del dashboard de Proteside en las páginas que elijas:

```html
<!-- Proteside Start -->
<script data-cfasync="false" data-no-optimize="1" data-nowprocket data-pagespeed-no-defer>/* bootstrapper 1.1.3, inline, síncrono (+ config inline opcional) */</script>
<script async src="https://cdn.proteside.com/v1/shield.js" data-key="pk_live_…" data-api="https://app.proteside.com/api/sdk"></script>
<!-- Proteside End -->
```

1. El **bootstrapper** viene en el paquete del plugin (nunca se descarga de la CDN en tiempo de
   ejecución), impreso inline y de forma síncrona como primer script del `<head>`.
2. **shield.js** se carga `async` desde la CDN de Proteside con `data-key` y `data-api`
   (más el `data-calibration` opcional). No existen otros atributos.
3. El plugin solo inyecta cuando tu suscripción está **habilitada** (comprobado en el servidor y cacheado).

## Requisitos

- Una cuenta de Proteside y su clave pública del SDK (`pk_live_` + 32 caracteres hexadecimales), en
  **Dashboard → Configuración → Páginas y Dominios**. ¿Aún no tienes? Mira <https://app.proteside.com/plans>.
- WooCommerce activo (sin él el plugin sigue funcionando para la página de inicio de sesión y las URLs personalizadas).

## Instalación

1. Instala y activa WooCommerce.
2. Sube la carpeta `proteside-for-woocommerce` a `wp-content/plugins/` (o instala el zip) y actívala.
3. Ve a **WooCommerce → Proteside**.
4. Pega tu clave del SDK y pulsa **Guardar cambios**. El plugin la valida al instante y muestra el estado
   de la conexión.
5. Mantén las páginas predeterminadas o ajústalas. Listo.
6. Verifica: abre tu checkout y ejecuta `Proteside.getStatus()` en la consola del navegador —
   `installationOrderValid` debe ser `true`.

## Configuración

### Estado de la conexión
Activo · Período de gracia · Suspendido · Inactivo · Clave inválida · Error de conexión · Aún no verificado.
**Verificar estado** revalida a demanda (y actualiza las reglas inline).

### Dónde cargar la protección
Detección con las conditional tags de WooCommerce (funciona con slugs traducidos/personalizados y con el
checkout clásico o por bloques), nunca por URL:

| Objetivo | Predeterminado | Mecanismo |
| --- | --- | --- |
| Checkout (todos los pasos) | activado | `is_checkout()` / bloque `woocommerce/checkout` |
| Página de pago del pedido | activado | `is_wc_endpoint_url( 'order-pay' )` |
| Confirmación del pedido (gracias) | activado | `is_order_received_page()` |
| Carrito | desactivado | `is_cart()` / bloque `woocommerce/cart` |
| Tienda y páginas de producto | desactivado | `is_shop()`, `is_product()`, categorías, etiquetas |
| Mi cuenta | desactivado | `is_account_page()` |
| Página de inicio de sesión | desactivado | `wp-login.php` (`login_head`) |
| Toda la tienda | desactivado | cualquier página de WooCommerce |
| Patrones de URL personalizados | — | uno por línea, `*` como comodín, comparado con la ruta |

### Opciones
- **Canal de release** — *Seguir el dashboard (recomendado)* usa el `channel` que devuelve
  `GET /api/sdk/config`; *stable* → `/v1/shield.js` (caché CDN 1 h); *latest* → `/v1/latest/shield.js`
  (caché 5 min). No existen URLs con versión.
- **Incluir reglas de bloqueo en la página (config inline)** — activado por defecto. Tus reglas activas
  y los contenedores GTM permitidos se copian al bootstrapper como
  `window.__PROTE_INLINE__={"rules":[…],"gtm":[…]};` **dentro del mismo `<script>`**, para que el bloqueo
  empiece desde el primer byte. Se actualiza en cada verificación de estado. No se emite nada cuando las
  dos listas están vacías.
- **Verificar estado cada** — 6 / 12 (predeterminado) / 24 horas (WP-Cron).

### Avanzado
- **Primera posición estricta (output buffering)** — desactivado por defecto. Cuando está activado y la
  página aplica, el plugin almacena la salida en un búfer desde `template_redirect` e inserta las dos
  etiquetas justo después de la apertura de `<head …>` (primera aparición), antes de cualquier cosa que
  el tema o un plugin impriman antes de `wp_head`. La ruta predeterminada `wp_head`/enqueue se silencia en
  ese modo, sin duplicar nada.
- **Calibración (segundos)** — 10–120, solo se usa cuando la configuración remota no puede cargarse.

### Diagnóstico
Decisión de la protección, páginas objetivo, versión del bootstrapper incluido, reglas inline /
contenedores GTM (y cuándo se actualizaron), canal de release en uso + URL del shield, modo de inyección,
hash CSP del script inline exactamente como se emite, pista de verificación, último mensaje de la API.

## Cómo funciona la decisión de habilitación

`GET /api/sdk/status` se llama **solo en el servidor**: al guardar la clave, en el cron y en
**Verificar estado**. Timeout de 5 s. Solo HTTP 200 y 401 cambian la decisión:

| Última respuesta definitiva | API ahora | ¿Inyecta? |
| --- | --- | --- |
| `active` / `grace` | OK | sí (en grace, aviso de pago) |
| `suspended` / `inactive` / `invalid` | OK | no |
| nunca validó | no disponible | no (fail-closed) |
| `active`/`grace`, último éxito ≤ 48 h | no disponible | sí (tolerancia) |
| `active`/`grace`, último éxito > 48 h | no disponible | no |

`domainMismatch: true` es solo un aviso ("la clave pertenece a otro dominio"); nunca bloquea.

## Orden de instalación

El bootstrapper registra cuántos scripts se ejecutaron antes que él. Si cualquier `<script>` (inline o
externo) va antes, el SDK emite `INSTALLATION_ORDER_WARNING` y `Proteside.getStatus().installationOrderValid`
queda en `false`; la protección continúa, con cobertura parcial. `wp_head` prioridad 1 basta para la
mayoría de los temas; si no, activa **Primera posición estricta**. Nunca instales Proteside mediante
Google Tag Manager — si la tienda usa GTM, Proteside va **antes**.

Checkouts SPA: llama a `Proteside.pageChanged(path)` cuando cambie la ruta.

## Content-Security-Policy

Si tu sitio envía CSP:

- `script-src`: hash o nonce para el bootstrapper inline (el `sha256-…` exacto aparece en Diagnóstico;
  sin config inline es `sha256-t2ypUgwBPt6N82k2gXq5D5ZHIdxOXxhj6ZISJatVbg8=`) o `'unsafe-inline'`,
  más `https://cdn.proteside.com`;
- `connect-src`: `https://app.proteside.com`, `https://cdn.proteside.com` (el SDK calcula el hash de los scripts externos, incluido el suyo) y `'self'`.

## Servicios externos / datos enviados

| Cuándo | Endpoint | Datos |
| --- | --- | --- |
| Guardar clave, cron (6/12/24 h), Verificar estado | `GET https://app.proteside.com/api/sdk/status` | clave del SDK, URL de la tienda (`site`), `platform=woocommerce`, `version` del plugin; User-Agent `Proteside-WooCommerce/<versión>; <site>` |
| Mismo ciclo, cuando está habilitado | `GET https://app.proteside.com/api/sdk/config` | clave del SDK — devuelve reglas activas, contenedores GTM permitidos, canal |
| Navegador del visitante, páginas seleccionadas | `https://cdn.proteside.com/v1/shield.js` (o `/v1/latest/`) | descarga del SDK; el SDK envía después telemetría de seguridad a `https://app.proteside.com/api/sdk/events` |

El plugin en sí no envía datos personales ni de visitantes. La clave `pk_` es pública por diseño; el
plugin no guarda ningún secreto. Términos: <https://proteside.com/termos> · Privacidad: <https://proteside.com/privacidade>.
Como propietario de la tienda, eres responsable de informar a los visitantes según RGPD / LGPD.

## Limitaciones

- Sin sello: el SDK ya no renderiza ninguno. Copia el snippet estático del sello desde tu dashboard
  (Configuración → Tienda) a tu tema si lo quieres.
- El modo estricto depende del output buffering de PHP; un plugin que vacíe o descarte búferes antes de
  tiempo puede anularlo (la ruta predeterminada vuelve a aplicarse en la siguiente solicitud).
- Los patrones de URL personalizados solo miran la ruta de la solicitud; no ven el estado de WooCommerce.

## Desarrollo

```bash
# run from the package root (the installable plugin lives in proteside-for-woocommerce/)
php -l proteside-for-woocommerce/includes/*.php proteside-for-woocommerce/proteside-for-woocommerce.php proteside-for-woocommerce/uninstall.php
php tests/snippet-test.php && php tests/license-test.php && php tests/injector-test.php && php tests/settings-test.php
python3 tools/make-pot.py                    # regenera translations/*.pot
msgfmt --check -o /dev/null translations/proteside-for-woocommerce-es_ES.po   # valida una traducción
node --check proteside-for-woocommerce/assets/js/admin.js
```

Las traducciones no van dentro del plugin: WordPress.org entrega los paquetes de idioma desde
translate.wordpress.org. Los `translations/*.po` (pt_BR, es_ES) son la fuente para importar allí cuando
el plugin esté publicado.

El código sigue los WordPress coding standards (tabs, condiciones Yoda, escaping, nonces, comprobación
de capabilities) y se mantiene compatible con PHP 7.4.

## FAQ

**¿Mi clave del SDK es secreta?** No — es pública y ya aparece en tu HTML.

**¿Ralentiza la tienda?** Ninguna llamada a Proteside ocurre al renderizar la página; todo se cachea y
se actualiza con WP-Cron. `shield.js` es async; el bootstrapper ocupa ~4 KB inline.

**¿Y si la suscripción caduca?** La siguiente verificación detiene la inyección. En el período de gracia
la protección sigue cargando y el admin muestra un recordatorio.

## Soporte

<team@proteside.com> · Documentación: <https://docs.proteside.com> · Dashboard: <https://app.proteside.com>
