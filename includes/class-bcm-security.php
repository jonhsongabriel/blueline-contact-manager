<?php
if (!defined('ABSPATH')) {
    exit;
}

class BCM_Security {
    public static function verify_request() {
        if (
            empty($_POST['bcm_nonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['bcm_nonce'])), 'bcm_submit_form')
        ) {
            return new WP_Error('invalid_nonce', 'Votre session a expiré. Veuillez actualiser la page et réessayer.');
        }

        // Champ invisible : un robot qui le remplit est bloqué.
        if (!empty($_POST['bcm_website'])) {
            return new WP_Error('spam_detected', 'Votre demande n’a pas pu être envoyée.');
        }

        // Piège temporel : une soumission valide prend au moins 3 secondes.
        // Les robots qui postent instantanément sont bloqués.
        $loaded = isset($_POST['bcm_loaded_at'])
            ? (int) sanitize_text_field(wp_unslash($_POST['bcm_loaded_at']))
            : 0;

        if ($loaded <= 0 || (time() - $loaded) < 3) {
            return new WP_Error('too_fast', 'Votre demande n’a pas pu être envoyée. Veuillez réessayer.');
        }

        // Limitation simple par adresse IP : 20 tentatives par heure.
        $ip = self::client_ip();

        $key = 'bcm_rate_' . hash('sha256', $ip);
        $attempts = (int) get_transient($key);

        if ($attempts >= 20) {
            return new WP_Error('rate_limited', 'Trop de tentatives. Veuillez réessayer plus tard.');
        }

        set_transient($key, $attempts + 1, HOUR_IN_SECONDS);

        return true;
    }

    /**
     * Détecte l'adresse IP réelle même derrière un proxy ou un CDN
     * (Cloudflare, load balancer...), en ne faisant confiance qu'aux
     * en-têtes transmis directement par le serveur.
     */
    public static function client_ip() {

        $candidates = array();

        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $candidates[] = wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP']);
        }

        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            // Prendre la première IP de la liste (le client d'origine).
            $forwarded = explode(',', wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
            $candidates[] = trim($forwarded[0]);
        }

        if (!empty($_SERVER['REMOTE_ADDR'])) {
            $candidates[] = wp_unslash($_SERVER['REMOTE_ADDR']);
        }

        foreach ($candidates as $candidate) {
            $candidate = sanitize_text_field(trim($candidate));

            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                return $candidate;
            }
        }

        return 'unknown';
    }

    public static function clean_text($key, $max_length = 150) {
        $value = isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
        $value = trim($value);

        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $max_length);
        }

        return substr($value, 0, $max_length);
    }

    public static function clean_message($key, $max_length = 5000) {
        $value = isset($_POST[$key]) ? sanitize_textarea_field(wp_unslash($_POST[$key])) : '';
        $value = trim($value);

        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $max_length);
        }

        return substr($value, 0, $max_length);
    }
}
