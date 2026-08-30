<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/access.php';

$pdo = getDB();
$csrf_token = generateCSRFToken();
$homeSettings = [];
try {
    $homeSettings = $pdo->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Throwable $e) {
    $homeSettings = [];
}
$hs = static fn(string $key, string $default=''): string => (string)($homeSettings[$key] ?? $default);
$showHero = $hs('show_hero','1') === '1';
$showSearch = $hs('show_search','1') === '1';
$showAuthorCards = $hs('show_author_cards','1') === '1';
$showAudiobooks = $hs('show_audiobooks','1') === '1';
$showGenres = $hs('show_genres','1') === '1';
$showShowcase = $hs('show_showcase','1') === '1';
$showNewReleases = $hs('show_new_releases','1') === '1';
$showAuthorFollow = $hs('show_author_follow','1') === '1';
$showTestimonials = $hs('show_testimonials','1') === '1';
$showNewsletter = $hs('show_newsletter','1') === '1';
$heroCount = max(1,min(5,(int)$hs('hero_count','5')));
$showcasePerPage = max(5,min(40,(int)$hs('showcase_per_page','20')));
$audiobookLimit = max(1,min(20,(int)$hs('audiobook_limit','8')));
$newReleaseLimit = max(1,min(20,(int)$hs('new_release_limit','8')));
$authorLimit = max(4,min(40,(int)$hs('author_limit','18')));
$testimonialLimit = max(1,min(20,(int)$hs('testimonial_limit','8')));


