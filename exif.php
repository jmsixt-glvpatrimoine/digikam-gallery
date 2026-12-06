<?php
// Renvoie en JSON les informations EXIF / métadonnées d'une image
require __DIR__ . '/lib.php';
require_auth();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, max-age=3600');

$id = (int)($_GET['id'] ?? 0);
$path = image_path($id);
if ($path === null) {
    http_response_code(404);
    echo json_encode(['error' => t('img.notfound')]);
    exit;
}

function rational($v): ?float {
    if (is_numeric($v)) return (float)$v;
    if (is_string($v) && preg_match('#^(-?\d+)/(\d+)$#', $v, $m) && (int)$m[2] !== 0) {
        return $m[1] / $m[2];
    }
    return null;
}

function gps_coord($coord, $ref): ?float {
    if (!is_array($coord) || count($coord) < 3) return null;
    $parts = array_map('rational', $coord);
    if (in_array(null, $parts, true)) return null;
    $val = $parts[0] + $parts[1] / 60 + $parts[2] / 3600;
    return in_array($ref, ['S', 'W'], true) ? -$val : $val;
}

function fmt_exposure(?float $t): ?string {
    if ($t === null || $t <= 0) return null;
    if ($t >= 1) return rtrim(rtrim(number_format($t, 1, '.', ''), '0'), '.') . ' s';
    return '1/' . round(1 / $t) . ' s';
}

// --- Aides pour les visages ---

// Rectangle stocké par digiKam : <rect x="1" y="2" width="3" height="4"/> (ou 4 nombres)
function parse_rect(string $v): ?array {
    $a = [];
    foreach (['x', 'y', 'width', 'height'] as $k) {
        if (preg_match('/\b' . $k . '\s*=\s*"?(-?\d+(?:\.\d+)?)/', $v, $m)) {
            $a[$k] = (float)$m[1];
        }
    }
    if (count($a) === 4) {
        return [$a['x'], $a['y'], $a['width'], $a['height']];
    }
    if (preg_match_all('/-?\d+(?:\.\d+)?/', $v, $m) && count($m[0]) >= 4) {
        return array_map('floatval', array_slice($m[0], 0, 4));
    }
    return null;
}

// Convertit un rectangle exprimé dans l'image brute vers l'image telle qu'affichée
// (orientation EXIF 1 à 8). Retourne [x, y, w, h, largeurAffichée, hauteurAffichée].
function orient_rect(array $r, int $o, float $W, float $H): array {
    [$x, $y, $w, $h] = $r;
    $map = function (float $px, float $py) use ($o, $W, $H): array {
        switch ($o) {
            case 2: return [$W - $px, $py];
            case 3: return [$W - $px, $H - $py];
            case 4: return [$px, $H - $py];
            case 5: return [$py, $px];
            case 6: return [$H - $py, $px];
            case 7: return [$H - $py, $W - $px];
            case 8: return [$py, $W - $px];
            default: return [$px, $py];
        }
    };
    $a = $map($x, $y);
    $b = $map($x + $w, $y + $h);
    return [min($a[0], $b[0]), min($a[1], $b[1]), abs($a[0] - $b[0]), abs($a[1] - $b[1]),
            $o >= 5 ? $H : $W, $o >= 5 ? $W : $H];
}

function tag_names(array $all, int $tid): array {
    $names = [];
    for ($g = 0; $tid && isset($all[$tid]) && $g < 20; $g++) {
        array_unshift($names, $all[$tid]['name']);
        $tid = $all[$tid]['pid'];
    }
    return $names;
}

$info = [];   // clé => valeur
$gps = null;

