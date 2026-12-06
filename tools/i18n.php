<?php
/**
 * Outil en ligne de commande pour gérer les traductions / Command-line tool to manage translations.
 *   php tools/i18n.php help
 * (Une interface web équivalente existe : traductions.php / an equivalent web UI exists.)
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/i18n_lib.php';

function out(string $s = ''): void { fwrite(STDOUT, $s . "\n"); }
function err(string $s): void { fwrite(STDERR, $s . "\n"); }

function cmd_help(): void {
    out(<<<TXT
Gestion des traductions / Translation management
Usage : php tools/i18n.php <commande> [arguments]

  list                       Langues disponibles et taux de traduction / available languages and coverage
  check [code]               Contrôle : clés manquantes, en trop, espaces réservés (%s %d) incohérents,
                             clés non définies ou inutilisées dans le code, historique des versions
                             (code de sortie 1 en cas d'erreur / exit code 1 on error)
  new <code> "<Nom>"         Crée une langue (copie du français, à traduire) / create a language
  sync <code>                Ajoute à la langue les clés nouvelles du français (marquées « // TODO translate »)
                             et retire les clés disparues / add new French keys, drop obsolete ones
  todo <code>                Liste les clés à traduire (manquantes, marquées TODO, ou identiques au français)
  export <code> [fichier]    Exporte en CSV (clé;français;langue) pour un traducteur / export to CSV
  import <code> <fichier>    Importe un CSV (colonnes clé;français;langue) / import a CSV
  changelog [code]           Affiche l'historique des versions dans la langue (Markdown)

Le français (lang/fr.php) est la langue de référence : toute nouvelle phrase s'y ajoute d'abord.
French (lang/fr.php) is the reference language: new strings are added there first.
Interface web : traductions.php (menu ☰ › Réglages › Traductions) / web UI: traductions.php
Voir / see lang/README.md
TXT);
}

function cmd_list(): void {
    out(sprintf("%-8s %-22s %6s %8s", 'code', 'nom / name', 'clés', 'traduit'));
    foreach (i18n_codes() as $c) {
        $v = i18n_coverage($c);
        out(sprintf("%-8s %-22s %6d %7d%%", $c, $v['name'], $v['total'], $v['pct']));
    }
}
function cmd_check(?string $only): int {
    $r = i18n_check($only);
    foreach ($r['errors'] as $l) { out("ERREUR  $l"); }
    foreach ($r['warns'] as $l) { out("avert.  $l"); }
    out("\n" . count($r['errors']) . " erreur(s), " . count($r['warns']) . " avertissement(s).");
    return $r['errors'] ? 1 : 0;
}
function cmd_new(string $code, string $name): void {
    i18n_new($code, $name);
    out("Créé " . i18n_file($code) . " : traduisez les lignes marquées « // TODO translate » (copie du français).");
    out("Réglez aussi 'fmt.dec', 'fmt.thou' et 'unit.mb'. Puis : php tools/i18n.php check $code");
}
function cmd_sync(string $code): void { [$a, $d] = i18n_sync($code); out("$code : $a clé(s) ajoutée(s) (à traduire), $d retirée(s)."); }
function cmd_todo(string $code): void {
    $ref = i18n_load(I18N_REF); $n = 0;
    foreach (i18n_status($code) as $k => $s) {
        if ($s === 'ok') { continue; }
        out(sprintf("%-10s %-28s %s", $s, $k, $ref[$k])); $n++;
    }
    out("\n$n clé(s) à traiter.");
}
function cmd_export(string $code, ?string $file): void {
    $fh = fopen($file ?: 'php://stdout', 'w'); i18n_export_csv($code, $fh); fclose($fh);
    if ($file) { out("Exporté : $file"); }
}
function cmd_import(string $code, string $file): void {
    if (!is_file($file)) { err("Fichier introuvable : $file"); exit(1); }
    [$n, $skip, $msgs] = i18n_import_csv($code, $file);
    foreach ($msgs as $k) { err("Ignoré (espaces réservés %s/%d différents) : $k"); }
    out("$code : $n clé(s) importée(s), $skip ignorée(s).");
}
function cmd_changelog(?string $code): void {
    $code = $code ?: REF;
    $ref = i18n_load(I18N_REF); $d = i18n_load($code);
    $v = include i18n_root() . "/version.php";
    foreach ($v['history'] as $ver => $date) {
        out('- **' . $ver . '**' . ($date ? " ($date)" : '') . ' : ' . ($d["hist.$ver"] ?? $ref["hist.$ver"] ?? ''));
    }
}

// ---------------------------------------------------------------- main
try {
    $a = array_slice($argv, 1);
    $cmd = $a[0] ?? 'help';
    switch ($cmd) {
        case 'help': case '-h': case '--help': cmd_help(); break;
        case 'list': cmd_list(); break;
        case 'check': exit(cmd_check($a[1] ?? null));
        case 'new': if (count($a) < 3) { err('Usage: new <code> "<Nom>"'); exit(1); } cmd_new($a[1], $a[2]); break;
        case 'sync': if (!isset($a[1])) { err('Usage: sync <code>'); exit(1); } cmd_sync($a[1]); break;
        case 'todo': if (!isset($a[1])) { err('Usage: todo <code>'); exit(1); } cmd_todo($a[1]); break;
        case 'export': if (!isset($a[1])) { err('Usage: export <code> [fichier]'); exit(1); } cmd_export($a[1], $a[2] ?? null); break;
        case 'import': if (count($a) < 3) { err('Usage: import <code> <fichier>'); exit(1); } cmd_import($a[1], $a[2]); break;
        case 'changelog': cmd_changelog($a[1] ?? null); break;
        default: err("Commande inconnue : $cmd"); cmd_help(); exit(1);
    }
} catch (RuntimeException $e) { err($e->getMessage()); exit(1); }
