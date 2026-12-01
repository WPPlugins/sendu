<?php
if (!defined('ABSPATH')) {
    exit; // Evitar acceso directo
}

// Página admin para generar orden en Sendu
add_action('admin_menu', function() {
    add_submenu_page(
        null, // No mostrar en el menú
        'Generar Orden Sendu',
        'Generar Orden Sendu',
        'manage_woocommerce',
        'sendu_generate_order',
        'sendu_generate_order_page'
    );
});

// Endpoint AJAX para generar orden sin redirección
add_action('wp_ajax_sendu_generate_order_ajax', 'sendu_generate_order_ajax_handler');

function sendu_generate_order_ajax_handler() {
    if (!defined('DOING_AJAX') || !DOING_AJAX) {
        wp_send_json_error('Acceso inválido');
    }

    // 1) Feature flag
    $sendu_settings = get_option('woocommerce_sendu_settings', []);
    $manual_creation_enabled = isset($sendu_settings['sendu_enable_manual_creation']) && $sendu_settings['sendu_enable_manual_creation'] === 'yes';
    
    if (!$manual_creation_enabled) {
        wp_send_json_error('Funcionalidad de creación manual desactivada');
    }

    // 2) Nonce
    if (empty($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'sendu_generate_order_nonce')) {
        sendu_custom_log('[SENDU] Error de seguridad: nonce inválido.');
        wp_send_json_error('Error de seguridad');
    }
    if (!current_user_can('edit_shop_orders')) {
        wp_send_json_error('Sin permisos');
    }

    // 3) Orden
    $order_id = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;
    $order = wc_get_order($order_id);
    
    if (!$order) {
        wp_send_json_error('Orden no encontrada');
    }

    // 4) Flujo prioritario si ya existe quotation_id en metadatos (usa envío desde cotización)
    $existing_work_order_id = $order->get_meta('_sendu_work_order_id');
    if ($existing_work_order_id) {
        sendu_custom_log('[SENDU] La orden ya tiene work_order_id: ' . $existing_work_order_id);
        wp_send_json_error('Esta orden ya tiene una OT creada: ' . $existing_work_order_id);
    }
    $meta_qid = $order->get_meta('_sendu_quotation_id', true);
    if (!empty($meta_qid) && function_exists('sendu_create_order_in_sendu')) {
        sendu_custom_log('[SENDU][FAST_PATH] Usando quotation_id existente en metadatos (' . $meta_qid . ') para crear OT.');
        sendu_create_order_in_sendu($order_id);
        // Releer la orden para asegurar metadatos frescos
        $order = wc_get_order($order_id);
        $work_created = $order ? $order->get_meta('_sendu_work_order_id') : null;
        if ($work_created) {
            wp_send_json_success(array(
                'work_order_id' => $work_created,
                'message' => 'Orden creada desde quotation existente'
            ));
        } else {
            wp_send_json_error('No se pudo crear la OT usando el quotation existente. Reintenta.');
        }
    }

    // 5) Config método de envío
    $shipping_methods = WC()->shipping()->get_shipping_methods();
    $sendu_method = isset($shipping_methods['sendu']) ? $shipping_methods['sendu'] : null;
    if (!$sendu_method) {
        wp_send_json_error('Método de envío Sendu no configurado');
    }

    $token = $sendu_method->get_option('x_user_token');
    $email = $sendu_method->get_option('x_user_email');
    if (empty($token) || empty($email)) {
        wp_send_json_error('Credenciales de API faltantes');
    }
    
    // 6) Validación de datos (antes de preparar/enviar)
    $validation = sendu_validate_order_data($order);

    if (empty($validation)) {
        wp_send_json_error('Error interno: Validación no retornó datos.');
    }
    if ($validation['status'] === 'error') {
        $errors_text = implode(', ', $validation['errors']);
        wp_send_json_error('Datos incompletos: ' . $errors_text);
    }

    // 7) Preparar payload
    $order_data = sendu_prepare_order_data($order, $sendu_method);
    if (!$order_data) {
        wp_send_json_error('Error al preparar datos de la orden');
    }
    
    // 8) Endpoint y request (una sola vez)
    $endpoint = 'https://app.sendu.cl/api/v2/work_orders.json';
    $args = array(
        'headers' => array(
            'Content-Type' => 'application/json',
            'X-User-Token'  => $token,
            'X-User-Email'  => $email,
        ),
        'body'    => json_encode($order_data),
        'method'  => 'POST',
        'timeout' => 30,
    );

    sendu_custom_log("🌐 AJAX API Call: $endpoint | Payload: " . json_encode($order_data, JSON_UNESCAPED_UNICODE));
    $response = wp_remote_post($endpoint, $args);

    if (is_wp_error($response)) {
        sendu_custom_log("❌ AJAX API Error [$endpoint]: " . $response->get_error_message());
        wp_send_json_error('Error de conexión: ' . $response->get_error_message());
    }

    $body = wp_remote_retrieve_body($response);
    sendu_custom_log('[SENDU] RESPONSE cruda de la API de Sendu: ' . $body);
    $data = json_decode($body, true);

    // 9) Manejo de éxito
    $work_order_id = null;
    if (!empty($data['response']['id'])) {
        $work_order_id = $data['response']['id'];
    } elseif (!empty($data['work_order']['id'])) {
        $work_order_id = $data['work_order']['id'];
    } elseif (!empty($data['id'])) {
        $work_order_id = $data['id'];
    }

    if ($work_order_id) {
        $order->update_meta_data('_sendu_work_order_id', $work_order_id);
        if (!empty($data['response']['courier'])) {
            $order->update_meta_data('_sendu_courier_info', $data['response']['courier']);
        }
        $order->update_meta_data('_sendu_work_order_data', !empty($data['response']) ? $data['response'] : $data);
        $order->update_meta_data('_sendu_order_created', true);
        $order->save();
        sendu_custom_log("[AJAX Generar Orden] Orden creada exitosamente. Work Order ID: $work_order_id");
        wp_send_json_success(array(
            'work_order_id' => $work_order_id,
            'message'       => 'Orden creada exitosamente'
        ));
    }

    // 10) Mensaje sin id o error explícito
    $msg = !empty($data['message']) ? $data['message'] : 'Respuesta inesperada del servidor';
    sendu_custom_log("[AJAX Generar Orden] Error en respuesta: $body");
    wp_send_json_error('Error al crear OT: ' . $msg);
}

