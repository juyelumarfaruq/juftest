<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/access.php';

$pdo = getDB();
$page_title = 'অডিওবুক লাইব্রেরি | JUFbook';
$meta_description = 'বাংলা অডিওবুক, পূর্ণ অডিও এবং অধ্যায়ভিত্তিক প্লেলিস্ট শুনুন JUFbook অডিও লাইব্রেরিতে।';
$canonical_url = canonicalUrl('/audiobooks.php');
$structured_data = ['@context'=>'https://schema.org','@type'=>'CollectionPage','name'=>'বাংলা অডিওবুক লাইব্রেরি','url'=>$canonical_url,'inLanguage'=>'bn'];

$audiobooks = [];
try {
    $stmt = $pdo->query(
        "SELECT b.id,b.title_bn,b.genre_tag_bn,b.short_desc_bn,b.theme_color,b.cover_image,b.audio_duration_bn,b.audio_file_url,b.is_premium,b.price,b.currency,
                a.name_bn AS author_name,
                COALESCE(ast.play_count,0) AS play_count,
                COALESCE(ast.listener_count,0) AS listener_count,
                COALESCE(ast.listened_seconds,0) AS listened_seconds,
                COALESCE(act.audio_chapters,0) AS audio_chapters
         FROM books b
         LEFT JOIN authors a ON a.id=b.author_id
         LEFT JOIN (
             SELECT book_id,COUNT(*) AS play_count,COUNT(DISTINCT visitor_hash) AS listener_count,
                    COALESCE(SUM(listened_seconds),0) AS listened_seconds
             FROM audio_play_sessions GROUP BY book_id
         ) ast ON ast.book_id=b.id
         LEFT JOIN (
             SELECT book_id,COUNT(*) AS audio_chapters
             FROM chapters
             WHERE status='published' AND audio_file_url IS NOT NULL AND audio_file_url<>''
             GROUP BY book_id
         ) act ON act.book_id=b.id
         WHERE b.status='published' AND b.is_audiobook=1
         ORDER BY b.is_featured DESC,b.id DESC"
    );
    $audiobooks = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('Audiobook hub analytics query failed: ' . $e->getMessage());
    try {
        $stmt = $pdo->query(
            "SELECT b.id,b.title_bn,b.genre_tag_bn,b.short_desc_bn,b.theme_color,b.cover_image,b.audio_duration_bn,b.audio_file_url,b.is_premium,b.price,b.currency,
                    a.name_bn AS author_name,
                    0 AS play_count,0 AS listener_count,0 AS listened_seconds,
                    COALESCE(act.audio_chapters,0) AS audio_chapters
             FROM books b
             LEFT JOIN authors a ON a.id=b.author_id
             LEFT JOIN (
                 SELECT book_id,COUNT(*) AS audio_chapters
                 FROM chapters
                 WHERE status='published' AND audio_file_url IS NOT NULL AND audio_file_url<>''
                 GROUP BY book_id
             ) act ON act.book_id=b.id
             WHERE b.status='published' AND b.is_audiobook=1
             ORDER BY b.is_featured DESC,b.id DESC"
        );
        $audiobooks = $stmt->fetchAll();
    } catch (Throwable $fallbackError) {
        error_log('Audiobook hub fallback query failed: ' . $fallbackError->getMessage());
        $audiobooks = [];
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="audio-hub-hero">
    <div>
        <div class="section-overline-label">— JUFbook Audio —</div>
        <h1 class="page-section-title">বাংলা অডিওবুক লাইব্রেরি</h1>
        <p>একই জায়গায় পূর্ণ অডিও, অধ্যায়ভিত্তিক প্লেলিস্ট এবং পাঠের সঙ্গে শোনার অভিজ্ঞতা।</p>
    </div>
    <div class="audio-hub-count"><?= to_bengali_number(count($audiobooks)) ?><span>অডিওবুক</span></div>
</section>

<?php if (empty($audiobooks)): ?>
    <div class="audio-empty-state">
        <div class="audio-empty-icon">♫</div>
        <h2>এখনো কোনো অডিওবুক প্রকাশিত হয়নি</h2>
        <p>অডিও যুক্ত হলে এই লাইব্রেরিতেই দেখা যাবে।</p>
    </div>
<?php else: ?>
    <section class="audio-hub-grid" aria-label="অডিওবুক তালিকা">
        <?php foreach ($audiobooks as $book): ?>
            <?php
                $plays = (int)($book['play_count'] ?? 0);
                $listeners = (int)($book['listener_count'] ?? 0);
                $audioChapters = (int)($book['audio_chapters'] ?? 0);
            ?>
            <article class="audio-hub-card">
                <a href="audiobook.php?id=<?= (int)$book['id'] ?>" class="audio-hub-cover<?= !empty($book['cover_image']) ? ' has-custom-cover' : '' ?>" style="--audio-cover:<?= sanitizeOutput(normalizeThemeColor($book['theme_color'] ?? null, '#243447')) ?>;" aria-label="<?= sanitizeOutput($book['title_bn']) ?> শুনুন">
                    <?php if (!empty($book['cover_image'])): ?><img class="audio-custom-cover-image" src="<?= sanitizeOutput(publicUrl((string)$book['cover_image'])) ?>" alt="" loading="lazy" decoding="async"><span class="audio-custom-cover-scrim" aria-hidden="true"></span><?php endif; ?>
                    <span class="audio-hub-cover-mark"><?= sanitizeOutput(GraphicEngine::getFirstBengaliChar($book['title_bn'])) ?></span>
                    <span class="audio-hub-cover-genre"><?= sanitizeOutput($book['genre_tag_bn'] ?? 'অডিওবুক') ?></span>
                    <span class="audio-hub-cover-title"><?= sanitizeOutput($book['title_bn']) ?></span>
                    <span class="audio-hub-cover-play">▶</span>
                </a>
                <div class="audio-hub-card-body">
                    <h2><a href="audiobook.php?id=<?= (int)$book['id'] ?>"><?= sanitizeOutput($book['title_bn']) ?></a></h2>
                    <?php if (!empty($book['is_premium'])): ?><div style="margin:4px 0 7px;"><span style="background:#2E2824;color:#FFF7E8;padding:4px 9px;border-radius:999px;font-size:11px;font-weight:800;">🔒 Premium · <?= sanitizeOutput(jufPremiumPriceLabel($book)) ?></span></div><?php endif; ?>
                    <p class="audio-hub-author"><?= sanitizeOutput($book['author_name'] ?? 'অজানা লেখক') ?></p>
                    <?php if (!empty($book['short_desc_bn'])): ?>
                        <p class="audio-hub-desc"><?= sanitizeOutput(unicodeTrim((string)$book['short_desc_bn'], 150)) ?></p>
                    <?php endif; ?>
                    <div class="audio-hub-meta">
                        <?php if (!empty($book['audio_duration_bn'])): ?><span>⏱ <?= sanitizeOutput($book['audio_duration_bn']) ?></span><?php endif; ?>
                        <?php if ($audioChapters > 0): ?><span>☷ <?= to_bengali_number($audioChapters) ?> অধ্যায়</span><?php endif; ?>
                        <span>▶ <?= to_bengali_number($plays) ?> প্লে</span>
                        <span>◎ <?= to_bengali_number($listeners) ?> শ্রোতা</span>
                    </div>
                    <a href="audiobook.php?id=<?= (int)$book['id'] ?>" class="audio-hub-listen-btn"><?= !empty($book['is_premium']) ? 'Premium / preview' : 'শুনতে শুরু করুন' ?> <span>→</span></a>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
