<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Générateur de formulaires personnalisables.
 *
 * Permet de créer plusieurs formulaires, chacun avec ses propres champs
 * (texte, email, téléphone, select, radio, checkbox, textarea, date, nombre),
 * son label, son caractère obligatoire, son destinataire, etc.
 *
 * Les formulaires sont stockés dans l'option 'bcm_forms'.
 */
class BCM_Form_Builder {

    const OPTION_KEY = 'bcm_forms';

    /** Types de champs disponibles. */
    public static function field_types() {
        return apply_filters('bcm_field_types', array(
            'text'     => 'Texte',
            'textarea' => 'Zone de texte (long)',
            'email'    => 'Email',
            'tel'      => 'Téléphone',
            'select'   => 'Liste de choix (select)',
            'radio'    => 'Boutons radio',
            'checkbox' => 'Case à cocher',
            'date'     => 'Date',
            'number'   => 'Nombre',
            'url'      => 'Site web (URL)',
        ));
    }

    /** Liste de tous les formulaires enregistrés. */
    public static function forms() {
        $forms = get_option(self::OPTION_KEY, array());

        if (!is_array($forms) || empty($forms)) {
            // Formulaire par défaut, créé au premier chargement.
            $forms = array('defaut' => self::default_form());
        }

        return $forms;
    }

    /** Un formulaire par son identifiant. */
    public static function get_form($form_id) {
        $forms = self::forms();
        $form_id = sanitize_key($form_id);

        return isset($forms[$form_id]) ? $forms[$form_id] : false;
    }

    /** Structure du formulaire par défaut (compatible avec l'ancien rendu). */
    public static function default_form() {
        return array(
            'title' => 'Formulaire de contact',
            'recipient_mode' => 'routing', // 'routing' = via Objet de la demande, 'fixed' = adresse unique.
            'fixed_recipient' => '',
            'fields' => array(
                array('id' => 'last_name',  'type' => 'text',     'label' => 'Nom',                'required' => 1),
                array('id' => 'first_name', 'type' => 'text',     'label' => 'Prénom',             'required' => 1),
                array('id' => 'phone',      'type' => 'tel',      'label' => 'Téléphone',          'required' => 1),
                array('id' => 'email',      'type' => 'email',    'label' => 'Email',              'required' => 1),
                array('id' => 'request_type','type' => 'select_routing', 'label' => 'Objet de la demande', 'required' => 1),
                array('id' => 'message',    'type' => 'textarea', 'label' => 'Message',            'required' => 1),
            ),
            'show_consent' => 1,
            'consent_label' => "J'accepte que ma demande soit clôturée si je ne suis pas joignable",
            'submit_label' => 'Envoyer',
        );
    }

    /**
     * Nettoyage complet des formulaires soumis depuis l'admin.
     */
    public static function sanitize_forms($input) {
        $clean = array();

        if (!is_array($input)) {
            return $clean;
        }

        foreach ($input as $form_id => $form) {
            $form_id = sanitize_key($form_id);

            if ($form_id === '' || !is_array($form)) {
                continue;
            }

            $fields = array();

            if (!empty($form['fields']) && is_array($form['fields'])) {
                foreach ($form['fields'] as $field) {
                    if (!is_array($field)) {
                        continue;
                    }

                    $type = isset($field['type']) ? sanitize_key($field['type']) : 'text';
                    $label = isset($field['label']) ? sanitize_text_field($field['label']) : '';

                    $known = isset(self::field_types()[$type]) || $type === 'select_routing';

                    if ($label === '' || !$known) {
                        continue;
                    }

                    $clean_field = array(
                        'id'       => isset($field['id']) ? sanitize_key($field['id']) : sanitize_key($label),
                        'type'     => $type,
                        'label'    => $label,
                        'required' => empty($field['required']) ? 0 : 1,
                        'options'  => array(),
                    );

                    if ($type === 'placeholder') {
                        $clean_field['placeholder'] = isset($field['placeholder'])
                            ? sanitize_text_field($field['placeholder'])
                            : '';
                    }

                    // Choix pour select / radio / checkbox multiples.
                    if (isset($field['options']) && is_array($field['options'])) {
                        foreach ($field['options'] as $option) {
                            $option = sanitize_text_field($option);

                            if ($option !== '') {
                                $clean_field['options'][] = $option;
                            }
                        }
                    }

                    // Champ marqué « Suppr. » : on l'exclut.
                    if (!empty($field['remove'])) {
                        continue;
                    }

                    $fields[] = $clean_field;
                }
            }

            $clean[$form_id] = array(
                'title'           => isset($form['title']) ? sanitize_text_field($form['title']) : $form_id,
                'recipient_mode'  => ($form['recipient_mode'] ?? 'routing') === 'fixed' ? 'fixed' : 'routing',
                'fixed_recipient' => isset($form['fixed_recipient']) ? sanitize_email($form['fixed_recipient']) : '',
                'fields'          => $fields,
                'show_consent'    => empty($form['show_consent']) ? 0 : 1,
                'consent_label'   => isset($form['consent_label']) ? sanitize_text_field($form['consent_label']) : '',
                'submit_label'    => isset($form['submit_label']) ? sanitize_text_field($form['submit_label']) : 'Envoyer',
            );

            if ($clean[$form_id]['recipient_mode'] === 'fixed' && !is_email($clean[$form_id]['fixed_recipient'])) {
                $clean[$form_id]['recipient_mode'] = 'routing';
            }
        }

        return $clean;
    }

    /** Enregistre les formulaires. */
    public static function save_forms($forms) {
        return update_option(self::OPTION_KEY, $forms, false);
    }

    /** Génère un identifiant unique pour un nouveau formulaire. */
    public static function next_form_id() {
        $forms = self::forms();
        $i = 1;

        while (isset($forms['formulaire_' . $i])) {
            $i++;
        }

        return 'formulaire_' . $i;
    }
}
