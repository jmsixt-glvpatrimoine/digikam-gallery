<?php
// Fonctions communes : connexion à la base digiKam, chemins, authentification

$CONFIG_BASE = require __DIR__ . '/config.php';
$CONFIG = $CONFIG_BASE;

// Réglages modifiables depuis la page « Réglages » (settings.php) : enregistrés dans settings.local.php,
// qui est prioritaire sur config.php. Supprimez ce fichier pour revenir aux valeurs de config.php.
const SETTINGS_KEYS = ['title', 'db_path', 'cache_dir', 'thumb_size', 'per_page', 'password',
                       'groups', 'faces', 'faces_only_identified', 'faces_orientation', 'slideshow_seconds', 'slideshow_fullscreen', 'language'];

function settings_local_file(): string {
    return __DIR__ . '/settings.local.php';
}

(function () {
    global $CONFIG;
    $f = settings_local_file();
    if (is_file($f)) {
        $v = @include $f;
        if (is_array($v)) {
            foreach (SETTINGS_KEYS as $k) {
                if (array_key_exists($k, $v)) {
                    $CONFIG[$k] = $v[$k];
                }
            }
        }
    }
})();

// La page Réglages est ouverte en local, ou à distance seulement si un mot de passe est défini
function settings_accessible(): bool {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return in_array($ip, ['127.0.0.1', '::1'], true) || (string)cfg('password') !== '';
}

// Affiche une erreur lisible au lieu d'une page blanche (ex. table absente de la base)
set_exception_handler(function (Throwable $e) {
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo '<!doctype html><meta charset="utf-8"><body style="font-family:sans-serif;background:#14161a;color:#e8eaed;padding:20px">'
       . '<h2>' . h(t('err.title')) . '</h2><pre style="white-space:pre-wrap">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>'
       . '<p>' . sprintf(t('err.open_diag_html'), '<a style="color:#5aa9ff" href="diagnostic.php">diagnostic.php</a>') . '</p></body>';
});

function cfg(string $key) {
    global $CONFIG;
    return $CONFIG[$key] ?? null;
}

// ---------- Langues ----------
// Chaque langue est un fichier lang/<code>.php qui retourne un tableau clé => texte ('_name' = nom affiché).
// Le français (lang/fr.php) est la langue de référence : toute clé absente d'une langue y est reprise.
// Les clés se terminant par _html peuvent contenir du HTML (texte de confiance, écrit par les traducteurs).
// Outils : php tools/i18n.php help

const LANG_REF = 'fr';

function lang_valid(string $code): bool {
    return (bool)preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $code) && is_file(__DIR__ . '/lang/' . $code . '.php');
}

function lang_load(string $code): array {
    static $cache = [];
    if (!isset($cache[$code])) {
        $cache[$code] = lang_valid($code) ? (array)(include __DIR__ . '/lang/' . $code . '.php') : [];
    }
    return $cache[$code];
}

// Langues disponibles : code => nom affiché
function available_langs(): array {
    $r = [];
    foreach (glob(__DIR__ . '/lang/*.php') ?: [] as $f) {
        $code = basename($f, '.php');
        if (lang_valid($code)) {
            $d = lang_load($code);
            $r[$code] = (string)($d['_name'] ?? $code);
        }
    }
    ksort($r);
    return $r;
}