// 1) EXIF du fichier (JPEG/TIFF)
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
if (function_exists('exif_read_data') && in_array($ext, ['jpg', 'jpeg', 'tif', 'tiff'], true)) {
    $e = @exif_read_data($path, 'ANY_TAG', false) ?: [];
    foreach ($e as $k => $v) { if (is_string($v) && is_na($v)) unset($e[$k]); }   // valeurs « N/A »
    $make  = trim($e['Make'] ?? '');
    $model = trim($e['Model'] ?? '');
    if ($model !== '') {
        $info[t('exif.camera')] = ($make !== '' && stripos($model, $make) !== 0) ? "$make $model" : $model;
    }
    if (!empty($e['LensModel'])) $info[t('exif.lens')] = trim($e['LensModel']);
    if (($t = rational($e['ExposureTime'] ?? null)) !== null) $info[t('exif.exposure')] = fmt_exposure($t);
    if (($f = rational($e['FNumber'] ?? null)) !== null) $info[t('exif.aperture')] = 'f/' . round($f, 1);
    $iso = $e['ISOSpeedRatings'] ?? null;
    if (is_array($iso)) $iso = $iso[0] ?? null;
    if ($iso) $info[t('exif.iso')] = (string)$iso;
    if (($fl = rational($e['FocalLength'] ?? null)) !== null) $info[t('exif.focal')] = round($fl) . ' mm';
    if (!empty($e['DateTimeOriginal'])) {
        $info[t('exif.taken')] = preg_replace('/^(\d{4}):(\d{2}):(\d{2})/', '$1-$2-$3', $e['DateTimeOriginal']);
    }
    if (isset($e['Flash'])) $info[t('exif.flash')] = ((int)$e['Flash'] & 1) ? t('exif.flash_on') : t('exif.flash_off');
    $lat = gps_coord($e['GPSLatitude'] ?? null, $e['GPSLatitudeRef'] ?? '');
    $lon = gps_coord($e['GPSLongitude'] ?? null, $e['GPSLongitudeRef'] ?? '');
    if ($lat !== null && $lon !== null) $gps = [$lat, $lon];
}

