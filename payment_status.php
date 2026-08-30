<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/access.php';
require_once __DIR__ . '/helpers/razorpay.php';
require_login();$pdo=getDB();$purchaseId=max(0,(int)($_GET['purchase']??0));
$stmt=$pdo->prepare("SELECT p.*,b.title_bn,b.cover_image,b.theme_color,b.genre_tag_bn,a.name_bn AS author_name FROM purchases p JOIN books b ON b.id=p.book_id LEFT JOIN authors a ON a.id=b.author_id WHERE p.id=? AND p.user_id=? LIMIT 1");$stmt->execute([$purchaseId,(int)$_SESSION['user_id']]);$purchase=$stmt->fetch();if(!$purchase){require __DIR__.'/404.php';exit;}
$status=strtolower((string)$purchase['payment_status']);$success=in_array($status,['completed','paid','success','granted'],true);$pending=in_array($status,['pending','created','authorized'],true);$refunded=$status==='refunded';$disputed=in_array($status,['disputed','disputed_lost'],true);
$page_title='Payment Status | JUFbook';$meta_robots='noindex, nofollow';$canonical_url=canonicalUrl('/payment_status.php',['purchase'=>$purchaseId]);$extra_stylesheets=[BASE_URL.'/assets/css/checkout.css?v='.assetVersion('assets/css/checkout.css')];require_once __DIR__.'/includes/header.php';
?>
<main class="checkout-shell" id="main-content"><section class="checkout-card payment-status-card">
    <div class="payment-state-icon <?= $success?'payment-state-success':($pending?'payment-state-pending':'payment-state-failed') ?>"><?= $success?'✓':($pending?'⌛':'!') ?></div>
    <div class="section-overline-label">— Razorpay Payment —</div>
    <h1 class="page-section-title" style="margin:6px 0 10px;"><?= $success?'Payment successful':($pending?'Payment confirmation pending':($refunded?'Payment refunded':($disputed?'Payment under review':'Payment not completed'))) ?></h1>
    <p style="color:var(--text-muted);line-height:1.7;"><?php if($success): ?>আপনার Premium access সক্রিয় হয়েছে। এখন সম্পূর্ণ বই ও উপলভ্য audiobook ব্যবহার করতে পারবেন।<?php elseif($pending): ?>Razorpay-এর final captured confirmation এখনও পাওয়া যায়নি। Webhook বা provider sync সম্পূর্ণ হলে এই status automatic update হবে।<?php elseif($refunded): ?>এই payment সম্পূর্ণ refund হয়েছে, তাই Premium access আর active নেই। Refund settlement timing Razorpay/payment method অনুযায়ী ভিন্ন হতে পারে।<?php elseif($disputed): ?>এই transaction Razorpay dispute review-এর অধীনে আছে। নিরাপত্তার জন্য Premium access সাময়িকভাবে active নয়।<?php else: ?>এই payment attempt সম্পূর্ণ হয়নি। আপনার account থেকে টাকা কাটা হয়ে থাকলে Razorpay confirmation/webhook আসার পর status update হতে পারে।<?php endif; ?></p>
    <div class="checkout-divider"></div><div class="checkout-price-row"><span><?= sanitizeOutput((string)$purchase['title_bn']) ?></span><strong><?= sanitizeOutput(jufMoneyLabel((float)$purchase['amount_paid'], (string)$purchase['currency'])) ?></strong></div>
    <?php if(!empty($purchase['provider_payment_id'])): ?><p class="payment-id-line">Payment ID: <?= sanitizeOutput((string)$purchase['provider_payment_id']) ?></p><?php endif; ?>
    <div class="payment-actions"><a class="btn-hero-cinematic-primary" style="padding:11px 22px;text-decoration:none" href="details.php?id=<?= (int)$purchase['book_id'] ?>"><?= $success?'বই পড়ুন':'বইয়ের পাতায় ফিরে যান' ?></a><?php if(!$success): ?><a class="btn-hero-cinematic-secondary" style="padding:11px 22px;text-decoration:none" href="checkout.php?book_id=<?= (int)$purchase['book_id'] ?>">আবার চেষ্টা করুন</a><?php endif; ?></div>
</section></main>
<?php require_once __DIR__.'/includes/footer.php'; ?>
