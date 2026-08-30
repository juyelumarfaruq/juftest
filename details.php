<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/access.php';

$pdo = getDB();
if (is_logged_in()) { is_user_session_valid(); } // V7 session revocation/account-status enforcement
$book_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($book_id <= 0) { require __DIR__ . '/404.php'; exit; }

$stmt = $pdo->prepare("
    SELECT b.*, a.name_bn AS author_name, c.name_bn AS category_name 
    FROM books b 
    LEFT JOIN authors a ON b.author_id = a.id 
    LEFT JOIN categories c ON b.category_id = c.id 
    WHERE b.id = :id AND b.status = 'published' LIMIT 1
");
$stmt->execute(['id' => $book_id]);
$book = $stmt->fetch();

if (!$book) { require __DIR__ . '/404.php'; exit; }

// কেবল বৈধ বইয়ের normal page-load (GET) view গণনা করা হয়; form POST view নয়।
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    incrementBookView($pdo, $book_id);
}

// ব্যক্তিগত বুকশেলফ স্টেট এবং টগল।
$shelfMessage = '';
$isOnShelf = false;
if (!empty($_SESSION['user_id'])) {
    $shelfUserId = (int)$_SESSION['user_id'];
    try {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_shelf'])) {
            if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
                $shelfMessage = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে।';
            } else {
                $stateStmt = $pdo->prepare('SELECT id FROM user_bookshelf WHERE user_id=? AND book_id=? LIMIT 1');
                $stateStmt->execute([$shelfUserId, $book_id]);
                $existingShelfId = (int)($stateStmt->fetchColumn() ?: 0);
                if ($existingShelfId > 0) {
                    $pdo->prepare('DELETE FROM user_bookshelf WHERE user_id=? AND book_id=?')->execute([$shelfUserId, $book_id]);
                    $shelfMessage = 'বইটি বুকশেলফ থেকে সরানো হয়েছে।';
                } else {
                    $pdo->prepare('INSERT IGNORE INTO user_bookshelf (user_id,book_id) VALUES (?,?)')->execute([$shelfUserId, $book_id]);
                    $shelfMessage = 'বইটি আপনার বুকশেলফে যোগ হয়েছে।';
                }
            }
        }

        $stateStmt = $pdo->prepare('SELECT 1 FROM user_bookshelf WHERE user_id=? AND book_id=? LIMIT 1');
        $stateStmt->execute([$shelfUserId, $book_id]);
        $isOnShelf = (bool)$stateStmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('Bookshelf state failed: ' . $e->getMessage());
        $shelfMessage = 'বুকশেলফ এখন আপডেট করা যাচ্ছে না।';
    }
}

// পাঠকের ১–৫ তারকা রেটিং। একই ব্যবহারকারী একই বইয়ে নিজের রেটিং আপডেট করতে পারেন।
$ratingMessage = '';
$userRating = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_rating'])) {
    if (empty($_SESSION['user_id'])) {
        $ratingMessage = 'রেটিং দিতে আগে লগইন করুন।';
    } elseif (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $ratingMessage = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে।';
    } elseif (!sessionRateLimit('book_rating_submit_' . $book_id, 10, 1800)) {
        $ratingMessage = 'অল্প সময়ে অনেকবার রেটিং পরিবর্তন করা হয়েছে। কিছুক্ষণ পরে আবার চেষ্টা করুন।';
    } else {
        $submittedRating = (int)($_POST['rating'] ?? 0);
        if ($submittedRating < 1 || $submittedRating > 5) {
            $ratingMessage = '১ থেকে ৫ তারকার মধ্যে একটি রেটিং নির্বাচন করুন।';
        } else {
            try {
                $pdo->beginTransaction();
                $ratingStmt = $pdo->prepare(
                    'INSERT INTO ratings (book_id,user_id,rating) VALUES (?,?,?) '
                    . 'ON DUPLICATE KEY UPDATE rating=VALUES(rating), created_at=CURRENT_TIMESTAMP'
                );
                $ratingStmt->execute([$book_id, (int)$_SESSION['user_id'], $submittedRating]);

                // books.rating হলো public listing-এর দ্রুত cache; real source ratings table।
                $avgStmt = $pdo->prepare('SELECT ROUND(AVG(rating),1) FROM ratings WHERE book_id=?');
                $avgStmt->execute([$book_id]);
                $newAverage = (float)($avgStmt->fetchColumn() ?: $submittedRating);
                $pdo->prepare('UPDATE books SET rating=? WHERE id=?')->execute([$newAverage, $book_id]);
                $pdo->commit();
                $book['rating'] = number_format($newAverage, 1, '.', '');
                $userRating = $submittedRating;
                $ratingMessage = 'আপনার রেটিং সংরক্ষিত হয়েছে।';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Book rating save failed: ' . $e->getMessage());
                $ratingMessage = 'রেটিং এখন সংরক্ষণ করা যাচ্ছে না।';
            }
        }
    }
}

