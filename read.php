<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/access.php';

$pdo = getDB();
if (is_logged_in()) { is_user_session_valid(); } // V7 session revocation/account-status enforcement

$book_id = isset($_GET['book']) ? (int)$_GET['book'] : (isset($_GET['book_id']) ? (int)$_GET['book_id'] : 0);
$chapter_id = isset($_GET['chapter']) ? (int)$_GET['chapter'] : (isset($_GET['chapter_id']) ? (int)$_GET['chapter_id'] : 0);

if ($book_id <= 0 || $chapter_id <= 0) { require __DIR__ . '/404.php'; exit; }

$query = "SELECT c.*, b.title_bn AS book_title, b.is_audiobook, b.is_premium, b.price, b.currency, b.genre_tag_bn, b.theme_color
          FROM chapters c
          JOIN books b ON c.book_id=b.id
          WHERE c.id=:chapter_id AND c.book_id=:book_id
            AND c.status='published' AND b.status='published'
          LIMIT 1";
$stmt = $pdo->prepare($query);
$stmt->execute(['chapter_id' => $chapter_id, 'book_id' => $book_id]);
$chapter = $stmt->fetch();

if (!$chapter) { require __DIR__ . '/404.php'; exit; }

$navStmt = $pdo->prepare(
    "SELECT id,chapter_number,chapter_title_bn
     FROM chapters
     WHERE book_id=? AND status='published'
     ORDER BY chapter_number ASC,id ASC"
);
$navStmt->execute([$book_id]);
$allChapters = $navStmt->fetchAll();

$prev_chapter_id = null;
$next_chapter_id = null;
$currentChapterIndex = 0;
foreach ($allChapters as $i => $row) {
    if ((int)$row['id'] === $chapter_id) {
        $currentChapterIndex = $i;
        if ($i > 0) {
            $prev_chapter_id = (int)$allChapters[$i - 1]['id'];
        }
        if ($i < count($allChapters) - 1) {
            $next_chapter_id = (int)$allChapters[$i + 1]['id'];
        }
        break;
    }
}

$accessBook = [
    'id' => $book_id,
    'status' => 'published',
    'is_premium' => (int)($chapter['is_premium'] ?? 0),
    'price' => $chapter['price'] ?? 0,
    'currency' => $chapter['currency'] ?? 'INR',
];
$isPremiumBook = jufBookIsPremium($accessBook);
$hasFullBookAccess = jufUserHasBookAccess($pdo, $book_id, null, $accessBook);
$freeChapterLimit = jufFreeChapterLimit($pdo);
$chapterOrdinal = $currentChapterIndex + 1;
$chapterAccessible = !$isPremiumBook || $hasFullBookAccess || ($chapterOrdinal <= $freeChapterLimit);

