<?php
// Source unique de la version de l'application.
// À chaque évolution : changez 'version' et 'date', et ajoutez une entrée EN HAUT de 'history'.
// Numérotation : majeur.mineur.correctif (nouvelle fonction = mineur, correction = correctif).
return [
    'name'    => 'Galerie digiKam',
    'version' => '1.9.3',
    'date'    => '2026-12-05',
    'history' => [
        '1.9.3' => ['2026-12-05', 'Description : réparation des caractères « � » (texte mixte UTF-8/Windows-1252, reprise depuis XMP incorporé ou fichier .xmp associé, EXIF, IPTC).'],
        '1.9.2' => ['2026-12-05', 'Panneau d\'informations : les métadonnées « N/A » ou vides ne sont plus affichées.'],
        '1.9.1' => ['2026-12-05', 'Correction des accents dans les descriptions et titres (conversion d\'encodage, reprise du texte depuis XMP/EXIF/IPTC quand la base contient des « ? »).'],
        '1.9.0' => ['2026-12-05', 'Plein écran dans la visionneuse (bouton ⛶, touche P) et option « diaporama en plein écran ».'],
        '1.8.0' => ['2026-12-05', 'Diaporama dans la visionneuse (bouton ▶, touche S) ; durée d\'affichage réglable dans Réglages.'],
        '1.7.1' => ['2026-12-05', 'Page d\'aide utilisateur (menu ☰), titre en bleu, espacement sous le titre.'],
        '1.7.0' => ['2026-12-05', 'Menu ☰ (Réglages, À propos), page Réglages (settings.local.php), téléchargement de l\'image d\'origine, indicateur de version.'],
        '1.6.0' => ['', 'Rotation de l\'image dans la visionneuse, lecture des TIFF (conversion en JPEG), cache des miniatures protégé.'],
        '1.5.0' => ['', 'Choix des dossiers racine dans le diagnostic (hébergement Linux), noms d\'albums, bouton masquer/afficher les albums.'],
        '1.4.0' => ['', 'Groupes d\'images digiKam : image principale seule et lien vers le groupe.'],
        '1.3.0' => ['', 'Visages reconnus (optionnel) : cadres, noms, recherche par personne, visages identifiés seulement.'],
        '1.2.0' => ['', 'Arbre d\'étiquettes repliable avec compteurs incluant les sous-étiquettes.'],
        '1.1.0' => ['', 'Informations EXIF, étiquettes et description dans la visionneuse, recherche par étiquette.'],
        '1.0.0' => ['', 'Première version : galerie, albums, visionneuse.'],
    ],
];
