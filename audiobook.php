<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/access.php';

$pdo = getDB();
if (is_logged_in()) { is_user_session_valid(); } // V7 session revocation/account-status enforcement
$bookId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($bookId <= 0) { require __DIR__ . '/404.php'; exit; }

$stmt = $pdo->prepare(
    "SELECT b.*,a.name_bn AS author_name,a.id AS author_profile_id,c.name_bn AS category_name
     FROM books b
     LEFT JOIN authors a ON a.id=b.author_id
     LEFT JOIN categories c ON c.id=b.category_id
     WHERE b.id=? AND b.status='published' AND b.is_audiobook=1
     LIMIT 1"
);
$stmt->execute([$bookId]);
$book = $stmt->fetch();
if (!$book) { require __DIR__ . '/404.php'; exit; }
$isPremiumBook = jufBookIsPremium($book);
$hasFullBookAccess = jufUserHasBookAccess($pdo, $bookId, null, $book);
$freeChapterLimit = jufFreeChapterLimit($pdo);

$chapStmt = $pdo->prepare(
    "SELECT id,chapter_title_bn,chapter_number,audio_file_url
     FROM chapters
     WHERE book_id=? AND status='published'
     ORDER BY chapter_number ASC,id ASC"
);
$chapStmt->execute([$bookId]);
$chapters = $chapStmt->fetchAll();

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

$playlist = [];
if ((!$isPremiumBook || $hasFullBookAccess) && !empty($book['audio_file_url']) && $isSafeAudioSource((string)$book['audio_file_url'])) {
    $source = (string)$book['audio_file_url'];
    if (!$isPremiumBook || jufIsManagedUploadPath($source, 'uploads/audio/books')) {
        $playbackUrl = jufAudioPlaybackUrl($source, 'book', $bookId);
        if ($playbackUrl !== '') {
            $playlist[] = [
                'kind' => 'book',
                'chapter_id' => null,
                'number' => null,
                'title' => 'পূর্ণ অডিওবুক',
                'subtitle' => $book['title_bn'],
                'src' => $playbackUrl,
            ];
        }
    }
}
foreach ($chapters as $chapterIndex => $chapter) {
    if ($isPremiumBook && !$hasFullBookAccess && (($chapterIndex + 1) > $freeChapterLimit)) {
        continue;
    }
    if (empty($chapter['audio_file_url']) || !$isSafeAudioSource((string)$chapter['audio_file_url'])) {
        continue;
    }
    $source = (string)$chapter['audio_file_url'];
    if ($isPremiumBook && !jufIsManagedUploadPath($source, 'uploads/audio/chapters')) {
        continue; // Legacy external premium audio is intentionally not exposed.
    }
    $playbackUrl = jufAudioPlaybackUrl($source, 'chapter', (int)$chapter['id']);
    if ($playbackUrl === '') {
        continue;
    }
    $playlist[] = [
        'kind' => 'chapter',
        'chapter_id' => (int)$chapter['id'],
        'number' => (int)$chapter['chapter_number'],
        'title' => $chapter['chapter_title_bn'],
        'subtitle' => 'পর্ব ' . to_bengali_number((int)$chapter['chapter_number']),
        'src' => $playbackUrl,
    ];
}

$stats = ['plays' => 0, 'listeners' => 0, 'seconds' => 0];
try {
    $statsStmt = $pdo->prepare(
        "SELECT COUNT(*) AS plays,COUNT(DISTINCT visitor_hash) AS listeners,COALESCE(SUM(listened_seconds),0) AS seconds
         FROM audio_play_sessions WHERE book_id=?"
    );
    $statsStmt->execute([$bookId]);
    $row = $statsStmt->fetch();
    if ($row) {
        $stats = ['plays'=>(int)$row['plays'],'listeners'=>(int)$row['listeners'],'seconds'=>(int)$row['seconds']];
    }
} catch (Throwable $e) {
    error_log('Audiobook stats unavailable: ' . $e->getMessage());
}

$selectedIndex = 0;
$requestedChapter = isset($_GET['chapter']) ? (int)$_GET['chapter'] : 0;
if ($requestedChapter > 0) {
    foreach ($playlist as $idx => $track) {
        if ((int)($track['chapter_id'] ?? 0) === $requestedChapter) {
            $selectedIndex = $idx;
            break;
        }
    }
}

