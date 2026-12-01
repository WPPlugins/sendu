<?php

if (!defined('ABSPATH')) {
    exit; // Evitar acceso directo
}

function sendu_welcome_page() {
    // Ruta al archivo de estilos
    $styles_url = plugin_dir_url(__FILE__) . 'styles/styles.css';
    wp_enqueue_style('sendu-styles', $styles_url, array(), (string) filemtime(plugin_dir_path(__FILE__) . 'styles/styles.css'));

    // Ruta al logo
    $logo_url = plugin_dir_url(__FILE__) . 'assets/logo.jpg';

    ?>
    <div class="sendu-container">
        <div class="sendu-header">
            <div class="sendu-logo-wrapper">
                <img src="<?php echo esc_url($logo_url); ?>" alt="Logo de Sendu" class="sendu-logo">
            </div>
            <h1> Bienvenidos a Sendu!
            </h1>
        </div>
        <div class="sendu-content">
            <p class="sendu-description">
                Sendu es un plugin de integración con WooCommerce que facilita la gestión logística de tu tienda en línea.
            </p>
            <p class="sendu-plugin-info">
                Este plugin te permite cotizar y administrar envíos con múltiples transportistas de última milla en Chile.
            </p>
            <div class="sendu-links">
                <a href="https://sendu.cl/woocommerce/" target="_blank" class="sendu-button">Manual de instalación</a>
                <a href="https://sendu.cl/contacto/" target="_blank" class="sendu-button">Contacto</a>
            </div>
        </div>
    </div>
    <?php
}


