<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/helpers/mailer.php';

$pdo = getDB();
if (is_logged_in()) { is_user_session_valid(); } // V7 session revocation/account-status enforcement
$page_title = 'যোগাযোগ | JUFbook';
$meta_description = 'JUFbook-এর সহায়তা, বই, অ্যাকাউন্ট, কপিরাইট বা অন্যান্য বিষয়ে নিরাপদে যোগাযোগ করুন।';
$canonical_url = canonicalUrl('/contact.php');
$structured_data = [
    '@context' => 'https://schema.org',
    '@type' => 'ContactPage',
    'name' => 'JUFbook যোগাযোগ',
    'url' => $canonical_url,
    'isPartOf' => ['@type' => 'WebSite', 'name' => 'JUFbook', 'url' => canonicalUrl('/')],
];

$error = '';
$success = isset($_GET['sent']) && $_GET['sent'] === '1';
$name = isset($_SESSION['user_name']) ? (string)$_SESSION['user_name'] : '';
$email = '';
$subject = '';
$message = '';

if (!empty($_SESSION['user_id'])) {
    try {
        $userStmt = $pdo->prepare('SELECT email FROM users WHERE id=? LIMIT 1');
        $userStmt->execute([(int)$_SESSION['user_id']]);
        $email = (string)($userStmt->fetchColumn() ?: '');
    } catch (Throwable $e) {
        $email = '';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = (string)sanitizeInput($_POST['name'] ?? '');
    $email = strtolower((string)sanitizeInput($_POST['email'] ?? ''));
    $subject = (string)sanitizeInput($_POST['subject'] ?? '');
    $message = (string)sanitizeInput($_POST['message'] ?? '');
    $honeypot = trim((string)($_POST['website'] ?? ''));

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'নিরাপত্তা টোকেন যাচাই ব্যর্থ হয়েছে। পেজটি রিফ্রেশ করে আবার চেষ্টা করুন।';
    } elseif ($honeypot !== '') {
        // Bots receive a neutral response without storing spam.
        header('Location: contact.php?sent=1');
        exit;
    } elseif (!sessionRateLimit('contact_form', 4, 900)) {
        $error = 'অল্প সময়ে অনেক বার্তা পাঠানোর চেষ্টা হয়েছে। কিছুক্ষণ পরে আবার চেষ্টা করুন।';
    } elseif ($name === '' || $subject === '' || $message === '' || $email === '') {
        $error = 'সব প্রয়োজনীয় ঘর পূরণ করুন।';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'সঠিক ইমেইল ঠিকানা লিখুন।';
    } elseif (unicodeLength($name) > 100 || unicodeLength($subject) > 180) {
        $error = 'নাম বা বিষয়টি নির্ধারিত সীমার চেয়ে বড়।';
    } elseif (unicodeLength($message) < 10 || unicodeLength($message) > 5000) {
        $error = 'বার্তাটি ১০ থেকে ৫০০০ অক্ষরের মধ্যে রাখুন।';
    } else {
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $privacySalt = (string)jufConfig('JUF_PRIVACY_SALT', getSiteSetting($pdo, 'contact_rate_salt', 'jufbook-contact-v1'));
        $ipHash = hash('sha256', $ip . '|' . $privacySalt);
        try {
            $recentStmt = $pdo->prepare('SELECT COUNT(*) FROM contact_messages WHERE ip_hash=? AND created_at >= (NOW() - INTERVAL 1 HOUR)');
            $recentStmt->execute([$ipHash]);
            if ((int)$recentStmt->fetchColumn() >= 6) {
                $error = 'এই সংযোগ থেকে সাম্প্রতিক সময়ে অনেক বার্তা এসেছে। এক ঘণ্টা পরে আবার চেষ্টা করুন।';
            } else {
                $stmt = $pdo->prepare('INSERT INTO contact_messages (user_id,name,email,subject,message,ip_hash,status) VALUES (?,?,?,?,?,?,\'new\')');
                $stmt->execute([
                    !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
                    $name,
                    $email,
                    $subject,
                    $message,
                    $ipHash,
                ]);
                $contactId = (int)$pdo->lastInsertId();
                $adminEmail = getSiteSetting($pdo, 'contact_email', '');
                if (filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                    $safeName = sanitizeOutput($name);
                    $safeEmail = sanitizeOutput($email);
                    $safeSubject = sanitizeOutput($subject);
                    $safeMessage = nl2br(sanitizeOutput($message));
                    $adminUrl = canonicalUrl('/admin/contact_messages.php', ['status' => 'new']);
                    $mailBody = '<p><strong>নাম:</strong> ' . $safeName . '<br><strong>ইমেইল:</strong> ' . $safeEmail . '<br><strong>বিষয়:</strong> ' . $safeSubject . '</p><div style="padding:14px;background:#F6F2EE;border-radius:8px">' . $safeMessage . '</div>';
                    $mailResult = sendJufMail($pdo, $adminEmail, 'JUFbook Contact #' . $contactId . ': ' . $subject, jufMailTemplate('নতুন Contact বার্তা', $mailBody, 'Admin Inbox খুলুন', $adminUrl), null, $email);
                    if (!$mailResult['ok']) {
                        error_log('Contact notification email failed for message #' . $contactId . ': ' . $mailResult['error']);
                    }
                }
                resetSessionRateLimit('contact_form');
                header('Location: contact.php?sent=1');
                exit;
            }
        } catch (Throwable $e) {
            error_log('Contact message save failed: ' . $e->getMessage());
            $error = 'বার্তাটি এখন সংরক্ষণ করা যাচ্ছে না। কিছুক্ষণ পরে আবার চেষ্টা করুন।';
        }
    }
}

