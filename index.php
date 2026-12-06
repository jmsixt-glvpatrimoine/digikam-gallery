<?php
require __DIR__ . '/lib.php';
require_auth();

$pdo = db();
$perPage = (int)cfg('per_page');

// --- Paramètres ---
$album  = isset($_GET['album']) && $_GET['album'] !== '' ? (int)$_GET['album'] : null;
// Étiquettes sélectionnées (plusieurs possibles : l'image doit les avoir toutes)
$tagsSel = array_values(array_unique(array_filter(array_map('intval', (array)($_GET['tag'] ?? [])))));
$q      = trim($_GET['q'] ?? '');
$rating = (int)($_GET['rating'] ?? 0);
$sort   = $_GET['sort'] ?? 'date_desc';
$page   = max(1, (int)($_GET['page'] ?? 1));

$sorts = [
    'date_desc' => 'COALESCE(ii.creationDate, i.modificationDate) DESC',
    'date_asc'  => 'COALESCE(ii.creationDate, i.modificationDate) ASC',
    'name_asc'  => 'i.name COLLATE NOCASE ASC',
    'rating'    => 'ii.rating DESC, i.name ASC',
];
$orderBy = $sorts[$sort] ?? $sorts['date_desc'];

// --- Groupes d'images ---
$groupsOn = groups_enabled();
$G = DK_REL_GROUPED;
$groupView = null;   // identifiant de l'image principale dont on affiche tout le groupe
if ($groupsOn && !empty($_GET['group'])) {
    $gid = (int)$_GET['group'];
    $st = $pdo->prepare("SELECT object FROM ImageRelations WHERE subject = ? AND type = $G");
    $st->bindValue(1, $gid, PDO::PARAM_INT);
    $st->execute();
    $groupView = (int)($st->fetchColumn() ?: $gid);   // si on donne un membre, on remonte à l'image principale
}

// --- Filtres ---
// Conditions de recherche sur une image (alias $i) et ses informations (alias $ii)
function search_filters(string $i, string $ii, ?int $album, array $tagsSel, string $q, int $rating): array {
    $where = [];
    $params = [];
    if ($album !== null) { $where[] = "$i.album = ?"; $params[] = $album; }
    foreach ($tagsSel as $tid) {
        // l'étiquette choisie et toutes ses sous-étiquettes
        $where[] = "$i.id IN (SELECT imageid FROM ImageTags WHERE tagid IN (
                       WITH RECURSIVE d(id) AS (SELECT ? UNION SELECT t.id FROM Tags t JOIN d ON t.pid = d.id)
                       SELECT id FROM d))";
        $params[] = $tid;
    }
    if ($q !== '') {
        // la recherche porte sur le nom de fichier, les étiquettes et la description
        $where[] = "($i.name LIKE ?
                     OR $i.id IN (SELECT it.imageid FROM ImageTags it JOIN Tags t ON t.id = it.tagid WHERE t.name LIKE ?)
                     OR $i.id IN (SELECT imageid FROM ImageComments WHERE comment LIKE ?))";
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like);
    }
    if ($rating > 0) { $where[] = "$ii.rating >= ?"; $params[] = $rating; }
    return [$where, $params];
}

$from = 'FROM Images i
         JOIN Albums a ON a.id = i.album
         LEFT JOIN ImageInformation ii ON ii.imageid = i.id';
$base = ['i.status = 1', 'i.category = 1'];

if ($groupView !== null) {
    // Vue d'un groupe : l'image principale et tous ses membres, sans autre filtre
    $whereSql = implode(' AND ', $base) . " AND (i.id = ? OR i.id IN (SELECT subject FROM ImageRelations WHERE object = ? AND type = $G))";
    $params = [$groupView, $groupView];
} else {
    [$f, $params] = search_filters('i', 'ii', $album, $tagsSel, $q, $rating);
    $whereSql = implode(' AND ', array_merge($base, $f));
    if ($groupsOn) {
        // Galerie : seules les images principales (ou non groupées) sont affichées. Une image principale
        // apparaît si elle-même OU l'un des membres de son groupe correspond à la recherche.
        [$mf, $mp] = search_filters('mi', 'mii', $album, $tagsSel, $q, $rating);
        $matchSql = 'SELECT mi.id FROM Images mi JOIN Albums ma ON ma.id = mi.album
                     LEFT JOIN ImageInformation mii ON mii.imageid = mi.id
                     WHERE ' . implode(' AND ', array_merge(['mi.status = 1', 'mi.category = 1'], $mf));
        $whereSql = implode(' AND ', $base)
            . " AND i.id NOT IN (SELECT subject FROM ImageRelations WHERE type = $G)"
            . " AND (i.id IN ($matchSql)"
            . "      OR i.id IN (SELECT object FROM ImageRelations WHERE type = $G AND subject IN ($matchSql)))";
        $params = array_merge($mp, $mp);
    }
}

$st = $pdo->prepare("SELECT COUNT(*) $from WHERE $whereSql");
$st->execute($params);
$total = (int)$st->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);

$st = $pdo->prepare(
    "SELECT i.id, i.name, a.relativePath, ii.rating, ii.creationDate
     $from WHERE $whereSql ORDER BY $orderBy LIMIT $perPage OFFSET " . (($page - 1) * $perPage)
);
$st->execute($params);
$images = $st->fetchAll();

// Taille des groupes pour les images affichées (image principale + membres visibles)
$groupSize = [];
$groupLeaderName = null;
if ($groupsOn && $images) {
    $ids = array_map(fn($im) => (int)$im['id'], $images);
    $in = implode(',', $ids);   // entiers uniquement
    foreach ($pdo->query(
        "SELECT r.object AS id, COUNT(*) + 1 AS n
         FROM ImageRelations r JOIN Images m ON m.id = r.subject AND m.status = 1 AND m.category = 1
         WHERE r.type = $G AND r.object IN ($in) GROUP BY r.object"
    ) as $g) {
        $groupSize[(int)$g['id']] = (int)$g['n'];
    }
}
if ($groupView !== null) {
    $st = $pdo->prepare('SELECT name FROM Images WHERE id = ?');
    $st->bindValue(1, $groupView, PDO::PARAM_INT);
    $st->execute();
    $groupLeaderName = (string)$st->fetchColumn();
}

