<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Page d'administration "Générateur de formulaires" :
 * création, modification, suppression de formulaires et de leurs champs.
 */
class BCM_Form_Editor {

    const PAGE_SLUG = 'bcm-form-editor';

    public static function init() {
        if (is_admin()) {
            add_action('admin_menu', array(__CLASS__, 'menu'), 21);
            add_action('admin_post_bcm_save_forms', array(__CLASS__, 'save'));
            add_action('admin_post_bcm_delete_form', array(__CLASS__, 'delete'));
            add_action('admin_post_bcm_add_form', array(__CLASS__, 'add_form'));
        }
    }

    public static function menu() {
        add_submenu_page(
            'bcm-submissions',
            'Générateur de formulaires',
            'Formulaires',
            'manage_options',
            self::PAGE_SLUG,
            array(__CLASS__, 'render_page')
        );
    }

    private static function require_access() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Accès non autorisé.', 'gj-formulaire'));
        }
    }

    /** Création d'un nouveau formulaire (bouton "Ajouter"). */
    public static function add_form() {
        self::require_access();
        check_admin_referer('bcm_add_form');

        $forms = BCM_Form_Builder::forms();
        $new_id = BCM_Form_Builder::next_form_id();

        $forms[$new_id] = array(
            'title' => 'Nouveau formulaire',
            'recipient_mode' => 'routing',
            'fixed_recipient' => '',
            'fields' => array(
                array('id' => 'nom', 'type' => 'text', 'label' => 'Nom', 'required' => 1),
                array('id' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => 1),
                array('id' => 'message', 'type' => 'textarea', 'label' => 'Message', 'required' => 1),
            ),
            'show_consent' => 1,
            'consent_label' => "J'accepte que ma demande soit clôturée si je ne suis pas joignable",
            'submit_label' => 'Envoyer',
        );

        BCM_Form_Builder::save_forms($forms);

        wp_safe_redirect(
            add_query_arg(
                array('page' => self::PAGE_SLUG, 'edit' => $new_id, 'added' => 1),
                admin_url('admin.php')
            )
        );
        exit;
    }

    /**
     * Sauvegarde d'un formulaire : les formulaires non ouverts dans
     * l'éditeur sont conservés tels quels (fusion avec les existants).
     */
    public static function save() {
        self::require_access();
        check_admin_referer('bcm_save_forms');

        $input = isset($_POST['bcm_forms']) ? wp_unslash($_POST['bcm_forms']) : array();
        $clean = BCM_Form_Builder::sanitize_forms($input);

        // Fusion : conserver les formulaires existants non présents dans le POST.
        $existing = BCM_Form_Builder::forms();

        foreach ($existing as $id => $form) {
            if (!isset($clean[$id])) {
                $clean[$id] = $form;
            }
        }

        BCM_Form_Builder::save_forms($clean);

        $edit = isset($_POST['bcm_editing'])
            ? sanitize_key(wp_unslash($_POST['bcm_editing']))
            : '';

        wp_safe_redirect(
            add_query_arg(
                array('page' => self::PAGE_SLUG, 'edit' => $edit, 'saved' => 1),
                admin_url('admin.php')
            )
        );
        exit;
    }

    /** Suppression d'un formulaire. */
    public static function delete() {
        self::require_access();
        check_admin_referer('bcm_delete_form');

        $form_id = isset($_POST['form_id'])
            ? sanitize_key(wp_unslash($_POST['form_id']))
            : '';

        $forms = BCM_Form_Builder::forms();

        if (isset($forms[$form_id])) {
            unset($forms[$form_id]);
            BCM_Form_Builder::save_forms($forms);
        }

        wp_safe_redirect(
            add_query_arg(
                array('page' => self::PAGE_SLUG, 'deleted' => 1),
                admin_url('admin.php')
            )
        );
        exit;
    }

    public static function render_page() {
        self::require_access();

        $edit_id = isset($_GET['edit'])
            ? sanitize_key(wp_unslash($_GET['edit']))
            : '';

        echo '<div class="wrap">';
        echo '<h1>GJ Formulaire - Générateur de formulaires</h1>';

        if (isset($_GET['saved'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Formulaires enregistrés.</p></div>';
        }

        if (isset($_GET['added'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Nouveau formulaire créé. Personnalisez-le ci-dessous.</p></div>';
        }

        if (isset($_GET['deleted'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Formulaire supprimé.</p></div>';
        }

        if ($edit_id !== '') {
            self::render_editor($edit_id);
        } else {
            self::render_list();
        }

        echo '</div>';
    }

    /** Liste des formulaires + bouton d'ajout. */
    private static function render_list() {

        $forms = BCM_Form_Builder::forms();

        echo '<p><a class="button button-primary" href="' . esc_url(wp_nonce_url(
            add_query_arg(
                array('action' => 'bcm_add_form', 'page' => self::PAGE_SLUG),
                admin_url('admin-post.php')
            ),
            'bcm_add_form'
        )) . '">+ Ajouter un formulaire</a></p>';

        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>Identifiant (shortcode)</th><th>Titre</th><th>Champs</th><th>Destinataire</th><th>Actions</th>';
        echo '</tr></thead><tbody>';

        foreach ($forms as $id => $form) {
            $n_fields = count((array) $form['fields']);
            $dest = $form['recipient_mode'] === 'fixed' && is_email($form['fixed_recipient'])
                ? $form['fixed_recipient']
                : 'Routage par « Objet de la demande »';

            $edit_url = add_query_arg(
                array('page' => self::PAGE_SLUG, 'edit' => $id),
                admin_url('admin.php')
            );

            echo '<tr>';
            echo '<td><code>[gj_formulaire id="' . esc_html($id) . '"]</code></td>';
            echo '<td>' . esc_html($form['title']) . '</td>';
            echo '<td>' . esc_html($n_fields) . '</td>';
            echo '<td>' . esc_html($dest) . '</td>';
            echo '<td>';
            echo '<a class="button button-small" href="' . esc_url($edit_url) . '">Modifier</a> ';

            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline;" '
                . 'onsubmit="return confirm(\'Supprimer ce formulaire ?\');">';
            echo '<input type="hidden" name="action" value="bcm_delete_form">';
            echo '<input type="hidden" name="form_id" value="' . esc_attr($id) . '">';
            wp_nonce_field('bcm_delete_form');
            submit_button('Supprimer', 'delete button-small', 'submit', false);
            echo '</form>';

            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
    }

    /** Éditeur complet d'un formulaire. */
    private static function render_editor($form_id) {

        $forms = BCM_Form_Builder::forms();

        if (!isset($forms[$form_id])) {
            echo '<p>Formulaire introuvable.</p>';
            echo '<a href="' . esc_url(admin_url('admin.php?page=' . self::PAGE_SLUG)) . '">Retour à la liste</a>';
            return;
        }

        $form = $forms[$form_id];
        $types = BCM_Form_Builder::field_types();

        $back_url = admin_url('admin.php?page=' . self::PAGE_SLUG);
        echo '<p><a href="' . esc_url($back_url) . '">&larr; Retour à la liste</a></p>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="bcm_save_forms">';
        wp_nonce_field('bcm_save_forms');
        ?>

        <h2>Formulaire : <code>[gj_formulaire id="<?php echo esc_html($form_id); ?>"]</code></h2>

        <input type="hidden" name="bcm_editing" value="<?php echo esc_attr($form_id); ?>">

        <table class="form-table">
            <tr>
                <th><label for="bcm-title">Titre du formulaire</label></th>
                <td>
                    <input type="text" id="bcm-title" class="regular-text"
                           name="bcm_forms[<?php echo esc_attr($form_id); ?>][title]"
                           value="<?php echo esc_attr($form['title']); ?>">
                </td>
            </tr>
            <tr>
                <th><label for="bcm-submit-label">Texte du bouton d'envoi</label></th>
                <td>
                    <input type="text" id="bcm-submit-label" class="regular-text"
                           name="bcm_forms[<?php echo esc_attr($form_id); ?>][submit_label]"
                           value="<?php echo esc_attr($form['submit_label']); ?>">
                </td>
            </tr>
            <tr>
                <th>Destinataire</th>
                <td>
                    <label>
                        <input type="radio"
                               name="bcm_forms[<?php echo esc_attr($form_id); ?>][recipient_mode]"
                               value="routing"
                               <?php checked($form['recipient_mode'], 'routing'); ?>>
                        Routage : selon « Objet de la demande » (voir page Réglages)
                    </label><br>
                    <label>
                        <input type="radio"
                               name="bcm_forms[<?php echo esc_attr($form_id); ?>][recipient_mode]"
                               value="fixed"
                               <?php checked($form['recipient_mode'], 'fixed'); ?>>
                        Adresse fixe :
                        <input type="email"
                               name="bcm_forms[<?php echo esc_attr($form_id); ?>][fixed_recipient]"
                               value="<?php echo esc_attr($form['fixed_recipient']); ?>"
                               placeholder="destinataire@exemple.mg">
                    </label>
                </td>
            </tr>
        </table>

        <h2>Champs du formulaire</h2>
        <p class="description">
            Ajoutez, modifiez ou supprimez des champs. Pour l'ordre, modifiez les numéros
            dans la colonne « Ordre » (0 = premier).
        </p>

        <table class="widefat striped" id="bcm-fields-table">
            <thead>
                <tr>
                    <th style="width:60px;">Ordre</th>
                    <th style="width:200px;">Type</th>
                    <th>Libellé (visible par l'utilisateur)</th>
                    <th style="width:90px;">Obligatoire</th>
                    <th>Choix (un par ligne, pour select/radio)</th>
                    <th style="width:80px;">Suppr.</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $fields = (array) $form['fields'];

            // Tri par ordre d'apparition (l'ordre est la position dans le tableau).
            foreach ($fields as $i => $field) :
                $base = 'bcm_forms[' . esc_attr($form_id) . '][fields][' . esc_attr($i) . ']';
                $has_options = in_array($field['type'], array('select', 'radio'), true);
                ?>
                <tr>
                    <td>
                        <input type="hidden" name="<?php echo $base; ?>[keep]" value="1">
                        <?php echo esc_html($i + 1); ?>
                    </td>
                    <td>
                        <select name="<?php echo $base; ?>[type]">
                            <option value="select_routing" <?php selected($field['type'], 'select_routing'); ?>>
                                Objet de la demande (routage)
                            </option>
                            <?php foreach ($types as $tkey => $tlabel) : ?>
                                <option value="<?php echo esc_attr($tkey); ?>"
                                    <?php selected($field['type'], $tkey); ?>>
                                    <?php echo esc_html($tlabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td>
                        <input type="text" class="widefat"
                               name="<?php echo $base; ?>[label]"
                               value="<?php echo esc_attr($field['label']); ?>">
                    </td>
                    <td>
                        <input type="checkbox" value="1"
                               name="<?php echo $base; ?>[required]"
                               <?php checked(!empty($field['required'])); ?>>
                    </td>
                    <td>
                        <textarea class="widefat" rows="3"
                                  name="<?php echo $base; ?>[options][]"
                                  placeholder="Choix 1&#10;Choix 2&#10;Choix 3"><?php
                                  echo esc_textarea(implode("\n", (array) ($field['options'] ?? array())));
                                  ?></textarea>
                    </td>
                    <td>
                        <label style="white-space:nowrap;">
                            <input type="checkbox" value="0"
                                   name="<?php echo $base; ?>[remove]"> Suppr.
                        </label>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <p>
            <strong>Ajouter un champ :</strong>
            <?php for ($j = 0; $j < 3; $j++) :
                $base = 'bcm_forms[' . esc_attr($form_id) . '][fields][new_' . $j . ']';
                ?>
                <div style="border:1px solid #ddd;padding:10px;margin:8px 0;">
                    <em>Nouveau champ <?php echo $j + 1; ?> (laisser le libellé vide pour ignorer)</em>
                    <table class="form-table">
                        <tr>
                            <th>Type</th>
                            <td>
                                <select name="<?php echo $base; ?>[type]">
                                    <?php foreach ($types as $tkey => $tlabel) : ?>
                                        <option value="<?php echo esc_attr($tkey); ?>">
                                            <?php echo esc_html($tlabel); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Libellé</th>
                            <td>
                                <input type="text" class="regular-text" name="<?php echo $base; ?>[label]">
                            </td>
                        </tr>
                        <tr>
                            <th>Obligatoire</th>
                            <td>
                                <input type="checkbox" value="1" name="<?php echo $base; ?>[required]">
                            </td>
                        </tr>
                        <tr>
                            <th>Choix (un par ligne)</th>
                            <td>
                                <textarea class="widefat" rows="3" name="<?php echo $base; ?>[options][]"></textarea>
                            </td>
                        </tr>
                    </table>
                </div>
            <?php endfor; ?>
        </p>

        <h2>Acceptation (case à cocher)</h2>
        <table class="form-table">
            <tr>
                <th>Afficher</th>
                <td>
                    <label>
                        <input type="checkbox" value="1"
                               name="bcm_forms[<?php echo esc_attr($form_id); ?>][show_consent]"
                               <?php checked(!empty($form['show_consent'])); ?>>
                        Afficher la case d'acceptation obligatoire
                    </label>
                </td>
            </tr>
            <tr>
                <th><label>Texte de l'acceptation</label></th>
                <td>
                    <textarea class="large-text" rows="3"
                              name="bcm_forms[<?php echo esc_attr($form_id); ?>][consent_label]"
                    ><?php echo esc_textarea($form['consent_label']); ?></textarea>
                </td>
            </tr>
        </table>

        <?php submit_button('Enregistrer le formulaire'); ?>
        </form>

        <?php
    }
}
