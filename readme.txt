=== Sendu Cotizador de envíos para Chile ===
Contributors: pablosendu
Tags: woocommerce, shipping, chile, sendu, multicourier
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 5.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Quote shipping at the WooCommerce checkout with multiple couriers in Chile, and create work orders (OT) in Sendu.

== Description ==

Official plugin to connect WooCommerce with Sendu, a multicourier logistics service for Chile. It adds the "Sendu" shipping method to the checkout: it quotes rates in real time from several couriers, shows the estimated delivery date, and lets you create and manage logistics work orders from the WordPress admin, manually or automatically, with validations and visual feedback.

The plugin itself is free. A Sendu account is required to use it (it connects to an external service, see below).

== Installation ==

1. Install the plugin from Plugins > Add New (search for "Sendu") or upload the zip, and activate it. WooCommerce must be active.
2. Go to WooCommerce > Settings > Shipping > Sendu and enter the Sendu email and token provided by Sendu for your store.
3. Add the "Sendu" method to your Chile shipping zone(s).
4. Optionally enable manual or automatic work order creation in the same settings screen.

== Frequently Asked Questions ==

= Do I need a Sendu account? =
Yes. The plugin quotes rates and creates work orders through the Sendu API, so it needs the credentials of a Sendu account.

= Is the plugin free? =
Yes, the plugin is free. Sendu's logistics service is billed by Sendu according to your agreement with them.

= Which countries does it support? =
Chile. Destinations are selected by commune (comuna).

= What data leaves my store? =
See the "External services" section above.

= Where can I see the logs? =
In the WordPress admin under Sendu > Logs. They keep the last 5 days.

= What happens to my data if I delete the plugin? =
The log files and the scheduled log cleanup are removed. Your shipping method settings and the order metadata are kept, so nothing is lost if you reinstall it.

== External services ==

This plugin connects to the Sendu API to quote shipping rates and create work orders. Without a Sendu account there are no quotes and no work orders.

* What is sent: the store's Sendu credentials (email and token, set by the store administrator), the destination commune, the weight and dimensions of the cart products and, when a work order is created, the order data needed for delivery (recipient name, address, phone, email and tax ID if the order includes it).
* When: when shipping is calculated at checkout and when a work order is created, manually or automatically.
* Sendu terms and conditions: https://sendu.cl/terminos-y-condiciones/
* Sendu privacy policy: https://sendu.cl/politica-de-privacidad/

The plugin also registers a REST endpoint (`/wp-json/sendu/v1/status-change`) that Sendu calls to report status changes. Requests must be signed with HMAC-SHA256 using the store's Sendu token.

== Logs ==

The plugin keeps a log of its calls to the Sendu API in `wp-content/uploads/sendu-logs/` (web access blocked), with a 5-day retention. It can be viewed under Sendu > Logs.

== Changelog ==

= 5.3 = 21-11-2026
* Fix (seguridad): el webhook `status-change` estaba abierto a cualquier petición. Ahora exige la firma `X-Sendu-Signature` (HMAC-SHA256 del cuerpo con el token de Sendu de la tienda). Importante: Sendu debe enviar esa firma o el webhook responderá 401.
* Fix (seguridad): el log de la API estaba en `wp-content/sendu_logs.log`, accesible por web. Ahora vive en `wp-content/uploads/sendu-logs/` con nombre no adivinable y acceso bloqueado; el archivo antiguo se elimina en la limpieza diaria. Soporte: la nueva ruta se muestra con `sendu_get_log_file()`.
* Fix (seguridad): los endpoints AJAX de creación de OT ahora exigen el permiso `edit_shop_orders`; la pantalla de logs exige `manage_options`; se sanean las entradas `$_POST`/`$_GET`.
* Fix: el logger ya no cambia la zona horaria PHP de todo el sitio. La fecha estimada de entrega calcula explícitamente en America/Santiago.
* Mejora: cabecera del plugin con licencia, versiones mínimas de WordPress/PHP y dependencia de WooCommerce; readme preparado para WordPress.org.

