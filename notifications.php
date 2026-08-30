<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();
$pdo = getDB();
$userId = (int)($_SESSION['user_id'] ?? 0);
$csrf = generateCSRFToken();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে।';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'mark_read') {
                $id = (int)($_POST['notification_id'] ?? 0);
                if ($id > 0) {
                    $stmt = $pdo->prepare('UPDATE user_notifications SET is_read=1,read_at=COALESCE(read_at,NOW()) WHERE id=? AND user_id=?');
                    $stmt->execute([$id, $userId]);
                }
            } elseif ($action === 'mark_unread') {
                $id = (int)($_POST['notification_id'] ?? 0);
                if ($id > 0) {
                    $stmt = $pdo->prepare('UPDATE user_notifications SET is_read=0,read_at=NULL WHERE id=? AND user_id=?');
                    $stmt->execute([$id, $userId]);
                }
            } elseif ($action === 'mark_all_read') {
                $stmt = $pdo->prepare('UPDATE user_notifications SET is_read=1,read_at=COALESCE(read_at,NOW()) WHERE user_id=? AND is_read=0');
                $stmt->execute([$userId]);
                $message = 'সব নোটিফিকেশন পঠিত হিসেবে চিহ্নিত হয়েছে।';
            } elseif ($action === 'delete') {
                $id = (int)($_POST['notification_id'] ?? 0);
                if ($id > 0) {
                    $stmt = $pdo->prepare('DELETE FROM user_notifications WHERE id=? AND user_id=?');
                    $stmt->execute([$id, $userId]);
                }
            } elseif ($action === 'clear_read') {
                $stmt = $pdo->prepare('DELETE FROM user_notifications WHERE user_id=? AND is_read=1');
                $stmt->execute([$userId]);
                $message = 'পঠিত নোটিফিকেশনগুলো সরানো হয়েছে।';
            }
        } catch (Throwable $e) {
            error_log('Notification inbox action failed: ' . $e->getMessage());
            $error = 'নোটিফিকেশন আপডেট করা যায়নি। Database migration প্রয়োগ করা আছে কি না পরীক্ষা করুন।';
        }
    }
}

$filter = (string)($_GET['filter'] ?? 'all');
if (!in_array($filter, ['all', 'unread'], true)) {
    $filter = 'all';
}
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$total = 0;
$unread = 0;
$notifications = [];
$featureReady = true;
$totalPages = 1;

