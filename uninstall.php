<?php
/**
 * Désinstallation propre du plugin :
 * - suppression de la table des demandes
 * - suppression des options et transients
 *
 * Ce fichier est exécuté uniquement quand le plugin est supprimé
 * depuis l'écran « Extensions » de WordPress.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// Suppression de la table des demandes.
$table = $wpdb->prefix . 'bcm_submissions';
$wpdb->query("DROP TABLE IF EXISTS {$table}"); // phpcs:ignore

// Suppression des options.
delete_option('bcm_db_version');
delete_option('bcm_settings');
delete_option('bcm_recipients');

// Suppression de la tâche planifiée de purge.
$purge_timestamp = wp_next_scheduled('bcm_daily_purge');

if ($purge_timestamp) {
    wp_unschedule_event($purge_timestamp, 'bcm_daily_purge');
}

// Suppression des transients anti-spam (limitation par IP).
$wpdb->query(
    "DELETE FROM {$wpdb->options}
     WHERE option_name LIKE '\\_transient\\_bcm\\_rate\\_%'
     OR option_name LIKE '\\_transient\\_timeout\\_bcm\\_rate\\_%'"
);
