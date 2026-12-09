
<?php
if (!defined('ABSPATH')) {
    exit;
}

class BCM_Admin {

    const PAGE_SLUG = 'bcm-submissions';
    const PER_PAGE = 20;

    public static function init() {
        if (is_admin()) {
            add_action('admin_menu', array(__CLASS__, 'menu'));
            add_action('admin_post_bcm_update_message_status', array(__CLASS__, 'update_status'));
            add_action('admin_post_bcm_delete_submission', array(__CLASS__, 'delete_submission'));
            add_action('admin_post_bcm_export_csv', array(__CLASS__, 'export_csv'));
            add_action('admin_post_bcm_resend_email', array(__CLASS__, 'resend_email'));
            add_action('wp_dashboard_setup', array(__CLASS__, 'dashboard_widget'));
        }
    }

    /**
     * Widget tableau de bord : derniers messages non traités.
     */
    public static function dashboard_widget() {

        if (!current_user_can('manage_options')) {
            return;
        }

        wp_add_dashboard_widget(
            'bcm_dashboard',
            'GJ Formulaire - Demandes récentes',
            array(__CLASS__, 'render_dashboard_widget')
        );
    }

    public static function render_dashboard_widget() {

        $items = BCM_Database::get_submissions(5, 0, array(
            'message_status' => 'nouveau',
        ));

        $total = BCM_Database::count_by_status('nouveau');

        if (empty($items)) {
            echo '<p>Aucune nouvelle demande. 👍</p>';
        } else {
            echo '<ul style="margin:0;">';

            foreach ($items as $item) {
                $url = admin_url('admin.php?page=bcm-submissions&view=' . (int) $item->id);

                echo '<li style="padding:6px 0;border-bottom:1px solid #f0f0f1;">';
                echo '<a href="' . esc_url($url) . '"><strong>';
                echo esc_html($item->first_name . ' ' . $item->last_name);
                echo '</strong></a> — ';
                echo esc_html(self::label_for($item->request_type));
                echo '<br><span style="color:#888;font-size:12px;">';
                echo esc_html(mysql2date('j F Y \à H\:i', $item->submitted_at));
                echo '</span>';
                echo '</li>';
            }

            echo '</ul>';
        }

        echo '<p style="margin-top:10px;">';
        echo '<a class="button button-small" href="' . esc_url(admin_url('admin.php?page=bcm-submissions')) . '">';
        echo 'Voir toutes les demandes (' . esc_html($total) . ' nouveau(x))';
        echo '</a>';
        echo '</p>';
    }

    /**
     * Renvoi de l'email pour une demande dont l'envoi a échoué.
     */
    public static function resend_email() {
        self::require_access();

        check_admin_referer('bcm_resend_email');

        $id = isset($_POST['submission_id'])
            ? absint($_POST['submission_id'])
            : 0;

        $item = BCM_Database::get_submission($id);

        if (!$item) {
            wp_die(esc_html__('Message introuvable.', 'gj-formulaire'));
        }

        $submission = array(
            'last_name'     => $item->last_name,
            'first_name'    => $item->first_name,
            'phone'         => $item->phone,
            'email'         => $item->email,
            'request_type'  => $item->request_type,
            'request_label' => self::label_for($item->request_type),
            'recipient'     => $item->recipient,
            'message'       => $item->message,
            'submitted_at'  => $item->submitted_at,
        );

        $sent = BCM_Mailer::send($submission);

        BCM_Database::update_email_status($id, $sent ? 'sent' : 'failed');

        wp_safe_redirect(
            add_query_arg(
                array(
                    'page'   => self::PAGE_SLUG,
                    'view'   => $id,
                    'resent' => $sent ? 1 : 0,
                ),
                admin_url('admin.php')
            )
        );
        exit;
    }

