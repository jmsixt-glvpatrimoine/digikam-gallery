<?php
/**
 * Logique commune de gestion des traductions : utilisée par tools/i18n.php (ligne de commande)
 * et par traductions.php (interface web).  Shared translation-management logic.
 */
const I18N_REF = 'fr';

function i18n_root(): string { return dirname(__DIR__); }
function i18n_file(string $code): string { return i18n_root() . "/lang/$code.php"; }
function i18n_valid_code(string $c): bool { return (bool)preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $c); }
function i18n_exists(string $c): bool { return i18n_valid_code($c) && is_file(i18n_file($c)); }

/** @throws RuntimeException */
function i18n_load(string $code): array {
    if (!i18n_exists($code)) { throw new RuntimeException("Langue introuvable / language not found: $code"); }
    $f = i18n_file($code);
    if (function_exists('opcache_invalidate')) { @opcache_invalidate($f, true); }
    $d = include $f;
    return is_array($d) ? $d : [];
}
function i18n_codes(): array {
    $r = [];
    foreach (glob(i18n_root() . '/lang/*.php') ?: [] as $f) { $r[] = basename($f, '.php'); }
    sort($r);
    return $r;
}
function i18n_php_str(string $s): string {
    if (strpos($s, "\n") === false) { return "'" . addcslashes($s, "\\'") . "'"; }
    return '"' . addcslashes($s, "\\\"\$\n") . '"';
}
function i18n_writable(): bool { return is_dir(i18n_root() . '/lang') && is_writable(i18n_root() . '/lang'); }