if (!$chapterAccessible) {
    http_response_code(403);
    header('Cache-Control: no-store, private');
    $page_title = 'Premium অধ্যায় — ' . (string)$chapter['book_title'] . ' | JUFbook';
    $meta_description = 'এই অধ্যায়টি JUFbook Premium access-এর অন্তর্ভুক্ত।';
    $canonical_url = canonicalUrl('/read.php', ['book'=>$book_id,'chapter'=>$chapter_id]);
    $meta_robots = 'noindex,follow';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <main class="container" style="max-width:760px;margin:70px auto 90px;">
        <section style="background:#fff;border:1px solid #E7DDD0;border-radius:20px;padding:clamp(26px,5vw,54px);text-align:center;box-shadow:0 18px 50px rgba(35,30,24,.06);">
            <div style="font-size:38px;margin-bottom:12px;">🔒</div>
            <div class="section-overline-label">— JUFbook Premium —</div>
            <h1 class="page-section-title" style="margin:8px 0 14px;">এই অধ্যায়টি Premium</h1>
            <p style="color:#6B625A;line-height:1.75;max-width:600px;margin:0 auto 18px;">“<?= sanitizeOutput($chapter['book_title']) ?>” বইয়ের প্রথম <?= to_bengali_number($freeChapterLimit) ?>টি published chapter free preview। এই অধ্যায়সহ সম্পূর্ণ বই পড়তে Premium access প্রয়োজন।</p>
            <p style="font-weight:800;font-size:22px;margin:0 0 24px;"><?= sanitizeOutput(jufPremiumPriceLabel($accessBook)) ?></p>
            <div style="display:flex;justify-content:center;gap:10px;flex-wrap:wrap;">
                <a class="btn-hero-cinematic-secondary" href="details.php?id=<?= $book_id ?>" style="text-decoration:none;">বইয়ের বিস্তারিত</a>
                <?php if (!is_logged_in()): ?><a class="btn-hero-cinematic-primary" href="login.php?redirect=<?= rawurlencode('/details.php?id=' . $book_id) ?>" style="text-decoration:none;">লগইন করুন</a><?php else: ?><a class="btn-hero-cinematic-primary" href="profile.php#premium-library" style="text-decoration:none;">আমার Premium Library</a><?php endif; ?>
            </div>
            <p style="font-size:12px;color:#8B8177;margin:20px 0 0;">অনলাইন Premium checkout এখনো চালু হয়নি। চালু হলে এখান থেকেই access নেওয়া যাবে।</p>
        </section>
    </main>
    <?php require_once __DIR__ . '/includes/footer.php'; exit;
}

incrementBookView($pdo, $book_id);
$progressEnabled = !empty($_SESSION['user_id']);
$savedProgress = 0.0;
$progressCsrf = $progressEnabled ? generateCSRFToken() : '';

if ($progressEnabled) {
    $userId = (int)$_SESSION['user_id'];
    try {
        $historyStmt = $pdo->prepare('SELECT last_chapter_id,last_position_percent FROM reading_history WHERE user_id=? AND book_id=? LIMIT 1');
        $historyStmt->execute([$userId, $book_id]);
        $history = $historyStmt->fetch();

        if ($history) {
            if ((int)($history['last_chapter_id'] ?? 0) === $chapter_id) {
                $savedProgress = max(0.0, min(100.0, (float)($history['last_position_percent'] ?? 0)));
                $pdo->prepare('UPDATE reading_history SET updated_at=CURRENT_TIMESTAMP WHERE user_id=? AND book_id=?')->execute([$userId, $book_id]);
            } else {
                $pdo->prepare('UPDATE reading_history SET last_chapter_id=?,last_position_percent=0,updated_at=CURRENT_TIMESTAMP WHERE user_id=? AND book_id=?')
                    ->execute([$chapter_id, $userId, $book_id]);
            }
        } else {
            $pdo->prepare('INSERT INTO reading_history (user_id,book_id,last_chapter_id,last_position_percent) VALUES (?,?,?,0)')
                ->execute([$userId, $book_id, $chapter_id]);
        }
    } catch (Throwable $e) {
        error_log('Reading history initialization failed: ' . $e->getMessage());
        $progressEnabled = false;
        $savedProgress = 0.0;
    }
}

$jumpPercent = isset($_GET['jump']) ? max(0.0, min(100.0, (float)$_GET['jump'])) : null;
if ($jumpPercent !== null) {
    $savedProgress = $jumpPercent;
}
$targetHighlightId = isset($_GET['highlight']) ? max(0, (int)$_GET['highlight']) : 0;

$chapterBookmarks = [];
$chapterHighlights = [];
$annotationCsrf = $progressEnabled ? generateCSRFToken() : '';
if ($progressEnabled) {
    try {
        $bookmarkStmt = $pdo->prepare(
            'SELECT id,position_percent,label_bn,created_at FROM reader_bookmarks WHERE user_id=? AND chapter_id=? ORDER BY position_percent ASC,id ASC'
        );
        $bookmarkStmt->execute([(int)$_SESSION['user_id'], $chapter_id]);
        $chapterBookmarks = $bookmarkStmt->fetchAll();

        $highlightStmt = $pdo->prepare(
            'SELECT id,start_offset,end_offset,selected_text,highlight_style,created_at FROM reader_highlights WHERE user_id=? AND chapter_id=? ORDER BY start_offset ASC,id ASC'
        );
        $highlightStmt->execute([(int)$_SESSION['user_id'], $chapter_id]);
        $chapterHighlights = $highlightStmt->fetchAll();
    } catch (Throwable $e) {
        error_log('Reader annotation lookup failed: ' . $e->getMessage());
        $chapterBookmarks = [];
        $chapterHighlights = [];
    }
}

