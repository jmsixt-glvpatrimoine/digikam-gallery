<?php
// Page « Réglages » : modifie les paramètres de config.php (enregistrés dans settings.local.php)
require __DIR__ . '/lib.php';

if (!settings_accessible()) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    exit('<!doctype html><meta charset="utf-8"><body style="font-family:sans-serif;padding:20px">'
       . '<h3>' . h(t('set.forbidden_h')) . '</h3><p>' . t('set.forbidden_html') . '</p></body>');
}
require_auth();
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (empty($_SESSION['dgtoken'])) {
    $_SESSION['dgtoken'] = bin2hex(random_bytes(16));
}
$isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);

function norm_p(string $p): string {
    return str_replace('\\', '/', trim($p));
}

$errors = [];
$flash = $_SESSION['dgflash'] ?? null;
unset($_SESSION['dgflash']);
$manualBlock = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['dgtoken'], (string)($_POST['token'] ?? ''))) {
        $errors[] = t('set.err_token');
    } elseif (isset($_POST['reset'])) {
        $f = settings_local_file();
        if (is_file($f) && !@unlink($f)) {
            $errors[] = t('set.err_unlink', basename($f));
        } else {
            $_SESSION['dgflash'] = t('set.flash_reset');
            header('Location: settings.php');
            exit;
        }
    } else {
        $new = [];
        $new['title'] = trim((string)($_POST['title'] ?? ''));
        if ($new['title'] === '' || mb_strlen($new['title']) > 100) {
            $errors[] = t('set.err_title');
        }

        $new['db_path'] = norm_p((string)($_POST['db_path'] ?? ''));
        if (!is_file($new['db_path']) || !is_readable($new['db_path'])) {
            $errors[] = t('set.err_db', $new['db_path']);
        } else {
            try {
                $t = new PDO('sqlite:' . $new['db_path']);
                $t->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $t->query('SELECT 1 FROM AlbumRoots LIMIT 1');
            } catch (Throwable $e) {
                $errors[] = t('set.err_db_invalid');
            }
        }

        $new['cache_dir'] = rtrim(norm_p((string)($_POST['cache_dir'] ?? '')), '/');
        if ($new['cache_dir'] === '') {
            $errors[] = t('set.err_cache_req');
        } else {
            if (!is_dir($new['cache_dir'])) { @mkdir($new['cache_dir'], 0775, true); }
            if (!is_dir($new['cache_dir']) || !is_writable($new['cache_dir'])) {
                $errors[] = t('set.err_cache', $new['cache_dir']);
            }
        }

        $ts = filter_var($_POST['thumb_size'] ?? '', FILTER_VALIDATE_INT);
        if ($ts === false || $ts < 80 || $ts > 1200) { $errors[] = t('set.err_thumb'); }
        $new['thumb_size'] = (int)$ts;
        $pp = filter_var($_POST['per_page'] ?? '', FILTER_VALIDATE_INT);
        if ($pp === false || $pp < 10 || $pp > 500) { $errors[] = t('set.err_perpage'); }
        $new['per_page'] = (int)$pp;
        $ss = filter_var($_POST['slideshow_seconds'] ?? '', FILTER_VALIDATE_INT);
        if ($ss === false || $ss < 1 || $ss > 60) { $errors[] = t('set.err_slide'); }
        $new['slideshow_seconds'] = (int)$ss;

        $lg = (string)($_POST['language'] ?? 'auto');
        if ($lg !== 'auto' && !lang_valid($lg)) { $errors[] = t('set.err_lang'); $lg = 'auto'; }
        $new['language'] = $lg;

        foreach (['groups', 'faces', 'faces_only_identified', 'faces_orientation', 'slideshow_fullscreen'] as $k) {
            $new[$k] = !empty($_POST[$k]);
        }

        // Mot de passe : vide = inchangé ; case cochée = supprimer
        $new['password'] = (string)cfg('password');
        if (!empty($_POST['password_remove'])) {
            if (!$isLocal) {
                $errors[] = t('set.err_pw_remove');
            } else {
                $new['password'] = '';
            }
        } elseif ((string)($_POST['password'] ?? '') !== '') {
            $pw = (string)$_POST['password'];
            if (strlen($pw) < 4) { $errors[] = t('set.err_pw_short'); }
            $new['password'] = $pw;
        }

        if (!$errors) {
            $code = "<?php\n// " . t('set.file_comment') . "\n"
                  . 'return ' . var_export($new, true) . ";\n";
            $f = settings_local_file();
            $tmp = $f . '.tmp';
            if (@file_put_contents($tmp, $code, LOCK_EX) === false || !@rename($tmp, $f)) {
                @unlink($tmp);
                $manualBlock = $new;
                $errors[] = t('set.err_write', basename($f));
            } else {
                @chmod($f, 0640);
                if (!empty($_POST['clear_cache'])) {
                    $n = 0;
                    foreach (glob($new['cache_dir'] . '/*.jpg') ?: [] as $c) { if (@unlink($c)) $n++; }
                    $_SESSION['dgflash'] = t('set.flash_saved_cache', $n);
                } else {
                    $_SESSION['dgflash'] = t('set.flash_saved');
                }
                header('Location: settings.php');
                exit;
            }
        }
    }
}

