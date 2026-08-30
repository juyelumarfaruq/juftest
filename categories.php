<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDB();
$categories = [];
try {
    $stmt = $pdo->query("\n        SELECT c.id,c.name_bn,c.slug,c.theme_color,\n               COUNT(DISTINCT b.id) AS book_count,\n               COUNT(DISTINCT b.author_id) AS author_count\n        FROM categories c\n        LEFT JOIN books b ON b.category_id=c.id AND b.status='published'\n        GROUP BY c.id,c.name_bn,c.slug,c.theme_color\n        ORDER BY book_count DESC,c.name_bn ASC\n    ");
    $categories = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('Public categories failed: ' . $e->getMessage());
}

$totalBooks = array_sum(array_map(static fn(array $row): int => (int)$row['book_count'], $categories));
$page_title = 'সাহিত্য বিভাগ | JUFbook';
$meta_description = 'JUFbook-এর বাংলা বই ও অডিওবুক বিভাগগুলো ঘুরে দেখুন—উপন্যাস, কবিতা, গল্প, প্রবন্ধ, ইতিহাসসহ বিভিন্ন সাহিত্যধারা।';
$canonical_url = canonicalUrl('/categories.php');
$structured_data = [
    '@context' => 'https://schema.org',
    '@type' => 'CollectionPage',
    'name' => 'JUFbook সাহিত্য বিভাগ',
    'url' => $canonical_url,
    'inLanguage' => 'bn',
    'numberOfItems' => count($categories),
];
require_once __DIR__ . '/includes/header.php';
?>
<section class="category-index-hero">
    <div class="section-overline-label">— সাহিত্যভাণ্ডার —</div>
    <h1 class="page-section-title" style="margin:4px 0 0;">বিভাগ ধরে বই খুঁজুন</h1>
    <p><?= to_bengali_number($totalBooks) ?>টি প্রকাশিত বইকে বিষয় ও সাহিত্যধারা অনুযায়ী সাজানো হয়েছে। আপনার পছন্দের বিভাগ থেকে পড়া বা শোনা শুরু করুন।</p>
</section>

<?php if (!$categories): ?>
    <div class="category-empty">এখনও কোনো সাহিত্য বিভাগ তৈরি করা হয়নি।</div>
<?php else: ?>
    <section class="category-index-grid" aria-label="সাহিত্য বিভাগসমূহ">
        <?php foreach ($categories as $category):
            $theme = normalizeThemeColor($category['theme_color'] ?? null, '#2B3D4F');
        ?>
            <a class="category-index-card anim-card" href="<?= BASE_URL ?>/category.php?id=<?= (int)$category['id'] ?>" style="--category-theme:<?= sanitizeOutput($theme) ?>;">
                <h2><?= sanitizeOutput($category['name_bn']) ?></h2>
                <p><?= to_bengali_number((int)$category['author_count']) ?> জন লেখক</p>
                <span class="category-card-count"><?= to_bengali_number((int)$category['book_count']) ?>টি বই</span>
            </a>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
