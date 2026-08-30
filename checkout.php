<?php
declare(strict_types=1);
define('JUF_ALLOW_RAZORPAY_CHECKOUT', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/access.php';
require_once __DIR__ . '/helpers/razorpay.php';

$bookId = max(0, (int)($_GET['book_id'] ?? 0));
if (!is_user_session_valid()) { header('Location: ' . BASE_URL . '/login.php?redirect=' . rawurlencode('checkout.php?book_id=' . $bookId)); exit; }
$pdo = getDB();
$stmt = $pdo->prepare("SELECT b.*,a.name_bn AS author_name FROM books b LEFT JOIN authors a ON a.id=b.author_id WHERE b.id=? AND b.status='published' LIMIT 1");
$stmt->execute([$bookId]);
$book = $stmt->fetch();
if (!$book || !jufBookIsPremium($book)) { require __DIR__ . '/404.php'; exit; }
if (jufUserHasBookAccess($pdo, $bookId, (int)$_SESSION['user_id'], $book)) {
    header('Location: ' . BASE_URL . '/details.php?id=' . $bookId);
    exit;
}
$userStmt = $pdo->prepare('SELECT name,email FROM users WHERE id=? LIMIT 1');
$userStmt->execute([(int)$_SESSION['user_id']]);
$user = $userStmt->fetch() ?: ['name'=>(string)($_SESSION['user_name'] ?? ''),'email'=>''];
$currency = strtoupper((string)($book['currency'] ?? 'INR'));
$price = (float)($book['price'] ?? 0);
$paymentReady = $price > 0 && jufRazorpayReady($pdo, true) && jufRazorpayCurrencyAllowed($currency);
$mode = jufRazorpayMode();
$csrf = generateCSRFToken();
$page_title = 'Secure Checkout — ' . (string)$book['title_bn'] . ' | JUFbook';
$meta_description = 'JUFbook Premium বইয়ের নিরাপদ Razorpay checkout।';
$meta_robots = 'noindex, nofollow';
$canonical_url = canonicalUrl('/checkout.php', ['book_id'=>$bookId]);
$body_class = 'checkout-page';
$extra_stylesheets = [BASE_URL . '/assets/css/checkout.css?v=' . assetVersion('assets/css/checkout.css')];
require_once __DIR__ . '/includes/header.php';
?>
<main class="checkout-shell" id="main-content">
    <header class="checkout-head">
        <div class="eyebrow">Secure Premium Checkout</div>
        <h1>Checkout</h1>
        <p>আপনার Premium বইটি নিরাপদভাবে আনলক করুন</p>
    </header>
    <div class="checkout-grid">
        <section class="checkout-card" aria-label="Checkout details">
            <div class="checkout-step">
                <span class="checkout-step-num">1</span>
                <div class="checkout-step-copy">
                    <h2>Contact Information</h2>
                    <div class="checkout-info-row">
                        <div class="checkout-info-chip"><small>নাম</small><?= sanitizeOutput((string)$user['name']) ?></div>
                        <div class="checkout-info-chip"><small>ইমেইল</small><?= sanitizeOutput((string)$user['email']) ?></div>
                    </div>
                </div>
            </div>
            <div class="checkout-step">
                <span class="checkout-step-num">2</span>
                <div class="checkout-step-copy">
                    <h2>Digital Purchase</h2>
                    <p style="margin:0;color:var(--text-muted);font-size:13px;line-height:1.65;">এটি একটি digital Premium বই। Shipping address প্রয়োজন নেই। Payment নিশ্চিত হলে আপনার JUFbook account-এ সম্পূর্ণ বই ও অনুমোদিত audiobook সঙ্গে সঙ্গে unlock হবে।</p>
                </div>
            </div>
            <div class="checkout-step">
                <span class="checkout-step-num">3</span>
                <div class="checkout-step-copy">
                    <h2>Payment Method</h2>
                    <div class="checkout-methods" aria-label="Razorpay supported payment types">
                        <div class="checkout-method"><span>▣</span>Card</div>
                        <div class="checkout-method"><span>◆</span>UPI</div>
                        <div class="checkout-method"><span>▥</span>Net Banking</div>
                        <div class="checkout-method"><span>▤</span>Wallet</div>
                    </div>
                    <div class="checkout-security" style="margin-top:12px;"><span aria-hidden="true">🔒</span><span>Card number, CVV বা UPI PIN JUFbook সংগ্রহ করে না। Payment details Razorpay-এর secure Checkout-এ দেওয়া হবে।</span></div>
                </div>
            </div>
        </section>

        <aside class="checkout-card checkout-summary">
            <div class="checkout-summary-cover">
                <div class="checkout-mini-cover"><?= GraphicEngine::renderBookCover($book['title_bn'], $book['author_name'] ?? '', $book['genre_tag_bn'] ?? 'বই', $book['theme_color'] ?? '#243447', $book['cover_image'] ?? null) ?></div>
                <div class="checkout-summary-copy"><h2><?= sanitizeOutput((string)$book['title_bn']) ?></h2><p><?= sanitizeOutput((string)($book['author_name'] ?? '')) ?></p><p style="margin-top:5px;font-weight:700;color:var(--accent-rust);">Premium Access</p></div>
            </div>
            <div class="checkout-divider"></div>
            <div class="checkout-price-row"><span>মোট</span><strong><?= sanitizeOutput(jufPremiumPriceLabel($book)) ?></strong></div>
            <?php if ($mode === 'test'): ?><div style="margin-top:10px;padding:8px 10px;border-radius:10px;background:#fff8dc;color:#7b6200;font-size:11.5px;font-weight:700;">TEST MODE — বাস্তব টাকা কাটা হবে না</div><?php endif; ?>
            <?php if ($paymentReady): ?>
                <button type="button" class="checkout-pay-btn" id="juf-razorpay-pay">🔒 Pay Securely</button>
                <p class="checkout-secure-note">Payment powered by Razorpay • encrypted checkout</p>
            <?php else: ?>
                <button type="button" class="checkout-pay-btn" disabled>Payment unavailable</button>
                <p class="checkout-secure-note">Razorpay keys/webhook secret, cURL, price অথবা <?= sanitizeOutput($currency) ?> currency setting পরীক্ষা করুন।</p>
            <?php endif; ?>
            <div class="checkout-error" id="checkout-error" role="alert"></div>
            <a class="checkout-back" href="details.php?id=<?= $bookId ?>">← বইয়ের পাতায় ফিরে যান</a>
        </aside>
    </div>
</main>
<?php if ($paymentReady): ?>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
(() => {
    const payBtn = document.getElementById('juf-razorpay-pay');
    const errorBox = document.getElementById('checkout-error');
    if (!payBtn) return;
    const showError = (msg) => { errorBox.textContent = msg || 'Payment শুরু করা যায়নি। আবার চেষ্টা করুন।'; errorBox.classList.add('is-visible'); };
    const postJson = async (url, data) => {
        const r = await fetch(url, {method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},credentials:'same-origin',body:JSON.stringify(data)});
        let json = {}; try { json = await r.json(); } catch (_) {}
        if (!r.ok || json.ok === false) throw new Error(json.message || 'Request failed');
        return json;
    };
    payBtn.addEventListener('click', async () => {
        errorBox.classList.remove('is-visible'); payBtn.disabled = true; payBtn.textContent = 'Preparing secure payment…';
        try {
            if (typeof Razorpay !== 'function') throw new Error('Razorpay Checkout load হয়নি। Ad-blocker/CSP/network পরীক্ষা করুন।');
            const order = await postJson('<?= BASE_URL ?>/api/payment_create.php', {csrf_token:'<?= sanitizeOutput($csrf) ?>',book_id:<?= $bookId ?>});
            const razorpay = new Razorpay({
                key: order.key_id,
                amount: order.amount,
                currency: order.currency,
                name: order.name,
                description: order.description,
                order_id: order.order_id,
                prefill: {name: order.prefill.name, email: order.prefill.email},
                theme: {color: '<?= sanitizeOutput((string)($site_settings['color_accent'] ?? '#BA4E2C')) ?>'},
                modal: {confirm_close: true, ondismiss: () => { payBtn.disabled=false; payBtn.textContent='🔒 Pay Securely'; }},
                handler: async (response) => {
                    payBtn.disabled = true; payBtn.textContent = 'Verifying payment…';
                    try {
                        const verified = await postJson('<?= BASE_URL ?>/api/payment_verify.php', {
                            csrf_token:'<?= sanitizeOutput($csrf) ?>',
                            razorpay_order_id: response.razorpay_order_id,
                            razorpay_payment_id: response.razorpay_payment_id,
                            razorpay_signature: response.razorpay_signature
                        });
                        location.href = verified.redirect_url;
                    } catch (e) { showError(e.message); payBtn.disabled=false; payBtn.textContent='Check payment status'; }
                }
            });
            razorpay.on('payment.failed', (response) => { showError(response?.error?.description || 'Payment ব্যর্থ হয়েছে। অন্য payment method দিয়ে চেষ্টা করুন।'); });
            razorpay.open();
        } catch (e) { showError(e.message); payBtn.disabled=false; payBtn.textContent='🔒 Pay Securely'; }
    });
})();
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