if (!empty($_SESSION['user_id']) && $userRating === 0) {
    try {
        $myRatingStmt = $pdo->prepare('SELECT rating FROM ratings WHERE book_id=? AND user_id=? LIMIT 1');
        $myRatingStmt->execute([$book_id, (int)$_SESSION['user_id']]);
        $userRating = (int)($myRatingStmt->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        error_log('Book user rating lookup failed: ' . $e->getMessage());
    }
}

// Public rating summary এবং approved reviews।
$ratingAverage = (float)($book['rating'] ?? 5.0);
$ratingCount = 0;
$ratingDistribution = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
$approvedReviews = [];
$approvedReviewCount = 0;
try {
    $summaryStmt = $pdo->prepare('SELECT ROUND(AVG(rating),1) AS avg_rating, COUNT(*) AS rating_count FROM ratings WHERE book_id=?');
    $summaryStmt->execute([$book_id]);
    $summary = $summaryStmt->fetch() ?: [];
    $ratingCount = (int)($summary['rating_count'] ?? 0);
    if ($ratingCount > 0) {
        $ratingAverage = (float)$summary['avg_rating'];
    }

    $distributionStmt = $pdo->prepare('SELECT rating,COUNT(*) AS total FROM ratings WHERE book_id=? GROUP BY rating');
    $distributionStmt->execute([$book_id]);
    foreach ($distributionStmt->fetchAll() as $row) {
        $star = (int)$row['rating'];
        if (isset($ratingDistribution[$star])) {
            $ratingDistribution[$star] = (int)$row['total'];
        }
    }

    $reviewCountStmt = $pdo->prepare("SELECT COUNT(*) FROM reviews WHERE book_id=? AND status='approved'");
    $reviewCountStmt->execute([$book_id]);
    $approvedReviewCount = (int)$reviewCountStmt->fetchColumn();

    $approvedStmt = $pdo->prepare(
        "SELECT reviewer_name_bn,reviewer_location_bn,review_text_bn,created_at FROM reviews "
        . "WHERE book_id=? AND status='approved' ORDER BY created_at DESC,id DESC LIMIT 8"
    );
    $approvedStmt->execute([$book_id]);
    $approvedReviews = $approvedStmt->fetchAll();
} catch (Throwable $e) {
    error_log('Book community summary failed: ' . $e->getMessage());
}

// ইউজার রিভিউ সাবমিশন প্রসেস
$rev_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $rev_msg = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে!';
    } elseif (!sessionRateLimit('book_review_submit', 4, 1800)) {
        $rev_msg = 'অল্প সময়ে অনেক মতামত পাঠানোর চেষ্টা হয়েছে। কিছুক্ষণ পরে আবার চেষ্টা করুন।';
    } else {
        $u_name = sanitizeInput($_POST['reviewer_name'] ?? 'পাঠক');
        $u_rev  = sanitizeInput($_POST['review_text'] ?? '');
        $u_loc  = sanitizeInput($_POST['reviewer_location'] ?? '');
        $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

        if ($u_rev !== '' && unicodeLength($u_rev) <= 3000) {
            try {
                $revStmt = $pdo->prepare("INSERT INTO reviews (book_id, user_id, reviewer_name_bn, reviewer_location_bn, review_text_bn, status) VALUES (?, ?, ?, ?, ?, 'pending')");
                $revStmt->execute([$book_id, $userId, $u_name, $u_loc, $u_rev]);
                $rev_msg = 'ধন্যবাদ! আপনার মতামত মডারেশনের জন্য পাঠানো হয়েছে।';
            } catch (Throwable $e) {
                error_log('Review submission failed: ' . $e->getMessage());
                $rev_msg = 'প্রতিক্রিয়া সংরক্ষণে সমস্যা হয়েছে!';
            }
        } elseif ($u_rev !== '') {
            $rev_msg = 'মতামতটি সর্বোচ্চ ৩০০০ অক্ষরের মধ্যে লিখুন।';
        }
    }
}

