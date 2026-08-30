<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/access.php';

require_login();

$pdo = getDB();
$userId = (int)$_SESSION['user_id'];

try {
    $stmt = $pdo->prepare('SELECT id,name,email,password_hash,session_version,last_login_at,password_changed_at,email_verified_at,created_at FROM users WHERE id=? LIMIT 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
} catch (PDOException $e) {
    $stmt = $pdo->prepare('SELECT id,name,email,password_hash,created_at FROM users WHERE id=? LIMIT 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
}
if (!$user) {
    clearUserAuthSession();
    header('Location: login.php');
    exit;
}

$profileMessage = '';
$securityMessage = '';
$securityError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $securityError = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে।';
    } elseif (!sessionRateLimit('profile_password_change', 5, 3600)) {
        $securityError = 'অল্প সময়ে অনেকবার পাসওয়ার্ড পরিবর্তনের চেষ্টা হয়েছে। পরে আবার চেষ্টা করুন।';
    } else {
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');
        if (!password_verify($currentPassword, (string)($user['password_hash'] ?? ''))) {
            usleep(250000);
            $securityError = 'বর্তমান পাসওয়ার্ড সঠিক নয়।';
        } elseif (strlen($newPassword) < 10 || strlen($newPassword) > 72) {
            $securityError = 'নতুন পাসওয়ার্ড ১০ থেকে ৭২ bytes-এর মধ্যে হতে হবে।';
        } elseif ($newPassword !== $confirmPassword) {
            $securityError = 'নতুন পাসওয়ার্ড দুইবার একইভাবে লিখুন।';
        } elseif (password_verify($newPassword, (string)$user['password_hash'])) {
            $securityError = 'নতুন পাসওয়ার্ডটি বর্তমান পাসওয়ার্ড থেকে আলাদা হতে হবে।';
        } else {
            try {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE users SET password_hash=?,password_changed_at=NOW(),session_version=session_version+1,failed_logins=0,lockout_until=NULL WHERE id=?')
                    ->execute([$hash, $userId]);
                try { $pdo->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$userId]); } catch (PDOException $ignored) {}
                $versionStmt = $pdo->prepare('SELECT session_version,password_changed_at FROM users WHERE id=?');
                $versionStmt->execute([$userId]);
                $securityRow = $versionStmt->fetch() ?: [];
                $pdo->commit();
                $_SESSION['user_session_version'] = (int)($securityRow['session_version'] ?? ((int)($_SESSION['user_session_version'] ?? 0) + 1));
                $user['password_hash'] = $hash;
                $user['password_changed_at'] = $securityRow['password_changed_at'] ?? date('Y-m-d H:i:s');
                resetSessionRateLimit('profile_password_change');
                session_regenerate_id(true);
                $securityMessage = 'পাসওয়ার্ড পরিবর্তন হয়েছে। অন্য পুরোনো সেশনগুলো বাতিল করা হয়েছে।';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('User password change failed: ' . $e->getMessage());
                $securityError = 'পাসওয়ার্ড পরিবর্তন করা যায়নি। config/schema_update.sql প্রয়োগ করা আছে কি না পরীক্ষা করুন।';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_bookshelf'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $profileMessage = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে।';
    } else {
        $removeBookId = (int)($_POST['book_id'] ?? 0);
        if ($removeBookId > 0) {
            try {
                $pdo->prepare('DELETE FROM user_bookshelf WHERE user_id=? AND book_id=?')->execute([$userId, $removeBookId]);
                $profileMessage = 'বইটি বুকশেলফ থেকে সরানো হয়েছে।';
            } catch (Throwable $e) {
                error_log('Profile bookshelf remove failed: ' . $e->getMessage());
                $profileMessage = 'বুকশেলফ আপডেট করা যায়নি।';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unfollow_author'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $profileMessage = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে।';
    } else {
        $removeAuthorId = (int)($_POST['author_id'] ?? 0);
        if ($removeAuthorId > 0) {
            try {
                $pdo->prepare('DELETE FROM user_author_follows WHERE user_id=? AND author_id=?')->execute([$userId, $removeAuthorId]);
                $profileMessage = 'লেখকটিকে অনুসরণ তালিকা থেকে সরানো হয়েছে।';
                unset($_SESSION['juf_notifications_synced']);
            } catch (Throwable $e) {
                error_log('Profile author unfollow failed: ' . $e->getMessage());
                $profileMessage = 'অনুসরণ তালিকা আপডেট করা যায়নি।';
            }
        }
    }
}

$followedAuthors = [];
$followedAuthorReleases = [];
$followFeatureReady = true;
try {
    $followStmt = $pdo->prepare(
        "SELECT f.author_id,f.created_at AS followed_at,a.name_bn,a.designation_bn,a.photo,
                (SELECT COUNT(*) FROM books b WHERE b.author_id=a.id AND b.status='published') AS book_count
         FROM user_author_follows f
         JOIN authors a ON a.id=f.author_id
         WHERE f.user_id=?
         ORDER BY f.created_at DESC
         LIMIT 24"
    );
    $followStmt->execute([$userId]);
    $followedAuthors = $followStmt->fetchAll();

    $releaseStmt = $pdo->prepare(
        "SELECT b.id,b.title_bn,b.genre_tag_bn,b.theme_color,b.cover_image,b.is_audiobook,b.created_at,
                a.id AS author_id,a.name_bn AS author_name,f.created_at AS followed_at
         FROM user_author_follows f
         JOIN authors a ON a.id=f.author_id
         JOIN books b ON b.author_id=a.id AND b.status='published' AND b.created_at>=f.created_at
         WHERE f.user_id=?
         ORDER BY b.created_at DESC,b.id DESC
         LIMIT 12"
    );
    $releaseStmt->execute([$userId]);
    $followedAuthorReleases = $releaseStmt->fetchAll();
} catch (Throwable $e) {
    $followFeatureReady = false;
    error_log('Profile author-follow query failed: ' . $e->getMessage());
}

$bookshelfBooks = [];
$recentBookmarks = [];
$recentHighlights = [];
try {
    $shelfStmt = $pdo->prepare(
        "SELECT bs.book_id,bs.created_at AS shelved_at,b.title_bn,b.genre_tag_bn,b.theme_color,b.cover_image,b.is_audiobook,
                a.name_bn AS author_name,
                (SELECT c.id FROM chapters c WHERE c.book_id=b.id AND c.status='published' ORDER BY c.chapter_number ASC,c.id ASC LIMIT 1) AS first_chapter_id
         FROM user_bookshelf bs
         JOIN books b ON b.id=bs.book_id AND b.status='published'
         LEFT JOIN authors a ON a.id=b.author_id
         WHERE bs.user_id=?
         ORDER BY bs.created_at DESC
         LIMIT 24"
    );
    $shelfStmt->execute([$userId]);
    $bookshelfBooks = $shelfStmt->fetchAll();

    $bookmarkStmt = $pdo->prepare(
        "SELECT rb.id,rb.book_id,rb.chapter_id,rb.position_percent,rb.label_bn,rb.updated_at,
                b.title_bn,c.chapter_title_bn,c.chapter_number
         FROM reader_bookmarks rb
         JOIN books b ON b.id=rb.book_id AND b.status='published'
         JOIN chapters c ON c.id=rb.chapter_id AND c.status='published'
         WHERE rb.user_id=?
         ORDER BY rb.updated_at DESC
         LIMIT 12"
    );
    $bookmarkStmt->execute([$userId]);
    $recentBookmarks = $bookmarkStmt->fetchAll();

    $highlightStmt = $pdo->prepare(
        "SELECT rh.id,rh.book_id,rh.chapter_id,rh.selected_text,rh.highlight_style,rh.created_at,
                b.title_bn,c.chapter_title_bn,c.chapter_number
         FROM reader_highlights rh
         JOIN books b ON b.id=rh.book_id AND b.status='published'
         JOIN chapters c ON c.id=rh.chapter_id AND c.status='published'
         WHERE rh.user_id=?
         ORDER BY rh.created_at DESC
         LIMIT 12"
    );
    $highlightStmt->execute([$userId]);
    $recentHighlights = $highlightStmt->fetchAll();
} catch (Throwable $e) {
    error_log('Profile library query failed: ' . $e->getMessage());
}

$historyBooks = [];
try {
    $historyStmt = $pdo->prepare(
        "SELECT rh.book_id,rh.last_chapter_id,rh.last_position_percent,rh.completed_at,rh.updated_at,
                b.title_bn,b.genre_tag_bn,b.theme_color,b.cover_image,b.is_audiobook,
                a.name_bn AS author_name,
                lc.chapter_title_bn,lc.chapter_number,
                (SELECT COUNT(*) FROM chapters ct WHERE ct.book_id=b.id AND ct.status='published') AS total_chapters,
                (SELECT COUNT(*) FROM chapters cp WHERE cp.book_id=b.id AND cp.status='published' AND cp.chapter_number<=lc.chapter_number) AS chapter_position
         FROM reading_history rh
         JOIN books b ON b.id=rh.book_id AND b.status='published'
         LEFT JOIN authors a ON a.id=b.author_id
         LEFT JOIN chapters lc ON lc.id=rh.last_chapter_id AND lc.status='published'
         WHERE rh.user_id=?
         ORDER BY rh.updated_at DESC
         LIMIT 12"
    );
    $historyStmt->execute([$userId]);
    $historyBooks = $historyStmt->fetchAll();
} catch (Throwable $e) {
    error_log('Profile reading history query failed: ' . $e->getMessage());
}

foreach ($historyBooks as &$book) {
    $total = max(1, (int)($book['total_chapters'] ?? 0));
    $position = max(1, (int)($book['chapter_position'] ?? 1));
    $chapterPct = max(0.0, min(100.0, (float)($book['last_position_percent'] ?? 0)));
    $overall = (($position - 1) + ($chapterPct / 100)) / $total * 100;
    if (!empty($book['completed_at'])) {
        $overall = 100.0;
    }
    $book['overall_progress'] = max(0, min(100, (int)round($overall)));
}
unset($book);

$premiumLibrary = [];
try {
    $premiumStmt = $pdo->prepare(
        "SELECT b.id,b.title_bn,b.genre_tag_bn,b.theme_color,b.cover_image,b.is_audiobook,b.price,b.currency,
                a.name_bn AS author_name,MAX(p.purchased_at) AS access_at,
                (SELECT c.id FROM chapters c WHERE c.book_id=b.id AND c.status='published' ORDER BY c.chapter_number ASC,c.id ASC LIMIT 1) AS first_chapter_id
         FROM purchases p
         JOIN books b ON b.id=p.book_id AND b.status='published' AND b.is_premium=1
         LEFT JOIN authors a ON a.id=b.author_id
         WHERE p.user_id=? AND LOWER(p.payment_status) IN ('completed','paid','success','granted')
         GROUP BY b.id,b.title_bn,b.genre_tag_bn,b.theme_color,b.cover_image,b.is_audiobook,b.price,b.currency,a.name_bn
         ORDER BY access_at DESC LIMIT 24"
    );
    $premiumStmt->execute([$userId]);
    $premiumLibrary = $premiumStmt->fetchAll();
} catch (Throwable $e) {
    error_log('Profile premium library query failed: ' . $e->getMessage());
}

$profileCsrf = generateCSRFToken();

$page_title = 'আমার প্রোফাইল | JUFbook';
$meta_robots = 'noindex, nofollow';
$canonical_url = canonicalUrl('/profile.php');
require_once __DIR__ . '/includes/header.php';
?>

<div class="container" style="margin-top:40px;margin-bottom:70px;">
    <div style="display:flex;flex-wrap:wrap;gap:35px;align-items:flex-start;">
        <aside style="flex:0 0 280px;max-width:320px;">
            <div style="background:#fff;padding:30px 20px;border-radius:20px;border:1px solid #ECE5D8;text-align:center;">
                <div style="width:75px;height:75px;background:rgba(186,78,44,.1);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;font-family:var(--font-heading);font-size:28px;color:var(--accent-rust);font-weight:700;">
                    <?= sanitizeOutput(unicodeSubstr((string)($user['name'] ?? 'প'), 0, 1)) ?>
                </div>
                <h3 style="margin:0 0 4px;font-family:var(--font-heading);font-size:18px;"><?= sanitizeOutput($user['name'] ?? 'সম্মানিত পাঠক') ?></h3>
                <p style="color:var(--text-muted);font-size:13px;margin:0 0 5px;"><?= sanitizeOutput($user['email'] ?? '') ?></p>
                <p style="font-size:11px;margin:0 0 8px;color:<?= !empty($user['email_verified_at']) ? '#1F6E3B' : '#A44D35' ?>;font-weight:700;"><?= !empty($user['email_verified_at']) ? '✓ ইমেইল verified' : '• ইমেইল verification বাকি' ?></p>
                <p style="color:#999;font-size:11px;margin:0 0 20px;">সদস্য হয়েছেন <?= sanitizeOutput(date('d M Y', strtotime((string)$user['created_at']))) ?></p>
                <a href="<?= BASE_URL ?>/account.php" class="btn-hero-cinematic-secondary" style="display:block;text-decoration:none;margin-bottom:10px;font-size:13px;">Account & Privacy</a>

                <?php if (!empty($_SESSION['admin_logged_in'])): ?>
                    <a href="<?= BASE_URL ?>/admin/index.php" class="btn-hero-cinematic-primary" style="display:block;text-decoration:none;margin-bottom:10px;font-size:13.5px;">অ্যাডমিন ড্যাশবোর্ড</a>
                <?php endif; ?>
                <form method="post" action="<?= BASE_URL ?>/logout.php" style="margin-top:15px;">
                    <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($profileCsrf) ?>">
                    <button type="submit" style="display:block;width:100%;border:0;background:none;color:#EF4444;font-size:13.5px;font-weight:600;cursor:pointer;">🚪 লগআউট করুন</button>
                </form>
            </div>
        </aside>

        <section style="flex:1;min-width:300px;">
            <div id="account-security" style="background:#fff;border:1px solid #ECE5D8;border-radius:18px;padding:22px;margin-bottom:38px;">
                <div class="section-overline-label">— অ্যাকাউন্ট নিরাপত্তা —</div>
                <h2 class="page-section-title" style="font-size:22px;margin:3px 0 14px;">পাসওয়ার্ড ও সেশন</h2>
                <?php if ($securityMessage !== ''): ?><div style="background:#EAF6ED;color:#1F6E3B;padding:10px 12px;border-radius:9px;margin-bottom:13px;font-size:13px;"><?= sanitizeOutput($securityMessage) ?></div><?php endif; ?>
                <?php if ($securityError !== ''): ?><div style="background:#FDE8E8;color:#B91C1C;padding:10px 12px;border-radius:9px;margin-bottom:13px;font-size:13px;"><?= sanitizeOutput($securityError) ?></div><?php endif; ?>
                <div style="display:flex;gap:18px;flex-wrap:wrap;margin-bottom:16px;font-size:12px;color:#777;">
                    <span>শেষ লগইন: <?= !empty($user['last_login_at']) ? sanitizeOutput(date('d M Y, H:i', strtotime((string)$user['last_login_at']))) : 'তথ্য নেই' ?></span>
                    <span>পাসওয়ার্ড পরিবর্তন: <?= !empty($user['password_changed_at']) ? sanitizeOutput(date('d M Y', strtotime((string)$user['password_changed_at']))) : 'তথ্য নেই' ?></span>
                </div>
                <form method="POST" style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;align-items:end;" class="profile-security-form">
                    <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($profileCsrf) ?>">
                    <label style="font-size:12px;font-weight:700;">বর্তমান পাসওয়ার্ড<input type="password" name="current_password" required maxlength="128" autocomplete="current-password" style="width:100%;box-sizing:border-box;margin-top:5px;padding:10px;border:1px solid #DCD5C8;border-radius:8px;"></label>
                    <label style="font-size:12px;font-weight:700;">নতুন পাসওয়ার্ড<input type="password" name="new_password" required minlength="10" maxlength="72" autocomplete="new-password" style="width:100%;box-sizing:border-box;margin-top:5px;padding:10px;border:1px solid #DCD5C8;border-radius:8px;"></label>
                    <label style="font-size:12px;font-weight:700;">আবার লিখুন<input type="password" name="confirm_password" required minlength="10" maxlength="72" autocomplete="new-password" style="width:100%;box-sizing:border-box;margin-top:5px;padding:10px;border:1px solid #DCD5C8;border-radius:8px;"></label>
                    <div style="grid-column:1/-1;"><button type="submit" name="change_password" value="1" class="btn-hero-cinematic-secondary" style="border-width:1px;padding:10px 18px;cursor:pointer;">পাসওয়ার্ড পরিবর্তন করুন</button></div>
                </form>
            </div>

            <section id="premium-library" style="margin-bottom:46px;">
                <div class="section-overline-label">— Premium —</div>
                <div style="display:flex;justify-content:space-between;gap:14px;align-items:end;flex-wrap:wrap;margin-bottom:18px;">
                    <h2 class="page-section-title" style="margin:0;">আমার Premium Library</h2>
                    <span style="font-size:12px;color:#777;"><?= to_bengali_number(count($premiumLibrary)) ?> টি unlocked বই</span>
                </div>
                <?php if (!$premiumLibrary): ?>
                    <div style="background:#FFFDF8;border:1px solid #E7DDD0;border-radius:16px;padding:22px;color:#6B625A;line-height:1.7;">আপনার কোনো Premium বই এখনো unlocked নেই। অনলাইন Premium checkout চালু হলে কেনা বইগুলো এখানে দেখা যাবে।</div>
                <?php else: ?>
                    <div class="profile-premium-grid" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;">
                        <?php foreach ($premiumLibrary as $pb): ?>
                            <article style="background:#2E2925;color:#FFF8EC;border-radius:18px;padding:17px;display:grid;grid-template-columns:82px 1fr;gap:15px;align-items:center;">
                                <a href="<?= BASE_URL ?>/details.php?id=<?= (int)$pb['id'] ?>" style="text-decoration:none;">
                                    <div class="juf-book-jacket<?= !empty($pb['cover_image']) ? ' juf-book-jacket-custom' : '' ?>" style="background:<?= sanitizeOutput(normalizeThemeColor($pb['theme_color'] ?? null, '#243447')) ?>;width:82px;min-height:118px;">
                                        <?php if (!empty($pb['cover_image'])): ?><img class="juf-book-cover-image" src="<?= sanitizeOutput(publicUrl((string)$pb['cover_image'])) ?>" alt="" loading="lazy" decoding="async"><?php endif; ?><div class="juf-jacket-spine"></div><span class="juf-jacket-genre"><?= sanitizeOutput($pb['genre_tag_bn'] ?? 'Premium') ?></span><div class="juf-jacket-title"><?= sanitizeOutput($pb['title_bn']) ?></div>
                                    </div>
                                </a>
                                <div style="min-width:0;"><div style="font-size:11px;color:#F0C98A;font-weight:800;margin-bottom:4px;">✓ UNLOCKED · <?= sanitizeOutput(jufPremiumPriceLabel($pb)) ?></div><h3 style="font-family:var(--font-heading);font-size:17px;margin:0 0 4px;color:#fff;"><?= sanitizeOutput($pb['title_bn']) ?></h3><p style="font-size:12px;color:#D7CCC0;margin:0 0 10px;"><?= sanitizeOutput($pb['author_name'] ?? '') ?></p><div style="display:flex;gap:10px;flex-wrap:wrap;"><?php if (!empty($pb['first_chapter_id'])): ?><a href="<?= BASE_URL ?>/read.php?book_id=<?= (int)$pb['id'] ?>&chapter_id=<?= (int)$pb['first_chapter_id'] ?>" style="color:#FFE2A8;font-size:12px;font-weight:800;text-decoration:none;">পড়ুন →</a><?php endif; ?><?php if (!empty($pb['is_audiobook'])): ?><a href="<?= BASE_URL ?>/audiobook.php?id=<?= (int)$pb['id'] ?>" style="color:#CFE8FF;font-size:12px;font-weight:800;text-decoration:none;">শুনুন →</a><?php endif; ?></div></div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <div id="bookshelf" class="section-overline-label">— আপনার লাইব্রেরি —</div>
            <div style="display:flex;justify-content:space-between;gap:14px;align-items:end;flex-wrap:wrap;margin-bottom:20px;">
                <h2 class="page-section-title" style="margin:0;">আমার বুকশেলফ</h2>
                <span style="font-size:12px;color:#777;"><?= to_bengali_number(count($bookshelfBooks)) ?> টি সংরক্ষিত বই</span>
            </div>
            <?php if ($profileMessage !== ''): ?>
                <div style="background:#FFF7ED;border:1px solid #F1D8C8;color:#8A3D25;padding:10px 14px;border-radius:10px;margin-bottom:16px;font-size:13px;"><?= sanitizeOutput($profileMessage) ?></div>
            <?php endif; ?>

            <?php if (!$bookshelfBooks): ?>
                <div style="background:#fff;border:1px solid #ECE5D8;border-radius:18px;padding:30px;text-align:center;margin-bottom:42px;">
                    <h3 style="font-family:var(--font-heading);margin:0 0 8px;">আপনার বুকশেলফ এখনো খালি</h3>
                    <p style="color:#777;margin:0 0 18px;line-height:1.7;">বইয়ের বিস্তারিত পেজ থেকে “বুকশেলফে রাখুন” নির্বাচন করলে বইগুলো এখানে পাওয়া যাবে।</p>
                    <a href="<?= BASE_URL ?>/search.php" class="btn-hero-cinematic-primary" style="display:inline-block;text-decoration:none;">বই খুঁজুন</a>
                </div>
            <?php else: ?>
                <div class="profile-shelf-grid" style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px;margin-bottom:46px;">
                    <?php foreach ($bookshelfBooks as $shelfBook):
                        $shelfUrl = !empty($shelfBook['first_chapter_id'])
                            ? BASE_URL . '/read.php?book_id=' . (int)$shelfBook['book_id'] . '&chapter_id=' . (int)$shelfBook['first_chapter_id']
                            : BASE_URL . '/details.php?id=' . (int)$shelfBook['book_id'];
                    ?>
                        <article style="background:#fff;border:1px solid #ECE5D8;border-radius:16px;padding:14px;display:grid;grid-template-columns:86px 1fr;gap:14px;align-items:center;min-width:0;">
                            <a href="<?= BASE_URL ?>/details.php?id=<?= (int)$shelfBook['book_id'] ?>" style="text-decoration:none;">
                                <div class="juf-book-jacket<?= !empty($shelfBook['cover_image']) ? ' juf-book-jacket-custom' : '' ?>" style="background:<?= sanitizeOutput(normalizeThemeColor($shelfBook['theme_color'] ?? null, '#243447')) ?>;width:86px;min-height:126px;">
                                    <?php if (!empty($shelfBook['cover_image'])): ?><img class="juf-book-cover-image" src="<?= sanitizeOutput(publicUrl((string)$shelfBook['cover_image'])) ?>" alt="" loading="lazy" decoding="async"><?php endif; ?>
                                    <div class="juf-jacket-spine"></div>
                                    <span class="juf-jacket-genre"><?= sanitizeOutput($shelfBook['genre_tag_bn'] ?? 'উপন্যাস') ?></span>
                                    <div class="juf-jacket-title" style="font-size:14px;"><?= sanitizeOutput($shelfBook['title_bn']) ?></div>
                                </div>
                            </a>
                            <div style="min-width:0;">
                                <h3 style="font-family:var(--font-heading);font-size:16px;margin:0 0 4px;line-height:1.4;"><a href="<?= BASE_URL ?>/details.php?id=<?= (int)$shelfBook['book_id'] ?>" style="color:#1C1917;text-decoration:none;"><?= sanitizeOutput($shelfBook['title_bn']) ?></a></h3>
                                <p style="font-size:11.5px;color:#777;margin:0 0 10px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= sanitizeOutput($shelfBook['author_name'] ?? 'অজানা লেখক') ?></p>
                                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                                    <a href="<?= $shelfUrl ?>" style="font-size:11.5px;color:var(--accent-rust);font-weight:700;text-decoration:none;">পড়ুন →</a>
                                    <form method="POST" style="margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($profileCsrf) ?>">
                                        <input type="hidden" name="book_id" value="<?= (int)$shelfBook['book_id'] ?>">
                                        <button type="submit" name="remove_bookshelf" value="1" style="border:0;background:none;padding:0;color:#9A8D84;font:inherit;font-size:11px;cursor:pointer;">সরান</button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div id="following" style="margin-top:50px;">
                <div class="section-overline-label">— লেখক অনুসরণ —</div>
                <div style="display:flex;justify-content:space-between;gap:14px;align-items:end;flex-wrap:wrap;margin-bottom:20px;">
                    <h2 class="page-section-title" style="margin:0;">অনুসরণ করা লেখক</h2>
                    <a href="<?= BASE_URL ?>/authors.php" style="font-size:12px;color:var(--accent-rust);font-weight:700;text-decoration:none;">আরও লেখক দেখুন →</a>
                </div>
                <?php if (!$followFeatureReady): ?>
                    <div style="background:#FFF7ED;border:1px solid #F1D8C8;color:#8A3D25;padding:14px;border-radius:12px;margin-bottom:24px;">Author Follow ফিচারের database migration এখনো প্রয়োগ হয়নি।</div>
                <?php elseif (!$followedAuthors): ?>
                    <div style="background:#fff;border:1px solid #ECE5D8;border-radius:18px;padding:28px;text-align:center;margin-bottom:34px;">
                        <p style="color:#777;margin:0 0 16px;line-height:1.7;">কোনো লেখককে এখনো অনুসরণ করেননি। লেখকের প্রোফাইলে গিয়ে Follow করলে নতুন প্রকাশনার আপডেট এখানে পাবেন।</p>
                        <a href="<?= BASE_URL ?>/authors.php" class="btn-hero-cinematic-secondary" style="display:inline-block;text-decoration:none;">লেখক খুঁজুন</a>
                    </div>
                <?php else: ?>
                    <div class="profile-follow-grid" style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:30px;">
                        <?php foreach ($followedAuthors as $fa): ?>
                            <article style="background:#fff;border:1px solid #ECE5D8;border-radius:16px;padding:15px;display:flex;gap:12px;align-items:center;min-width:0;">
                                <a href="<?= BASE_URL ?>/author.php?id=<?= (int)$fa['author_id'] ?>" style="width:52px;height:52px;flex:0 0 52px;border-radius:50%;padding:2px;background:#F4EEE6;text-decoration:none;overflow:hidden;"><?= GraphicEngine::renderAuthorAvatar((string)$fa['name_bn'], $fa['photo'] ?? null) ?></a>
                                <div style="min-width:0;flex:1;">
                                    <strong style="display:block;font-size:13.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><a href="<?= BASE_URL ?>/author.php?id=<?= (int)$fa['author_id'] ?>" style="color:#2E2925;text-decoration:none;"><?= sanitizeOutput($fa['name_bn']) ?></a></strong>
                                    <span style="display:block;font-size:11px;color:#777;margin:2px 0 6px;"><?= to_bengali_number((int)$fa['book_count']) ?> টি বই</span>
                                    <form method="POST" style="margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($profileCsrf) ?>">
                                        <input type="hidden" name="author_id" value="<?= (int)$fa['author_id'] ?>">
                                        <button type="submit" name="unfollow_author" value="1" style="border:0;background:none;color:#9A6B5C;font-size:10.5px;font-weight:700;padding:0;cursor:pointer;">অনুসরণ বন্ধ করুন</button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <div style="display:flex;justify-content:space-between;gap:12px;align-items:end;flex-wrap:wrap;margin-bottom:14px;">
                        <h3 style="font-family:var(--font-heading);font-size:19px;margin:0;">অনুসরণের পর নতুন প্রকাশনা</h3>
                        <span style="font-size:11px;color:#777;"><?= to_bengali_number(count($followedAuthorReleases)) ?> টি সাম্প্রতিক</span>
                    </div>
                    <?php if (!$followedAuthorReleases): ?>
                        <p style="background:#fff;border:1px solid #ECE5D8;border-radius:14px;padding:18px;color:#777;margin:0 0 38px;">আপনি অনুসরণ শুরু করার পর এখনো নতুন কোনো বই প্রকাশিত হয়নি।</p>
                    <?php else: ?>
                        <div class="profile-follow-release-grid" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-bottom:42px;">
                            <?php foreach ($followedAuthorReleases as $release): ?>
                                <a href="<?= BASE_URL ?>/details.php?id=<?= (int)$release['id'] ?>" style="background:#fff;border:1px solid #ECE5D8;border-radius:14px;padding:13px;display:grid;grid-template-columns:62px 1fr;gap:12px;text-decoration:none;color:inherit;align-items:center;">
                                    <div class="juf-book-jacket<?= !empty($release['cover_image']) ? ' juf-book-jacket-custom' : '' ?>" style="background:<?= sanitizeOutput(normalizeThemeColor($release['theme_color'] ?? null, '#243447')) ?>;width:62px;min-height:88px;"><?php if (!empty($release['cover_image'])): ?><img class="juf-book-cover-image" src="<?= sanitizeOutput(publicUrl((string)$release['cover_image'])) ?>" alt="" loading="lazy" decoding="async"><?php endif; ?><div class="juf-jacket-spine"></div><span class="juf-jacket-genre" style="font-size:7px;"><?= sanitizeOutput($release['genre_tag_bn'] ?? 'বই') ?></span><div class="juf-jacket-title" style="font-size:10px;"><?= sanitizeOutput($release['title_bn']) ?></div></div>
                                    <div style="min-width:0;"><strong style="display:block;font-family:var(--font-heading);font-size:14px;line-height:1.4;margin-bottom:4px;"><?= sanitizeOutput($release['title_bn']) ?></strong><span style="display:block;font-size:11px;color:#777;"><?= sanitizeOutput($release['author_name']) ?><?= !empty($release['is_audiobook']) ? ' · অডিওবুক' : '' ?></span><span style="display:block;font-size:10.5px;color:var(--accent-rust);font-weight:700;margin-top:6px;"><?= sanitizeOutput(date('d M Y', strtotime((string)$release['created_at']))) ?></span></div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="section-overline-label">— পড়ার অগ্রগতি —</div>
            <div style="display:flex;justify-content:space-between;gap:14px;align-items:end;flex-wrap:wrap;margin-bottom:25px;">
                <h2 class="page-section-title" style="margin:0;">পড়ার ইতিহাস ও অগ্রগতি</h2>
                <span style="font-size:12px;color:#777;"><?= to_bengali_number(count($historyBooks)) ?> টি সাম্প্রতিক বই</span>
            </div>

            <?php if (!$historyBooks): ?>
                <div style="background:#fff;border:1px solid #ECE5D8;border-radius:18px;padding:38px;text-align:center;">
                    <h3 style="font-family:var(--font-heading);margin:0 0 8px;">এখনো পড়া শুরু হয়নি</h3>
                    <p style="color:#777;margin:0 0 20px;line-height:1.7;">কোনো বইয়ের অধ্যায় খুললেই এখানে আপনার শেষ পড়া অধ্যায় এবং অগ্রগতি দেখা যাবে।</p>
                    <a href="<?= BASE_URL ?>/search.php" class="btn-hero-cinematic-primary" style="display:inline-block;text-decoration:none;">বই খুঁজুন</a>
                </div>
            <?php else: ?>
                <div class="profile-reading-grid" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;">
                    <?php foreach ($historyBooks as $book):
                        $continueUrl = !empty($book['last_chapter_id'])
                            ? BASE_URL . '/read.php?book_id=' . (int)$book['book_id'] . '&chapter_id=' . (int)$book['last_chapter_id']
                            : BASE_URL . '/details.php?id=' . (int)$book['book_id'];
                        $progress = (int)$book['overall_progress'];
                    ?>
                        <article style="background:#fff;border:1px solid #ECE5D8;border-radius:18px;padding:18px;display:grid;grid-template-columns:110px 1fr;gap:18px;align-items:center;">
                            <a href="<?= $continueUrl ?>" style="text-decoration:none;">
                                <div class="juf-book-jacket<?= !empty($book['cover_image']) ? ' juf-book-jacket-custom' : '' ?>" style="background:<?= sanitizeOutput(normalizeThemeColor($book['theme_color'] ?? null, '#243447')) ?>;width:110px;min-height:155px;">
                                    <?php if (!empty($book['cover_image'])): ?><img class="juf-book-cover-image" src="<?= sanitizeOutput(publicUrl((string)$book['cover_image'])) ?>" alt="" loading="lazy" decoding="async"><?php endif; ?>
                                    <div class="juf-jacket-spine"></div>
                                    <span class="juf-jacket-genre"><?= sanitizeOutput($book['genre_tag_bn'] ?? 'উপন্যাস') ?></span>
                                    <div class="juf-jacket-title"><?= sanitizeOutput($book['title_bn']) ?></div>
                                </div>
                            </a>
                            <div style="min-width:0;">
                                <div style="font-size:11px;color:var(--accent-rust);font-weight:700;margin-bottom:4px;"><?= !empty($book['completed_at']) ? '✓ সম্পূর্ণ পড়া হয়েছে' : 'শেষ পড়া' ?></div>
                                <h3 style="font-family:var(--font-heading);font-size:18px;margin:0 0 4px;"><a href="<?= BASE_URL ?>/details.php?id=<?= (int)$book['book_id'] ?>" style="color:#1C1917;text-decoration:none;"><?= sanitizeOutput($book['title_bn']) ?></a></h3>
                                <p style="font-size:12px;color:#777;margin:0 0 10px;"><?= sanitizeOutput($book['author_name'] ?? 'অজানা লেখক') ?></p>
                                <?php if (!empty($book['chapter_title_bn'])): ?>
                                    <p style="font-size:12.5px;color:#5E5650;margin:0 0 10px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">পর্ব <?= to_bengali_number((int)$book['chapter_number']) ?>: <?= sanitizeOutput($book['chapter_title_bn']) ?></p>
                                <?php endif; ?>
                                <div style="height:7px;background:#EFE9E1;border-radius:999px;overflow:hidden;margin-bottom:6px;"><div style="width:<?= $progress ?>%;height:100%;background:var(--accent-rust);border-radius:999px;"></div></div>
                                <div style="display:flex;justify-content:space-between;gap:8px;align-items:center;">
                                    <span style="font-size:11px;color:#777;"><?= to_bengali_number($progress) ?>% সম্পন্ন</span>
                                    <a href="<?= $continueUrl ?>" style="font-size:12px;color:var(--accent-rust);font-weight:700;text-decoration:none;"><?= $progress >= 100 ? 'আবার পড়ুন' : 'চালিয়ে যান →' ?></a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div id="annotations" style="margin-top:52px;">
                <div class="section-overline-label">— রিডার নোট —</div>
                <h2 class="page-section-title" style="margin:0 0 22px;">বুকমার্ক ও হাইলাইট</h2>
                <div class="profile-annotation-grid" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;">
                    <div style="background:#fff;border:1px solid #ECE5D8;border-radius:18px;padding:20px;">
                        <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;margin-bottom:14px;">
                            <h3 style="font-family:var(--font-heading);font-size:18px;margin:0;">🔖 বুকমার্ক</h3>
                            <span style="font-size:11px;color:#777;"><?= to_bengali_number(count($recentBookmarks)) ?> টি সাম্প্রতিক</span>
                        </div>
                        <?php if (!$recentBookmarks): ?>
                            <p style="font-size:13px;color:#777;line-height:1.7;margin:0;">রিডারে 🔖 বোতাম চাপলে আপনার পড়ার জায়গা এখানে সংরক্ষিত হবে।</p>
                        <?php else: ?>
                            <div style="display:grid;gap:10px;">
                                <?php foreach ($recentBookmarks as $bm): ?>
                                    <a href="<?= BASE_URL ?>/read.php?book_id=<?= (int)$bm['book_id'] ?>&chapter_id=<?= (int)$bm['chapter_id'] ?>&jump=<?= rawurlencode((string)$bm['position_percent']) ?>" style="display:block;text-decoration:none;border:1px solid #F0E9DF;border-radius:12px;padding:11px 12px;color:#2E2925;">
                                        <strong style="display:block;font-size:13px;margin-bottom:3px;"><?= sanitizeOutput($bm['title_bn']) ?></strong>
                                        <span style="display:block;font-size:11.5px;color:#777;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">পর্ব <?= to_bengali_number((int)$bm['chapter_number']) ?>: <?= sanitizeOutput($bm['chapter_title_bn']) ?></span>
                                        <span style="display:block;margin-top:5px;color:var(--accent-rust);font-size:11px;font-weight:700;"><?= to_bengali_number((int)round((float)$bm['position_percent'])) ?>% অবস্থান</span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div style="background:#fff;border:1px solid #ECE5D8;border-radius:18px;padding:20px;">
                        <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;margin-bottom:14px;">
                            <h3 style="font-family:var(--font-heading);font-size:18px;margin:0;">✦ হাইলাইট</h3>
                            <span style="font-size:11px;color:#777;"><?= to_bengali_number(count($recentHighlights)) ?> টি সাম্প্রতিক</span>
                        </div>
                        <?php if (!$recentHighlights): ?>
                            <p style="font-size:13px;color:#777;line-height:1.7;margin:0;">রিডারে কোনো লেখা নির্বাচন করে হাইলাইট করলে গুরুত্বপূর্ণ অংশগুলো এখানে দেখা যাবে।</p>
                        <?php else: ?>
                            <div style="display:grid;gap:10px;">
                                <?php foreach ($recentHighlights as $hl): ?>
                                    <a href="<?= BASE_URL ?>/read.php?book_id=<?= (int)$hl['book_id'] ?>&chapter_id=<?= (int)$hl['chapter_id'] ?>&highlight=<?= (int)$hl['id'] ?>" style="display:block;text-decoration:none;border:1px solid #F0E9DF;border-radius:12px;padding:11px 12px;color:#2E2925;">
                                        <span class="profile-highlight-dot profile-highlight-<?= sanitizeOutput($hl['highlight_style']) ?>"></span>
                                        <strong style="font-size:12.5px;"><?= sanitizeOutput($hl['title_bn']) ?></strong>
                                        <p style="font-family:var(--font-reader);font-size:12.5px;line-height:1.7;color:#5F5750;margin:6px 0 0;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">“<?= sanitizeOutput($hl['selected_text']) ?>”</p>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
<style>
@media(max-width:1050px){.profile-shelf-grid,.profile-follow-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important;}}
@media(max-width:900px){.profile-reading-grid,.profile-annotation-grid,.profile-follow-release-grid,.profile-premium-grid{grid-template-columns:1fr!important;}.profile-shelf-grid,.profile-follow-grid{grid-template-columns:1fr!important;}.profile-security-form{grid-template-columns:1fr!important;}}
@media(max-width:520px){.profile-reading-grid article{grid-template-columns:88px 1fr!important;padding:14px!important}.profile-reading-grid .juf-book-jacket{width:88px!important;min-height:132px!important;}}
.profile-highlight-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:5px;vertical-align:1px;background:#E6B85C}.profile-highlight-mint{background:#80B9A5}.profile-highlight-rose{background:#C99094}
</style>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