= 5.2 = 20-11-2026
* Fix: la fecha estimada de entrega ya no promete un día antes de lo posible cuando se cotiza en sábado, domingo o feriado. Si la compra cae en un día no hábil, se cuenta como si fuera el siguiente día hábil y desde ahí se suman los días de tránsito y de preparación (antes un sábado se trataba como un viernes). Los días de la semana siguen sin cambios.
* Mejora: la fecha estimada usa la zona horaria de Chile (America/Santiago) de forma explícita y se formatea con `wp_date()`, sin depender de la zona por defecto de PHP.
* Nota: la hora de corte no se maneja en el plugin; Sendu ya la incluye en los días de tránsito que devuelve la API. Limitación conocida: una cotización de fin de semana en la tarde puede mostrar la fecha un día más tarde de lo posible, porque Sendu puede sumarle ese día de corte.

= 5.1 = 01-10-2026
* Mejora: la fecha estimada de entrega pasa a ocupar todo el ancho de la tarjeta, en una fila propia debajo del logo y el precio (que ahora van juntos arriba). Antes, con fechas largas (fin de año, "miércoles 31 de diciembre") el texto se partía en 3 líneas apretado contra el logo, dejando espacio vacío a la derecha.
* Fix: en pantallas de celular (≤480px), la tarjeta de cada courier solo usaba ~191px de los ~263px disponibles. La fila "Envío" de la tabla de totales del checkout quedaba atrapada en un layout de tabla de 2 columnas que no se achicaba del todo; ahora esa fila puntual usa todo el ancho disponible, sin afectar el layout de las filas Subtotal/Total. +72px de ancho real por tarjeta en mobile.

= 5.0 = 25-09-2026
* Fix: el cron diario de limpieza de logs (`sendu_daily_log_cleanup`) nunca quedaba agendado en ninguna instalación. La activación se registraba sobre `includes/support_logic.php` en vez del archivo principal del plugin, por lo que WordPress nunca disparaba ese hook. Efecto real: `wp_content/sendu_logs.log` crecía sin límite (se han visto casos de +19 GB). Ahora se registra correctamente en `plugin-loader.php`, se reintenta en cada carga (`init`) para que las tiendas que ya tenían el plugin instalado queden corregidas solas al actualizar sin reactivar el plugin, y además la activación (reinstalar el plugin) dispara un recorte inmediato del log en vez de esperar a que WP-Cron dispare por su cuenta.
* Fix: si el archivo de logs ya es muy grande (herencia del bug anterior), la limpieza ya no intenta leerlo completo en memoria ni filtrarlo línea a línea (podía agotar la memoria de PHP o no alcanzar a terminar en un ciclo de cron). Archivos de más de 50 MB se recortan directo a los últimos ~20 MB; desde ahí la limpieza diaria vuelve a filtrar con precisión por los 5 días de retención.
* Fix: la pantalla Sendu > Logs también dejó de cargar el archivo completo; ahora lee como máximo los últimos ~20 MB, evitando errores de memoria al abrir la pantalla en tiendas con logs heredados muy grandes.

= 4.12 = 21-09-2026
* Mejora: nuevo diseño de las tarjetas de envío en el checkout. Cada tarjeta muestra a la izquierda el logo del courier y debajo la fecha estimada ("Llega martes 22 sep"), y a la derecha el precio; cuando el envío no tiene costo se muestra una etiqueta verde "Gratis" en vez de texto pegado a la fecha.
* Mejora: el inicio del logo queda alineado con el texto de la fecha. Los 7 logos se recortan a su contenido (sin márgenes transparentes) y cada uno tiene una altura propia según su proporción, para que todos pesen visualmente parecido. Todas las tarjetas miden lo mismo.
* Mejora: los couriers sin logo (por ejemplo Rayo) ahora muestran su nombre en texto en vez de quedar sin identificación.
* Mejora: el contenido de los métodos de envío nativos de WooCommerce (ej. retiro en tienda) se alinea a la izquierda, junto al círculo de selección.
* Se versionan styles.css (1.2.1) y checkout.js (1.0.11) para que los navegadores no usen la versión anterior desde caché.

