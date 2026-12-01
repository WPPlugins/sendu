<?php
/**
 * Plugin Name: Sendu Cotizador de envíos para Chile
 * Description: Agrega "Sendu Multicourier" como un método de envío personalizado a WooCommerce.
 * Version: 5.3
 * Author: Sendu
 * Author URI: https://sendu.cl
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: sendu
 */

if (!defined('ABSPATH')) {
    exit; // Evitar acceso directo
}

// Validar si WooCommerce está activo
register_activation_hook(__FILE__, 'sendu_shipping_activate');
function sendu_shipping_activate() {
    if (!class_exists('WooCommerce')) {
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die('WooCommerce debe estar activo para usar este plugin.');
    }
}

// Agenda el cron de limpieza de logs y, de paso, corre un recorte
// inmediato al activar (funciones en support_logic.php, cargado más
// abajo). No basta con agendar el cron: tiendas que reinstalan desde un
// sendu_logs.log heredado de varios GB no pueden esperar a que WP-Cron
// dispare por sí solo (pseudo-cron depende del tráfico del sitio, y
// justamente falló en agendarse durante años, ver v5.0). Debe
// registrarse sobre el archivo principal del plugin: WordPress solo
// dispara activate_{plugin}/deactivate_{plugin} para el archivo que fue
// efectivamente activado.
register_activation_hook(__FILE__, 'sendu_activate_log_cleanup');
function sendu_activate_log_cleanup() {
    sendu_schedule_log_cleanup();
    sendu_cleanup_old_logs();
}
register_deactivation_hook(__FILE__, 'sendu_clear_log_cleanup');



// Cargar archivos principales del plugin (funcionalidad crítica siempre disponible)
require_once plugin_dir_path(__FILE__) . 'includes/method.php';
require_once plugin_dir_path(__FILE__) . 'includes/support_logic.php';
require_once plugin_dir_path(__FILE__) . 'includes/custom-hooks.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-sendu-save-quotation.php';
require_once plugin_dir_path(__FILE__) . 'includes/sendu-create-order.php';
require_once plugin_dir_path(__FILE__) . 'includes/admin-order-columns.php';
// endpoint para recibir webhooks de Sendu (cambios de estado)
require_once plugin_dir_path(__FILE__) . 'includes/webhook-handler.php';
require_once plugin_dir_path(__FILE__) . 'includes/comunas-chile.php';

// Archivos solo para el área administrativa (optimización mínima y segura)
if (is_admin()) {
    require_once plugin_dir_path(__FILE__) . 'includes/admin-menu.php';
    require_once plugin_dir_path(__FILE__) . 'includes/sendu-generate-order.php';
    // Archivos que solo se necesitan ocasionalmente en admin
    if (!wp_doing_ajax() && (!defined('DOING_CRON') || !DOING_CRON)) {
        require_once plugin_dir_path(__FILE__) . 'includes/welcome.php';
    }
}

add_action('wp_enqueue_scripts', 'sendu_enqueue_styles_checkout');
function sendu_enqueue_styles_checkout() {
    if (is_checkout()) {
        // ✅ Encola solo styles.css
        wp_enqueue_style(
            'sendu-styles',
            plugin_dir_url(__FILE__) . 'includes/styles/styles.css',
            array(),
            '1.2.2'
        );

        // JS del checkout
        wp_enqueue_script(
            'sendu-checkout-scripts',
            plugin_dir_url(__FILE__) . 'includes/styles/checkout.js',
            array('jquery', 'wc-checkout'),
            '1.0.12',
            true
        );

        // === Pasar flags al JS ===
        $opts = get_option('woocommerce_sendu_settings', array());
        $show_transport = (isset($opts['show_courier']) && $opts['show_courier'] === 'yes');
        $custom_label   = isset($opts['custom_label']) ? $opts['custom_label'] : 'domicilio';

        wp_localize_script('sendu-checkout-scripts', 'sendu_checkout_data', array(
            'plugin_url'     => plugin_dir_url(__FILE__),
            'show_transport' => $show_transport,
            'custom_label'   => $custom_label,
        ));
    }
}

