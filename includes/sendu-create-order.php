<?php

// Bloqueo de acceso directo
if (!defined('ABSPATH')) {
    exit; // Salir si se accede directamente
}

function sendu_create_order_in_sendu($order_id) {
    // Obtener toda la configuración de WooCommerce para Sendu
    $sendu_settings = get_option('woocommerce_sendu_settings', []);

    // Extraer valores correctamente desde la configuración
    $sendu_transfer_status = isset($sendu_settings['sendu_enable_order_transfer']) ? $sendu_settings['sendu_enable_order_transfer'] : 'yes';
    $selected_status = isset($sendu_settings['sendu_order_creation_status']) ? $sendu_settings['sendu_order_creation_status'] : 'completed';

    // Validar si la transferencia está activada
    if ($sendu_transfer_status !== 'yes') {
        sendu_custom_log("⚠️ Orden $order_id: Transferencia a Sendu está desactivada.");
        return;
    }

    // Obtener el pedido y verificar su estado
    $order = wc_get_order($order_id);
    if (!$order) {
        sendu_custom_log("❌ ERROR: No se encontró la orden $order_id en WooCommerce.");
        return;
    }

    // Obtener método de envío y validar si es Sendu
    $shipping_methods = $order->get_shipping_methods();
    $is_sendu_shipping = false;

    if (!empty($shipping_methods)) {
        foreach ($shipping_methods as $shipping_method) {
            if (strpos($shipping_method->get_method_id(), 'sendu') !== false) {
                $is_sendu_shipping = true;
                break;
            }
        }
    }

    if (!$is_sendu_shipping) {
        sendu_custom_log(" Orden $order_id: El método de envío no es Sendu. Cancelando creación de orden en Sendu.");
        return;
    }


    // Comparar estado de orden con la configuración (conversión a minúsculas para evitar errores)
    $current_status = strtolower($order->get_status());
    $configured_status = strtolower($selected_status);
    
    if ($current_status !== $configured_status) {
        sendu_custom_log("⚠️ Orden $order_id: Estado actual ($current_status) no coincide con el configurado ($configured_status).");
        return;
    }
    
    // Solo exigir que esté pagada si NO es "on-hold"
    if ($configured_status !== 'on-hold' && !$order->is_paid()) {
        sendu_custom_log("⚠️ Orden $order_id: No está pagada y el estado configurado requiere pago.");
        return;
    }

    if (get_post_meta($order_id, '_sendu_order_created', true)) {
        sendu_custom_log("⚠️ Orden $order_id: Ya fue enviada a Sendu anteriormente.");
        return;
    }

    $quotation_id = $order->get_meta('_sendu_quotation_id', true);


    if (empty($quotation_id)) {
        sendu_custom_log("⚠️ ERROR: Orden $order_id: No se encontró quotation_id en los metadatos.");
        return;
    }

    sendu_custom_log("Orden $order_id: creando OT a partir de quotation_id = $quotation_id");

    // Obtener credenciales correctamente desde la configuración de WooCommerce
    $sendu_settings = get_option('woocommerce_sendu_settings', []);
    $user_email = isset($sendu_settings['x_user_email']) ? $sendu_settings['x_user_email'] : '';
    $user_token = isset($sendu_settings['x_user_token']) ? $sendu_settings['x_user_token'] : '';

    // Verificar credenciales antes de llamar a la API
    if (empty($user_email) || empty($user_token)) {
        sendu_custom_log("❌ ERROR: No se encontraron credenciales para la API de Sendu. Verifica en la configuración del plugin.");
        return;
    }

    // Validar que la comuna con la que se generó el quotation_id (guardada en checkout,
    // sin riesgo de carrera) coincida con la comuna real de envío del pedido. Si no coincide
    // (carrera de sesión durante el checkout: el quotation_id quedó de una comuna anterior),
    // se recotiza automáticamente con los datos reales del pedido para que la OT en Sendu
    // se cree con la comuna correcta, sin depender de logs de la tienda.
    $order_comuna_id = sendu_get_comuna_id($order->get_shipping_state());
    $quoted_comuna_id = $order->get_meta('_sendu_quotation_comuna_id', true);

    if ($order_comuna_id && $quoted_comuna_id && (string) $order_comuna_id !== (string) $quoted_comuna_id) {
        sendu_custom_log("🚨 Orden $order_id: MISMATCH de comuna detectado. Comuna real del pedido (ID $order_comuna_id) no coincide con la comuna de la cotización guardada en checkout (ID $quoted_comuna_id). Recotizando con los datos reales del pedido.");

        $multicourier_enabled = isset($sendu_settings['sendu_enable_multicourier']) && $sendu_settings['sendu_enable_multicourier'] === 'yes';
        $preferred_courier_id = $order->get_meta('_sendu_courier_id', true);

        $fresh_quotation = sendu_requote_for_order($order, $order_comuna_id, $user_email, $user_token, $multicourier_enabled, $preferred_courier_id);

        if ($fresh_quotation) {
            $original_quotation_id = $quotation_id;
            $quotation_id = $fresh_quotation['quotation_id'];

            if (!empty($fresh_quotation['courier_id'])) {
                $order->update_meta_data('_sendu_courier_id', $fresh_quotation['courier_id']);
            }
            $order->update_meta_data('_sendu_quotation_id', $quotation_id);
            $order->update_meta_data('_sendu_quotation_comuna_id', $order_comuna_id);
            $order->update_meta_data('_sendu_comuna_mismatch_corrected', true);
            // Trazabilidad: qué quotation_id se descartó por el mismatch, visible en la orden sin depender del log.
            $order->update_meta_data('_sendu_original_quotation_id', $original_quotation_id);
            if (!empty($fresh_quotation['courier_changed'])) {
                $order->update_meta_data('_sendu_comuna_mismatch_courier_changed', true);
            }
            $order->save();

            sendu_custom_log("✅ Orden $order_id: corrección aplicada. Nuevo quotation_id: $quotation_id (comuna ID $order_comuna_id). quotation_id original descartado: $original_quotation_id.");
        } else {
            sendu_custom_log("❌ Orden $order_id: no se pudo recotizar tras detectar el mismatch. Se continúa con el quotation_id original; existe riesgo de que la OT se cree con la comuna incorrecta.");
        }
    }


    // Extraer datos del cliente (shipping con fallback a billing)
    $shipping_first = $order->get_shipping_first_name();
    $shipping_last  = $order->get_shipping_last_name();

    if (!empty($shipping_first) || !empty($shipping_last)) {
        $customer_name = trim($shipping_first . ' ' . $shipping_last);
    } else {
        $customer_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
    }

    // Extrae Teléfono: shipping con fallback a billing
    $customer_phone = $order->get_shipping_phone();
    if (empty($customer_phone)) {
        $customer_phone = $order->get_billing_phone();
    }


    // RUT del cliente
    $use_meta_rut = isset($sendu_settings['sendu_enable_meta_rut']) && $sendu_settings['sendu_enable_meta_rut'] === 'yes';
    $rut_field_key = $sendu_settings['sendu_rut_field_key'] ?? '_billing_rut';

    // Asegura que empiece con "_"
    if ($use_meta_rut && strpos($rut_field_key, '_') !== 0) {
        $rut_field_key = '_' . $rut_field_key;
    }

    if ($use_meta_rut) {
        $customer_rut = $order->get_meta($rut_field_key);

        $customer_rut = $customer_rut ?: '11111111-1';
        if ($customer_rut === '11111111-1') {
            sendu_custom_log("⚠️ Orden $order_id: RUT no encontrado en '$rut_field_key'. Usando RUT por defecto 11111111-1.");
        }
    } else {
        $customer_rut = '11111111-1';
    }


    // Extrae el email del pedido (shipping con fallback a billing)
    $customer_email = $order->get_meta('_shipping_email');
    if (empty($customer_email)) {
        $customer_email = $order->get_billing_email();
    }


    // Elimina caracteres no permitidos manualmente y sanitiza
    $customer_email = preg_replace('/[^a-zA-Z0-9._%+-@]/', '', $customer_email);
    $customer_email = filter_var($customer_email, FILTER_SANITIZE_EMAIL);

    // Finalmente valida
    if (!filter_var($customer_email, FILTER_VALIDATE_EMAIL)) {
        sendu_custom_log("⚠️ Orden $order_id: email inválido ('$customer_email'). Usando email por defecto.");
        $customer_email = 'default@example.com'; // Ajusta el correo por defecto si lo deseas
    }

    // Datos de dirección
    $street = $order->get_shipping_address_1();
    $complement = $order->get_shipping_address_2();

    // Agregar nota del comprador al complemento (separada por un punto) si la opción está activa
    $include_order_notes = isset($sendu_settings['sendu_include_order_notes']) && $sendu_settings['sendu_include_order_notes'] === 'yes';
    if ($include_order_notes) {
        $customer_note = trim($order->get_customer_note());
        if ($customer_note !== '') {
            $complement = trim($complement) !== ''
                ? trim($complement) . '. ' . $customer_note
                : $customer_note;
        }
    }


    // Obtener productos de la orden
    $items = [];
    foreach ($order->get_items() as $item_id => $item) {
        $product = $item->get_product();
        $items[] = array(
            'sku_id'        => $product ? $product->get_sku() : 'N/A',
            'amount'        => $item->get_quantity(),
            'sku_detail'    => $item->get_name(),
            'product_price' => $item->get_total() / $item->get_quantity(),
            'variant'       => '',
            'metadata'      => ''
        );
    }

    // Obtener courier_id y aplicar lógica específica por courier
    $courier_id = $order->get_meta('_sendu_courier_id');
    
    
    // El order siempre va con prefijo "WC" para todos los couriers
    $order_number = $order->get_id();
    
    // Lógica específica para Starken (courier_id = 4): agregar document_number sin prefijo "WC"
    if ($courier_id == 4) {
        // Solo para Starken, se llena el document_number con el número puro (sin "WC")
        $document_number = strval($order->get_id());
    } else {
        // Para otros couriers, NO se incluye document_number (queda vacío)
        $document_number = '';
    }

    // Construcción del payload para la API de Sendu
    $order_data = array(
        'quotation_id' => $quotation_id,
        'work_order'   => array(
            'sales_channel' => 1,
            'order'         => $order_number,  // Usar variable dinámica
            'category'      => "Productos",
            'contact'       => array(
                'name'  => $customer_name,
                'email' => $customer_email,
                'rut'   => $customer_rut,
                'phone' => $customer_phone
            ),
            'parcels'       => 1,
            'package_type'  => 'box',
            'objects'       => $items,
            'coverage'      => array(
                'document_type'   => 'boleta',
                'document_number' => $document_number,
                'lost_coverage'   => 'false'
            ),
            'direction'     => array(
                'street'     => $street,
                'numeration' => "",
                'complement' => $complement
            )
        )
    );

    // URL de la API de Sendu
    $api_url = "https://app.sendu.cl/api/v2/work_orders_from_quotation";
    sendu_custom_log("📤 API Payload to [$api_url]: " . json_encode($order_data, JSON_UNESCAPED_UNICODE));

    // Realizar la solicitud a la API de Sendu
    $response = wp_remote_post($api_url, array(
        'method'    => 'POST',
        'body'      => json_encode($order_data),
        'headers'   => array(
            'Content-Type'   => 'application/json',
            'X-User-Email'   => $user_email,
            'X-User-Token'   => $user_token,
            'accept'         => 'application/json'
        ),
        'timeout'   => 30
    ));

    // Verificar si la solicitud falló
    if (is_wp_error($response)) {
        sendu_custom_log("❌ Error en la API de Sendu: " . $response->get_error_message());
        return;
    }

    // Extraer código de respuesta y cuerpo de la respuesta
    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);

    sendu_custom_log("🌐 HTTP Response Code [$api_url]: " . $response_code);
    sendu_custom_log("📥 API Response [$api_url]: " . json_encode(json_decode($response_body, true), JSON_UNESCAPED_UNICODE));


    if ($response_code !== 200) {
        sendu_custom_log("❌ Error: Sendu devolvió un código HTTP inesperado.");
        return;
    }

    $json_response = json_decode($response_body, true);
    if (!$json_response) {
        sendu_custom_log("❌ Error: La respuesta de Sendu no es JSON válido.");
        return;
    }

    if (isset($json_response['message']) && isset($json_response['work_order']['id'])) {
        $work_order_id = $json_response['work_order']['id'];
    
        // Verificar que el ID de la orden es válido antes de continuar
        $order = wc_get_order($order_id);
        if (!$order) {
            sendu_custom_log("❌ ERROR: ID de orden inválido ($order_id). No se puede guardar Work Order ID.");
            return;
        }
    

    
        // Guardar Work Order ID en la metadata de la orden con update_meta_data y save()
        $order->update_meta_data('_sendu_work_order_id', $work_order_id);
        $order->save(); // 🔥 Clave para asegurar que WooCommerce guarde el metadato correctamente
    
        sendu_custom_log("✅ Orden $order_id: Work Order ID almacenado correctamente: $work_order_id");
    
        // Marcar la orden como creada en Sendu
        update_post_meta($order_id, '_sendu_order_created', true);
    } else {
        sendu_custom_log("❌ Orden $order_id: Error en la respuesta de Sendu. No se encontró 'work_order.id'.");
    }

}

