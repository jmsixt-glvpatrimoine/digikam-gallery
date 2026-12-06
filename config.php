<?php
// Configuration de la galerie digiKam

return [
    // Chemin complet vers la base digiKam (SQLite).
    // Conseil : travaillez sur une COPIE de digikam4.db pour éviter tout verrou.
    // Windows : utilisez des barres obliques /  (ex. 'C:/Users/Vous/Pictures/digikam4.db')
    'db_path' => '/chemin/vers/digikam4.db',

    // Correspondance entre l'identifiant de la collection (table AlbumRoots)
    // et son chemin RÉEL sur le serveur qui exécute PHP.
    // Windows : OBLIGATOIRE en pratique, car digiKam y stocke un chemin relatif au disque.
    // Exemples : 1 => '/mnt/photos',   ou sous Windows   1 => 'D:/Photos',
    // Le plus simple : ouvrez diagnostic.php, section « Choisir les dossiers racine » (parcourir,
    // recherche automatique, vérification) ; le choix est enregistré dans roots.local.php, qui
    // est prioritaire sur cette liste.
    'roots' => [
        // 1 => 'D:/Photos',
    ],

    // Dossier de cache des miniatures (doit être accessible en écriture par PHP)
    'cache_dir' => __DIR__ . '/cache',

    // Taille des miniatures (pixels) et nombre d'images par page
    'thumb_size' => 320,
    'per_page'   => 60,

    // Langue de l'interface : 'auto' (langue du navigateur, sinon français) ou un code de lang/ : 'fr', 'en'…
    // Chaque visiteur peut aussi choisir sa langue dans le menu ☰ (mémorisée dans un cookie).
    'language'   => 'auto',

    // Diaporama de la visionneuse : durée d'affichage de chaque photo, en secondes (1 à 60).
    // Modifiable aussi dans le menu ☰ > Réglages.
    'slideshow_seconds' => 5,
    // true : le diaporama passe automatiquement en plein écran quand on le lance (le bouton ⛶ et la touche P
    // permettent de toute façon d'activer le plein écran à la main).
    'slideshow_fullscreen' => false,

    // Protection par mot de passe simple (laisser '' pour désactiver).
    // À utiliser avec HTTPS.
    'password' => '',

    // Groupes d'images de digiKam : la galerie n'affiche que l'image principale de chaque
    // groupe (avec une pastille ⧉ n) ; la visionneuse donne un lien vers tout le groupe.
    // Mettre false pour afficher toutes les images séparément.
    'groups' => true,

    // Visages reconnus par digiKam : noms dans le panneau ⓘ et cadres sur la photo
    // (bouton ☺ ou touche f dans la visionneuse). Mettre false pour tout désactiver.
    'faces' => true,

    // true : n'afficher que les visages identifiés (personne confirmée dans digiKam).
    // false : afficher aussi les visages inconnus, à confirmer et les suggestions.
    'faces_only_identified' => true,

    // Les coordonnées des visages sont lues dans l'image brute, puis corrigées de
    // l'orientation EXIF. Si les cadres sont décalés sur des photos prises en vertical,
    // essayez false.
    'faces_orientation' => true,

    'title' => 'Ma photothèque digiKam',
];
