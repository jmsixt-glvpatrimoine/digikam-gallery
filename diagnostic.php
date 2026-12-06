<?php
// Page de diagnostic et de réglage des dossiers racine : à supprimer (ou protéger) une fois la galerie en service.
require __DIR__ . '/lib.php';

// Accès : en local (localhost), ou à distance seulement si un mot de passe est défini dans config.php.
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$isLocal = in_array($ip, ['127.0.0.1', '::1'], true);
if (!$isLocal && (string)cfg('password') === '') {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    exit('<!doctype html><meta charset="utf-8"><body style="font-family:sans-serif;padding:20px">'
       . '<h3>' . h(t('diag.forbidden_h')) . '</h3><p>' . t('diag.forbidden_html') . '</p></body>');
}
require_auth();
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (empty($_SESSION['dgtoken'])) {
    $_SESSION['dgtoken'] = bin2hex(random_bytes(16));
}

// ---------- Outils pour le choix des dossiers racine ----------

function norm_path(string $p): string {
    return rtrim(str_replace('\\', '/', trim($p)), '/');
}

// Combien d'images (échantillon réparti de 200) de la collection existent sous ce dossier ?
function sample_check(PDO $pdo, int $rootId, string $path): array {
    $path = norm_path($path);
    $res = ['path' => $path, 'isDir' => false, 'readable' => false, 'sample' => 0, 'found' => 0];
    $res['isDir'] = $path !== '' && @is_dir($path);
    $res['readable'] = $res['isDir'] && @is_readable($path);
    $st = $pdo->prepare('SELECT i.name, a.relativePath FROM Images i JOIN Albums a ON a.id = i.album
                         WHERE a.albumRoot = ? AND i.status = 1 ORDER BY (i.id % 997), i.id LIMIT 200');
    $st->bindValue(1, $rootId, PDO::PARAM_INT);
    $st->execute();
    foreach ($st->fetchAll() as $im) {
        $res['sample']++;
        if ($res['readable'] && @is_file($path . rtrim($im['relativePath'], '/') . '/' . $im['name'])) {
            $res['found']++;
        }
    }
    return $res;
}

function root_row(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare('SELECT id, label, identifier, specificPath FROM AlbumRoots WHERE id = ?');
    $st->bindValue(1, $id, PDO::PARAM_INT);
    $st->execute();
    return $st->fetch() ?: null;
}

function json_out(array $d): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Écrit roots.local.php (écriture atomique). $map : id => chemin ; chemin vide = supprimer l'entrée.
function save_local_roots(array $map): bool {
    $out = [];
    foreach ($map as $id => $p) {
        if (is_string($p) && $p !== '') {
            $out[(int)$id] = $p;
        }
    }
    ksort($out);
    $code = "<?php\n// " . t('diag.roots_comment') . "\nreturn " . var_export($out, true) . ";\n";
    $file = local_roots_file();
    $tmp = $file . '.tmp' . getmypid();
    if (@file_put_contents($tmp, $code, LOCK_EX) === false) {
        return false;
    }
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

// ---------- Services appelés par le formulaire (JSON) ----------

if (extension_loaded('pdo_sqlite') && is_file((string)cfg('db_path'))) {
    // Liste des sous-dossiers d'un dossier (navigateur de dossiers)
    if (isset($_GET['browse'])) {
        $p = norm_path((string)$_GET['browse']);
        $real = false;
        for ($g = 0; $g < 40 && $p !== '' && $p !== '.'; $g++) {   // on remonte jusqu'au premier dossier existant
            $real = @realpath($p);
            if ($real !== false && @is_dir($real)) break;
            $real = false;
            $np = dirname($p);
            if ($np === $p) break;
            $p = $np;
        }
        if ($real === false) {
            $real = @realpath(DIRECTORY_SEPARATOR) ?: '/';
        }
        $cur = norm_path($real) === '' ? '/' : norm_path($real);
        $dirs = [];
        $truncated = false;
        $entries = @scandir($real);
        if ($entries !== false) {
            natcasesort($entries);
            foreach ($entries as $e) {
                if ($e === '.' || $e === '..' || $e[0] === '.') continue;
                if (@is_dir($real . '/' . $e)) {
                    if (count($dirs) >= 500) { $truncated = true; break; }
                    $dirs[] = $e;
                }
            }
        }
        $parent = dirname($cur);
        json_out(['path' => $cur, 'parent' => ($parent === $cur ? null : $parent), 'dirs' => $dirs,
                  'readable' => $entries !== false, 'truncated' => $truncated]);
    }

    // Vérification d'un dossier pour une collection
    if (isset($_GET['check'])) {
        $row = root_row(db(), (int)($_GET['id'] ?? 0));
        if (!$row) json_out(['error' => t('diag.unknown_coll')]);
        json_out(sample_check(db(), (int)$row['id'], (string)($_GET['path'] ?? '')));
    }

    // Recherche automatique : dossiers portant le nom de la collection, classés selon les fichiers retrouvés
    if (isset($_GET['suggest'])) {
        $row = root_row(db(), (int)($_GET['id'] ?? 0));
        if (!$row) json_out(['error' => t('diag.unknown_coll')]);
        $targets = [];
        $ident = (string)$row['identifier'];
        if (($pos = strpos($ident, '?')) !== false) {
            parse_str(substr($ident, $pos + 1), $q);
            $mount = $q['mountpath'] ?? $q['path'] ?? '';
            if (is_string($mount) && $mount !== '') $targets[] = basename(norm_path($mount));
        }
        $targets[] = basename(trim((string)$row['specificPath'], '/\\'));
        $targets[] = (string)$row['label'];
        $targets = array_values(array_unique(array_filter(array_map('mb_strtolower', $targets), fn($t) => $t !== '' && $t !== '.')));

        $bases = ['/mnt', '/media', '/srv', '/home', '/data', '/storage', '/share', '/shares', '/volume1', '/opt', '/var/www', dirname(__DIR__)];
        $found = [];
        $visited = 0;
        $deadline = microtime(true) + 4.0;
        $queue = [];
        foreach ($bases as $b) {
            if (@is_dir($b)) $queue[] = [$b, 0];
        }
        while ($queue && $visited < 6000 && microtime(true) < $deadline) {
            [$dir, $depth] = array_shift($queue);
            $entries = @scandir($dir);
            if ($entries === false) continue;
            foreach ($entries as $e) {
                if ($e === '.' || $e === '..' || $e[0] === '.') continue;
                $full = $dir . '/' . $e;
                if (@is_link($full) || !@is_dir($full)) continue;
                $visited++;
                if (in_array(mb_strtolower($e), $targets, true)) $found[$full] = true;
                if ($depth < 3) $queue[] = [$full, $depth + 1];
            }
        }
        // chemins déjà connus (détection automatique, config.php, fichier local)
        foreach ([root_path((int)$row['id']), (cfg('roots') ?: [])[(int)$row['id']] ?? null] as $known) {
            if (is_string($known) && $known !== '' && @is_dir($known)) $found[norm_path($known)] = true;
        }
        $cands = [];
        foreach (array_keys($found) as $c) {
            $r = sample_check(db(), (int)$row['id'], $c);
            $cands[] = ['path' => $c, 'found' => $r['found'], 'sample' => $r['sample']];
        }
        usort($cands, fn($a, $b) => $b['found'] <=> $a['found']);
        json_out(['candidates' => array_slice($cands, 0, 8), 'scanned' => $visited, 'timedOut' => microtime(true) >= $deadline]);
    }

    // Enregistrement (POST + jeton)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['saveroots'])) {
        $flash = [];
        if (!hash_equals($_SESSION['dgtoken'], (string)($_POST['token'] ?? ''))) {
            $flash[] = ['ko', t('set.err_token')];
        } else {
            $map = local_roots();
            foreach ((array)($_POST['roots'] ?? []) as $id => $p) {
                $id = (int)$id;
                if (!root_row(db(), $id)) continue;
                $p = norm_path((string)$p);
                if ($p === '') {
                    unset($map[$id]);
                    continue;
                }
                $real = @realpath($p);
                if ($real === false || !@is_dir($real)) {
                    $flash[] = ['ko', t('diag.err_coll_dir', $id, $p)];
                    continue;
                }
                $map[$id] = norm_path($real);
            }
            if (save_local_roots($map)) {
                $flash[] = ['ok', t('diag.flash_saved')];
            } else {
                $flash[] = ['ko', t('diag.err_write')
                    . '\'roots\' => ' . preg_replace('/\s+/', ' ', var_export($map, true)) . ','];
            }
        }
        $_SESSION['dgflash'] = $flash;
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#roots');
        exit;
    }
}

function ok(bool $v): string { return $v ? '<b class="ok">✔ OK</b>' : '<b class="ko">✘ ' . h(t('diag.problem')) . '</b>'; }
$rows = [];   // [libellé, état html, détail html]
function row(string $label, bool $good, string $detail = ''): void {
    global $rows;
    $rows[] = [$label, ok($good), $detail];
}

// 1) PHP et extensions
row(t('diag.r_php'), version_compare(PHP_VERSION, '7.4', '>='), h(PHP_VERSION . ' (' . PHP_OS_FAMILY . ')'));
$pdoSqlite = extension_loaded('pdo_sqlite');
row(t('diag.r_pdo'), $pdoSqlite, $pdoSqlite ? '' : t('diag.h_pdo_html'));
$gd = extension_loaded('gd');
$gdInfo = $gd ? gd_info() : [];
row(t('diag.r_gd'), $gd, $gd
    ? t('diag.gd_info', !empty($gdInfo['JPEG Support']) ? t('diag.yes') : t('diag.NO'), !empty($gdInfo['PNG Support']) ? t('diag.yes') : t('diag.NO'),
        !empty($gdInfo['WebP Support']) ? t('diag.yes') : t('diag.no'), !empty($gdInfo['GIF Read Support']) ? t('diag.yes') : t('diag.no'))
    : t('diag.h_gd_html'));
row(t('diag.r_mb'), extension_loaded('mbstring'), extension_loaded('mbstring') ? '' : t('diag.h_mb_html'));
$exifOk = extension_loaded('exif');
$optional = '<b class="warn">' . h(t('diag.optional')) . '</b>';
$rows[] = [h(t('diag.r_exif')), $exifOk ? ok(true) : $optional, $exifOk ? '' : t('diag.h_exif_html')];
$tiffSup = tiff_support();
$rows[] = [h(t('diag.r_tiff')), $tiffSup ? ok(true) : $optional, $tiffSup ? h(implode(' ; ', $tiffSup)) : t('diag.h_tiff_html')];
$rows[] = [h(t('diag.r_app')), ok(true), h(app_info()['name'] . ' ' . app_version() . ' (' . app_info()['date'] . ')')];
$rows[] = ['memory_limit', '<b class="ok">' . h(t('diag.info')) . '</b>', h(ini_get('memory_limit') . t('diag.h_mem'))];
$rows[] = [h(t('diag.r_ini')), '<b class="ok">' . h(t('diag.info')) . '</b>', h((string)php_ini_loaded_file())];

// 2) Base de données
$dbPath = (string)cfg('db_path');
$dbExists = is_file($dbPath);
row(t('diag.r_db'), $dbExists,
    h($dbPath) . ($dbExists ? ' — ' . h(fmt_num(filesize($dbPath) / 1048576, 1) . ' ' . t('unit.mb')) : t('diag.h_db_missing_html')));

$pdo = null;
if ($pdoSqlite && $dbExists) {
    try {
        $pdo = db();
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        $need = ['Images', 'Albums', 'AlbumRoots'];
        $missing = array_diff($need, $tables);
        row(t('diag.r_tables'), !$missing, $missing
            ? t('diag.h_tables_missing_html', h(implode(', ', $missing)))
            : t('diag.h_tables_ok'));
        if (!$missing) {
            $n = (int)$pdo->query('SELECT COUNT(*) FROM Images WHERE status = 1 AND category = 1')->fetchColumn();
            row(t('diag.r_images'), $n > 0, h(t('diag.h_images', $n) . ($n ? '' : t('diag.h_images_empty'))));
        }
    } catch (Throwable $e) {
        row(t('diag.r_open'), false, h($e->getMessage()) . t('diag.h_locked_html'));
    }
}

// 3) Dossier de cache
$cache = ensure_cache_dir();
row(t('diag.r_cache'), is_dir($cache) && is_writable($cache), h($cache));

echo '<!doctype html><html lang="' . h(current_lang()) . '"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . h(t('diag.title')) . '</title>'
   . '<style>body{font:14px/1.5 system-ui,sans-serif;max-width:1000px;margin:20px auto;padding:0 14px;background:#14161a;color:#e8eaed}'
   . 'table{border-collapse:collapse;width:100%;margin:10px 0 24px}td,th{border:1px solid #2c313a;padding:6px 10px;text-align:left;vertical-align:top}'
   . 'th{background:#1d2026}.ok{color:#5fd38d}.ko{color:#ff6b6b}.warn{color:#f5c542}code{background:#262b33;padding:1px 5px;border-radius:4px}'
   . 'h2{margin-top:28px}small{color:#8b93a1}</style>';
echo '<p><a href="index.php" style="color:#5aa9ff">' . h(t('help.back')) . '</a></p>';
echo '<h1>' . h(t('diag.h1')) . '</h1>';
echo '<h2>' . h(t('diag.h_env')) . '</h2><table><tr><th>' . h(t('diag.th_check')) . '</th><th>' . h(t('diag.th_state')) . '</th><th>' . h(t('diag.th_detail')) . '</th></tr>';
foreach ($rows as [$l, $s, $d]) echo "<tr><td>$l</td><td>$s</td><td>$d</td></tr>";
echo '</table>';

if ($pdo) {
    // 4) Collections (AlbumRoots)
    echo '<h2>' . h(t('diag.h_coll')) . '</h2>';
    echo '<table><tr><th>id</th><th>' . h(t('diag.th_name')) . '</th><th>identifier</th><th>specificPath (base)</th><th>' . h(t('diag.th_used')) . '</th><th>' . h(t('diag.th_exists')) . '</th></tr>';
    $rootsOk = true;
    foreach ($pdo->query('SELECT id, label, identifier, specificPath FROM AlbumRoots ORDER BY id') as $r) {
        $used = root_path((int)$r['id']);
        $exists = $used !== null && is_dir($used);
        if (!$exists) $rootsOk = false;
        echo '<tr><td>' . (int)$r['id'] . '</td><td>' . h($r['label']) . '</td><td><small>' . h($r['identifier']) . '</small></td><td>'
           . h($r['specificPath']) . '</td><td>' . h((string)$used) . '</td><td>' . ok($exists) . '</td></tr>';
        if (!$exists) {
            echo '<tr><td colspan="6">' . t('diag.notfound_html', h((string)$used), h(basename((string)$used))) . '</td></tr>';
        }
    }
    echo '</table>';

    // Choix des dossiers racine
    $local = local_roots();
    $cfgRoots = cfg('roots') ?: [];
    echo '<style>#rootsform input.rootpath{width:100%;box-sizing:border-box;padding:6px 8px;background:#14161a;color:#e8eaed;border:1px solid #2c313a;border-radius:6px;font:inherit}'
       . '#rootsform button,#dirmodal button{background:#262b33;color:#e8eaed;border:1px solid #2c313a;border-radius:6px;padding:5px 12px;font:inherit;cursor:pointer;margin:6px 6px 0 0}'
       . '#rootsform button.primary,#dirmodal button.primary{background:#5aa9ff;color:#06121f;border:0}'
       . '#rootsform .cand{color:#5aa9ff;cursor:pointer;text-decoration:none}#rootsform .check{margin-top:6px;min-height:1.4em}'
       . '#prefixbox{background:#1d2026;border:1px solid #2c313a;border-radius:8px;padding:10px 12px;margin:10px 0}#prefixbox input{padding:5px 8px;background:#14161a;color:#e8eaed;border:1px solid #2c313a;border-radius:6px;font:inherit;width:60%}'
       . '#dirmodal{position:fixed;inset:0;background:rgba(0,0,0,.7);display:none;align-items:center;justify-content:center;z-index:20}#dirmodal.open{display:flex}'
       . '#dirmodal .box{background:#1d2026;border:1px solid #2c313a;border-radius:10px;padding:14px 16px;width:min(560px,92vw);max-height:80vh;display:flex;flex-direction:column}'
       . '#dirmodal h3{margin:0 0 8px;word-break:break-all;font-size:15px}#dirmodal .dirs{overflow:auto;flex:1;border:1px solid #2c313a;border-radius:6px;margin-bottom:8px;min-height:120px}'
       . '#dirmodal .dirs a{display:block;padding:5px 10px;color:#e8eaed;cursor:pointer;text-decoration:none}#dirmodal .dirs a:hover{background:#262b33}</style>';
    echo '<h2 id="roots">' . h(t('diag.h_roots')) . '</h2>';
    foreach (($_SESSION['dgflash'] ?? []) as [$kind, $msg]) {
        echo '<p class="' . ($kind === 'ok' ? 'ok' : 'ko') . '">' . h($msg) . '</p>';
    }
    unset($_SESSION['dgflash']);
    echo '<p>' . t('diag.roots_intro_html') . '</p>';
    echo '<form method="post" id="rootsform"><input type="hidden" name="saveroots" value="1">'
       . '<input type="hidden" name="token" value="' . h($_SESSION['dgtoken']) . '"><div id="prefixbox" hidden></div>'
       . '<table><tr><th style="width:28%">' . h(t('diag.th_coll')) . '</th><th>' . h(t('diag.th_folder')) . '</th></tr>';
    foreach ($pdo->query('SELECT id, label, identifier FROM AlbumRoots ORDER BY id')->fetchAll() as $r) {
        $rid = (int)$r['id'];
        echo '<tr data-id="' . $rid . '"><td><b>' . h($r['label']) . '</b><br><small>id ' . $rid . '<br>' . h($r['identifier']) . '</small></td><td>'
           . '<input type="text" class="rootpath" name="roots[' . $rid . ']" value="' . h((string)($local[$rid] ?? ($cfgRoots[$rid] ?? ''))) . '" '
           . 'placeholder="' . h((string)detect_root_path($rid)) . '" data-detected="' . h((string)detect_root_path($rid)) . '" spellcheck="false" autocomplete="off">'
           . '<button type="button" class="browse">' . h(t('diag.browse')) . '</button><button type="button" class="auto">' . h(t('diag.auto')) . '</button>'
           . '<div class="check"></div><div class="sugg"></div></td></tr>';
    }
    echo '</table><p><button type="submit" class="primary">' . h(t('set.save')) . '</button> '
       . '<small>' . t('diag.save_hint_html') . '</small></p></form>';
    echo '<div id="dirmodal"></div>';
    $dgt = [];
    foreach (array_merge(lang_load(LANG_REF), lang_load(current_lang())) as $k => $v) {
        if (strncmp($k, 'diagjs.', 7) === 0) $dgt[substr($k, 7)] = $v;
    }
    echo '<script>const DGT = ' . json_encode($dgt, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
       . ';const tr = (k, ...a) => { let i = 0; return (DGT[k] || k).replace(/%[sd]/g, () => a[i++]); };</script>' . "\n";
    echo <<<'JS'
<script>
(() => {
  const form = document.getElementById('rootsform');
  if (!form) return;
  const rows = [...form.querySelectorAll('tr[data-id]')];
  const el = (tag, props, text) => { const e = document.createElement(tag); Object.assign(e, props || {}); if (text !== undefined) e.textContent = text; return e; };
  const input = r => r.querySelector('.rootpath');
  const effective = r => input(r).value.trim() || input(r).dataset.detected;
  const getJSON = url => fetch(url).then(r => r.json());

  async function check(r) {
    const out = r.querySelector('.check');
    const path = effective(r);
    out.replaceChildren();
    if (!path) { out.append(el('span', { className: 'warn' }, tr('no_dir'))); return; }
    try {
      const d = await getJSON('?check=1&id=' + r.dataset.id + '&path=' + encodeURIComponent(path));
      let cls, msg;
      if (!d.isDir) { cls = 'ko'; msg = tr('not_dir'); }
      else if (!d.readable) { cls = 'ko'; msg = tr('not_readable'); }
      else if (d.sample === 0) { cls = 'warn'; msg = tr('no_sample'); }
      else if (d.found === d.sample) { cls = 'ok'; msg = tr('all_found', d.found, d.sample); }
      else if (d.found === 0) { cls = 'ko'; msg = tr('none_found', d.sample); }
      else { cls = 'warn'; msg = tr('partial', d.found, d.sample); }
      out.append(el('span', { className: cls }, msg));
    } catch (e) { out.append(el('span', { className: 'ko' }, tr('check_fail'))); }
  }

  // Navigateur de dossiers
  const modal = document.getElementById('dirmodal');
  const closeModal = () => modal.classList.remove('open');
  async function browse(r, path) {
    let d;
    try { d = await getJSON('?browse=' + encodeURIComponent(path)); } catch (e) { return; }
    modal.replaceChildren();
    const box = el('div', { className: 'box' });
    box.append(el('h3', {}, d.path));
    if (!d.readable) box.append(el('p', { className: 'ko' }, tr('unreadable')));
    const list = el('div', { className: 'dirs' });
    const item = (label, fn) => { const a = el('a', {}, label); a.onclick = fn; return a; };
    if (d.parent) list.append(item(tr('parent'), () => browse(r, d.parent)));
    d.dirs.forEach(n => list.append(item('📁 ' + n, () => browse(r, (d.path === '/' ? '' : d.path) + '/' + n))));
    if (!d.dirs.length && d.readable) list.append(el('p', { style: 'padding:6px 10px;color:#8b93a1' }, tr('no_subdirs')));
    box.append(list);
    if (d.truncated) box.append(el('small', {}, tr('truncated')));
    const choose = el('button', { type: 'button', className: 'primary' }, tr('choose'));
    choose.onclick = () => { input(r).value = d.path; closeModal(); check(r); };
    const cancel = el('button', { type: 'button' }, tr('cancel'));
    cancel.onclick = closeModal;
    box.append(el('div', {}), choose, cancel);
    modal.append(box);
    modal.classList.add('open');
  }
  modal.addEventListener('click', e => { if (e.target === modal) closeModal(); });

  // Recherche automatique de dossiers portant le nom de la collection
  async function auto(r) {
    const box = r.querySelector('.sugg');
    box.replaceChildren(el('small', {}, tr('searching')));
    try {
      const d = await getJSON('?suggest=1&id=' + r.dataset.id);
      box.replaceChildren();
      if (!d.candidates.length) {
        box.append(el('small', {}, tr('no_cand')));
        return;
      }
      d.candidates.forEach(c => {
        const a = el('a', { href: '#', className: 'cand' }, tr('cand', c.path, c.found, c.sample));
        a.onclick = e => { e.preventDefault(); input(r).value = c.path; check(r); };
        box.append(a, el('br'));
      });
      if (d.timedOut) box.append(el('small', {}, tr('timeout')));
    } catch (e) { box.replaceChildren(el('small', { className: 'ko' }, tr('search_fail'))); }
  }

  // Remplacement d'un préfixe commun (ex. H:/Drive partagés/Database  →  /mnt/photos)
  const det = rows.map(r => input(r).dataset.detected).filter(Boolean);
  if (det.length) {
    const segs = det.map(p => p.split('/'));
    let common = segs[0];
    segs.forEach(s => { let i = 0; while (i < common.length && i < s.length && common[i] === s[i]) i++; common = common.slice(0, i); });
    if (det.length === 1) common = common.slice(0, -1);
    const prefix = common.join('/');
    if (prefix.length > 1) {
      const box = document.getElementById('prefixbox');
      box.hidden = false;
      box.append(el('div', {}, tr('prefix', prefix)));
      const np = el('input', { type: 'text', placeholder: '/mnt/photos', spellcheck: false });
      const go = el('button', { type: 'button' }, tr('apply_all'));
      go.onclick = () => {
        const base = np.value.trim().replace(/\/+$/, '');
        if (!base) return;
        rows.forEach(r => {
          const d0 = input(r).dataset.detected;
          if (d0 && d0.startsWith(prefix)) { input(r).value = base + d0.slice(prefix.length); check(r); }
        });
      };
      box.append(np, go);
    }
  }

  let timers = new Map();
  rows.forEach(r => {
    r.querySelector('.browse').onclick = () => browse(r, effective(r) || '/');
    r.querySelector('.auto').onclick = () => auto(r);
    input(r).addEventListener('input', () => { clearTimeout(timers.get(r)); timers.set(r, setTimeout(() => check(r), 400)); });
    check(r);
  });
})();
</script>
JS;
    echo "\n";

    // 5) Échantillon d'images
    echo '<h2>' . h(t('diag.h_sample')) . '</h2>';
    echo '<table><tr><th>id</th><th>' . h(t('diag.th_file')) . '</th><th>' . h(t('diag.th_found')) . '</th><th>' . h(t('diag.th_thumb')) . '</th></tr>';
    $sample = $pdo->query(
        'SELECT i.id, i.name, a.relativePath, a.albumRoot FROM Images i JOIN Albums a ON a.id = i.album
         WHERE i.status = 1 AND i.category = 1 ORDER BY i.id LIMIT 5'
    )->fetchAll();
    foreach ($sample as $im) {
        $root = root_path((int)$im['albumRoot']);
        $full = $root === null ? t('diag.unknown_root') : $root . rtrim($im['relativePath'], '/') . '/' . $im['name'];
        $found = $root !== null && is_file($full);
        $thumb = '—';
        if ($found && $gd) {
            $info = @getimagesize($full);
            if ($info === false) {
                $thumb = '<b class="warn">' . h(t('diag.thumb_unreadable')) . '</b>';
            } else {
                $need = (int)(($info[0] * $info[1] * 4 * 1.8) / 1048576);
                $limit = ini_get('memory_limit');
                $bytes = (int)$limit;
                $u = strtolower(substr(trim($limit), -1));
                if ($u === 'g') $bytes *= 1073741824; elseif ($u === 'm') $bytes *= 1048576; elseif ($u === 'k') $bytes *= 1024;
                $enough = $limit === '-1' || $bytes <= 0 || $bytes > $need * 1048576;
                $thumb = $enough ? '<b class="ok">✔ ' . $info[0] . '×' . $info[1] . ' px</b>'
                                 : '<b class="ko">✘ ' . h(t('diag.thumb_mem', $info[0], $info[1], $need, $limit)) . '</b>';
            }
        }
        echo '<tr><td>' . (int)$im['id'] . '</td><td>' . h($full) . '</td><td>' . ok($found) . '</td><td>' . $thumb . '</td></tr>';
    }
    if (!$sample) echo '<tr><td colspan="4">' . h(t('diag.no_images')) . '</td></tr>';
    echo '</table>';

    // Groupes d'images
    echo '<h2>' . h(t('diag.h_groups')) . '</h2>';
    if (cfg('groups') === false) {
        echo '<p>' . t('diag.groups_off_html') . '</p>';
    } elseif (!groups_enabled()) {
        echo '<p>' . t('diag.groups_notable_html') . '</p>';
    } else {
        try {
            $rel = $pdo->query('SELECT type, COUNT(*) AS n FROM ImageRelations GROUP BY type ORDER BY type')->fetchAll();
            $g = (int)$pdo->query('SELECT COUNT(*) FROM ImageRelations WHERE type = ' . DK_REL_GROUPED)->fetchColumn();
            $leaders = (int)$pdo->query('SELECT COUNT(DISTINCT object) FROM ImageRelations WHERE type = ' . DK_REL_GROUPED)->fetchColumn();
            echo '<table><tr><th>' . h(t('diag.th_check')) . '</th><th>' . h(t('diag.th_state')) . '</th><th>' . h(t('diag.th_detail')) . '</th></tr>';
            echo '<tr><td>' . h(t('diag.g_row', DK_REL_GROUPED)) . '</td><td>'
               . ($g ? ok(true) : '<b class="warn">' . h(t('diag.none')) . '</b>') . '</td><td>' . h(t('diag.g_detail', $g, $leaders)) . '</td></tr>';
            $others = [];
            foreach ($rel as $r) {
                $others[] = t('diag.rel_item', (int)$r['type'], (int)$r['n']);
            }
            echo '<tr><td>' . t('diag.rel_content_html') . '</td><td><b class="ok">' . h(t('diag.info')) . '</b></td><td>'
               . h($others ? implode(' · ', $others) : t('diag.empty')) . t('diag.rel_note_html') . '</td></tr>';
            echo '</table>';
        } catch (Throwable $e) {
            echo '<p>' . t('diag.unreadable_html', 'ImageRelations', h($e->getMessage())) . '</p>';
        }
    }

    // Visages
    echo '<h2>' . h(t('diag.h_faces')) . '</h2>';
    if (cfg('faces') === false) {
        echo '<p>' . t('diag.faces_off_html') . '</p>';
    } else {
        try {
            $props = $pdo->query('SELECT property, COUNT(*) AS n, COUNT(DISTINCT imageid) AS imgs
                                  FROM ImageTagProperties GROUP BY property ORDER BY n DESC')->fetchAll();
            $byProp = array_column($props, null, 'property');
            $conf = (int)($byProp['tagRegion']['n'] ?? 0);
            $auto = (int)($byProp['autodetectedFace']['n'] ?? 0);
            echo '<table><tr><th>' . h(t('diag.th_type')) . '</th><th>' . h(t('diag.th_state')) . '</th><th>' . h(t('diag.th_detail')) . '</th></tr>';
            echo '<tr><td>' . t('diag.f_conf_html') . '</td><td>' . ($conf ? ok(true) : '<b class="warn">' . h(t('diag.none_m')) . '</b>') . '</td><td>'
               . h(t('diag.f_detail', $conf, (int)($byProp['tagRegion']['imgs'] ?? 0))) . '</td></tr>';
            echo '<tr><td>' . t('diag.f_auto_html') . '</td><td><b class="ok">' . h(t('diag.info')) . '</b></td><td>'
               . h(t('diag.f_detail', $auto, (int)($byProp['autodetectedFace']['imgs'] ?? 0))) . '</td></tr>';
            echo '</table>';
            if (!$conf && !$auto) {
                echo '<p>' . t('diag.f_none_html', h(implode(', ', array_column($props, 'property')) ?: t('diag.none'))) . '</p>';
            }
        } catch (Throwable $e) {
            echo '<p>' . t('diag.unreadable_html', 'ImageTagProperties', h($e->getMessage())) . '</p>';
        }
    }

    if ($sample && $rootsOk) {
        $first = $sample[0]['id'];
        echo '<h2>' . h(t('diag.h_preview')) . '</h2><p>' . h(t('diag.preview_p')) . '</p>'
           . '<img src="thumb.php?id=' . (int)$first . '" alt="' . h(t('diag.alt_thumb')) . '" style="max-width:260px;border:1px solid #2c313a">';
    }
}
echo '<p><small>' . t('diag.footer_html') . '</small></p>';
