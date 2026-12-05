<?php
// Aide utilisateur : mode d'emploi court de la galerie
require __DIR__ . '/lib.php';
require_auth();
header('Content-Type: text/html; charset=utf-8');
$faces = cfg('faces') !== false;
$groups = cfg('groups') !== false;
?>
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Aide — <?= h(cfg('title')) ?></title>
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
<div class="top"><a href="index.php">← Retour à la galerie</a></div>
<h1>Aide</h1>
<p>Mode d'emploi rapide de la galerie. Elle permet de parcourir les photos de la photothèque digiKam ; <strong>rien n'est jamais modifié</strong> : on ne peut que consulter.</p>
<nav class="toc"><a href="#parcourir">Parcourir</a><a href="#chercher">Chercher</a><a href="#viewer">Visionneuse</a><a href="#clavier">Raccourcis</a><?php if ($faces): ?><a href="#visages">Visages</a><?php endif; ?><?php if ($groups): ?><a href="#groupes">Groupes</a><?php endif; ?><a href="#astuces">Astuces</a></nav>

<h2 id="parcourir">Parcourir les photos</h2>
<ul>
<li><strong>Toutes les images</strong> (colonne de gauche) affiche l'ensemble de la photothèque.</li>
<li><strong>Albums</strong> : cliquez sur un album pour n'en voir que les photos. Le titre « ▾ Albums » replie ou déplie la liste.</li>
<li><strong>Étiquettes</strong> : cliquez sur une étiquette pour filtrer ; un second clic la retire. Les flèches ▸ ouvrent les sous-étiquettes. Le nombre à droite est le nombre de photos.</li>
<li>Les pages se changent avec la pagination, en bas de la galerie.</li>
</ul>

<h2 id="chercher">Chercher et filtrer</h2>
<ul>
<li>Le champ de recherche cherche dans le <strong>nom du fichier</strong>, les <strong>étiquettes</strong> et la <strong>description</strong>.</li>
<li><strong>Toutes notes</strong> : n'affiche que les photos ayant au moins la note choisie (étoiles).</li>
<li><strong>Tri</strong> : plus récentes, plus anciennes, nom, meilleure note.</li>
<li>Validez avec le bouton <strong>Filtrer</strong> ou la touche <kbd>Entrée</kbd>.</li>
<li>Plusieurs étiquettes peuvent être combinées : la photo doit toutes les avoir. Les critères actifs apparaissent en pastilles ; cliquez sur une pastille pour la retirer.</li>
</ul>

<h2 id="viewer">La visionneuse</h2>
<p>Cliquez sur une miniature pour l'agrandir. Les boutons en haut :</p>
<table>
<tr><th>▶</th><td>Lancer le diaporama : les photos de la page défilent automatiquement (⏸ pour arrêter). La durée d'affichage se règle dans le menu ☰ &gt; Réglages.</td></tr>
<tr><th>⛶</th><td>Plein écran (aussi pour le diaporama). Pour en sortir : le même bouton ou <kbd>Échap</kbd>.</td></tr>
<tr><th>↶ ↷</th><td>Faire pivoter l'image de 90° (temporaire, le fichier n'est pas modifié).</td></tr>
<tr><th>⤓</th><td>Télécharger la photo d'origine.</td></tr>
<?php if ($faces): ?><tr><th>☺</th><td>Afficher ou masquer les noms des personnes sur la photo.</td></tr><?php endif; ?>
<tr><th>ⓘ</th><td>Afficher le panneau d'informations : titre, description, étiquettes, données de prise de vue (appareil, ouverture, ISO…), position GPS avec lien vers la carte.</td></tr>
<tr><th>✕</th><td>Fermer la visionneuse.</td></tr>
</table>

<h2 id="clavier">Raccourcis clavier</h2>
<table>
<tr><th><kbd>←</kbd> <kbd>→</kbd></th><td>Photo précédente / suivante</td></tr>
<tr><th><kbd>Échap</kbd></th><td>Fermer</td></tr>
<tr><th><kbd>s</kbd> / <kbd>Espace</kbd></th><td>Lancer / arrêter le diaporama</td></tr>
<tr><th><kbd>p</kbd></th><td>Plein écran</td></tr>
<tr><th><kbd>i</kbd></th><td>Panneau d'informations</td></tr>
<?php if ($faces): ?><tr><th><kbd>f</kbd></th><td>Noms des personnes</td></tr><?php endif; ?>
<tr><th><kbd>r</kbd> / <kbd>Maj</kbd>+<kbd>R</kbd></th><td>Pivoter à droite / à gauche</td></tr>
</table>

<?php if ($faces): ?>
<h2 id="visages">Personnes</h2>
<p>Les visages reconnus dans digiKam sont encadrés avec le nom de la personne. Dans le panneau ⓘ, cliquez sur un nom pour voir toutes les photos de cette personne.</p>
<?php endif; ?>

<?php if ($groups): ?>
<h2 id="groupes">Groupes de photos</h2>
<p>Quand plusieurs photos sont regroupées dans digiKam (série, RAW + JPEG…), seule la photo principale apparaît dans la galerie, avec une pastille <strong>⧉ n</strong> indiquant le nombre de photos du groupe. Cliquez sur la pastille, ou sur « Voir les n images du groupe » dans le panneau ⓘ, pour les afficher toutes.</p>
<?php endif; ?>

<h2 id="astuces">Astuces</h2>
<div class="tip">Sur téléphone, la colonne de gauche s'affiche au-dessus des photos ; faites défiler la page pour atteindre la galerie.</div>
<div class="tip">Le menu <strong>☰</strong> (en haut à gauche) donne accès aux réglages, à cette aide et aux informations de version (« À propos »).</div>
<div class="tip">Les modifications faites dans digiKam n'apparaissent ici qu'après mise à jour de la base de données sur le serveur.</div>
<p style="color:#8b93a1;font-size:13px;margin-top:30px"><?= h(app_info()['name']) ?> — version <?= h(app_version()) ?></p>
</body></html>
