<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/helpers/mailer.php';

$pdo = getDB();
if (!headers_sent()) {
    header('Cache-Control: no-store, private');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');
}
$error = '';
$success = false;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower((string)sanitizeInput($_POST['email'] ?? ''));
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে। পেজটি রিফ্রেশ করে আবার চেষ্টা করুন।';
    } elseif (!sessionRateLimit('forgot_password', 3, 3600)) {
        $error = 'অল্প সময়ে অনেকবার চেষ্টা হয়েছে। কিছুক্ষণ পরে আবার চেষ্টা করুন।';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $error = 'সঠিক ইমেইল ঠিকানা লিখুন।';
    } else {
        // Always return the same public result so account existence is not exposed.
        $success = true;
        try {
            $stmt = $pdo->prepare("SELECT id,name,email FROM users WHERE email=? AND account_status='active' LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user) {
                $userId = (int)$user['id'];
                $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
                $salt = (string)jufConfig('JUF_PRIVACY_SALT', 'jufbook-password-reset-v1');
                $ipHash = hash('sha256', $ip . '|' . $salt);

                $recent = $pdo->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id=? AND created_at >= (NOW() - INTERVAL 2 MINUTE)');
                $recent->execute([$userId]);
                $ipRecent = $pdo->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE requested_ip_hash=? AND created_at >= (NOW() - INTERVAL 1 HOUR)');
                $ipRecent->execute([$ipHash]);
                if ((int)$recent->fetchColumn() === 0 && (int)$ipRecent->fetchColumn() < 6) {
                    // Expired tokens have no security value and can be cleaned opportunistically.
                    $pdo->prepare('DELETE FROM password_reset_tokens WHERE expires_at < (NOW() - INTERVAL 1 DAY) OR used_at IS NOT NULL')->execute();

                    $rawToken = bin2hex(random_bytes(32));
                    $tokenHash = hash('sha256', $rawToken);
                    $insert = $pdo->prepare('INSERT INTO password_reset_tokens (user_id,token_hash,requested_ip_hash,expires_at) VALUES (?,?,?,DATE_ADD(NOW(), INTERVAL 60 MINUTE))');
                    $insert->execute([$userId, $tokenHash, $ipHash]);

                    $resetUrl = canonicalUrl('/reset_password.php', ['token' => $rawToken]);
                    $name = sanitizeOutput((string)($user['name'] ?? 'পাঠক'));
                    $content = '<p>' . $name . ', আপনার JUFbook অ্যাকাউন্টের পাসওয়ার্ড পরিবর্তনের অনুরোধ পাওয়া গেছে।</p>'
                        . '<p>নিচের বোতামটি ৬০ মিনিট পর্যন্ত ব্যবহার করা যাবে। আপনি এই অনুরোধ না করে থাকলে ইমেইলটি উপেক্ষা করুন।</p>';
                    $mail = sendJufMail(
                        $pdo,
                        (string)$user['email'],
                        'JUFbook পাসওয়ার্ড রিসেট',
                        jufMailTemplate('পাসওয়ার্ড রিসেট', $content, 'নতুন পাসওয়ার্ড সেট করুন', $resetUrl),
                        "JUFbook password reset\n\nUse this link within 60 minutes:\n" . $resetUrl
                    );
                    if (!$mail['ok']) {
                        error_log('Password reset email failed for user #' . $userId . ': ' . $mail['error']);
                        // Do not leave a valid token that the user never received.
                        $pdo->prepare('DELETE FROM password_reset_tokens WHERE token_hash=?')->execute([$tokenHash]);
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('Password reset request failed: ' . $e->getMessage());
            $error = 'পাসওয়ার্ড রিকভারি সেবা সাময়িকভাবে পাওয়া যাচ্ছে না। কিছুক্ষণ পরে আবার চেষ্টা করুন।';
            $success = false;
        }
    }
}

$page_title = 'পাসওয়ার্ড ভুলে গেছেন? | JUFbook';
$meta_robots = 'noindex, nofollow';
$canonical_url = canonicalUrl('/forgot_password.php');
$csrf = generateCSRFToken();
require_once __DIR__ . '/includes/header.php';
?>
<div class="container" style="min-height:65vh;display:flex;align-items:center;justify-content:center;margin-top:40px;margin-bottom:50px;">
    <div style="background:#fff;padding:40px;border-radius:20px;border:1px solid #ECE5D8;box-shadow:0 4px 20px rgba(0,0,0,.02);width:100%;max-width:460px;">
        <div class="section-overline-label text-center">— অ্যাকাউন্ট রিকভারি —</div>
        <h1 class="page-section-title text-center" style="font-size:24px;margin-bottom:12px;">পাসওয়ার্ড রিসেট করুন</h1>
        <p style="font-size:13.5px;line-height:1.7;color:var(--text-muted);text-align:center;margin:0 0 20px;">আপনার অ্যাকাউন্টের ইমেইল লিখুন। অ্যাকাউন্টটি পাওয়া গেলে ৬০ মিনিটের একটি নিরাপদ reset link পাঠানো হবে।</p>
        <?php if ($success): ?><div style="background:#EAF6ED;color:#1F6E3B;padding:11px 14px;border-radius:8px;margin-bottom:18px;font-size:13px;line-height:1.6;">ইমেইলটি অ্যাকাউন্টের সঙ্গে যুক্ত থাকলে reset link পাঠানো হয়েছে। Inbox এবং Spam/Junk folder দেখুন।</div><?php endif; ?>
        <?php if ($error): ?><div style="background:#FDE8E8;color:#B91C1C;padding:11px 14px;border-radius:8px;margin-bottom:18px;font-size:13px;line-height:1.6;"><?= sanitizeOutput($error) ?></div><?php endif; ?>
        <form method="post" action="forgot_password.php">
            <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($csrf) ?>">
            <label for="forgot-email" style="display:block;margin-bottom:7px;font-size:13px;font-weight:700;">ইমেইল ঠিকানা</label>
            <input id="forgot-email" type="email" name="email" required maxlength="150" autocomplete="email" value="<?= sanitizeOutput($email) ?>" style="width:100%;padding:11px 14px;border:1px solid #DCD5C8;border-radius:8px;box-sizing:border-box;margin-bottom:18px;">
            <button type="submit" class="btn-hero-cinematic-primary" style="width:100%;border:0;padding:12px;cursor:pointer;">Reset link পাঠান</button>
        </form>
        <p style="text-align:center;margin:18px 0 0;font-size:13px;"><a href="login.php" style="color:var(--accent-rust);font-weight:700;">← লগইন পেজে ফিরুন</a></p>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
