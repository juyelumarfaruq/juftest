<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/access.php';

$pdo = getDB();
$categoryId = max(0, (int)($_GET['id'] ?? 0));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;

if ($categoryId <= 0) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$stmt = $pdo->prepare("\n    SELECT c.id,c.name_bn,c.slug,c.theme_color,\n           COUNT(DISTINCT CASE WHEN b.status='published' THEN b.id END) AS book_count,\n           COUNT(DISTINCT CASE WHEN b.status='published' THEN b.author_id END) AS author_count\n    FROM categories c\n    LEFT JOIN books b ON b.category_id=c.id\n    WHERE c.id=?\n    GROUP BY c.id,c.name_bn,c.slug,c.theme_color\n    LIMIT 1\n");
$stmt->execute([$categoryId]);
$category = $stmt->fetch();
if (!$category) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$totalBooks = (int)$category['book_count'];
$totalPages = max(1, (int)ceil($totalBooks / $perPage));
if ($page > $totalPages && $totalBooks > 0) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}
$offset = ($page - 1) * $perPage;

$bookStmt = $pdo->prepare("\n    SELECT b.id,b.title_bn,b.genre_tag_bn,b.rating,b.theme_color,b.cover_image,b.is_audiobook,b.is_premium,b.price,b.currency,b.views_count,\n           a.name_bn AS author_name\n    FROM books b\n    JOIN authors a ON a.id=b.author_id\n    WHERE b.category_id=? AND b.status='published'\n    ORDER BY b.is_featured DESC,b.created_at DESC,b.id DESC\n    LIMIT {$perPage} OFFSET {$offset}\n");
$bookStmt->execute([$categoryId]);
$books = $bookStmt->fetchAll();

$categoryName = (string)$category['name_bn'];
$page_title = $categoryName . ' বই | JUFbook';
$meta_description = metaExcerpt($categoryName . ' বিভাগের নির্বাচিত বাংলা বই ও অডিওবুক পড়ুন এবং শুনুন JUFbook-এ। মোট ' . $totalBooks . 'টি প্রকাশিত বই।', 165);
$canonicalQuery = ['id' => $categoryId];
if ($page > 1) $canonicalQuery['page'] = $page;
$canonical_url = canonicalUrl('/category.php', $canonicalQuery);
$structured_data = [
    [
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        'name' => $categoryName . ' বই',
        'url' => $canonical_url,
        'inLanguage' => 'bn',
        'numberOfItems' => $totalBooks,
    ],
    [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'হোমপেজ', 'item' => canonicalUrl('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'বিভাগ', 'item' => canonicalUrl('/categories.php')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $categoryName, 'item' => canonicalUrl('/category.php', ['id' => $categoryId])],
        ],
    ],
];
require_once __DIR__ . '/includes/header.php';
$theme = normalizeThemeColor($category['theme_color'] ?? null, '#2B3D4F');
?>
<section class="category-archive-hero">
    <div>
        <div class="section-overline-label">— সাহিত্য বিভাগ —</div>
        <h1 class="page-section-title" style="margin:4px 0 0;"><?= sanitizeOutput($categoryName) ?></h1>
        <p>এই বিভাগে প্রকাশিত বই, লেখক ও অডিওবুক একসঙ্গে দেখুন।</p>
        <div class="category-archive-meta">
            <span><?= to_bengali_number($totalBooks) ?>টি বই</span>
            <span><?= to_bengali_number((int)$category['author_count']) ?> জন লেখক</span>
        </div>
    </div>
    <div class="category-archive-disc" style="--category-theme:<?= sanitizeOutput($theme) ?>;" aria-hidden="true"><?= sanitizeOutput(GraphicEngine::getFirstBengaliChar($categoryName)) ?></div>
</section>

<?php if (!$books): ?>
    <div class="category-empty">এই বিভাগে এখনও কোনো প্রকাশিত বই নেই।</div>
<?php else: ?>
    <section class="grid-5-col" aria-label="<?= sanitizeOutput($categoryName) ?> বিভাগের বই">
        <?php foreach ($books as $book): ?>
            <a href="<?= BASE_URL ?>/details.php?id=<?= (int)$book['id'] ?>" class="showcase-card-item anim-card">
                <?= GraphicEngine::renderBookCover(
                    (string)$book['title_bn'],
                    (string)$book['author_name'],
                    (string)($book['genre_tag_bn'] ?: $categoryName),
                    (string)normalizeThemeColor($book['theme_color'] ?? null, $theme),
                    (string)($book['cover_image'] ?? '')
                ) ?>
                <div class="book-under-meta">
                    <div class="book-under-title"><?= sanitizeOutput($book['title_bn']) ?></div>
                    <div class="book-under-author"><?= sanitizeOutput($book['author_name']) ?></div>
                    <div class="book-rating-gold" aria-label="রেটিং <?= sanitizeOutput((string)$book['rating']) ?>">★ <?= sanitizeOutput((string)$book['rating']) ?><?= !empty($book['is_audiobook']) ? ' · 🔊' : '' ?><?= !empty($book['is_premium']) ? ' · 🔒 ' . sanitizeOutput(jufPremiumPriceLabel($book)) : '' ?></div>
                </div>
            </a>
        <?php endforeach; ?>
    </section>

    <?php if ($totalPages > 1): ?>
        <nav class="category-pagination" aria-label="পৃষ্ঠা নির্বাচন">
            <?php if ($page > 1): ?><a href="?id=<?= $categoryId ?>&page=<?= $page - 1 ?>" rel="prev">‹</a><?php endif; ?>
            <?php
            $start = max(1, $page - 2);
            $end = min($totalPages, $page + 2);
            for ($i = $start; $i <= $end; $i++):
            ?>
                <?php if ($i === $page): ?><span class="active" aria-current="page"><?= to_bengali_number($i) ?></span><?php else: ?><a href="?id=<?= $categoryId ?>&page=<?= $i ?>"><?= to_bengali_number($i) ?></a><?php endif; ?>
            <?php endfor; ?>
            <?php if ($page < $totalPages): ?><a href="?id=<?= $categoryId ?>&page=<?= $page + 1 ?>" rel="next">›</a><?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
