<?php
/**
 * Plugin Name: GJ Formulaire
 * Description: Formulaire de contact sécurisé pour Blueline avec routage automatique.
 * Version: 1.4.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Jonhson Ratsimabaherison
 * Text Domain: gj-formulaire
 */

if (!defined('ABSPATH')) {
    exit;
}

define('BCM_VERSION', '1.4.0');
define('BCM_FILE', __FILE__);
define('BCM_PATH', plugin_dir_path(__FILE__));
define('BCM_URL', plugin_dir_url(__FILE__));

/*
 * Nouvelle version pour forcer la mise à jour
 * de la structure de la base de données.
 */
define('BCM_DB_VERSION', '1.4.0');

require_once BCM_PATH . 'includes/class-bcm-database.php';
require_once BCM_PATH . 'includes/class-bcm-form-builder.php';
require_once BCM_PATH . 'includes/class-bcm-security.php';
require_once BCM_PATH . 'includes/class-bcm-routing.php';
require_once BCM_PATH . 'includes/class-bcm-mailer.php';
require_once BCM_PATH . 'includes/class-bcm-form.php';
require_once BCM_PATH . 'includes/class-bcm-form-editor.php';
require_once BCM_PATH . 'includes/class-bcm-admin.php';
require_once BCM_PATH . 'includes/class-bcm-settings.php';

/*
 * Planification quotidienne de la purge automatique.
 */
register_activation_hook(
    __FILE__,
    function () {
        if (!wp_next_scheduled('bcm_daily_purge')) {
            wp_schedule_event(time(), 'daily', 'bcm_daily_purge');
        }
    }
);

register_deactivation_hook(
    __FILE__,
    function () {
        $timestamp = wp_next_scheduled('bcm_daily_purge');

        if ($timestamp) {
            wp_unschedule_event($timestamp, 'bcm_daily_purge');
        }
    }
);

add_action('bcm_daily_purge', array('BCM_Database', 'purge_old'));

/*
 * Installation à l'activation.
 */
register_activation_hook(
    __FILE__,
    array('BCM_Database', 'install')
);

/*
 * Initialisation du formulaire et de l'administration.
 */
add_action('plugins_loaded', function () {
    BCM_Form::init();
    BCM_Admin::init();
    BCM_Settings::init();
    BCM_Form_Editor::init();
});

/*
 * Mise à jour automatique de la base de données.
 */
add_action('admin_init', function () {

    if (get_option('bcm_db_version') !== BCM_DB_VERSION) {
        BCM_Database::install();
    }

});