try {
    $countStmt = $pdo->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(is_read=0),0) AS unread FROM user_notifications WHERE user_id=?');
    $countStmt->execute([$userId]);
    $counts = $countStmt->fetch() ?: [];
    $total = (int)($counts['total'] ?? 0);
    $unread = (int)($counts['unread'] ?? 0);

    $filteredTotal = $filter === 'unread' ? $unread : $total;
    $totalPages = max(1, (int)ceil($filteredTotal / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $where = $filter === 'unread' ? ' AND is_read=0' : '';
    $listStmt = $pdo->prepare(
        'SELECT id,type,title_bn,message_bn,action_url,is_read,created_at,read_at FROM user_notifications WHERE user_id=?' . $where . ' ORDER BY created_at DESC,id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset
    );
    $listStmt->execute([$userId]);
    $notifications = $listStmt->fetchAll();
} catch (Throwable $e) {
    $featureReady = false;
    error_log('Notification inbox unavailable: ' . $e->getMessage());
}

$page_title = 'নোটিফিকেশন | JUFbook';
$meta_robots = 'noindex, nofollow';
$canonical_url = canonicalUrl('/notifications.php');
require_once __DIR__ . '/includes/header.php';

$typeMeta = [
    'release' => ['icon' => '✦', 'label' => 'নতুন প্রকাশনা'],
    'review' => ['icon' => '★', 'label' => 'রিভিউ'],
    'system' => ['icon' => '●', 'label' => 'JUFbook'],
];
?>

<div class="notification-page-shell">
    <div class="notification-page-head">
        <div>
            <div class="section-overline-label">— আপনার আপডেট —</div>
            <h1 class="page-section-title">নোটিফিকেশন</h1>
            <p>অনুসরণ করা লেখকের নতুন বই, রিভিউ স্ট্যাটাস এবং JUFbook-এর গুরুত্বপূর্ণ বার্তা এখানে পাবেন।</p>
        </div>
        <?php if ($featureReady && $unread > 0): ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($csrf) ?>">
                <input type="hidden" name="action" value="mark_all_read">
                <button class="notification-action-primary" type="submit">সব পঠিত করুন</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($message !== ''): ?><div class="notification-flash success"><?= sanitizeOutput($message) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="notification-flash error"><?= sanitizeOutput($error) ?></div><?php endif; ?>

    <?php if (!$featureReady): ?>
        <div class="notification-empty">
            <strong>Notification migration এখনো পাওয়া যায়নি।</strong>
            <p>Existing database হলে <code>config/schema_update.sql</code>-এর V11 migration প্রয়োগ করুন।</p>
        </div>
    <?php else: ?>
        <div class="notification-toolbar">
            <nav aria-label="নোটিফিকেশন ফিল্টার">
                <a class="<?= $filter === 'all' ? 'active' : '' ?>" href="<?= BASE_URL ?>/notifications.php?filter=all">সব <span><?= to_bengali_number($total) ?></span></a>
                <a class="<?= $filter === 'unread' ? 'active' : '' ?>" href="<?= BASE_URL ?>/notifications.php?filter=unread">অপঠিত <span><?= to_bengali_number($unread) ?></span></a>
            </nav>
            <?php if ($total > $unread): ?>
                <form method="post" onsubmit="return confirm('সব পঠিত নোটিফিকেশন সরাতে চান?');">
                    <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($csrf) ?>">
                    <input type="hidden" name="action" value="clear_read">
                    <button type="submit" class="notification-text-button">পঠিতগুলো পরিষ্কার করুন</button>
                </form>
            <?php endif; ?>
        </div>

        <section class="notification-list" aria-live="polite">
            <?php if (!$notifications): ?>
                <div class="notification-empty">
                    <div class="notification-empty-icon" aria-hidden="true">◌</div>
                    <strong><?= $filter === 'unread' ? 'কোনো অপঠিত নোটিফিকেশন নেই।' : 'এখনো কোনো নোটিফিকেশন নেই।' ?></strong>
                    <p>লেখক follow করলে তাঁদের নতুন বই প্রকাশের খবর এখানে দেখা যাবে।</p>
                </div>
            <?php endif; ?>

            <?php foreach ($notifications as $notification):
                $meta = $typeMeta[$notification['type']] ?? $typeMeta['system'];
                $actionPath = normalizeNotificationPath($notification['action_url'] ?? null);
                $actionHref = $actionPath ? BASE_URL . $actionPath : null;
                $isRead = (int)$notification['is_read'] === 1;
            ?>
                <article class="notification-card<?= $isRead ? ' is-read' : ' is-unread' ?>">
                    <div class="notification-type-icon" aria-hidden="true"><?= $meta['icon'] ?></div>
                    <div class="notification-card-copy">
                        <div class="notification-card-meta">
                            <span><?= sanitizeOutput($meta['label']) ?></span>
                            <time datetime="<?= sanitizeOutput(date(DATE_ATOM, strtotime((string)$notification['created_at']))) ?>"><?= sanitizeOutput(date('d M Y, H:i', strtotime((string)$notification['created_at']))) ?></time>
                            <?php if (!$isRead): ?><span class="notification-unread-dot">নতুন</span><?php endif; ?>
                        </div>
                        <h2><?= sanitizeOutput($notification['title_bn']) ?></h2>
                        <p><?= sanitizeOutput($notification['message_bn']) ?></p>
                        <div class="notification-card-actions">
                            <?php if ($actionHref): ?><a href="<?= sanitizeOutput($actionHref) ?>">দেখুন →</a><?php endif; ?>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($csrf) ?>">
                                <input type="hidden" name="notification_id" value="<?= (int)$notification['id'] ?>">
                                <input type="hidden" name="action" value="<?= $isRead ? 'mark_unread' : 'mark_read' ?>">
                                <button type="submit"><?= $isRead ? 'অপঠিত করুন' : 'পঠিত করুন' ?></button>
                            </form>
                            <form method="post" onsubmit="return confirm('নোটিফিকেশনটি সরাতে চান?');">
                                <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($csrf) ?>">
                                <input type="hidden" name="notification_id" value="<?= (int)$notification['id'] ?>">
                                <input type="hidden" name="action" value="delete">
                                <button class="danger" type="submit">সরান</button>
                            </form>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>

        <?php if ($totalPages > 1): ?>
            <nav class="notification-pagination" aria-label="নোটিফিকেশন পৃষ্ঠা">
                <?php if ($page > 1): ?><a href="?filter=<?= sanitizeOutput($filter) ?>&page=<?= $page - 1 ?>">← আগের</a><?php endif; ?>
                <span>পৃষ্ঠা <?= to_bengali_number($page) ?> / <?= to_bengali_number($totalPages) ?></span>
                <?php if ($page < $totalPages): ?><a href="?filter=<?= sanitizeOutput($filter) ?>&page=<?= $page + 1 ?>">পরের →</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