// Página de solo lectura (muestra errores de validación): no procesa formularios.
// phpcs:disable WordPress.Security.NonceVerification.Recommended
function sendu_generate_order_page() {
    if (!current_user_can('edit_shop_orders')) {
        return;
    }
    if (empty($_GET['order_id'])) {
        sendu_show_admin_notice('error', 'Error: Falta el parámetro order_id.');
        return;
    }
    
    $order_id = intval($_GET['order_id']);
    $order = wc_get_order($order_id);
    if (!$order) {
        sendu_show_admin_notice('error', 'Error: Orden #' . $order_id . ' no encontrada en WooCommerce.');
        return;
    }

    // Si hay un error específico en la URL, mostrarlo
    if (!empty($_GET['error'])) {
        sendu_show_admin_notice('error', 'Error al generar OT: ' . esc_html(sanitize_text_field(wp_unslash($_GET['error']))));
        echo '<p><a href="' . esc_url(admin_url('admin.php?page=wc-orders')) . '" class="button">← Volver a Pedidos</a></p>';
        return;
    }

    // Verificar si ya existe work_order_id
    $existing_work_order_id = $order->get_meta('_sendu_work_order_id');
    if ($existing_work_order_id) {
        sendu_show_admin_notice('info', 'Esta orden ya tiene una Orden de Trabajo (OT) en Sendu: <strong>' . esc_html($existing_work_order_id) . '</strong>');
        echo '<p><a href="' . esc_url(admin_url('admin.php?page=wc-orders')) . '" class="button">← Volver a Pedidos</a></p>';
        return;
    }

    // Validar datos antes de mostrar detalles
    if (function_exists('sendu_validate_order_data')) {
        $validation = sendu_validate_order_data($order);
        
        if ($validation['status'] === 'error') {
            $errors_text = implode('<br>• ', $validation['errors']);
            sendu_show_admin_notice('error', 'No se puede crear la orden debido a los siguientes errores:<br><strong>• ' . $errors_text . '</strong><br><br>Corrige estos problemas en la orden y vuelve a intentar.');
            echo '<p><a href="' . esc_url(admin_url('admin.php?page=wc-orders')) . '" class="button">← Volver a Pedidos</a></p>';
            return;
        }
    }

    // Si llegamos aquí, proceder con la generación normal (página legacy)
    sendu_show_admin_notice('info', 'Esta página se abre solo para mostrar errores. Usa el botón en la lista de pedidos para generar órdenes automáticamente.');
    echo '<p><a href="' . esc_url(admin_url('admin.php?page=wc-orders')) . '" class="button button-primary">← Volver a Pedidos</a></p>';
}

