
GJ FORMULAIRE
Version : 1.3.0
Auteur : Jonhson Ratsimabaherison

SHORTCODE :
[gj_formulaire]

ANCIEN SHORTCODE COMPATIBLE :
[blueline_contact_form]

CHAMPS :
- Nom
- Prénom
- Téléphone
- Email
- Objet de la demande
- Message
- Case d'acceptation

DATE :
Générée automatiquement côté serveur.
Non affichée dans le formulaire.
Fuseau horaire défini dans WordPress.

DESTINATAIRES :
Modifiables depuis GJ Formulaire > Réglages
(laisser vide pour conserver l'adresse par défaut).

Demander une information sur une offre :
demande.commercialgp@blueline.mg

Demande d'assistance Technique :
support@blueline.mg

Demande d'accès à l'espace client :
serviceclient@blueline.mg

Demande de changement d'offre :
fidelisation@staff.blueline.mg

Autres :
serviceclient@blueline.mg

TELEPHONE :
Par défaut, seuls les numéros malgaches sont acceptés :
- Mobiles : 032 / 033 / 034 / 037 / 038 / 059
- Fixes : 020 / 022
- International : +261 suivi du numéro sans le 0
Exemples valides : 034 12 345 67, +261 34 12 345 67, 020 22 345 67.
Modifiable dans Réglages (décocher "Numéros malgaches uniquement"
pour accepter tous les formats).

SECURITE :
- Validation côté serveur
- Protection CSRF avec nonce WordPress
- Nettoyage des données
- Protection honeypot (champ invisible)
- Piège temporel (soumission trop rapide = robot bloqué)
- Limitation des tentatives par IP (20/heure)
- Détection de l'IP derrière proxy/CDN
- Destinataires définis côté serveur
- Protection des accès administrateur
- Requêtes SQL sécurisées

ADMINISTRATION :
- Boîte de réception avec statistiques
- Filtres : recherche, objet, statut
- Badge "nouveaux messages" sur le menu
- Widget tableau de bord (demandes récentes)
- Export CSV des demandes (respecte les filtres actifs)
- Suivi interne : Nouveau / En cours / Traité
- Renvoi d'email en un clic si l'envoi a échoué
- Liens cliquables (tel: / mailto:) dans le détail
- Réglages : destinataires + accusé de réception automatique

ACCUSE DE RECEPTION :
Email automatique envoyé à l'expéditeur,
activable et personnalisable dans les Réglages.

DESINSTALLATION :
La suppression du plugin retire la table,
les options et les données (conformité RGPD).

DEVELOPPEURS :
Filtre "bcm_destinations" pour modifier la liste
des destinataires par code :

add_filter('bcm_destinations', function ($destinations) {
    // vos modifications
    return $destinations;
});

HISTORIQUE :
Les demandes sont enregistrées dans la base de données WordPress.
L'accès est réservé aux administrateurs autorisés.

PURGE AUTOMATIQUE :
Les demandes traitées peuvent être supprimées automatiquement
après X jours (0 = désactivé, configurable dans les Réglages).

TRACE ANTI-SPAM :
Chaque demande enregistre l'adresse IP et le navigateur
de l'expéditeur (visibles dans le détail et l'export CSV).
