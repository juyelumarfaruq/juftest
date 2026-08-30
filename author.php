<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/access.php';

$pdo = getDB();
if (is_logged_in()) { is_user_session_valid(); }
$authorId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($authorId <= 0) { require __DIR__ . '/404.php'; exit; }

$stmt = $pdo->prepare('SELECT * FROM authors WHERE id = ? LIMIT 1');
$stmt->execute([$authorId]);
$author = $stmt->fetch();
if (!$author) {
    http_response_code(404);
    $page_title = 'লেখক পাওয়া যায়নি | JUFbook';
    $meta_robots = 'noindex, nofollow';
    require_once __DIR__ . '/includes/header.php';
    echo '<div class="container" style="min-height:55vh;padding:70px 0;text-align:center;"><h1>লেখক পাওয়া যায়নি</h1><a href="authors.php" style="color:var(--accent-rust);font-weight:700;">সব লেখক দেখুন</a></div>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$followMessage = '';
$isFollowing = false;
$followerCount = 0;
$followFeatureReady = true;
$followCsrf = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['author_follow_action'])) {
    if (!is_logged_in()) {
        $followMessage = 'লেখককে অনুসরণ করতে আগে লগইন করুন।';
    } elseif (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $followMessage = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে।';
    } elseif (!sessionRateLimit('author_follow_' . $authorId, 12, 900)) {
        $followMessage = 'অল্প সময়ে অনেকবার পরিবর্তনের চেষ্টা হয়েছে। কিছুক্ষণ পরে আবার চেষ্টা করুন।';
    } else {
        $followAction = (string)($_POST['author_follow_action'] ?? 'follow');
        try {
            if ($followAction === 'unfollow') {
                $pdo->prepare('DELETE FROM user_author_follows WHERE user_id=? AND author_id=?')
                    ->execute([(int)$_SESSION['user_id'], $authorId]);
                $followMessage = 'লেখকটিকে আর অনুসরণ করছেন না।';
            } else {
                $pdo->prepare('INSERT IGNORE INTO user_author_follows (user_id,author_id) VALUES (?,?)')
                    ->execute([(int)$_SESSION['user_id'], $authorId]);
                $followMessage = 'লেখকটি এখন আপনার অনুসরণ তালিকায় আছে।';
            }
            unset($_SESSION['juf_notifications_synced']);
        } catch (Throwable $e) {
            error_log('Author follow update failed: ' . $e->getMessage());
            $followFeatureReady = false;
            $followMessage = 'অনুসরণ ফিচারটি এখন প্রস্তুত নয়। config/schema_update.sql প্রয়োগ করুন।';
        }
    }
}

try {
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM user_author_follows WHERE author_id=?');
    $countStmt->execute([$authorId]);
    $followerCount = (int)$countStmt->fetchColumn();
    if (is_logged_in()) {
        $followStateStmt = $pdo->prepare('SELECT 1 FROM user_author_follows WHERE user_id=? AND author_id=? LIMIT 1');
        $followStateStmt->execute([(int)$_SESSION['user_id'], $authorId]);
        $isFollowing = (bool)$followStateStmt->fetchColumn();
    }
} catch (Throwable $e) {
    $followFeatureReady = false;
    $followerCount = 0;
}

$booksStmt = $pdo->prepare(
    "SELECT b.id,b.title_bn,b.genre_tag_bn,b.theme_color,b.cover_image,b.rating,b.is_audiobook,b.is_premium,b.price,b.currency,c.name_bn AS category_name
     FROM books b
     LEFT JOIN categories c ON c.id=b.category_id
     WHERE b.author_id=? AND b.status='published'
     ORDER BY b.is_featured DESC,b.created_at DESC,b.id DESC"
);
$booksStmt->execute([$authorId]);
$books = $booksStmt->fetchAll();

$page_title = (string)$author['name_bn'] . ' | JUFbook';
$meta_description = metaExcerpt((string)($author['bio_bn'] ?? ($author['name_bn'] . ' - ' . ($author['designation_bn'] ?? 'লেখক ও সাহিত্যিক'))), 165);
$canonical_url = canonicalUrl('/author.php', ['id' => $authorId]);
$structured_data = ['@context'=>'https://schema.org','@type'=>'Person','name'=>(string)$author['name_bn'],'description'=>$meta_description,'url'=>$canonical_url];
require_once __DIR__ . '/includes/header.php';
?>