// phpcs:enable WordPress.Security.NonceVerification.Recommended

function sendu_prepare_order_data($order, $sendu_method) {
    // shipping_state contiene la comuna (nombre)
    $shipping_comuna = $order->get_shipping_state();

    // Datos cliente
    $billing_email = $order->get_billing_email();
    $phone = $order->get_shipping_phone();
    if (empty($phone)) {
        $phone = $order->get_billing_phone();
    }
    
    $shipping_first_name = $order->get_shipping_first_name();
    $shipping_last_name  = $order->get_shipping_last_name();
    $customer_name      = trim($shipping_first_name . ' ' . $shipping_last_name);

    // RUT por defecto
    $customer_rut = '11111111-1';

    // Dirección
    $shipping_address_1 = $order->get_shipping_address_1();
    $shipping_address_2 = $order->get_shipping_address_2();

    // Validaciones mínimas (sólo log, no admin notice en AJAX)
    if (empty($shipping_comuna)) {
        sendu_custom_log('[SENDU][ERROR] La orden no tiene comuna de envío (shipping_state) #' . $order->get_id());
        return false;
    }
    if (empty($shipping_address_1)) {
        sendu_custom_log('[SENDU][ERROR] La orden no tiene dirección de envío (address_1) #' . $order->get_id());
        return false;
    }

    // Complemento desde meta si corresponde
    $complement_field   = $sendu_method->get_option('sendu_complement_field_key', '_shipping_complement');
    $complement_from_meta = $sendu_method->get_option('sendu_enable_meta_complement', 'no');
    // si el admin habilitó el uso de metadato, tome el valor; de lo
    // contrario use el campo de dirección normal (shipping_address_2).
    if ($complement_from_meta === 'yes') {
        $complement = $order->get_meta($complement_field);
    } else {
        $complement = $shipping_address_2;
    }

    // Agregar nota del comprador al complemento (separada por un punto) si la opción está activa
    $include_order_notes = $sendu_method->get_option('sendu_include_order_notes', 'no') === 'yes';
    if ($include_order_notes) {
        $customer_note = trim($order->get_customer_note());
        if ($customer_note !== '') {
            $shipping_address_2 = trim($shipping_address_2) !== ''
                ? trim($shipping_address_2) . '. ' . $customer_note
                : $customer_note;
        }
    }

    // Mapear comuna a ID (SIN región)
    $comuna_id = sendu_get_comuna_id($shipping_comuna);
    if (!$comuna_id) {
        sendu_custom_log("⚠️ Comuna no encontrada: '{$shipping_comuna}' (orden {$order->get_id()}).");
        return false;
    }

    // Ítems / pesos / montos
    $objects       = array();
    $total_weight  = 0;
    $total_price   = 0;
    $total_volume  = 0;

    foreach ($order->get_items() as $item) {
        $product = $item->get_product();
        if ($product) {
            $qty = $item->get_quantity();

            $objects[] = array(
                'sku_id'     => $product->get_sku() ?: $product->get_id(),
                'amount'     => $qty,
                'sku_detail' => $item->get_name(),
            );

            // Peso por unidad, con fallback a 1 kg
            $unit_weight = (float) $product->get_weight();
            if (!$unit_weight) {
                $unit_weight = 1;
            }
            $total_weight += $unit_weight * $qty;

            // Dimensiones por unidad
            $length = (float) $product->get_length();
            $width  = (float) $product->get_width();
            $height = (float) $product->get_height();

            $missing_dims = array();
            if (!$length) { $missing_dims[] = 'largo'; $length = 20; }
            if (!$width)  { $missing_dims[] = 'ancho'; $width  = 20; }
            if (!$height) { $missing_dims[] = 'alto';  $height = 20; }

            if (!empty($missing_dims)) {
                sendu_custom_log("⚠️ Producto {$product->get_id()} sin " . implode(', ', $missing_dims) . ". Usando dimensión por defecto 20cm.");
            }

            // Volumen total acumulado
            $unit_volume = $length * $width * $height;
            $total_volume += $unit_volume * $qty;

            // Precio total
            $total_price  += $item->get_total();
        }
    }

    // Calcular dimensión cúbica a partir del volumen total; fallback 20 si no hay volumen
    if ($total_volume > 0) {
        $dimension = pow($total_volume, 1/3);
        $dimension = max($dimension, 1);
    } else {
        $dimension = 20;
    }

    $dimension = number_format($dimension, 1, '.', '');

    $dimensions = array(
        array(
            'weight' => number_format($total_weight ?: 1, 1, '.', ''), // "1.0"
            'height' => $dimension,
            'large'  => $dimension,
            'deep'   => $dimension,
        )
    );

    // Courier desde meta de la orden
    $courier_id = $order->get_meta('_sendu_courier_id');

    // Números de documento / orden
    $order_number = $order->get_id();

    // Construir payload (sin region_id: no hay mapeo comuna->región confiable disponible
    // en el plugin; comuna_id es suficiente para que Sendu resuelva el destino, igual que
    // en el flujo automático vía work_orders_from_quotation, que nunca envía region_id).
    $work_order_data = array(
        'work_order' => array(
            'sales_channel' => '1',
            'order'         => $order_number,
            'category'      => 'General',
            'contact'       => array(
                'name'  => $customer_name,
                'email' => $billing_email,
                'rut'   => $customer_rut,
                'phone' => $phone ?: '987654321',
            ),
            'branch_office'    => false,
            'branch_office_id' => null,
            'courier_id'       => $courier_id ? intval($courier_id) : null,
            'dimensions'       => $dimensions,
            'objects'          => $objects,
            'coverage'         => array(
                'document_type'   => 'boleta',
                'document_number' => '',
                'lost_coverage'   => 'false',
            ),
            'price_products' => (string) intval($total_price),
            'direction'      => array(
                'comuna_id'  => (string) $comuna_id,
                'street'     => $shipping_address_1,
                'numeration' => "",
                'complement' => $shipping_address_2,
            ),
        ),
    );

    return $work_order_data;
}

