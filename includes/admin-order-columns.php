<?php
/**
 * Columnas personalizadas Sendu (legacy y nuevo listado wc-orders)
 * - Unificación de lógica
 * - Actualización vía AJAX solo de columnas Sendu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Determina si la funcionalidad de creación manual está habilitada.
 */
function sendu_is_manual_creation_enabled() {
	$settings = get_option( 'woocommerce_sendu_settings', [] );
	return ! empty( $settings['sendu_enable_manual_creation'] ) && in_array( $settings['sendu_enable_manual_creation'], [ 'yes','1','on' ], true );
}

/**
 * Agregar columnas (legacy UI de pedidos).
 */
add_filter( 'manage_edit-shop_order_columns', function( $columns ) {
	if ( ! sendu_is_manual_creation_enabled() ) {
		return $columns;
	}
	if ( ! isset( $columns['sendu_order'] ) ) {
		$columns['sendu_order'] = __( 'Orden Sendu', 'sendu' );
	}
	if ( ! isset( $columns['sendu_comments'] ) ) {
		$columns['sendu_comments'] = __( 'Comentarios Sendu', 'sendu' );
	}
	return $columns;
}, 50 );

/**
 * Agregar columnas (nuevo wc-orders SPA).
 */
add_filter( 'manage_woocommerce_page_wc-orders_columns', function( $columns ) {
	if ( ! sendu_is_manual_creation_enabled() ) {
		return $columns;
	}
	$columns['sendu_order_id'] = __( 'Orden Sendu', 'sendu' );
	$columns['sendu_comments'] = __( 'Comentarios Sendu', 'sendu' );
	return $columns;
}, 20 );

/**
 * Render unificado de columnas.
 */
function sendu_render_order_column_content( $column, $order ) {
	if ( ! $order || ! sendu_is_manual_creation_enabled() ) {
		if ( in_array( $column, [ 'sendu_order','sendu_order_id','sendu_comments' ], true ) ) {
			echo '-';
		}
		return;
	}

	// Columnas de orden
	if ( in_array( $column, [ 'sendu_order', 'sendu_order_id' ], true ) ) {
		$work_order_id = $order->get_meta( '_sendu_work_order_id' );
		if ( $work_order_id ) {
			echo '<strong style="color:#333;">' . esc_html( $work_order_id ) . '</strong>';
		} else {
			$nonce = wp_create_nonce( 'sendu_generate_order_nonce' );
			if ( function_exists( 'sendu_validate_order_data' ) ) {
				$validation = sendu_validate_order_data( $order );
				if ( $validation['status'] === 'error' ) {
					$generate_url = admin_url( 'admin.php?page=sendu_generate_order&order_id=' . $order->get_id() );
					echo '<a href="' . esc_url( $generate_url ) . '" class="button sendu-button-disabled" target="_blank" style="font-size:12px;padding:2px 8px;" title="' . esc_attr__( 'Faltan datos obligatorios - click para revisar', 'sendu' ) . '">' . esc_html__( 'Generar Orden', 'sendu' ) . '</a>';
				} else {
					$cls   = ( $validation['status'] === 'warning' ) ? 'sendu-button-warning' : 'sendu-button-success';
					$title = ( $validation['status'] === 'warning' ) ? __( 'Se creará con valores por defecto en campos faltantes', 'sendu' ) : __( 'Datos completos', 'sendu' );
					echo '<button class="button ' . esc_attr( $cls ) . ' sendu-generate-order-btn" data-order-id="' . esc_attr( $order->get_id() ) . '" data-nonce="' . esc_attr( $nonce ) . '" style="font-size:12px;padding:2px 8px;" title="' . esc_attr( $title ) . '">' . esc_html__( 'Generar Orden', 'sendu' ) . '</button>';
				}
			} else {
				echo '<button class="button sendu-button-success sendu-generate-order-btn" data-order-id="' . esc_attr( $order->get_id() ) . '" data-nonce="' . esc_attr( $nonce ) . '" style="font-size:12px;padding:2px 8px;">' . esc_html__( 'Generar Orden', 'sendu' ) . '</button>';
			}
		}
		return;
	}

	// Columna comentarios
	if ( 'sendu_comments' === $column ) {
		if ( function_exists( 'sendu_get_order_validation_summary' ) ) {
			echo wp_kses_post( sendu_get_order_validation_summary( $order ) );
		} else {
			$comments = $order->get_meta( '_sendu_comments' );
			if ( $comments ) {
				echo esc_html( $comments );
			} else {
				echo '<span style="color:#999;">-</span>';
			}
		}
	}
}

