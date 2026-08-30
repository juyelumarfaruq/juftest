<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDB();
$q = unicodeTrim(sanitizeInput($_GET['q'] ?? ''), 100, '');
$page = max(1, min(100000, (int)($_GET['page'] ?? 1)));
$perPage = 24;
$page_title = $q === '' ? 'সকল লেখক | JUFbook' : 'লেখক খুঁজুন | JUFbook';
$meta_description = 'JUFbook-এর বাংলা সাহিত্যিক ও লেখকদের পরিচিতি এবং তাঁদের প্রকাশিত বই দেখুন।';
$canonical_url = canonicalUrl('/authors.php', $page > 1 && $q === '' ? ['page' => $page] : []);
if ($q !== '') {
    $meta_robots = 'noindex, follow';
}
$structured_data = ['@context'=>'https://schema.org','@type'=>'CollectionPage','name'=>'JUFbook লেখকদের জগৎ','url'=>canonicalUrl('/authors.php'),'inLanguage'=>'bn'];

$where = $q !== '' ? 'WHERE a.name_bn LIKE :q_name OR a.designation_bn LIKE :q_designation' : '';
$params = $q !== '' ? ['q_name'=>'%' . $q . '%','q_designation'=>'%' . $q . '%'] : [];
$totalAuthors = 0;
$authors = [];
try {
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM authors a {$where}");
    $countStmt->execute($params);
    $totalAuthors = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalAuthors / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT a.id,a.name_bn,a.designation_bn,a.photo,a.is_top_author,
                   (SELECT COUNT(*) FROM books b WHERE b.author_id=a.id AND b.status='published') AS book_count,
                   (SELECT COUNT(*) FROM user_author_follows f WHERE f.author_id=a.id) AS follower_count
            FROM authors a {$where}
            ORDER BY a.is_top_author DESC,a.name_bn ASC,a.id ASC
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    if ($q !== '') {
        $stmt->bindValue(':q_name','%' . $q . '%',PDO::PARAM_STR);
        $stmt->bindValue(':q_designation','%' . $q . '%',PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $authors = $stmt->fetchAll();
} catch (Throwable $e) {
    // Compatibility fallback for an older database that has not yet received user_author_follows.
    try {
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM authors a {$where}");
        $countStmt->execute($params);
        $totalAuthors = (int)$countStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalAuthors / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;
        $sql = "SELECT a.id,a.name_bn,a.designation_bn,a.photo,a.is_top_author,
                       (SELECT COUNT(*) FROM books b WHERE b.author_id=a.id AND b.status='published') AS book_count,
                       0 AS follower_count
                FROM authors a {$where}
                ORDER BY a.is_top_author DESC,a.name_bn ASC,a.id ASC
                LIMIT :limit OFFSET :offset";
        $stmt = $pdo->prepare($sql);
        if ($q !== '') {
            $stmt->bindValue(':q_name','%' . $q . '%',PDO::PARAM_STR);
            $stmt->bindValue(':q_designation','%' . $q . '%',PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $authors = $stmt->fetchAll();
    } catch (Throwable $fallbackError) {
        $totalPages = 1;
        $authors = [];
    }
}

$canonical_url = canonicalUrl('/authors.php', $page > 1 && $q === '' ? ['page' => $page] : []);

$authorPageUrl = static function (int $target) use ($q): string {
    $params = ['page' => $target];
    if ($q !== '') $params['q'] = $q;
    return canonicalUrl('/authors.php', $params);
};

require_once __DIR__ . '/includes/header.php';
?>

<div class="container" style="min-height:65vh;margin-top:40px;margin-bottom:60px;">
    <section class="section-header" style="margin-bottom:30px;text-align:center;">
        <div class="section-overline-label">— লেখকদের জগৎ —</div>
        <h1 class="page-section-title" style="margin-top:4px;">আমাদের সকল লেখক</h1>
        <p style="max-width:620px;margin:10px auto 0;color:#777;line-height:1.7;">লেখকের প্রোফাইলে গিয়ে তাঁর প্রকাশিত বই, পরিচিতি এবং নির্বাচিত গ্রন্থসম্ভার দেখুন।</p>
        <form method="get" action="authors.php" role="search" style="max-width:560px;margin:22px auto 0;display:flex;gap:9px;">
            <label class="sr-only" for="author-search">লেখক খুঁজুন</label>
            <input id="author-search" type="search" name="q" maxlength="100" value="<?= sanitizeOutput($q) ?>" placeholder="লেখকের নাম বা পরিচয়..." style="flex:1;min-width:0;padding:12px 14px;border:1px solid #DED5C9;border-radius:10px;font-family:var(--font-ui);background:#fff;">
            <button type="submit" class="btn-hero-cinematic-primary" style="border:0;padding:12px 18px;cursor:pointer;">খুঁজুন</button>
        </form>
        <?php if ($q !== ''): ?><p style="margin:10px 0 0;color:#777;font-size:13px;">“<?= sanitizeOutput($q) ?>” — <?= to_bengali_number($totalAuthors) ?> জন পাওয়া গেছে · <a href="<?= BASE_URL ?>/authors.php" style="color:var(--accent-rust);">সব লেখক</a></p><?php endif; ?>
    </section>

    <?php if (empty($authors)): ?>
        <p style="color:var(--text-muted);font-family:var(--font-ui-system);text-align:center;">কোনো লেখকের প্রোফাইল পাওয়া যায়নি।</p>
    <?php else: ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(175px,1fr));gap:24px;text-align:center;">
            <?php foreach ($authors as $author): ?>
                <a href="<?= BASE_URL ?>/author.php?id=<?= (int)$author['id'] ?>" class="author-card" style="background:#fff;padding:24px 16px;border-radius:16px;border:1px solid #ECE5D8;box-shadow:0 4px 15px rgba(0,0,0,.02);text-decoration:none;color:inherit;transition:transform .2s ease,box-shadow .2s ease;">
                    <div style="width:82px;height:82px;margin:0 auto 13px;border-radius:50%;padding:3px;background:#F3ECE3;">
                        <?= GraphicEngine::renderAuthorAvatar((string)$author['name_bn'], $author['photo'] ?? null) ?>
                    </div>
                    <h4 style="font-size:15px;font-weight:700;color:#1C1917;font-family:var(--font-ui-system);margin:0 0 3px;"><?= sanitizeOutput($author['name_bn']) ?></h4>
                    <p style="font-size:12px;color:#777;font-family:var(--font-ui-system);margin:0 0 7px;"><?= sanitizeOutput($author['designation_bn'] ?? 'সাহিত্যিক') ?></p>
                    <span style="font-size:11px;color:var(--accent-rust);font-weight:700;"><?= to_bengali_number((int)$author['book_count']) ?> টি বই<?php if ((int)($author['follower_count'] ?? 0) > 0): ?> · <?= to_bengali_number((int)$author['follower_count']) ?> অনুসরণকারী<?php endif; ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="category-pagination" aria-label="Author pages">
                <?php if ($page > 1): ?><a href="<?= sanitizeOutput($authorPageUrl($page - 1)) ?>" rel="prev">‹ আগের</a><?php endif; ?>
                <?php $start=max(1,$page-2);$end=min($totalPages,$page+2); ?>
                <?php if ($start>1): ?><a href="<?= sanitizeOutput($authorPageUrl(1)) ?>">১</a><?php if ($start>2): ?><span aria-hidden="true">…</span><?php endif; ?><?php endif; ?>
                <?php for($p=$start;$p<=$end;$p++): ?>
                    <?php if($p===$page): ?><span class="active" aria-current="page"><?= to_bengali_number($p) ?></span><?php else: ?><a href="<?= sanitizeOutput($authorPageUrl($p)) ?>"><?= to_bengali_number($p) ?></a><?php endif; ?>
                <?php endfor; ?>
                <?php if($end<$totalPages): ?><?php if($end<$totalPages-1): ?><span aria-hidden="true">…</span><?php endif; ?><a href="<?= sanitizeOutput($authorPageUrl($totalPages)) ?>"><?= to_bengali_number($totalPages) ?></a><?php endif; ?>
                <?php if ($page < $totalPages): ?><a href="<?= sanitizeOutput($authorPageUrl($page + 1)) ?>" rel="next">পরের ›</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>
<style>.author-card:hover{transform:translateY(-4px);box-shadow:0 12px 28px rgba(35,29,25,.08)!important;}</style>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