// 2) Repli sur la base digiKam pour ce qui manque
try {
    $pdo = db();
    $st = $pdo->prepare('SELECT make, model, lens, aperture, focalLength, exposureTime, sensitivity
                         FROM ImageMetadata WHERE imageid = ?');
    $st->bindValue(1, $id, PDO::PARAM_INT);
    $st->execute();
    if ($m = $st->fetch()) {
        foreach ($m as $k => $v) { if (is_string($v) && is_na($v)) $m[$k] = null; }
        if (!isset($info[t('exif.camera')]) && !empty($m['model'])) {
            $info[t('exif.camera')] = trim(($m['make'] ?? '') . ' ' . $m['model']);
        }
        if (!isset($info[t('exif.lens')]) && !empty($m['lens'])) $info[t('exif.lens')] = $m['lens'];
        if (!isset($info[t('exif.exposure')]) && ($t = fmt_exposure(isset($m['exposureTime']) ? (float)$m['exposureTime'] : null))) {
            $info[t('exif.exposure')] = $t;
        }
        if (!isset($info[t('exif.aperture')]) && !empty($m['aperture'])) $info[t('exif.aperture')] = 'f/' . round((float)$m['aperture'], 1);
        if (!isset($info[t('exif.iso')]) && !empty($m['sensitivity'])) $info[t('exif.iso')] = (string)(int)$m['sensitivity'];
        if (!isset($info[t('exif.focal')]) && !empty($m['focalLength'])) $info[t('exif.focal')] = round((float)$m['focalLength']) . ' mm';
    }

    $st = $pdo->prepare('SELECT width, height, rating, creationDate FROM ImageInformation WHERE imageid = ?');
    $st->bindValue(1, $id, PDO::PARAM_INT);
    $st->execute();
    if ($ii = $st->fetch()) {
        if (!empty($ii['width']) && !empty($ii['height'])) {
            $info[t('exif.dims')] = $ii['width'] . ' × ' . $ii['height'] . ' px';
        }
        if (!isset($info[t('exif.taken')]) && !empty($ii['creationDate'])) {
            $info[t('exif.taken')] = str_replace('T', ' ', substr($ii['creationDate'], 0, 19));
        }
    }

    if ($gps === null) {
        $st = $pdo->prepare('SELECT latitudeNumber, longitudeNumber FROM ImagePositions WHERE imageid = ?');
        $st->bindValue(1, $id, PDO::PARAM_INT);
    $st->execute();
        if (($p = $st->fetch()) && $p['latitudeNumber'] !== null && $p['longitudeNumber'] !== null) {
            $gps = [(float)$p['latitudeNumber'], (float)$p['longitudeNumber']];
        }
    }
} catch (Throwable $ex) {
    // Schéma différent selon la version de digiKam : on ignore silencieusement
}

// 3) Étiquettes (avec leur chemin hiérarchique) et description
$tagsOut = [];
$caption = null;
$title = null;
try {
    $pdo = db();
    $all = [];
    foreach ($pdo->query('SELECT id, pid, name FROM Tags') as $t) {
        $all[(int)$t['id']] = ['pid' => (int)$t['pid'], 'name' => $t['name']];
    }
    $st = $pdo->prepare('SELECT tagid FROM ImageTags WHERE imageid = ?');
    $st->bindValue(1, $id, PDO::PARAM_INT);
    $st->execute();
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $tid) {
        $tid = (int)$tid;
        if (!isset($all[$tid])) continue;
        $names = [];
        $cur = $tid;
        for ($guard = 0; $cur && isset($all[$cur]) && $guard < 20; $guard++) {
            array_unshift($names, $all[$cur]['name']);
            $cur = $all[$cur]['pid'];
        }
        if (strpos($names[0], '_Digikam_Internal_Tags_') === 0) continue; // étiquettes internes
        $tagsOut[] = ['id' => $tid, 'name' => $all[$tid]['name'], 'path' => implode(' / ', $names)];
    }
    usort($tagsOut, fn($a, $b) => strcasecmp($a['path'], $b['path']));

    // type 1 = légende, type 3 = titre (valeurs de digiKam)
    $st = $pdo->prepare("SELECT type, comment FROM ImageComments WHERE imageid = ? AND type IN (1, 3)
                         ORDER BY (language = 'x-default') DESC, id ASC");
    $st->bindValue(1, $id, PDO::PARAM_INT);
    $st->execute();
    foreach ($st->fetchAll() as $c) {
        $txt = trim(to_utf8((string)$c['comment']));
        if ($txt === '') continue;
        if ((int)$c['type'] === 1 && $caption === null) $caption = $txt;
        if ((int)$c['type'] === 3 && $title === null) $title = $txt;
    }
} catch (Throwable $ex) {
    // Schéma différent selon la version de digiKam : on ignore silencieusement
}

// Description / titre : si la base contient des « ? » à la place de caractères accentués, on reprend
// le texte exact dans les métadonnées du fichier (XMP, EXIF, IPTC) quand il correspond.
if ($caption !== null || $title !== null) {
    $ft = file_texts($path);
    if ($caption !== null) $caption = repair_text($caption, $ft['caption']);
    if ($title !== null) $title = repair_text($title, $ft['title']);
}

// 4) Visages (optionnel : 'faces' => false dans config.php pour désactiver)
$faces = [];
$people = [];
$unknownFaces = 0;
if (cfg('faces') !== false && isset($all)) {
    try {
        $pdo = db();
        // Dimensions de l'image brute (fichier d'abord, sinon base) et orientation
        $W = $H = 0;
        if (($gs = @getimagesize($path)) !== false) {
            $W = (int)$gs[0];
            $H = (int)$gs[1];
        }
        $st = $pdo->prepare('SELECT * FROM ImageInformation WHERE imageid = ?');
        $st->bindValue(1, $id, PDO::PARAM_INT);
        $st->execute();
        $dbInfo = $st->fetch() ?: [];
        if ($W <= 0 || $H <= 0) {
            $W = (int)($dbInfo['width'] ?? 0);
            $H = (int)($dbInfo['height'] ?? 0);
        }
        $orient = (int)($dbInfo['orientation'] ?? 0);
        if ($orient < 1 || $orient > 8) {
            $orient = isset($e['Orientation']) ? (int)$e['Orientation'] : 1;
        }
        if ($orient < 1 || $orient > 8 || cfg('faces_orientation') === false) {
            $orient = 1;
        }

        // tagRegion = visage confirmé ; autodetectedFace = visage détecté (à confirmer / suggéré)
        $st = $pdo->prepare("SELECT tagid, property, value FROM ImageTagProperties
                             WHERE imageid = ? AND property IN ('tagRegion', 'autodetectedFace')");
        $st->bindValue(1, $id, PDO::PARAM_INT);
        $st->execute();
        foreach ($st->fetchAll() as $row) {
            $tid = (int)$row['tagid'];
            $names = tag_names($all, $tid);
            if (!$names) continue;
            $leaf = $names[count($names) - 1];
            $internal = strpos($names[0], '_Digikam_Internal_Tags_') === 0;
            // Seuls les visages identifiés (personne confirmée) : on écarte inconnus, à confirmer et suggestions
            if (cfg('faces_only_identified') !== false && ($internal || $row['property'] !== 'tagRegion')) {
                continue;
            }
            if ($internal) {
                $l = strtolower($leaf);
                if (strpos($l, 'ignor') !== false) continue;           // visage ignoré
                $status = strpos($l, 'unconfirm') !== false ? 'unconfirmed' : 'unknown';
                $label = $status === 'unconfirmed' ? t('face.unconfirmed') : t('face.unknown');
                $unknownFaces++;
            } else {
                $status = $row['property'] === 'tagRegion' ? 'named' : 'suggested';
                $label = $leaf;
                if ($status === 'named') {
                    $people[$tid] = $leaf;
                }
            }
            $rect = parse_rect((string)$row['value']);
            if ($rect === null || $W <= 0 || $H <= 0) continue;        // nom conservé, sans cadre
            [$x, $y, $w, $h, $dw, $dh] = orient_rect($rect, $orient, (float)$W, (float)$H);
            $x = max(0, min($x, $dw));
            $y = max(0, min($y, $dh));
            $w = min($w, $dw - $x);
            $h = min($h, $dh - $y);
            if ($w <= 0 || $h <= 0) continue;
            $faces[] = ['name' => $label, 'tag' => $tid, 'status' => $status,
                        'x' => round($x / $dw, 4), 'y' => round($y / $dh, 4),
                        'w' => round($w / $dw, 4), 'h' => round($h / $dh, 4)];
        }
    } catch (Throwable $ex) {
        // Table absente ou schéma différent : pas de visages, le reste fonctionne
    }
}

// 5) Groupe d'images digiKam (image principale + membres)
$group = null;
if (groups_enabled()) {
    try {
        $G = DK_REL_GROUPED;
        $pdo = db();
        $st = $pdo->prepare("SELECT object FROM ImageRelations WHERE subject = ? AND type = $G LIMIT 1");
        $st->bindValue(1, $id, PDO::PARAM_INT);
        $st->execute();
        $leaderId = (int)($st->fetchColumn() ?: $id);

        $st = $pdo->prepare("SELECT i.id, i.name FROM ImageRelations r JOIN Images i ON i.id = r.subject
                             WHERE r.object = ? AND r.type = $G AND i.status = 1 AND i.category = 1
                             ORDER BY i.name COLLATE NOCASE");
        $st->bindValue(1, $leaderId, PDO::PARAM_INT);
        $st->execute();
        $members = $st->fetchAll();
        if ($members) {
            $st = $pdo->prepare('SELECT name FROM Images WHERE id = ?');
            $st->bindValue(1, $leaderId, PDO::PARAM_INT);
            $st->execute();
            $group = [
                'leader'   => ['id' => $leaderId, 'name' => (string)$st->fetchColumn()],
                'count'    => count($members) + 1,
                'isLeader' => $leaderId === $id,
            ];
        }
    } catch (Throwable $ex) {
        // pas de groupe si le schéma diffère
    }
}

// Aucune ligne « N/A » ou vide dans le panneau
$info = array_filter($info, fn($v) => !is_na($v));

$info[t('exif.file')] = basename($path);
$info[t('exif.size')] = fmt_num(filesize($path) / 1048576, 2) . ' ' . t('unit.mb');

$out = ['info' => $info, 'tags' => $tagsOut];
if ($group !== null) $out['group'] = $group;
if (cfg('faces') !== false) {
    asort($people, SORT_NATURAL | SORT_FLAG_CASE);
    $out['faces'] = $faces;
    $out['people'] = array_map(fn($id, $name) => ['id' => $id, 'name' => $name], array_keys($people), array_values($people));
    $out['unknownFaces'] = $unknownFaces;
}
if ($caption !== null) $out['caption'] = $caption;
if ($title !== null) $out['title'] = $title;
if ($gps !== null) {
    $out['gps'] = ['lat' => round($gps[0], 6), 'lon' => round($gps[1], 6)];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
