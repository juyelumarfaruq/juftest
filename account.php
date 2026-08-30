<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/account.php';

require_login();
$pdo = getDB();
$userId = (int)$_SESSION['user_id'];

try {
    $stmt = $pdo->prepare('SELECT id,name,email,password_hash,account_status,email_verified_at,created_at FROM users WHERE id=? LIMIT 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
} catch (Throwable $e) {
    $stmt = $pdo->prepare('SELECT id,name,email,password_hash,account_status,created_at FROM users WHERE id=? LIMIT 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
}
if (!$user) {
    clearUserAuthSession();
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

$error = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['export_data'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে।';
    } elseif (!sessionRateLimit('account_data_export', 5, 3600)) {
        $error = 'অল্প সময়ে অনেকবার data export করা হয়েছে। পরে আবার চেষ্টা করুন।';
    } else {
        $data = jufBuildUserDataExport($pdo, $userId);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            $error = 'আপনার data export তৈরি করা যায়নি।';
        } else {
            header('Content-Type: application/json; charset=UTF-8');
            header('Content-Disposition: attachment; filename="jufbook_account_data_' . date('Ymd_His') . '.json"');
            header('Cache-Control: no-store, private');
            header('X-Content-Type-Options: nosniff');
            echo $json;
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['close_account'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে।';
    } elseif (!sessionRateLimit('account_close', 3, 3600)) {
        $error = 'অল্প সময়ে অনেকবার account closure চেষ্টা হয়েছে। পরে আবার চেষ্টা করুন।';
    } else {
        $password = (string)($_POST['current_password'] ?? '');
        $confirm = strtoupper(trim((string)($_POST['confirmation'] ?? '')));
        if (!password_verify($password, (string)$user['password_hash'])) {
            usleep(250000);
            $error = 'বর্তমান পাসওয়ার্ড সঠিক নয়।';
        } elseif ($confirm !== 'DELETE') {
            $error = 'নিশ্চিত করতে DELETE লিখুন।';
        } else {
            try {
                jufCloseUserAccount($pdo, $userId, (string)$user['email']);
                clearUserAuthSession();
                session_regenerate_id(true);
                header('Location: ' . BASE_URL . '/login.php?closed=1');
                exit;
            } catch (Throwable $e) {
                error_log('Account close failed: ' . $e->getMessage());
                $error = 'অ্যাকাউন্ট বন্ধ করা যায়নি। পরে আবার চেষ্টা করুন।';
            }
        }
    }
}

$page_title = 'Account & Privacy | JUFbook';
$meta_robots = 'noindex, nofollow';
$canonical_url = canonicalUrl('/account.php');
require_once __DIR__ . '/includes/header.php';
$csrf = generateCSRFToken();
$verified = !empty($user['email_verified_at']);
?>
<div class="container" style="max-width:860px;margin-top:42px;margin-bottom:70px;">
  <div class="section-overline-label">— ACCOUNT & PRIVACY —</div>
  <h1 class="page-section-title" style="margin:4px 0 10px;">অ্যাকাউন্ট ও ব্যক্তিগত তথ্য</h1>
  <p style="color:#6F675F;line-height:1.8;margin:0 0 26px;">আপনার account verification, portable data export এবং account closure এখান থেকে নিয়ন্ত্রণ করতে পারেন।</p>
  <?php if ($message !== ''): ?><div style="background:#EAF6ED;color:#1F6E3B;padding:12px 14px;border-radius:10px;margin-bottom:16px;"><?= sanitizeOutput($message) ?></div><?php endif; ?>
  <?php if ($error !== ''): ?><div style="background:#FDE8E8;color:#B91C1C;padding:12px 14px;border-radius:10px;margin-bottom:16px;"><?= sanitizeOutput($error) ?></div><?php endif; ?>

  <section style="background:#fff;border:1px solid #ECE5D8;border-radius:18px;padding:22px;margin-bottom:18px;">
    <h2 style="font-family:var(--font-heading);font-size:20px;margin:0 0 8px;">ইমেইল যাচাই</h2>
    <p style="color:#6F675F;line-height:1.7;margin:0 0 14px;"><strong><?= sanitizeOutput((string)$user['email']) ?></strong><br><?= $verified ? '✓ ইমেইলটি যাচাই করা হয়েছে।' : 'ইমেইলটি এখনো যাচাই করা হয়নি।' ?></p>
    <?php if (!$verified): ?><a href="<?= BASE_URL ?>/resend_verification.php" class="btn-hero-cinematic-secondary" style="display:inline-block;text-decoration:none;">Verification email পাঠান</a><?php endif; ?>
  </section>

  <section style="background:#fff;border:1px solid #ECE5D8;border-radius:18px;padding:22px;margin-bottom:18px;">
    <h2 style="font-family:var(--font-heading);font-size:20px;margin:0 0 8px;">আমার data export</h2>
    <p style="color:#6F675F;line-height:1.7;margin:0 0 14px;">Profile, reading history, bookshelf, bookmarks, highlights, follows, ratings, reviews, notifications, Premium access এবং Book Assistant usage metadata JSON file হিসেবে export হবে। Password hash বা internal security secrets export করা হয় না।</p>
    <form method="post"><input type="hidden" name="csrf_token" value="<?= sanitizeOutput($csrf) ?>"><button name="export_data" value="1" class="btn-hero-cinematic-secondary" style="cursor:pointer;">JSON data export করুন</button></form>
  </section>

  <section style="background:#FFF8F6;border:1px solid #E9C9C1;border-radius:18px;padding:22px;">
    <h2 style="font-family:var(--font-heading);font-size:20px;color:#9B2C2C;margin:0 0 8px;">Account বন্ধ করুন</h2>
    <p style="color:#6F5652;line-height:1.75;margin:0 0 14px;">এটি irreversible। Reading history, bookshelf, bookmarks, highlights, follows, notifications, ratings এবং Book Assistant usage metadata মুছে যাবে। আপনার নামে থাকা reviews anonymous করা হবে। Payment/Premium financial history থাকলে আইনগত/হিসাবরক্ষার প্রয়োজনের জন্য user record anonymous disabled অবস্থায় রাখা হবে; অন্যথায় account record মুছে যাবে।</p>
    <form method="post" style="display:grid;gap:10px;max-width:520px;" onsubmit="return confirm('এই account বন্ধ করার action আর ফিরিয়ে আনা যাবে না। নিশ্চিত?');">
      <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($csrf) ?>">
      <label style="font-size:12.5px;font-weight:700;">বর্তমান পাসওয়ার্ড<input type="password" name="current_password" required autocomplete="current-password" maxlength="128" style="width:100%;box-sizing:border-box;margin-top:5px;padding:10px;border:1px solid #D9B9B2;border-radius:8px;"></label>
      <label style="font-size:12.5px;font-weight:700;">নিশ্চিত করতে DELETE লিখুন<input type="text" name="confirmation" required maxlength="10" autocomplete="off" style="width:100%;box-sizing:border-box;margin-top:5px;padding:10px;border:1px solid #D9B9B2;border-radius:8px;text-transform:uppercase;"></label>
      <button name="close_account" value="1" style="justify-self:start;border:0;background:#B42318;color:#fff;padding:10px 16px;border-radius:8px;font-weight:800;cursor:pointer;">Account permanently close করুন</button>
    </form>
  </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