// Hooks de render (legacy y nuevo)
add_action( 'manage_shop_order_posts_custom_column', function( $column, $post_id ) {
	$order = wc_get_order( $post_id );
	sendu_render_order_column_content( $column, $order );
}, 20, 2 );

add_action( 'manage_woocommerce_page_wc-orders_custom_column', function( $column, $order_id ) {
	$order = is_object( $order_id ) ? $order_id : wc_get_order( $order_id );
	sendu_render_order_column_content( $column, $order );
}, 20, 2 );

/**
 * Endpoint AJAX: devuelve fragmento <td> de las dos columnas para refresco.
 */
add_action( 'wp_ajax_sendu_get_order_columns_fragment', function() {
	if ( empty( $_POST['order_id'] ) || empty( $_POST['nonce'] ) ) {
		wp_send_json_error( __( 'Faltan datos', 'sendu' ) );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'sendu_generate_order_nonce' ) ) {
		wp_send_json_error( __( 'Nonce inválido', 'sendu' ) );
	}
	if ( ! current_user_can( 'edit_shop_orders' ) ) {
		wp_send_json_error( __( 'Sin permisos', 'sendu' ) );
	}
	if ( ! sendu_is_manual_creation_enabled() ) {
		wp_send_json_error( __( 'Desactivado', 'sendu' ) );
	}
	$order_id = intval( $_POST['order_id'] );
	$order    = wc_get_order( $order_id );
	if ( ! $order ) {
		wp_send_json_error( __( 'Orden no encontrada', 'sendu' ) );
	}
	ob_start();
	echo '<td class="sendu_order column-sendu_order sendu_order_id column-sendu_order_id" data-sendu-col="order">';
	sendu_render_order_column_content( 'sendu_order_id', $order );
	echo '</td>';

	echo '<td class="sendu_comments column-sendu_comments" data-sendu-col="comments">';
	sendu_render_order_column_content( 'sendu_comments', $order );
	echo '</td>';
	$html = ob_get_clean();
	wp_send_json_success( [ 'html' => $html ] );
} );

/**
 * Estilos y JS en admin: solo si el feature de creación manual está activo.
 * (Antes se imprimían en línea desde el hook admin_head.)
 */
add_action( 'admin_enqueue_scripts', function() {
	if ( ! sendu_is_manual_creation_enabled() ) { return; }

	$base_dir = plugin_dir_path( __FILE__ ) . 'styles/';
	$base_url = plugin_dir_url( __FILE__ ) . 'styles/';

	wp_enqueue_style(
		'sendu-admin-orders',
		$base_url . 'admin-orders.css',
		array(),
		(string) filemtime( $base_dir . 'admin-orders.css' )
	);

	wp_enqueue_script(
		'sendu-admin-orders',
		$base_url . 'admin-orders.js',
		array( 'jquery' ),
		(string) filemtime( $base_dir . 'admin-orders.js' ),
		true
	);

	// Traducciones para el JS (variable global senduI18n).
	wp_localize_script( 'sendu-admin-orders', 'senduI18n', array(
		'generating'      => __( 'Generando...', 'sendu' ),
		'otCreated'       => __( 'OT creada', 'sendu' ),
		'connectionError' => __( 'Error de conexión', 'sendu' ),
		'genericError'    => __( 'Error', 'sendu' ),
	) );
} );
