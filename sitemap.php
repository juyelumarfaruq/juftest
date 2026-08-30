<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDB();
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=1800');
header('X-Content-Type-Options: nosniff');

$xmlEscape = static fn(string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
$emitUrl = static function (string $loc, ?string $lastmod, string $changefreq, string $priority) use ($xmlEscape): void {
    echo "  <url>\n";
    echo '    <loc>' . $xmlEscape($loc) . "</loc>\n";
    if ($lastmod) echo '    <lastmod>' . $xmlEscape($lastmod) . "</lastmod>\n";
    echo '    <changefreq>' . $xmlEscape($changefreq) . "</changefreq>\n";
    echo '    <priority>' . $xmlEscape($priority) . "</priority>\n";
    echo "  </url>\n";
};
$toDate = static function (?string $stamp): ?string {
    if (!$stamp) return null;
    $time = strtotime($stamp);
    return $time === false ? null : date('Y-m-d', $time);
};

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

foreach ([
    [canonicalUrl('/'), null, 'daily', '1.0'],
    [canonicalUrl('/authors.php'), null, 'weekly', '0.8'],
    [canonicalUrl('/categories.php'), null, 'weekly', '0.8'],
    [canonicalUrl('/audiobooks.php'), null, 'weekly', '0.9'],
    [canonicalUrl('/contact.php'), null, 'yearly', '0.4'],
    [canonicalUrl('/privacy.php'), null, 'yearly', '0.3'],
    [canonicalUrl('/disclaimer.php'), null, 'yearly', '0.3'],
] as [$loc,$lastmod,$freq,$priority]) {
    $emitUrl($loc,$lastmod,$freq,$priority);
}

try {
    $stmt=$pdo->query("SELECT id,created_at FROM categories ORDER BY id DESC");
    while($row=$stmt->fetch()) $emitUrl(canonicalUrl('/category.php',['id'=>(int)$row['id']]),$toDate((string)$row['created_at']),'weekly','0.8');
} catch(Throwable $e){ error_log('Sitemap categories failed: '.$e->getMessage()); }

try {
    $stmt=$pdo->query("SELECT id,created_at FROM authors ORDER BY id DESC");
    while($row=$stmt->fetch()) $emitUrl(canonicalUrl('/author.php',['id'=>(int)$row['id']]),$toDate((string)$row['created_at']),'monthly','0.8');
} catch(Throwable $e){ error_log('Sitemap authors failed: '.$e->getMessage()); }

try {
    $stmt=$pdo->query("SELECT id,created_at,updated_at,is_audiobook FROM books WHERE status='published' ORDER BY id DESC");
    while($row=$stmt->fetch()) {
        $lastmod=$toDate((string)($row['updated_at'] ?: $row['created_at']));
        $emitUrl(canonicalUrl('/details.php',['id'=>(int)$row['id']]),$lastmod,'weekly','0.9');
        if(!empty($row['is_audiobook'])) $emitUrl(canonicalUrl('/audiobook.php',['id'=>(int)$row['id']]),$lastmod,'weekly','0.9');
    }
} catch(Throwable $e){ error_log('Sitemap books failed: '.$e->getMessage()); }

try {
    $stmt=$pdo->query("SELECT c.id,c.book_id,c.updated_at FROM chapters c JOIN books b ON b.id=c.book_id WHERE c.status='published' AND b.status='published' ORDER BY c.id DESC");
    while($row=$stmt->fetch()) $emitUrl(canonicalUrl('/read.php',['book'=>(int)$row['book_id'],'chapter'=>(int)$row['id']]),$toDate((string)$row['updated_at']),'monthly','0.6');
} catch(Throwable $e){ error_log('Sitemap chapters failed: '.$e->getMessage()); }

echo '</urlset>';
