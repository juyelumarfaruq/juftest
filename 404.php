<?php
declare(strict_types=1);
require_once __DIR__ . '/config/constants.php';
http_response_code(404);
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
?>
<!DOCTYPE html><html lang="bn"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>পৃষ্ঠা পাওয়া যায়নি | JUFbook</title><style>body{margin:0;min-height:100vh;background:#F8F5EE;color:#1C1917;font-family:system-ui,sans-serif;display:flex;align-items:center;justify-content:center;padding:20px;box-sizing:border-box}.box{max-width:560px;text-align:center;background:#fff;border:1px solid #ECE5D8;border-radius:22px;padding:42px}.code{font-size:54px;font-weight:800;color:#BA4E2C;margin:0}.btn{display:inline-block;margin-top:14px;background:#282E37;color:#fff;padding:11px 20px;border-radius:999px;text-decoration:none;font-weight:700}</style></head><body><div class="box"><div class="code">404</div><h1>পৃষ্ঠা পাওয়া যায়নি</h1><p>লিংকটি ভুল হতে পারে, অথবা কনটেন্টটি আর প্রকাশিত নেই।</p><a class="btn" href="<?= htmlspecialchars(BASE_URL,ENT_QUOTES,'UTF-8') ?>/index.php">হোমপেজে ফিরুন</a></div></body></html>
