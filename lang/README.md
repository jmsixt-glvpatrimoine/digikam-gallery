# Traductions / Translations

*Français d'abord, English below.*

## Français

L'interface est traduite par un fichier par langue dans ce dossier : `fr.php` (langue de référence) et `en.php` (anglais).
Chaque fichier renvoie un tableau `'clé' => 'texte'`.

**Règles**

- `fr.php` est la référence : toute nouvelle phrase s'y ajoute d'abord ; les autres langues retombent sur le français si une clé manque.
- `'_name'` est le nom de la langue affiché dans les menus (écrit dans la langue elle-même : « Deutsch », « English »).
- Une clé finissant par `_html` peut contenir du HTML (`<strong>`, `<code>`, `<a>`) : conservez les balises, ne traduisez que le texte.
- `%s` et `%d` sont des espaces réservés remplis par le programme : gardez-les tous, éventuellement dans un autre ordre selon la grammaire.
- Les clés commençant par `js.` ou `diagjs.` sont envoyées au JavaScript de la page.
- `fmt.dec` et `fmt.thou` donnent le séparateur décimal et celui des milliers ; `unit.mb` l'unité de taille (Mo / MB).
- `hist.<version>` : texte de l'historique des versions (menu ☰ › À propos).

**Interface web** : **☰ › Réglages › Traductions** (`traductions.php`) permet d'ajouter une langue, de modifier les textes (français de référence en regard), de suivre l'avancement, d'importer/exporter un CSV et de contrôler la cohérence ; le dossier `lang/` doit être inscriptible par PHP.

**Ajouter une langue en ligne de commande** (PHP en ligne de commande requis, sur n'importe quel poste)

```
php tools/i18n.php new de "Deutsch"     # crée lang/de.php (copie du français, lignes marquées « // TODO translate »)
php tools/i18n.php todo de              # liste ce qu'il reste à traduire
php tools/i18n.php check de             # contrôle clés manquantes, espaces réservés %s/%d
```

Éditez `lang/de.php` (supprimez le marqueur `// TODO translate` en traduisant). La langue apparaît aussitôt dans le menu ☰ et dans Réglages.

**Faire traduire par quelqu'un d'autre** : `php tools/i18n.php export de de.csv` produit un CSV (séparateur `;`, UTF‑8) à ouvrir dans un tableur ; la colonne `de` est à remplir. Retour : `php tools/i18n.php import de de.csv`.

**Après une mise à jour de l'application** : `php tools/i18n.php check` signale les clés nouvelles ; `php tools/i18n.php sync en` les ajoute (en français, marquées à traduire) et retire celles qui n'existent plus.

Commandes : `list`, `check [code]`, `new`, `sync`, `todo`, `export`, `import`, `changelog` (voir `php tools/i18n.php help`).

## English

The interface is translated with one file per language in this folder: `fr.php` (reference language) and `en.php` (English).
Each file returns an array `'key' => 'text'`.

**Rules**

- `fr.php` is the reference: new strings are added there first; other languages fall back to French when a key is missing.
- `'_name'` is the language name shown in menus (written in the language itself: “Deutsch”, “English”).
- Keys ending in `_html` may contain HTML (`<strong>`, `<code>`, `<a>`): keep the tags, translate only the text.
- `%s` and `%d` are placeholders filled in by the program: keep them all, in a different order if the grammar requires.
- Keys starting with `js.` or `diagjs.` are sent to the page's JavaScript.
- `fmt.dec` and `fmt.thou` are the decimal and thousands separators; `unit.mb` is the size unit.
- `hist.<version>`: version history text (☰ menu › About).

**Web interface**: **☰ › Settings › Translations** (`traductions.php`) lets you add a language, edit the texts (reference French alongside), follow progress, import/export a CSV and check consistency; the `lang/` folder must be writable by PHP.

**Add a language from the command line** (command-line PHP needed, on any computer)

```
php tools/i18n.php new de "Deutsch"     # creates lang/de.php (copy of French, lines marked “// TODO translate”)
php tools/i18n.php todo de              # lists what is left to translate
php tools/i18n.php check de             # checks missing keys, %s/%d placeholders
```

Edit `lang/de.php` (remove the `// TODO translate` marker as you translate). The language immediately appears in the ☰ menu and in Settings.

**Have someone else translate**: `php tools/i18n.php export de de.csv` produces a CSV (`;` separator, UTF‑8) to open in a spreadsheet; fill in the `de` column. Back: `php tools/i18n.php import de de.csv`.

**After an application update**: `php tools/i18n.php check` reports new keys; `php tools/i18n.php sync en` adds them (in French, marked to translate) and removes obsolete ones.

Commands: `list`, `check [code]`, `new`, `sync`, `todo`, `export`, `import`, `changelog` (see `php tools/i18n.php help`).
