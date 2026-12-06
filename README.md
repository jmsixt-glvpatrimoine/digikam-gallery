# digiKam Gallery

🇫🇷 [Lire en français](README.fr.md)

A **PHP** web application to browse, from a web browser, the photos managed by [digiKam](https://www.digikam.org/). It reads the digiKam SQLite database (`digikam4.db`) and the image files on the server directly, **read-only**: nothing is ever modified.

Current version: **2.1.0** — see the [changelog](CHANGELOG.md).

> Independent project, not affiliated with the digiKam project.

![Gallery](docs/images/en/galerie.jpg)

## Features

- Thumbnail gallery (cached), paging, sorting, rating filter
- Albums (with collection name) and collapsible tag tree with counters
- Search by name, tag and description; combinable tags
- Viewer: keyboard arrows, EXIF panel, title, tags, GPS; the photo **description is highlighted** under the image
- Rotation, original download, **slideshow** (adjustable duration) and **full screen**
- Faces recognised by digiKam (optional) and digiKam **image groups**
- **TIFF** support (JPEG conversion via Imagick/ImageMagick)
- Repair of damaged accents (“?”, “�”) in descriptions, from the photo's metadata
- **Settings** page (☰ menu), user help, “About” window with the version
- **Multilingual** interface and documentation (French, English), with a **web translation editor** (Settings › Translations) and command-line tools to add a language
- Diagnostics page with root-folder selection (migration, Linux hosting)
- Optional password

![Viewer](docs/images/en/visionneuse.jpg)

## Requirements

- PHP 7.4 or later (tested with 8.x), extensions `pdo_sqlite` and `gd`; `exif` recommended
- For TIFF: the `imagick` extension **or** command-line ImageMagick / libvips
- Read access to `digikam4.db` **and** to the photo folders from the server

## Quick start

```bash
git clone https://github.com/<user>/digikam-gallery.git
cd digikam-gallery
# 1. Edit config.php: db_path (path of digikam4.db, ideally a copy)
# 2. Local trial:
php -S localhost:8080
```

1. Open `http://localhost:8080/diagnostic.php`: all indicators should be green. If the photos are not found, choose the folder of each collection in “Choose root folders”.
2. Open `http://localhost:8080/`.
3. Settings can then be changed in the ☰ menu > Settings.
4. On a server: delete `diagnostic.php` once set up, define a password and use HTTPS.

Debian/Ubuntu: `sudo apt install php-sqlite3 php-gd php-mbstring php-xml php-imagick`

## Languages

The interface follows the browser language (or the default set in Settings); visitors can switch from the ☰ menu. Translations live in `lang/` (`fr.php` is the reference, `en.php` English). Add a language, edit texts, import/export CSV and check consistency from **☰ › Settings › Translations** (`traductions.php`), or from the command line:

```bash
php tools/i18n.php list                 # languages and coverage
php tools/i18n.php new de "Deutsch"     # add a language
php tools/i18n.php check                # find missing keys / placeholders
```

See [lang/README.md](lang/README.md) for the translator guide.

## Documentation

Full documentation (Windows/Linux installation, configuration, usage, troubleshooting):
English — [HTML](docs/documentation-digikam-gallery-en.html) · [Word](docs/documentation-digikam-gallery-en.docx);
Français — [HTML](docs/documentation-galerie-digikam.html) · [Word](docs/documentation-galerie-digikam.docx)
(screenshots use a fictitious sample library).

## Security

- Database opened read-only (`PRAGMA query_only`), image paths checked (the file must be inside the collection).
- `cache/` gets an `.htaccess` (Apache). **Nginx** ignores it: add a deny rule or put `cache_dir` outside the web root.
- The password is stored in clear text in `config.php` / `settings.local.php`: use HTTPS.
- `tools/i18n.php` only runs from the command line.
- Never commit your database or your photos (`.gitignore` provided).

## Limitations

SQLite only; RAW, HEIC and videos show a grey placeholder; browse-only; no full screen on iPhone (Safari).

## License

[MIT](LICENSE) — remember to replace `<VOTRE NOM>` in the LICENSE file.