$categories = $pdo->query("
    SELECT c.id, c.name_bn, c.slug, c.theme_color,
           COUNT(DISTINCT b.id) AS book_count,
           COUNT(DISTINCT b.author_id) AS author_count
    FROM categories c
    LEFT JOIN books b ON b.category_id = c.id AND b.status = 'published'
    GROUP BY c.id, c.name_bn, c.slug, c.theme_color
    ORDER BY book_count DESC, c.name_bn ASC
")->fetchAll();

$totalBooks = (int)$pdo->query("SELECT COUNT(*) FROM books WHERE status = 'published'")->fetchColumn();
$totalPages = max(1, (int)ceil($totalBooks / $showcasePerPage));

$showcaseStmt = $pdo->query("
    SELECT b.*, a.name_bn AS author_name 
    FROM books b 
    JOIN authors a ON b.author_id = a.id 
    WHERE b.status = 'published'
    ORDER BY b.id ASC 
    LIMIT {$showcasePerPage}
");
$showcaseBooks = $showcaseStmt->fetchAll();

$audiobooks = $pdo->query("SELECT b.*, a.name_bn AS author_name FROM books b JOIN authors a ON b.author_id = a.id WHERE b.status = 'published' AND b.is_audiobook = 1 ORDER BY b.id DESC LIMIT {$audiobookLimit}")->fetchAll();

$newReleases = $pdo->query("SELECT b.*, a.name_bn AS author_name FROM books b JOIN authors a ON b.author_id = a.id WHERE b.status = 'published' AND b.is_new_release = 1 ORDER BY b.id DESC LIMIT {$newReleaseLimit}")->fetchAll();
if (count($newReleases) < $newReleaseLimit) {
    $needed = $newReleaseLimit - count($newReleases);
    $existingIds = !empty($newReleases) ? implode(',', array_column($newReleases, 'id')) : '0';
    $extraBooks = $pdo->query("SELECT b.*, a.name_bn AS author_name FROM books b JOIN authors a ON b.author_id = a.id WHERE b.status = 'published' AND b.id NOT IN ($existingIds) ORDER BY b.id DESC LIMIT $needed")->fetchAll();
    $newReleases = array_merge($newReleases, $extraBooks);
}

$allAuthors = $pdo->query("SELECT id,name_bn,designation_bn,photo,is_top_author FROM authors ORDER BY is_top_author DESC,id ASC LIMIT {$authorLimit}")->fetchAll();
$testimonials = $pdo->query("SELECT id,user_name_bn,user_location_bn,review_bn FROM testimonials WHERE is_active = 1 ORDER BY id DESC LIMIT {$testimonialLimit}")->fetchAll();

$heroBooks = array_slice($showcaseBooks, 0, $heroCount);

$page_title = $hs('meta_title', $hs('site_title','JUFbook') . ' - বাংলা ই-বুক ও অডিওবুক');
$meta_description = $hs('meta_description','বাংলা ক্লাসিক সাহিত্য, ই-বুক, লেখক পরিচিতি ও অডিওবুক এক জায়গায় পড়ুন এবং শুনুন JUFbook-এ।');
$canonical_url = canonicalUrl('/');
$structured_data = [
    [
        '@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $hs('site_title','JUFbook'), 'url' => $canonical_url,
        'inLanguage' => 'bn',
        'potentialAction' => ['@type' => 'SearchAction', 'target' => canonicalUrl('/search.php') . '?q={search_term_string}', 'query-input' => 'required name=search_term_string'],
    ],
    ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $hs('site_title','JUFbook'), 'url' => $canonical_url, 'logo' => publicUrl('assets/images/logo.png')],
];
$extra_stylesheets = $extra_stylesheets ?? [];
$extra_stylesheets[] = BASE_URL . '/assets/css/home-original-v22.css?v=' . assetVersion('assets/css/home-original-v22.css');
require_once __DIR__ . '/includes/header.php';
?>

        <!-- 2. Cinematic Expanding Cards Hero Carousel -->
        <section class="hero-cinematic-stage" id="hero-stage">
            <div class="hero-cinematic-slider" id="hero-cinematic-slider">
                <?php foreach ($heroBooks as $idx => $hb): 
                    $isActive = ($idx === 0) ? 'active' : '';
                    $bgColor = htmlspecialchars($hb['theme_color'] ?? '#243447', ENT_QUOTES, 'UTF-8');
                ?>
                    <div class="hero-slide-item <?= $isActive; ?>" data-theme="<?= $bgColor; ?>" style="--slide-theme: <?= $bgColor; ?>;">
                        <div class="hero-bg-art-layer">
                            <div class="hero-art-mesh-gradient"></div>
                            <div class="hero-art-blob-1"></div>
                            <div class="hero-art-blob-2"></div>
                            <div class="hero-art-grid-lines"></div>
                        </div>

                        <div class="hero-slide-info">
                            <span class="hero-slide-badge">— <?= sanitizeOutput($hb['genre_tag_bn'] ?? 'বিশেষ সংকলন'); ?> —</span>
                            <h1 class="hero-slide-title"><?= sanitizeOutput($hb['title_bn']); ?></h1>
                            <div class="hero-slide-author">লেখক: <strong><?= sanitizeOutput($hb['author_name']); ?></strong></div>
                            <p class="hero-slide-desc">
                                <?= sanitizeOutput($hb['short_desc_bn'] ?? 'বাঙালির অমর সাহিত্য সম্ভারের এক কালজয়ী সৃষ্টি। ক্লাসিক সাহিত্য পাঠের প্রিমিয়াম ডিজিটাল অভিজ্ঞতা উপভোগ করুন।'); ?>
                            </p>
                            <div class="hero-slide-actions">
                                <a href="details.php?id=<?= (int)$hb['id']; ?>" class="btn-hero-cinematic-primary">পড়তে শুরু করুন</a>
                                <a href="#audiobook" class="btn-hero-cinematic-secondary">অডিওবুক শুনুন</a>
                            </div>
                        </div>

                        <div class="hero-slide-visual">
                            <div class="hero-visual-art-aura"></div>
                            <div class="juf-book-jacket hero-jacket" style="background: <?= $bgColor; ?>;">
                                <div class="juf-jacket-spine"></div>
                                <span class="juf-jacket-genre"><?= sanitizeOutput($hb['genre_tag_bn'] ?? 'উপন্যাস'); ?></span>
                                <div class="juf-jacket-title"><?= sanitizeOutput($hb['title_bn']); ?></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="hero-thumb-queue" id="hero-thumb-queue">
                <?php foreach ($heroBooks as $idx => $hb): ?>
                    <div class="hero-thumb-card <?= ($idx === 0) ? 'current-thumb' : ''; ?>" data-slide-index="<?= $idx; ?>" style="--thumb-bg: <?= htmlspecialchars($hb['theme_color'] ?? '#243447', ENT_QUOTES, 'UTF-8'); ?>;">
                        <div class="thumb-mini-jacket">
                            <span><?= sanitizeOutput($hb['title_bn']); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="hero-cinematic-arrows">
                <button class="hero-cinematic-arrow-btn" id="hero-cine-prev" aria-label="পূর্ববর্তী বই">‹</button>
                <button class="hero-cinematic-arrow-btn" id="hero-cine-next" aria-label="পরবর্তী বই">›</button>
            </div>
        </section>

        <!-- 3. Search Bar Row -->
        <section class="search-pill-row">
            <form class="search-input-box juf-live-search" method="GET" action="<?= BASE_URL ?>/search.php" data-suggest-url="<?= BASE_URL ?>/api/search_suggest.php" role="search">
                <span aria-hidden="true">🔍</span>
                <input name="q" type="search" placeholder="বই, লেখক বা জনরা খুঁজুন..." autocomplete="off">
                <button class="search-submit-btn" type="submit">খুঁজুন</button>
                <div class="juf-search-suggestions" role="listbox" hidden></div>
            </form>
            <div class="search-tags-nav">
                <a href="#showcase">Books</a>
                <a href="<?= BASE_URL ?>/authors.php">Authors</a>
                <a href="<?= BASE_URL ?>/categories.php">Genres</a>
                <a href="<?= BASE_URL ?>/search.php">Lists</a>
            </div>
        </section>

        <!-- 4. Authors Pastel Cards Slider -->
        <section style="margin-bottom: 40px;">
            <div class="section-title-wrap-flex">
                <h2 class="page-section-title" style="margin-bottom: 0;">Authors</h2>
                <div class="slider-nav-ctrl">
                    <button class="slider-ctrl-btn" id="pastel-prev" aria-label="বামে">‹</button>
                    <button class="slider-ctrl-btn" id="pastel-next" aria-label="ডানে">›</button>
                </div>
            </div>

            <div class="sub-tabs-row" id="author-filter-tabs">
                <button class="sub-tab-item active" data-filter="all">Top Authors</button>
                <button class="sub-tab-item" data-filter="indic">Favourite Indic Authors</button>
                <button class="sub-tab-item" data-filter="female">Female Authors</button>
                <button class="sub-tab-item" data-filter="greek">Greek Originals</button>
                <button class="sub-tab-item" data-filter="epic">Epic Authors</button>
            </div>

            <div class="pastel-authors-slider-track" id="pastel-track">
                <div class="pastel-card pastel-card-mint anim-card" data-category="indic all">
                    <h3>Top Authors</h3>
                    <p>রবীন্দ্রনাথ, শরৎচন্দ্র ও শীর্ষ কথাসাহিত্যিকবৃন্দ</p>
                </div>
                <div class="pastel-card pastel-card-peach anim-card" data-category="female all">
                    <h3>Female Authors</h3>
                    <p>মহাশ্বেতা দেবী, আশাপূর্ণা দেবী ও প্রথিতযশা লেখিকাবৃন্দ</p>
                </div>
                <div class="pastel-card pastel-card-coral anim-card" data-category="greek all">
                    <h3>Greek Originals</h3>
                    <p>কালজয়ী ঐতিহাসিক সাহিত্য ও অনুবাদ সমগ্র</p>
                </div>
                <div class="pastel-card pastel-card-lavender anim-card" data-category="epic all">
                    <h3>Epic Authors</h3>
                    <p>মহাকাব্য ও কালজয়ী সাহিত্যের দিকপালগণ</p>
                </div>
            </div>
        </section>

        <!-- 5. Audiobook Slider -->
        <section id="audiobook" style="margin-bottom: 40px;">
            <div class="section-title-wrap-flex">
                <h2 class="page-section-title" style="margin-bottom: 0;">Audiobook</h2>
                <div class="slider-nav-ctrl">
                    <button class="slider-ctrl-btn" id="audio-prev" aria-label="বামে">‹</button>
                    <button class="slider-ctrl-btn" id="audio-next" aria-label="ডানে">›</button>
                </div>
            </div>
            <div class="audiobook-slider-track" id="audio-track">
                <?php foreach ($audiobooks as $ab): ?>
                    <div class="audio-pill-card anim-card">
                        <div class="audio-cover-sq" style="background: <?= $ab['theme_color'] ?? '#243447'; ?>;">
                            <?= GraphicEngine::getFirstBengaliChar($ab['title_bn']); ?>
                        </div>
                        <div class="audio-details">
                            <h4><a href="audiobook.php?id=<?= (int)$ab['id']; ?>" style="color:inherit;text-decoration:none;"><?= sanitizeOutput($ab['title_bn']); ?></a></h4>
                            <p><?= sanitizeOutput($ab['author_name']); ?> • <?= sanitizeOutput($ab['audio_duration_bn'] ?? '৪৫ মি.'); ?></p>
                        </div>
                        <div class="audio-play-circle">▶</div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- 6. Authors by Genres -->
        <section id="genres" style="margin-bottom: 40px;">
            <div class="section-title-wrap-flex">
                <h2 class="page-section-title" style="margin-bottom: 0;">Authors by Genres</h2>
                <div class="slider-nav-ctrl">
                    <button class="slider-ctrl-btn" id="genre-prev" aria-label="বামে">‹</button>
                    <button class="slider-ctrl-btn" id="genre-next" aria-label="ডানে">›</button>
                </div>
            </div>
            <div class="genres-slider-track" id="genre-track">
                <div class="genre-dark-box anim-card"><h4>উপন্যাস</h4><span>১২০+ লেখক</span></div>
                <div class="genre-dark-box anim-card"><h4>কবিতা</h4><span>৮৫+ কবি</span></div>
                <div class="genre-dark-box anim-card"><h4>গোয়েন্দা</h4><span>৪০+ লেখক</span></div>
                <div class="genre-dark-box anim-card"><h4>ইতিহাস</h4><span>৩০+ গবেষক</span></div>
                <div class="genre-dark-box anim-card"><h4>সায়েন্স ফিকশন</h4><span>২৫+ লেখক</span></div>
                <div class="genre-dark-box anim-card"><h4>প্রবন্ধ</h4><span>৫০+ লেখক</span></div>
                <div class="genre-dark-box anim-card"><h4>নাটক</h4><span>৩৫+ নাট্যকার</span></div>
            </div>
        </section>

        <!-- 7. Books Showcase (5x4 Grid - 20 Books + Pagination) -->
        <section id="showcase" class="books-showcase-wrapper">
            <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 24px;">
                <div>
                    <div class="section-overline-label">— লাইব্রেরি কালেকশন —</div>
                    <h2 class="page-section-title" style="margin-bottom: 0;">Books Showcase</h2>
                </div>
                <div style="font-size: 13px; color: var(--text-muted); font-family: var(--font-ui-system);">
                    মোট <strong style="color: var(--accent-rust);"><?= $totalBooks; ?></strong> টি বই
                </div>
            </div>
            
            <div id="showcase-grid-container" class="grid-5-col">
                <?php foreach ($showcaseBooks as $b): ?>
                    <a href="details.php?id=<?= (int)$b['id']; ?>" class="showcase-card-item anim-card">
                        <div class="juf-book-jacket" style="background: <?= $b['theme_color'] ?? '#2B3A42'; ?>;">
                            <div class="juf-jacket-spine"></div>
                            <span class="juf-jacket-genre"><?= sanitizeOutput($b['genre_tag_bn'] ?? 'উপন্যাস'); ?></span>
                            <div class="juf-jacket-title"><?= sanitizeOutput($b['title_bn']); ?></div>
                        </div>
                        <div class="book-under-meta">
                            <div class="book-under-title"><?= sanitizeOutput($b['title_bn']); ?></div>
                            <div class="book-under-author"><?= sanitizeOutput($b['author_name']); ?></div>
                            <div class="book-rating-gold">★★★★★</div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Showcase Pagination Navigation -->
            <div class="pagination-numbers" id="showcase-pagination" data-total-pages="<?= $totalPages; ?>">
                <?php for ($i = 1; $i <= min(5, $totalPages); $i++): ?>
                    <button class="page-num-btn <?= $i === 1 ? 'active' : ''; ?>" data-page="<?= $i; ?>"><?= $i; ?></button>
                <?php endfor; ?>
                <?php if ($totalPages > 1): ?>
                    <button class="page-num-btn" data-page="2">Next »</button>
                <?php endif; ?>
            </div>
        </section>

        <!-- 8. সদ্য প্রকাশিত -->
        <section style="margin-bottom: 50px;">
            <div class="section-overline-label">— নতুন সংযোজন —</div>
            <h2 class="page-section-title" style="margin-bottom: 20px;">সদ্য প্রকাশিত</h2>
            <div class="grid-4-col">
                <?php foreach ($newReleases as $nb): ?>
                    <a href="details.php?id=<?= (int)$nb['id']; ?>" class="showcase-card-item anim-card">
                        <div class="juf-book-jacket" style="background: <?= $nb['theme_color'] ?? '#2B3A42'; ?>;">
                            <div class="juf-jacket-spine"></div>
                            <span class="juf-jacket-genre"><?= sanitizeOutput($nb['genre_tag_bn'] ?? 'গল্প'); ?></span>
                            <div class="juf-jacket-title"><?= sanitizeOutput($nb['title_bn']); ?></div>
                        </div>
                        <div class="book-under-meta">
                            <div class="book-under-title"><?= sanitizeOutput($nb['title_bn']); ?></div>
                            <div class="book-under-author"><?= sanitizeOutput($nb['author_name']); ?></div>
                            <div class="book-rating-gold">★★★★★</div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- 9. প্রিয় লেখকদের অনুসরণ করুন -->
        <section id="authors" class="text-center" style="margin-bottom: 50px;">
            <div class="section-overline-label">— লেখকদের জগৎ —</div>
            <h2 class="page-section-title" style="margin-bottom: 6px;">প্রিয় লেখকদের অনুসরণ করুন</h2>
            <p style="color: #666; font-size: 14px; margin-bottom: 24px; font-family: var(--font-ui-system);">নতুন বই প্রকাশ হলেই জানতে পারবেন আপনার প্রিয় লেখকের কাছ থেকে।</p>
            
            <div class="authors-premium-slider-wrapper">
                <button class="author-nav-arrow arrow-left" id="author-scroll-left">‹</button>
                <div class="authors-circle-slider-track" id="authors-circle-track">
                    <?php foreach ($allAuthors as $a): ?>
                        <a href="author.php?id=<?= (int)$a['id']; ?>" class="author-circle-unit anim-card" style="color:inherit;text-decoration:none;">
                            <div class="author-circle-disc" style="background: <?= ['#2B3D4F', '#4A2E2B', '#1F3F35', '#4A3B32', '#34253A', '#1E3A4C'][abs(crc32($a['name_bn'])) % 6]; ?>;">
                                <span class="author-initial-char"><?= GraphicEngine::getFirstBengaliChar($a['name_bn']); ?></span>
                            </div>
                            <div class="author-circle-name"><?= sanitizeOutput($a['name_bn']); ?></div>
                            <div class="author-circle-title"><?= sanitizeOutput($a['designation_bn'] ?? 'সাহিত্যিক'); ?></div>
                        </a>
                    <?php endforeach; ?>
                </div>
                <button class="author-nav-arrow arrow-right" id="author-scroll-right">›</button>
            </div>
        </section>

        <!-- 10. Readers Review -->
        <section style="margin-bottom: 50px;">
            <div class="section-overline-label text-center">— পাঠকের মতামত —</div>
            <h2 class="page-section-title text-center" style="margin-bottom: 20px;">যারা প্রতিদিন JUF-এ পড়েন</h2>
            
            <div class="testimonials-slider-box">
                <div class="testimonials-track" id="testimonial-track">
                    <?php foreach ($testimonials as $t): ?>
                        <div class="testimonial-card-white anim-card">
                            <div class="quote-mark">“</div>
                            <p style="font-size:14px; color:#444; margin-bottom:14px;"><?= sanitizeOutput($t['review_bn']); ?></p>
                            <div>
                                <h5 style="font-size: 14px; font-weight: 700;"><?= sanitizeOutput($t['user_name_bn']); ?></h5>
                                <span style="font-size: 12px; color: #888;"><?= sanitizeOutput($t['user_location_bn']); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <!-- 11. Newsletter -->
        <section class="newsletter-premium-wrapper">
            <h2 class="page-section-title">নতুন বই আর বিশেষ অফার সবার আগে পান</h2>
            <p style="font-size:14px; color:#665C54; margin-bottom:24px;">প্রতি সপ্তাহে নির্বাচিত কালজয়ী ক্লাসিক বইয়ের আপডেট পান।</p>
            
            <form id="newsletter-pill-form" class="newsletter-luxury-pill">
                <input type="hidden" id="csrf_token_field" value="<?= $csrf_token; ?>">
                <div class="pill-input-wrap">
                    <input type="email" id="newsletter-email" class="newsletter-luxury-input" placeholder="আপনার ইমেইল ঠিকানা লিখুন..." required>
                </div>
                <button type="submit" class="newsletter-luxury-btn">সাবস্ক্রাইব</button>
            </form>
        </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>