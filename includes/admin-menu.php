<?php
if (!defined('ABSPATH')) {
    exit; // Evitar acceso directo
}

// Agregar menú al sidebar de WordPress
add_action('admin_menu', 'sendu_add_admin_menu');

function sendu_add_admin_menu() {
    // Menú principal (sin callback directo)
    add_menu_page(
        'Sendu',                    // Título del menú principal
        'Sendu',                    // Título del menú principal
        'manage_options',           // Capacidad necesaria
        'sendu-main-menu',          // Slug del menú principal
        '__return_null',            // Callback vacío
        'dashicons-admin-generic',  // Icono del menú
        58                          // Posición en el sidebar (después de WooCommerce)
    );

    // Submenú: Sendu (Página de bienvenida)
    add_submenu_page(
        'sendu-main-menu',          // Slug del menú principal
        'Bienvenidos',              // Título de la página
        'Sendu',                    // Título del submenú (repite el título del menú principal)
        'manage_options',           // Capacidad necesaria
        'sendu-main-menu',          // Slug del submenú
        'sendu_welcome_page'        // Callback para mostrar la página
    );

    // Submenú: Ajustes
    add_submenu_page(
        'sendu-main-menu',          // Slug del menú principal
        'Ajustes',                  // Título de la página
        'Ajustes',                  // Título del submenú
        'manage_options',           // Capacidad necesaria
        'sendu-settings',           // Slug del submenú
        'sendu_settings_page'       // Callback para mostrar la página
    );

    // Submenú: Logs
    add_submenu_page(
        'sendu-main-menu',          // Slug del menú principal
        'Logs',                     // Título de la página
        'Logs',                     // Título del submenú
        'manage_options',           // Capacidad necesaria
        'sendu-logs',               // Slug del submenú
        'sendu_logs_page'           // Callback para mostrar la página
    );
}