$readerFontSize = max(14, min(30, (int)getSiteSetting($pdo, 'reader_font_size', '19')));
$readerLineHeight = max(1.6, min(2.4, (float)getSiteSetting($pdo, 'reader_line_height', '1.95')));
$readerWidth = max(600, min(960, (int)getSiteSetting($pdo, 'reader_content_width', '760')));
$readerTheme = getSiteSetting($pdo, 'reader_default_theme', 'paper');
if (!in_array($readerTheme, ['paper', 'sepia', 'dark'], true)) {
    $readerTheme = 'paper';
}
$readerZenDefault = getSiteSetting($pdo, 'reader_zen_default', '0') === '1';
$readerFont = getSiteSetting($pdo, 'font_reader', 'Tiro Bangla');
if (!preg_match('/^[A-Za-z0-9 ._-]{2,60}$/', $readerFont)) {
    $readerFont = 'Tiro Bangla';
}

$isSafeAudioSource = static function (?string $url): bool {
    $url = trim((string)$url);
    if ($url === '' || str_contains($url, "\0")) {
        return false;
    }
    if (str_starts_with($url, '/') || preg_match('~^(?:uploads|assets)/~i', $url)) {
        return !str_contains($url, '..');
    }
    $parts = parse_url($url);
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    return in_array($scheme, ['http', 'https'], true);
};
$chapterAudioSource = $isSafeAudioSource((string)($chapter['audio_file_url'] ?? '')) ? (string)$chapter['audio_file_url'] : '';
if ($isPremiumBook && $chapterAudioSource !== '' && !jufIsManagedUploadPath($chapterAudioSource, 'uploads/audio/chapters')) {
    $chapterAudioSource = ''; // Legacy external premium media cannot be access-protected.
}
$chapterAudioUrl = $chapterAudioSource !== '' ? jufAudioPlaybackUrl($chapterAudioSource, 'chapter', $chapter_id) : '';

$page_title = (string)($chapter['chapter_title_bn'] ?? 'অধ্যায়') . ' — ' . (string)$chapter['book_title'] . ' | JUFbook';
$meta_description = metaExcerpt((string)($chapter['content'] ?? ''), 165);
$canonical_url = canonicalUrl('/read.php', ['book'=>$book_id,'chapter'=>$chapter_id]);
$structured_data = ['@context'=>'https://schema.org','@type'=>'Chapter','name'=>(string)($chapter['chapter_title_bn'] ?? 'অধ্যায়'),'url'=>$canonical_url,'inLanguage'=>'bn','isPartOf'=>['@type'=>'Book','name'=>(string)$chapter['book_title'],'url'=>canonicalUrl('/details.php',['id'=>$book_id])]];
$body_class = 'reader-page' . ($progressEnabled ? ' reader-annotations-enabled' : '');
$extra_stylesheets = [BASE_URL . '/assets/css/reader.css?v=' . assetVersion('assets/css/reader.css')];
require_once __DIR__ . '/includes/header.php';
?>

<div class="reader-progress-rail" aria-hidden="true"><div class="reader-progress-fill" id="reader-progress-fill"></div></div>

