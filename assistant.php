<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/access.php';
require_once __DIR__ . '/helpers/ai_assistant.php';

$pdo = getDB();
$bookId = max(0, (int)($_GET['book'] ?? $_GET['id'] ?? 0));
$chapterId = max(0, (int)($_GET['chapter'] ?? 0));
if ($bookId <= 0) { require __DIR__ . '/404.php'; exit; }

$stmt = $pdo->prepare("SELECT b.*,a.name_bn AS author_name FROM books b LEFT JOIN authors a ON a.id=b.author_id WHERE b.id=? AND b.status='published' LIMIT 1");
$stmt->execute([$bookId]);
$book = $stmt->fetch();
if (!$book) { require __DIR__ . '/404.php'; exit; }

if (!is_user_session_valid()) {
    $redirect = '/assistant.php?book=' . $bookId . ($chapterId > 0 ? '&chapter=' . $chapterId : '');
    header('Location: ' . BASE_URL . '/login.php?redirect=' . rawurlencode($redirect));
    exit;
}

$cfg = jufAiConfig($pdo);
$providerReady = jufAiProviderReady($pdo);
$usedToday = jufAiDailyUsage($pdo, (int)$_SESSION['user_id']);
$remaining = max(0, (int)$cfg['daily_limit'] - $usedToday);
$csrf = generateCSRFToken();

$page_title = 'Book Assistant — ' . (string)$book['title_bn'] . ' | JUFbook';
$meta_description = 'JUFbook Book Assistant দিয়ে বইয়ের অনুমোদিত অধ্যায়ের ভিত্তিতে প্রশ্ন করুন।';
$canonical_url = canonicalUrl('/assistant.php', ['book'=>$bookId]);
$meta_robots = 'noindex,nofollow';
require_once __DIR__ . '/includes/header.php';
?>

<div class="juf-ai-page">
    <section class="juf-ai-book-head">
        <div class="juf-ai-cover"><?= GraphicEngine::renderBookCover((string)$book['title_bn'], (string)($book['author_name'] ?? ''), (string)($book['genre_tag_bn'] ?? 'বই'), (string)($book['theme_color'] ?? '#1A2930'), $book['cover_image'] ?? null) ?></div>
        <div>
            <div class="section-overline-label">— JUFbook AI —</div>
            <h1 class="page-section-title">Book Assistant</h1>
            <h2><?= sanitizeOutput((string)$book['title_bn']) ?></h2>
            <p><?= sanitizeOutput((string)($book['author_name'] ?? '')) ?></p>
            <div class="juf-ai-status-row"><span>আজ বাকি প্রশ্ন: <strong id="ai-remaining"><?= to_bengali_number($remaining) ?></strong></span><span>উত্তর শুধু আপনার accessible chapter থেকে তৈরি হবে</span></div>
        </div>
    </section>

    <?php if (!$cfg['enabled']): ?>
        <div class="juf-ai-notice">Book Assistant বর্তমানে Admin Settings থেকে বন্ধ রাখা হয়েছে।</div>
    <?php elseif (!$providerReady): ?>
        <div class="juf-ai-notice">Book Assistant এখনো server-side AI provider configuration-এর অপেক্ষায় আছে। API key browser-এ সংরক্ষণ করা হয় না।</div>
    <?php elseif ($remaining <= 0): ?>
        <div class="juf-ai-notice">আজকের প্রশ্নসীমা পূর্ণ হয়েছে। আগামীকাল আবার ব্যবহার করতে পারবেন।</div>
    <?php else: ?>
        <section class="juf-ai-chat" aria-label="Book Assistant chat">
            <div class="juf-ai-messages" id="juf-ai-messages" aria-live="polite">
                <div class="juf-ai-message is-assistant">এই বই সম্পর্কে প্রশ্ন করুন। আমি কেবল আপনার পড়ার অনুমতি থাকা অধ্যায়গুলোর তথ্য ব্যবহার করব। কোনো তথ্য পাওয়া না গেলে সেটিও স্পষ্টভাবে জানাব।</div>
            </div>
            <form class="juf-ai-form" id="juf-ai-form">
                <label for="juf-ai-question" class="sr-only">আপনার প্রশ্ন</label>
                <textarea id="juf-ai-question" maxlength="700" rows="3" placeholder="যেমন: এই অধ্যায়ের মূল বক্তব্য কী?" required></textarea>
                <div class="juf-ai-form-footer">
                    <small>AI-এর উত্তর ভুল হতে পারে; গুরুত্বপূর্ণ তথ্য মূল বইয়ের সঙ্গে মিলিয়ে নিন।</small>
                    <button type="submit" class="btn-hero-cinematic-primary" id="juf-ai-send">প্রশ্ন করুন</button>
                </div>
            </form>
        </section>
        <script>
        window.JUF_BOOK_ASSISTANT = <?= json_encode([
            'endpoint'=>BASE_URL . '/api/book_assistant.php',
            'csrf'=>$csrf,
            'bookId'=>$bookId,
            'chapterId'=>$chapterId,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        </script>
        <script src="<?= BASE_URL ?>/assets/js/book-assistant.js?v=<?= assetVersion('assets/js/book-assistant.js') ?>"></script>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