// Valeurs affichées : celles envoyées (si erreur), sinon les valeurs actives
$v = function (string $k) use ($errors) {
    if ($errors && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$k]) && !is_array($_POST[$k])) {
        return (string)$_POST[$k];
    }
    return (string)cfg($k);
};
$chk = function (string $k) use ($errors): bool {
    if ($errors && $_SERVER['REQUEST_METHOD'] === 'POST') { return !empty($_POST[$k]); }
    return cfg($k) !== false;
};
$hasLocal = is_file(settings_local_file());
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="<?= h(current_lang()) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h(t('set.title')) ?> — <?= h(cfg('title')) ?></title>
<style>
body{font:15px/1.55 system-ui,sans-serif;max-width:820px;margin:20px auto;padding:0 14px 60px;background:#14161a;color:#e8eaed}
a{color:#5aa9ff}h1{font-size:1.5rem}h2{font-size:1.1rem;margin:28px 0 8px;border-bottom:1px solid #2c313a;padding-bottom:4px}
label.f{display:block;margin:14px 0 2px;font-weight:600}small,.hint{color:#8b93a1;font-size:13px}
input[type=text],input[type=password],input[type=number],select{width:100%;padding:8px;border-radius:6px;border:1px solid #2c313a;background:#1d2026;color:inherit;font:inherit}
input[type=number]{width:140px}.chk{display:flex;gap:8px;align-items:flex-start;margin:10px 0}.chk input{margin-top:4px}
button{padding:9px 16px;border-radius:6px;border:0;background:#5aa9ff;color:#06121f;font:inherit;font-weight:600;cursor:pointer}
button.sec{background:#2c313a;color:#e8eaed}.box{padding:10px 14px;border-radius:8px;margin:12px 0}
.ok{background:#173a28;border:1px solid #2c7a4f}.err{background:#3b1c1c;border:1px solid #8a3a3a}
pre{background:#1d2026;padding:10px;border-radius:6px;overflow:auto}code{background:#262b33;padding:1px 5px;border-radius:4px}
.row{display:flex;gap:10px;flex-wrap:wrap;margin-top:22px}
</style></head><body>
<p><a href="index.php"><?= h(t('help.back')) ?></a> · <a href="diagnostic.php"><?= h(t('set.nav_diag')) ?></a> · <a href="diagnostic.php#roots"><?= h(t('set.nav_roots')) ?></a> · <a href="traductions.php"><?= h(t('set.nav_trans')) ?></a></p>
<h1><?= h(t('set.h1')) ?></h1>
<p class="hint"><?= t('set.intro_html') ?></p>

<?php if ($flash): ?><div class="box ok">✔ <?= h($flash) ?></div><?php endif; ?>
<?php foreach ($errors as $e): ?><div class="box err">✘ <?= h($e) ?></div><?php endforeach; ?>
<?php if ($manualBlock): ?><pre><?= h(var_export($manualBlock, true)) ?></pre><?php endif; ?>

<form method="post" autocomplete="off">
<input type="hidden" name="token" value="<?= h($_SESSION['dgtoken']) ?>">

<h2><?= h(t('set.h_general')) ?></h2>
<label class="f" for="title"><?= h(t('set.title_label')) ?></label>
<input type="text" id="title" name="title" maxlength="100" value="<?= h($v('title')) ?>">
<label class="f" for="language"><?= h(t('set.lang_label')) ?></label>
<select id="language" name="language">
<?php $curLang = $v('language') ?: 'auto'; ?>
<option value="auto"<?= $curLang === 'auto' ? ' selected' : '' ?>><?= h(t('set.lang_auto')) ?></option>
<?php foreach (available_langs() as $code => $name): ?><option value="<?= h($code) ?>"<?= $curLang === $code ? ' selected' : '' ?>><?= h($name) ?></option><?php endforeach; ?>
</select>
<span class="hint"><?= h(t('set.lang_hint')) ?></span>

<h2><?= h(t('set.h_files')) ?></h2>
<label class="f" for="db_path"><?= t('set.db_label_html') ?></label>
<input type="text" id="db_path" name="db_path" value="<?= h($v('db_path')) ?>">
<span class="hint"><?= t('set.db_hint_html') ?></span>
<label class="f" for="cache_dir"><?= h(t('set.cache_label')) ?></label>
<input type="text" id="cache_dir" name="cache_dir" value="<?= h($v('cache_dir')) ?>">
<span class="hint"><?= h(t('set.cache_hint')) ?></span>

<h2><?= h(t('set.h_display')) ?></h2>
<label class="f" for="thumb_size"><?= h(t('set.thumb_label')) ?></label>
<input type="number" id="thumb_size" name="thumb_size" min="80" max="1200" value="<?= h($v('thumb_size')) ?>">
<span class="hint"><?= h(t('set.thumb_hint')) ?></span>
<label class="f" for="per_page"><?= h(t('set.perpage_label')) ?></label>
<input type="number" id="per_page" name="per_page" min="10" max="500" value="<?= h($v('per_page')) ?>">

<label class="f" for="slideshow_seconds"><?= h(t('set.slide_label')) ?></label>
<input type="number" id="slideshow_seconds" name="slideshow_seconds" min="1" max="60" value="<?= h((string)(cfg('slideshow_seconds') ?: 5)) ?>">
<span class="hint"><?= h(t('set.slide_hint')) ?></span>

<label class="chk"><input type="checkbox" name="slideshow_fullscreen" value="1" <?= !empty($_POST) && $errors ? (!empty($_POST['slideshow_fullscreen']) ? 'checked' : '') : (cfg('slideshow_fullscreen') ? 'checked' : '') ?>><span><?= h(t('set.slide_fs')) ?> <small><br><?= h(t('set.slide_fs_hint')) ?></small></span></label>

<h2><?= h(t('set.h_gf')) ?></h2>
<?php foreach ([['groups','set.groups'],['faces','set.faces'],['faces_only_identified','set.faces_ident'],['faces_orientation','set.faces_orient']] as [$k, $tk]): ?>
<label class="chk"><input type="checkbox" name="<?= $k ?>" value="1" <?= $chk($k) ? 'checked' : '' ?>><span><?= h(t($tk)) ?> <small><br><?= h(t($tk . '_hint')) ?></small></span></label>
<?php endforeach; ?>

<h2><?= h(t('set.h_access')) ?></h2>
<label class="f" for="password"><?= h((string)cfg('password') !== '' ? t('set.pw_label_set') : t('set.pw_label_none')) ?></label>
<input type="password" id="password" name="password" placeholder="<?= h(t('set.pw_placeholder')) ?>" autocomplete="new-password">
<span class="hint"><?= t('set.pw_hint_html') ?></span>
<?php if ((string)cfg('password') !== ''): ?>
<label class="chk"><input type="checkbox" name="password_remove" value="1" <?= $isLocal ? '' : 'disabled' ?>><span><?= h(t('set.pw_remove')) ?> <small><br><?= h($isLocal ? t('set.pw_remove_ok') : t('set.pw_remove_ko')) ?></small></span></label>
<?php endif; ?>

<h2><?= h(t('set.h_maint')) ?></h2>
<label class="chk"><input type="checkbox" name="clear_cache" value="1"><span><?= h(t('set.clear_cache')) ?> <small><br><?= h(t('set.clear_cache_hint')) ?></small></span></label>

<div class="row">
<button type="submit"><?= h(t('set.save')) ?></button>
<?php if ($hasLocal): ?><button class="sec" type="submit" name="reset" value="1" formnovalidate onclick="return confirm(<?= h(json_encode(t('set.reset_confirm'))) ?>)"><?= h(t('set.reset')) ?></button><?php endif; ?>
</div>
</form>
<p class="hint" style="margin-top:30px"><?= h(t('help.footer', app_info()['name'], app_version())) ?></p>
</body></html>
