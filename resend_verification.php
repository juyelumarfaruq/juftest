<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/account.php';

$pdo = getDB();
$message = '';
$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে।';
    } elseif (!sessionRateLimit('resend_email_verification', 4, 3600)) {
        $error = 'অল্প সময়ে অনেকবার verification email চাওয়া হয়েছে। পরে আবার চেষ্টা করুন।';
    } else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $error = 'সঠিক ইমেইল ঠিকানা লিখুন।';
        } else {
            // Always return the same public response to avoid account enumeration.
            $message = 'এই ইমেইলের জন্য verification প্রয়োজন হলে নতুন লিংক পাঠানো হবে।';
            if (jufEmailVerificationSchemaReady($pdo)) {
                try {
                    $stmt = $pdo->prepare("SELECT id,name,email,email_verified_at,account_status FROM users WHERE email=? LIMIT 1");
                    $stmt->execute([$email]);
                    $user = $stmt->fetch();
                    if ($user && empty($user['email_verified_at']) && ($user['account_status'] ?? 'active') === 'active') {
                        $ipHash = jufRequestIpHash();
                        $limit = $pdo->prepare("SELECT COUNT(*) FROM email_verification_tokens WHERE requested_ip_hash=? AND created_at>=DATE_SUB(NOW(),INTERVAL 1 HOUR)");
                        $limit->execute([$ipHash]);
                        if ((int)$limit->fetchColumn() < 8) {
                            jufSendEmailVerification($pdo, (int)$user['id'], (string)$user['email'], (string)$user['name']);
                        }
                    }
                } catch (Throwable $e) {
                    error_log('Verification resend lookup failed: ' . $e->getMessage());
                }
            }
        }
    }
}

$page_title = 'Verification email | JUFbook';
$meta_robots = 'noindex, nofollow';
$canonical_url = canonicalUrl('/resend_verification.php');
require_once __DIR__ . '/includes/header.php';
$csrf = generateCSRFToken();
?>
<div class="container" style="min-height:62vh;display:flex;align-items:center;justify-content:center;padding:42px 16px;">
  <section style="width:100%;max-width:480px;background:#fff;border:1px solid #ECE5D8;border-radius:20px;padding:34px;box-shadow:0 8px 28px rgba(0,0,0,.04);">
    <div class="section-overline-label" style="text-align:center;">— অ্যাকাউন্ট নিরাপত্তা —</div>
    <h1 class="page-section-title" style="font-size:24px;margin:5px 0 12px;text-align:center;">Verification email আবার পাঠান</h1>
    <p style="font-size:13px;line-height:1.7;color:#6F675F;text-align:center;margin:0 0 18px;">আপনার JUFbook account-এর ইমেইল লিখুন। নিরাপত্তার জন্য account আছে কি না আমরা প্রকাশ করি না।</p>
    <?php if ($message !== ''): ?><div style="background:#EAF6ED;color:#1F6E3B;padding:11px 13px;border-radius:9px;margin-bottom:14px;font-size:13px;line-height:1.6;"><?= sanitizeOutput($message) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div style="background:#FDE8E8;color:#B91C1C;padding:11px 13px;border-radius:9px;margin-bottom:14px;font-size:13px;line-height:1.6;"><?= sanitizeOutput($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($csrf) ?>">
      <label style="display:block;font-size:13px;font-weight:700;margin-bottom:6px;">ইমেইল ঠিকানা</label>
      <input type="email" name="email" value="<?= sanitizeOutput($email) ?>" required maxlength="150" autocomplete="email" style="width:100%;box-sizing:border-box;padding:11px 13px;border:1px solid #DCD5C8;border-radius:9px;margin-bottom:14px;">
      <button class="btn-hero-cinematic-primary" style="width:100%;border:0;padding:12px;cursor:pointer;">Verification email পাঠান</button>
    </form>
    <p style="text-align:center;margin:16px 0 0;font-size:12.5px;"><a href="<?= BASE_URL ?>/login.php" style="color:var(--accent-rust);font-weight:700;">লগইনে ফিরুন</a></p>
  </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