<div class="reader-shell">
    <div class="reader-toolbar" role="toolbar" aria-label="রিডার কন্ট্রোল">
        <div class="reader-toolbar-group">
            <button type="button" class="reader-icon-btn" id="reader-toc-toggle" aria-label="সূচিপত্র খুলুন" aria-expanded="false">☰</button>
            <div class="reader-toolbar-title">
                <strong><?= sanitizeOutput($chapter['book_title']) ?></strong>
                <small>পর্ব <?= to_bengali_number((int)($chapter['chapter_number'] ?? 1)) ?> / <?= to_bengali_number(max(1, count($allChapters))) ?></small>
            </div>
        </div>

        <div class="reader-toolbar-actions">
            <?php if ($progressEnabled): ?>
                <span id="reader-progress-label" class="reader-toolbar-title" style="font-size:11px;color:var(--reader-muted);">
                    অগ্রগতি <?= to_bengali_number((int)round($savedProgress)) ?>%
                </span>
            <?php endif; ?>
            <?php if ($progressEnabled): ?>
                <button type="button" class="reader-icon-btn" id="reader-bookmark-add" aria-label="এই জায়গায় বুকমার্ক যোগ করুন" title="বুকমার্ক যোগ করুন">🔖</button>
                <button type="button" class="reader-icon-btn" id="reader-annotations-toggle" aria-label="বুকমার্ক ও হাইলাইট দেখুন" aria-expanded="false" title="রিডার নোট">✦</button>
            <?php endif; ?>
            <?php if (getSiteSetting($pdo, 'ai_assistant_enabled', '0') === '1'): ?>
                <a class="reader-icon-btn" href="<?= BASE_URL ?>/assistant.php?book=<?= $book_id ?>&chapter=<?= $chapter_id ?>" aria-label="Book Assistant খুলুন" title="Book Assistant" style="text-decoration:none;">AI</a>
            <?php endif; ?>
            <button type="button" class="reader-icon-btn" id="reader-font-minus" aria-label="ফন্ট ছোট করুন">A−</button>
            <button type="button" class="reader-icon-btn" id="reader-font-plus" aria-label="ফন্ট বড় করুন">A+</button>
            <button type="button" class="reader-icon-btn" id="reader-settings-toggle" aria-label="পড়ার সেটিংস" aria-expanded="false">Aa</button>
            <button type="button" class="reader-text-btn" id="reader-zen-toggle" aria-label="Zen Mode" aria-pressed="false">Zen</button>
        </div>
    </div>

    <div class="reader-stage">
        <header class="reader-chapter-head">
            <div class="reader-overline">— <?= sanitizeOutput($chapter['book_title']) ?> —</div>
            <h1>পর্ব <?= to_bengali_number((int)($chapter['chapter_number'] ?? 1)) ?>: <?= sanitizeOutput($chapter['chapter_title_bn'] ?? '') ?></h1>
            <div class="reader-chapter-meta">
                <span><?= sanitizeOutput($chapter['genre_tag_bn'] ?? 'বাংলা সাহিত্য') ?></span>
                <?php if ($isPremiumBook): ?><span>🔒 <?= $hasFullBookAccess ? 'Premium unlocked' : 'Free preview' ?></span><?php endif; ?>
                <span>পর্ব <?= to_bengali_number($currentChapterIndex + 1) ?> / <?= to_bengali_number(max(1, count($allChapters))) ?></span>
                <?php if (!$progressEnabled): ?>
                    <a href="<?= BASE_URL ?>/login.php" style="color:var(--reader-accent);text-decoration:none;">লগইন করলে পড়ার অগ্রগতি সংরক্ষিত হবে</a>
                <?php endif; ?>
            </div>
        </header>

        <?php if ($chapterAudioUrl !== ''): ?>
            <div class="reader-audio-card">
                <div class="reader-audio-icon">🔊</div>
                <audio controls preload="metadata" src="<?= sanitizeOutput($chapterAudioUrl) ?>">
                    আপনার ব্রাউজার অডিও প্লেব্যাক সমর্থন করে না।
                </audio>
            </div>
        <?php endif; ?>

        <div class="reader-content-card">
            <article id="reader-content-body">
                <?= sanitizeRichHtml($chapter['content'] ?? '<p>এই অধ্যায়ের কোনো লেখা পাওয়া যায়নি।</p>') ?>
            </article>
        </div>

        <nav class="reader-bottom-nav" aria-label="অধ্যায় নেভিগেশন">
            <div>
                <?php if ($prev_chapter_id): ?>
                    <a href="read.php?book=<?= $book_id ?>&chapter=<?= $prev_chapter_id ?>" class="btn-hero-cinematic-secondary" data-reader-nav-save style="text-decoration:none;">← আগের পর্ব</a>
                <?php else: ?>
                    <span class="reader-nav-disabled">← আগের পর্ব</span>
                <?php endif; ?>
            </div>

            <a href="details.php?id=<?= $book_id ?>" class="reader-nav-center" data-reader-nav-save>সূচিপত্র</a>

            <div class="reader-nav-next">
                <?php if ($next_chapter_id): ?>
                    <a href="read.php?book=<?= $book_id ?>&chapter=<?= $next_chapter_id ?>" class="btn-hero-cinematic-primary" data-reader-nav-save style="text-decoration:none;">পরের পর্ব →</a>
                <?php else: ?>
                    <span class="reader-nav-disabled">পরের পর্ব →</span>
                <?php endif; ?>
            </div>
        </nav>
    </div>
