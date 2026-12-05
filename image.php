<?php
// Envoie l'image originale (identifiant en paramètre, jamais un chemin)
require __DIR__ . '/lib.php';
require_auth();

$id = (int)($_GET['id'] ?? 0);
$path = image_path($id);
if ($path === null) {
    http_response_code(404);
    exit('Image introuvable');
}

// Téléchargement du fichier original (?dl=1), quel que soit son format (TIFF, RAW…)
if (!empty($_GET['dl'])) {
    $fname = basename($path);
    $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $fname);
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($fname));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

$mimes = [
    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
    'gif' => 'image/gif', 'webp' => 'image/webp', 'bmp' => 'image/bmp',
    'tif' => 'image/tiff', 'tiff' => 'image/tiff',
];
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
if (!isset($mimes[$ext])) {
    http_response_code(415);
    exit('Format non affichable dans un navigateur (RAW, etc.)');
}

// TIFF : non affichable par les navigateurs, on envoie une version JPEG
if ($ext === 'tif' || $ext === 'tiff') {
    $jpg = tiff_jpeg_file($path);
    if ($jpg === null) {
        http_response_code(415);
        exit('TIFF non convertible : installez l\'extension PHP Imagick ou ImageMagick (voir diagnostic.php)');
    }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($jpg));
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    readfile($jpg);
    exit;
}

header('Content-Type: ' . $mimes[$ext]);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);
