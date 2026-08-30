<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/account.php';

$safeRedirect = static function (?string $raw): string {
    $raw = trim((string)$raw);
    if ($raw === '' || str_contains($raw, "\0") || preg_match('/[\r\n\\]/', $raw)) {
        return 'profile.php';
    }
    if (str_starts_with($raw, '//')) {
        return 'profile.php';
    }
    $parts = parse_url($raw);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user'])) {
        return 'profile.php';
    }
    $raw = ltrim($raw, '/');
    return preg_match('~^[A-Za-z0-9][A-Za-z0-9/_\-.]*(?:\?[A-Za-z0-9%&=._~+\-]*)?(?:#[A-Za-z0-9_\-]*)?$~', $raw)
        ? $raw
        : 'profile.php';
};
$redirectTo = $safeRedirect($_POST['redirect'] ?? $_GET['redirect'] ?? null);

if (is_user_session_valid()) {
    header('Location: ' . $redirectTo);
    exit;
}

$pdo = getDB();
$error = '';
$success = '';
$unverifiedLogin = false;
if (isset($_GET['closed']) && $_GET['closed'] === '1') {
    $success = 'আপনার পাঠক অ্যাকাউন্ট বন্ধ করা হয়েছে।';
}
$action = isset($_GET['action']) && $_GET['action'] === 'register' ? 'register' : 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'নিরাপত্তা ত্রুটি। অনুগ্রহ করে আবার চেষ্টা করুন।';
    } else {
        $rateKey = isset($_POST['register']) ? 'register' : 'login';
        $allowed = sessionRateLimit($rateKey, $rateKey === 'login' ? 8 : 4, $rateKey === 'login' ? 900 : 3600);
        if (!$allowed) {
            $error = $rateKey === 'login'
                ? 'অনেকবার লগইন চেষ্টা করা হয়েছে। কিছুক্ষণ পরে আবার চেষ্টা করুন।'
                : 'অল্প সময়ে অনেক অ্যাকাউন্ট তৈরির চেষ্টা হয়েছে। পরে আবার চেষ্টা করুন।';
        }

        $email = strtolower((string)sanitizeInput($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if (!$error && isset($_POST['register'])) {
            $name = (string)sanitizeInput($_POST['name'] ?? '');
            if (unicodeLength($name) < 2 || unicodeLength($name) > 100) {
                $error = 'নাম ২ থেকে ১০০ অক্ষরের মধ্যে লিখুন।';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
                $error = 'সঠিক ইমেইল ঠিকানা প্রদান করুন।';
            } elseif (strlen($password) < 10 || strlen($password) > 72) {
                $error = 'পাসওয়ার্ড ১০ থেকে ৭২ bytes-এর মধ্যে হতে হবে।';
            } else {
                $check = $pdo->prepare('SELECT id FROM users WHERE email=? LIMIT 1');
                $check->execute([$email]);
                if ($check->fetchColumn()) {
                    $error = 'এই ইমেইলটি ইতিমধ্যে ব্যবহৃত হয়েছে।';
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    try {
                        $stmt = $pdo->prepare("INSERT INTO users (name,email,password_hash,role) VALUES (?, ?, ?, 'reader')");
                        $stmt->execute([$name, $email, $hash]);
                        $newUserId = (int)$pdo->lastInsertId();
                        try {
                            $pdo->prepare('UPDATE users SET password_changed_at=NOW() WHERE id=?')->execute([$newUserId]);
                        } catch (PDOException $ignored) {
                            // Compatibility before the account-security migration is applied.
                        }

                        $verificationRequired = jufEmailVerificationRequired($pdo);
                        $verificationSent = false;
                        if (jufEmailVerificationSchemaReady($pdo)) {
                            $verification = jufSendEmailVerification($pdo, $newUserId, $email, $name);
                            $verificationSent = $verification['ok'];
                        }
                        if ($verificationRequired) {
                            $success = $verificationSent
                                ? 'অ্যাকাউন্ট তৈরি হয়েছে। লগইনের আগে ইমেইলে পাঠানো যাচাই লিংকটি খুলুন।'
                                : 'অ্যাকাউন্ট তৈরি হয়েছে, তবে যাচাই ইমেইল পাঠানো যায়নি। “Verification email আবার পাঠান” ব্যবহার করুন।';
                        } else {
                            $success = $verificationSent
                                ? 'অ্যাকাউন্ট তৈরি সফল হয়েছে! একটি verification email-ও পাঠানো হয়েছে। এখন লগইন করতে পারেন।'
                                : 'অ্যাকাউন্ট তৈরি সফল হয়েছে! এখন লগইন করুন।';
                        }
                    } catch (PDOException $e) {
                        if ((string)$e->getCode() === '23000') {
                            $error = 'এই ইমেইলটি ইতিমধ্যে ব্যবহৃত হয়েছে।';
                        } else {
                            error_log('Registration failed: ' . $e->getMessage());
                            $error = 'অ্যাকাউন্ট তৈরি করা যায়নি। পরে আবার চেষ্টা করুন।';
                        }
                    }
                    if ($success !== '') {
                        $action = 'login';
                        resetSessionRateLimit('register');
                    }
                }
            }
        } elseif (!$error && isset($_POST['login'])) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
                $error = 'ইমেইল অথবা পাসওয়ার্ড সঠিক নয়।';
            } else {
                $user = null;
                $hasV7Columns = true;
                try {
                    $stmt = $pdo->prepare('SELECT id,name,email,password_hash,role,account_status,failed_logins,lockout_until,session_version,email_verified_at FROM users WHERE email=? LIMIT 1');
                    $stmt->execute([$email]);
                    $user = $stmt->fetch();
                } catch (PDOException $e) {
                    try {
                        // V7-V14 compatibility: preserve lockout/session security even before V15 migration.
                        $stmt = $pdo->prepare('SELECT id,name,email,password_hash,role,account_status,failed_logins,lockout_until,session_version FROM users WHERE email=? LIMIT 1');
                        $stmt->execute([$email]);
                        $user = $stmt->fetch();
                    } catch (PDOException $legacyError) {
                        $hasV7Columns = false;
                        $stmt = $pdo->prepare('SELECT id,name,password_hash,role FROM users WHERE email=? LIMIT 1');
                        $stmt->execute([$email]);
                        $user = $stmt->fetch();
                    }
                }

                $locked = $hasV7Columns && $user && !empty($user['lockout_until']) && strtotime((string)$user['lockout_until']) > time();
                $active = !$hasV7Columns || !$user || (($user['account_status'] ?? 'active') === 'active');
                $valid = $user && !$locked && $active && password_verify($password, (string)$user['password_hash']);

                if ($valid && jufEmailVerificationRequired($pdo) && jufEmailVerificationSchemaReady($pdo) && !jufUserEmailIsVerified($user)) {
                    $unverifiedLogin = true;
                    $error = 'আপনার পাসওয়ার্ড সঠিক, কিন্তু লগইনের আগে ইমেইল ঠিকানা যাচাই করতে হবে।';
                    $valid = false;
                }

                if ($valid) {
                    if (password_needs_rehash((string)$user['password_hash'], PASSWORD_DEFAULT)) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([$newHash, (int)$user['id']]);
                    }
                    if ($hasV7Columns) {
                        $pdo->prepare('UPDATE users SET failed_logins=0,lockout_until=NULL,last_login_at=NOW() WHERE id=?')->execute([(int)$user['id']]);
                    }
                    resetSessionRateLimit('login');
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int)$user['id'];
                    $_SESSION['user_name'] = (string)$user['name'];
                    $_SESSION['user_role'] = (($user['role'] ?? 'reader') === 'admin') ? 'admin' : 'reader';
                    $_SESSION['user_session_version'] = (int)($user['session_version'] ?? 0);
                    if (empty($_SESSION['admin_logged_in'])) {
                        $_SESSION['role'] = $_SESSION['user_role'];
                    }
                    header('Location: ' . $redirectTo);
                    exit;
                }

                if ($hasV7Columns && $user && !$locked && $active && !$unverifiedLogin) {
                    $failed = (int)($user['failed_logins'] ?? 0) + 1;
                    if ($failed >= 10) {
                        $pdo->prepare('UPDATE users SET failed_logins=0,lockout_until=DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id=?')->execute([(int)$user['id']]);
                    } else {
                        $pdo->prepare('UPDATE users SET failed_logins=? WHERE id=?')->execute([$failed, (int)$user['id']]);
                    }
                }
                if (!$unverifiedLogin) {
                    usleep(300000);
                    $error = 'ইমেইল অথবা পাসওয়ার্ড সঠিক নয়, অথবা অ্যাকাউন্টটি সাময়িকভাবে লগইনের জন্য বন্ধ আছে।';
                }
            }
        }
    }
}