</div>

<aside class="reader-settings-popover" id="reader-settings-popover" aria-label="পড়ার সেটিংস">
    <div class="reader-settings-head">
        <strong>পড়ার সেটিংস</strong>
        <button type="button" class="reader-icon-btn" id="reader-settings-close" aria-label="বন্ধ করুন">×</button>
    </div>

    <div class="reader-setting-row">
        <label for="reader-font-family">ফন্ট</label>
        <select id="reader-font-family">
            <?php if (!in_array($readerFont, ['Tiro Bangla', 'Noto Serif Bengali', 'Noto Sans Bengali', 'Hind Siliguri'], true)): ?>
                <option value="<?= sanitizeOutput($readerFont) ?>"><?= sanitizeOutput($readerFont) ?> (ডিফল্ট)</option>
            <?php endif; ?>
            <option value="Tiro Bangla">Tiro Bangla</option>
            <option value="Noto Serif Bengali">Noto Serif Bengali</option>
            <option value="Noto Sans Bengali">Noto Sans Bengali</option>
            <option value="Hind Siliguri">Hind Siliguri</option>
        </select>
    </div>

    <div class="reader-setting-row">
        <label>থিম</label>
        <div class="reader-theme-grid">
            <button type="button" class="reader-theme-btn" data-reader-theme-choice="paper">Paper</button>
            <button type="button" class="reader-theme-btn" data-reader-theme-choice="sepia">Sepia</button>
            <button type="button" class="reader-theme-btn" data-reader-theme-choice="dark">Dark</button>
        </div>
    </div>

    <div class="reader-setting-row">
        <label for="reader-font-size-range">ফন্ট সাইজ</label>
        <div class="reader-setting-inline">
            <input type="range" id="reader-font-size-range" min="14" max="30" step="1">
            <output id="reader-font-size-output"></output>
        </div>
    </div>

    <div class="reader-setting-row">
        <label for="reader-line-height-range">লাইন স্পেসিং</label>
        <div class="reader-setting-inline">
            <input type="range" id="reader-line-height-range" min="1.6" max="2.4" step="0.05">
            <output id="reader-line-height-output"></output>
        </div>
    </div>

    <div class="reader-setting-row">
        <label for="reader-width-range">পড়ার কলাম প্রস্থ</label>
        <div class="reader-setting-inline">
            <input type="range" id="reader-width-range" min="600" max="960" step="20">
            <output id="reader-width-output"></output>
        </div>
    </div>

    <button type="button" class="reader-reset-btn" id="reader-reset-settings">ডিফল্ট সেটিংসে ফিরুন</button>
</aside>

