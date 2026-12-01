<?php
// Bloqueo de acceso directo
if (!defined('ABSPATH')) {
    exit; // Salir si se accede directamente
}

// 🔹 Hook 1: Añadir peso y dimensiones a los pedidos en webhooks
add_filter('woocommerce_webhook_payload', 'sendu_add_product_weight_and_dimensions_to_webhook_payload', 10, 4);

function sendu_add_product_weight_and_dimensions_to_webhook_payload($payload, $resource, $resource_id, $webhook_id) {
    // Verificar si el webhook es para la creación de pedidos
    if ($resource === 'order' && $resource_id) {
        $order = wc_get_order($resource_id); // Obtener el objeto del pedido
        
        if ($order) {
            // Recorrer cada artículo del pedido
            $index = 0;
            foreach ($order->get_items() as $item_id => $item) {
                // Verificar si el artículo es un producto
                if (is_a($item, 'WC_Order_Item_Product')) {
                    $product_id = $item->get_product_id();
                    $product = wc_get_product($product_id);
                    
                    if ($product) {
                        // Obtener peso y dimensiones
                        $weight = $product->get_weight();
                        $length = $product->get_length();
                        $width = $product->get_width();
                        $height = $product->get_height();
                        
                        $formatted_dimensions = "{$length};{$width};{$height}";

                        // Añadir peso y dimensiones a los metadatos del pedido
                        $payload['line_items'][$index]['meta_data'][] = array(
                            'key'   => 'Peso',
                            'value' => $weight,
                        );
                        
                        $payload['line_items'][$index]['meta_data'][] = array(
                            'key'   => 'Dimensiones',
                            'value' => $formatted_dimensions,
                        );
                    }
                }
				
				$index++;
            }
        }
    }
    return $payload;
}


// 🔹 Hook 2: Agregar el método de envío, quotation_id y work_order_id en la pantalla de edición del pedido en WooCommerce
add_action('woocommerce_admin_order_data_after_shipping_address', 'sendu_show_shipping_method_admin', 10, 1);

function sendu_show_shipping_method_admin($order) {
    $shipping_methods = $order->get_shipping_methods(); // Obtener los métodos de envío de la orden
    $quotation_id = $order->get_meta('_sendu_quotation_id', true); // Obtener quotation_id
    $work_order_id = $order->get_meta('_sendu_work_order_id', true); // Obtener work_order_id de Sendu


    if (!empty($shipping_methods)) {
        echo '<p><strong>' . esc_html__('Método de Envío:', 'sendu') . '</strong> ';

        foreach ($shipping_methods as $shipping_method) {
            echo esc_html($shipping_method->get_name()) . ' (' . esc_html($shipping_method->get_method_id()) . ')';
        }

        echo '</p>';
    } else {
        echo '<p><strong>' . esc_html__('Método de Envío:', 'sendu') . '</strong> ' . esc_html__('No definido', 'sendu') . '</p>';
    }

    // Mostrar el quotation_id si está disponible
    if (!empty($quotation_id)) {
        echo '<p><strong>' . esc_html__('Quotation ID:', 'sendu') . '</strong> ' . esc_html($quotation_id) . '</p>';
    } else {
        echo '<p><strong>' . esc_html__('Quotation ID:', 'sendu') . '</strong> ' . esc_html__('No disponible', 'sendu') . '</p>';
    }

    // Mostrar el work_order_id sólo si está disponible
    if (!empty($work_order_id)) {
        echo '<p><strong>' . esc_html__('Work Order ID (Sendu):', 'sendu') . '</strong> ' . esc_html($work_order_id) . '</p>';
    }
}