$page_title = ($action === 'register' ? 'পাঠক রেজিস্ট্রেশন' : 'পাঠক লগইন') . ' | JUFbook';
$meta_robots = 'noindex, nofollow';
$canonical_url = canonicalUrl('/login.php');
require_once __DIR__ . '/includes/header.php';
$csrf_token = generateCSRFToken();
?>
<div class="container" style="min-height:65vh;display:flex;align-items:center;justify-content:center;margin-top:40px;margin-bottom:50px;">
    <div style="background:#FFFFFF;padding:40px;border-radius:20px;border:1px solid #ECE5D8;box-shadow:0 4px 20px rgba(0,0,0,.02);width:100%;max-width:440px;">
        <div class="section-overline-label text-center">— পাঠক পোর্টাল —</div>
        <h2 class="page-section-title text-center" style="font-size:24px;margin-bottom:20px;"><?= $action === 'register' ? 'নতুন পাঠক অ্যাকাউন্ট' : 'পাঠক অ্যাকাউন্টে প্রবেশ' ?></h2>
        <?php if ($error): ?><div style="background:#FDE8E8;color:#B91C1C;padding:10px 14px;border-radius:8px;margin-bottom:18px;font-size:13px;text-align:center;"><?= sanitizeOutput($error) ?></div><?php endif; ?>
        <?php if ($success): ?><div style="background:#EAF6ED;color:#1F6E3B;padding:10px 14px;border-radius:8px;margin-bottom:18px;font-size:13px;text-align:center;"><?= sanitizeOutput($success) ?></div><?php endif; ?>
        <?php if ($unverifiedLogin): ?><p style="margin:-8px 0 16px;text-align:center;font-size:12.5px;"><a href="resend_verification.php" style="color:var(--accent-rust);font-weight:700;">Verification email আবার পাঠান</a></p><?php endif; ?>

        <form method="POST" action="login.php<?= $action === 'register' ? '?action=register' : '' ?><?= $redirectTo !== 'profile.php' ? ($action === 'register' ? '&' : '?') . 'redirect=' . rawurlencode($redirectTo) : '' ?>">
            <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($csrf_token) ?>">
            <input type="hidden" name="redirect" value="<?= sanitizeOutput($redirectTo) ?>">
            <?php if ($action === 'register'): ?>
                <div style="margin-bottom:16px;"><label style="display:block;margin-bottom:6px;font-size:13px;font-weight:600;">আপনার নাম</label><input type="text" name="name" required minlength="2" maxlength="100" autocomplete="name" style="width:100%;padding:10px 14px;border:1px solid #DCD5C8;border-radius:8px;box-sizing:border-box;"></div>
            <?php endif; ?>
            <div style="margin-bottom:16px;"><label style="display:block;margin-bottom:6px;font-size:13px;font-weight:600;">ইমেইল ঠিকানা</label><input type="email" name="email" required maxlength="150" autocomplete="email" style="width:100%;padding:10px 14px;border:1px solid #DCD5C8;border-radius:8px;box-sizing:border-box;"></div>
            <div style="margin-bottom:22px;"><label style="display:block;margin-bottom:6px;font-size:13px;font-weight:600;">পাসওয়ার্ড</label><input type="password" name="password" required <?= $action === 'register' ? 'minlength="10" maxlength="72" autocomplete="new-password"' : 'maxlength="128" autocomplete="current-password"' ?> style="width:100%;padding:10px 14px;border:1px solid #DCD5C8;border-radius:8px;box-sizing:border-box;"></div>
            <?php if ($action === 'register'): ?>
                <button type="submit" name="register" class="btn-hero-cinematic-primary" style="width:100%;border:none;padding:12px;cursor:pointer;font-size:15px;">অ্যাকাউন্ট তৈরি করুন</button>
                <p style="text-align:center;margin-top:18px;font-size:13px;color:var(--text-muted);">আগে থেকেই অ্যাকাউন্ট আছে? <a href="login.php<?= $redirectTo !== 'profile.php' ? '?redirect=' . rawurlencode($redirectTo) : '' ?>" style="color:var(--accent-rust);font-weight:600;">লগইন করুন</a></p>
            <?php else: ?>
                <button type="submit" name="login" class="btn-hero-cinematic-primary" style="width:100%;border:none;padding:12px;cursor:pointer;font-size:15px;">লগইন করুন</button>
                <div style="display:flex;justify-content:space-between;gap:10px;margin:10px 0 0;font-size:12.5px;flex-wrap:wrap;"><a href="resend_verification.php" style="color:var(--accent-rust);font-weight:600;">Verification email</a><a href="forgot_password.php" style="color:var(--accent-rust);font-weight:600;">পাসওয়ার্ড ভুলে গেছেন?</a></div>
                <p style="text-align:center;margin-top:18px;font-size:13px;color:var(--text-muted);">নতুন পাঠক? <a href="login.php?action=register<?= $redirectTo !== 'profile.php' ? '&redirect=' . rawurlencode($redirectTo) : '' ?>" style="color:var(--accent-rust);font-weight:600;">অ্যাকাউন্ট তৈরি করুন</a></p>
            <?php endif; ?>
        </form>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
