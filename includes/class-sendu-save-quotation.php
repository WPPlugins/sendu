<?php
if (!defined('ABSPATH')) {
    exit; // Salir si se accede directamente
}

class Sendu_Save_Quotation {

    public function __construct() {
        // Hook para almacenar el quotation_id y courier_id en la orden
        add_action('woocommerce_checkout_create_order', array($this, 'save_quotation_id_in_order'), 10, 2);
    }

    /**
     * Guarda el quotation_id y courier_id en los metadatos del pedido y los registra en el log con información clave.
     *
     * @param WC_Order $order Objeto de la orden de WooCommerce.
     * @param array $data Datos de la orden.
     */
    public function save_quotation_id_in_order($order, $data) {
        $chosen_methods = WC()->session->get('chosen_shipping_methods');
        if (empty($chosen_methods)) {
            return; // nada elegido
        }
        $chosen_method = $chosen_methods[0];
        // Aceptar 'sendu' (tarifa única) o 'sendu:ID' (multicourier / single con ID)
        if ($chosen_method !== 'sendu' && strpos($chosen_method, 'sendu:') !== 0) {
            return; // no es método Sendu
        }

        // Determinar chosen_id: si formato 'sendu:ID' extraerlo; si solo 'sendu', usar el de sesión.
        $chosen_id = (strpos($chosen_method, 'sendu:') === 0)
            ? substr($chosen_method, 6)
            : WC()->session->get('sendu_quotation_id');

        if (empty($chosen_id)) {
            sendu_custom_log("⚠️ Sin quotation_id disponible en sesión al crear la orden.");
        }

        // Leer datos desde la sesión
        $quotation_id = WC()->session->get('sendu_quotation_id');
        $courier_id   = WC()->session->get('sendu_courier_id');
        $transit_days = WC()->session->get('sendu_transit_days');
        $quotation_comuna_id = WC()->session->get('sendu_quotation_comuna_id');

        // Validar que el quotation_id de sesión coincida con el elegido
        if ($quotation_id && $chosen_id && $quotation_id !== $chosen_id) {
            sendu_custom_log("⚠️ Mismatch detectado: chosen_id=$chosen_id pero session quotation_id=$quotation_id. Sobrescribiendo con chosen_id.");
            $quotation_id = $chosen_id;
        }

        // Guardar metadatos en la orden
        if ($quotation_id) {
            $order->update_meta_data('_sendu_quotation_id', $quotation_id);
            sendu_custom_log("📝 quotation_id guardado en la orden: " . $quotation_id);
        }

        if ($courier_id) {
            $order->update_meta_data('_sendu_courier_id', $courier_id);
        }

        if ($transit_days) {
            $order->update_meta_data('_sendu_transit_days', $transit_days);
        }

        if ($quotation_comuna_id) {
            // Comuna con la que efectivamente se generó $quotation_id (capturada en el mismo
            // request que la cotización, sin riesgo de carrera). Permite detectar y corregir
            // en sendu_create_order_in_sendu() si la sesión quedó desincronizada de la comuna
            // real de envío del pedido.
            $order->update_meta_data('_sendu_quotation_comuna_id', $quotation_comuna_id);
        }

        if (!$quotation_id && !$courier_id && !$transit_days) {
            sendu_custom_log("⚠️ No se encontraron datos Sendu en la sesión al crear la orden.");
        }

        $order->save();
    }
}

// Inicializa la clase
new Sendu_Save_Quotation();
