<?php
/**
 * VEXIL - serve a donor's profile photograph.
 *
 * Avatars are stored outside the web root, so this is the only way to reach
 * one. That is deliberate: a file nobody can request as a script cannot be
 * executed as one, whatever it contains.
 *
 * The only input is a user id. The file name comes from the database and is
 * pattern-checked again on the way out, so no part of the path is ever taken
 * from the request.
 *
 * Who may see what:
 *   - a donor may always see their own
 *   - staff may see any donor's, because they review applications
 *   - one donor may not see another's
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_login();

$me   = current_user();
$want = (int) query('u', 0);
if ($want <= 0) {
    $want = (int) $me['id'];
}

if ($want !== (int) $me["id"] && !is_admin()) {
    http_response_code(403);
    exit;
}

$user = one('SELECT * FROM users WHERE id = ? LIMIT 1', array($want));
$path = $user ? avatar_file($user) : '';

if ($path === '') {
    // No picture. 404 rather than a placeholder image, so the page can decide
    // what to show instead and a broken link is never mistaken for a photo.
    http_response_code(404);
    exit;
}

$types = array(
    'jpg'  => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
);
$ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = isset($types[$ext]) ? $types[$ext] : 'application/octet-stream';

$mtime = (int) @filemtime($path);
$etag  = '"' . md5($path . $mtime) . '"';

// Private: an avatar is personal data, so it must not sit in a shared cache.
header('Content-Type: ' . $mime);
header('Content-Length: ' . (int) @filesize($path));
header('Content-Disposition: inline; filename="avatar.' . $ext . '"');
header('Cache-Control: private, max-age=604800');
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');

// The URL carries the file's timestamp, so an unchanged picture need not be
// sent again.
if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
    http_response_code(304);
    exit;
}

readfile($path);
