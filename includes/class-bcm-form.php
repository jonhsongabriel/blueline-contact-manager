<?php
if (!defined('ABSPATH')) {
    exit;
}

class BCM_Form {

    public static function init() {

        add_shortcode(
            'gj_formulaire',
            array(__CLASS__, 'render')
        );

        // Compatibilité avec l'ancien shortcode.
        add_shortcode(
            'blueline_contact_form',
            array(__CLASS__, 'render')
        );

        add_action(
            'admin_post_nopriv_bcm_submit',
            array(__CLASS__, 'handle_submission')
        );

        add_action(
            'admin_post_bcm_submit',
            array(__CLASS__, 'handle_submission')
        );

        add_action(
            'wp_enqueue_scripts',
            array(__CLASS__, 'register_assets')
        );

        add_action(
            'wp_footer',
            array(__CLASS__, 'footer_script')
        );
    }

    /**
     * Petit script inline : désactive le bouton Envoyer après le clic
     * pour éviter les doubles soumissions (double email, doublon en base).
     */
    public static function footer_script() {

        if (!wp_script_is('bcm-frontend', 'enqueued')) {
            return;
        }

        ?>
        <script>
        (function () {
            document.querySelectorAll('.bcm-form').forEach(function (form) {
                form.addEventListener('submit', function () {
                    var button = form.querySelector('.bcm-submit button');

                    if (button) {
                        button.disabled = true;
                        button.textContent = 'Envoi en cours...';
                    }
                });
            });
        })();
        </script>
        <?php
    }

    public static function register_assets() {

        wp_register_style(
            'bcm-frontend',
            BCM_URL . 'assets/css/frontend.css',
            array(),
            BCM_VERSION
        );
    }

    /**
     * Rendu du shortcode : [gj_formulaire id="defaut"]
     * Sans attribut id, le premier formulaire enregistré est utilisé.
     */
    public static function render($atts = array()) {

        $atts = shortcode_atts(
            array('id' => ''),
            $atts,
            'gj_formulaire'
        );

        $form = BCM_Form_Builder::get_form($atts['id']);

        if (!$form) {
            $forms = BCM_Form_Builder::forms();
            $first = reset($forms);
            $form_key = (string) key($forms);
            $form = $first !== false ? $first : BCM_Form_Builder::default_form();
        } else {
            $form_key = sanitize_key($atts['id']);
        }

        wp_enqueue_style('bcm-frontend');

        $status = isset($_GET['bcm_status'])
            ? sanitize_key(wp_unslash($_GET['bcm_status']))
            : '';

        ob_start();

        if ($status === 'success') {
            echo '<div class="bcm-notice bcm-success" role="status">
                Votre demande a bien été envoyée. Merci de nous avoir contactés.
            </div>';
        } elseif ($status === 'error') {
            echo '<div class="bcm-notice bcm-error" role="alert">
                Votre demande n’a pas pu être envoyée. Vérifiez les champs et réessayez.
            </div>';
        }
        ?>

        <form class="bcm-form"
              method="post"
              action="<?php echo esc_url(admin_url('admin-post.php')); ?>">

            <input type="hidden" name="action" value="bcm_submit">
            <input type="hidden" name="bcm_form_id" value="<?php echo esc_attr($form_key); ?>">

            <?php wp_nonce_field('bcm_submit_form', 'bcm_nonce'); ?>

            <?php
            if (!empty($form['title'])) {
                echo '<h3 class="bcm-form-title">' . esc_html($form['title']) . '</h3>';
            }

            foreach ($form['fields'] as $field) {
                echo self::render_field($field);
            }
            ?>

            <!-- PIÈGE TEMPOREL ANTISPAM -->
            <input type="hidden" name="bcm_loaded_at" value="<?php echo esc_attr(time()); ?>">

            <!-- HONEYPOT ANTISPAM -->
            <div class="bcm-honeypot" aria-hidden="true">
                <label for="bcm-website">
                    Ne pas remplir ce champ
                </label>

                <input
                    id="bcm-website"
                    name="bcm_website"
                    type="text"
                    tabindex="-1"
                    autocomplete="off"
                >
            </div>

            <?php if (!empty($form['show_consent'])) : ?>
            <!-- ACCEPTATION -->
            <div class="bcm-consent">
                <label>
                    <input
                        type="checkbox"
                        name="accepted"
                        value="1"
                        required
                    >

                    <span>
                        <?php echo esc_html(!empty($form['consent_label'])
                            ? $form['consent_label']
                            : "J'accepte que ma demande soit clôturée si je ne suis pas joignable"); ?>
                        <strong>*</strong>
                    </span>
                </label>
            </div>
            <?php endif; ?>

            <!-- ENVOI -->
            <div class="bcm-submit">
                <button type="submit">
                    <?php echo esc_html(!empty($form['submit_label']) ? $form['submit_label'] : 'Envoyer'); ?>
                </button>
            </div>

        </form>

        <?php

        return ob_get_clean();
    }