// Langue courante : ?lang=xx (mémorisée dans un cookie), cookie, réglage 'language', navigateur, puis français
function current_lang(): string {
    static $cur = null;
    if ($cur !== null) {
        return $cur;
    }
    $cur = LANG_REF;
    $req = isset($_GET['lang']) ? strtolower((string)$_GET['lang']) : '';
    if ($req !== '' && lang_valid($req)) {
        if (!headers_sent()) {
            setcookie('dglang', $req, ['expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax']);
        }
        return $cur = $req;
    }
    $c = (string)($_COOKIE['dglang'] ?? '');
    if ($c !== '' && lang_valid($c)) {
        return $cur = $c;
    }
    $conf = (string)cfg('language');
    if ($conf !== '' && $conf !== 'auto' && lang_valid($conf)) {
        return $cur = $conf;
    }
    foreach (explode(',', (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $part) {
        $code = strtolower(trim(explode(';', $part)[0]));
        if ($code === '') continue;
        if (lang_valid($code)) return $cur = $code;
        $short = explode('-', $code)[0];
        if (lang_valid($short)) return $cur = $short;
    }
    return $cur;
}

// Texte traduit ; arguments facultatifs insérés avec sprintf (%s, %d, %1$s…)
function t(string $key, ...$args): string {
    $s = lang_load(current_lang())[$key] ?? lang_load(LANG_REF)[$key] ?? $key;
    return $args ? vsprintf($s, $args) : $s;
}

// Textes du JavaScript : toutes les clés commençant par js. (sans le préfixe), en JSON
function js_i18n(): string {
    $all = lang_load(LANG_REF);
    $cur = lang_load(current_lang());
    $o = [];
    foreach ($all as $k => $v) {
        if (strpos($k, 'js.') === 0) {
            $o[substr($k, 3)] = $cur[$k] ?? $v;
        }
    }
    return json_encode($o, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
}

// Nombre au format de la langue
function fmt_num(float $n, int $dec = 0): string {
    return number_format($n, $dec, t('fmt.dec'), t('fmt.thou'));
}

// Adresse de la page courante avec une autre langue (conserve les filtres)
function lang_url(string $code): string {
    $p = $_GET;
    $p['lang'] = $code;
    return '?' . http_build_query($p);
}

// Ne pas laisser ?lang=… sur les liens construits à partir de l'adresse courante
current_lang();

function h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function require_auth(): void {
    $pwd = cfg('password');
    if ($pwd === '' || $pwd === null) {
        return;
    }
    session_start();
    if (isset($_POST['password'])) {
        if (hash_equals($pwd, (string)$_POST['password'])) {
            $_SESSION['ok'] = true;
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
            exit;
        }
        $error = t('login.bad');
    }
    if (empty($_SESSION['ok'])) {
        http_response_code(401);
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<title>' . h(t('login.title')) . '</title><body style="font-family:sans-serif;display:grid;place-items:center;height:100vh;background:#111;color:#eee">'
           . '<form method="post"><h2>' . h(cfg('title')) . '</h2>'
           . (isset($error) ? '<p style="color:#f66">' . h($error) . '</p>' : '')
           . '<input type="password" name="password" autofocus placeholder="' . h(t('login.pw')) . '" style="padding:8px"> '
           . '<button style="padding:8px">' . h(t('login.enter')) . '</button></form></body>';
        exit;
    }
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $path = cfg('db_path');
        if (!is_file($path)) {
            http_response_code(500);
            exit(h(t('db.missing', (string)$path)));
        }
        $pdo = new PDO('sqlite:' . $path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA query_only = ON');
    }
    return $pdo;
}

// Dossier de cache des miniatures : créé au besoin et fermé à l'accès direct par le web (Apache).
// Les miniatures sont servies par thumb.php, qui vérifie le mot de passe. Pour Nginx, ou pour être
// tranquille partout, placez 'cache_dir' hors de la racine web.
function ensure_cache_dir(): string {
    $dir = (string)cfg('cache_dir');
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $ht = $dir . '/.htaccess';
    if (is_dir($dir) && !is_file($ht)) {
        @file_put_contents($ht, "# Miniatures servies uniquement par thumb.php (qui vérifie le mot de passe)\n"
            . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
    return $dir;
}

// Groupes d'images digiKam : table ImageRelations, type 2 ("Grouped").
// subject = image rangée dans le groupe, object = image principale du groupe.
const DK_REL_GROUPED = 2;

function groups_enabled(): bool {
    static $on = null;
    if ($on === null) {
        $on = false;
        if (cfg('groups') !== false) {
            try {
                $st = db()->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'ImageRelations'");
                $on = (bool)$st->fetchColumn();
            } catch (Throwable $e) {
                $on = false;
            }
        }
    }
    return $on;
}

// Dossiers racine choisis dans diagnostic.php (fichier roots.local.php, prioritaire sur config.php)
function local_roots_file(): string {
    return __DIR__ . '/roots.local.php';
}

function local_roots(): array {
    static $map = null;
    if ($map === null) {
        $map = [];
        $f = local_roots_file();
        if (is_file($f)) {
            $v = include $f;
            if (is_array($v)) {
                foreach ($v as $id => $p) {
                    if (is_string($p) && $p !== '') {
                        $map[(int)$id] = $p;
                    }
                }
            }
        }
    }
    return $map;
}

// Priorité : roots.local.php, puis 'roots' de config.php, puis détection dans la base digiKam
function root_path(int $rootId): ?string {
    $map = local_roots() + (cfg('roots') ?: []);
    if (isset($map[$rootId])) {
        return rtrim($map[$rootId], '/\\');
    }
    return detect_root_path($rootId);
}

// Chemin déduit de la base digiKam seule (identifiant / specificPath), sans réglage manuel
function detect_root_path(int $rootId): ?string {
    $st = db()->prepare('SELECT identifier, specificPath FROM AlbumRoots WHERE id = ?');
    $st->bindValue(1, $rootId, PDO::PARAM_INT);
    $st->execute();
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    $spec = trim((string)$row['specificPath'], '/\\');
    $spec = $spec === '' ? '' : '/' . $spec;

    // digiKam range le point de montage dans l'identifiant, par ex. :
    //   networkshareid:?mountpath=H:/Drive partagés/Database/Photos&fileuuid=...
    //   volumeid:?path=/media/disque&uuid=...
    $ident = (string)$row['identifier'];
    if (($pos = strpos($ident, '?')) !== false) {
        parse_str(substr($ident, $pos + 1), $q);
        $mount = $q['mountpath'] ?? $q['path'] ?? null;
        if (is_string($mount) && $mount !== '') {
            return rtrim($mount, '/\\') . $spec;
        }
    }
    return rtrim((string)$row['specificPath'], '/\\');
}

// Chemin absolu et sûr d'une image à partir de son identifiant
function image_path(int $id): ?string {
    $st = db()->prepare(
        'SELECT i.name, a.relativePath, a.albumRoot
         FROM Images i JOIN Albums a ON a.id = i.album
         WHERE i.id = ? AND i.status = 1'
    );
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    $root = root_path((int)$row['albumRoot']);
    if ($root === null) {
        return null;
    }
    $full = $root . rtrim($row['relativePath'], '/') . '/' . $row['name'];
    $real = realpath($full);
    $realRoot = realpath($root);
    if ($real === false || $realRoot === false || strpos($real, $realRoot) !== 0) {
        return null; // fichier absent ou hors de la collection
    }
    return $real;
}

// ---------- TIFF : les navigateurs ne l'affichent pas, on le convertit en JPEG (mis en cache) ----------

function is_tiff_path(string $path): bool {
    return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['tif', 'tiff'], true);
}

function exec_available(): bool {
    if (!function_exists('exec')) return false;
    $dis = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    return !in_array('exec', $dis, true);
}

// Commande ImageMagick ou libvips disponible sur le serveur (ou null)
function tiff_cli(): ?array {
    static $c = false;
    if ($c !== false) return $c;
    $c = null;
    if (!exec_available()) return null;
    $win = DIRECTORY_SEPARATOR === '\\';
    $find = function (string $name) use ($win): ?string {
        $out = [];
        @exec(($win ? 'where ' : 'command -v ') . escapeshellarg($name) . ' 2>' . ($win ? 'nul' : '/dev/null'), $out, $rc);
        return ($rc === 0 && !empty($out[0])) ? trim($out[0]) : null;
    };
    if ($p = $find('magick')) { $c = ['magick', $p]; }
    elseif (!$win && ($p = $find('convert'))) { $c = ['convert', $p]; }
    elseif ($p = $find('vips')) { $c = ['vips', $p]; }
    return $c;
}

// Moyens de lire le TIFF sur ce serveur : liste de libellés (vide = aucun)
function tiff_support(): array {
    $r = [];
    if (class_exists('Imagick')) {
        try { if (in_array('TIFF', Imagick::queryFormats('TIFF'), true)) $r[] = t('tiff.imagick'); } catch (Throwable $e) {}
    }
    if ($cli = tiff_cli()) $r[] = t('tiff.cli', $cli[0]);
    return $r;
}

// Fichier JPEG converti à partir d'un TIFF (orienté, sRVB, 3000 px max). null si aucun outil disponible.
// $preview = true : à défaut d'outil, utilise la miniature intégrée au fichier (basse définition).
function tiff_jpeg_file(string $path, int $maxDim = 3000): ?string {
    $dir = ensure_cache_dir();
    $key = md5($path) . '_' . filemtime($path) . '_' . $maxDim;
    $out = $dir . '/tiff_' . $key . '.jpg';
    if (is_file($out) && filesize($out) > 0) return $out;

    $tmp = $out . '.' . getmypid() . '.tmp';
    $ok = false;

    if (class_exists('Imagick')) {
        try {
            $im = new Imagick();
            $im->setResourceLimit(Imagick::RESOURCETYPE_MEMORY, 512 * 1024 * 1024);
            $im->readImage($path . '[0]');
            $im->setIteratorIndex(0);
            if (method_exists($im, 'autoOrient')) { $im->autoOrient(); }
            if ($im->getImageColorspace() !== Imagick::COLORSPACE_SRGB) {
                $im->transformImageColorspace(Imagick::COLORSPACE_SRGB);
            }
            if ($im->getImageAlphaChannel()) {
                $im->setImageBackgroundColor('white');
                $im = $im->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            }
            $im->thumbnailImage($maxDim, $maxDim, true);
            $im->setImageFormat('jpeg');
            $im->setImageCompressionQuality(88);
            $im->stripImage();
            $ok = $im->writeImage($tmp);
            $im->clear();
        } catch (Throwable $e) { $ok = false; }
    }

    if (!$ok && ($cli = tiff_cli())) {
        $in = escapeshellarg($path . '[0]');
        $o = escapeshellarg('jpeg:' . $tmp);
        $dimv = (int)$maxDim;
        if ($cli[0] === 'vips') {
            $cmd = escapeshellarg($cli[1]) . ' thumbnail ' . escapeshellarg($path) . ' ' . escapeshellarg($tmp . '[Q=88]') . ' ' . $dimv . ' --size down';
        } else {
            $pre = $cli[0] === 'magick' ? escapeshellarg($cli[1]) : escapeshellarg($cli[1]);
            $cmd = $pre . ' ' . $in . ' -auto-orient -colorspace sRGB -background white -alpha remove -alpha off'
                 . ' -resize ' . $dimv . 'x' . $dimv . '\\> -quality 88 -strip ' . $o;
        }
        $outp = [];
        @exec($cmd . ' 2>&1', $outp, $rc);
        $ok = ($rc === 0 && is_file($tmp) && filesize($tmp) > 0);
    }

    if (!$ok && function_exists('exif_thumbnail')) {
        // Dernier recours : la miniature JPEG intégrée au TIFF (petite, mais mieux que rien)
        $t = @exif_thumbnail($path);
        if ($t !== false && strlen($t) > 0) { $ok = (bool)@file_put_contents($tmp, $t); }
    }

    if ($ok && is_file($tmp) && filesize($tmp) > 0) {
        @rename($tmp, $out);
        return $out;
    }
    @unlink($tmp);
    return null;
}

// ---------- Version de l'application et informations « À propos » ----------
function app_info(): array {
    static $v = null;
    if ($v === null) {
        $v = is_file(__DIR__ . '/version.php') ? (array)include __DIR__ . '/version.php' : [];
        $v += ['name' => 'Galerie digiKam', 'version' => '?', 'date' => '', 'history' => []];
    }
    return $v;
}
function app_version(): string { return (string)app_info()['version']; }

function app_about(): array {
    $r = [];
    $i = app_info();
    $r[t('about.application')] = $i['name'] . ' ' . $i['version'];
    $r[t('about.date')] = $i['date'];
    $r['PHP'] = PHP_VERSION;
    try {
        $r['SQLite'] = (string)db()->query('SELECT sqlite_version()')->fetchColumn();
        $st = db()->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'Settings'");
        if ($st->fetchColumn()) {
            $v = db()->query("SELECT value FROM Settings WHERE keyword = 'DBVersion'")->fetchColumn();
            if ($v !== false && $v !== null) { $r[t('about.schema')] = t('about.schema_v', $v); }
        }
    } catch (Throwable $e) {
    }
    if (function_exists('gd_info')) { $r['GD'] = (string)(gd_info()['GD Version'] ?? t('about.yes')); }
    $r[t('about.exif')] = function_exists('exif_read_data') ? t('about.yes') : t('about.no');
    $r[t('about.tiff')] = tiff_support() ? implode(' ; ', tiff_support()) : t('about.unavailable');
    return $r;
}

// ---------- Textes (description, titre) : encodage ----------

// Rend une chaîne en UTF-8, même si elle mélange UTF-8 valide et octets Windows-1252/Latin-1 :
// les séquences UTF-8 valides sont gardées, chaque octet invalide est converti depuis Windows-1252.
function to_utf8(string $s): string {
    if ($s === '' || preg_match('//u', $s)) {
        return $s;
    }
    if (strncmp($s, "\xFF\xFE", 2) === 0 && function_exists('mb_convert_encoding')) {
        return mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16LE');
    }
    if (strncmp($s, "\xFE\xFF", 2) === 0 && function_exists('mb_convert_encoding')) {
        return mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16BE');
    }
    static $cp = [0x80 => 0x20AC, 0x82 => 0x201A, 0x83 => 0x0192, 0x84 => 0x201E, 0x85 => 0x2026, 0x86 => 0x2020,
        0x87 => 0x2021, 0x88 => 0x02C6, 0x89 => 0x2030, 0x8A => 0x0160, 0x8B => 0x2039, 0x8C => 0x0152,
        0x8E => 0x017D, 0x91 => 0x2018, 0x92 => 0x2019, 0x93 => 0x201C, 0x94 => 0x201D, 0x95 => 0x2022,
        0x96 => 0x2013, 0x97 => 0x2014, 0x98 => 0x02DC, 0x99 => 0x2122, 0x9A => 0x0161, 0x9B => 0x203A,
        0x9C => 0x0153, 0x9E => 0x017E, 0x9F => 0x0178];
    $one = function (int $b) use ($cp): string {
        $cpnt = $cp[$b] ?? $b;
        return $cpnt < 0x80 ? chr($cpnt) : ($cpnt < 0x800 ? chr(0xC0 | ($cpnt >> 6)) . chr(0x80 | ($cpnt & 0x3F))
            : chr(0xE0 | ($cpnt >> 12)) . chr(0x80 | (($cpnt >> 6) & 0x3F)) . chr(0x80 | ($cpnt & 0x3F)));
    };
    $re = '/([\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}'
        . '|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})|(.)/s';
    return preg_replace_callback($re, fn($m) => (isset($m[2]) && $m[2] !== '') ? $one(ord($m[2])) : $m[1], $s);
}

// Textes lus dans le fichier image lui-même : XMP (dc:description, dc:title), EXIF, IPTC
function file_texts(string $path): array {
    $r = ['caption' => [], 'title' => []];
    // XMP incorporé au fichier, puis fichiers « sidecar » .xmp (digiKam en écrit à côté des images)
    $sources = [@file_get_contents($path, false, null, 0, 2 * 1024 * 1024)];
    foreach ([$path . '.xmp', preg_replace('/\.[^.\/\\\\]+$/', '', $path) . '.xmp'] as $side) {
        if (is_file($side) && filesize($side) < 2 * 1024 * 1024) {
            $sources[] = @file_get_contents($side);
        }
    }
    foreach ($sources as $head) {
        if ($head !== false && preg_match('/<x:xmpmeta.*?<\/x:xmpmeta>/s', $head, $m)) {
            foreach (['description' => 'caption', 'title' => 'title'] as $tag => $key) {
                if (preg_match('/<dc:' . $tag . '>.*?<rdf:li[^>]*>(.*?)<\/rdf:li>/s', $m[0], $mm)) {
                    $r[$key][] = html_entity_decode($mm[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
                } elseif (preg_match('/dc:' . $tag . '="([^"]*)"/', $m[0], $mm)) {
                    $r[$key][] = html_entity_decode($mm[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
                }
            }
        }
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (in_array($ext, ['jpg', 'jpeg'], true)) {
        if (function_exists('exif_read_data')) {
            $ex = @exif_read_data($path, 'IFD0');
            if (is_array($ex) && !empty($ex['ImageDescription']) && is_string($ex['ImageDescription'])) {
                $r['caption'][] = to_utf8(trim($ex['ImageDescription']));
            }
        }
        $info = [];
        @getimagesize($path, $info);
        if (!empty($info['APP13']) && function_exists('iptcparse')) {
            $ip = @iptcparse($info['APP13']);
            if (is_array($ip)) {
                $utf8 = isset($ip['1#090'][0]) && strpos($ip['1#090'][0], "\x1B%G") === 0;
                $conv = fn($v) => $utf8 ? (string)$v : to_utf8((string)$v);
                if (!empty($ip['2#120'][0])) $r['caption'][] = $conv($ip['2#120'][0]);
                if (!empty($ip['2#005'][0])) $r['title'][] = $conv($ip['2#005'][0]);
            }
        }
    }
    return $r;
}

// Si le texte de la base contient des « ? » à la place de lettres accentuées (caractères perdus à
// l'enregistrement), retrouve le texte exact dans les métadonnées du fichier, quand il correspond.
function repair_text(string $db, array $candidates): string {
    if (strpos($db, '?') === false && strpos($db, "\u{FFFD}") === false) {
        return $db;
    }
    $norm = fn($s) => trim(preg_replace('/\s+/u', ' ', $s));
    $want = $norm($db);
    foreach ($candidates as $c) {
        $c = $norm((string)$c);
        if ($c === '' || !preg_match('//u', $c) || $c === $want) continue;
        // chaque série de « ? » de la base doit correspondre à des caractères non ASCII du fichier
        $parts = preg_split('/[?\x{FFFD}]+/u', $want);
        $re = '/^' . implode('(?:[^\x00-\x7F]{1,4}|\?)', array_map(fn($p) => preg_quote($p, '/'), $parts)) . '$/u';
        if (@preg_match($re, $c)) {
            return $c;
        }
    }
    return $db;
}

// Valeur « non disponible » : vide, N/A, none, unknown, tirets… ou contenant N/A (ex. « N/A mm »)
function is_na($v): bool {
    if ($v === null || $v === false) return true;
    if (!is_string($v)) return false;
    $t = trim($v);
    if ($t === '') return true;
    if (preg_match('/^(n\/?a|n\.a\.?|none|null|nan|unknown|undefined|inconnu|non renseign\S*|-+|\?+)$/iu', $t)) return true;
    return (bool)preg_match('/(^|[^A-Za-z])N\/A([^A-Za-z]|$)/i', $t);
}
