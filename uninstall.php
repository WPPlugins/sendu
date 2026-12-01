<?php
/**
 * Limpieza al borrar el plugin desde Plugins > Eliminar.
 *
 * Elimina el cron de limpieza de logs y la carpeta de logs
 * (wp-content/uploads/sendu-logs/). NO borra los ajustes del método de envío
 * (woocommerce_sendu_settings) ni los metadatos de los pedidos, para no perder
 * la configuración ni el historial de OT si el plugin se reinstala.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

wp_clear_scheduled_hook('sendu_daily_log_cleanup');

$sendu_upload = wp_upload_dir(null, false);
$sendu_logs_dir = trailingslashit($sendu_upload['basedir']) . 'sendu-logs';

if (is_dir($sendu_logs_dir)) {
    require_once ABSPATH . 'wp-admin/includes/file.php';
    global $wp_filesystem;
    if (WP_Filesystem()) {
        $wp_filesystem->rmdir($sendu_logs_dir, true);
    }
}