= 4.11 = 21-09-2026
* Mejora: se agrega el courier 99 Minutos (id 8) al diccionario de couriers y al checkout, con su logo. Antes se registraba "Courier ID 8 no encontrado en el diccionario" y el checkout no mostraba su nombre.
* Mejora: logos de couriers homologados. Bluexpress, Chilexpress y Correos pasan a SVG; Starken, OTS y Home Delivery se actualizan (PNG de mayor resolución). Se versiona checkout.js (1.0.10) para que los navegadores no usen el JS anterior desde caché.

= 4.10 = 21-09-2026
* Fix: la creación manual de órdenes desde el admin enviaba `region_id` fijo en 12 (Magallanes) para todas las comunas, generando una combinación región/comuna inconsistente. Se elimina del payload; el destino se resuelve solo con `comuna_id`, igual que en el flujo automático.
* Mejora: logs más escuetos (de ~105 a ~69 mensajes). Se mantienen los quotation_id, las solicitudes/respuestas a la API de Sendu y los avisos cuando falta un valor y se usa uno por defecto (RUT, comuna, dimensiones, email, courier); se eliminan mensajes de seguimiento de flujo y volcados de configuración.
* Mejora: la pantalla Sendu > Logs ahora se pagina por día (máximo 5 páginas, según la retención de 5 días) con navegación arriba y abajo, en vez de cargar todo el archivo de una vez.

= 4.9 = 15-09-2026
* Fix: corrige casos borde (carrera de sesión en checkout) donde la orden de trabajo se creaba en Sendu con una comuna distinta a la comuna real de envío del pedido. Ahora se guarda la comuna junto al quotation_id en el mismo momento en que se cotiza, y al crear la orden en Sendu se compara contra la comuna real del pedido; si no coinciden, se recotiza automáticamente con los datos reales del pedido antes de enviar la orden.

= 4.8 = 24-08-2026
* Fix: corrige el cálculo de la fecha estimada de entrega para que cuente correctamente los días hábiles, saltando fines de semana y feriados en todo el período de tránsito (antes solo se ajustaba la fecha final si esta caía en día inhábil, ignorando feriados/fines de semana intermedios).
* Mejora: nueva opción "Incluir notas del comprador" (Ajustes > Sendu > Configuración de Sendu). Al activarla, la nota del pedido escrita por el cliente en el checkout se agrega al complemento de dirección enviado a Sendu al crear la orden, separada del resto del complemento por un punto.
* Mejora: se agregan los feriados de Chile hasta el año 2030 a la lista usada para el cálculo de fecha de entrega.

= 4.7 = 04-03-2026
* Mejora: Agregado soporte para sales_channel en creación manual de órdenes.
* Mejora: Modificadas las comunas del checkout para minimizar errores de usuarios al seleccionar comuna.

= 4.6 = 13-02-2026
* Fix: evita la duplicación de métodos de envío Multicourier cuando WooCommerce recalcula el checkout varias veces, reutilizando siempre el último set coherente de cotizaciones.
* Mejora: simplifica el fingerprint a comuna (state) + carrito y reconstruye por completo `sendu_all_options` en cada nueva cotización para impedir mezclar datos antiguos de otras sesiones.
* Mejora: el checkout sólo recotiza al cambiar la comuna; cambios en city/postcode/dirección reutilizan las cotizaciones existentes sin llamar nuevamente a la API.
* Fix: mantiene la etiqueta de envío gratis ("Gratis") también al reutilizar cotizaciones almacenadas en sesión.
* Fix: maneja casos donde WooCommerce guarda códigos de región (por ejemplo CL-RM, CL-VS) en `shipping_state`,y logea mejor para visualizar desde donde se estpa creando la orden.
* Mejora: al crear órdenes manuales desde Pedidos se usan las dimensiones reales de los productos para calcular el volumen; si un producto no tiene dimensiones se loguea el problema y se asume 20x20x20 cm por unidad en el cálculo.