// Función auxiliar para mostrar notificaciones admin
function sendu_show_admin_notice($type, $message) {
    // En contexto AJAX NO imprimir nada (evita romper JSON)
    if (defined('DOING_AJAX') && DOING_AJAX) {
        return;
    }

    $class = 'notice notice-' . $type;
    if ($type === 'success') {
        $icon = '✅';
    } elseif ($type === 'error') {
        $icon = '❌';
    } elseif ($type === 'info') {
        $icon = 'ℹ️';
    } else {
        $icon = '⚠️';
    }
    
    echo '<div class="' . esc_attr($class) . '" style="padding: 15px; margin: 20px 0; border-left: 4px solid; font-size: 14px;">';
    echo '<p style="margin: 0; font-weight: 500;">' . esc_html($icon) . ' ' . wp_kses($message, array('strong' => array(), 'br' => array())) . '</p>';
    echo '</div>';
}

// Función para validar datos de orden antes de enviar a Sendu
function sendu_validate_order_data($order) {
    $errors = array();
    $warnings = array();
    
    // Obtener método de envío para configuración
    $shipping_methods = WC()->shipping()->get_shipping_methods();
    $sendu_method = isset($shipping_methods['sendu']) ? $shipping_methods['sendu'] : null;
    
    if (!$sendu_method) {
        $errors[] = 'Método de envío Sendu no configurado';
        return array('status' => 'error', 'errors' => $errors, 'warnings' => $warnings);
    }
    
    // Validar configuración de API
    $token = $sendu_method->get_option('x_user_token');
    $email = $sendu_method->get_option('x_user_email');
    
    if (empty($token) || empty($email)) {
        $errors[] = 'Configuración API incompleta';
    }
    
    // Validar datos del cliente
    $billing_email = $order->get_billing_email();
    $shipping_first_name = $order->get_shipping_first_name();
    $shipping_last_name = $order->get_shipping_last_name();
    
    if (empty($billing_email) || !is_email($billing_email)) {
        $errors[] = 'Email del cliente inválido';
    }
    
    if (empty($shipping_first_name) || empty($shipping_last_name)) {
        $errors[] = 'Nombre del cliente incompleto';
    }
    
    // No validar RUT, siempre se usará el valor por defecto
    
    // Validar teléfono (fallback: shipping_phone -> billing_phone)
    $phone = $order->get_shipping_phone();
    if (empty($phone)) {
        $phone = $order->get_billing_phone();
    }
    if (empty($phone)) {
        $warnings[] = 'Teléfono faltante';
    }
    
    // Validar datos de envío usando shipping_state
    $shipping_state = $order->get_shipping_state();
    $shipping_address_1 = $order->get_shipping_address_1();
    if (empty($shipping_state)) {
        $errors[] = 'Comuna de envío no especificada';
    } else {
        // Validar que la comuna existe en el catálogo usando shipping_state
        $comuna_id = sendu_get_comuna_id($shipping_state);
        if (!$comuna_id) {
            $errors[] = 'Comuna inválida: ' . $shipping_state;
        }
    }
    if (empty($shipping_address_1)) {
        $errors[] = 'Dirección de envío faltante';
    }
    
    // Validar productos
    $items = $order->get_items();
    if (empty($items)) {
        $errors[] = 'Orden sin productos';
    }
    
    // Determinar estado general
    if (!empty($errors)) {
        $status = 'error';
    } elseif (!empty($warnings)) {
        $status = 'warning';
    } else {
        $status = 'success';
    }
    
    return array(
        'status' => $status,
        'errors' => $errors,
        'warnings' => $warnings
    );
}

