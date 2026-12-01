<?php

if (!defined('ABSPATH')) {
    exit; // Evitar acceso directo
}

// Ruta del archivo de logs. Vive en wp-content/uploads/sendu-logs/ (y no en
// la raíz de wp-content como hasta v5.1) con un nombre no adivinable, más un
// .htaccess/index.php que bloquean el acceso web: los logs contienen
// request/response de la API. Soporte: `tail -f` sobre esta ruta.
function sendu_get_log_file() {
    static $log_file = null;
    if ($log_file !== null) {
        return $log_file;
    }

    $upload = wp_upload_dir(null, false);
    $dir    = trailingslashit($upload['basedir']) . 'sendu-logs';

    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }
    if (is_dir($dir)) {
        if (!file_exists($dir . '/index.php')) {
            file_put_contents($dir . '/index.php', "<?php\n// Silence is golden.\n");
        }
        if (!file_exists($dir . '/.htaccess')) {
            file_put_contents($dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n");
        }
    }

    $log_file = $dir . '/sendu-' . substr(wp_hash('sendu_logs'), 0, 16) . '.log';
    return $log_file;
}

// Función de logging personalizada
function sendu_custom_log($message) {
    $current_time = wp_date('Y-m-d H:i:s', null, new DateTimeZone('America/Santiago'));
    $formatted_message = "[$current_time] $message" . PHP_EOL;

    file_put_contents(sendu_get_log_file(), $formatted_message, FILE_APPEND); // Escritura inmediata
}

// Lee solo el final del archivo de log (sin cargarlo completo en memoria).
// Instalaciones que vinieron del bug de agendado del cron (v5.0) pueden
// tener el archivo en varios GB; limitar la lectura a los últimos
// SENDU_LOG_TAIL_BYTES alcanza de sobra para los 5 días de retención.
if (!defined('SENDU_LOG_TAIL_BYTES')) {
    define('SENDU_LOG_TAIL_BYTES', 20 * 1024 * 1024); // 20 MB
}

function sendu_read_log_tail($log_file, $max_bytes = SENDU_LOG_TAIL_BYTES) {
    $size = filesize($log_file);
    if (!$size) {
        return array();
    }

    $offset = ($size > $max_bytes) ? $size - $max_bytes : 0;
    $data   = file_get_contents($log_file, false, null, $offset, $max_bytes);
    if (false === $data || '' === $data) {
        return array();
    }

    $lines = preg_split('/\r\n|\r|\n/', $data);
    if ($offset > 0) {
        array_shift($lines); // descarta la línea parcial del corte
    }

    return array_values(array_filter($lines, function ($line) {
        return '' !== $line;
    }));
}

// Limpia logs antiguos (5 días de retención). Solo mira la cola del archivo
// (sendu_read_log_tail, máx. SENDU_LOG_TAIL_BYTES): si el archivo es enorme
// (herencia del bug de agendado del cron, v5.0) se recorta de golpe a esa
// cola, y desde ahí el filtrado por fecha es el de siempre.
function sendu_cleanup_old_logs() {
    // Hasta v5.1 el log vivía en wp-content/sendu_logs.log (accesible por web
    // y, en algunas tiendas, de varios GB). Se elimina el archivo heredado.
    $sendu_upload = wp_upload_dir(null, false);
    $legacy_log   = trailingslashit(dirname($sendu_upload['basedir'])) . 'sendu_logs.log';
    if (file_exists($legacy_log)) {
        wp_delete_file($legacy_log);
    }

    $log_file = sendu_get_log_file();

    if (!file_exists($log_file)) {
        return;
    }

    $five_days_ago = strtotime('-5 days');
    $kept = array();

    foreach (sendu_read_log_tail($log_file) as $line) {
        if (preg_match('/\[(.*?)\]/', $line, $matches) && strtotime($matches[1]) >= $five_days_ago) {
            $kept[] = $line;
        }
    }

    file_put_contents($log_file, $kept ? implode(PHP_EOL, $kept) . PHP_EOL : '');
}

function sendu_schedule_log_cleanup() {
    if (!wp_next_scheduled('sendu_daily_log_cleanup')) {
        wp_schedule_event(strtotime('03:00:00'), 'daily', 'sendu_daily_log_cleanup');
    }
}

function sendu_clear_log_cleanup() {
    wp_clear_scheduled_hook('sendu_daily_log_cleanup');
}

