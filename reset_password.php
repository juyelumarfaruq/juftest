<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDB();
if (!headers_sent()) {
    header('Cache-Control: no-store, private');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');
}
$token = trim((string)($_POST['token'] ?? $_GET['token'] ?? ''));
$tokenValidFormat = preg_match('/^[a-f0-9]{64}$/', $token) === 1;
$record = null;
$error = '';
$success = false;

if ($tokenValidFormat) {
    try {
        $hash = hash('sha256', $token);
        $stmt = $pdo->prepare("SELECT pr.id,pr.user_id,u.account_status FROM password_reset_tokens pr JOIN users u ON u.id=pr.user_id WHERE pr.token_hash=? AND pr.used_at IS NULL AND pr.expires_at>NOW() LIMIT 1");
        $stmt->execute([$hash]);
        $record = $stmt->fetch() ?: null;
        if ($record && ($record['account_status'] ?? 'active') !== 'active') {
            $record = null;
        }
    } catch (Throwable $e) {
        error_log('Password reset token lookup failed: ' . $e->getMessage());
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে।';
    } elseif (!$record) {
        $error = 'এই reset linkটি invalid অথবা মেয়াদ শেষ হয়ে গেছে। নতুন link নিন।';
    } elseif (!sessionRateLimit('reset_password', 6, 1800)) {
        $error = 'অল্প সময়ে অনেকবার চেষ্টা হয়েছে। কিছুক্ষণ পরে আবার চেষ্টা করুন।';
    } else {
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if (strlen($password) < 10 || strlen($password) > 72) {
            $error = 'পাসওয়ার্ড ১০ থেকে ৭২ bytes-এর মধ্যে হতে হবে।';
        } elseif (!hash_equals($password, $confirm)) {
            $error = 'দুইটি পাসওয়ার্ড এক নয়।';
        } else {
            try {
                $pdo->beginTransaction();
                $lock = $pdo->prepare('SELECT id,user_id FROM password_reset_tokens WHERE id=? AND token_hash=? AND used_at IS NULL AND expires_at>NOW() FOR UPDATE');
                $lock->execute([(int)$record['id'], hash('sha256', $token)]);
                $lockedToken = $lock->fetch();
                if (!$lockedToken) {
                    throw new RuntimeException('Token no longer valid.');
                }
                $userId = (int)$lockedToken['user_id'];
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $update = $pdo->prepare('UPDATE users SET password_hash=?,failed_logins=0,lockout_until=NULL,session_version=session_version+1,password_changed_at=NOW() WHERE id=? AND account_status=\'active\'');
                $update->execute([$newHash, $userId]);
                if ($update->rowCount() !== 1) {
                    throw new RuntimeException('User account unavailable.');
                }
                $pdo->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$userId]);
                $pdo->commit();
                clearUserAuthSession();
                resetSessionRateLimit('reset_password');
                $success = true;
                $record = null;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Password reset apply failed: ' . $e->getMessage());
                $error = 'পাসওয়ার্ড পরিবর্তন করা যায়নি। নতুন reset link নিয়ে আবার চেষ্টা করুন।';
            }
        }
    }
}

$page_title = 'নতুন পাসওয়ার্ড | JUFbook';
$meta_robots = 'noindex, nofollow';
$canonical_url = canonicalUrl('/reset_password.php');
$csrf = generateCSRFToken();
require_once __DIR__ . '/includes/header.php';
?>
<div class="container" style="min-height:65vh;display:flex;align-items:center;justify-content:center;margin-top:40px;margin-bottom:50px;">
    <div style="background:#fff;padding:40px;border-radius:20px;border:1px solid #ECE5D8;box-shadow:0 4px 20px rgba(0,0,0,.02);width:100%;max-width:460px;">
        <div class="section-overline-label text-center">— অ্যাকাউন্ট নিরাপত্তা —</div>
        <h1 class="page-section-title text-center" style="font-size:24px;margin-bottom:18px;">নতুন পাসওয়ার্ড সেট করুন</h1>
        <?php if ($success): ?>
            <div style="background:#EAF6ED;color:#1F6E3B;padding:12px 14px;border-radius:8px;margin-bottom:18px;font-size:13px;line-height:1.65;">পাসওয়ার্ড সফলভাবে পরিবর্তিত হয়েছে। নিরাপত্তার জন্য আগের reader sessions বাতিল করা হয়েছে।</div>
            <a href="login.php" class="btn-hero-cinematic-primary" style="display:block;text-align:center;padding:12px;text-decoration:none;">এখন লগইন করুন</a>
        <?php elseif (!$record): ?>
            <div style="background:#FDE8E8;color:#B91C1C;padding:12px 14px;border-radius:8px;margin-bottom:18px;font-size:13px;line-height:1.65;">এই reset linkটি invalid, ব্যবহৃত, অথবা মেয়াদ শেষ হয়ে গেছে।</div>
            <a href="forgot_password.php" class="btn-hero-cinematic-primary" style="display:block;text-align:center;padding:12px;text-decoration:none;">নতুন reset link নিন</a>
        <?php else: ?>
            <?php if ($error): ?><div style="background:#FDE8E8;color:#B91C1C;padding:11px 14px;border-radius:8px;margin-bottom:18px;font-size:13px;"><?= sanitizeOutput($error) ?></div><?php endif; ?>
            <form method="post" action="reset_password.php">
                <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($csrf) ?>">
                <input type="hidden" name="token" value="<?= sanitizeOutput($token) ?>">
                <div style="margin-bottom:15px;"><label for="new-password" style="display:block;margin-bottom:7px;font-size:13px;font-weight:700;">নতুন পাসওয়ার্ড</label><input id="new-password" type="password" name="password" minlength="10" maxlength="72" required autocomplete="new-password" style="width:100%;padding:11px 14px;border:1px solid #DCD5C8;border-radius:8px;box-sizing:border-box;"></div>
                <div style="margin-bottom:20px;"><label for="confirm-password" style="display:block;margin-bottom:7px;font-size:13px;font-weight:700;">পাসওয়ার্ড আবার লিখুন</label><input id="confirm-password" type="password" name="confirm_password" minlength="10" maxlength="72" required autocomplete="new-password" style="width:100%;padding:11px 14px;border:1px solid #DCD5C8;border-radius:8px;box-sizing:border-box;"></div>
                <button type="submit" class="btn-hero-cinematic-primary" style="width:100%;border:0;padding:12px;cursor:pointer;">পাসওয়ার্ড পরিবর্তন করুন</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