// Función para generar resumen de validación para mostrar en columnas admin
function sendu_get_order_validation_summary($order) {
    // Si ya existe work_order_id, mostrar estado "creada"
    $work_order_id = $order->get_meta('_sendu_work_order_id');
    if ($work_order_id) {
        return '<div style="display: flex; align-items: center; gap: 6px; font-size: 12px;">
                    <span style="color: #46b450;">📄</span>
                    <span style="color: #333;">Orden creada</span>
                </div>';
    }
    
    $validation = sendu_validate_order_data($order);
    
    if ($validation['status'] === 'success') {
        return '<div style="display: flex; align-items: center; gap: 6px; font-size: 12px;">
                    <span style="color: #00a32a;">✅</span>
                    <span style="color: #333;">Datos completos</span>
                </div>';
    } elseif ($validation['status'] === 'warning') {
        // Mostrar solo la primera advertencia como bullet point
        $main_warning = !empty($validation['warnings']) ? $validation['warnings'][0] : 'Datos incompletos';
        return '<div style="display: flex; align-items: center; gap: 6px; font-size: 12px;">
                    <span style="color: #ff8c00;">⚠️</span>
                    <span style="color: #333;">• ' . esc_html($main_warning) . '</span>
                </div>';
    } else {
        // Mostrar el primer error específico como bullet point
        $main_error = !empty($validation['errors']) ? $validation['errors'][0] : 'Datos incompletos';
        return '<div style="display: flex; align-items: center; gap: 6px; font-size: 12px;">
                    <span style="color: #dc3232;"></span>
                    <span style="color: #333;">• ' . esc_html($main_error) . '</span>
                </div>';
    }
}
