<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/access.php';
require_once __DIR__ . '/helpers/media_upload.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

$pdo = getDB();
if (is_logged_in()) { is_user_session_valid(); }
if (is_admin_logged_in()) { is_admin_session_valid(); }

$bookAudioId = isset($_GET['book_audio']) ? (int)$_GET['book_audio'] : 0;
$chapterAudioId = isset($_GET['chapter_audio']) ? (int)$_GET['chapter_audio'] : 0;
if (($bookAudioId > 0) === ($chapterAudioId > 0)) {
    http_response_code(404);
    exit;
}

$source = '';
$premium = false;
$allowed = false;

if ($bookAudioId > 0) {
    $stmt = $pdo->prepare("SELECT id,is_premium,status,audio_file_url FROM books WHERE id=? AND status='published' AND is_audiobook=1 LIMIT 1");
    $stmt->execute([$bookAudioId]);
    $book = $stmt->fetch();
    if (!$book) { http_response_code(404); exit; }
    $source = (string)($book['audio_file_url'] ?? '');
    $premium = jufBookIsPremium($book);
    $allowed = jufUserHasBookAccess($pdo, $bookAudioId, null, $book);
} else {
    $stmt = $pdo->prepare(
        "SELECT c.id,c.book_id,c.chapter_number,c.audio_file_url,c.status AS chapter_status,
                b.id AS id,b.is_premium,b.status
         FROM chapters c JOIN books b ON b.id=c.book_id
         WHERE c.id=? AND c.status='published' AND b.status='published' LIMIT 1"
    );
    $stmt->execute([$chapterAudioId]);
    $row = $stmt->fetch();
    if (!$row) { http_response_code(404); exit; }
    $source = (string)($row['audio_file_url'] ?? '');
    $premium = jufBookIsPremium($row);
    $allowed = jufUserCanReadChapter($pdo, $row, $chapterAudioId);
}

if (!$allowed) {
    http_response_code(403);
    header('Cache-Control: no-store, private');
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Premium access required.';
    exit;
}
if (!jufIsManagedUploadPath($source, 'uploads/audio')) {
    http_response_code(404);
    exit;
}

$root = realpath(__DIR__ . '/uploads/audio');
$file = realpath(__DIR__ . '/' . $source);
if ($root === false || $file === false || !is_file($file) || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
    http_response_code(404);
    exit;
}

$size = filesize($file);
if ($size === false || $size <= 0) {
    http_response_code(404);
    exit;
}

$mime = 'application/octet-stream';
if (class_exists('finfo')) {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detected = $finfo->file($file);
    if (is_string($detected) && str_starts_with($detected, 'audio/')) {
        $mime = $detected;
    }
}
if ($mime === 'application/octet-stream') {
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $mime = match ($ext) {
        'mp3' => 'audio/mpeg',
        'm4a' => 'audio/mp4',
        'aac' => 'audio/aac',
        'ogg' => 'audio/ogg',
        'wav' => 'audio/wav',
        default => 'application/octet-stream',
    };
}

$start = 0;
$end = $size - 1;
$status = 200;
$range = trim((string)($_SERVER['HTTP_RANGE'] ?? ''));
if ($range !== '') {
    if (!preg_match('/^bytes=(\d*)-(\d*)$/', $range, $m)) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    if ($m[1] === '' && $m[2] === '') {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    if ($m[1] === '') {
        $suffix = max(1, (int)$m[2]);
        $start = max(0, $size - $suffix);
    } else {
        $start = (int)$m[1];
        if ($m[2] !== '') { $end = (int)$m[2]; }
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    $end = min($end, $size - 1);
    $status = 206;
}

$length = $end - $start + 1;
http_response_code($status);
header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');
header('Content-Length: ' . $length);
$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
header('Content-Disposition: inline; filename="audio.' . $ext . '"');
header('X-Content-Type-Options: nosniff');
header($premium ? 'Cache-Control: no-store, private' : 'Cache-Control: private, max-age=3600');
if ($status === 206) {
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    exit;
}

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
$fh = fopen($file, 'rb');
if ($fh === false) { exit; }
fseek($fh, $start);
$remaining = $length;
while ($remaining > 0 && !feof($fh)) {
    $chunk = fread($fh, min(1024 * 256, $remaining));
    if ($chunk === false || $chunk === '') { break; }
    echo $chunk;
    $remaining -= strlen($chunk);
    if (function_exists('fastcgi_finish_request')) {
        // Do not call fastcgi_finish_request here; it would terminate streaming.
    }
    flush();
}
fclose($fh);
exit;