/** Écrit un fichier de langue dans l'ordre des clés de référence. @throws RuntimeException */
function i18n_write(string $code, array $data, array $todo = []): void {
    $ref = i18n_load(I18N_REF);
    $order = array_keys($ref);
    foreach (array_keys($data) as $k) { if (!in_array($k, $order, true)) { $order[] = $k; } }
    $name = (string)($data['_name'] ?? $code);
    $o = "<?php\n// " . str_replace(["\r", "\n"], ' ', $name) . " translation. Keys ending in _html may contain HTML. See tools/i18n.php\nreturn [\n";
    $last = null;
    foreach ($order as $k) {
        if ($k === '_name') { $o .= "    '_name' => " . i18n_php_str($name) . ",\n"; continue; }
        if (!array_key_exists($k, $data)) { continue; }
        $g = strpos($k, '.') !== false ? substr($k, 0, strpos($k, '.')) : $k;
        if ($g !== $last) { $o .= "\n    // ---- $g ----\n"; $last = $g; }
        $o .= '    ' . i18n_php_str($k) . ' => ' . i18n_php_str((string)$data[$k]) . ',' . (isset($todo[$k]) ? ' // TODO translate' : '') . "\n";
    }
    $o .= "];\n";
    $f = i18n_file($code);
    $tmp = $f . '.tmp';
    if (@file_put_contents($tmp, $o) === false || !@rename($tmp, $f)) {
        @unlink($tmp);
        throw new RuntimeException("Écriture impossible / cannot write: lang/$code.php");
    }
    if (function_exists('opcache_invalidate')) { @opcache_invalidate($f, true); }
}
/** Clés marquées « // TODO translate ». */
function i18n_todo_keys(string $code): array {
    $r = [];
    foreach (file(i18n_file($code), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (preg_match("/^\s+'((?:[^'\\\\]|\\\\.)*)' =>.*\/\/ TODO translate\s*$/", $line, $m)) { $r[stripcslashes($m[1])] = true; }
    }
    return $r;
}
function i18n_letters(string $s): int { return mb_strlen(preg_replace('/%[sd]|[^\p{L}]/u', '', $s)); }
function i18n_placeholders(string $s): array { preg_match_all('/%(?:\d+\$)?[sd]/', $s, $m); $p = $m[0]; sort($p); return $p; }

/** Clés utilisées dans le code. */
function i18n_scan_code(): array {
    $root = i18n_root();
    $used = [];
    foreach (array_merge(glob("$root/*.php") ?: [], glob("$root/tools/*.php") ?: []) as $f) {
        $b = basename($f);
        $src = file_get_contents($f);
        if (preg_match_all("/(?<![\w>$])t\(\s*'([a-zA-Z0-9_.]+)'(\s*[.,)])/", $src, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                if (substr($x[1], -1) === '.' || trim($x[2]) === '.') { $used['@prefix'][$x[1]] = 1; continue; }
                $used[$x[1]][$b] = 1;
            }
        }
        if (preg_match_all("/'([a-z]+\\.[a-zA-Z0-9_.]*[a-zA-Z0-9_])'/", $src, $m)) {
            foreach ($m[1] as $k) { $used['@lit'][$k] = 1; }
        }
        $pref = $b === 'diagnostic.php' ? 'diagjs.' : ($b === 'index.php' ? 'js.' : null);
        if ($pref) {
            if (preg_match_all("/(?<![\w.])tr\(([^,)]*)/", $src, $m)) {
                foreach ($m[1] as $arg) {
                    if (substr_count($arg, "'") > 2 && preg_match_all("/'([a-zA-Z0-9_.]+)'/", $arg, $q)) {
                        foreach ($q[1] as $k) { $used[$pref . $k][$b] = 1; }
                    }
                }
            }
            if (preg_match_all("/(?<![\w.])tr\(\s*'([a-zA-Z0-9_.]+)'(\s*[,)+])/", $src, $m, PREG_SET_ORDER)) {
                foreach ($m as $x) {
                    if (trim($x[2]) === '+') { $used['@jsprefix'][$pref . $x[1]] = 1; continue; }
                    $used[$pref . $x[1]][$b] = 1;
                }
            }
        }
    }
    return $used;
}
function i18n_is_dynamic(string $k, array $used): bool {
    if ($k[0] === '_' || isset($used['@lit'][$k])) { return true; }
    foreach (array_keys($used['@prefix'] ?? []) as $p) { if (strpos($k, $p) === 0) { return true; } }
    foreach (array_keys($used['@jsprefix'] ?? []) as $p) { if (strpos($k, $p) === 0) { return true; } }
    foreach (['_hint', '_html'] as $suf) {
        if (substr($k, -strlen($suf)) === $suf) {
            $base = substr($k, 0, -strlen($suf));
            if (isset($used[$base]) || isset($used['@lit'][$base])) { return true; }
        }
    }
    return false;
}
function i18n_history_versions(): array {
    $v = include i18n_root() . '/version.php';
    return array_keys($v['history'] ?? []);
}

/** État de chaque clé de référence pour une langue : ok | missing | todo | same. */
function i18n_status(string $code): array {
    $ref = i18n_load(I18N_REF);
    $d = i18n_load($code);
    $todo = i18n_todo_keys($code);
    $st = [];
    foreach ($ref as $k => $v) {
        if ($k === '_name') { continue; }
        if ($code === I18N_REF) { $st[$k] = 'ok'; continue; }
        if (!array_key_exists($k, $d) || $d[$k] === '') { $st[$k] = 'missing'; }
        elseif (isset($todo[$k])) { $st[$k] = 'todo'; }
        elseif ($d[$k] === $v && i18n_letters($v) > 12 && strpos($k, 'fmt.') !== 0) { $st[$k] = 'same'; }
        else { $st[$k] = 'ok'; }
    }
    return $st;
}
/** [nom, total, traduit, pourcentage] */
function i18n_coverage(string $code): array {
    $st = i18n_status($code);
    $total = count($st);
    $ok = count(array_filter($st, fn($s) => $s === 'ok'));
    $d = i18n_load($code);
    return ['name' => (string)($d['_name'] ?? $code), 'total' => $total, 'done' => $ok, 'pct' => $total ? (int)round(100 * $ok / $total) : 100];
}

/** Contrôle global : ['errors' => [...], 'warns' => [...]] (lignes de texte). */
function i18n_check(?string $only = null): array {
    $ref = i18n_load(I18N_REF);
    $used = i18n_scan_code();
    $E = []; $W = [];
    foreach ($used as $k => $files) {
        if ($k[0] === '@') { continue; }
        if (!array_key_exists($k, $ref)) { $E[] = "clé utilisée mais absente de fr.php / key used but missing from fr.php : $k (" . implode(', ', array_keys($files)) . ')'; }
    }
    foreach (array_keys($ref) as $k) {
        if (!isset($used[$k]) && !i18n_is_dynamic($k, $used)) { $W[] = "clé de fr.php non trouvée dans le code / key not found in code : $k"; }
    }
    foreach (i18n_history_versions() as $v) {
        if (!isset($ref["hist.$v"])) { $E[] = "version $v sans texte hist.$v dans fr.php / version $v without hist.$v text in fr.php"; }
    }
    foreach (i18n_codes() as $c) {
        if ($c === I18N_REF || ($only && $only !== $c)) { continue; }
        $d = i18n_load($c);
        $todo = i18n_todo_keys($c);
        foreach (array_diff(array_keys($ref), array_keys($d)) as $k) { $E[] = "[$c] manquante / missing : $k"; }
        foreach (array_diff(array_keys($d), array_keys($ref)) as $k) { $W[] = "[$c] en trop / extra : $k"; }
        foreach ($ref as $k => $v) {
            if (!isset($d[$k]) || $k[0] === '_') { continue; }
            if (i18n_placeholders($v) !== i18n_placeholders((string)$d[$k])) { $E[] = "[$c] espaces réservés (%s/%d) différents / placeholders differ : $k"; }
            if (isset($todo[$k])) { $W[] = "[$c] à traduire / to translate : $k"; }
            elseif ($d[$k] === $v && i18n_letters($v) > 12 && strpos($k, 'fmt.') !== 0) { $W[] = "[$c] identique au français ? / same as French? : $k"; }
            if ($d[$k] === '') { $W[] = "[$c] vide / empty : $k"; }
        }
    }
    return ['errors' => $E, 'warns' => $W];
}

/** @throws RuntimeException */
function i18n_new(string $code, string $name): void {
    if (!i18n_valid_code($code)) { throw new RuntimeException("Code invalide / invalid code (ex. en, de, pt-BR): $code"); }
    if (i18n_exists($code)) { throw new RuntimeException("Existe déjà / already exists: $code"); }
    $name = trim($name);
    if ($name === '' || mb_strlen($name) > 40) { throw new RuntimeException('Nom invalide / invalid name'); }
    $d = i18n_load(I18N_REF);
    $d['_name'] = $name;
    $todo = [];
    foreach ($d as $k => $v) { if ($k[0] !== '_') { $todo[$k] = true; } }
    i18n_write($code, $d, $todo);
}
/** @return array [ajoutées, retirées] */
function i18n_sync(string $code): array {
    $ref = i18n_load(I18N_REF); $d = i18n_load($code); $todo = i18n_todo_keys($code);
    $add = 0; $del = 0;
    foreach ($ref as $k => $v) { if (!array_key_exists($k, $d)) { $d[$k] = $v; $todo[$k] = true; $add++; } }
    foreach (array_keys($d) as $k) { if (!array_key_exists($k, $ref)) { unset($d[$k], $todo[$k]); $del++; } }
    i18n_write($code, $d, $todo);
    return [$add, $del];
}
/**
 * Enregistre des traductions : $entries = [clé => texte]. Retourne [enregistrées, messages d'erreur].
 * Un texte vide laisse la clé en « à traduire » ; des espaces réservés incohérents sont refusés.
 */
function i18n_save_entries(string $code, array $entries, ?string $name = null): array {
    $ref = i18n_load(I18N_REF); $d = i18n_load($code); $todo = i18n_todo_keys($code);
    $n = 0; $errs = [];
    foreach ($entries as $k => $v) {
        $k = (string)$k;
        if (!array_key_exists($k, $ref) || $k === '_name') { continue; }
        $v = str_replace("\r\n", "\n", (string)$v);
        if (($d[$k] ?? null) === $v && !isset($todo[$k])) { continue; }
        if (trim($v) === '') { continue; }
        if (i18n_placeholders($ref[$k]) !== i18n_placeholders($v)) { $errs[] = $k; continue; }
        $d[$k] = $v;
        unset($todo[$k]);   // texte soumis = validé (même identique au français)
        $n++;
    }
    if ($name !== null && trim($name) !== '' && $code !== I18N_REF) { $d['_name'] = trim($name); }
    i18n_write($code, $d, $todo);
    return [$n, $errs];
}
function i18n_export_csv(string $code, $fh): void {
    $ref = i18n_load(I18N_REF); $d = i18n_load($code);
    fwrite($fh, "\xEF\xBB\xBF");
    fputcsv($fh, ['key', I18N_REF, $code], ';', '"', '');
    foreach ($ref as $k => $v) { fputcsv($fh, [$k, $v, $d[$k] ?? ''], ';', '"', ''); }
}
/** @return array [importées, ignorées, messages] */
function i18n_import_csv(string $code, string $file): array {
    $ref = i18n_load(I18N_REF); $d = i18n_load($code); $todo = i18n_todo_keys($code);
    $fh = fopen($file, 'r');
    if ($fh === false) { throw new RuntimeException("Fichier illisible / unreadable: $file"); }
    if (fread($fh, 3) !== "\xEF\xBB\xBF") { rewind($fh); }
    $n = 0; $skip = 0; $msgs = [];
    while (($row = fgetcsv($fh, 0, ';', '"', '')) !== false) {
        if (count($row) < 3 || $row[0] === 'key') { continue; }
        [$k, , $v] = $row;
        if (!array_key_exists($k, $ref) || $k === '_name' || $v === '' || ($v === $ref[$k] && i18n_letters($v) > 12)) { $skip++; continue; }
        if (i18n_placeholders($ref[$k]) !== i18n_placeholders($v)) { $msgs[] = $k; $skip++; continue; }
        $d[$k] = $v; unset($todo[$k]); $n++;
    }
    fclose($fh);
    i18n_write($code, $d, $todo);
    return [$n, $skip, $msgs];
}