$audioCsrf = generateCSRFToken();
$page_title = (string)$book['title_bn'] . ' অডিওবুক — ' . (string)($book['author_name'] ?? '') . ' | JUFbook';
$meta_description = metaExcerpt((string)($book['short_desc_bn'] ?? ($book['title_bn'] . ' বাংলা অডিওবুক')), 165);
$canonical_url = canonicalUrl('/audiobook.php', ['id'=>(int)$book['id']]);
$og_type = 'music.album';
$og_image = publicUrl((string)($book['cover_image'] ?? ''), 'assets/images/logo.png');
$structured_data = ['@context'=>'https://schema.org','@type'=>'Audiobook','name'=>(string)$book['title_bn'],'url'=>$canonical_url,'inLanguage'=>'bn','description'=>$meta_description,'author'=>['@type'=>'Person','name'=>(string)($book['author_name']??'')],'image'=>$og_image,'isAccessibleForFree'=>!$isPremiumBook];
require_once __DIR__ . '/includes/header.php';
?>

<div class="audio-detail-page">
    <section class="audio-detail-hero">
        <div class="audio-detail-cover<?= !empty($book['cover_image']) ? ' has-custom-cover' : '' ?>" style="--audio-cover:<?= sanitizeOutput(normalizeThemeColor($book['theme_color'] ?? null, '#243447')) ?>;">
            <?php if (!empty($book['cover_image'])): ?><img class="audio-custom-cover-image" src="<?= sanitizeOutput(publicUrl((string)$book['cover_image'])) ?>" alt="<?= sanitizeOutput($book['title_bn']) ?> — বইয়ের প্রচ্ছদ" decoding="async"><span class="audio-custom-cover-scrim" aria-hidden="true"></span><?php endif; ?>
            <span class="audio-detail-cover-mark"><?= sanitizeOutput(GraphicEngine::getFirstBengaliChar($book['title_bn'])) ?></span>
            <span class="audio-detail-cover-genre"><?= sanitizeOutput($book['genre_tag_bn'] ?? 'অডিওবুক') ?></span>
            <strong><?= sanitizeOutput($book['title_bn']) ?></strong>
            <small><?= sanitizeOutput($book['author_name'] ?? '') ?></small>
        </div>
        <div class="audio-detail-info">
            <div class="section-overline-label">— Audio Edition —</div>
            <h1 class="page-section-title"><?= sanitizeOutput($book['title_bn']) ?></h1>
            <?php if ($isPremiumBook): ?><div style="display:flex;gap:8px;flex-wrap:wrap;margin:8px 0 12px;"><span style="background:#2E2824;color:#FFF7E8;padding:5px 12px;border-radius:999px;font-size:12px;font-weight:800;">🔒 Premium · <?= sanitizeOutput(jufPremiumPriceLabel($book)) ?></span><span style="font-size:12px;font-weight:700;color:<?= $hasFullBookAccess ? '#1F6E3B' : '#8A5A2B' ?>;"><?= $hasFullBookAccess ? '✓ Full audio unlocked' : 'শুধু free-preview chapter audio' ?></span></div><?php endif; ?>
            <p class="audio-detail-author">লেখক: <a href="author.php?id=<?= (int)$book['author_profile_id'] ?>"><?= sanitizeOutput($book['author_name'] ?? 'অজানা লেখক') ?></a></p>
            <?php if (!empty($book['short_desc_bn'])): ?><p class="audio-detail-desc"><?= sanitizeOutput($book['short_desc_bn']) ?></p><?php endif; ?>
            <div class="audio-detail-stats">
                <?php if (!empty($book['audio_duration_bn'])): ?><span><b>⏱</b> <?= sanitizeOutput($book['audio_duration_bn']) ?></span><?php endif; ?>
                <span><b>▶</b> <?= to_bengali_number($stats['plays']) ?> প্লে</span>
                <span><b>◎</b> <?= to_bengali_number($stats['listeners']) ?> শ্রোতা</span>
                <span><b>☷</b> <?= to_bengali_number(count($playlist)) ?> ট্র্যাক</span>
            </div>
            <?php if (!empty($playlist)): ?>
                <button type="button" class="audio-primary-play" id="audio-hero-play">▶ <?= $isPremiumBook && !$hasFullBookAccess ? 'ফ্রি অডিও প্রিভিউ শুনুন' : 'এখন শুনুন' ?></button>
            <?php else: ?>
                <div class="audio-unavailable-note"><?= $isPremiumBook && !$hasFullBookAccess ? '🔒 সম্পূর্ণ অডিওবুক শুনতে Premium access প্রয়োজন।' : 'এই বইটির অডিও ফাইল এখনো যুক্ত করা হয়নি।' ?></div>
            <?php endif; ?>
            <?php if ($isPremiumBook && !$hasFullBookAccess && (float)($book['price'] ?? 0) > 0): ?>
                <?php $audioCheckoutHref = !empty($_SESSION['user_id']) ? ('checkout.php?book_id=' . $bookId) : ('login.php?redirect=' . rawurlencode('checkout.php?book_id=' . $bookId)); ?>
                <a href="<?= sanitizeOutput($audioCheckoutHref) ?>" class="audio-primary-play" style="display:inline-block;text-decoration:none;margin-top:10px;">🔒 Premium কিনুন · <?= sanitizeOutput(jufPremiumPriceLabel($book)) ?></a>
            <?php endif; ?>
            <a href="details.php?id=<?= $bookId ?>" class="audio-read-link">বইয়ের বিস্তারিত ও পাঠ্য সংস্করণ →</a>
        </div>
    </section>

    <section class="audio-playlist-section">
        <div class="audio-playlist-heading">
            <div>
                <div class="section-overline-label">— Playlist —</div>
                <h2 class="page-section-title">অডিও অধ্যায়</h2>
            </div>
            <span><?= to_bengali_number(count($playlist)) ?> ট্র্যাক</span>
        </div>

        <?php if (empty($playlist)): ?>
            <div class="audio-empty-state compact"><p>অডিও ফাইল যোগ করা হলে এখানে প্লেলিস্ট দেখা যাবে।</p></div>
        <?php else: ?>
            <ol class="audio-playlist" id="audio-playlist">
                <?php foreach ($playlist as $index => $track): ?>
                    <li>
                        <button type="button" class="audio-track-row<?= $index === $selectedIndex ? ' is-active' : '' ?>" data-track-index="<?= $index ?>">
                            <span class="audio-track-number"><?= $track['number'] !== null ? to_bengali_number((int)$track['number']) : '∞' ?></span>
                            <span class="audio-track-copy">
                                <strong><?= sanitizeOutput($track['title']) ?></strong>
                                <small><?= sanitizeOutput($track['subtitle']) ?></small>
                            </span>
                            <span class="audio-track-action">▶</span>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