    public static function menu() {

        $nouveau = BCM_Database::count_by_status('nouveau');

        $label = 'GJ Formulaire';

        if ($nouveau > 0) {
            // Badge type « commentaires en attente » sur le menu.
            $label .= sprintf(
                ' <span class="awaiting-mod count-%1$d"><span class="pending-count">%1$d</span></span>',
                min(999, $nouveau)
            );
        }

        add_menu_page(
            'GJ Formulaire',
            $label,
            'manage_options',
            self::PAGE_SLUG,
            array(__CLASS__, 'render_page'),
            'dashicons-email-alt',
            26
        );
    }

    public static function export_csv() {
        self::require_access();

        check_admin_referer('bcm_export_csv');

        $filename = 'gj-formulaire-demandes-' . gmdate('Y-m-d-His') . '.csv';

        nocache_headers();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename=' . $filename);

        // BOM UTF-8 pour que Excel affiche les accents correctement.
        echo "\xEF\xBB\xBF";

        $out = fopen('php://output', 'w');

        fputcsv($out, array(
            'ID', 'Date', 'Nom', 'Prénom', 'Téléphone', 'Email',
            'Objet', 'Destinataire', 'Message', 'Traitement', 'Statut email', 'IP', 'Formulaire', 'Données supplémentaires',
        ), ';');

        $filters = array(
            'search'        => isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '',
            'request_type'  => isset($_GET['request_type']) ? sanitize_key(wp_unslash($_GET['request_type'])) : '',
            'message_status'=> isset($_GET['message_status']) ? sanitize_key(wp_unslash($_GET['message_status'])) : '',
        );

        $items = BCM_Database::get_submissions(500, 0, $filters);

        foreach ($items as $item) {
            fputcsv($out, array(
                $item->id,
                $item->submitted_at,
                $item->last_name,
                $item->first_name,
                $item->phone,
                $item->email,
                self::label_for($item->request_type),
                $item->recipient,
                $item->message,
                self::status_label($item->message_status ?? 'nouveau'),
                self::email_status_label($item->email_status),
                $item->ip_address ?? '',
                $item->form_id ?? '',
                self::extra_data_text($item->extra_data ?? ''),
            ), ';');
        }

        fclose($out);
        exit;
    }