<div class="container" style="margin-top:42px;margin-bottom:72px;">
    <section style="background:#fff;border:1px solid #ECE5D8;border-radius:24px;padding:38px;display:flex;gap:34px;align-items:center;flex-wrap:wrap;">
        <div style="width:150px;height:150px;flex:0 0 150px;border-radius:50%;padding:5px;background:#F5EFE6;box-shadow:0 12px 32px rgba(38,31,26,.08);">
            <?= GraphicEngine::renderAuthorAvatar((string)$author['name_bn'], $author['photo'] ?? null) ?>
        </div>
        <div style="flex:1;min-width:260px;">
            <div class="section-overline-label">— লেখক পরিচিতি —</div>
            <h1 class="page-section-title" style="margin:4px 0 6px;"><?= sanitizeOutput($author['name_bn']) ?></h1>
            <p style="font-weight:600;color:#766C64;margin:0 0 18px;"><?= sanitizeOutput($author['designation_bn'] ?? 'লেখক ও সাহিত্যিক') ?></p>
            <?php if (!empty($author['bio_bn'])): ?>
                <p style="font-size:15.5px;line-height:1.85;color:#4D4741;margin:0;max-width:760px;white-space:pre-line;"><?= sanitizeOutput($author['bio_bn']) ?></p>
            <?php else: ?>
                <p style="font-size:15px;line-height:1.8;color:#777;margin:0;">এই লেখকের বিস্তারিত পরিচিতি এখনো যোগ করা হয়নি।</p>
            <?php endif; ?>
            <div style="display:flex;gap:9px;flex-wrap:wrap;margin-top:20px;">
                <span style="background:#F7F1EA;border:1px solid #E8DED2;border-radius:999px;padding:6px 12px;font-size:12px;font-weight:700;"><?= to_bengali_number(count($books)) ?> টি প্রকাশিত বই</span>
                <?php if (!empty($author['is_top_author'])): ?><span style="background:#F4E6E1;color:#9A3F26;border-radius:999px;padding:6px 12px;font-size:12px;font-weight:700;">নির্বাচিত লেখক</span><?php endif; ?>
                <?php if ($followFeatureReady): ?><span style="background:#F2F5F4;border:1px solid #DDE7E3;border-radius:999px;padding:6px 12px;font-size:12px;font-weight:700;color:#49645B;">◎ <?= to_bengali_number($followerCount) ?> অনুসরণকারী</span><?php endif; ?>
            </div>
            <div style="margin-top:15px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                <?php if (is_logged_in() && $followFeatureReady): ?>
                    <form method="POST" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($followCsrf) ?>">
                        <button type="submit" name="author_follow_action" value="<?= $isFollowing ? 'unfollow' : 'follow' ?>" class="btn-hero-cinematic-secondary" style="padding:9px 18px;cursor:pointer;border-width:1px;"><?= $isFollowing ? '✓ অনুসরণ করছেন' : '＋ লেখককে অনুসরণ করুন' ?></button>
                    </form>
                <?php elseif (!is_logged_in()): ?>
                    <a href="<?= BASE_URL ?>/login.php?redirect=<?= rawurlencode('author.php?id=' . $authorId) ?>" class="btn-hero-cinematic-secondary" style="padding:9px 18px;text-decoration:none;">＋ অনুসরণ করতে লগইন করুন</a>
                <?php endif; ?>
                <?php if ($followMessage !== ''): ?><span style="font-size:12px;color:var(--accent-rust);font-weight:700;"><?= sanitizeOutput($followMessage) ?></span><?php endif; ?>
            </div>
        </div>
    </section>

    <section style="margin-top:48px;">
        <div class="section-overline-label">— গ্রন্থসম্ভার —</div>
        <h2 class="page-section-title" style="margin:4px 0 24px;"><?= sanitizeOutput($author['name_bn']) ?>-এর বই</h2>

        <?php if (!$books): ?>
            <div style="background:#fff;border:1px solid #ECE5D8;border-radius:16px;padding:34px;text-align:center;color:#777;">এই লেখকের কোনো প্রকাশিত বই এখনো নেই।</div>
        <?php else: ?>
            <div class="grid-4-col">
                <?php foreach ($books as $book): ?>
                    <a href="<?= BASE_URL ?>/details.php?id=<?= (int)$book['id'] ?>" class="showcase-card-item anim-card" style="text-decoration:none;">
                        <?= GraphicEngine::renderBookCover(
                            (string)$book['title_bn'],
                            (string)$author['name_bn'],
                            (string)($book['genre_tag_bn'] ?: $book['category_name'] ?: 'বই'),
                            (string)$book['theme_color'],
                            (string)($book['cover_image'] ?? '')
                        ) ?>
                        <div class="book-under-meta">
                            <div class="book-under-title"><?= sanitizeOutput($book['title_bn']) ?></div>
                            <div class="book-under-author"><?= sanitizeOutput($book['genre_tag_bn'] ?? '') ?><?= !empty($book['is_audiobook']) ? ' • অডিওবুক' : '' ?></div>
                            <div class="book-rating-gold" aria-label="রেটিং <?= sanitizeOutput((string)$book['rating']) ?>">★ <?= sanitizeOutput((string)$book['rating']) ?><?= !empty($book['is_premium']) ? ' · 🔒 ' . sanitizeOutput(jufPremiumPriceLabel($book)) : '' ?></div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<style>
@media(max-width:850px){.grid-4-col{grid-template-columns:repeat(2,minmax(0,1fr));}}
@media(max-width:520px){.grid-4-col{grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;} }
</style>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