$csrf_token = generateCSRFToken();
require_once __DIR__ . '/includes/header.php';
?>
<section class="contact-page" aria-labelledby="contact-title">
    <div class="contact-hero">
        <div class="section-overline-label">— সহায়তা ও যোগাযোগ —</div>
        <h1 class="page-section-title" id="contact-title">আমাদের লিখুন</h1>
        <p>বই, অ্যাকাউন্ট, কপিরাইট, প্রযুক্তিগত সমস্যা বা সাধারণ পরামর্শ—প্রয়োজনীয় তথ্যসহ বার্তা পাঠান।</p>
    </div>

    <div class="contact-layout">
        <div class="contact-card">
            <?php if ($success): ?><div class="contact-alert success" role="status">ধন্যবাদ। আপনার বার্তাটি নিরাপদে গ্রহণ করা হয়েছে। Admin inbox থেকে এটি পর্যালোচনা করা হবে।</div><?php endif; ?>
            <?php if ($error): ?><div class="contact-alert error" role="alert"><?= sanitizeOutput($error) ?></div><?php endif; ?>

            <form method="post" action="contact.php" novalidate>
                <input type="hidden" name="csrf_token" value="<?= sanitizeOutput($csrf_token) ?>">
                <div class="contact-honeypot" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                <div class="contact-field"><label for="contact-name">আপনার নাম</label><input id="contact-name" type="text" name="name" maxlength="100" required autocomplete="name" value="<?= sanitizeOutput($name) ?>"></div>
                <div class="contact-field"><label for="contact-email">ইমেইল</label><input id="contact-email" type="email" name="email" maxlength="150" required autocomplete="email" value="<?= sanitizeOutput($email) ?>"></div>
                <div class="contact-field"><label for="contact-subject">বিষয়</label><input id="contact-subject" type="text" name="subject" maxlength="180" required value="<?= sanitizeOutput($subject) ?>" placeholder="যেমন: বই/অ্যাকাউন্ট/কপিরাইট সংক্রান্ত প্রশ্ন"></div>
                <div class="contact-field"><label for="contact-message">বার্তা</label><textarea id="contact-message" name="message" minlength="10" maxlength="5000" required><?= sanitizeOutput($message) ?></textarea></div>
                <button type="submit" class="btn-hero-cinematic-primary contact-submit">বার্তা পাঠান</button>
            </form>
        </div>
        <aside class="contact-info-card" aria-label="যোগাযোগের তথ্য">
            <h2>যোগাযোগের তথ্য</h2>
            <ul class="contact-info-list">
                <li><strong>ইমেইল</strong><?= sanitizeOutput(getSiteSetting($pdo, 'contact_email', 'support@jufbook.com')) ?></li>
                <li><strong>বার্তা নিরাপত্তা</strong>ফর্মে CSRF protection, spam honeypot এবং rate limit সক্রিয়।</li>
                <li><strong>কপিরাইট অনুরোধ</strong>বইয়ের নাম, লেখক এবং সংশ্লিষ্ট URL লিখলে পর্যালোচনা সহজ হবে।</li>
            </ul>
        </aside>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