// --- Albums (avec nombre d'images) et étiquettes ---
// Les images rangées dans un groupe comptent pour leur image principale (comme dans la galerie)
$displayId = $groupsOn
    ? "COALESCE((SELECT r.object FROM ImageRelations r WHERE r.subject = i.id AND r.type = $G LIMIT 1), i.id)"
    : 'i.id';
$albums = $pdo->query(
    "SELECT a.id, a.relativePath, COALESCE(r.label, '') AS rootLabel, COUNT(DISTINCT $displayId) AS n
     FROM Albums a
     LEFT JOIN AlbumRoots r ON r.id = a.albumRoot
     LEFT JOIN Images i ON i.album = a.id AND i.status = 1 AND i.category = 1
     GROUP BY a.id HAVING n > 0 ORDER BY rootLabel COLLATE NOCASE, a.relativePath COLLATE NOCASE"
)->fetchAll();
// Arbre complet des étiquettes (sans les étiquettes internes de digiKam)
$rawTags = [];
foreach ($pdo->query('SELECT id, pid, name FROM Tags') as $t) {
    $rawTags[(int)$t['id']] = ['pid' => (int)$t['pid'], 'name' => $t['name']];
}
// Nombre d'images distinctes par étiquette, sous-étiquettes comprises
// (même résultat que le filtre ; corbeille et vidéos exclues).
// "anc" associe chaque étiquette à elle-même et à tous ses ancêtres ; UNION évite toute boucle infinie.
$counts = [];
foreach ($pdo->query(
    'WITH RECURSIVE anc(tagid, ancestor) AS (
         SELECT id, id FROM Tags
         UNION
         SELECT anc.tagid, t.pid FROM anc JOIN Tags t ON t.id = anc.ancestor WHERE t.pid <> 0
     )
     SELECT anc.ancestor AS tagid, COUNT(DISTINCT ' . $displayId . ') AS n
     FROM anc
     JOIN ImageTags it ON it.tagid = anc.tagid
     JOIN Images i ON i.id = it.imageid AND i.status = 1 AND i.category = 1
     GROUP BY anc.ancestor'
) as $c) {
    $counts[(int)$c['tagid']] = (int)$c['n'];
}
$tags = [];
foreach ($rawTags as $tid => $t) {
    $names = [];
    $cur = $tid;
    for ($g = 0; $cur && isset($rawTags[$cur]) && $g < 20; $g++) {
        array_unshift($names, $rawTags[$cur]['name']);
        $cur = $rawTags[$cur]['pid'];
    }
    if (strpos($names[0], '_Digikam_Internal_Tags_') === 0) continue;
    $tags[] = ['id' => $tid, 'pid' => $t['pid'], 'name' => $t['name'], 'path' => implode(' / ', $names),
               'depth' => count($names) - 1, 'n' => $counts[$tid] ?? 0];
}
usort($tags, fn($a, $b) => strcasecmp($a['path'], $b['path']));
$hasKids = [];   // étiquettes ayant au moins une sous-étiquette affichée
foreach ($tags as $t) { $hasKids[$t['pid']] = true; }

// Bascule d'une étiquette dans la sélection
function tag_toggle_url(array $sel, int $id): string {
    $new = in_array($id, $sel, true) ? array_values(array_diff($sel, [$id])) : array_merge($sel, [$id]);
    return url(['tag' => $new, 'page' => 1]);
}

