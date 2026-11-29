<?php
require_once __DIR__ . '/inc.php';

$orderNo = $_GET['order'] ?? '';
$sig = $_GET['sig'] ?? '';
$order = $orderNo ? one('SELECT * FROM orders WHERE order_no=?', [$orderNo]) : null;
$secret = setting('api_secret');

if (!$order || !hash_equals(hmac_sign($order['order_no'] . '|' . $order['amount'], $secret), $sig)) {
    http_response_code(403);
    echo 'Invalid or expired payment link.';
    exit;
}

$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_utr') {
    $utr = trim($_POST['utr'] ?? '');
    if ($utr !== '') {
        exec_sql('UPDATE orders SET utr=? WHERE id=? AND status="pending"', [$utr, $order['id']]);
        $notice = 'UTR submitted. Your payment will be confirmed shortly.';
        $order = one('SELECT * FROM orders WHERE id=?', [$order['id']]);
    }
}

$upi = $order['upi_account_id']
    ? one('SELECT * FROM upi_accounts WHERE id=? AND active=1', [$order['upi_account_id']])
    : one('SELECT * FROM upi_accounts WHERE active=1 ORDER BY is_default DESC, id DESC LIMIT 1');

$brand = setting('brand_name', 'XPay');
$merchant = $upi['merchant_name'] ?: $brand;
$amount = number_format((float) $order['amount'], 2, '.', '');
$upiLink = $upi
    ? 'upi://pay?pa=' . rawurlencode($upi['upi_id']) . '&pn=' . rawurlencode($merchant) .
      '&am=' . $amount . '&tn=' . rawurlencode($order['order_no']) . '&cu=INR'
    : '';
$logo = setting('logo_url');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($brand) ?> · Pay</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="pay-body">
<div class="pay-card">
  <div class="pay-head">
    <h1><?= e($brand) ?></h1>
    <p>Secure UPI payment</p>
  </div>

  <?php if ($notice): ?><div class="notice"><?= e($notice) ?></div><?php endif; ?>

  <?php if ($order['status'] === 'paid'): ?>
    <div class="success">
      <div class="tick">✓</div>
      <h2>Payment received</h2>
      <p>Order <strong><?= e($order['order_no']) ?></strong> · ₹<?= e($order['amount']) ?></p>
      <?php if ($order['utr']): ?><p>UTR: <code><?= e($order['utr']) ?></code></p><?php endif; ?>
    </div>
  <?php elseif ($order['status'] === 'failed' || $order['status'] === 'expired'): ?>
    <div class="error-box"><h2>Payment <?= e($order['status']) ?></h2><p>Please contact support or create a new order.</p></div>
  <?php elseif (!$upi): ?>
    <div class="error-box"><h2>No UPI account configured</h2><p>Ask the admin to add a UPI ID in the admin panel.</p></div>
  <?php else: ?>
    <div class="amount">₹<?= e($amount) ?></div>
    <p class="order">Order: <strong><?= e($order['order_no']) ?></strong></p>

    <div class="qr-wrap">
      <?php if (!empty($upi['upi_qr_path'])): ?>
        <img class="uploaded-qr" src="<?= e($upi['upi_qr_path']) ?>" alt="UPI QR">
      <?php else: ?>
        <div id="qrcode"></div>
        <?php if ($logo): ?><img class="qr-logo" src="<?= e($logo) ?>" alt="logo"><?php endif; ?>
      <?php endif; ?>
    </div>

    <p class="hint">Scan with any UPI app, or <a href="<?= e($upiLink) ?>">open UPI app</a></p>
    <p class="upi">UPI ID: <code><?= e($upi['upi_id']) ?></code></p>

    <form method="post" class="utr-form">
      <input type="hidden" name="action" value="submit_utr">
      <label>After paying, enter UTR / reference number</label>
      <input name="utr" value="<?= e($order['utr']) ?>" placeholder="e.g. 123456789012" required>
      <button class="primary" type="submit">Submit payment</button>
    </form>

    <?php if (!empty($upi['bank_account']) || !empty($upi['bank_qr_path'])): ?>
      <div class="bank-box">
        <h3>Pay by bank transfer</h3>
        <?php if (!empty($upi['bank_holder'])): ?><p>Holder: <strong><?= e($upi['bank_holder']) ?></strong></p><?php endif; ?>
        <?php if (!empty($upi['bank_account'])): ?><p>Account: <code><?= e($upi['bank_account']) ?></code></p><?php endif; ?>
        <?php if (!empty($upi['bank_ifsc'])): ?><p>IFSC: <code><?= e($upi['bank_ifsc']) ?></code></p><?php endif; ?>
        <?php if (!empty($upi['bank_qr_path'])): ?>
          <img class="bank-qr" src="<?= e($upi['bank_qr_path']) ?>" alt="Bank QR">
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if (setting('support_whatsapp')): ?>
      <p class="support">Need help? <a href="https://wa.me/<?= e(setting('support_whatsapp')) ?>">WhatsApp support</a></p>
    <?php endif; ?>
  <?php endif; ?>
</div>

<script src="assets/qrcode.min.js"></script>
<?php if ($upi && empty($upi['upi_qr_path'])): ?>
<script>
new QRCode(document.getElementById('qrcode'), {
  text: <?= json_encode($upiLink) ?>,
  width: 240,
  height: 240,
  colorDark: '#0f172a',
  colorLight: '#ffffff',
  correctLevel: QRCode.CorrectLevel.M
});
</script>
<?php endif; ?>
</body>
</html>