</div>

<?php if (!empty($playlist)): ?>
<div class="juf-sticky-audio-player" id="juf-sticky-audio-player" data-book-id="<?= $bookId ?>">
    <audio id="juf-audio-element" preload="metadata"></audio>
    <div class="juf-player-inner">
        <div class="juf-player-track-info">
            <div class="juf-player-cover-mini" style="--audio-cover:<?= sanitizeOutput(normalizeThemeColor($book['theme_color'] ?? null, '#243447')) ?>;position:relative;overflow:hidden;"><?php if (!empty($book['cover_image'])): ?><img src="<?= sanitizeOutput(publicUrl((string)$book['cover_image'])) ?>" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;"><?php else: ?><?= sanitizeOutput(GraphicEngine::getFirstBengaliChar($book['title_bn'])) ?><?php endif; ?></div>
            <div>
                <strong id="juf-player-title">—</strong>
                <small id="juf-player-subtitle"><?= sanitizeOutput($book['title_bn']) ?></small>
            </div>
        </div>
        <div class="juf-player-center">
            <div class="juf-player-controls">
                <button type="button" id="juf-prev-track" aria-label="আগের ট্র্যাক">⏮</button>
                <button type="button" class="juf-main-play" id="juf-main-play" aria-label="প্লে">▶</button>
                <button type="button" id="juf-next-track" aria-label="পরের ট্র্যাক">⏭</button>
            </div>
            <div class="juf-player-timeline">
                <span id="juf-current-time">০:০০</span>
                <input type="range" id="juf-audio-seek" min="0" max="100" value="0" step="0.1" aria-label="অডিও অগ্রগতি">
                <span id="juf-duration">০:০০</span>
            </div>
        </div>
        <div class="juf-player-tools">
            <label class="juf-speed-label">গতি
                <select id="juf-playback-rate" aria-label="প্লেব্যাক গতি">
                    <option value="0.75">0.75×</option>
                    <option value="1" selected>1×</option>
                    <option value="1.25">1.25×</option>
                    <option value="1.5">1.5×</option>
                    <option value="2">2×</option>
                </select>
            </label>
            <button type="button" id="juf-mute" aria-label="মিউট">🔊</button>
        </div>
    </div>
</div>

<script>
window.JUF_AUDIOBOOK = <?= json_encode([
    'bookId' => $bookId,
    'selectedIndex' => $selectedIndex,
    'csrf' => $audioCsrf,
    'endpoint' => BASE_URL . '/api/audio_analytics.php',
    'bookTitle' => $book['title_bn'],
    'authorName' => $book['author_name'] ?? '',
    'tracks' => $playlist,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="<?= BASE_URL ?>/assets/js/audiobook.js?v=<?= assetVersion('assets/js/audiobook.js') ?>"></script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