    /**
     * Rendu d'un champ selon son type.
     */
    private static function render_field($field) {

        $id = 'bcm-f-' . esc_attr($field['id']);
        $name = 'bcm_fields[' . esc_attr($field['id']) . ']';
        $required = !empty($field['required']) ? ' required' : '';
        $label_html = '<label for="' . $id . '">'
            . esc_html($field['label'])
            . ($required ? ' <span>*</span>' : '')
            . '</label>';

        $placeholder = isset($field['placeholder']) && $field['placeholder'] !== ''
            ? ' placeholder="' . esc_attr($field['placeholder']) . '"'
            : '';

        switch ($field['type']) {

            case 'select_routing':
                $destinations = BCM_Routing::destinations();
                $html = '<div class="bcm-field">' . $label_html;
                $html .= '<select id="' . $id . '" name="request_type"' . $required . '>';
                $html .= '<option value="">Sélectionner votre demande</option>';

                foreach ($destinations as $key => $destination) {
                    $html .= '<option value="' . esc_attr($key) . '">'
                        . esc_html($destination['label'])
                        . '</option>';
                }

                $html .= '</select></div>';
                return $html;

            case 'textarea':
                return '<div class="bcm-field">' . $label_html
                    . '<textarea id="' . $id . '" name="' . $name . '"'
                    . ' maxlength="5000"' . $required
                    . $placeholder . '></textarea></div>';

            case 'select':
                $html = '<div class="bcm-field">' . $label_html;
                $html .= '<select id="' . $id . '" name="' . $name . '"' . $required . '>';
                $html .= '<option value="">— Choisir —</option>';

                foreach ((array) ($field['options'] ?? array()) as $option) {
                    $html .= '<option value="' . esc_attr($option) . '">'
                        . esc_html($option)
                        . '</option>';
                }

                $html .= '</select></div>';
                return $html;

            case 'radio':
                $html = '<div class="bcm-field">' . $label_html;

                foreach ((array) ($field['options'] ?? array()) as $i => $option) {
                    $rid = $id . '-' . $i;
                    $html .= '<label class="bcm-radio" for="' . esc_attr($rid) . '">'
                        . '<input type="radio" id="' . esc_attr($rid) . '"'
                        . ' name="' . $name . '" value="' . esc_attr($option) . '"'
                        . $required . '> '
                        . esc_html($option)
                        . '</label>';
                }

                $html .= '</div>';
                return $html;

            case 'checkbox':
                return '<div class="bcm-field bcm-field-checkbox">'
                    . '<label for="' . $id . '">'
                    . '<input type="checkbox" id="' . $id . '" name="' . $name . '" value="1"'
                    . $required . '> '
                    . esc_html($field['label'])
                    . ($required ? ' <span>*</span>' : '')
                    . '</label></div>';

            default:
                $type_attr = in_array($field['type'], array('email', 'tel', 'date', 'number', 'url'), true)
                    ? $field['type']
                    : 'text';

                $extra = '';

                if ($type_attr === 'number') {
                    $extra = ' step="any" min="0"';
                }

                return '<div class="bcm-field">' . $label_html
                    . '<input id="' . $id . '" name="' . $name . '"'
                    . ' type="' . esc_attr($type_attr) . '" maxlength="190"'
                    . $placeholder . $extra . $required . '></div>';
        }
    }

