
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

    public static function render() {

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

        $destinations = BCM_Routing::destinations();
        ?>

        <form class="bcm-form"
              method="post"
              action="<?php echo esc_url(admin_url('admin-post.php')); ?>">

            <input type="hidden" name="action" value="bcm_submit">

            <?php wp_nonce_field('bcm_submit_form', 'bcm_nonce'); ?>

            <!-- NOM -->
            <div class="bcm-field">
                <label for="bcm-last-name">
                    Nom <span>*</span>
                </label>

                <input
                    id="bcm-last-name"
                    name="last_name"
                    type="text"
                    maxlength="150"
                    placeholder="Nom "
                    autocomplete="family-name"
                    required
                >
            </div>

            <!-- PRENOM -->
            <div class="bcm-field">
                <label for="bcm-first-name">
                    Prénom <span>*</span>
                </label>

                <input
                    id="bcm-first-name"
                    name="first_name"
                    type="text"
                    maxlength="150"
                    placeholder="Prénom "
                    autocomplete="given-name"
                    required
                >
            </div>

            <!-- TELEPHONE -->
            <div class="bcm-field">
                <label for="bcm-phone">
                    Téléphone <span>*</span>
                </label>

                <input
                    id="bcm-phone"
                    name="phone"
                    type="tel"
                    maxlength="40"
                    placeholder="Téléphone"
                    autocomplete="tel"
                    required
                >
            </div>

            <!-- EMAIL -->
            <div class="bcm-field">
                <label for="bcm-email">
                    Email <span>*</span>
                </label>

                <input
                    id="bcm-email"
                    name="email"
                    type="email"
                    maxlength="190"
                    placeholder="Email"
                    autocomplete="email"
                    required
                >
            </div>

            <!-- OBJET DE LA DEMANDE -->
            <div class="bcm-field">
                <label for="bcm-request-type">
                    Objet de la demande <span>*</span>
                </label>

                <select
                    id="bcm-request-type"
                    name="request_type"
                    required
                >
                    <option value="">
                        Sélectionner votre demande
                    </option>

                    <?php foreach ($destinations as $key => $destination) : ?>
                        <option value="<?php echo esc_attr($key); ?>">
                            <?php echo esc_html($destination['label']); ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <!-- MESSAGE -->
            <div class="bcm-field">
                <label for="bcm-message">
                    Message <span>*</span>
                </label>

                <textarea
                    id="bcm-message"
                    name="message"
                    maxlength="5000"
                    placeholder="Merci d'indiquer clairement votre demande"
                    required
                ></textarea>
            </div>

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
                        J'accepte que ma demande soit clôturée
                        si je ne suis pas joignable <strong>*</strong>
                    </span>
                </label>
            </div>

            <!-- ENVOI -->
            <div class="bcm-submit">
                <button type="submit">
                    Envoyer
                </button>
            </div>

        </form>

        <?php

        return ob_get_clean();
    }

   
public static function handle_submission() {

    global $wpdb;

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

    $submission = self::collect_submission();

    if (!self::validate_submission($submission)) {
        self::redirect('error');
    }

    self::process_submission($submission, $wpdb);
}

/**
 * Récupération et nettoyage des données soumises.
 */
private static function collect_submission() {

    $last_name  = BCM_Security::clean_text('last_name', 150);
    $first_name = BCM_Security::clean_text('first_name', 150);
    $phone      = BCM_Security::clean_text('phone', 40);

    $email = isset($_POST['email'])
        ? sanitize_email(wp_unslash($_POST['email']))
        : '';

    $request_type = isset($_POST['request_type'])
        ? sanitize_key(wp_unslash($_POST['request_type']))
        : '';

    $message = BCM_Security::clean_message('message', 5000);

    $accepted = isset($_POST['accepted'])
        && sanitize_text_field(wp_unslash($_POST['accepted'])) === '1';

    // Récupération du destinataire.
    $destination = BCM_Routing::get_destination($request_type);

    return array(
        'last_name'     => $last_name,
        'first_name'    => $first_name,
        'phone'         => $phone,
        'email'         => $email,
        'request_type'  => $request_type,
        'request_label' => is_array($destination) ? $destination['label'] : '',
        'recipient'     => is_array($destination) ? $destination['email'] : '',
        'message'       => $message,
        'accepted'      => $accepted,
        'ip_address'    => BCM_Security::client_ip(),
        'user_agent'    => isset($_SERVER['HTTP_USER_AGENT'])
            ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']))
            : '',
    );
}

/**
 * Vérification des champs. Retourne false (et journalise) si invalide.
 */
private static function validate_submission($submission) {

    $errors = array();

    if ($submission['last_name'] === '') {
        $errors[] = 'nom';
    }

    if ($submission['first_name'] === '') {
        $errors[] = 'prenom';
    }

    if ($submission['phone'] === '' || !self::valid_phone($submission['phone'])) {
        $errors[] = 'telephone';
    }

    if (!is_email($submission['email']) || strlen($submission['email']) > 190) {
        $errors[] = 'email';
    }

    if ($submission['request_label'] === '' || $submission['recipient'] === '') {
        $errors[] = 'destinataire';
    }

    if ($submission['message'] === '') {
        $errors[] = 'message';
    }

    if (!$submission['accepted']) {
        $errors[] = 'acceptation';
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




