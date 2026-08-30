<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/functions.php';
$page_title = 'Privacy Policy | JUFbook';
$meta_description = 'JUFbook-এর privacy policy, account data, reading activity, security, email এবং user privacy controls।';
$canonical_url = canonicalUrl('/privacy.php');
require_once __DIR__ . '/includes/header.php';
?>

<div class="container" style="max-width:820px;margin-top:50px;margin-bottom:80px;background:var(--card-bg);padding:40px;border-radius:12px;box-shadow:var(--shadow-soft);">
    <h1 style="margin-bottom:30px;text-align:center;">Privacy Policy</h1>
    <div style="font-size:16px;line-height:1.85;color:var(--text-charcoal);">
        <p style="margin-bottom:15px;">JUFbook account, reading experience, support এবং Premium access পরিচালনার জন্য প্রয়োজনীয় সীমিত তথ্য সংরক্ষণ করে।</p>

        <h3 style="margin-top:25px;margin-bottom:10px;">১. আমরা কী তথ্য সংরক্ষণ করি</h3>
        <p style="margin-bottom:15px;">Account তৈরি করলে নাম, email, password-এর secure hash, login/security status এবং email verification status রাখা হয়। Reader features ব্যবহার করলে bookshelf, reading progress, bookmarks, highlights, author follows, ratings, reviews এবং in-app notifications সংরক্ষিত হতে পারে। Contact form ব্যবহার করলে পাঠানো message-ও support record হিসেবে থাকে।</p>

        <h3 style="margin-top:25px;margin-bottom:10px;">২. Audiobook ও site analytics</h3>
        <p style="margin-bottom:15px;">Site usage এবং audiobook play/listening metrics service উন্নয়ন ও abuse prevention-এর জন্য ব্যবহার করা হতে পারে। Public visitor analytics-এ raw IP সংরক্ষণের পরিবর্তে configured privacy salt দিয়ে pseudonymous hash ব্যবহার করা হয়।</p>

        <h3 style="margin-top:25px;margin-bottom:10px;">৩. Email-এর ব্যবহার</h3>
        <p style="margin-bottom:15px;">Email account verification, password recovery, support reply এবং আপনি newsletter subscribe করলে newsletter delivery-এর জন্য ব্যবহার করা হতে পারে। Verification policy Admin Settings থেকে চালু বা বন্ধ করা যায়।</p>

        <h3 style="margin-top:25px;margin-bottom:10px;">৪. AI Book Assistant</h3>
        <p style="margin-bottom:15px;">Book Assistant চালু থাকলে আপনার প্রশ্নের সঙ্গে শুধুমাত্র যে book chapter-গুলো পড়ার অনুমতি আপনার আছে, সেখান থেকে সীমিত relevant text configured external AI provider-এ পাঠানো হতে পারে উত্তর তৈরির জন্য। JUFbook usage analytics-এ raw প্রশ্ন বা AI উত্তর সংরক্ষণ করে না; hashed question fingerprint, book/chapter reference, request status, response length এবং latency-এর মতো metadata রাখা হতে পারে। Premium locked chapter entitlement ছাড়া AI context-এ পাঠানো হয় না।</p>

        <h3 style="margin-top:25px;margin-bottom:10px;">৫. Premium access ও Razorpay payment</h3>
        <p style="margin-bottom:15px;">Premium বই কেনার সময় JUFbook Razorpay Standard Checkout ব্যবহার করতে পারে। Card number, CVV, UPI PIN বা bank credential JUFbook form/database-এ সংগ্রহ করা হয় না; payment details Razorpay-এর secure checkout-এ দেওয়া হয়। JUFbook access control, reconciliation, refund/dispute handling এবং audit-এর জন্য book, amount/currency, payment status, Razorpay order/payment reference এবং সীমিত provider status সংরক্ষণ করতে পারে। Account closure-এর পরও প্রয়োজনীয় financial/audit history ব্যক্তিগত পরিচয় সরিয়ে সংরক্ষণ করা হতে পারে।</p>

        <h3 style="margin-top:25px;margin-bottom:10px;">৬. Cookies ও security</h3>
        <p style="margin-bottom:15px;">Login session, CSRF protection এবং Reader preferences-এর জন্য প্রয়োজনীয় session/browser storage ব্যবহার করা হয়। Password plain text হিসেবে database-এ রাখা হয় না।</p>

        <h3 style="margin-top:25px;margin-bottom:10px;">৭. আপনার controls</h3>
        <p style="margin-bottom:15px;">Logged-in Reader <a href="<?= BASE_URL ?>/account.php" style="color:var(--accent-rust);font-weight:700;">Account &amp; Privacy</a> page থেকে নিজের portable JSON data export করতে এবং account বন্ধ করতে পারেন। Account বন্ধ করলে reading/personal-library data মুছে যায়; reviews anonymous করা হয়। Financial history থাকলে purchase record referential integrity বজায় রাখতে user record anonymous disabled অবস্থায় থাকতে পারে।</p>

        <h3 style="margin-top:25px;margin-bottom:10px;">৮. যোগাযোগ</h3>
        <p style="margin-bottom:0;">Privacy বা account data সংক্রান্ত প্রশ্নের জন্য <a href="<?= BASE_URL ?>/contact.php" style="color:var(--accent-rust);font-weight:700;">Contact</a> page ব্যবহার করুন।</p>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
