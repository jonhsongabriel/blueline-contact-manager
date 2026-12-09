<?php
if (!defined('ABSPATH')) {
    exit;
}

class BCM_Settings {

    const OPTION_KEY   = 'bcm_settings';
    const PAGE_SLUG    = 'bcm-settings';

    private static $defaults = array(
        'auto_reply_enabled' => 1,
        'auto_reply_subject' => 'Votre demande a bien été reçue',
        'auto_reply_body'    => "Nous avons bien reçu votre demande. Notre équipe vous répondra dans les meilleurs délais.\n\nMerci de nous avoir contactés.\n\nCordialement,\nL'équipe Blueline",
        'retention_days'     => 0,
        'mg_phone_only'      => 1,
    );

    public static function init() {
        if (is_admin()) {
            add_action('admin_menu', array(__CLASS__, 'menu'), 20);
            add_action('admin_init', array(__CLASS__, 'register'));
        }
    }

    public static function menu() {
        add_submenu_page(
            'bcm-submissions',
            'Réglages GJ Formulaire',
            'Réglages',
            'manage_options',
            self::PAGE_SLUG,
            array(__CLASS__, 'render_page')
        );
    }

    public static function register() {
        register_setting(
            'bcm_settings_group',
            self::OPTION_KEY,
            array('sanitize_callback' => array(__CLASS__, 'sanitize'))
        );

        register_setting(
            'bcm_settings_group',
            'bcm_recipients',
            array('sanitize_callback' => array(__CLASS__, 'sanitize_recipients'))
        );
    }

    /**
     * Validation des adresses destinataires personnalisées.
     */
    public static function sanitize_recipients($input) {

        $clean = array();

        if (is_array($input)) {
            foreach ($input as $key => $email) {
                $key = sanitize_key($key);
                $email = sanitize_email($email);

                if ($key !== '' && is_email($email)) {
                    $clean[$key] = $email;
                }
            }
        }

        return $clean;
    }

    /**
     * Valeurs enregistrées, fusionnées avec les valeurs par défaut.
     */
    public static function get($key = null) {

        $saved = get_option(self::OPTION_KEY, array());

        if (!is_array($saved)) {
            $saved = array();
        }

        $settings = array_merge(self::$defaults, $saved);

        if ($key === null) {
            return $settings;
        }

        return isset($settings[$key]) ? $settings[$key] : null;
    }

    /**
     * Supprime les balises et limiter la longueur des champs texte.
     */
    public static function sanitize($input) {

        $clean = array();

        $clean['auto_reply_enabled'] = empty($input['auto_reply_enabled']) ? 0 : 1;

        $clean['auto_reply_subject'] = isset($input['auto_reply_subject'])
            ? sanitize_text_field($input['auto_reply_subject'])
            : self::$defaults['auto_reply_subject'];

        $clean['auto_reply_body'] = isset($input['auto_reply_body'])
            ? sanitize_textarea_field($input['auto_reply_body'])
            : self::$defaults['auto_reply_body'];

        $clean['retention_days'] = isset($input['retention_days'])
            ? max(0, min(3650, absint($input['retention_days'])))
            : 0;

        $clean['mg_phone_only'] = empty($input['mg_phone_only']) ? 0 : 1;

        return $clean;
    }

    public static function render_page() {

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Accès non autorisé.', 'gj-formulaire'));
        }

        $s = self::get();
        $recipients = get_option('bcm_recipients', array());

        if (!is_array($recipients)) {
            $recipients = array();
        }
        ?>
        <div class="wrap">
            <h1>GJ Formulaire - Réglages</h1>

            <form method="post" action="options.php">
                <?php settings_fields('bcm_settings_group'); ?>

                <h2 class="title">Destinataires des demandes</h2>
                <p class="description">
                    Adresse email qui reçoit chaque type de demande.
                    Laisser vide pour conserver l'adresse par défaut.
                </p>

                <table class="form-table">
                    <?php foreach (BCM_Routing::destinations() as $key => $destination) : ?>
                        <tr>
                            <th scope="row">
                                <label for="bcm-recipient-<?php echo esc_attr($key); ?>">
                                    <?php echo esc_html($destination['label']); ?>
                                </label>
                            </th>
                            <td>
                                <input type="email"
                                       id="bcm-recipient-<?php echo esc_attr($key); ?>"
                                       class="regular-text"
                                       name="bcm_recipients[<?php echo esc_attr($key); ?>]"
                                       value="<?php echo esc_attr(isset($recipients[$key]) ? $recipients[$key] : ''); ?>"
                                       placeholder="<?php echo esc_attr($destination['email']); ?>">
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>

                <h2 class="title">Accusé de réception automatique</h2>
                <p class="description">
                    Un email de confirmation est envoyé automatiquement à la personne
                    qui remplit le formulaire.
                </p>

                <table class="form-table">
                    <tr>
                        <th scope="row">Activation</th>
                        <td>
                            <label>
                                <input type="checkbox"
                                       name="<?php echo esc_attr(self::OPTION_KEY); ?>[auto_reply_enabled]"
                                       value="1"
                                       <?php checked($s['auto_reply_enabled'], 1); ?>>
                                Envoyer un accusé de réception à l'expéditeur
                            </label>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row"><label for="bcm-ar-subject">Objet de l'email</label></th>
                        <td>
                            <input type="text"
                                   id="bcm-ar-subject"
                                   class="regular-text"
                                   name="<?php echo esc_attr(self::OPTION_KEY); ?>[auto_reply_subject]"
                                   value="<?php echo esc_attr($s['auto_reply_subject']); ?>">
                        </td>
                    </tr>

                    <tr>
                        <th scope="row"><label for="bcm-ar-body">Contenu de l'email</label></th>
                        <td>
                            <textarea id="bcm-ar-body"
                                      class="large-text"
                                      rows="8"
                                      name="<?php echo esc_attr(self::OPTION_KEY); ?>[auto_reply_body]"
                            ><?php echo esc_textarea($s['auto_reply_body']); ?></textarea>
                        </td>
                    </tr>
                </table>

                <h2 class="title">Validation du téléphone</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">Numéros malgaches uniquement</th>
                        <td>
                            <label>
                                <input type="checkbox"
                                       name="<?php echo esc_attr(self::OPTION_KEY); ?>[mg_phone_only]"
                                       value="1"
                                       <?php checked($s['mg_phone_only'], 1); ?>>
                                Accepter uniquement les numéros Madagascar
                            </label>
                            <p class="description">
                                Formats acceptés : 032/033/034/037/038/059 (mobile),
                                020/022 (fixe) et +261... (international).
                                Décocher pour accepter tous les numéros.
                            </p>
                        </td>
                    </tr>
                </table>

                <h2 class="title">Conservation des données</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="bcm-retention">Purge automatique</label>
                        </th>
                        <td>
                            <input type="number"
                                   id="bcm-retention"
                                   min="0"
                                   max="3650"
                                   class="small-text"
                                   name="<?php echo esc_attr(self::OPTION_KEY); ?>[retention_days]"
                                   value="<?php echo esc_attr($s['retention_days']); ?>">
                            jours
                            <p class="description">
                                Supprime automatiquement chaque nuit les demandes
                                <strong>traitées</strong> plus anciennes que ce nombre de jours.
                                Mettre <strong>0</strong> pour désactiver la purge (conservation illimitée).
                            </p>
                        </td>
                    </tr>
                </table>

                <?php submit_button('Enregistrer les réglages'); ?>
            </form>
        </div>
        <?php
    }
}
