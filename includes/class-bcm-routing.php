
<?php
if (!defined('ABSPATH')) {
    exit;
}

class BCM_Routing
{
    /**
     * Destinataires des demandes.
     *
     * Les adresses par défaut sont surchargées par la valeur de l'option
     * 'bcm_recipient_{clé}', modifiable depuis la page Réglages du plugin.
     * Un filtre 'bcm_destinations' permet aux développeurs d'ajuster
     * la liste par code.
     */
    public static function destinations()
    {
        $destinations = [
            'information' => [
                'label' => 'Demande d\'information sur une offre',
                'email' => 'demande.commercialgp@blueline.mg',
            ],

            'assistance' => [
                'label' => 'Demande d\'assistance technique',
                'email' => 'support@blueline.mg',
            ],

            'espace_client' => [
                'label' => 'Demande d\'accès à l\'espace client',
                'email' => 'serviceclient@blueline.mg',
            ],

            'changement_offre' => [
                'label' => 'Demande de changement d\'offre',
                'email' => 'fidelisation@staff.blueline.mg',
            ],

            'autres' => [
                'label' => 'Autres',
                'email' => 'serviceclient@blueline.mg',
            ],
        ];

        // Surcharge par les valeurs enregistrées dans les réglages.
        $saved = get_option('bcm_recipients', array());

        if (is_array($saved)) {
            foreach ($destinations as $key => $destination) {

                if (
                    isset($saved[$key]) &&
                    is_email($saved[$key])
                ) {
                    $destinations[$key]['email'] = $saved[$key];
                }
            }
        }

        return apply_filters('bcm_destinations', $destinations);
    }

    /**
     * Retourne le tableau complet du destinataire.
     */
    public static function get_destination($request_type)
    {
        $destinations = self::destinations();

        $request_type = sanitize_key($request_type);

        if (!isset($destinations[$request_type])) {
            return false;
        }

        // Retourne le label ET l'adresse email.
        return $destinations[$request_type];
    }
}