// Programación de limpieza de logs: se registra en la activación y se
// borra en la desactivación (hooks en plugin-loader.php, el archivo
// principal del plugin: registrarlos aquí con __FILE__ apuntaba a este
// include y WordPress nunca disparaba el hook — bug real que dejó el cron
// sin agendar en todas las instalaciones desde siempre, ver v5.0).
// Además se reintenta en cada `init`: así las instalaciones que ya
// estaban activas antes de este fix quedan corregidas solas al recibir
// la actualización, sin depender de que alguien desactive/reactive el
// plugin.
add_action('sendu_daily_log_cleanup', 'sendu_cleanup_old_logs');
add_action('init', 'sendu_schedule_log_cleanup');

// Agrupa las líneas del log por día (más reciente primero), máximo 5 días
// (coincide con la retención de sendu_cleanup_old_logs). Devuelve un array
// [ 'Y-m-d' => [líneas del día, más reciente primero], ... ].
function sendu_get_logs_by_day() {
    $log_file = sendu_get_log_file();
    $days = array();

    if (!file_exists($log_file)) {
        return $days;
    }

    $lines = sendu_read_log_tail($log_file);

    foreach ($lines as $line) {
        if (preg_match('/\[(\d{4}-\d{2}-\d{2}) [^\]]*\]/', $line, $m)) {
            $days[$m[1]][] = $line;
        }
    }

    krsort($days); // más reciente primero
    $days = array_slice($days, 0, 5, true);

    foreach ($days as $day => $day_lines) {
        $days[$day] = array_reverse($day_lines); // más reciente primero dentro del día
    }

    return $days;
}

// Renderiza la navegación de páginas (una página = un día de logs).
function sendu_render_log_pagination($current_page, $total_pages) {
    if ($total_pages <= 1) {
        return;
    }

    echo '<div class="tablenav"><div class="tablenav-pages">';
    for ($page = 1; $page <= $total_pages; $page++) {
        if ($page === $current_page) {
            echo '<span class="button button-primary" style="margin-right:4px;">' . esc_html($page) . '</span>';
        } else {
            $url = esc_url(add_query_arg('sendu_log_page', $page));
            echo '<a href="' . esc_url($url) . '" class="button" style="margin-right:4px;">' . esc_html($page) . '</a>';
        }
    }
    echo '</div></div>';
}

// Mostrar logs en el administrador, paginados por día (máximo 5 páginas)
function sendu_logs_page() {
    wp_enqueue_style('sendu-styles-logs', plugin_dir_url(__FILE__) . 'styles/styles.css', array(), (string) filemtime(plugin_dir_path(__FILE__) . 'styles/styles.css'));

    $days = sendu_get_logs_by_day();
    $day_keys = array_keys($days);
    $total_pages = max(count($day_keys), 1);

    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('No tienes permisos para ver esta página.', 'sendu'));
    }

    $current_page = isset($_GET['sendu_log_page']) ? absint(wp_unslash($_GET['sendu_log_page'])) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $current_page = max(1, min($total_pages, $current_page));

    $current_day = $day_keys[$current_page - 1] ?? null;
    $current_lines = $current_day ? $days[$current_day] : array();
    ?>
    <div class="wrap">
        <h1>Logs de Sendu</h1>
        <?php if ($current_day): ?>
            <p><strong><?php echo esc_html($current_day); ?></strong> — página <?php echo esc_html($current_page); ?> de <?php echo esc_html($total_pages); ?></p>
        <?php endif; ?>
        <?php sendu_render_log_pagination($current_page, $total_pages); ?>
        <table class="widefat">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Log</th>
                </tr>
            </thead>
            <tbody>
                <?php
                if (empty($current_lines)) {
                    echo '<tr><td colspan="2">No hay registros disponibles.</td></tr>';
                } else {
                    foreach ($current_lines as $line) {
                        preg_match('/\[(.*?)\](.*)/', $line, $matches);
                        if (isset($matches[1], $matches[2])) {
                            echo '<tr>';
                            echo '<td>' . esc_html($matches[1]) . '</td>';
                            echo '<td>' . esc_html(trim($matches[2])) . '</td>';
                            echo '</tr>';
                        }
                    }
                }
                ?>
            </tbody>
        </table>
        <?php sendu_render_log_pagination($current_page, $total_pages); ?>
    </div>
    <?php
}