= 4.5.3 = 02-02-2026
* Fix: Ajusta nombre, teléfono y email de contacto para que usen siempre datos de envío con fallback a facturación, tanto en el flujo con quotation_id como en la creación manual de OT.


= 4.5.2 = 26-12-2025
* Fix: corrige el checkout agregando la palabra "Gratis" cuando se retorna una tarifa 0 en modo multicourier y courier. Se modifica archivo checkout JS.

= 4.5.1 = 03-12-2025
* Fix: corrige la fache de entrega cuando es un día festivo.

= 4.5 = 26-11-2025
* Mejora: Reutilización de cotizaciones en sesión cuando la comuna y el hash del carrito no cambian (reduce llamadas a la API y evita generar quotation_id innecesarios).

= 4.4 = 02-10-2025
* Fix: Evita que quotation_id "se quede pegado" en la sesión mediante reset condicionado por fingerprint (city/state/postcode/peso/total), previniendo uso de cotizaciones obsoletas.
* Fix: En modo de una sola tarifa (un courier) ahora se persiste correctamente el quotation_id en el pedido (antes no se guardaba al no tener sufijo 'sendu:ID').
* Mejora: Logs más explícitos para detectar mismatches y flujos de tarifa única.
* Mejora: Guardado robusto de metadatos (_sendu_quotation_id, _sendu_courier_id, _sendu_transit_days) sólo cuando existen datos válidos.

= 4.3 = 22-09-2025
* Se ajusta el responsive el contenedor padre y todo se alinea por la derecha.
* Se ajusta el ancho de los contenedores. Ahora deberá ser de 70% no de 50%.
* Cuando hay una sola opción de envío ésta queda marcada por defecto.

= 4.2.4 =
* Fix: se corrige el JS dentro de admin-order-columns.php para extender el tiempo del spinner "generando..." hasta que aparezca el numero de OT.


= 4.2.3 =
* Mejora: Unificación del render de columnas "Orden Sendu" y "Comentarios Sendu" para compatibilidad legacy y nuevo listado wc-orders.
* Mejora: Actualización parcial vía AJAX solo de las columnas tras crear OT (sin recargar página completa).
* Mejora: Internacionalización (i18n) de textos en columnas y botones.
* Limpieza: Eliminado JS/CSS embebido redundante y lógica duplicada de hooks.
* Robustez: Endpoint seguro para refrescar fragmentos con nonce.

= 4.2.2 =
* Fix: Evita duplicidad en renderizado de columnas "Orden Sendu" y "Comentarios Sendu" en pedidos, compatible con ambos hooks de WooCommerce.

= 4.2.1 =
* Columna 'Comentarios Sendu' renombrada para evitar conflictos con otros plugins.
* Lógica de activación de columnas robustecida para aceptar 'yes', '1' y 'on'.
* Prioridad alta en el hook de columnas para máxima compatibilidad.

= 4.2 =
* Complemento de dirección ahora solo usa shipping_address_2 (WooCommerce nativo).
* Eliminada toda lógica y configuración de campo complemento personalizado.
* Validación de email y teléfono mejorada: prioridad shipping_phone, luego billing_phone, luego valor por defecto.
* Logs de payload y respuesta API en una sola línea para mejor visualización.
* Corrección de error por uso de métodos inexistentes en WooCommerce (get_shipping_email).
* Mejoras menores de robustez y limpieza de código.

== Upgrade Notice ==

= 5.3 =
Security update: the Sendu webhook now requires a signature and the log file moves out of wp-content.
