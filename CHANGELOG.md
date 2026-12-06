# Changelog

🇫🇷 [Version française](CHANGELOG.fr.md). The version number is defined in `version.php` (major.minor.patch); texts live in `lang/*.php` (`hist.<version>` keys).

## 2.1.0 — 2026-12-06

- Viewer: the photo description (digiKam caption) is shown prominently under the image, above the file name.

## 2.0.0 — 2026-12-06

- Web interface to manage translations (Settings › Translations): add a language, edit the texts, progress, CSV import/export, consistency check.

## 1.10.0 — 2026-12-06

- Multilingual interface and documentation (French, English), language selector in the ☰ menu and in Settings, translation tools (tools/i18n.php).

## 1.9.3 — 2026-12-05

- Description: repair of “�” characters (mixed UTF-8/Windows-1252 text, text recovered from embedded XMP or a sidecar .xmp file, EXIF, IPTC).

## 1.9.2 — 2026-12-05

- Information panel: “N/A” or empty metadata are no longer displayed.

## 1.9.1 — 2026-12-05

- Fixed accents in descriptions and titles (encoding conversion, text recovered from XMP/EXIF/IPTC when the database contains “?”).

## 1.9.0 — 2026-12-05

- Full screen in the viewer (⛶ button, P key) and “slideshow in full screen” option.

## 1.8.0 — 2026-12-05

- Slideshow in the viewer (▶ button, S key); display duration adjustable in Settings.

## 1.7.1 — 2026-12-05

- User help page (☰ menu), blue title, spacing under the title.

## 1.7.0 — 2026-12-05

- Menu ☰ (Settings, About), Settings page (settings.local.php), download of the original image, version indicator.

## 1.6.0

- Image rotation in the viewer, TIFF support (JPEG conversion), protected thumbnail cache.

## 1.5.0

- Root folder selection in diagnostics (Linux hosting), album names, show/hide albums button.

## 1.4.0

- digiKam image groups: main image only and link to the group.

## 1.3.0

- Recognised faces (optional): boxes, names, search by person, identified faces only.

## 1.2.0

- Collapsible tag tree with counters including sub-tags.

## 1.1.0

- EXIF information, tags and description in the viewer, search by tag.

## 1.0.0

- First version: gallery, albums, viewer.
