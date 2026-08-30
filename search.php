<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/access.php';

$pdo = getDB();
$search_query = unicodeTrim(sanitizeInput($_GET['q'] ?? ''), 100, '');
$page = max(1, min(100000, (int)($_GET['page'] ?? 1)));
$perPage = 20;
$page_title = 'বই খুঁজুন | JUFbook';
$meta_description = 'বইয়ের নাম, লেখক, ক্যাটাগরি বা জনরা দিয়ে JUFbook লাইব্রেরি খুঁজুন।';
$canonical_url = canonicalUrl('/search.php');
$meta_robots = 'noindex, follow';

$books = [];
$totalResults = 0;
$totalPages = 1;
if ($search_query !== '') {
    $like = '%' . $search_query . '%';
    $where = "b.status='published' AND (b.title_bn LIKE :q_title OR a.name_bn LIKE :q_author OR c.name_bn LIKE :q_category OR b.genre_tag_bn LIKE :q_genre)";

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM books b JOIN categories c ON b.category_id=c.id JOIN authors a ON b.author_id=a.id WHERE {$where}");
    $countStmt->execute(['q_title'=>$like,'q_author'=>$like,'q_category'=>$like,'q_genre'=>$like]);
    $totalResults = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalResults / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT b.id,b.title_bn,b.genre_tag_bn,b.rating,b.theme_color,b.cover_image,b.is_premium,b.price,b.currency,
                   c.name_bn AS category_name,a.name_bn AS author_name
            FROM books b
            JOIN categories c ON b.category_id=c.id
            JOIN authors a ON b.author_id=a.id
            WHERE {$where}
            ORDER BY b.is_featured DESC,b.created_at DESC,b.id DESC
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':q_title',$like,PDO::PARAM_STR);
    $stmt->bindValue(':q_author',$like,PDO::PARAM_STR);
    $stmt->bindValue(':q_category',$like,PDO::PARAM_STR);
    $stmt->bindValue(':q_genre',$like,PDO::PARAM_STR);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $books = $stmt->fetchAll();
}

$searchPageUrl = static function (int $target) use ($search_query): string {
    return canonicalUrl('/search.php', ['q' => $search_query, 'page' => $target]);
};

require_once __DIR__ . '/includes/header.php';
?>
<div class="container" style="min-height:60vh;margin-top:50px;margin-bottom:50px;">
    <section class="section-header" style="text-align:center;margin-bottom:40px;">
        <h1 class="page-section-title">আপনার পছন্দের বই খুঁজুন</h1>
        <form method="GET" action="search.php" class="juf-live-search" data-suggest-url="<?= BASE_URL ?>/api/search_suggest.php" role="search" style="max-width:650px;margin:30px auto;display:flex;gap:10px;position:relative;">
            <label class="sr-only" for="library-search-page">বই, লেখক বা ক্যাটাগরি লিখুন</label>
            <input id="library-search-page" type="search" name="q" maxlength="100" value="<?= sanitizeOutput($search_query) ?>" placeholder="বইয়ের নাম, লেখক বা ক্যাটাগরি লিখুন..." required autocomplete="off" aria-autocomplete="list" aria-controls="search-page-suggestions" aria-expanded="false" style="flex:1;min-width:0;padding:15px;border:1px solid #DED5C9;border-radius:10px;font-family:var(--font-ui);font-size:16px;background:#fff;">
            <button type="submit" class="btn-hero-cinematic-primary" style="padding:15px 30px;border:0;cursor:pointer;">খুঁজুন</button>
            <div id="search-page-suggestions" class="juf-search-suggestions" role="listbox" hidden></div>
        </form>
    </section>

    <?php if ($search_query !== ''): ?>
        <div class="section-overline-label" style="margin-bottom:20px;">
            “<?= sanitizeOutput($search_query) ?>” এর জন্য <?= to_bengali_number($totalResults) ?> টি ফলাফল পাওয়া গেছে
        </div>

        <?php if (!$books): ?>
            <div style="background:#fff;padding:40px;border-radius:12px;text-align:center;color:var(--text-muted);border:1px solid #ECE5D8;">
                কোনো বই পাওয়া যায়নি। অন্য নাম দিয়ে চেষ্টা করুন।
            </div>
        <?php else: ?>
            <div class="grid-4-col">
                <?php foreach ($books as $book): ?>
                    <a href="<?= BASE_URL ?>/details.php?id=<?= (int)$book['id'] ?>" class="showcase-card-item anim-card" style="text-decoration:none;">
                        <?= GraphicEngine::renderBookCover(
                            (string)$book['title_bn'],
                            (string)$book['author_name'],
                            (string)($book['genre_tag_bn'] ?: $book['category_name']),
                            (string)$book['theme_color'],
                            (string)($book['cover_image'] ?? '')
                        ) ?>
                        <div class="book-under-meta">
                            <div class="book-under-title"><?= sanitizeOutput($book['title_bn']) ?></div>
                            <div class="book-under-author"><?= sanitizeOutput($book['author_name']) ?></div>
                            <div class="book-rating-gold" aria-label="রেটিং <?= sanitizeOutput((string)$book['rating']) ?>">★ <?= sanitizeOutput((string)$book['rating']) ?><?= !empty($book['is_premium']) ? ' · 🔒 ' . sanitizeOutput(jufPremiumPriceLabel($book)) : '' ?></div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="category-pagination" aria-label="Search results pages">
                    <?php if ($page > 1): ?><a href="<?= sanitizeOutput($searchPageUrl($page - 1)) ?>" rel="prev">‹ আগের</a><?php endif; ?>
                    <?php
                    $start = max(1, $page - 2);
                    $end = min($totalPages, $page + 2);
                    if ($start > 1): ?>
                        <a href="<?= sanitizeOutput($searchPageUrl(1)) ?>">১</a>
                        <?php if ($start > 2): ?><span aria-hidden="true">…</span><?php endif; ?>
                    <?php endif; ?>
                    <?php for ($p = $start; $p <= $end; $p++): ?>
                        <?php if ($p === $page): ?><span class="active" aria-current="page"><?= to_bengali_number($p) ?></span><?php else: ?><a href="<?= sanitizeOutput($searchPageUrl($p)) ?>"><?= to_bengali_number($p) ?></a><?php endif; ?>
                    <?php endfor; ?>
                    <?php if ($end < $totalPages): ?>
                        <?php if ($end < $totalPages - 1): ?><span aria-hidden="true">…</span><?php endif; ?>
                        <a href="<?= sanitizeOutput($searchPageUrl($totalPages)) ?>"><?= to_bengali_number($totalPages) ?></a>
                    <?php endif; ?>
                    <?php if ($page < $totalPages): ?><a href="<?= sanitizeOutput($searchPageUrl($page + 1)) ?>" rel="next">পরের ›</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
