<?php
// Page « Traductions » : gestion des langues de l'interface (ajout, édition, import/export CSV, contrôle)
require __DIR__ . '/lib.php';
require __DIR__ . '/tools/i18n_lib.php';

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

$errors = [];
$flash = $_SESSION['dgflash'] ?? null;
unset($_SESSION['dgflash']);
$canWrite = i18n_writable();
$edit = isset($_GET['edit']) && i18n_exists((string)$_GET['edit']) ? (string)$_GET['edit'] : null;
$self = basename(__FILE__);

function redirect_self(?string $edit = null): never {
    header('Location: ' . basename(__FILE__) . ($edit ? '?edit=' . rawurlencode($edit) : ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['action'] ?? '');
    $code = (string)($_POST['code'] ?? '');
    try {
        if (!hash_equals($_SESSION['dgtoken'], (string)($_POST['token'] ?? ''))) {
            throw new RuntimeException(t('trad.err_token'));
        }
        if ($act === 'export') {                                   // téléchargement CSV (lecture seule)
            if (!i18n_exists($code)) { throw new RuntimeException('?'); }
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="traduction-' . $code . '.csv"');
            $fh = fopen('php://output', 'w');
            i18n_export_csv($code, $fh);
            fclose($fh);
            exit;
        }
        if (!$canWrite) { throw new RuntimeException(t('trad.err_readonly')); }
        if ($act === 'new') {
            $code = trim($code);
            i18n_new($code, (string)($_POST['name'] ?? ''));
            $_SESSION['dgflash'] = t('trad.flash_created', trim((string)$_POST['name']));
            redirect_self($code);
        } elseif ($act === 'sync' && i18n_exists($code) && $code !== I18N_REF) {
            [$a, $d] = i18n_sync($code);
            $_SESSION['dgflash'] = t('trad.flash_sync', $code, $a, $d);
            redirect_self();
        } elseif ($act === 'import' && i18n_exists($code) && $code !== I18N_REF) {
            $f = $_FILES['csv'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) { throw new RuntimeException(t('trad.err_nofile')); }
            [$n, $skip, $bad] = i18n_import_csv($code, $f['tmp_name']);
            $_SESSION['dgflash'] = t('trad.flash_import', $code, $n, $skip)
                . ($bad ? ' — ' . t('trad.err_placeholders', implode(', ', $bad)) : '');
            redirect_self();
        } elseif ($act === 'save' && i18n_exists($code) && $code !== I18N_REF) {
            [$n, $bad] = i18n_save_entries($code, (array)($_POST['t'] ?? []), (string)($_POST['name'] ?? ''));
            $_SESSION['dgflash'] = t('trad.flash_saved', $n);
            if ($bad) { $_SESSION['dgflash'] .= ' — ' . t('trad.err_placeholders', implode(', ', $bad)); }
            redirect_self($code);
        }
    } catch (RuntimeException $e) {
        $errors[] = $e->getMessage();
        if ($act === 'save' && i18n_exists($code)) { $edit = $code; }
    }
}

$ref = i18n_load(I18N_REF);
$langs = [];
foreach (i18n_codes() as $c) { $langs[$c] = i18n_coverage($c); }
$check = i18n_check();
?><!doctype html>
<html lang="<?= h(current_lang()) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h(t('trad.title')) ?> — <?= h(cfg('title')) ?></title>
<style>
body{font:15px/1.55 system-ui,sans-serif;max-width:1100px;margin:20px auto;padding:0 14px 90px;background:#14161a;color:#e8eaed}
a{color:#5aa9ff}h1{font-size:1.5rem}h2{font-size:1.1rem;margin:28px 0 8px;border-bottom:1px solid #2c313a;padding-bottom:4px}
small,.hint{color:#8b93a1;font-size:13px}
input[type=text],select,textarea,input[type=search]{padding:8px;border-radius:6px;border:1px solid #2c313a;background:#1d2026;color:inherit;font:inherit}
button,.btn{display:inline-block;padding:7px 13px;border-radius:6px;border:0;background:#5aa9ff;color:#06121f;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}
button.sec,.btn.sec{background:#2c313a;color:#e8eaed}button:disabled{opacity:.45;cursor:not-allowed}
.box{padding:10px 14px;border-radius:8px;margin:12px 0}.ok{background:#173a28;border:1px solid #2c7a4f}.err{background:#3b1c1c;border:1px solid #8a3a3a}.warn{background:#3a3217;border:1px solid #8a7a2c}
code{background:#262b33;padding:1px 5px;border-radius:4px}
table{border-collapse:collapse;width:100%}th,td{border-bottom:1px solid #2c313a;padding:7px 8px;text-align:left;vertical-align:top}th{color:#8b93a1;font-size:13px}
.bar{height:8px;background:#2c313a;border-radius:4px;overflow:hidden;min-width:120px}.bar i{display:block;height:100%;background:#3ecf8e}
.inline{display:inline}.inline button{padding:4px 10px;font-size:13px}.actions{display:flex;gap:6px;flex-wrap:wrap}
.form{display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end}.form label{display:block;font-weight:600;font-size:13px;margin-bottom:2px}
.k{font:12px ui-monospace,monospace;color:#8b93a1;word-break:break-all;width:17%}.fr{width:30%;white-space:pre-wrap}
textarea{width:100%;min-height:38px;resize:vertical;box-sizing:border-box}
.st{font-size:11px;padding:1px 7px;border-radius:9px;white-space:nowrap}.st-ok{background:#173a28}.st-todo,.st-same{background:#3a3217}.st-missing{background:#3b1c1c}
tr.chg textarea{border-color:#5aa9ff}
.bottom{position:fixed;left:0;right:0;bottom:0;background:#1d2026;border-top:1px solid #2c313a;padding:10px 14px;display:flex;gap:12px;align-items:center;justify-content:center}
details summary{cursor:pointer}pre{background:#1d2026;padding:10px;border-radius:6px;overflow:auto;font-size:13px}
</style></head><body>
<p><a href="index.php"><?= h(t('help.back')) ?></a> · <a href="settings.php"><?= h(t('set.title')) ?></a><?php if ($edit): ?> · <a href="<?= h($self) ?>"><?= h(t('trad.back_list')) ?></a><?php endif; ?></p>
<h1><?= h(t('trad.h1')) ?></h1>
<?php if ($flash): ?><div class="box ok">✔ <?= h($flash) ?></div><?php endif; ?>
<?php foreach ($errors as $e): ?><div class="box err">✘ <?= h($e) ?></div><?php endforeach; ?>
<?php if (!$canWrite): ?><div class="box warn">⚠ <?= t('trad.readonly_html') ?></div><?php endif; ?>

<?php if ($edit): ?>
<?php
    $d = i18n_load($edit);
    $st = i18n_status($edit);
    $todo = i18n_todo_keys($edit);
    $ro = $edit === I18N_REF || !$canWrite;
    $cov = $langs[$edit];
?>
<h2><?= h(t('trad.edit_h', $cov['name'] . ' (' . $edit . ')')) ?></h2>
<?php if ($edit === I18N_REF): ?><div class="box warn"><?= t('trad.fr_ro') ?></div><?php endif; ?>
<form method="post" id="tform">
<input type="hidden" name="token" value="<?= h($_SESSION['dgtoken']) ?>">
<input type="hidden" name="action" value="save"><input type="hidden" name="code" value="<?= h($edit) ?>">
<div class="form">
  <div><label for="lname"><?= h(t('trad.lang_name')) ?></label><input type="text" id="lname" name="name" value="<?= h((string)($d['_name'] ?? $edit)) ?>" <?= $ro ? 'disabled' : '' ?>></div>
  <div><label for="flt"><?= h(t('trad.filter')) ?></label>
    <select id="flt"><option value="all"><?= h(t('trad.f_all')) ?></option><option value="todo" selected><?= h(t('trad.f_todo')) ?></option><option value="ok"><?= h(t('trad.f_ok')) ?></option></select></div>
  <div><label for="q">&nbsp;</label><input type="search" id="q" placeholder="<?= h(t('trad.search')) ?>"></div>
  <div><small id="shown"></small></div>
</div>
<table style="margin-top:12px">
<tr><th><?= h(t('trad.th_key')) ?></th><th><?= h(t('trad.th_fr')) ?></th><th><?= h(t('trad.th_tr')) ?></th><th></th></tr>
<?php foreach ($ref as $k => $fr): if ($k === '_name') { continue; }
    $s = $st[$k]; $val = (string)($d[$k] ?? ''); ?>
<tr data-st="<?= h($s) ?>" data-s="<?= h(mb_strtolower($k . ' ' . $fr . ' ' . $val)) ?>">
  <td class="k"><?= h($k) ?><?php if (substr($k, -5) === '_html'): ?><br><small title="<?= h(t('trad.html_hint')) ?>">&lt;/&gt; HTML</small><?php endif; ?></td>
  <td class="fr"><?= h($fr) ?></td>
  <td><textarea name="t[<?= h($k) ?>]" rows="<?= max(1, min(8, (int)ceil(mb_strlen($fr) / 55))) ?>" data-orig="<?= h($val) ?>" data-fr="<?= h($fr) ?>" <?= $ro ? 'readonly' : '' ?>><?= h($val) ?></textarea>
    <?php if (!$ro): ?><button type="button" class="sec cp" style="padding:2px 8px;font-size:12px;margin-top:3px"><?= h(t('trad.copy_fr')) ?></button><?php endif; ?></td>
  <td><span class="st st-<?= h($s) ?>"><?= h(t('trad.st_' . $s)) ?></span></td>
</tr>
<?php endforeach; ?>
</table>
<?php if (!$ro): ?>
<div class="bottom"><span id="dirty" class="hint"></span><button type="submit" id="savebtn"><?= h(t('trad.save')) ?></button></div>
<?php endif; ?>
</form>
<script>
const LEAVE = <?= json_encode(t('trad.leave'), JSON_HEX_TAG | JSON_HEX_AMP) ?>, UNSAVED = <?= json_encode(t('trad.unsaved'), JSON_HEX_TAG | JSON_HEX_AMP) ?>, SHOWN = <?= json_encode(t('trad.shown'), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const rows = [...document.querySelectorAll('tr[data-st]')], flt = document.getElementById('flt'), q = document.getElementById('q');
let dirty = 0, submitting = false;
function apply() {
  const f = flt.value, s = q.value.trim().toLowerCase(); let n = 0;
  rows.forEach(r => {
    const st = r.dataset.st, okRow = st === 'ok';
    const show = (f === 'all' || (f === 'todo' && !okRow) || (f === 'ok' && okRow) || r.classList.contains('chg')) && (!s || r.dataset.s.includes(s));
    r.hidden = !show; if (show) n++;
  });
  document.getElementById('shown').textContent = SHOWN.replace('%d', n);
}
flt.onchange = q.oninput = apply; apply();
function fit(t) { t.style.height = 'auto'; t.style.height = Math.max(38, t.scrollHeight + 2) + 'px'; }
function mark(t) {
  const r = t.closest('tr'), was = r.classList.contains('chg'), now = t.value !== t.dataset.orig || !!t.dataset.force;
  r.classList.toggle('chg', now); dirty += (now ? 1 : 0) - (was ? 1 : 0);
  const d = document.getElementById('dirty'); if (d) d.textContent = dirty ? UNSAVED + ' (' + dirty + ')' : '';
}
document.querySelectorAll('textarea').forEach(t => { fit(t); t.addEventListener('input', () => { fit(t); mark(t); }); });
document.querySelectorAll('.cp').forEach(b => b.onclick = () => { const t = b.parentNode.querySelector('textarea'); t.value = t.dataset.fr; t.dataset.force = '1'; fit(t); mark(t); });
document.getElementById('tform').addEventListener('submit', () => {
  submitting = true;
  document.querySelectorAll('textarea').forEach(t => { if (t.value === t.dataset.orig && !t.dataset.force) t.disabled = true; });   // n'envoie que les textes modifiés
});
window.addEventListener('beforeunload', e => { if (dirty && !submitting) { e.preventDefault(); e.returnValue = LEAVE; } });
</script>

<?php else: ?>
<p class="hint"><?= t('trad.intro_html') ?></p>
<h2><?= h(t('trad.h_langs')) ?></h2>
<table>
<tr><th><?= h(t('trad.th_code')) ?></th><th><?= h(t('trad.th_name')) ?></th><th><?= h(t('trad.th_progress')) ?></th><th><?= h(t('trad.th_actions')) ?></th></tr>
<?php foreach ($langs as $c => $v): $isRef = $c === I18N_REF; ?>
<tr>
  <td><code><?= h($c) ?></code></td>
  <td><?= h($v['name']) ?><?php if ($isRef): ?> <small>(<?= h(t('trad.ref')) ?>)</small><?php endif; ?></td>
  <td><div class="bar" title="<?= (int)$v['pct'] ?>%"><i style="width:<?= (int)$v['pct'] ?>%"></i></div><small><?= h(t('trad.keys_done', $v['done'], $v['total'])) ?> · <?= (int)$v['pct'] ?>%</small></td>
  <td><div class="actions">
    <a class="btn" href="<?= h($self) ?>?edit=<?= h(rawurlencode($c)) ?>"><?= h($isRef || !$canWrite ? t('trad.view') : t('trad.edit')) ?></a>
    <?php foreach ([['export', 'trad.export', true], ['sync', 'trad.sync', !$isRef && $canWrite]] as [$a, $lbl, $on]): if (!$on) { continue; } ?>
    <form method="post" class="inline"><input type="hidden" name="token" value="<?= h($_SESSION['dgtoken']) ?>"><input type="hidden" name="action" value="<?= $a ?>"><input type="hidden" name="code" value="<?= h($c) ?>">
      <button type="submit" class="sec" <?= $a === 'sync' ? 'title="' . h(t('trad.sync_title')) . '"' : '' ?>><?= h(t($lbl)) ?></button></form>
    <?php endforeach; ?>
  </div></td>
</tr>
<?php endforeach; ?>
</table>

<?php if ($canWrite): ?>
<h2><?= h(t('trad.h_new')) ?></h2>
<form method="post" class="form">
  <input type="hidden" name="token" value="<?= h($_SESSION['dgtoken']) ?>"><input type="hidden" name="action" value="new">
  <div><label for="ncode"><?= h(t('trad.new_code')) ?></label><input type="text" id="ncode" name="code" maxlength="8" pattern="[a-z]{2,3}(-[A-Za-z]{2,4})?" required style="width:150px"></div>
  <div><label for="nname"><?= h(t('trad.new_name')) ?></label><input type="text" id="nname" name="name" maxlength="40" required style="width:240px"></div>
  <button type="submit"><?= h(t('trad.new_btn')) ?></button>
</form>
<p class="hint"><?= t('trad.new_hint') ?></p>

<?php if (count($langs) > 1): ?>
<h2><?= h(t('trad.h_import')) ?></h2>
<form method="post" enctype="multipart/form-data" class="form">
  <input type="hidden" name="token" value="<?= h($_SESSION['dgtoken']) ?>"><input type="hidden" name="action" value="import">
  <div><label for="icode"><?= h(t('trad.import_lang')) ?></label><select id="icode" name="code"><?php foreach ($langs as $c => $v) { if ($c !== I18N_REF) { echo '<option value="' . h($c) . '">' . h($v['name'] . ' (' . $c . ')') . '</option>'; } } ?></select></div>
  <div><label for="icsv"><?= h(t('trad.import_file')) ?></label><input type="file" id="icsv" name="csv" accept=".csv,text/csv" required></div>
  <button type="submit"><?= h(t('trad.import_btn')) ?></button>
</form>
<p class="hint"><?= h(t('trad.import_hint')) ?></p>
<?php endif; endif; ?>

<h2><?= h(t('trad.h_check')) ?></h2>
<?php $ne = count($check['errors']); $nw = count($check['warns']); ?>
<div class="box <?= $ne ? 'err' : 'ok' ?>"><?= $ne ? '✘' : '✔' ?> <?= h($ne || $nw ? t('trad.check_summary', $ne, $nw) : t('trad.check_ok')) ?></div>
<?php if ($ne || $nw): ?><details <?= $ne ? 'open' : '' ?>><summary><?= h(t('trad.check_summary', $ne, $nw)) ?></summary>
<pre><?= h(implode("\n", array_merge(array_map(fn($l) => '✘ ' . $l, $check['errors']), array_map(fn($l) => '⚠ ' . $l, $check['warns'])))) ?></pre></details><?php endif; ?>
<?php endif; ?>
</body></html>