$chap_stmt = $pdo->prepare("SELECT id, chapter_title_bn, chapter_number FROM chapters WHERE book_id = :bid AND status = 'published' ORDER BY chapter_number ASC");
$chap_stmt->execute(['bid' => $book['id']]);
$chapters = $chap_stmt->fetchAll();

$isPremiumBook = jufBookIsPremium($book);
$hasFullBookAccess = jufUserHasBookAccess($pdo, $book_id, null, $book);
$freeChapterLimit = jufFreeChapterLimit($pdo);

$continueChapterId = !empty($chapters) ? (int)$chapters[0]['id'] : 0;
$continueLabel = 'পড়া শুরু করুন';
if (!empty($_SESSION['user_id']) && $continueChapterId > 0) {
    try {
        $historyStmt = $pdo->prepare(
            "SELECT rh.last_chapter_id FROM reading_history rh JOIN chapters c ON c.id=rh.last_chapter_id WHERE rh.user_id=? AND rh.book_id=? AND c.status='published' LIMIT 1"
        );
        $historyStmt->execute([(int)$_SESSION['user_id'], $book_id]);
        $lastChapter = (int)($historyStmt->fetchColumn() ?: 0);
        if ($lastChapter > 0) {
            $continueChapterId = $lastChapter;
            $continueLabel = 'পড়া চালিয়ে যান';
        }
    } catch (Throwable $e) {
        error_log('Continue-reading lookup failed: ' . $e->getMessage());
    }
}
if ($isPremiumBook && !$hasFullBookAccess) {
    if ($freeChapterLimit > 0 && !empty($chapters)) {
        $continueChapterId = (int)$chapters[0]['id'];
        $continueLabel = 'ফ্রি প্রিভিউ পড়ুন';
    } else {
        $continueChapterId = 0;
        $continueLabel = 'Premium access প্রয়োজন';
    }
}

$csrf_token = generateCSRFToken();
$page_title = (string)$book['title_bn'] . ' — ' . (string)$book['author_name'] . ' | JUFbook';
$meta_description = metaExcerpt((string)($book['short_desc_bn'] ?? ($book['title_bn'] . ' — ' . $book['author_name'])), 165);
$canonical_url = canonicalUrl('/details.php', ['id' => $book_id]);
$og_type = 'book';
$og_image = publicUrl((string)($book['cover_image'] ?? ''), 'assets/images/logo.png');
$structured_data = [
    '@context' => 'https://schema.org', '@type' => 'Book', 'name' => (string)$book['title_bn'], 'url' => $canonical_url,
    'inLanguage' => 'bn', 'author' => ['@type' => 'Person', 'name' => (string)($book['author_name'] ?? '')],
    'genre' => (string)($book['genre_tag_bn'] ?? $book['category_name'] ?? ''),
    'description' => $meta_description, 'image' => $og_image,
    'isAccessibleForFree' => !$isPremiumBook,
];
if ($ratingCount > 0) {
    $structured_data['aggregateRating'] = [
        '@type' => 'AggregateRating',
        'ratingValue' => number_format($ratingAverage, 1, '.', ''),
        'ratingCount' => $ratingCount,
        'bestRating' => '5',
        'worstRating' => '1',
    ];
}
if ($approvedReviewCount > 0) {
    $structured_data['review'] = array_map(static function (array $review): array {
        return [
            '@type' => 'Review',
            'author' => ['@type' => 'Person', 'name' => (string)($review['reviewer_name_bn'] ?: 'পাঠক')],
            'datePublished' => date('Y-m-d', strtotime((string)$review['created_at'])),
            'reviewBody' => metaExcerpt((string)$review['review_text_bn'], 500),
        ];
    }, array_slice($approvedReviews, 0, 3));
}
require_once __DIR__ . '/includes/header.php';
?>

