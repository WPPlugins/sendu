<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Evitar acceso directo
}


// Inicializar el método de envío
add_action('woocommerce_shipping_init', 'sendu_shipping_method_init');
function sendu_shipping_method_init() {
    class Sendu_Shipping_Method extends WC_Shipping_Method {

        // Opciones cargadas en init(). Se declaran para evitar el aviso de
        // "propiedad dinámica" de PHP 8.2+ (visible con WP_DEBUG).
        public $show_courier;
        public $days_of_preparation;
        public $sendu_enable_order_transfer;
        public $sendu_order_creation_status;
        public $sendu_enable_multicourier;

        // Carga los estilos del menú
        public function enqueue_styles() {
            wp_enqueue_style(
                'sendu-styles', 
                plugin_dir_url(__FILE__) . '../styles/styles.css',
                array(), 
                '1.0.0'
            );
        }
        
        public function __construct() {
            $this->id = 'sendu';
            $this->method_title = __('Sendu', 'sendu');
            $this->method_description = __('Método de envío personalizado de Sendu.', 'sendu');
            $this->enabled = "yes";
            $this->title = "Sendu";

            $this->init();
            add_action('admin_enqueue_scripts', array($this, 'enqueue_styles'));
        }

        public function init() {
            $this->init_form_fields();
            $this->init_settings();

            // Cargar opciones desde la configuración
            $this->title = $this->get_option('custom_label', 'domicilio');
            $this->show_courier = $this->get_option('show_courier', 'no');
            $this->days_of_preparation = $this->get_option('days_of_preparation', '0');
            $this->sendu_enable_order_transfer = $this->get_option('sendu_enable_order_transfer', 'no');
            $this->sendu_order_creation_status = $this->get_option('sendu_order_creation_status', 'completed');
            $this->sendu_enable_multicourier = $this->get_option('sendu_enable_multicourier', 'no');


            // Procesar los ajustes al guardar cambios
            add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
        }
        
        public function process_admin_options() {
            parent::process_admin_options();
        }
        
        public function init_form_fields() {
            $this->form_fields = array(
                
                'access_credentials_title' => array(
                    'title'       => __('Credenciales de acceso', 'sendu'),
                    'type'        => 'title',
                    'description' => __('Configura las credenciales necesarias para conectar con la API de Sendu.', 'sendu'),
                    'class'       => 'form-field-title', // Agregar clase personalizada
                ),
                'x_user_email' => array(
                    'title'       => __('X-User-Email', 'sendu'),
                    'type'        => 'email',
                    'description' => __('Ingresa el email de autenticación para la API de Sendu.', 'sendu'),
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'x_user_token' => array(
                    'title'       => __('X-User-Token', 'sendu'),
                    'type'        => 'text',
                    'description' => __('Ingresa el token de autenticación para la API de Sendu.', 'sendu'),
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'checkout_settings_title' => array(
                    'title'       => __('Checkout', 'sendu'),
                    'type'        => 'title',
                    'description' => __('Configura las opciones relacionadas con el proceso de checkout.', 'sendu'),
                    'class'       => 'form-field-title', // Agregar clase personalizada
                ),
                'sendu_enable_multicourier' => array(
                    'title'       => __('Habilitar modo Multicourier', 'sendu'),
                    'type'        => 'checkbox',
                    'label'       => __('Permitir mostrar múltiples opciones de transporte para que el cliente elija.', 'sendu'),
                    'default'     => 'no',
                    'description' => __('Al activar esta opción, se mostrarán varias empresas de transporte en el checkout y el cliente podrá escoger la que prefiera.', 'sendu'),
                ),

                'show_courier' => array(
                    'title'       => __('Mostrar nombre del transporte', 'sendu'),
                    'type'        => 'checkbox',
                    'label'       => __('Mostrar el nombre de la empresa de transporte seleccionada en el checkout.', 'sendu'),
                    'default'     => 'no',
                    'description' => __('Si está desmarcada, se mostrará la etiqueta personalizada que definas abajo.', 'sendu'),
                ),

                'custom_label' => array(
                    'title'       => __('Etiqueta personalizada', 'sendu'),
                    'type'        => 'text',
                    'description' => __('Texto que se mostrará como nombre del método de envío si no deseas mostrar la empresa de transporte.', 'sendu'),
                    'default'     => __('domicilio', 'sendu'),
                    'desc_tip'    => true,
                ),

                'show_delivery_date' => array(
                    'title'       => __('Mostrar fecha de entrega', 'sendu'),
                    'type'        => 'checkbox',
                    'label'       => __('Mostrar la fecha estimada de entrega en el checkout.', 'sendu'),
                    'default'     => 'yes',
                    'description' => __('Si está desmarcado, la fecha estimada de entrega no se mostrará.', 'sendu'),
                    'desc_tip'    => true,
                ),
                'days_of_preparation' => array(
                    'title'       => __('Días de preparación', 'sendu'),
                    'type'        => 'number',
                    'description' => __('Selecciona la cantidad en días para la preparación del pedido antes del despacho.', 'sendu'),
                    'default'     => '0',
                    'desc_tip'    => true,
                ),
                'sendu_include_insurance' => array(
                    'title'       => __('Mostrar tarifa con seguro de transporte', 'sendu'),
                    'type'        => 'checkbox',
                    'label'       => __('Mostrar costo del envío con seguro incluído al cliente (activo recomendado).', 'sendu'),
                    'default'     => 'yes',
                    'description' => __('Si está desmarcado, el seguro será asumido por la tienda.', 'sendu'),
                ),
                'sendu_settings_title' => array(
                    'title'       => __('Configuración de Sendu', 'sendu'),
                    'type'        => 'title',
                    'description' => __('Opciones para la transferencia de órdenes a Sendu.', 'sendu'),
                    'class'       => 'form-field-title',
                ),
                'sendu_enable_order_transfer' => array(
                    'title'       => __('Activar transferencia de órdenes', 'sendu'),
                    'type'        => 'checkbox',
                    'label'       => __('Habilitar la transferencia automática de órdenes a Sendu.', 'sendu'),
                    'default'     => 'yes',
                ),
                'sendu_order_creation_status' => array(
                    'title'       => __('Estado para creación de orden en Sendu', 'sendu'),
                    'type'        => 'select',
                    'description' => __(
                        'Selecciona en qué estado se debe crear la orden en Sendu.<br><br>
                        <strong>Importante:</strong><br>
                        - Las órdenes en estado <strong>"Procesando"</strong> y <strong>"Completado"</strong> se envían <strong>solo si están pagadas</strong>.<br>
                        - Las órdenes en estado <strong>"En espera"</strong> se envían <strong>incluso si no están pagadas</strong>. Úsalo con precaución.',
                        'sendu'
                    ),
                    'default'     => 'completed',
                    'options'     => array(
                        'completed'  => __('Completado', 'sendu'),
                        'processing' => __('Procesando', 'sendu'),
                        'on-hold'    => __('En espera', 'sendu')
                    ),
                ),
                'sendu_enable_manual_creation' => array(
                    'title'       => __('Habilitar creación manual desde el admin', 'sendu'),
                    'type'        => 'checkbox',
                    'label'       => __('Mostrar columnas y botones para crear órdenes manualmente desde la lista de órdenes de WooCommerce.', 'sendu'),
                    'default'     => 'no',
                    'description' => __('Cuando esté activado, verás columnas adicionales en la lista de órdenes con botones para generar órdenes en Sendu manualmente.', 'sendu'),
                ),
                'sendu_include_order_notes' => array(
                    'title'       => __('Incluir notas del comprador', 'sendu'),
                    'type'        => 'checkbox',
                    'label'       => __('Agregar la nota del pedido que el cliente escribe en el checkout al complemento de dirección enviado a Sendu.', 'sendu'),
                    'default'     => 'no',
                    'description' => __('La nota se agrega al final del complemento de dirección, separada por un punto, para distinguirla del resto del complemento.', 'sendu'),
                    'desc_tip'    => true,
                ),

                'advanced_settings_title' => array(
                    'title'       => __('Configuración avanzada', 'sendu'),
                    'type'        => 'title',
                    'description' => __('Personaliza el campo donde se guarda el RUT. Esto es útil si usas plugins personalizados o campos extra.', 'sendu'),
                    'class'       => 'form-field-title',
                ),

                'sendu_enable_meta_rut' => array(
                    'title'       => __('Activar metadato para RUT', 'sendu'),
                    'label'       => __('Si se activa, el RUT se obtiene desde un metadato personalizado.', 'sendu'),
                    'type'        => 'checkbox',
                    'default'     => 'no',
                ),

                'sendu_rut_field_key' => array(
                    'title'       => __('Campo para obtener RUT', 'sendu'),
                    'type'        => 'text',
                    'description' => __('Por defecto es "_billing_rut". Si usas un campo personalizado en la orden, indícalo exactamente como está registrado, incluyendo el guión bajo si corresponde (ej: "_billing_rut").', 'sendu'),
                    'default'     => '_billing_rut',
                    'desc_tip'    => true,
                ),
            );
        }
        
        public function calculate_shipping($package = array()) {
            // Se llama a la funcion para obtener el costo desde la API:
            $cost = $this->get_cost_from_api($package);

            // Si está activado multicourier, las tarifas ya se agregaron dentro de get_cost_from_api() y se corta aquí.
            if ($this->sendu_enable_multicourier === 'yes') {
                return;
            }

            if ($cost !== false) {
                // Determinar el título dinámico según la configuración
                $label_base = ($this->get_option('show_courier') === 'yes' && $this->courier_name)
                    ? $this->courier_name 
                    : $this->get_option('custom_label', 'domicilio');

                $show_delivery_date = $this->get_option('show_delivery_date', 'yes');
                $days = WC()->session->get('sendu_transit_days');

                if ($show_delivery_date === 'yes' && $days) {
                    $estimated_date = $this->sendu_calculate_delivery_date($days);
                    $label = "{$label_base} {$estimated_date}";
                } else {
                    $label = $label_base;
                }

                if ((float)$cost === 0.0) {
                    $label .= ' Gratis';
                }

                $rate = array(
                    'id'    => $this->id,
                    'label' => $label,
                    'cost'  => $cost,
                    'calc_tax' => 'per_order',
                );
                $this->add_rate($rate);
            }
        }

        private function get_cost_from_api($package) {
            // --- Reutilización de cotizaciones en sesión (control de repetición) ---
            $destination = isset($package['destination']) && is_array($package['destination'])
                ? $package['destination']
                : array();

            $cart_hash = $this->sendu_generate_cart_hash();

            // Huella mínima del destino + carrito (solo comuna y carrito)
            $fingerprint_data = array(
                'state'     => $destination['state']     ?? '',
                'cart_hash' => $cart_hash,
            );
            $fingerprint = md5(json_encode($fingerprint_data));

            $last_fingerprint  = WC()->session->get('sendu_last_fingerprint');
            $all_sendu_options = WC()->session->get('sendu_all_options', array());

            // Si nada cambió (mismo destino + mismo carrito), reutilizar cotizaciones
            if (
                $this->sendu_enable_multicourier === 'yes' &&
                $last_fingerprint === $fingerprint &&
                !empty($all_sendu_options)
            ) {
                foreach ($all_sendu_options as $quotation_id => $option) {
                    $cost = (float)$option['customer_cost'];
                    $courier_name = $this->sendu_find_courier_name($option['courier_id']);
                    $label = $courier_name;

                    if ($this->get_option('show_delivery_date') === 'yes') {
                        $estimated_date = $this->sendu_calculate_delivery_date($option['transit_days']);
                        $label .= " " . $estimated_date;
                    }

                    // Mantener comportamiento de etiquetas gratis también al reutilizar
                    if ((float)$cost === 0.0) {
                        $label .= ' Gratis';
                    }

                    $this->add_rate(array(
                        'id'    => $this->id . ":$quotation_id",
                        'label' => $label,
                        'cost'  => $cost,
                    ));
                }

                return;
            }

            // Validar si viene comuna desde el checkout
            if (empty($package['destination']['state'])) {
                sendu_custom_log("⚠️ No se encontró la comuna de destino (state). El proceso de cotización ha sido cancelado.");
                return false;
            }

            // Cargar el diccionario de comunas desde la ruta del plugin
            $comunas = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../data/comunas.json'), true);

            // Extraer y sanitizar el valor de la comuna desde el checkout sino encuentra, devielve el array completo
            if (isset($package['destination']['state'])) {
                $city = sanitize_text_field($package['destination']['state']);
            }

            // Buscar el ID de la comuna
            $city_id = sendu_get_comuna_id($city);

            if (!$city_id) {
                sendu_custom_log("⚠️ Comuna no encontrada: '{$city}'. No se pudo cotizar.");
                return false; // No limpiar sesión
            }

            // Calcular parámetros dinámicos a partir del carrito de compras
            $weight = 0;
            $price_products = 0;
            $volume = 0;

            foreach (WC()->cart->get_cart() as $cart_item) {
                $product = $cart_item['data'];
                $quantity = $cart_item['quantity'];

                // Validar peso y dimensiones; usar valores predeterminados si faltan
                $product_weight = $product->get_weight() ?: 1; // Peso predeterminado
                $product_length = $product->get_length() ?: 10; // Largo predeterminado
                $product_width = $product->get_width() ?: 10;  // Ancho predeterminado
                $product_height = $product->get_height() ?: 10; // Alto predeterminado

                // Log para productos con valores reemplazados
                if (!$product->get_weight() || !$product->get_length() || !$product->get_width() || !$product->get_height()) {
                    $missing_fields = [];
                    if (!$product->get_weight()) $missing_fields[] = 'peso';
                    if (!$product->get_length()) $missing_fields[] = 'largo';
                    if (!$product->get_width()) $missing_fields[] = 'ancho';
                    if (!$product->get_height()) $missing_fields[] = 'alto';

                    sendu_custom_log("⚠️ Producto {$product->get_id()} sin " . implode(', ', $missing_fields) . ". Usando valor predeterminado.");
                }

                // Sumar el peso total
                $weight += $product_weight * $quantity;

                // Sumar el volumen total
                $product_volume = $product_length * $product_width * $product_height;
                $volume += $product_volume * $quantity;

                // Sumar el precio total
                $price_products += $product->get_price() * $quantity;
            }

            // Calcular dimensiones cúbicas
            $dimension = round(pow($volume, 1/3),1);
            $height = $large = $deep = $dimension;

            // En caso de que esté activado el modo multicourier, se usa un endpoint diferente
            if ($this->sendu_enable_multicourier === 'yes') {
                $user_token = $this->get_option('x_user_token');
                $user_email = $this->get_option('x_user_email');

                $headers = array(
                    'accept' => 'application/json',
                    'X-User-Token' => $user_token,
                    'X-User-Email' => $user_email,
                );

                $url = "https://app.sendu.cl/api/v2/multicourier_quotation?to=$city_id&weight=$weight&price_products=$price_products&height=$height&large=$large&deep=$deep";
                sendu_custom_log("🌐 Multicourier API Call: $url");

                $response = wp_remote_get($url, array('headers' => $headers));
                $body = wp_remote_retrieve_body($response);

                sendu_custom_log("📥 Multicourier API Response [$url]: $body");

                $data = json_decode($body, true);

                if (empty($data['quotations'])) {
                    // Limpiar opciones previas para evitar reutilización de datos antiguos
                    WC()->session->set('sendu_all_options', array());
                    return false;
                }

                // Reconstruir completamente el mapa de opciones para esta cotización
                $all_sendu_options = array();

                foreach ($data['quotations'] as $i => $option) {
                    $cost = (float)$option['customer_cost'];
                    $quotation_id = $option['quotation_id'];
                    $courier_id = $option['courier_id'];
                    // $service = ucfirst($option['service_type']); // Variable eliminada para evitar mostrar servicio
                    $days = $option['transit_days'];

                    // Si no incluye seguro
                    if ($this->get_option('sendu_include_insurance') === 'no') {
                        $cost -= (float)$option['insurance_amount'];
                        $cost = max(0, $cost); // Evitar negativo
                    }

                    $courier_name = $this->sendu_find_courier_name($courier_id) ?? "Courier $courier_id";

                    $days_of_preparation = (int) $this->get_option('days_of_preparation', 0);
                    $total_days = $days + $days_of_preparation;
                    // revisa si está activada la opción de mostrar fecha de entrega
                    $show_delivery_date = $this->get_option('show_delivery_date', 'yes');

                    if ($show_delivery_date === 'yes') {
                        $estimated_date = $this->sendu_calculate_delivery_date($total_days);
                        $label = "{$courier_name} {$estimated_date}";
                    } else {
                        $label = $courier_name;
                    }
                    if ((float)$cost === 0.0) {
                        $label .= ' Gratis';
                    }


                    $all_sendu_options[$quotation_id] = [
                        'quotation_id'  => $quotation_id,
                        'courier_id'    => $courier_id,
                        'comuna_id'     => $city_id, // comuna real cotizada, para detectar/corregir mismatches por carrera de sesión
                        'transit_days'  => $total_days,
                        'service_type'  => '', // Vacío para evitar mostrar servicio
                        'customer_cost' => $cost
                    ];

                    $this->add_rate(array(
                        'id'    => $this->id . ":$quotation_id",
                        'label' => $label,
                        'cost'  => $cost,
                        // 'meta_data' eliminado porque ya no se utiliza
                    ));

                    sendu_custom_log("➕ Quotation ID: $quotation_id | Courier: $courier_id | Cost: $cost");
                }

                // Persistir en sesión solo las opciones de esta combinación destino+carrito
                WC()->session->set('sendu_all_options', $all_sendu_options);
                WC()->session->set('sendu_last_fingerprint', $fingerprint);

                // Importante: No retornar nada aquí, porque ya se llamó a add_rate()
                return;
            }


            // Construir URL
            $url = "https://app.sendu.cl/api/v2/quotation?to=$city_id&weight=$weight&price_products=$price_products&height=$height&large=$large&deep=$deep";

            // Configurar headers de la solicitud
            
            $user_token = $this->get_option('x_user_token');
            $user_email = $this->get_option('x_user_email');
                        
            $headers = array(
                'accept' => 'application/json',
                'X-User-Token' => $user_token,
                'X-User-Email' => $user_email,
            );

            sendu_custom_log("🌐 API Call: $url");

            $response = wp_remote_get($url, array('headers' => $headers));

            if (is_wp_error($response)) {
                sendu_custom_log("❌ API Error [$url]: " . $response->get_error_message());
                return false; // Valor por defecto en caso de error
            }

            $body = wp_remote_retrieve_body($response);
            sendu_custom_log("📥 API Response [$url]: $body");

            $data = json_decode($body, true);

            if (!empty($data['quotation']['quotation_id'])) {
                $quotation_id = sanitize_text_field($data['quotation']['quotation_id']);

                // Guardar quotation_id en la sesión
                WC()->session->set('sendu_quotation_id', $quotation_id);
                // Guardar junto la comuna real cotizada (mismo request, sin riesgo de carrera),
                // para poder detectar/corregir mismatches de sesión al crear la orden.
                WC()->session->set('sendu_quotation_comuna_id', $city_id);
            } else {
                sendu_custom_log("⚠️ quotation_id no encontrado en la respuesta de la API.");
            }

            if (empty($data)) {
                sendu_custom_log('⚠️ Respuesta vacía o inválida (no es JSON).');
                return false; // Valor por defecto en caso de error
            }

            // Guardar el nombre del courier
            if (isset($data['quotation']['courier_id']) && !empty($data['quotation']['courier_id'])) {
                $courier_id = sanitize_text_field($data['quotation']['courier_id']);
                $this->courier_name = $this->sendu_find_courier_name($courier_id);
                WC()->session->set('sendu_courier_id', $courier_id);
            } else {
                sendu_custom_log("⚠️ courier_id no encontrado en la respuesta. Usando etiqueta por defecto ('domicilio').");
                $this->courier_name = __('domicilio', 'sendu'); // Valor por defecto
            }

            // Verificar existencia del campo 'transit_days'
            if (isset($data['quotation']['transit_days'])) {
                $transit_days = (int) $data['quotation']['transit_days'];
                // Obtener los días de preparación configurados
                $days_of_preparation = (int) $this->get_option('days_of_preparation', 0);

                // Calcular la suma de días
                $total_days = $transit_days + $days_of_preparation;

                // Guardar la suma total en la sesión
                WC()->session->set('sendu_transit_days', $total_days);
            } else {
                sendu_custom_log("⚠️ transit_days no encontrado en la respuesta. No se mostrará fecha estimada.");
                WC()->session->set('sendu_transit_days', null); // Limpiar sesión si no existe
            }

            // Verificar existencia del campo 'customer_cost'
            if (isset($data['quotation']['customer_cost'])) {
                $customer_cost = (float) $data['quotation']['customer_cost'];

                // Verificar si debe descontar el seguro
                $include_insurance = $this->get_option('sendu_include_insurance', 'yes');

                if ($include_insurance === 'no' && isset($data['quotation']['insurance_amount'])) {
                    $insurance_amount = (float) $data['quotation']['insurance_amount'];
                    $customer_cost -= $insurance_amount;

                    // Evitar costos negativos
                    if ($customer_cost < 0) {
                        $customer_cost = 0;
                    }
                }

                return $customer_cost;
            }

            // Manejar caso en que 'customer_cost' no esté presente
            sendu_custom_log('⚠️ customer_cost no encontrado en la respuesta.');
            return false; // Valor por defecto
        }


        private function sendu_find_courier_name($courier_id) {
            // Ruta al archivo courier.json
            $file_path = plugin_dir_path(__FILE__) . '../data/couriers.json';
            
            // Verificar si el archivo existe
            if (!file_exists($file_path)) {
                sendu_custom_log("Archivo courier.json no encontrado en: $file_path");
                return null;
            }
        
            // Cargar el diccionario de couriers
            $couriers = json_decode(file_get_contents($file_path), true);
            
            // Buscar el nombre del courier por ID
            foreach ($couriers as $courier) {
                if ((int)$courier[0] === (int)$courier_id) {
                    return $courier[1]; // Retorna el nombre del courier
                }
            }
        
            // Si no se encuentra el ID, registrar en el log
            sendu_custom_log("Courier ID $courier_id no encontrado en el diccionario.");
            return null; // Retorna null si no se encuentra
        }


        private function sendu_calculate_delivery_date($total_days, $now = null) {

            // Avanza día a día contando solo días hábiles (excluye fines de semana y feriados),
            // en vez de sumar días corridos y ajustar solo la fecha final.
            // La zona horaria se fija explícitamente (Chile) en vez de depender de la zona
            // por defecto de PHP (que el logger de support_logic.php altera globalmente).
            // $now solo se usa para pruebas (simular fecha y hora de la compra).
            $tz = new DateTimeZone('America/Santiago');
            $now = $now ? $now : new DateTimeImmutable('now', $tz);
            $date = $now->setTime(0, 0);

            // Si la compra cae en un día no hábil (sábado, domingo, feriado), se cuenta como si fuera
            // el siguiente día hábil (a primera hora). Sin esto, un sábado se trataba como un viernes
            // y prometía entrega un día antes de lo posible.
            // La hora de corte NO se maneja aquí: Sendu ya la incluye en el transit_days que devuelve la API.
            if (!sendu_is_business_day($date->format('Y-m-d'))) {
                do {
                    $date = $date->modify('+1 day');
                } while (!sendu_is_business_day($date->format('Y-m-d')));
            }

            $days_counted = 0;

            while ($days_counted < $total_days) {
                $date = $date->modify('+1 day');
                if (sendu_is_business_day($date->format('Y-m-d'))) {
                    $days_counted++;
                }
            }

            return wp_date('l j \d\e F', $date->setTime(12, 0)->getTimestamp(), $tz);
        }



        private function sendu_generate_cart_hash() {
            $cart_data = array();

            foreach (WC()->cart->get_cart() as $item) {
                $product = $item['data'];
                $cart_data[] = array(
                    'id' => $product->get_id(),
                    'qty' => $item['quantity'],
                    'w' => $product->get_weight(),
                    'l' => $product->get_length(),
                    'h' => $product->get_height(),
                    'd' => $product->get_width(),
                );
            }

            return md5(json_encode($cart_data));
        }

        private function get_courier_icon($courier_id) {
            $logos = array(
                '1' => 'blueexpress.png',     // Bluexpress
                '2' => 'chilexpress.png',     // Chilexpress
                '3' => 'correos.png',         // Correos
                '4' => 'starken.png',         // Starken
                '6' => 'ots.png',             // Ots
                '7' => 'homedelivery.png',    // HomeDelivery
            );
            
            if (isset($logos[$courier_id])) {
                $logo_url = plugin_dir_url(__FILE__) . 'logos/' . $logos[$courier_id];
                return '<img src="' . esc_url($logo_url) . '" alt="' . esc_attr($this->sendu_find_courier_name($courier_id)) . '" class="sendu-courier-logo">';
            }
            
            return ''; // No hay logo para otros couriers
        }
    }
}


// Agregar el método a WooCommerce
add_filter('woocommerce_shipping_methods', 'sendu_add_shipping_method');
function sendu_add_shipping_method($methods) {
    $methods['sendu'] = 'Sendu_Shipping_Method';
    return $methods;
}

// Callback para la página de Ajustes
function sendu_settings_page() {
    // Redirigir al menú de configuración existente del método de envío personalizado Sendu
    wp_safe_redirect(admin_url('admin.php?page=wc-settings&tab=shipping&section=sendu'));
    exit;
}


// Función para verificar si un día es hábil
function sendu_is_business_day($date) {
    // Lista de festivos en Chile (actualízala según corresponda)
    $holidays = [
        // Feriados 2025
        '2025-01-01', // Año Nuevo
        '2025-03-28', // Viernes Santo
        '2025-03-29', // Sábado Santo
        '2025-05-01', // Día del Trabajador
        '2025-05-21', // Día de las Glorias Navales
        '2025-06-20', // Día Nacional de los Pueblos Indígenas
        '2025-06-29', // San Pedro y San Pablo
        '2025-07-16', // Día de la Virgen del Carmen
        '2025-08-15', // Asunción de la Virgen
        '2025-09-18', // Fiestas Patrias
        '2025-09-19', // Día de las Glorias del Ejército
        '2025-10-12', // Encuentro de Dos Mundos
        '2025-10-31', // Día de las Iglesias Evangélicas y Protestantes
        '2025-11-01', // Día de Todos los Santos
        '2025-12-08', // Inmaculada Concepción
        '2025-12-25', // Navidad
    
        // Feriados 2026
        '2026-01-01', // Año Nuevo
        '2026-04-03', // Viernes Santo
        '2026-04-04', // Sábado Santo
        '2026-05-01', // Día del Trabajador
        '2026-05-21', // Día de las Glorias Navales
        '2026-06-20', // Día Nacional de los Pueblos Indígenas
        '2026-06-29', // San Pedro y San Pablo
        '2026-07-16', // Día de la Virgen del Carmen
        '2026-08-15', // Asunción de la Virgen
        '2026-09-18', // Fiestas Patrias
        '2026-09-19', // Día de las Glorias del Ejército
        '2026-10-12', // Encuentro de Dos Mundos
        '2026-10-31', // Día de las Iglesias Evangélicas y Protestantes
        '2026-11-01', // Día de Todos los Santos
        '2026-12-08', // Inmaculada Concepción
        '2026-12-25', // Navidad

        // Feriados 2027
        '2027-01-01', // Año Nuevo
        '2027-03-26', // Viernes Santo
        '2027-03-27', // Sábado Santo
        '2027-05-01', // Día del Trabajador
        '2027-05-21', // Día de las Glorias Navales
        '2027-06-21', // Día Nacional de los Pueblos Indígenas
        '2027-06-28', // San Pedro y San Pablo
        '2027-07-16', // Día de la Virgen del Carmen
        '2027-08-15', // Asunción de la Virgen
        '2027-09-18', // Fiestas Patrias
        '2027-09-19', // Día de las Glorias del Ejército
        '2027-10-11', // Encuentro de Dos Mundos
        '2027-10-31', // Día de las Iglesias Evangélicas y Protestantes
        '2027-11-01', // Día de Todos los Santos
        '2027-12-08', // Inmaculada Concepción
        '2027-12-25', // Navidad

        // Feriados 2028
        '2028-01-01', // Año Nuevo
        '2028-04-14', // Viernes Santo
        '2028-04-15', // Sábado Santo
        '2028-05-01', // Día del Trabajador
        '2028-05-21', // Día de las Glorias Navales
        '2028-06-20', // Día Nacional de los Pueblos Indígenas
        '2028-06-26', // San Pedro y San Pablo
        '2028-07-16', // Día de la Virgen del Carmen
        '2028-08-15', // Asunción de la Virgen
        '2028-09-18', // Fiestas Patrias
        '2028-09-19', // Día de las Glorias del Ejército
        '2028-10-09', // Encuentro de Dos Mundos
        '2028-10-27', // Día de las Iglesias Evangélicas y Protestantes
        '2028-11-01', // Día de Todos los Santos
        '2028-12-08', // Inmaculada Concepción
        '2028-12-25', // Navidad

        // Feriados 2029
        '2029-01-01', // Año Nuevo
        '2029-03-30', // Viernes Santo
        '2029-03-31', // Sábado Santo
        '2029-05-01', // Día del Trabajador
        '2029-05-21', // Día de las Glorias Navales
        '2029-06-20', // Día Nacional de los Pueblos Indígenas
        '2029-07-02', // San Pedro y San Pablo
        '2029-07-16', // Día de la Virgen del Carmen
        '2029-08-15', // Asunción de la Virgen
        '2029-09-18', // Fiestas Patrias
        '2029-09-19', // Día de las Glorias del Ejército
        '2029-10-15', // Encuentro de Dos Mundos
        '2029-11-01', // Día de Todos los Santos
        '2029-11-02', // Día de las Iglesias Evangélicas y Protestantes
        '2029-12-08', // Inmaculada Concepción
        '2029-12-25', // Navidad

        // Feriados 2030
        '2030-01-01', // Año Nuevo
        '2030-04-19', // Viernes Santo
        '2030-04-20', // Sábado Santo
        '2030-05-01', // Día del Trabajador
        '2030-05-21', // Día de las Glorias Navales
        '2030-06-21', // Día Nacional de los Pueblos Indígenas
        '2030-06-29', // San Pedro y San Pablo
        '2030-07-16', // Día de la Virgen del Carmen
        '2030-08-15', // Asunción de la Virgen
        '2030-09-18', // Fiestas Patrias
        '2030-09-19', // Día de las Glorias del Ejército
        '2030-10-12', // Encuentro de Dos Mundos
        '2030-10-31', // Día de las Iglesias Evangélicas y Protestantes
        '2030-11-01', // Día de Todos los Santos
        '2030-12-08', // Inmaculada Concepción
        '2030-12-25', // Navidad
    ];
    

    $weekday = (int) (new DateTimeImmutable($date, new DateTimeZone('America/Santiago')))->format('N'); // 1 (Lunes) a 7 (Domingo)

    // Verificar si es fin de semana o feriado
    return !($weekday >= 6 || in_array($date, $holidays));
}


// Hook para transferir datos de multicourier a formato estándar cuando se selecciona método
add_action('woocommerce_checkout_update_order_review', 'sendu_update_selected_shipping_data');
function sendu_update_selected_shipping_data($posted_data) {
    // Parsear los datos posteados
    parse_str($posted_data, $data);
    
    if (isset($data['shipping_method']) && is_array($data['shipping_method'])) {
        $chosen_method = $data['shipping_method'][0];
        
        // Verificar si es un método Sendu con quotation_id
        if (strpos($chosen_method, 'sendu:') !== false) {
            $quotation_id = str_replace('sendu:', '', $chosen_method);
            
            // Obtener datos de multicourier si existen
            $all_sendu_options = WC()->session->get('sendu_all_options', array());
            if (isset($all_sendu_options[$quotation_id])) {
                $selected_data = $all_sendu_options[$quotation_id];
                
                // Transferir a variables estándar de sesión
                WC()->session->set('sendu_quotation_id', $selected_data['quotation_id']);
                WC()->session->set('sendu_courier_id', $selected_data['courier_id']);
                WC()->session->set('sendu_transit_days', $selected_data['transit_days']);
                WC()->session->set('sendu_quotation_comuna_id', $selected_data['comuna_id'] ?? null);
                
                sendu_custom_log("🔄 Multicourier: Transferidos datos de quotation_id $quotation_id a variables estándar de sesión");
            }
        }
    }
}


// Normalizador único para comunas
if (!function_exists('sendu_normalize_text')) {
    function sendu_normalize_text($text) {
        if (empty($text)) return '';

        // Minúsculas y normalización UTF-8
        $text = mb_strtolower($text, 'UTF-8');

        // Reemplazar tildes, diéresis, etc. pero NO la ñ
        $unwanted_array = [
            'á' => 'a','é' => 'e','í' => 'i','ó' => 'o','ú' => 'u',
            'à' => 'a','è' => 'e','ì' => 'i','ò' => 'o','ù' => 'u',
            'ä' => 'a','ë' => 'e','ï' => 'i','ö' => 'o','ü' => 'u'
        ];
        $text = strtr($text, $unwanted_array);

        // Eliminar espacios extra
        return trim($text);
    }
}

if (!function_exists('sendu_get_comuna_id')) {
    function sendu_get_comuna_id($input_name) {
        $file_path = plugin_dir_path(__FILE__) . '../data/comunas.json';
        if (!file_exists($file_path)) {
            sendu_custom_log("[Sendu] Archivo comunas.json no encontrado en: $file_path");
            return false;
        }

        $comunas = json_decode(file_get_contents($file_path), true);
        if (!$comunas) {
            sendu_custom_log("[Sendu] Error al decodificar comunas.json");
            return false;
        }

        $normalized_input = sendu_normalize_text($input_name);

        foreach ($comunas as $comuna) {
            if (is_array($comuna)) {
                // array indexado
                if (isset($comuna[0], $comuna[1]) && sendu_normalize_text($comuna[1]) === $normalized_input) {
                    return $comuna[0];
                }
                // array asociativo
                if (isset($comuna['id'], $comuna['name']) && sendu_normalize_text($comuna['name']) === $normalized_input) {
                    return $comuna['id'];
                }
            }
        }

        // 🔎 Log de diagnóstico si no se encuentra
        sendu_custom_log("[Sendu] Comuna '{$input_name}' no encontrada. Normalizada='{$normalized_input}'");
        return false;
    }
}