    public static function handle_submission() {

        global $wpdb;

        $form_id = isset($_POST['bcm_form_id'])
            ? sanitize_key(wp_unslash($_POST['bcm_form_id']))
            : '';

        $form = BCM_Form_Builder::get_form($form_id);

        if (!$form) {
            error_log('[GJ Formulaire] Formulaire inconnu : ' . $form_id);
            self::redirect('error');
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            error_log('[GJ Formulaire] Erreur : méthode HTTP incorrecte.');
            self::redirect('error');
        }

        // Vérification de sécurité.
        $security = BCM_Security::verify_request();

        if (is_wp_error($security)) {
            error_log(
                '[GJ Formulaire] Sécurité : ' .
                $security->get_error_code()
            );

            self::redirect('error');
        }

        $form_id = isset($_POST['bcm_form_id'])
            ? sanitize_key(wp_unslash($_POST['bcm_form_id']))
            : '';

        $form = BCM_Form_Builder::get_form($form_id);

        if (!$form) {
            error_log('[GJ Formulaire] Formulaire inconnu : ' . $form_id);
            self::redirect('error');
        }

        $submission = self::collect_submission($form, $form_id);

        if (!self::validate_submission($submission, $form)) {
            self::redirect('error');
        }

        self::process_submission($submission, $wpdb);
    }

    /**
     * Récupération et nettoyage des données soumises,
     * y compris les champs personnalisés du formulaire.
     */
    private static function collect_submission($form, $form_id = '') {

        $custom_values = array();

        $fields_raw = isset($_POST['bcm_fields']) && is_array($_POST['bcm_fields'])
            ? wp_unslash($_POST['bcm_fields'])
            : array();

        foreach ($form['fields'] as $field) {

            if ($field['type'] === 'select_routing') {
                continue; // Géré séparément (destinataire).
            }

            $raw = isset($fields_raw[$field['id']]) ? $fields_raw[$field['id']] : '';

            if (is_array($raw)) {
                $raw = implode(', ', array_map('sanitize_text_field', $raw));
            }

            if ($field['type'] === 'email') {
                $value = sanitize_email($raw);
            } elseif ($field['type'] === 'url') {
                $value = esc_url_raw(trim((string) $raw));
            } elseif ($field['type'] === 'number') {
                $value = is_numeric($raw) ? $raw + 0 : '';
            } else {
                $value = sanitize_text_field($raw);
            }

            if (function_exists('mb_substr')) {
                $value = mb_substr(trim((string) $value), 0, 5000);
            } else {
                $value = substr(trim((string) $value), 0, 5000);
            }

            $custom_values[$field['label']] = $value;
        }

        // Champs standards attendus par la base / l'email.
        $last_name  = isset($custom_values['Nom']) ? $custom_values['Nom'] : '';
        $first_name = isset($custom_values['Prénom']) ? $custom_values['Prénom'] : '';
        $phone      = isset($custom_values['Téléphone']) ? $custom_values['Téléphone'] : '';
        $email      = '';
        $message    = '';

        // Le premier champ email / textarea sert de référence principale.
        foreach ($form['fields'] as $field) {
            if ($email === '' && $field['type'] === 'email') {
                $email = isset($custom_values[$field['label']]) ? $custom_values[$field['label']] : '';
            }
            if ($message === '' && $field['type'] === 'textarea') {
                $message = isset($custom_values[$field['label']]) ? $custom_values[$field['label']] : '';
            }
        }

        $request_type = isset($_POST['request_type'])
            ? sanitize_key(wp_unslash($_POST['request_type']))
            : '';

        $accepted = isset($_POST['accepted'])
            && sanitize_text_field(wp_unslash($_POST['accepted'])) === '1';

        // Destinataire : adresse fixe du formulaire ou routage par type.
        if ($form['recipient_mode'] === 'fixed' && is_email($form['fixed_recipient'])) {
            $recipient_email = $form['fixed_recipient'];
            $request_label   = $form['title'];
        } else {
            $destination = BCM_Routing::get_destination($request_type);
            $recipient_email = is_array($destination) ? $destination['email'] : '';
            $request_label   = is_array($destination) ? $destination['label'] : '';
        }

        return array(
            'last_name'     => $last_name,
            'first_name'    => $first_name,
            'phone'         => $phone,
            'email'         => $email,
            'request_type'  => $request_type,
            'request_label' => $request_label,
            'recipient'     => $recipient_email,
            'message'       => $message,
            'accepted'      => $accepted,
            'custom'        => $custom_values,
            'form_id'       => $form_id,
            'ip_address'    => BCM_Security::client_ip(),
            'user_agent'    => isset($_SERVER['HTTP_USER_AGENT'])
                ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']))
                : '',
        );
    }