<div class="reader-toc-overlay" id="reader-toc-overlay" aria-hidden="true">
    <aside class="reader-toc-drawer" aria-label="বইয়ের সূচিপত্র">
        <div class="reader-toc-head">
            <div>
                <strong><?= sanitizeOutput($chapter['book_title']) ?></strong>
                <div style="font-size:12px;color:var(--reader-muted);margin-top:2px;"><?= to_bengali_number(count($allChapters)) ?> পর্ব</div>
            </div>
            <button type="button" class="reader-icon-btn" id="reader-toc-close" aria-label="সূচিপত্র বন্ধ করুন">×</button>
        </div>
        <ol class="reader-toc-list">
            <?php foreach ($allChapters as $tocChapter): ?>
                <li>
                    <a href="read.php?book=<?= $book_id ?>&chapter=<?= (int)$tocChapter['id'] ?>" data-reader-nav-save class="<?= (int)$tocChapter['id'] === $chapter_id ? 'is-current' : '' ?>">
                        <span class="reader-toc-number"><?= to_bengali_number((int)$tocChapter['chapter_number']) ?></span>
                        <span><?= sanitizeOutput($tocChapter['chapter_title_bn']) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ol>
    </aside>
</div>

<?php if ($progressEnabled): ?>
<div class="reader-annotations-overlay" id="reader-annotations-overlay" aria-hidden="true">
    <aside class="reader-annotations-drawer" aria-label="বুকমার্ক ও হাইলাইট">
        <div class="reader-annotations-head">
            <div>
                <strong>রিডার নোট</strong>
                <div class="reader-annotations-subtitle">এই পর্বের বুকমার্ক ও হাইলাইট</div>
            </div>
            <button type="button" class="reader-icon-btn" id="reader-annotations-close" aria-label="বন্ধ করুন">×</button>
        </div>
        <section class="reader-annotation-section">
            <div class="reader-annotation-title"><span>🔖 বুকমার্ক</span><span id="reader-bookmark-count"><?= to_bengali_number(count($chapterBookmarks)) ?></span></div>
            <div id="reader-bookmark-list" class="reader-annotation-list"></div>
        </section>
        <section class="reader-annotation-section">
            <div class="reader-annotation-title"><span>✦ হাইলাইট</span><span id="reader-highlight-count"><?= to_bengali_number(count($chapterHighlights)) ?></span></div>
            <p class="reader-annotation-hint">লেখার একটি অংশ নির্বাচন করলে হাইলাইট করার অপশন দেখা যাবে।</p>
            <div id="reader-highlight-list" class="reader-annotation-list"></div>
        </section>
    </aside>
</div>

<div class="reader-selection-menu" id="reader-selection-menu" aria-hidden="true">
    <span>হাইলাইট</span>
    <button type="button" class="reader-highlight-choice is-amber" data-highlight-style="amber" aria-label="অ্যাম্বার হাইলাইট"></button>
    <button type="button" class="reader-highlight-choice is-mint" data-highlight-style="mint" aria-label="মিন্ট হাইলাইট"></button>
    <button type="button" class="reader-highlight-choice is-rose" data-highlight-style="rose" aria-label="রোজ হাইলাইট"></button>
</div>
<?php endif; ?>

<div class="reader-resume-toast" id="reader-resume-toast">শেষ পড়া জায়গা থেকে শুরু করা হয়েছে</div>

<script>
window.JUF_READER = <?= json_encode([
    'bookId' => $book_id,
    'chapterId' => $chapter_id,
    'defaults' => [
        'fontSize' => $readerFontSize,
        'lineHeight' => $readerLineHeight,
        'width' => $readerWidth,
        'fontFamily' => $readerFont,
        'theme' => $readerTheme,
        'zen' => $readerZenDefault,
    ],
    'progress' => [
        'enabled' => $progressEnabled,
        'saved' => round($savedProgress, 2),
        'endpoint' => BASE_URL . '/api/save_progress.php',
        'csrf' => $progressCsrf,
    ],
    'annotations' => [
        'enabled' => $progressEnabled,
        'endpoint' => BASE_URL . '/api/reader_annotations.php',
        'csrf' => $annotationCsrf,
        'bookmarks' => $chapterBookmarks,
        'highlights' => $chapterHighlights,
        'targetHighlightId' => $targetHighlightId,
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="<?= BASE_URL ?>/assets/js/reader.js?v=5"></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
