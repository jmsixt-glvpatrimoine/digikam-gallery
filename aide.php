<?php
// Aide utilisateur : mode d'emploi court de la galerie
require __DIR__ . '/lib.php';
require_auth();
header('Content-Type: text/html; charset=utf-8');
$faces = cfg('faces') !== false;
$groups = cfg('groups') !== false;
?>
<!doctype html>
<html lang="<?= h(current_lang()) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h(t('help.title')) ?> — <?= h(cfg('title')) ?></title>
<style>
:root{color-scheme:dark}
body{font:16px/1.65 system-ui,sans-serif;max-width:800px;margin:0 auto;padding:20px 16px 70px;background:#14161a;color:#e8eaed}
a{color:#5aa9ff}h1{color:#5aa9ff;font-size:1.7rem;margin:.4em 0 .2em}
h2{font-size:1.2rem;margin:1.8em 0 .4em;padding-bottom:4px;border-bottom:1px solid #2c313a}
.top{display:flex;gap:14px;flex-wrap:wrap;font-size:15px}
nav.toc{background:#1d2026;border:1px solid #2c313a;border-radius:8px;padding:10px 16px;margin:14px 0}
nav.toc a{display:inline-block;margin:2px 12px 2px 0}
kbd{background:#262b33;border:1px solid #3a414d;border-bottom-width:2px;border-radius:4px;padding:0 6px;font:.9em ui-monospace,Consolas,monospace}
table{border-collapse:collapse;width:100%;margin:.6em 0}th,td{border:1px solid #2c313a;padding:7px 10px;text-align:left;vertical-align:top}th{background:#1d2026}
.tip{background:#1d2026;border-left:4px solid #5aa9ff;padding:8px 14px;border-radius:0 8px 8px 0;margin:1em 0}
li{margin:.25em 0}
</style></head><body>
<div class="top"><a href="index.php"><?= h(t('help.back')) ?></a></div>
<h1><?= h(t('help.title')) ?></h1>
<p><?= t('help.intro_html') ?></p>
<nav class="toc"><a href="#parcourir"><?= h(t('help.toc_browse')) ?></a><a href="#chercher"><?= h(t('help.toc_search')) ?></a><a href="#viewer"><?= h(t('help.toc_viewer')) ?></a><a href="#clavier"><?= h(t('help.toc_keys')) ?></a><?php if ($faces): ?><a href="#visages"><?= h(t('help.toc_faces')) ?></a><?php endif; ?><?php if ($groups): ?><a href="#groupes"><?= h(t('help.toc_groups')) ?></a><?php endif; ?><a href="#astuces"><?= h(t('help.toc_tips')) ?></a></nav>

<h2 id="parcourir"><?= h(t('help.browse_h')) ?></h2>
<ul>
<li><?= t('help.browse1_html') ?></li>
<li><?= t('help.browse2_html') ?></li>
<li><?= t('help.browse3_html') ?></li>
<li><?= h(t('help.browse4')) ?></li>
</ul>

<h2 id="chercher"><?= h(t('help.search_h')) ?></h2>
<ul>
<li><?= t('help.search1_html') ?></li>
<li><?= t('help.search2_html') ?></li>
<li><?= t('help.search3_html') ?></li>
<li><?= t('help.search4_html') ?></li>
<li><?= h(t('help.search5')) ?></li>
</ul>

<h2 id="viewer"><?= h(t('help.viewer_h')) ?></h2>
<p><?= h(t('help.viewer_intro')) ?></p>
<table>
<tr><th>▶</th><td><?= t('help.btn_play_html') ?></td></tr>
<tr><th>⛶</th><td><?= t('help.btn_fs_html') ?></td></tr>
<tr><th>↶ ↷</th><td><?= h(t('help.btn_rot')) ?></td></tr>
<tr><th>⤓</th><td><?= h(t('help.btn_dl')) ?></td></tr>
<?php if ($faces): ?><tr><th>☺</th><td><?= h(t('help.btn_faces')) ?></td></tr><?php endif; ?>
<tr><th>ⓘ</th><td><?= h(t('help.btn_info')) ?></td></tr>
<tr><th>✕</th><td><?= h(t('help.btn_close')) ?></td></tr>
</table>

<h2 id="clavier"><?= h(t('help.keys_h')) ?></h2>
<table>
<tr><th><kbd>←</kbd> <kbd>→</kbd></th><td><?= h(t('help.key_nav')) ?></td></tr>
<tr><th><kbd><?= h(t('help.key_esc_name')) ?></kbd></th><td><?= h(t('help.key_close')) ?></td></tr>
<tr><th><kbd>s</kbd> / <kbd><?= h(t('help.key_space_name')) ?></kbd></th><td><?= h(t('help.key_play')) ?></td></tr>
<tr><th><kbd>p</kbd></th><td><?= h(t('help.key_fs')) ?></td></tr>
<tr><th><kbd>i</kbd></th><td><?= h(t('help.key_info')) ?></td></tr>
<?php if ($faces): ?><tr><th><kbd>f</kbd></th><td><?= h(t('help.key_faces')) ?></td></tr><?php endif; ?>
<tr><th><kbd>r</kbd> / <kbd><?= h(t('help.key_shift_name')) ?></kbd>+<kbd>R</kbd></th><td><?= h(t('help.key_rot')) ?></td></tr>
</table>

<?php if ($faces): ?>
<h2 id="visages"><?= h(t('help.faces_h')) ?></h2>
<p><?= h(t('help.faces_p')) ?></p>
<?php endif; ?>

<?php if ($groups): ?>
<h2 id="groupes"><?= h(t('help.groups_h')) ?></h2>
<p><?= t('help.groups_p_html') ?></p>
<?php endif; ?>

<h2 id="astuces"><?= h(t('help.tips_h')) ?></h2>
<div class="tip"><?= h(t('help.tip1')) ?></div>
<div class="tip"><?= t('help.tip2_html') ?></div>
<div class="tip"><?= h(t('help.tip3')) ?></div>
<p style="color:#8b93a1;font-size:13px;margin-top:30px"><?= h(t('help.footer', app_info()['name'], app_version())) ?></p>
</body></html>