    /**
     * Vérification des champs (standards + personnalisés obligatoires).
     */
    private static function validate_submission($submission, $form) {

        $errors = array();

        foreach ($form['fields'] as $field) {

            if (empty($field['required']) || $field['type'] === 'select_routing') {
                continue;
            }

            $value = isset($submission['custom'][$field['label']])
                ? $submission['custom'][$field['label']]
                : '';

            if ($field['type'] === 'select_routing') {
                $value = $submission['request_type'];
            }

            if ($value === '' || $value === null) {
                $errors[] = $field['label'];
                continue;
            }

            // Validation spécifique par type.
            if ($field['type'] === 'email' && !is_email($value)) {
                $errors[] = $field['label'];
            }

            if ($field['type'] === 'tel' && !self::valid_phone($value)) {
                $errors[] = $field['label'];
            }

            if ($field['type'] === 'url' && !filter_var($value, FILTER_VALIDATE_URL)) {
                $errors[] = $field['label'];
            }
        }

        if ($submission['recipient'] === '') {
            $errors[] = 'destinataire';
        }

        if (!empty($errors)) {
            error_log(
                '[GJ Formulaire] Validation échouée : ' .
                implode(', ', $errors)
            );

            return false;
        }

        return true;
    }

    /**
     * Enregistrement en base puis envoi de l'e-mail et de l'accusé de réception.
     */
    private static function process_submission($submission, $wpdb) {

        // Date de réception.
        $submission['submitted_at'] = current_time('mysql');

        // Enregistrement en base.
        $id = BCM_Database::insert($submission);

        if (!$id) {
            error_log(
                '[GJ Formulaire] Erreur SQL : ' .
                $wpdb->last_error
            );

            self::redirect('error');
        }

        error_log(
            '[GJ Formulaire] Demande enregistrée. ID : ' . $id
        );

        // Envoi de l'e-mail.
        $sent = BCM_Mailer::send($submission);

        // Accusé de réception automatique à l'expéditeur.
        if ($sent) {
            BCM_Mailer::send_auto_reply($submission);
        }

        if (!$sent) {
            error_log(
                '[GJ Formulaire] Échec de wp_mail().'
            );
        } else {
            error_log(
                '[GJ Formulaire] E-mail envoyé avec succès.'
            );
        }

        BCM_Database::update_email_status(
            $id,
            $sent ? 'sent' : 'failed'
        );

        self::redirect($sent ? 'success' : 'error');
    }

    /**
     * Validation du numéro de téléphone.
     *
     * Si l'option "Numéros malgaches uniquement" est activée (défaut) :
     * - mobiles : 032 / 033 / 034 / 037 / 038 / 059
     * - fixes  : 020 / 022
     * - international : +261 suivi du numéro sans le 0
     * Ex : 034 12 345 67, +261 34 12 345 67, 020 22 345 67
     *
     * Sinon, format générique souple (chiffres, +, espaces, points, tirets).
     */
    public static function valid_phone($phone) {

        $phone = trim((string) $phone);

        // Nettoyage : on garde chiffres et + pour la vérification.
        $digits = preg_replace('/[^0-9+]/', '', $phone);

        // Normalisation du préfixe international +261 vers le 0 local.
        $local = preg_replace('/^\+?261/', '0', $digits);

        if (BCM_Settings::get('mg_phone_only')) {

            // 10 chiffres commençant par 03x / 02x / 05x avec préfixe valide.
            return (bool) preg_match('/^0(2[02]|3[23478]|59)[0-9]{7}$/', $local);
        }

        // Mode souple : 6 à 15 chiffres, éventuellement précédés d'un +.
        return (bool) preg_match('/^\+?[0-9\s().-]{6,20}$/', $phone);
    }

    private static function redirect($status) {

        $referer = wp_get_referer();

        if (!$referer) {
            $referer = home_url('/');
        }

        $url = remove_query_arg('bcm_status', $referer);

        $url = add_query_arg(
            'bcm_status',
            $status,
            $url
        );

        wp_safe_redirect($url);
        exit;
    }
}
