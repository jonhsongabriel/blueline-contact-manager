<?php
if (!defined('ABSPATH')) {
    exit;
}

class BCM_Mailer {

    public static function send($submission) {

        // L'objet de l'email correspond au choix du formulaire.
        $subject = sanitize_text_field($submission['request_label']);

        $body = self::render_html($submission);

        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'Reply-To: ' . sanitize_email($submission['email']),
        );

        // Alternative texte brut pour les clients mail sans HTML.
        $alt_body = self::render_text($submission);

        add_action('phpmailer_init', array(__CLASS__, 'set_alt_body'));

        self::$alt_body = $alt_body;

        return wp_mail(
            $submission['recipient'],
            $subject,
            $body,
            $headers
        );
    }

    /**
     * Envoi de l'accusé de réception à la personne qui a rempli
     * le formulaire. Activable depuis la page Réglages du plugin.
     */
    public static function send_auto_reply($submission) {

        if (!BCM_Settings::get('auto_reply_enabled')) {
            return false;
        }

        $to = sanitize_email($submission['email']);

        if (!is_email($to)) {
            return false;
        }

        $subject = BCM_Settings::get('auto_reply_subject');

        $first_name = $submission['first_name'];

        $body = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#333;line-height:1.6;">'
            . '<p>Bonjour ' . esc_html($first_name) . ',</p>'
            . '<p>' . nl2br(esc_html(BCM_Settings::get('auto_reply_body'))) . '</p>'
            . '<hr style="border:0;border-top:1px solid #ddd;margin:20px 0;">'
            . '<p style="font-size:12px;color:#888;">'
            . esc_html__('Ceci est un message automatique. Merci de ne pas y répondre.', 'gj-formulaire')
            . '</p>'
            . '</div>';

        $headers = array('Content-Type: text/html; charset=UTF-8');

        // On évite de répondre dans une boucle si l'adresse est la même.
        if (strtolower($to) === strtolower($submission['recipient'])) {
            return false;
        }

        return wp_mail($to, $subject, $body, $headers);
    }

    private static $alt_body = '';

    /**
     * Ajoute la version texte brut à l'email HTML (partie "altbody").
     */
    public static function set_alt_body($phpmailer) {

        if (self::$alt_body !== '') {
            $phpmailer->AltBody = self::$alt_body;
        }

        self::$alt_body = '';
    }

    /**
     * Gabarit HTML de l'email interne.
     */
    private static function render_html($submission) {

        $rows = array(
            'Nom'                  => $submission['last_name'],
            'Prénom'               => $submission['first_name'],
            'Email'                => $submission['email'],
            'Téléphone'            => $submission['phone'],
            'Objet de la demande'  => $submission['request_label'],
            'Date de la demande'   => $submission['submitted_at'],
        );

        $rows_html = '';

        foreach ($rows as $label => $value) {
            $rows_html .= '<tr>'
                . '<td style="padding:8px 12px;background:#f4f6f9;font-weight:600;color:#003366;white-space:nowrap;">'
                . esc_html($label)
                . '</td>'
                . '<td style="padding:8px 12px;">' . esc_html((string) $value) . '</td>'
                . '</tr>';
        }

        return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#333;line-height:1.6;">'
            . '<div style="background:#003366;color:#ffffff;padding:16px 20px;">'
            . '<strong style="font-size:16px;">NOUVELLE DEMANDE DE CONTACT</strong>'
            . '<br><span style="font-size:12px;">Formulaire du site ' . esc_html(home_url()) . '</span>'
            . '</div>'
            . '<table style="width:100%;border-collapse:collapse;margin-top:12px;">'
            . $rows_html
            . '</table>'
            . '<div style="margin-top:12px;padding:12px;background:#f4f6f9;">'
            . '<strong style="color:#003366;">Message :</strong><br>'
            . nl2br(esc_html($submission['message']))
            . '</div>'
            . '<p style="font-size:12px;color:#888;margin-top:16px;">'
            . 'Le client accepte que sa demande soit clôturée s\'il n\'est pas joignable.'
            . '</p>'
            . '</div>';
    }

    /**
     * Version texte brut de l'email (client mail sans HTML).
     */
    private static function render_text($submission) {

        return implode("\n", array(
            'NOUVELLE DEMANDE DE CONTACT - BLUELINE',
            '========================================',
            '',
            'Nom : ' . $submission['last_name'],
            'Prénom : ' . $submission['first_name'],
            'Email : ' . $submission['email'],
            'Téléphone : ' . $submission['phone'],
            '',
            'Objet de la demande : ' . $submission['request_label'],
            '',
            'Date de la demande : ' . $submission['submitted_at'],
            '',
            'Message :',
            '----------------------------------------',
            $submission['message'],
            '----------------------------------------',
            '',
            "Le client accepte que sa demande soit clôturée s'il n'est pas joignable.",
            '',
            'Site : ' . home_url(),
        ));
    }
}