    private static function require_access() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Accès non autorisé.', 'gj-formulaire'));
        }
    }

    public static function update_status() {
        self::require_access();

        check_admin_referer('bcm_update_message_status');

        $id = isset($_POST['submission_id'])
            ? absint($_POST['submission_id'])
            : 0;

        $status = isset($_POST['message_status'])
            ? sanitize_key(wp_unslash($_POST['message_status']))
            : '';

        BCM_Database::update_message_status($id, $status);

        wp_safe_redirect(
            add_query_arg(
                array(
                    'page' => self::PAGE_SLUG,
                    'updated' => 1,
                ),
                admin_url('admin.php')
            )
        );
        exit;
    }

    public static function delete_submission() {
        self::require_access();

        $id = isset($_GET['submission_id'])
            ? absint($_GET['submission_id'])
            : 0;

        check_admin_referer('bcm_delete_submission_' . $id);

        BCM_Database::delete_submission($id);

        wp_safe_redirect(
            add_query_arg(
                array(
                    'page' => self::PAGE_SLUG,
                    'deleted' => 1,
                ),
                admin_url('admin.php')
            )
        );
        exit;
    }

    public static function render_page() {
        self::require_access();

        $detail_id = isset($_GET['view'])
            ? absint($_GET['view'])
            : 0;

        echo '<div class="wrap">';
        echo '<h1>GJ Formulaire - Boîte de réception</h1>';

        if (isset($_GET['updated'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Statut du message mis à jour.</p></div>';
        }

        if (isset($_GET['deleted'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Message supprimé.</p></div>';
        }

        if (isset($_GET['resent'])) {
            if ($_GET['resent'] === '1') {
                echo '<div class="notice notice-success is-dismissible"><p>Email renvoyé avec succès.</p></div>';
            } else {
                echo '<div class="notice notice-error is-dismissible"><p>Échec du renvoi. Vérifiez la configuration email du site.</p></div>';
            }
        }

        if ($detail_id) {
            self::render_detail($detail_id);
            echo '</div>';
            return;
        }

        self::render_statistics();
        self::render_list();

        echo '</div>';
    }

    private static function render_statistics() {
        $total = BCM_Database::count_submissions();
        $nouveau = BCM_Database::count_by_status('nouveau');
        $en_cours = BCM_Database::count_by_status('en_cours');
        $traite = BCM_Database::count_by_status('traite');

        echo '<div style="display:flex;gap:15px;flex-wrap:wrap;margin:20px 0;">';

        self::stat_card('Total des messages', $total);
        self::stat_card('Nouveaux', $nouveau);
        self::stat_card('En cours', $en_cours);
        self::stat_card('Traités', $traite);

        echo '</div>';
    }

    private static function stat_card($label, $number) {
        echo '<div style="background:#fff;border:1px solid #ddd;padding:18px 24px;min-width:145px;">';
        echo '<div style="font-size:25px;font-weight:700;color:#003366;">' . esc_html($number) . '</div>';
        echo '<div style="color:#555;">' . esc_html($label) . '</div>';
        echo '</div>';
    }

    private static function render_list() {
        $search = isset($_GET['s'])
            ? sanitize_text_field(wp_unslash($_GET['s']))
            : '';

        $request_type = isset($_GET['request_type'])
            ? sanitize_key(wp_unslash($_GET['request_type']))
            : '';

        $message_status = isset($_GET['message_status'])
            ? sanitize_key(wp_unslash($_GET['message_status']))
            : '';

        $page_number = isset($_GET['paged'])
            ? max(1, absint($_GET['paged']))
            : 1;

        $filters = array(
            'search' => $search,
            'request_type' => $request_type,
            'message_status' => $message_status,
        );

        $total = BCM_Database::count_submissions($filters);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page_number = min($page_number, $pages);
        $offset = ($page_number - 1) * self::PER_PAGE;

        $items = BCM_Database::get_submissions(
            self::PER_PAGE,
            $offset,
            $filters
        );

        echo '<form method="get" style="margin:20px 0;">';
        echo '<input type="hidden" name="page" value="' . esc_attr(self::PAGE_SLUG) . '">';

        echo '<input type="search" name="s" placeholder="Nom, email ou téléphone..." value="' . esc_attr($search) . '" style="min-width:230px;"> ';

        echo '<select name="request_type">';
        echo '<option value="">Tous les types de demande</option>';

        foreach (BCM_Routing::destinations() as $key => $destination) {
            echo '<option value="' . esc_attr($key) . '" ' . selected($request_type, $key, false) . '>';
            echo esc_html($destination['label']);
            echo '</option>';
        }

        echo '</select> ';

        echo '<select name="message_status">';
        echo '<option value="">Tous les statuts</option>';
        echo '<option value="nouveau" ' . selected($message_status, 'nouveau', false) . '>Nouveau</option>';
        echo '<option value="en_cours" ' . selected($message_status, 'en_cours', false) . '>En cours</option>';
        echo '<option value="traite" ' . selected($message_status, 'traite', false) . '>Traité</option>';
        echo '</select> ';

        submit_button('Filtrer', 'secondary', '', false);
        echo ' <a class="button" href="' . esc_url(admin_url('admin.php?page=' . self::PAGE_SLUG)) . '">Réinitialiser</a>';
        echo '</form>';

        // Export CSV des résultats filtrés.
        $export_url = wp_nonce_url(
            add_query_arg(
                array(
                    'action'         => 'bcm_export_csv',
                    's'              => $search,
                    'request_type'   => $request_type,
                    'message_status' => $message_status,
                ),
                admin_url('admin-post.php')
            ),
            'bcm_export_csv'
        );

        echo '<p><a class="button button-secondary" href="' . esc_url($export_url) . '">Exporter en CSV</a></p>';

        echo '<p>' . esc_html($total) . ' message(s) trouvé(s).</p>';

        echo '<table class="widefat striped">';
        echo '<thead><tr>';
        echo '<th>Date</th><th>Nom</th><th>Prénom</th><th>Téléphone</th>';
        echo '<th>Email</th><th>Objet</th><th>Traitement</th><th>Email</th><th>Actions</th>';
        echo '</tr></thead><tbody>';

        if (empty($items)) {
            echo '<tr><td colspan="9">Aucun message trouvé.</td></tr>';
        } else {
            foreach ($items as $item) {
                $url = add_query_arg(
                    array(
                        'page' => self::PAGE_SLUG,
                        'view' => (int) $item->id,
                    ),
                    admin_url('admin.php')
                );

                echo '<tr>';
                echo '<td>' . esc_html($item->submitted_at) . '</td>';
                echo '<td>' . esc_html($item->last_name) . '</td>';
                echo '<td>' . esc_html($item->first_name) . '</td>';
                echo '<td>' . esc_html($item->phone) . '</td>';
                echo '<td>' . esc_html($item->email) . '</td>';
                echo '<td>' . esc_html(self::label_for($item->request_type)) . '</td>';
                echo '<td>' . esc_html(self::status_label($item->message_status ?? 'nouveau')) . '</td>';
                echo '<td>' . esc_html(self::email_status_label($item->email_status)) . '</td>';
                echo '<td><a class="button button-small" href="' . esc_url($url) . '">Consulter</a></td>';
                echo '</tr>';
            }
        }

        echo '</tbody></table>';

        if ($pages > 1) {
            $base_url = add_query_arg(
                array(
                    'page' => self::PAGE_SLUG,
                    's' => $search,
                    'request_type' => $request_type,
                    'message_status' => $message_status,
                    'paged' => '%#%',
                ),
                admin_url('admin.php')
            );

            echo '<div style="margin-top:20px;">';
            echo wp_kses_post(
                paginate_links(array(
                    'base' => $base_url,
                    'format' => '',
                    'current' => $page_number,
                    'total' => $pages,
                    'prev_text' => '&laquo; Précédent',
                    'next_text' => 'Suivant &raquo;',
                ))
            );
            echo '</div>';
        }
    }

    private static function render_detail($id) {
        $item = BCM_Database::get_submission($id);

        if (!$item) {
            echo '<p>Message introuvable.</p>';
            echo '<p><a href="' . esc_url(admin_url('admin.php?page=' . self::PAGE_SLUG)) . '">Retour aux messages</a></p>';
            return;
        }

        echo '<p><a href="' . esc_url(admin_url('admin.php?page=' . self::PAGE_SLUG)) . '">&larr; Retour aux messages</a></p>';

        echo '<h2>Détail du message</h2>';
        echo '<table class="widefat striped"><tbody>';

        self::detail_row('Date de réception', $item->submitted_at);
        self::detail_row('Nom', $item->last_name);
        self::detail_row('Prénom', $item->first_name);
        self::detail_row('Téléphone', self::tel_link($item->phone));
        self::detail_row('Email', self::email_link($item->email));
        self::detail_row('Objet de la demande', self::label_for($item->request_type));
        self::detail_row('Destinataire de l’email', $item->recipient);
        self::detail_row('État de l’envoi email', self::email_status_label($item->email_status));

        if (!empty($item->ip_address)) {
            self::detail_row('Adresse IP', $item->ip_address);
        }

        self::detail_row('Message', nl2br(esc_html($item->message)));

        // Champs personnalisés du formulaire.
        $extra = json_decode((string) ($item->extra_data ?? ''), true);

        if (is_array($extra)) {
            foreach ($extra as $label => $value) {
                if ((string) $value !== '') {
                    self::detail_row((string) $label, (string) $value);
                }
            }
        }

        echo '</tbody></table>';

        // Bouton de renvoi si l'envoi a échoué.
        if ($item->email_status === 'failed') {
            echo '<h2>Renvoyer l\'email</h2>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            echo '<input type="hidden" name="action" value="bcm_resend_email">';
            echo '<input type="hidden" name="submission_id" value="' . esc_attr($item->id) . '">';
            wp_nonce_field('bcm_resend_email');
            submit_button('Renvoyer l\'email au destinataire', 'secondary', 'submit', false);
            echo '</form>';
        }

        echo '<h2>Suivi interne</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="bcm_update_message_status">';
        echo '<input type="hidden" name="submission_id" value="' . esc_attr($item->id) . '">';
        wp_nonce_field('bcm_update_message_status');

        echo '<select name="message_status">';
        echo '<option value="nouveau" ' . selected($item->message_status, 'nouveau', false) . '>Nouveau</option>';
        echo '<option value="en_cours" ' . selected($item->message_status, 'en_cours', false) . '>En cours</option>';
        echo '<option value="traite" ' . selected($item->message_status, 'traite', false) . '>Traité</option>';
        echo '</select> ';

        submit_button('Enregistrer le statut', 'primary', 'submit', false);
        echo '</form>';

        $delete_url = wp_nonce_url(
            add_query_arg(
                array(
                    'action' => 'bcm_delete_submission',
                    'submission_id' => (int) $item->id,
                ),
                admin_url('admin-post.php')
            ),
            'bcm_delete_submission_' . (int) $item->id
        );

        echo '<p style="margin-top:25px;">';
        echo '<a class="button button-link-delete" href="' . esc_url($delete_url) . '" onclick="return confirm(\'Supprimer définitivement ce message ?\');">Supprimer ce message</a>';
        echo '</p>';
    }

    private static function detail_row($label, $value) {
        echo '<tr>';
        echo '<th style="width:220px;">' . esc_html($label) . '</th>';
        echo '<td>' . wp_kses_post((string) $value) . '</td>';
        echo '</tr>';
    }

    /**
     * Décode les données supplémentaires (champs personnalisés) en texte lisible.
     */
    private static function extra_data_text($raw) {
        $data = json_decode((string) $raw, true);

        if (!is_array($data) || empty($data)) {
            return '';
        }

        $lines = array();

        foreach ($data as $label => $value) {
            if ((string) $value !== '') {
                $lines[] = $label . ' : ' . $value;
            }
        }

        return implode(" | ", $lines);
    }

    /**
     * Lien tel: cliquable pour composer le numéro d'un clic.
     */
    private static function tel_link($phone) {

        $digits = preg_replace('/[^0-9+]/', '', (string) $phone);

        if ($digits === '') {
            return esc_html($phone);
        }

        return '<a href="tel:' . esc_attr($digits) . '">' . esc_html($phone) . '</a>';
    }

    /**
     * Lien mailto: cliquable.
     */
    private static function email_link($email) {

        $email = (string) $email;

        if (!is_email($email)) {
            return esc_html($email);
        }

        return '<a href="mailto:' . esc_attr($email) . '">' . esc_html($email) . '</a>';
    }

    private static function label_for($key) {
        $destinations = BCM_Routing::destinations();

        return isset($destinations[$key])
            ? $destinations[$key]['label']
            : $key;
    }

    private static function email_status_label($status) {
        $labels = array(
            'pending' => 'En attente',
            'sent'    => 'Envoyé',
            'failed'  => 'Échec',
        );

        return isset($labels[$status]) ? $labels[$status] : $status;
    }

    private static function status_label($status) {
        $labels = array(
            'nouveau' => 'Nouveau',
            'en_cours' => 'En cours',
            'traite' => 'Traité',
        );

        return isset($labels[$status]) ? $labels[$status] : 'Nouveau';
    }
}
