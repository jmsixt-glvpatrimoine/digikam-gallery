# Galerie digiKam

Application web en **PHP** pour consulter, depuis un navigateur, les photos gérées par [digiKam](https://www.digikam.org/). Elle lit directement la base SQLite de digiKam (`digikam4.db`) et les fichiers images du serveur, **en lecture seule** : rien n'est jamais modifié.

Version actuelle : **1.9.3** — voir le [journal des modifications](CHANGELOG.md).

> Projet indépendant, non affilié au projet digiKam.

!\[Galerie](docs/images/galerie.jpg)

## Fonctions

* Galerie de miniatures (cache), pagination, tri, filtre par note
* Albums (avec nom de collection) et arbre d'étiquettes repliable avec compteurs
* Recherche par nom, étiquette et description ; étiquettes combinables
* Visionneuse : flèches clavier, panneau EXIF, titre, description, étiquettes, GPS
* Rotation, téléchargement de l'original, **diaporama** (durée réglable) et **plein écran**
* Visages reconnus par digiKam (optionnel) et **groupes d'images** digiKam
* Lecture des **TIFF** (conversion JPEG via Imagick/ImageMagick)
* Réparation des accents abîmés (« ? », «  ») dans les descriptions, à partir des métadonnées de la photo
* Page **Réglages** (menu ☰), aide utilisateur, fenêtre « À propos » avec la version
* Page de diagnostic avec choix des dossiers racine (déménagement, hébergement Linux)
* Mot de passe optionnel

!\[Visionneuse](docs/images/visionneuse.jpg)

## Prérequis

* PHP 7.4 ou supérieur (testé avec 8.x), extensions `pdo\_sqlite` et `gd` ; `exif` recommandée
* Pour les TIFF : extension `imagick` **ou** ImageMagick / libvips en ligne de commande
* Accès en lecture à `digikam4.db` **et** aux dossiers de photos depuis le serveur

## Installation rapide

```bash
git clone https://github.com/jmsixt-glvpatrimoine/digikam-gallery.git
cd galerie-digikam
# 1. Éditez config.php : db\_path (chemin de digikam4.db, idéalement une copie)
# 2. Essai local :
php -S localhost:8080
```

1. Ouvrez `http://localhost:8080/diagnostic.php` : tous les voyants doivent être verts. Si les photos ne sont pas trouvées, choisissez le dossier de chaque collection dans « Choisir les dossiers racine ».
2. Ouvrez `http://localhost:8080/`.
3. Les paramètres se modifient ensuite dans le menu ☰ > Réglages.
4. Sur un serveur : supprimez `diagnostic.php` une fois la mise en place terminée, définissez un mot de passe et utilisez HTTPS.

Debian/Ubuntu : `sudo apt install php-sqlite3 php-gd php-mbstring php-xml php-imagick`

## Documentation

Documentation complète (installation Windows/Linux, configuration, utilisation, dépannage) :
[HTML](docs/documentation-galerie-digikam.html) · [Word](docs/documentation-galerie-digikam.docx)
(les captures utilisent une photothèque d'exemple fictive).

## Sécurité

* Base ouverte en lecture seule (`PRAGMA query\_only`), chemins d'images vérifiés (le fichier doit être dans la collection).
* `cache/` reçoit un `.htaccess` (Apache). **Nginx** l'ignore : ajoutez une règle de refus ou placez `cache\_dir` hors de la racine web.
* Le mot de passe est stocké en clair dans `config.php` / `settings.local.php` : utilisez HTTPS.
* Ne versionnez jamais votre base ni vos photos (`.gitignore` fourni).

## Limites

SQLite uniquement ; RAW, HEIC et vidéos affichent une vignette grise ; consultation seule ; pas de plein écran sur iPhone (Safari).

## Licence

[MIT](LICENSE)

