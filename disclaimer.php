<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/functions.php';
$page_title = 'Disclaimer | JUFbook';
$meta_description = 'JUFbook-এর কনটেন্ট, public-domain সাহিত্য, summary এবং ব্যবহারের সীমাবদ্ধতা সম্পর্কে disclaimer।';
$canonical_url = canonicalUrl('/disclaimer.php');
require_once __DIR__ . '/includes/header.php';
?>

<div class="container" style="max-width: 800px; margin-top: 50px; margin-bottom: 80px; background: var(--card-bg); padding: 40px; border-radius: 12px; box-shadow: var(--shadow-soft);">
    <h1 style="margin-bottom: 30px; text-align: center;">Disclaimer</h1>
    
    <div style="font-size: 16px; line-height: 1.8; color: var(--text-charcoal);">
        <p style="margin-bottom: 15px;">JUF প্ল্যাটফর্মে প্রকাশিত কন্টেন্টগুলোর ব্যাপারে নিচের বিষয়গুলো প্রযোজ্য:</p>
        
        <h3 style="margin-top: 25px; margin-bottom: 10px;">কপিরাইট আইন</h3>
        <p style="margin-bottom: 15px;">আমাদের ওয়েবসাইটে যেসকল পুরোনো বা ক্লাসিক বই (যেমন: রবীন্দ্রনাথ ঠাকুর, বঙ্কিমচন্দ্র চট্টোপাধ্যায় প্রমুখের লেখা) প্রকাশ করা হয়, সেগুলো কপিরাইট-ফ্রি (Public Domain) কন্টেন্ট। আধুনিক বা নতুন প্রকাশিত বইয়ের ক্ষেত্রে আমরা সম্পূর্ণ বই আপলোড করি না; শুধুমাত্র পাঠকদের সুবিধার্থে এআই (AI) দ্বারা জেনারেট করা সারাংশ বা সামারি (Summary/Audiobook) প্রদান করি।</p>

        <h3 style="margin-top: 25px; margin-bottom: 10px;">এআই জেনারেটেড কন্টেন্ট</h3>
        <p style="margin-bottom: 15px;">নতুন বইয়ের সামারি বা কিছু অডিওবুক আর্টিফিশিয়াল ইন্টেলিজেন্স (AI) ব্যবহার করে তৈরি করা হতে পারে। আমরা সর্বোচ্চ নির্ভুলতা বজায় রাখার চেষ্টা করি, তবে এতে কিছু যান্ত্রিক ভুল থাকতে পারে।</p>

        <p style="margin-top: 30px; font-weight: bold;">কোনো লেখক বা প্রকাশকের যদি আমাদের কোনো কন্টেন্ট নিয়ে আপত্তি থাকে, তবে প্রমানসহ আমাদের সাথে যোগাযোগ করলে আমরা তা দ্রুত সরিয়ে নেব।</p>
    </div>
        <h3 style="margin-top:25px;margin-bottom:10px;">AI Book Assistant</h3>
        <p style="margin-bottom:15px;">Book Assistant একটি সহায়ক feature। এটি available book context থেকে উত্তর তৈরি করলেও ভুল বা অসম্পূর্ণ উত্তর দিতে পারে। গুরুত্বপূর্ণ তথ্যের ক্ষেত্রে মূল বইয়ের অধ্যায় যাচাই করুন।</p>
    </div>

<?php require_once 'includes/footer.php'; ?>