/**
 * Obtiene una cotización nueva usando la comuna y los productos reales del pedido.
 * Se usa como corrección automática cuando la comuna guardada en checkout junto al
 * quotation_id no coincide con la comuna real de envío del pedido.
 *
 * En modo multicourier, el cliente eligió explícitamente un courier en el checkout: se
 * llama al endpoint multicourier y se busca esa misma opción entre las nuevas cotizaciones
 * (por courier_id) para no cambiarle el courier/precio ya mostrado al cliente. Si ese
 * courier ya no está disponible para la comuna corregida, se usa la primera opción
 * devuelta como reemplazo y se deja explícito en el log.
 *
 * @param WC_Order   $order
 * @param string     $comuna_id           ID de comuna real del pedido (sendu_get_comuna_id).
 * @param string     $user_email
 * @param string     $user_token
 * @param bool       $multicourier_enabled
 * @param string|int|null $preferred_courier_id  courier_id elegido originalmente por el cliente (_sendu_courier_id).
 * @return array|null ['quotation_id' => ..., 'courier_id' => ..., 'courier_changed' => bool] o null si falla.
 */
function sendu_requote_for_order($order, $comuna_id, $user_email, $user_token, $multicourier_enabled = false, $preferred_courier_id = null) {
    $weight = 0;
    $total_volume = 0;
    $price_products = 0;

    foreach ($order->get_items() as $item) {
        $product = $item->get_product();
        if (!$product) {
            continue;
        }
        $qty = $item->get_quantity();

        $unit_weight = (float) $product->get_weight() ?: 1;
        $length = (float) $product->get_length() ?: 20;
        $width  = (float) $product->get_width() ?: 20;
        $height = (float) $product->get_height() ?: 20;

        $weight += $unit_weight * $qty;
        $total_volume += ($length * $width * $height) * $qty;
        $price_products += $item->get_total();
    }

    $dimension = $total_volume > 0 ? round(pow($total_volume, 1 / 3), 1) : 20;

    $headers = array(
        'accept'       => 'application/json',
        'X-User-Token' => $user_token,
        'X-User-Email' => $user_email,
    );

    $order_id = $order->get_id();

    if ($multicourier_enabled) {
        $url = "https://app.sendu.cl/api/v2/multicourier_quotation?to=$comuna_id&weight=$weight&price_products=$price_products&height=$dimension&large=$dimension&deep=$dimension";

        sendu_custom_log("🔁 Orden $order_id: recotizando (multicourier) por mismatch de comuna. URL: $url");

        $response = wp_remote_get($url, array('headers' => $headers));

        if (is_wp_error($response)) {
            sendu_custom_log("❌ Orden $order_id: error al recotizar (multicourier): " . $response->get_error_message());
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);

        if (empty($data['quotations'])) {
            sendu_custom_log("❌ Orden $order_id: la recotización multicourier no devolvió opciones. Respuesta: " . wp_remote_retrieve_body($response));
            return null;
        }

        // Buscar la opción del courier que el cliente eligió originalmente en el checkout.
        $chosen = null;
        if ($preferred_courier_id) {
            foreach ($data['quotations'] as $option) {
                if ((string) $option['courier_id'] === (string) $preferred_courier_id) {
                    $chosen = $option;
                    break;
                }
            }
        }

        $courier_changed = false;
        if (!$chosen) {
            $chosen = $data['quotations'][0];
            $courier_changed = true;
            sendu_custom_log("⚠️ Orden $order_id: el courier elegido originalmente (ID " . wp_json_encode($preferred_courier_id) . ") no está disponible para la comuna corregida (ID $comuna_id). Se usa el courier {$chosen['courier_id']} como reemplazo.");
        }

        sendu_custom_log("✅ Orden $order_id: recotización multicourier exitosa. Nuevo quotation_id: {$chosen['quotation_id']} (courier {$chosen['courier_id']}).");

        return array(
            'quotation_id'    => sanitize_text_field($chosen['quotation_id']),
            'courier_id'      => $chosen['courier_id'],
            'courier_changed' => $courier_changed,
        );
    }

    $url = "https://app.sendu.cl/api/v2/quotation?to=$comuna_id&weight=$weight&price_products=$price_products&height=$dimension&large=$dimension&deep=$dimension";

    sendu_custom_log("🔁 Orden $order_id: recotizando por mismatch de comuna. URL: $url");

    $response = wp_remote_get($url, array('headers' => $headers));

    if (is_wp_error($response)) {
        sendu_custom_log("❌ Orden $order_id: error al recotizar: " . $response->get_error_message());
        return null;
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);

    if (empty($data['quotation']['quotation_id'])) {
        sendu_custom_log("❌ Orden $order_id: la recotización no devolvió quotation_id. Respuesta: " . wp_remote_retrieve_body($response));
        return null;
    }

    sendu_custom_log("✅ Orden $order_id: recotización exitosa. Nuevo quotation_id: " . $data['quotation']['quotation_id']);

    return array(
        'quotation_id'    => sanitize_text_field($data['quotation']['quotation_id']),
        'courier_id'      => $data['quotation']['courier_id'] ?? null,
        'courier_changed' => false,
    );
}


// Hooks para  la creación de orden en Sendu
add_action('woocommerce_order_status_completed', 'sendu_create_order_in_sendu');
add_action('woocommerce_order_status_processing', 'sendu_create_order_in_sendu');
add_action('woocommerce_order_status_on-hold', 'sendu_create_order_in_sendu');


?>
