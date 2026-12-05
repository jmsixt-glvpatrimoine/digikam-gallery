<?php
// Génère (et met en cache) une miniature avec GD
require __DIR__ . '/lib.php';
require_auth();

$id = (int)($_GET['id'] ?? 0);
$size = (int)cfg('thumb_size');
$path = image_path($id);
if ($path === null) {
    http_response_code(404);
    exit;
}

$cacheDir = ensure_cache_dir();
$cacheFile = $cacheDir . '/' . $id . '_' . $size . '_' . filemtime($path) . '.jpg';

if (!is_file($cacheFile)) {
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $src = null;
    $converted = false;
    if ($ext === 'tif' || $ext === 'tiff') {
        $jpg = tiff_jpeg_file($path, 1200);
        if ($jpg !== null) {
            $src = @imagecreatefromjpeg($jpg);
            $converted = (bool)$src;   // déjà orienté
        }
    }
    switch ($ext) {
        case 'jpg': case 'jpeg': $src = @imagecreatefromjpeg($path); break;
        case 'png':  $src = @imagecreatefrompng($path); break;
        case 'gif':  $src = @imagecreatefromgif($path); break;
        case 'webp': $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null; break;
        case 'bmp':  $src = function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($path) : null; break;
    }
    if (!$src) {
        // Format non géré : vignette grise de remplacement
        $img = imagecreatetruecolor($size, $size);
        imagefill($img, 0, 0, imagecolorallocate($img, 60, 60, 60));
        imagestring($img, 5, 10, $size / 2 - 8, strtoupper($ext), imagecolorallocate($img, 200, 200, 200));
        header('Content-Type: image/jpeg');
        imagejpeg($img, null, 80);
        exit;
    }

    // Correction de l'orientation EXIF (JPEG)
    if (!$converted && in_array($ext, ['jpg', 'jpeg'], true) && function_exists('exif_read_data')) {
        $exif = @exif_read_data($path);
        $o = $exif['Orientation'] ?? 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($angle) {
            $src = imagerotate($src, $angle, 0);
        }
    }

    $w = imagesx($src);
    $hgt = imagesy($src);
    $ratio = min($size / $w, $size / $hgt, 1);
    $nw = max(1, (int)round($w * $ratio));
    $nh = max(1, (int)round($hgt * $ratio));
    $dst = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $hgt);
    imagejpeg($dst, $cacheFile, 82);
}

header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=604800');
readfile($cacheFile);