<div class="container book-details-page" style="margin-top: 40px; margin-bottom: 70px;">
    <div class="book-details-hero" style="display: flex; flex-wrap: wrap; gap: 45px; background: #FFFFFF; padding: 40px; border-radius: 24px; border: 1px solid #ECE5D8;">
        
        <!-- 2D Cover Rendering -->
        <div class="book-details-cover" style="flex: 0 0 240px; max-width: 260px;">
            <?= GraphicEngine::renderBookCover($book['title_bn'], $book['author_name'], $book['genre_tag_bn'] ?? 'উপন্যাস', $book['theme_color'], $book['cover_image'] ?? null); ?>
        </div>
        
        <!-- Info -->
        <div class="book-details-info" style="flex: 1; min-width: 300px;">
            <div class="section-overline-label">— <?= sanitizeOutput($book['genre_tag_bn'] ?? 'উপন্যাস'); ?> —</div>
            <h1 class="page-section-title" style="margin: 4px 0 6px;"><?= sanitizeOutput($book['title_bn']); ?></h1>
            <h3 style="font-family: var(--font-ui-system); font-weight: 500; color: var(--text-muted); font-size: 18px; margin-bottom: 18px;">লেখক: <a href="author.php?id=<?= (int)$book['author_id'] ?>" style="color:inherit;text-decoration:none;border-bottom:1px solid rgba(186,78,44,.3);"><?= sanitizeOutput($book['author_name']); ?></a></h3>
            
            <p style="font-size: 14.5px; color: #555; line-height: 1.7; margin-bottom: 20px;">
                <?= sanitizeOutput($book['short_desc_bn'] ?? 'বাঙালির অমর সাহিত্য সম্ভারের এক কালজয়ী সৃষ্টি। ক্লাসিক সাহিত্য পাঠের প্রিমিয়াম ডিজিটাল অভিজ্ঞতা উপভোগ করুন।'); ?>
            </p>

            <div class="book-details-meta" style="margin-bottom: 24px; display: flex; gap: 10px; align-items: center;">
                <?php if (!empty($book['is_audiobook'])): ?>
                    <span style="background: #0077B6; color: #fff; padding: 4px 14px; border-radius: 999px; font-size: 12px; font-weight: 600;">🔊 অডিওবুক (<?= sanitizeOutput($book['audio_duration_bn'] ?? '৪৫ মি.'); ?>)</span>
                <?php endif; ?>
                <?php if ($isPremiumBook): ?>
                    <span style="background:#2E2824;color:#FFF7E8;padding:4px 14px;border-radius:999px;font-size:12px;font-weight:700;">🔒 Premium · <?= sanitizeOutput(jufPremiumPriceLabel($book)) ?></span>
                    <span style="color:<?= $hasFullBookAccess ? '#1F6E3B' : '#8A5A2B' ?>;font-size:12px;font-weight:700;"><?= $hasFullBookAccess ? '✓ Unlocked' : 'প্রথম ' . to_bengali_number($freeChapterLimit) . ' অধ্যায় free preview' ?></span>
                <?php endif; ?>
                <span class="book-community-rating-pill" aria-label="পাঠকের গড় রেটিং <?= sanitizeOutput(number_format($ratingAverage, 1)) ?>, মোট <?= (int)$ratingCount ?> জন">★ <?= sanitizeOutput(number_format($ratingAverage, 1)) ?> <small>(<?= to_bengali_number($ratingCount) ?>)</small></span>
                <span style="color: #777; font-size: 13px;">👁️ মোট পাঠ: <?= to_bengali_number((int)($book['views_count'] ?? 0)); ?> বার</span>
            </div>

            <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
                <?php if ($continueChapterId > 0): ?>
                    <a href="read.php?book_id=<?= (int)$book['id']; ?>&chapter_id=<?= $continueChapterId ?>" class="btn-hero-cinematic-primary" style="display:inline-block;padding:12px 34px;"><?= sanitizeOutput($continueLabel) ?></a>
                <?php else: ?>
                    <button class="btn-hero-cinematic-secondary" disabled style="opacity:0.65;cursor:not-allowed;"><?= $isPremiumBook && !empty($chapters) ? '🔒 Premium access প্রয়োজন' : 'শীঘ্রই আসছে' ?></button>
                <?php endif; ?>
                <?php if ($isPremiumBook && !$hasFullBookAccess && (float)($book['price'] ?? 0) > 0): ?>
                    <?php $checkoutHref = !empty($_SESSION['user_id']) ? ('checkout.php?book_id=' . (int)$book['id']) : ('login.php?redirect=' . rawurlencode('checkout.php?book_id=' . (int)$book['id'])); ?>
                    <a href="<?= sanitizeOutput($checkoutHref) ?>" class="btn-hero-cinematic-primary" style="display:inline-block;padding:12px 28px;text-decoration:none;">🔒 Premium কিনুন · <?= sanitizeOutput(jufPremiumPriceLabel($book)) ?></a>
                <?php endif; ?>
                <?php if (!empty($book['is_audiobook'])): ?>
                    <a href="audiobook.php?id=<?= (int)$book['id'] ?>" class="btn-hero-cinematic-secondary" style="display:inline-block;padding:12px 26px;text-decoration:none;">▶ অডিও শুনুন</a>
                <?php endif; ?>
                <?php if (getSiteSetting($pdo, 'ai_assistant_enabled', '0') === '1'): ?>
                    <a href="assistant.php?book=<?= (int)$book['id'] ?>" class="btn-hero-cinematic-secondary" style="display:inline-block;padding:12px 24px;text-decoration:none;">✦ Book Assistant</a>
                <?php endif; ?>
                <?php if (!empty($_SESSION['user_id'])): ?>
                    <form method="POST" style="margin:0;display:inline-block;">
                        <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($csrf_token) ?>">
                        <button type="submit" name="toggle_shelf" value="1" class="btn-hero-cinematic-secondary" style="padding:12px 22px;cursor:pointer;border-width:1px;">
                            <?= $isOnShelf ? '✓ বুকশেলফে আছে' : '＋ বুকশেলফে রাখুন' ?>
                        </button>
                    </form>
                <?php else: ?>
                    <a href="login.php?redirect=<?= rawurlencode('details.php?id=' . (int)$book['id']) ?>" class="btn-hero-cinematic-secondary" style="display:inline-block;padding:12px 22px;text-decoration:none;">＋ বুকশেলফে রাখুন</a>
                <?php endif; ?>
            </div>
            <?php if ($shelfMessage !== ''): ?>
                <div style="margin-top:12px;font-size:12.5px;color:var(--accent-rust);font-weight:600;"><?= sanitizeOutput($shelfMessage) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Chapter Accordion -->
    <div class="book-details-lower" style="margin-top: 50px; max-width: 850px; margin-left: auto; margin-right: auto;">
        <h2 class="page-section-title" style="text-align: center; margin-bottom: 24px;">সূচিপত্র</h2>
        <div style="background: #FFFFFF; border-radius: 16px; border: 1px solid #ECE5D8; overflow: hidden; margin-bottom: 45px;">
            <ul style="list-style: none; padding: 0; margin: 0;">
                <?php if (empty($chapters)): ?>
                    <li style="padding: 20px; text-align: center; color: #777;">কোনো অধ্যায় এখনো যুক্ত করা হয়নি।</li>
                <?php else: ?>
                    <?php foreach ($chapters as $idx => $chap): ?>
                        <li style="border-bottom: 1px solid #ECE5D8;">
                            <a href="read.php?book_id=<?= (int)$book['id']; ?>&chapter_id=<?= (int)$chap['id']; ?>" style="display: flex; justify-content: space-between; padding: 16px 24px; color: #1C1917; text-decoration: none; font-weight: 500;">
                                <span><strong style="color: var(--accent-rust); margin-right: 8px;">পর্ব <?= to_bengali_number($chap['chapter_number'] ?? ($idx + 1)); ?>:</strong> <?= sanitizeOutput($chap['chapter_title_bn']); ?></span>
                                <?php $chapterLocked = $isPremiumBook && !$hasFullBookAccess && (($idx + 1) > $freeChapterLimit); ?>
                                <span style="color: var(--accent-rust);"><?= $chapterLocked ? '🔒 Premium' : (($isPremiumBook && !$hasFullBookAccess) ? 'Free preview →' : 'পড়ুন →') ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </div>

        <!-- Reader Rating & Approved Community Reviews -->
        <section class="book-community-panel" aria-labelledby="reader-rating-title">
            <div class="book-community-summary">
                <div class="book-community-score">
                    <span class="book-community-score-number"><?= sanitizeOutput(number_format($ratingAverage, 1)) ?></span>
                    <span class="book-community-score-stars" aria-hidden="true"><?= str_repeat('★', (int)round($ratingAverage)) . str_repeat('☆', 5 - (int)round($ratingAverage)) ?></span>
                    <span><?= to_bengali_number($ratingCount) ?> জন পাঠকের রেটিং</span>
                </div>
                <div class="book-rating-distribution" aria-label="রেটিং বণ্টন">
                    <?php for ($star = 5; $star >= 1; $star--):
                        $barPercent = $ratingCount > 0 ? (int)round(($ratingDistribution[$star] / $ratingCount) * 100) : 0;
                    ?>
                        <div class="rating-distribution-row">
                            <span><?= $star ?>★</span>
                            <span class="rating-distribution-track"><span style="width:<?= $barPercent ?>%"></span></span>
                            <span><?= to_bengali_number($ratingDistribution[$star]) ?></span>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>

            <div class="book-rating-action">
                <h3 id="reader-rating-title">আপনার রেটিং দিন</h3>
                <?php if ($ratingMessage !== ''): ?>
                    <p class="book-community-message"><?= sanitizeOutput($ratingMessage) ?></p>
                <?php endif; ?>
                <?php if (!empty($_SESSION['user_id'])): ?>
                    <form method="POST" class="reader-star-form">
                        <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($csrf_token) ?>">
                        <div class="reader-star-input" role="radiogroup" aria-label="১ থেকে ৫ তারকা">
                            <?php for ($star = 5; $star >= 1; $star--): ?>
                                <input type="radio" id="reader-rating-<?= $star ?>" name="rating" value="<?= $star ?>" <?= $userRating === $star ? 'checked' : '' ?> required>
                                <label for="reader-rating-<?= $star ?>" title="<?= $star ?> তারকা"><span aria-hidden="true">★</span><span class="sr-only"><?= $star ?> তারকা</span></label>
                            <?php endfor; ?>
                        </div>
                        <button type="submit" name="submit_rating" value="1" class="btn-hero-cinematic-secondary reader-rating-submit">রেটিং সংরক্ষণ করুন</button>
                    </form>
                <?php else: ?>
                    <p class="book-community-login-note"><a href="login.php?redirect=<?= rawurlencode('details.php?id=' . $book_id) ?>">লগইন করুন</a> এবং এই বইটিকে রেটিং দিন।</p>
                <?php endif; ?>
            </div>
        </section>

        <section id="reader-reviews" class="approved-reader-reviews" aria-labelledby="approved-reviews-title">
            <div class="approved-reviews-heading">
                <div>
                    <div class="section-overline-label">— পাঠকের কণ্ঠ —</div>
                    <h2 id="approved-reviews-title" class="page-section-title">অনুমোদিত মতামত</h2>
                </div>
                <span><?= to_bengali_number($approvedReviewCount) ?> টি মতামত</span>
            </div>
            <?php if (!$approvedReviews): ?>
                <div class="approved-review-empty">এখনো কোনো অনুমোদিত মতামত নেই। প্রথম মতামতটি লিখতে পারেন।</div>
            <?php else: ?>
                <div class="approved-review-list">
                    <?php foreach ($approvedReviews as $review): ?>
                        <article class="approved-review-card">
                            <div class="approved-review-meta">
                                <strong><?= sanitizeOutput($review['reviewer_name_bn'] ?: 'পাঠক') ?></strong>
                                <?php if (!empty($review['reviewer_location_bn'])): ?><span>• <?= sanitizeOutput($review['reviewer_location_bn']) ?></span><?php endif; ?>
                                <time datetime="<?= sanitizeOutput(date('Y-m-d', strtotime((string)$review['created_at']))) ?>"><?= sanitizeOutput(date('d M Y', strtotime((string)$review['created_at']))) ?></time>
                            </div>
                            <p><?= nl2br(sanitizeOutput($review['review_text_bn'])) ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- Reader Review Form -->
        <div style="background: #FFFFFF; border-radius: 16px; border: 1px solid #ECE5D8; padding: 30px;">
            <h3 style="font-family: var(--font-heading); font-size: 20px; margin-bottom: 15px;">পাঠকের প্রতিক্রিয়া ও মতামত লিখুন</h3>
            <?php if ($rev_msg): ?>
                <div style="background: #EBF8F2; color: #10B981; padding: 10px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; margin-bottom: 15px;"><?= $rev_msg; ?></div>
            <?php endif; ?>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token; ?>">
                <div class="review-fields-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 14px;">
                    <input type="text" name="reviewer_name" value="<?= sanitizeOutput($_SESSION['user_name'] ?? '') ?>" placeholder="আপনার নাম..." required style="padding: 10px 14px; border: 1px solid #ECE5D8; border-radius: 8px; outline: none; font-family: var(--font-ui-system);">
                    <input type="text" name="reviewer_location" placeholder="ঠিকানা/শহর..." style="padding: 10px 14px; border: 1px solid #ECE5D8; border-radius: 8px; outline: none; font-family: var(--font-ui-system);">
                </div>
                <textarea name="review_text" rows="3" placeholder="বইটি সম্পর্কে আপনার অভিমত প্রকাশ করুন..." required style="width: 100%; padding: 12px 14px; border: 1px solid #ECE5D8; border-radius: 8px; outline: none; font-family: var(--font-ui-system); box-sizing: border-box; margin-bottom: 14px;"></textarea>
                <button type="submit" name="submit_review" value="1" class="btn-hero-cinematic-primary" style="border: none; cursor: pointer;">মতামত প্রকাশ করুন</button>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>