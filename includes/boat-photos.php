<?php
/**
 * Boat photos uploaded in the admin. They live in uploads/boats/ under random
 * names, are never committed, and deploys leave them alone.
 */

const BOAT_PHOTO_MAX_SIDE = 1800;                // px, longest side
const BOAT_PHOTO_MAX_BYTES = 15 * 1024 * 1024;

function boat_photos_dir(): string
{
    return __DIR__ . '/../uploads/boats';
}

/** Is this one of the photos uploaded through the admin? */
function is_uploaded_boat_photo(string $path): bool
{
    return preg_match('~^/uploads/boats/[A-Za-z0-9-]+\.(?:webp|jpg)$~', $path) === 1;
}

/** Is this a photo stored on the site, either uploaded or shipped in images/? */
function is_site_photo(string $path): bool
{
    return is_uploaded_boat_photo($path)
        || (preg_match('~^/images/[A-Za-z0-9_/.-]+\.(?:webp|jpe?g|png)$~i', $path) === 1 && strpos($path, '..') === false);
}

/** A boat's photos in order, main photo first, skipping files that don't exist. */
function boat_photos(array $boat): array
{
    $all = array_merge([(string) ($boat['image_url'] ?? '')], json_arr($boat['gallery'] ?? ''));
    return array_values(array_unique(array_filter($all, function ($p) {
        return is_string($p) && $p !== ''
            && (preg_match('~^https?://~i', $p) || is_file(__DIR__ . '/..' . $p));
    })));
}

/**
 * Check, shrink and store one uploaded photo. Returns its site path.
 * Throws RuntimeException with a message fit to show the admin.
 */
function store_boat_photo(array $file): string
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || (int) ($file['size'] ?? 0) > BOAT_PHOTO_MAX_BYTES) {
        throw new RuntimeException('That photo is too large.');
    }
    if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('The upload didn\'t finish. Please try again.');
    }

    // Trust what the file is, not what it is called.
    $info  = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) {
        throw new RuntimeException('That file isn\'t a photo we can use. Please choose a JPG, PNG or WebP.');
    }
    if ($info[0] * $info[1] > 40000000) {
        throw new RuntimeException('That photo has too many pixels. Please use a smaller version.');
    }

    $dir = boat_photos_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('The photo could not be stored. Please try again.');
    }
    $base = $dir . '/' . date('Ymd') . '-' . bin2hex(random_bytes(8));

    // Redrawing the picture also drops hidden data such as GPS position.
    $image = function_exists('imagewebp') ? @imagecreatefromstring((string) file_get_contents($file['tmp_name'])) : false;
    if ($image) {
        [$w, $h] = [imagesx($image), imagesy($image)];
        $scale   = min(1, BOAT_PHOTO_MAX_SIDE / max($w, $h));
        $nw      = max(1, (int) round($w * $scale));
        $nh      = max(1, (int) round($h * $scale));
        $out     = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $path = $base . '.webp';
        $ok   = imagewebp($out, $path, 82) && filesize($path) > 0;
    } else {
        // No image library on this server: keep the JPEG the browser prepared.
        if ($types[$info[2]] !== 'jpg') {
            throw new RuntimeException('Please choose a JPG photo.');
        }
        $path = $base . '.jpg';
        $ok   = move_uploaded_file($file['tmp_name'], $path);
    }
    if (!$ok) {
        @unlink($path);
        throw new RuntimeException('The photo could not be stored. Please try again.');
    }
    @chmod($path, 0644);
    return '/uploads/boats/' . basename($path);
}

/** Delete uploaded photos that no boat has used for a day. */
function prune_boat_photos(): void
{
    $used = [];
    foreach (db()->query('SELECT image_url, gallery FROM boats')->fetchAll() as $b) {
        foreach (array_merge([$b['image_url']], json_arr($b['gallery'])) as $p) {
            $used[basename((string) $p)] = true;
        }
    }
    foreach (glob(boat_photos_dir() . '/*.{webp,jpg}', GLOB_BRACE) ?: [] as $f) {
        if (!isset($used[basename($f)]) && filemtime($f) < time() - 86400) {
            @unlink($f);
        }
    }
}
