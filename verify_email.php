<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/account.php';

$pdo = getDB();
$message = '';
$error = '';
$token = trim((string)($_GET['token'] ?? ''));

// Consume token URLs and then redirect to a clean URL so the secret is removed
// from the browser address bar/history before the rendered page loads resources.
if ($token !== '') {
    $flash = ['type' => 'error', 'text' => 'Verification link সঠিক নয় বা অসম্পূর্ণ।'];
    if (preg_match('/^[a-f0-9]{64}$/i', $token) && jufEmailVerificationSchemaReady($pdo)) {
        try {
            $hash = hash('sha256', $token);
            $stmt = $pdo->prepare(
                "SELECT t.id,t.user_id,t.expires_at,t.used_at,u.account_status,u.email_verified_at
                 FROM email_verification_tokens t
                 JOIN users u ON u.id=t.user_id
                 WHERE t.token_hash=? LIMIT 1"
            );
            $stmt->execute([$hash]);
            $row = $stmt->fetch();
            if (!$row || !empty($row['used_at']) || strtotime((string)$row['expires_at']) < time()) {
                $flash = ['type' => 'error', 'text' => 'Verification link-এর মেয়াদ শেষ হয়েছে বা এটি আগে ব্যবহার করা হয়েছে।'];
            } elseif (($row['account_status'] ?? 'active') !== 'active') {
                $flash = ['type' => 'error', 'text' => 'এই অ্যাকাউন্ট বর্তমানে সক্রিয় নয়।'];
            } else {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE users SET email_verified_at=COALESCE(email_verified_at,NOW()) WHERE id=?')->execute([(int)$row['user_id']]);
                $pdo->prepare('UPDATE email_verification_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([(int)$row['user_id']]);
                $pdo->commit();
                $flash = ['type' => 'success', 'text' => 'ইমেইল সফলভাবে যাচাই হয়েছে। এখন আপনি লগইন করতে পারেন।'];
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('Email verification failed: ' . $e->getMessage());
            $flash = ['type' => 'error', 'text' => 'ইমেইল যাচাই করা যায়নি। পরে আবার চেষ্টা করুন।'];
        }
    } elseif (!jufEmailVerificationSchemaReady($pdo)) {
        $flash = ['type' => 'error', 'text' => 'Email verification migration এখনো প্রয়োগ করা হয়নি।'];
    }
    $_SESSION['email_verify_flash'] = $flash;
    header('Cache-Control: no-store, private');
    header('Location: ' . canonicalUrl('/verify_email.php'), true, 303);
    exit;
}

if (isset($_SESSION['email_verify_flash']) && is_array($_SESSION['email_verify_flash'])) {
    $flash = $_SESSION['email_verify_flash'];
    unset($_SESSION['email_verify_flash']);
    if (($flash['type'] ?? '') === 'success') {
        $message = (string)($flash['text'] ?? 'ইমেইল যাচাই হয়েছে।');
    } else {
        $error = (string)($flash['text'] ?? 'Verification link সঠিক নয়।');
    }
} else {
    $error = 'Verification link খুলুন, অথবা নতুন verification email পাঠান।';
}

$page_title = 'ইমেইল যাচাই | JUFbook';
$meta_robots = 'noindex, nofollow';
$canonical_url = canonicalUrl('/verify_email.php');
require_once __DIR__ . '/includes/header.php';
?>
<div class="container" style="min-height:62vh;display:flex;align-items:center;justify-content:center;padding:42px 16px;">
  <section style="width:100%;max-width:520px;background:#fff;border:1px solid #ECE5D8;border-radius:20px;padding:34px;text-align:center;box-shadow:0 8px 28px rgba(0,0,0,.04);">
    <div class="section-overline-label">— অ্যাকাউন্ট নিরাপত্তা —</div>
    <h1 class="page-section-title" style="font-size:25px;margin:5px 0 16px;">ইমেইল যাচাই</h1>
    <?php if ($message !== ''): ?>
      <div style="background:#EAF6ED;color:#1F6E3B;border-radius:10px;padding:13px 15px;line-height:1.7;margin-bottom:18px;"><?= sanitizeOutput($message) ?></div>
      <a class="btn-hero-cinematic-primary" href="<?= BASE_URL ?>/login.php" style="display:inline-block;text-decoration:none;">লগইন করুন</a>
    <?php else: ?>
      <div style="background:#FDE8E8;color:#B91C1C;border-radius:10px;padding:13px 15px;line-height:1.7;margin-bottom:18px;"><?= sanitizeOutput($error) ?></div>
      <a class="btn-hero-cinematic-secondary" href="<?= BASE_URL ?>/resend_verification.php" style="display:inline-block;text-decoration:none;">নতুন verification email পাঠান</a>
    <?php endif; ?>
  </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