function url(array $override = []): string {
    $p = array_merge($_GET, $override);
    unset($p['lang']);
    $p = array_filter($p, fn($v) => $v !== '' && $v !== null && $v !== 0);
    return '?' . http_build_query($p);
}
?>
<!doctype html>
<html lang="<?= h(current_lang()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(cfg('title')) ?></title>
<style>
  :root { color-scheme: dark; --bg:#14161a; --panel:#1d2026; --line:#2c313a; --fg:#e8eaed; --muted:#8b93a1; --accent:#5aa9ff; }
  * { box-sizing: border-box; }
  body { margin:0; font:14px/1.4 system-ui,sans-serif; background:var(--bg); color:var(--fg); display:flex; min-height:100vh; }
  a { color:inherit; text-decoration:none; }
  aside { width:270px; flex:none; background:var(--panel); border-right:1px solid var(--line); height:100vh; position:sticky; top:0; overflow:auto; padding:14px; }
  aside h1 { font-size:16px; margin:0 0 12px; }
  .sectoggle { background:none; border:0; padding:0; color:inherit; font:inherit; text-transform:inherit; letter-spacing:inherit; cursor:pointer; }
  .sectoggle:hover { color:var(--fg); }
  aside h2 { font-size:11px; text-transform:uppercase; letter-spacing:.08em; color:var(--muted); margin:18px 0 6px; }
  .ttl { display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:16px; }
  .ttl h1 { margin:0; min-width:0; overflow-wrap:anywhere; color:var(--accent); }
  .menuwrap { position:relative; flex:none; }
  .menubtn { background:none; border:1px solid var(--border,#2c313a); color:inherit; border-radius:6px; padding:5px 7px; cursor:pointer; line-height:0; }
  .menubtn:hover, .menubtn[aria-expanded=true] { background:rgba(127,127,127,.2); }
  .menu { position:absolute; right:0; top:calc(100% + 6px); z-index:50; min-width:170px; background:var(--panel,#1d2026); border:1px solid var(--border,#2c313a); border-radius:8px; padding:4px; box-shadow:0 8px 24px rgba(0,0,0,.4); }
  .menu[hidden] { display:none; }
  .menu a, .menu button { display:block; width:100%; text-align:left; background:none; border:0; color:inherit; font:inherit; padding:8px 10px; border-radius:6px; cursor:pointer; text-decoration:none; }
  .menu a:hover, .menu button:hover { background:rgba(127,127,127,.2); }
  .menu .langs { border-top:1px solid var(--line); margin-top:4px; padding:8px 10px 4px; display:flex; flex-wrap:wrap; gap:4px 10px; align-items:center; }
  .menu .langs a { width:auto; padding:2px 4px; color:var(--muted); } .menu .langs a.on { color:var(--accent); font-weight:600; }
  dialog#about { border:1px solid var(--border,#2c313a); border-radius:12px; background:var(--panel,#1d2026); color:inherit; max-width:420px; width:90vw; padding:20px; }
  dialog#about::backdrop { background:rgba(0,0,0,.6); }
  dialog#about h2 { margin:0; font-size:1.2rem; } dialog#about .ver { margin:2px 0 12px; color:var(--muted,#8b93a1); }
  dialog#about table { width:100%; border-collapse:collapse; font-size:14px; } dialog#about th { text-align:left; font-weight:600; padding:4px 10px 4px 0; vertical-align:top; white-space:nowrap; } dialog#about td { padding:4px 0; overflow-wrap:anywhere; }
  .menu .vtag { float:right; color:var(--muted); font-size:12px; margin-top:2px; }
  dialog#about .hist { margin:12px 0; font-size:13px; } dialog#about .hist summary { cursor:pointer; font-weight:600; } dialog#about .hist ul { margin:6px 0 0; padding-left:18px; max-height:30vh; overflow:auto; } dialog#about .hist li { margin:4px 0; }
  dialog#about .hint { color:var(--muted,#8b93a1); font-size:13px; } dialog#about form { text-align:right; } dialog#about form button { padding:7px 16px; border-radius:6px; border:0; background:var(--accent,#5aa9ff); color:#06121f; font-weight:600; cursor:pointer; }
  aside a.item { display:flex; justify-content:space-between; gap:8px; padding:4px 8px; border-radius:6px; }
  aside a.item:hover { background:#262b33; }
  aside a.item.on { background:var(--accent); color:#06121f; }
  aside a.item span.n { color:var(--muted); font-size:12px; }
  aside a.item.on span.n { color:#06121f; }
  main { flex:1; min-width:0; padding:14px; }
  form.bar { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:14px; }
  form.bar input, form.bar select, form.bar button { background:var(--panel); color:var(--fg); border:1px solid var(--line); border-radius:6px; padding:7px 10px; font:inherit; }
  form.bar button { background:var(--accent); color:#06121f; border:0; cursor:pointer; }
  .count { color:var(--muted); margin:0 0 10px; }
  .grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(180px,1fr)); gap:10px; }
  .card { background:var(--panel); border-radius:8px; overflow:hidden; border:1px solid var(--line); cursor:pointer; }
  .card img { width:100%; aspect-ratio:1; object-fit:cover; display:block; background:#000; }
  .card { position:relative; }
  .gbadge { position:absolute; top:6px; right:6px; z-index:1; background:rgba(0,0,0,.72); color:#fff; font-size:12px; padding:2px 8px; border-radius:999px; border:1px solid rgba(255,255,255,.25); }
  a.gbadge:hover { background:var(--accent); color:#06121f; }
  .gbadge.main { background:var(--accent); color:#06121f; border-color:transparent; }
  .card .cap { padding:6px 8px; font-size:12px; color:var(--muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .stars { color:#f5c542; }
  .pager { display:flex; gap:6px; justify-content:center; margin:18px 0; flex-wrap:wrap; }
  .pager a, .pager span { padding:6px 12px; border:1px solid var(--line); border-radius:6px; background:var(--panel); }
  .pager span { background:var(--accent); color:#06121f; border-color:var(--accent); }
  #lb { position:fixed; inset:0; background:rgba(0,0,0,.93); display:none; align-items:center; justify-content:center; flex-direction:column; z-index:10; }
  #lb.open { display:flex; }
  #lb img { max-width:96vw; max-height:88vh; object-fit:contain; }
  #lb .meta { margin-top:10px; color:var(--muted); }
  #lb .descbar { margin-top:12px; max-width:min(900px, 92vw); max-height:5.6em; overflow:auto; padding:6px 14px; border-left:3px solid var(--accent); background:rgba(90,169,255,.10); color:#fff; font-size:16px; line-height:1.4; white-space:pre-wrap; border-radius:0 6px 6px 0; }
  #lb.hasdesc img { max-height:76vh; }
  #lb.info .descbar { max-width:min(900px, calc(96vw - 340px)); }
  #lb button { position:absolute; background:none; border:0; color:#fff; font-size:40px; cursor:pointer; padding:20px; }
  #lb .prev { left:0; top:45%; } #lb .next { right:0; top:45%; } #lb .close { right:0; top:0; }
  #lb img { transform-origin:center center; }
  #lb .rotl, #lb .rotr { top:0; font-size:28px; padding:26px 20px; opacity:.85; }
  #lb .rotl { left:0; } #lb .rotr { left:62px; }
  #lb .dlbtn { position:absolute; left:124px; top:0; font-size:28px; padding:26px 20px; line-height:1; color:#fff; text-decoration:none; opacity:.85; }
  #lb .dlbtn:hover { opacity:1; color:var(--accent); }
  #lb .playbtn { top:0; left:186px; font-size:26px; padding:26px 20px; opacity:.85; }
  #lb .fsbtn { top:0; left:248px; font-size:26px; padding:26px 20px; opacity:.85; }
  #lb .fsbtn:hover, #lb .fsbtn.on { opacity:1; color:var(--accent); }
  #lb .playbtn:hover, #lb .playbtn.on { opacity:1; color:var(--accent); }
  #lb .rotl:hover, #lb .rotr:hover { opacity:1; color:var(--accent); }
  #lb .infobtn { right:70px; top:0; font-size:28px; padding:26px 20px; }
  #lb .facebtn { right:128px; top:0; font-size:28px; padding:26px 20px; opacity:.7; }
  #lb .facebtn.on { opacity:1; color:var(--accent); }
  #facelayer { position:fixed; inset:0; pointer-events:none; z-index:1; display:none; }
  #lb.open #facelayer { display:block; }
  .fbox { position:absolute; border:2px solid var(--accent); border-radius:4px; box-shadow:0 0 0 1px rgba(0,0,0,.6); }
  .fbox.unknown, .fbox.unconfirmed { border-style:dashed; border-color:#f5c542; }
  .fbox.suggested { border-style:dashed; border-color:#9be28f; }
  .fbox span { position:absolute; left:-2px; top:100%; margin-top:3px; background:rgba(0,0,0,.78); color:#fff; font-size:12px; padding:1px 7px; border-radius:4px; white-space:nowrap; }
  .fbox.suggested span::after { content:" ?"; }
  #lb .panel .unk { color:var(--muted); font-size:12px; margin-top:4px; }
  #lb .panel { position:absolute; right:0; top:0; bottom:0; width:300px; background:var(--panel); border-left:1px solid var(--line); padding:70px 16px 16px; overflow:auto; display:none; }
  #lb.info .panel { display:block; }
  #lb.info img { max-width:calc(96vw - 300px); }
  #lb.info .next { right:300px; } #lb.info .close, #lb.info .infobtn, #lb.info .facebtn { z-index:2; }
  #lb .panel dl { margin:0; } #lb .panel dt { font-size:11px; text-transform:uppercase; letter-spacing:.08em; color:var(--muted); margin-top:12px; }
  #lb .panel dd { margin:2px 0 0; word-break:break-word; } #lb .panel a { color:var(--accent); }
  #lb .panel dd.desc { white-space:pre-wrap; }
  #lb .panel a.tagchip { display:inline-block; margin:2px 4px 2px 0; padding:2px 9px; border:1px solid var(--line); border-radius:999px; background:#262b33; color:var(--fg); font-size:12px; }
  #lb .panel a.tagchip:hover { background:var(--accent); color:#06121f; }
  #tagfilter { width:100%; margin:0 0 6px; padding:6px 8px; background:var(--bg); color:var(--fg); border:1px solid var(--line); border-radius:6px; font:inherit; }
  #taglist { max-height:45vh; overflow:auto; }
  .trow { display:flex; align-items:center; padding-left:calc(var(--d, 0) * 14px); }
  .trow a.item { flex:1; min-width:0; }
  .caret { flex:none; width:20px; height:22px; background:none; border:0; color:var(--muted); cursor:pointer; padding:0; font-size:12px; }
  .caret:hover { color:var(--fg); }
  .spacer { flex:none; width:20px; }
  .tagtools { display:flex; gap:12px; font-size:12px; margin:0 0 6px; }
  .tagtools button { background:none; border:0; color:var(--accent); cursor:pointer; padding:0; font:inherit; }
  .chips { display:flex; flex-wrap:wrap; gap:6px; align-items:center; margin-bottom:10px; }
  .chip { background:var(--accent); color:#06121f; border-radius:999px; padding:3px 11px; font-size:13px; }
  @media (max-width:760px){ #lb .panel{width:100%;top:auto;height:45%;padding-top:16px;border-left:0;border-top:1px solid var(--line)} #lb.info img{max-width:96vw;max-height:40vh} #lb.info .next{right:0} }
  @media (max-width:760px){ body{flex-direction:column} aside{width:100%;height:auto;position:static;max-height:40vh} }
</style>
</head>
<body>
<aside>
  <div class="ttl">
    <h1><?= h(cfg('title')) ?></h1>
    <div class="menuwrap">
      <button type="button" id="menubtn" class="menubtn" aria-haspopup="true" aria-expanded="false" aria-controls="menu" title="<?= h(t('menu.title')) ?>">
        <svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true"><path d="M3 5h14M3 10h14M3 15h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg>
      </button>
      <div id="menu" class="menu" role="menu" hidden>
        <?php if (settings_accessible()): ?><a role="menuitem" href="settings.php">⚙ <?= h(t('menu.settings')) ?></a><?php endif; ?>
        <a role="menuitem" href="aide.php">? <?= h(t('menu.help')) ?></a>
        <button type="button" role="menuitem" id="aboutbtn">ⓘ <?= h(t('menu.about')) ?> <small class="vtag">v<?= h(app_version()) ?></small></button>
        <?php $langs = available_langs(); if (count($langs) > 1): ?>
        <div class="langs" role="group" aria-label="<?= h(t('menu.language')) ?>">🌐
          <?php foreach ($langs as $code => $name): ?>
            <a role="menuitem" href="<?= h(lang_url($code)) ?>" hreflang="<?= h($code) ?>" lang="<?= h($code) ?>" class="<?= $code === current_lang() ? 'on' : '' ?>"><?= h($name) ?></a>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <dialog id="about">
    <h2><?= h(app_info()['name']) ?></h2>
    <p class="ver"><?= h(t('about.version', app_version())) ?></p>
    <table><?php foreach (app_about() as $k => $v): ?><tr><th><?= h($k) ?></th><td><?= h($v) ?></td></tr><?php endforeach; ?></table>
    <details class="hist"><summary><?= h(t('about.history')) ?></summary>
      <ul><?php foreach (app_info()['history'] as $ver => $date): ?><li><b><?= h((string)$ver) ?></b><?= $date !== '' ? ' <small>(' . h($date) . ')</small>' : '' ?> — <?= h(t('hist.' . $ver)) ?></li><?php endforeach; ?></ul>
    </details>
    <p class="hint"><?= h(t('about.readonly')) ?></p>
    <form method="dialog"><button><?= h(t('about.close')) ?></button></form>
  </dialog>
  <a class="item <?= $album === null && !$tagsSel ? 'on' : '' ?>" href="?"><?= h(t('nav.all')) ?> <span class="n"></span></a>
  <h2><button type="button" id="albumstoggle" class="sectoggle" aria-expanded="true" aria-controls="albumlist" title="<?= h(t('nav.albums_toggle')) ?>">▾ <?= h(t('nav.albums')) ?></button></h2>
  <div id="albumlist">
  <?php foreach ($albums as $a): ?>
    <?php $isRoot = trim($a['relativePath'], '/') === ''; ?>
    <a class="item <?= $album === (int)$a['id'] ? 'on' : '' ?>" href="<?= h(url(['album' => $a['id'], 'page' => 1])) ?>"
       title="<?= h(trim($a['rootLabel'] . ' ' . ($isRoot ? '' : '/ ' . ltrim($a['relativePath'], '/')))) ?>">
      <?= h($isRoot ? ($a['rootLabel'] !== '' ? $a['rootLabel'] : t('nav.root')) : ltrim($a['relativePath'], '/')) ?>
      <span class="n"><?= (int)$a['n'] ?></span>
    </a>
  <?php endforeach; ?>
  </div>
  <?php if ($tags): ?>
    <h2><?= h(t('nav.tags')) ?></h2>
    <input type="search" id="tagfilter" placeholder="<?= h(t('nav.tag_filter')) ?>" autocomplete="off">
    <div class="tagtools">
      <button type="button" id="tagsExpand"><?= h(t('nav.expand')) ?></button>
      <button type="button" id="tagsCollapse"><?= h(t('nav.collapse')) ?></button>
    </div>
    <div id="taglist">
    <?php foreach ($tags as $t):
        $isSel = in_array((int)$t['id'], $tagsSel, true); ?>
      <div class="trow" style="--d:<?= (int)$t['depth'] ?>"
           data-id="<?= (int)$t['id'] ?>" data-pid="<?= (int)$t['pid'] ?>"
           data-path="<?= h(mb_strtolower($t['path'])) ?>" data-sel="<?= $isSel ? '1' : '0' ?>">
        <?php if (!empty($hasKids[$t['id']])): ?>
          <button type="button" class="caret" aria-label="<?= h(t('nav.caret')) ?>">▸</button>
        <?php else: ?><span class="spacer"></span><?php endif; ?>
        <a class="item tag <?= $isSel ? 'on' : '' ?>"
           href="<?= h(tag_toggle_url($tagsSel, (int)$t['id'])) ?>" title="<?= h($t['path']) ?>">
          <?= h($t['name']) ?> <span class="n"><?= $t['n'] ? (int)$t['n'] : '' ?></span>
        </a>
      </div>
    <?php endforeach; ?>
    </div>
  <?php endif; ?>
</aside>

<main>
  <form class="bar" method="get">
    <?php if ($album !== null): ?><input type="hidden" name="album" value="<?= $album ?>"><?php endif; ?>
    <?php foreach ($tagsSel as $tid): ?><input type="hidden" name="tag[]" value="<?= $tid ?>"><?php endforeach; ?>
    <input type="search" name="q" value="<?= h($q) ?>" placeholder="<?= h(t('bar.search_ph')) ?>" style="min-width:240px">
    <select name="rating">
      <option value="0"><?= h(t('bar.rating_any')) ?></option>
      <?php for ($r = 1; $r <= 5; $r++): ?>
        <option value="<?= $r ?>" <?= $rating === $r ? 'selected' : '' ?>><?= h(t('bar.rating_n', $r)) ?></option>
      <?php endfor; ?>
    </select>
    <select name="sort">
      <option value="date_desc" <?= $sort === 'date_desc' ? 'selected' : '' ?>><?= h(t('bar.sort_date_desc')) ?></option>
      <option value="date_asc"  <?= $sort === 'date_asc' ? 'selected' : '' ?>><?= h(t('bar.sort_date_asc')) ?></option>
      <option value="name_asc"  <?= $sort === 'name_asc' ? 'selected' : '' ?>><?= h(t('bar.sort_name')) ?></option>
      <option value="rating"    <?= $sort === 'rating' ? 'selected' : '' ?>><?= h(t('bar.sort_rating')) ?></option>
    </select>
    <button><?= h(t('bar.filter')) ?></button>
  </form>

  <?php if ($tagsSel): ?>
  <div class="chips">
    <?php foreach ($tagsSel as $tid): if (!isset($rawTags[$tid])) continue; ?>
      <a class="chip" href="<?= h(tag_toggle_url($tagsSel, $tid)) ?>" title="<?= h(t('chip.remove')) ?>"><?= h($rawTags[$tid]['name']) ?> ×</a>
    <?php endforeach; ?>
    <?php if (count($tagsSel) > 1): ?><span class="count" style="margin:0"><?= h(t('chip.all_tags')) ?></span><?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($groupView !== null): ?>
  <div class="chips">
    <a class="chip" href="<?= h(url(['group' => null, 'page' => 1])) ?>" title="<?= h(t('chip.group_leave')) ?>"><?= h(t('chip.group', $groupLeaderName)) ?> ×</a>
  </div>
  <?php endif; ?>

  <p class="count"><?= h(t('count.line', fmt_num($total), $page, $pages)) ?></p>

  <div class="grid" id="grid">
    <?php foreach ($images as $im):
        $date = $im['creationDate'] ? substr($im['creationDate'], 0, 10) : '';
        $r = max(0, (int)$im['rating']);
        $gs = $groupSize[(int)$im['id']] ?? 0; ?>
      <div class="card" data-id="<?= (int)$im['id'] ?>"
           data-title="<?= h($im['name']) ?>"
           data-meta="<?= h(trim($date . ' ' . ltrim($im['relativePath'], '/') . ($r ? ' · ' . str_repeat('★', $r) : ''))) ?>">
        <?php if ($groupView !== null && (int)$im['id'] === $groupView): ?>
          <span class="gbadge main" title="<?= h(t('group.main_title')) ?>"><?= h(t('group.main')) ?></span>
        <?php elseif ($gs > 1 && $groupView === null): ?>
          <a class="gbadge" href="<?= h(url(['group' => (int)$im['id'], 'page' => 1])) ?>"
             title="<?= h(t('group.badge_title', $gs)) ?>">⧉ <?= $gs ?></a>
        <?php endif; ?>
        <img loading="lazy" src="thumb.php?id=<?= (int)$im['id'] ?>" alt="<?= h($im['name']) ?>">
        <div class="cap"><?= h($im['name']) ?>
          <?php if ($r): ?><span class="stars"><?= str_repeat('★', $r) ?></span><?php endif; ?></div>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($pages > 1): ?>
  <nav class="pager">
    <?php
      $start = max(1, $page - 3); $end = min($pages, $page + 3);
      if ($page > 1) echo '<a href="' . h(url(['page' => $page - 1])) . '">‹</a>';
      if ($start > 1) echo '<a href="' . h(url(['page' => 1])) . '">1</a>…';
      for ($p = $start; $p <= $end; $p++) {
          echo $p === $page ? "<span>$p</span>" : '<a href="' . h(url(['page' => $p])) . "\">$p</a>";
      }
      if ($end < $pages) echo '…<a href="' . h(url(['page' => $pages])) . "\">$pages</a>";
      if ($page < $pages) echo '<a href="' . h(url(['page' => $page + 1])) . '">›</a>';
    ?>
  </nav>
  <?php endif; ?>
</main>

<div id="lb" data-faces="<?= cfg('faces') === false ? '0' : '1' ?>" data-slide="<?= (int)max(1, min(60, (int)(cfg('slideshow_seconds') ?: 5))) ?>" data-slidefs="<?= cfg('slideshow_fullscreen') ? '1' : '0' ?>">
  <div id="facelayer"></div>
  <button class="close" aria-label="<?= h(t('lb.close')) ?>">×</button>
  <button class="rotl" aria-label="<?= h(t('lb.rot_left')) ?>" title="<?= h(t('lb.rot_left')) ?>">↶</button>
  <button class="rotr" aria-label="<?= h(t('lb.rot_right')) ?>" title="<?= h(t('lb.rot_right')) ?>">↷</button>
  <a class="dlbtn" href="#" download title="<?= h(t('lb.download')) ?>" aria-label="<?= h(t('lb.download')) ?>">⤓</a>
  <button class="playbtn" aria-label="<?= h(t('lb.play_aria')) ?>" title="<?= h(t('lb.play')) ?>">▶</button>
  <button class="fsbtn" aria-label="<?= h(t('lb.fs_aria')) ?>" title="<?= h(t('lb.fs')) ?>">⛶</button>
  <button class="infobtn" aria-label="<?= h(t('lb.info_aria')) ?>" title="<?= h(t('lb.info')) ?>">ⓘ</button>
  <?php if (cfg('faces') !== false): ?>
  <button class="facebtn" aria-label="<?= h(t('lb.faces_aria')) ?>" title="<?= h(t('lb.faces')) ?>">☺</button>
  <?php endif; ?>
  <button class="prev" aria-label="<?= h(t('lb.prev')) ?>">‹</button>
  <img alt="">
  <button class="next" aria-label="<?= h(t('lb.next')) ?>">›</button>
  <div class="descbar" hidden></div>
  <div class="meta"></div>
  <aside class="panel" aria-label="<?= h(t('lb.panel')) ?>"><dl></dl></aside>
</div>

<script>
const I18N = <?= js_i18n() ?>;
const tr = (k, ...a) => { let i = 0; return (I18N[k] !== undefined ? I18N[k] : k).replace(/%[sd]/g, () => a[i++]); };
(() => {
  const cards = [...document.querySelectorAll('.card')];
  const lb = document.getElementById('lb');
  const img = lb.querySelector('img');
  const meta = lb.querySelector('.meta');
  const descBar = lb.querySelector('.descbar');
  const setDesc = t => { descBar.textContent = t || ''; descBar.hidden = !t; lb.classList.toggle('hasdesc', !!t); };
  const dl = lb.querySelector('.panel dl');
  const cache = new Map();
  let cur = 0;
  try { if (localStorage.getItem('dgInfo') === '1') lb.classList.add('info'); } catch (e) {}

  // Bouton pour masquer / afficher la liste des albums (choix mémorisé)
  const albTog = document.getElementById('albumstoggle');
  const albList = document.getElementById('albumlist');
  if (albTog && albList) {
    const setAlbums = open => {
      albList.hidden = !open;
      albTog.setAttribute('aria-expanded', open ? 'true' : 'false');
      albTog.textContent = (open ? '▾ ' : '▸ ') + tr('albums');
    };
    let albOpen = true;
    try { albOpen = localStorage.getItem('dgAlbums') !== '0'; } catch (e) {}
    setAlbums(albOpen);
    albTog.addEventListener('click', () => {
      albOpen = albList.hidden;   // masquée -> on affiche, et inversement
      setAlbums(albOpen);
      try { localStorage.setItem('dgAlbums', albOpen ? '1' : '0'); } catch (e) {}
    });
  }

  // Arbre des étiquettes : repliable, avec filtre (chemin complet, sans accents ni casse)
  const tf = document.getElementById('tagfilter');
  const rows = [...document.querySelectorAll('#taglist .trow')];
  if (tf && rows.length) {
    const norm = s => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const byId = new Map(rows.map(r => [r.dataset.id, r]));
    const parentOf = r => byId.get(r.dataset.pid);
    const withCaret = rows.filter(r => r.querySelector('.caret'));
    let open = new Set();
    try { open = new Set(JSON.parse(localStorage.getItem('dgTagsOpen') || '[]').map(String)); } catch (e) {}
    // les étiquettes sélectionnées doivent rester visibles : on ouvre leurs parents
    rows.filter(r => r.dataset.sel === '1').forEach(r => {
      for (let p = parentOf(r), g = 0; p && g < 50; p = parentOf(p), g++) open.add(p.dataset.id);
    });
    const save = () => { try { localStorage.setItem('dgTagsOpen', JSON.stringify([...open])); } catch (e) {} };

    function apply() {
      const v = norm(tf.value.trim());
      const keep = new Set();   // pendant une recherche : les résultats et leurs parents
      if (v) rows.forEach(r => {
        if (norm(r.dataset.path).includes(v)) {
          for (let c = r, g = 0; c && g < 50; c = parentOf(c), g++) keep.add(c);
        }
      });
      rows.forEach(r => {
        let vis = true;
        if (v) vis = keep.has(r);
        else for (let p = parentOf(r), g = 0; p && g < 50; p = parentOf(p), g++) {
          if (!open.has(p.dataset.id)) { vis = false; break; }
        }
        r.style.display = vis ? '' : 'none';
        const c = r.querySelector('.caret');
        if (c) c.textContent = (v || open.has(r.dataset.id)) ? '▾' : '▸';
      });
    }

    withCaret.forEach(r => r.querySelector('.caret').addEventListener('click', () => {
      if (open.has(r.dataset.id)) open.delete(r.dataset.id); else open.add(r.dataset.id);
      save(); apply();
    }));
    tf.addEventListener('input', apply);
    document.getElementById('tagsExpand').onclick = () => { withCaret.forEach(r => open.add(r.dataset.id)); save(); apply(); };
    document.getElementById('tagsCollapse').onclick = () => { open.clear(); save(); apply(); };
    apply();
  }

  function render(data) {
    dl.replaceChildren();
    const add = (k, v) => {
      const dt = document.createElement('dt'); dt.textContent = k;
      const dd = document.createElement('dd');
      if (v instanceof Node) dd.appendChild(v); else dd.textContent = v;
      dl.append(dt, dd);
    };
    if (data.error) { add(tr('error'), data.error); return; }
    if (data.title) add(tr('title'), data.title);
    if (data.caption) {
      add(tr('description'), data.caption);
      dl.lastElementChild.className = 'desc';
    }
    if (data.group) {
      const g = data.group;
      const box = document.createElement('div');
      const a = document.createElement('a');
      a.className = 'tagchip';
      a.href = '?group=' + encodeURIComponent(g.leader.id);
      a.title = tr('group_title');
      a.textContent = tr('group_link', g.count);
      box.appendChild(a);
      const note = document.createElement('div');
      note.className = 'unk';
      note.textContent = g.isLeader ? tr('group_is_main') : tr('group_main', g.leader.name);
      box.appendChild(note);
      add(tr('group'), box);
    }
    const people = data.people || [];
    if (people.length || data.unknownFaces) {
      const box = document.createElement('div');
      people.forEach(p => {
        const a = document.createElement('a');
        a.className = 'tagchip';
        a.href = '?tag%5B%5D=' + encodeURIComponent(p.id);
        a.title = tr('people_title', p.name);
        a.textContent = p.name;
        box.appendChild(a);
      });
      if (data.unknownFaces) {
        const u = document.createElement('div');
        u.className = 'unk';
        u.textContent = tr(data.unknownFaces > 1 ? 'unknown_many' : 'unknown_one', data.unknownFaces);
        box.appendChild(u);
      }
      add(tr('people'), box);
    }
    // les personnes sont déjà listées ci-dessus : on ne les répète pas parmi les étiquettes
    const peopleIds = new Set(people.map(p => String(p.id)));
    const tagsShown = (data.tags || []).filter(t => !peopleIds.has(String(t.id)));
    if (tagsShown.length) {
      const box = document.createElement('div');
      tagsShown.forEach(t => {
        const a = document.createElement('a');
        a.className = 'tagchip';
        a.href = '?tag%5B%5D=' + encodeURIComponent(t.id);
        a.title = tr('tag_title', t.path);
        a.textContent = t.name;
        box.appendChild(a);
      });
      add(tr('tags'), box);
    }
    for (const [k, v] of Object.entries(data.info || {})) add(k, v);
    if (data.gps) {
      const a = document.createElement('a');
      a.href = 'https://www.openstreetmap.org/?mlat=' + data.gps.lat + '&mlon=' + data.gps.lon + '#map=15/' + data.gps.lat + '/' + data.gps.lon;
      a.target = '_blank'; a.rel = 'noopener noreferrer';
      a.textContent = data.gps.lat.toFixed(5) + ', ' + data.gps.lon.toFixed(5);
      add(tr('gps'), a);
    }
  }
  // --- Visages (optionnel) ---
  const facesEnabled = lb.dataset.faces === '1';
  const layer = document.getElementById('facelayer');
  const faceBtn = lb.querySelector('.facebtn');
  let facesOn = false;
  try { facesOn = localStorage.getItem('dgFaces') === '1'; } catch (e) {}
  if (faceBtn) faceBtn.classList.toggle('on', facesOn);

  function getData(id) {
    if (cache.has(id)) return Promise.resolve(cache.get(id));
    return fetch('exif.php?id=' + id).then(r => r.json()).then(d => { cache.set(id, d); return d; });
  }
  // --- Rotation de l'image affichée (sans modifier le fichier) ---
  let rot = 0;   // 0, 90, 180 ou 270 degrés, dans le sens des aiguilles d'une montre
  function applyRotation() {
    if (rot === 0) {
      img.style.transform = '';
    } else {
      let s = 1;
      if (rot % 180 !== 0 && img.offsetWidth && img.offsetHeight) {
        // à 90° / 270°, la largeur et la hauteur s'échangent : on réduit l'image pour qu'elle tienne à l'écran
        const cs = getComputedStyle(img);
        const mw = parseFloat(cs.maxWidth), mh = parseFloat(cs.maxHeight);
        s = Math.min(1, isFinite(mw) ? mw / img.offsetHeight : 1, isFinite(mh) ? mh / img.offsetWidth : 1);
      }
      img.style.transform = 'rotate(' + rot + 'deg)' + (s < 1 ? ' scale(' + s + ')' : '');
    }
    drawFaces();
  }
  function rotate(delta) {
    if (!lb.classList.contains('open')) return;
    rot = (rot + delta + 360) % 360;
    applyRotation();
  }

  // Les cadres sont placés d'après la taille réellement affichée de la photo
  function drawFaces() {
    layer.replaceChildren();
    if (!facesEnabled || !facesOn || !lb.classList.contains('open')) return;
    const d = cache.get(cards[cur].dataset.id);
    if (!d || !d.faces || !d.faces.length || !img.complete || !img.naturalWidth) return;
    const r = img.getBoundingClientRect();   // zone réellement occupée, rotation comprise
    // un point (u,v) de la photo d'origine, exprimé dans la photo pivotée (fractions de 0 à 1)
    const mapPt = (u, v) => rot === 90 ? [1 - v, u] : rot === 180 ? [1 - u, 1 - v] : rot === 270 ? [v, 1 - u] : [u, v];
    d.faces.forEach(f => {
      const p1 = mapPt(f.x, f.y), p2 = mapPt(f.x + f.w, f.y + f.h);
      const fx = Math.min(p1[0], p2[0]), fy = Math.min(p1[1], p2[1]);
      const fw = Math.abs(p1[0] - p2[0]), fh = Math.abs(p1[1] - p2[1]);
      const b = document.createElement('div');
      b.className = 'fbox ' + f.status;
      b.style.left = (r.left + fx * r.width) + 'px';
      b.style.top = (r.top + fy * r.height) + 'px';
      b.style.width = (fw * r.width) + 'px';
      b.style.height = (fh * r.height) + 'px';
      const s = document.createElement('span');
      s.textContent = f.name;
      b.appendChild(s);
      layer.appendChild(b);
    });
  }
  function loadInfo() {
    const id = cards[cur].dataset.id;
    const panel = lb.classList.contains('info');
    if (panel && !cache.has(id)) { dl.replaceChildren(); dl.textContent = tr('loading'); }
    getData(id).then(d => {
      if (cards[cur].dataset.id !== id) return;
      setDesc(d && d.caption);   // la description est mise en évidence sous la photo
      if (lb.classList.contains('info')) render(d);
      drawFaces();
    }).catch(() => {
      if (cards[cur].dataset.id === id && lb.classList.contains('info')) render({ error: tr('cannot_read') });
    });
  }
  function toggleInfo() {
    lb.classList.toggle('info');
    try { localStorage.setItem('dgInfo', lb.classList.contains('info') ? '1' : '0'); } catch (e) {}
    loadInfo();
    requestAnimationFrame(applyRotation);   // la photo change de taille quand le panneau s'ouvre
  }
  function toggleFaces() {
    if (!facesEnabled) return;
    facesOn = !facesOn;
    if (faceBtn) faceBtn.classList.toggle('on', facesOn);
    try { localStorage.setItem('dgFaces', facesOn ? '1' : '0'); } catch (e) {}
    loadInfo();
    drawFaces();
  }
  // Menu ☰ (Réglages, À propos)
  (function () {
    const btn = document.getElementById('menubtn'), menu = document.getElementById('menu'), about = document.getElementById('about');
    const setOpen = o => { menu.hidden = !o; btn.setAttribute('aria-expanded', o ? 'true' : 'false'); };
    btn.addEventListener('click', e => { e.stopPropagation(); setOpen(menu.hidden); });
    document.addEventListener('click', e => { if (!menu.hidden && !menu.contains(e.target)) setOpen(false); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !menu.hidden) { setOpen(false); btn.focus(); } });
    document.getElementById('aboutbtn').addEventListener('click', () => {
      setOpen(false);
      if (about.showModal) about.showModal(); else about.setAttribute('open', '');
    });
    about.addEventListener('click', e => { if (e.target === about) about.close(); });
  })();
  const dlBtn = lb.querySelector('.dlbtn');
  function show(i) {
    cur = (i + cards.length) % cards.length;
    const c = cards[cur];
    layer.replaceChildren();
    rot = 0;                       // la rotation ne concerne que l'image affichée
    img.style.transform = '';
    img.src = 'image.php?id=' + c.dataset.id;
    dlBtn.href = 'image.php?id=' + c.dataset.id + '&dl=1';
    meta.textContent = c.dataset.title + (c.dataset.meta ? ' — ' + c.dataset.meta : '');
    setDesc(cache.has(c.dataset.id) ? cache.get(c.dataset.id).caption : '');
    lb.classList.add('open');
    loadInfo();
  }
  // Diaporama : passe à l'image suivante (de la page affichée) après la durée réglée dans Réglages
  const playBtn = lb.querySelector('.playbtn');
  const slideMs = (parseInt(lb.dataset.slide, 10) || 5) * 1000;
  let playing = false, slideTimer = null;
  function schedule() {
    clearTimeout(slideTimer);
    if (playing && lb.classList.contains('open')) slideTimer = setTimeout(() => show(cur + 1), slideMs);
  }
  // Plein écran (API Fullscreen) : toute la visionneuse, donc aussi le diaporama
  const fsBtn = lb.querySelector('.fsbtn');
  const fsEl = () => document.fullscreenElement || document.webkitFullscreenElement || null;
  const canFs = !!(lb.requestFullscreen || lb.webkitRequestFullscreen);
  if (!canFs) fsBtn.style.display = 'none';
  function enterFs() { try { const p = (lb.requestFullscreen || lb.webkitRequestFullscreen).call(lb); if (p && p.catch) p.catch(() => {}); } catch (e) {} }
  function exitFs() { if (fsEl()) { try { const p = (document.exitFullscreen || document.webkitExitFullscreen).call(document); if (p && p.catch) p.catch(() => {}); } catch (e) {} } }
  function toggleFs() { if (!canFs) return; fsEl() ? exitFs() : enterFs(); }
  function onFsChange() {
    const on = fsEl() === lb;
    fsBtn.classList.toggle('on', on);
    const t = on ? tr('fs_exit') : tr('fs_enter');
    fsBtn.title = t; fsBtn.setAttribute('aria-label', t);
    applyRotation();
  }
  document.addEventListener('fullscreenchange', onFsChange);
  document.addEventListener('webkitfullscreenchange', onFsChange);
  fsBtn.onclick = toggleFs;
  function setPlaying(on) {
    playing = on && cards.length > 1;
    playBtn.textContent = playing ? '⏸' : '▶';
    if (playing && lb.dataset.slidefs === '1' && !fsEl()) enterFs();
    playBtn.classList.toggle('on', playing);
    const t = playing ? tr('play_stop') : tr('play_start');
    playBtn.title = t; playBtn.setAttribute('aria-label', t);
    schedule();
  }
  function close() { setPlaying(false); exitFs(); lb.classList.remove('open'); img.src = ''; dlBtn.removeAttribute('href'); img.style.transform = ''; rot = 0; layer.replaceChildren(); }
  img.addEventListener('load', applyRotation);
  img.addEventListener('load', schedule);   // la durée compte à partir de l'affichage de l'image
  img.addEventListener('error', schedule);
  playBtn.onclick = () => setPlaying(!playing);
  window.addEventListener('resize', applyRotation);
  lb.querySelector('.rotl').onclick = () => rotate(-90);
  lb.querySelector('.rotr').onclick = () => rotate(90);
  lb.querySelector('.infobtn').onclick = toggleInfo;
  if (faceBtn) faceBtn.onclick = toggleFaces;
  cards.forEach((c, i) => c.addEventListener('click', e => {
    if (e.target.closest && e.target.closest('.gbadge')) return;   // la pastille de groupe est un lien
    show(i);
  }));
  lb.querySelector('.close').onclick = close;
  lb.querySelector('.prev').onclick = () => show(cur - 1);
  lb.querySelector('.next').onclick = () => show(cur + 1);
  lb.addEventListener('click', e => { if (e.target === lb) close(); });
  document.addEventListener('keydown', e => {
    if (!lb.classList.contains('open')) return;
    if (e.key === 'Escape') close();
    if (e.key === 'ArrowLeft') show(cur - 1);
    if (e.key === 'ArrowRight') show(cur + 1);
    if (e.key === 's' || e.key === 'S' || e.key === ' ') { e.preventDefault(); setPlaying(!playing); }
    if (e.key === 'p' || e.key === 'P') toggleFs();
    if (e.key === 'i' || e.key === 'I') toggleInfo();
    if (e.key === 'f' || e.key === 'F') toggleFaces();
    if (!e.ctrlKey && !e.metaKey && !e.altKey) {
      if (e.key === 'r') rotate(90);       // R : à droite
      if (e.key === 'R') rotate(-90);      // Maj+R : à gauche
    }
  });
})();
</script>
</body>
</html>
