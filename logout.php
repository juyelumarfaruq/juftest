<?php
declare(strict_types=1);
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/security.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(419);
        exit('Invalid security token.');
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?: '/',
            'domain' => $params['domain'] ?? '',
            'secure' => (bool)($params['secure'] ?? false),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }
    session_destroy();
    header('Cache-Control: no-store, private');
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
$csrf = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>লগআউট | JUFbook</title>
<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#F8F5EE;color:#1C1917;font-family:system-ui,sans-serif;padding:20px;box-sizing:border-box}.box{width:100%;max-width:420px;background:#fff;border:1px solid #ECE5D8;border-radius:18px;padding:30px;text-align:center}.actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}.btn{border:0;border-radius:999px;padding:11px 20px;font-weight:700;cursor:pointer;text-decoration:none}.danger{background:#BA4E2C;color:#fff}.secondary{background:#F2EEE8;color:#2E2925}</style>
</head><body><div class="box"><h1 style="font-size:24px;margin-top:0;">লগআউট করবেন?</h1><p style="color:#6F675F;line-height:1.6;">নিরাপত্তার জন্য লগআউট একটি যাচাইকৃত POST action হিসেবে সম্পন্ন হবে।</p><div class="actions"><a class="btn secondary" href="<?= BASE_URL ?>/index.php">ফিরে যান</a><form method="post" style="margin:0"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>"><button class="btn danger" type="submit">লগআউট করুন</button></form></div></div></body></html>
