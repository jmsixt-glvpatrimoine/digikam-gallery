<?php
// Page « Réglages » : modifie les paramètres de config.php (enregistrés dans settings.local.php)
require __DIR__ . '/lib.php';

if (!settings_accessible()) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    exit('<!doctype html><meta charset="utf-8"><body style="font-family:sans-serif;padding:20px">'
       . '<h3>Réglages réservés à un accès local</h3>'
       . '<p>Sur un serveur distant, définissez d\'abord un mot de passe (<code>\'password\'</code>) dans <code>config.php</code>, '
       . 'ou utilisez un tunnel SSH.</p></body>');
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
        $errors[] = 'Jeton de sécurité invalide : rechargez la page et recommencez.';
    } elseif (isset($_POST['reset'])) {
        $f = settings_local_file();
        if (is_file($f) && !@unlink($f)) {
            $errors[] = 'Impossible de supprimer ' . basename($f) . ' (droits d\'écriture).';
        } else {
            $_SESSION['dgflash'] = 'Réglages réinitialisés : les valeurs de config.php s\'appliquent de nouveau.';
            header('Location: settings.php');
            exit;
        }
    } else {
        $new = [];
        $new['title'] = trim((string)($_POST['title'] ?? ''));
        if ($new['title'] === '' || mb_strlen($new['title']) > 100) {
            $errors[] = 'Le titre doit comporter entre 1 et 100 caractères.';
        }

        $new['db_path'] = norm_p((string)($_POST['db_path'] ?? ''));
        if (!is_file($new['db_path']) || !is_readable($new['db_path'])) {
            $errors[] = 'Base digiKam introuvable ou illisible : ' . $new['db_path'];
        } else {
            try {
                $t = new PDO('sqlite:' . $new['db_path']);
                $t->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $t->query('SELECT 1 FROM AlbumRoots LIMIT 1');
            } catch (Throwable $e) {
                $errors[] = 'Ce fichier n\'est pas une base digiKam valide (table AlbumRoots absente).';
            }
        }

        $new['cache_dir'] = rtrim(norm_p((string)($_POST['cache_dir'] ?? '')), '/');
        if ($new['cache_dir'] === '') {
            $errors[] = 'Le dossier de cache est obligatoire.';
        } else {
            if (!is_dir($new['cache_dir'])) { @mkdir($new['cache_dir'], 0775, true); }
            if (!is_dir($new['cache_dir']) || !is_writable($new['cache_dir'])) {
                $errors[] = 'Le dossier de cache n\'existe pas ou n\'est pas inscriptible par PHP : ' . $new['cache_dir'];
            }
        }

        $ts = filter_var($_POST['thumb_size'] ?? '', FILTER_VALIDATE_INT);
        if ($ts === false || $ts < 80 || $ts > 1200) { $errors[] = 'Taille des miniatures : entier entre 80 et 1200.'; }
        $new['thumb_size'] = (int)$ts;
        $pp = filter_var($_POST['per_page'] ?? '', FILTER_VALIDATE_INT);
        if ($pp === false || $pp < 10 || $pp > 500) { $errors[] = 'Images par page : entier entre 10 et 500.'; }
        $new['per_page'] = (int)$pp;
        $ss = filter_var($_POST['slideshow_seconds'] ?? '', FILTER_VALIDATE_INT);
        if ($ss === false || $ss < 1 || $ss > 60) { $errors[] = 'Durée du diaporama : entier entre 1 et 60 secondes.'; }
        $new['slideshow_seconds'] = (int)$ss;

        foreach (['groups', 'faces', 'faces_only_identified', 'faces_orientation', 'slideshow_fullscreen'] as $k) {
            $new[$k] = !empty($_POST[$k]);
        }

        // Mot de passe : vide = inchangé ; case cochée = supprimer
        $new['password'] = (string)cfg('password');
        if (!empty($_POST['password_remove'])) {
            if (!$isLocal) {
                $errors[] = 'Le mot de passe ne peut être supprimé que depuis l\'ordinateur du serveur (accès local).';
            } else {
                $new['password'] = '';
            }
        } elseif ((string)($_POST['password'] ?? '') !== '') {
            $pw = (string)$_POST['password'];
            if (strlen($pw) < 4) { $errors[] = 'Mot de passe trop court (4 caractères minimum).'; }
            $new['password'] = $pw;
        }

        if (!$errors) {
            $code = "<?php\n// Réglages enregistrés depuis settings.php. Prioritaires sur config.php ; supprimez ce fichier pour les annuler.\n"
                  . 'return ' . var_export($new, true) . ";\n";
            $f = settings_local_file();
            $tmp = $f . '.tmp';
            if (@file_put_contents($tmp, $code, LOCK_EX) === false || !@rename($tmp, $f)) {
                @unlink($tmp);
                $manualBlock = $new;
                $errors[] = 'Impossible d\'écrire ' . basename($f) . ' : rendez le dossier de l\'application inscriptible par PHP, '
                          . 'ou recopiez les valeurs ci-dessous dans config.php.';
            } else {
                @chmod($f, 0640);
                if (!empty($_POST['clear_cache'])) {
                    $n = 0;
                    foreach (glob($new['cache_dir'] . '/*.jpg') ?: [] as $c) { if (@unlink($c)) $n++; }
                    $_SESSION['dgflash'] = 'Réglages enregistrés. Cache vidé (' . $n . ' fichier' . ($n > 1 ? 's' : '') . ').';
                } else {
                    $_SESSION['dgflash'] = 'Réglages enregistrés.';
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
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Réglages — <?= h(cfg('title')) ?></title>
<style>
body{font:15px/1.55 system-ui,sans-serif;max-width:820px;margin:20px auto;padding:0 14px 60px;background:#14161a;color:#e8eaed}
a{color:#5aa9ff}h1{font-size:1.5rem}h2{font-size:1.1rem;margin:28px 0 8px;border-bottom:1px solid #2c313a;padding-bottom:4px}
label.f{display:block;margin:14px 0 2px;font-weight:600}small,.hint{color:#8b93a1;font-size:13px}
input[type=text],input[type=password],input[type=number]{width:100%;padding:8px;border-radius:6px;border:1px solid #2c313a;background:#1d2026;color:inherit;font:inherit}
input[type=number]{width:140px}.chk{display:flex;gap:8px;align-items:flex-start;margin:10px 0}.chk input{margin-top:4px}
button{padding:9px 16px;border-radius:6px;border:0;background:#5aa9ff;color:#06121f;font:inherit;font-weight:600;cursor:pointer}
button.sec{background:#2c313a;color:#e8eaed}.box{padding:10px 14px;border-radius:8px;margin:12px 0}
.ok{background:#173a28;border:1px solid #2c7a4f}.err{background:#3b1c1c;border:1px solid #8a3a3a}
pre{background:#1d2026;padding:10px;border-radius:6px;overflow:auto}code{background:#262b33;padding:1px 5px;border-radius:4px}
.row{display:flex;gap:10px;flex-wrap:wrap;margin-top:22px}
</style></head><body>
<p><a href="index.php">← Retour à la galerie</a> · <a href="diagnostic.php">Diagnostic</a> · <a href="diagnostic.php#roots">Dossiers racine des photos</a></p>
<h1>⚙ Réglages de l'application</h1>
<p class="hint">Ces réglages remplacent ceux de <code>config.php</code> (ils sont enregistrés dans <code>settings.local.php</code>).
Les dossiers racine des photos se règlent dans le <a href="diagnostic.php#roots">diagnostic</a>.</p>

<?php if ($flash): ?><div class="box ok">✔ <?= h($flash) ?></div><?php endif; ?>
<?php foreach ($errors as $e): ?><div class="box err">✘ <?= h($e) ?></div><?php endforeach; ?>
<?php if ($manualBlock): ?><pre><?= h(var_export($manualBlock, true)) ?></pre><?php endif; ?>

<form method="post" autocomplete="off">
<input type="hidden" name="token" value="<?= h($_SESSION['dgtoken']) ?>">

<h2>Général</h2>
<label class="f" for="title">Titre</label>
<input type="text" id="title" name="title" maxlength="100" value="<?= h($v('title')) ?>">

<h2>Fichiers</h2>
<label class="f" for="db_path">Base digiKam (<code>digikam4.db</code>)</label>
<input type="text" id="db_path" name="db_path" value="<?= h($v('db_path')) ?>">
<span class="hint">Chemin complet, avec des « / » (ex. <code>C:/Users/Vous/Pictures/digikam4.db</code>). Vérifié à l'enregistrement. Si vous changez de base, revérifiez les dossiers racine dans le diagnostic.</span>
<label class="f" for="cache_dir">Dossier de cache des miniatures</label>
<input type="text" id="cache_dir" name="cache_dir" value="<?= h($v('cache_dir')) ?>">
<span class="hint">Doit être inscriptible par PHP ; idéalement hors de la racine web.</span>

<h2>Affichage</h2>
<label class="f" for="thumb_size">Taille des miniatures (pixels)</label>
<input type="number" id="thumb_size" name="thumb_size" min="80" max="1200" value="<?= h($v('thumb_size')) ?>">
<span class="hint">80 à 1200. Les miniatures déjà en cache gardent l'ancienne taille : cochez « Vider le cache » ci-dessous.</span>
<label class="f" for="per_page">Images par page</label>
<input type="number" id="per_page" name="per_page" min="10" max="500" value="<?= h($v('per_page')) ?>">

<label class="f" for="slideshow_seconds">Diaporama : durée d'affichage de chaque photo (secondes)</label>
<input type="number" id="slideshow_seconds" name="slideshow_seconds" min="1" max="60" value="<?= h((string)(cfg('slideshow_seconds') ?: 5)) ?>">
<span class="hint">1 à 60. Le diaporama se lance depuis le bouton ▶ de la visionneuse.</span>

<label class="chk"><input type="checkbox" name="slideshow_fullscreen" value="1" <?= !empty($_POST) && $errors ? (!empty($_POST['slideshow_fullscreen']) ? 'checked' : '') : (cfg('slideshow_fullscreen') ? 'checked' : '') ?>><span>Lancer le diaporama en plein écran <small><br>Sinon, le bouton ⛶ ou la touche P active le plein écran à la main.</small></span></label>

<h2>Groupes et visages</h2>
<label class="chk"><input type="checkbox" name="groups" value="1" <?= $chk('groups') ? 'checked' : '' ?>><span>Respecter les groupes d'images digiKam <small><br>Seule l'image principale de chaque groupe apparaît dans la galerie.</small></span></label>
<label class="chk"><input type="checkbox" name="faces" value="1" <?= $chk('faces') ? 'checked' : '' ?>><span>Afficher les visages reconnus <small><br>Noms dans le panneau ⓘ et cadres sur la photo.</small></span></label>
<label class="chk"><input type="checkbox" name="faces_only_identified" value="1" <?= $chk('faces_only_identified') ? 'checked' : '' ?>><span>Seulement les visages identifiés <small><br>Décoché : affiche aussi les inconnus, à confirmer et suggestions.</small></span></label>
<label class="chk"><input type="checkbox" name="faces_orientation" value="1" <?= $chk('faces_orientation') ? 'checked' : '' ?>><span>Corriger les cadres selon l'orientation EXIF <small><br>À décocher si les cadres sont décalés sur les photos verticales.</small></span></label>

<h2>Accès</h2>
<label class="f" for="password">Mot de passe <?= (string)cfg('password') !== '' ? '(un mot de passe est défini)' : '(aucun mot de passe défini)' ?></label>
<input type="password" id="password" name="password" placeholder="Laisser vide pour ne pas le changer" autocomplete="new-password">
<span class="hint">À utiliser avec HTTPS : il est enregistré en clair dans le fichier de réglages, comme dans <code>config.php</code>.</span>
<?php if ((string)cfg('password') !== ''): ?>
<label class="chk"><input type="checkbox" name="password_remove" value="1" <?= $isLocal ? '' : 'disabled' ?>><span>Supprimer le mot de passe <small><br><?= $isLocal ? 'La galerie deviendra accessible sans connexion.' : 'Possible uniquement depuis l\'ordinateur du serveur.' ?></small></span></label>
<?php endif; ?>

<h2>Maintenance</h2>
<label class="chk"><input type="checkbox" name="clear_cache" value="1"><span>Vider le cache des miniatures à l'enregistrement <small><br>Elles se régénèrent automatiquement à l'affichage.</small></span></label>

<div class="row">
<button type="submit">Enregistrer</button>
<?php if ($hasLocal): ?><button class="sec" type="submit" name="reset" value="1" formnovalidate onclick="return confirm('Revenir aux valeurs de config.php ?')">Revenir aux valeurs de config.php</button><?php endif; ?>
</div>
</form>
<p class="hint" style="margin-top:30px"><?= h(app_info()['name']) ?> — version <?= h(app_version()) ?></p>
</body></html>
