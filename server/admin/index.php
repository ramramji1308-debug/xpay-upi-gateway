<?php
require_once __DIR__ . '/_header.php';

$page = $_GET['page'] ?? 'dashboard';
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_order') {
        mark_order((int) $_POST['id'], $_POST['status'], trim($_POST['utr'] ?? ''));
        $msg = 'Order updated.';
    } elseif ($action === 'delete_order') {
        exec_sql('DELETE FROM orders WHERE id=?', [(int) $_POST['id']]);
        $msg = 'Order deleted.';
    } elseif ($action === 'save_upi') {
        try {
            $id = (int) ($_POST['id'] ?? 0);
            $old = $id ? one('SELECT * FROM upi_accounts WHERE id=?', [$id]) : null;
            $upiQr = upload_image('upi_qr', 'upi_qr') ?: ($old['upi_qr_path'] ?? '');
            $bankQr = upload_image('bank_qr', 'bank_qr') ?: ($old['bank_qr_path'] ?? '');
            $data = [
                trim($_POST['label'] ?? ''),
                trim($_POST['upi_id'] ?? ''),
                trim($_POST['merchant_name'] ?? 'XPay'),
                isset($_POST['active']) ? 1 : 0,
                isset($_POST['is_default']) ? 1 : 0,
                trim($_POST['bank_account'] ?? ''),
                trim($_POST['bank_ifsc'] ?? ''),
                trim($_POST['bank_holder'] ?? ''),
                $upiQr,
                $bankQr,
            ];
            if ($data[4]) exec_sql('UPDATE upi_accounts SET is_default=0');
            if ($id) {
                exec_sql('UPDATE upi_accounts SET label=?, upi_id=?, merchant_name=?, active=?, is_default=?, bank_account=?, bank_ifsc=?, bank_holder=?, upi_qr_path=?, bank_qr_path=? WHERE id=?', [...$data, $id]);
            } else {
                exec_sql('INSERT INTO upi_accounts (label,upi_id,merchant_name,active,is_default,bank_account,bank_ifsc,bank_holder,upi_qr_path,bank_qr_path) VALUES (?,?,?,?,?,?,?,?,?,?)', $data);
            }
            $msg = 'UPI account saved.';
        } catch (Throwable $e) {
            $text = $e->getMessage();
            if (stripos($text, 'column') !== false) {
                $msg = 'Database columns missing. Run server/upgrade.sql in phpMyAdmin first. Error: ' . $text;
            } else {
                $msg = 'Could not save UPI. Error: ' . $text;
            }
        }
    } elseif ($action === 'delete_upi') {
        exec_sql('DELETE FROM upi_accounts WHERE id=?', [(int) $_POST['id']]);
        $msg = 'UPI account deleted.';
    } elseif ($action === 'save_partner') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $mobile = trim($_POST['mobile'] ?? '');
        $active = isset($_POST['active']) ? 1 : 0;
        if ($id) {
            exec_sql('UPDATE partners SET name=?, email=?, mobile=?, active=? WHERE id=?', [$name, $email, $mobile, $active, $id]);
        } else {
            exec_sql('INSERT INTO partners (name,email,mobile,api_key,api_secret,active) VALUES (?,?,?,?,?,?)',
                [$name, $email, $mobile, gen_key('xpk_'), gen_key('xps_'), $active]);
        }
        $msg = 'Partner saved.';
    } elseif ($action === 'delete_partner') {
        exec_sql('DELETE FROM partners WHERE id=?', [(int) $_POST['id']]);
        $msg = 'Partner deleted.';
    } elseif ($action === 'save_settings') {
        foreach (['brand_name', 'logo_url', 'support_email', 'support_whatsapp', 'api_secret', 'sms_token'] as $k) {
            set_setting($k, trim($_POST[$k] ?? ''));
        }
        set_setting('auto_confirm', isset($_POST['auto_confirm']) ? 1 : 0);
        set_setting('require_utr', isset($_POST['require_utr']) ? 1 : 0);
        set_setting('match_window', max(1, (int) ($_POST['match_window'] ?? 30)));
        if (!empty($_POST['new_password'])) {
            set_setting('admin_pass_hash', hash('sha256', ADMIN_SALT . $_POST['new_password']));
        }
        $msg = 'Settings saved.';
    } elseif ($action === 'sms_mark_paid') {
        $sms = one('SELECT * FROM sms_events WHERE id=?', [(int) $_POST['id']]);
        $order = one('SELECT * FROM orders WHERE id=?', [(int) $_POST['order_id']]);
        if ($sms && $order) {
            mark_order($order['id'], 'paid', $sms['utr'] ?: $order['utr']);
            exec_sql('UPDATE sms_events SET status="manual", matched_order_id=? WHERE id=?', [$order['id'], $sms['id']]);
            $msg = 'SMS attached and order marked paid.';
        }
    } elseif ($action === 'delete_sms') {
        exec_sql('DELETE FROM sms_events WHERE id=?', [(int) $_POST['id']]);
        $msg = 'SMS log deleted.';
    }

    header('Location: index.php?page=' . urlencode($page) . '&msg=' . urlencode($msg));
    exit;
}

if (isset($_GET['msg'])) $msg = $_GET['msg'];
?>

<?php if ($msg): ?><div class="notice"><?= e($msg) ?></div><?php endif; ?>

<?php if ($page === 'dashboard'): ?>
  <?php
    $stats = [
      'Orders' => one('SELECT COUNT(*) c FROM orders')['c'],
      'Paid' => one("SELECT COUNT(*) c FROM orders WHERE status='paid'")['c'],
      'Pending' => one("SELECT COUNT(*) c FROM orders WHERE status='pending'")['c'],
      'SMS events' => one('SELECT COUNT(*) c FROM sms_events')['c'],
      'Partners' => one('SELECT COUNT(*) c FROM partners')['c'],
      'UPI accounts' => one('SELECT COUNT(*) c FROM upi_accounts')['c'],
    ];
  ?>
  <h2>Dashboard</h2>
  <div class="cards">
    <?php foreach ($stats as $label => $value): ?>
      <div class="card"><span><?= e($label) ?></span><strong><?= e($value) ?></strong></div>
    <?php endforeach; ?>
  </div>
  <h3>Recent orders</h3>
  <table>
    <tr><th>Order</th><th>Amount</th><th>Status</th><th>Customer</th><th>Created</th></tr>
    <?php foreach (all('SELECT * FROM orders ORDER BY id DESC LIMIT 10') as $o): ?>
      <tr><td><?= e($o['order_no']) ?></td><td>₹<?= e($o['amount']) ?></td><td><span class="pill <?= e($o['status']) ?>"><?= e($o['status']) ?></span></td><td><?= e($o['customer_name']) ?></td><td><?= e($o['created_at']) ?></td></tr>
    <?php endforeach; ?>
  </table>

<?php elseif ($page === 'orders'): ?>
  <h2>Orders</h2>
  <form method="get" class="row">
    <input type="hidden" name="page" value="orders">
    <select name="status">
      <option value="">All statuses</option>
      <?php foreach (['pending','paid','failed','expired'] as $s): ?>
        <option value="<?= $s ?>" <?= ($_GET['status'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option>
      <?php endforeach; ?>
    </select>
    <button>Filter</button>
  </form>
  <?php
    $filter = $_GET['status'] ?? '';
    $orders = $filter ? all('SELECT * FROM orders WHERE status=? ORDER BY id DESC', [$filter]) : all('SELECT * FROM orders ORDER BY id DESC');
  ?>
  <table>
    <tr><th>Order</th><th>Amount</th><th>Customer</th><th>UTR</th><th>Status</th><th>Time</th><th>Action</th></tr>
    <?php foreach ($orders as $o): ?>
      <tr>
        <td><?= e($o['order_no']) ?></td><td>₹<?= e($o['amount']) ?></td>
        <td><?= e($o['customer_name'] . ' ' . $o['customer_mobile']) ?></td>
        <td><?= e($o['utr']) ?></td>
        <td><span class="pill <?= e($o['status']) ?>"><?= e($o['status']) ?></span></td>
        <td><?= e($o['created_at']) ?></td>
        <td class="actions">
          <form method="post" class="inline"><input type="hidden" name="action" value="mark_order"><input type="hidden" name="id" value="<?= $o['id'] ?>">
            <input name="utr" value="<?= e($o['utr']) ?>" placeholder="UTR" size="8">
            <select name="status"><option value="paid">paid</option><option value="failed">failed</option><option value="pending">pending</option></select>
            <button>Save</button>
          </form>
          <form method="post" class="inline" onsubmit="return confirm('Delete this order?')"><input type="hidden" name="action" value="delete_order"><input type="hidden" name="id" value="<?= $o['id'] ?>"><button class="danger">Delete</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>

<?php elseif ($page === 'upi'): ?>
  <h2>UPI accounts / QR</h2>
  <p>Add UPI IDs, upload a UPI QR, or add bank details with a bank QR (MQR). Selections open your gallery.</p>
  <form method="post" enctype="multipart/form-data" class="panel">
    <input type="hidden" name="action" value="save_upi">
    <input type="hidden" name="id" value="<?= e($_GET['edit'] ?? '') ?>">
    <?php $edit = ($_GET['edit'] ?? '') ? one('SELECT * FROM upi_accounts WHERE id=?', [(int) $_GET['edit']]) : null; ?>

    <label>Label</label><input name="label" value="<?= e($edit['label'] ?? '') ?>" placeholder="Primary UPI" required>
    <label>UPI ID</label><input name="upi_id" value="<?= e($edit['upi_id'] ?? '') ?>" placeholder="yourname@paytm" required>
    <label>Merchant name</label><input name="merchant_name" value="<?= e($edit['merchant_name'] ?? 'XPay') ?>" required>
    <label class="check"><input type="checkbox" name="active" <?= ($edit['active'] ?? 1) ? 'checked' : '' ?>> Active</label>
    <label class="check"><input type="checkbox" name="is_default" <?= ($edit['is_default'] ?? 0) ? 'checked' : '' ?>> Default QR</label>

    <div class="upload-box">
      <label>UPI QR code (optional)</label>
      <input type="file" name="upi_qr" id="upi_qr" class="file-input" accept="image/*">
      <button type="button" class="secondary" onclick="document.getElementById('upi_qr').click()">Upload UPI QR from gallery</button>
      <div class="preview-wrap">
        <img id="upiPreview" class="qr-preview" src="<?= e($edit['upi_qr_path'] ?? '') ?>" alt="UPI QR preview">
        <?php if (!empty($edit['upi_qr_path'])): ?><span class="hint">Current QR saved</span><?php endif; ?>
      </div>
    </div>

    <fieldset class="bank-fields">
      <legend>Bank account details (optional)</legend>
      <label>Account number</label><input name="bank_account" value="<?= e($edit['bank_account'] ?? '') ?>" placeholder="0000000000">
      <label>IFSC code</label><input name="bank_ifsc" value="<?= e($edit['bank_ifsc'] ?? '') ?>" placeholder="HDFC0000001">
      <label>Account holder name</label><input name="bank_holder" value="<?= e($edit['bank_holder'] ?? '') ?>" placeholder="Account holder">

      <div class="upload-box">
        <label>Bank QR / MQR image (optional)</label>
        <input type="file" name="bank_qr" id="bank_qr" class="file-input" accept="image/*">
        <button type="button" class="secondary" onclick="document.getElementById('bank_qr').click()">Upload bank MQR from gallery</button>
        <div class="preview-wrap">
          <img id="bankPreview" class="qr-preview" src="<?= e($edit['bank_qr_path'] ?? '') ?>" alt="Bank QR preview">
          <?php if (!empty($edit['bank_qr_path'])): ?><span class="hint">Current bank QR saved</span><?php endif; ?>
        </div>
      </div>
    </fieldset>

    <button class="primary">Save UPI</button>
  </form>
  <table>
    <tr><th>Label</th><th>UPI ID</th><th>Bank</th><th>UPI QR</th><th>Bank QR</th><th>Status</th><th>Default</th><th>Action</th></tr>
    <?php foreach (all('SELECT * FROM upi_accounts ORDER BY id DESC') as $u): ?>
      <tr>
        <td><?= e($u['label']) ?></td><td><?= e($u['upi_id']) ?></td>
        <td><?= e($u['bank_holder'] ?: '-') ?><?= $u['bank_account'] ? '<br><small>' . e($u['bank_account']) . ' · ' . e($u['bank_ifsc']) . '</small>' : '' ?></td>
        <td><?= $u['upi_qr_path'] ? '<img class="mini-qr" src="' . e($u['upi_qr_path']) . '" alt="QR">' : '-' ?></td>
        <td><?= $u['bank_qr_path'] ? '<img class="mini-qr" src="' . e($u['bank_qr_path']) . '" alt="Bank QR">' : '-' ?></td>
        <td><?= $u['active'] ? 'Active' : 'Disabled' ?></td><td><?= $u['is_default'] ? 'YES' : '-' ?></td>
        <td class="actions"><a href="index.php?page=upi&edit=<?= $u['id'] ?>">Edit</a>
          <form method="post" class="inline" onsubmit="return confirm('Delete this UPI?')"><input type="hidden" name="action" value="delete_upi"><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="danger">Delete</button></form>
        </td></tr>
    <?php endforeach; ?>
  </table>

<?php elseif ($page === 'partners'): ?>
  <h2>Partners / resellers</h2>
  <form method="post" class="panel">
    <input type="hidden" name="action" value="save_partner">
    <input type="hidden" name="id" value="<?= e($_GET['edit'] ?? '') ?>">
    <?php $edit = ($_GET['edit'] ?? '') ? one('SELECT * FROM partners WHERE id=?', [(int) $_GET['edit']]) : null; ?>
    <label>Name</label><input name="name" value="<?= e($edit['name'] ?? '') ?>" required>
    <label>Email</label><input name="email" value="<?= e($edit['email'] ?? '') ?>">
    <label>Mobile</label><input name="mobile" value="<?= e($edit['mobile'] ?? '') ?>">
    <label class="check"><input type="checkbox" name="active" <?= ($edit['active'] ?? 1) ? 'checked' : '' ?>> Active</label>
    <button class="primary">Save partner</button>
  </form>
  <table>
    <tr><th>Name</th><th>API key</th><th>API secret</th><th>Status</th><th>Action</th></tr>
    <?php foreach (all('SELECT * FROM partners ORDER BY id DESC') as $p): ?>
      <tr><td><?= e($p['name']) ?></td><td><code><?= e($p['api_key']) ?></code></td><td><code><?= e($p['api_secret']) ?></code></td>
        <td><?= $p['active'] ? 'Active' : 'Disabled' ?></td>
        <td class="actions"><a href="index.php?page=partners&edit=<?= $p['id'] ?>">Edit</a>
          <form method="post" class="inline" onsubmit="return confirm('Delete this partner?')"><input type="hidden" name="action" value="delete_partner"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="danger">Delete</button></form>
        </td></tr>
    <?php endforeach; ?>
  </table>

<?php elseif ($page === 'sms'): ?>
  <h2>SMS confirmation log</h2>
  <p>Messages posted by the XPay Confirm APK. Unmatched messages can be attached to an order manually.</p>
  <?php $pending = all("SELECT id, order_no, amount FROM orders WHERE status='pending' ORDER BY id DESC LIMIT 50"); ?>
  <table>
    <tr><th>Time</th><th>Sender</th><th>Amount</th><th>UTR</th><th>Status</th><th>Message</th><th>Action</th></tr>
    <?php foreach (all('SELECT * FROM sms_events ORDER BY id DESC LIMIT 100') as $s): ?>
      <tr><td><?= e($s['created_at']) ?></td><td><?= e($s['sender']) ?></td><td><?= $s['amount'] ? '₹' . e($s['amount']) : '-' ?></td><td><?= e($s['utr']) ?></td>
        <td><span class="pill <?= e($s['status']) ?>"><?= e($s['status']) ?></span></td>
        <td class="msg"><?= e(substr($s['message'], 0, 120)) ?></td>
        <td class="actions">
          <form method="post" class="inline"><input type="hidden" name="action" value="sms_mark_paid"><input type="hidden" name="id" value="<?= $s['id'] ?>">
            <select name="order_id" required><option value="">Select order</option>
              <?php foreach ($pending as $o): ?><option value="<?= $o['id'] ?>"><?= e($o['order_no'] . ' · ₹' . $o['amount']) ?></option><?php endforeach; ?>
            </select><button>Attach</button>
          </form>
          <form method="post" class="inline" onsubmit="return confirm('Delete this log?')"><input type="hidden" name="action" value="delete_sms"><input type="hidden" name="id" value="<?= $s['id'] ?>"><button class="danger">Delete</button></form>
        </td></tr>
    <?php endforeach; ?>
  </table>

<?php elseif ($page === 'integrate'): ?>
  <h2>Add XPay to your website</h2>
  <?php $partners = all('SELECT api_key FROM partners WHERE active=1 ORDER BY id DESC'); ?>
  <h3>1. Redirect integration</h3>
  <pre>POST <?= e(APP_URL) ?>/api/create_order.php
{ "api_key": "YOUR_API_KEY", "amount": 100, "order_no": "ORDER123",
  "customer_name": "Customer", "customer_mobile": "9999999999",
  "callback_url": "https://your-site.com/callback.php" }

Response: { "success": true, "pay_url": "https://.../pay.php?order=ORDER123&sig=..." }
Redirect the customer to pay_url.</pre>

  <h3>2. Button embed</h3>
  <pre>&lt;script src="<?= e(APP_URL) ?>/widget.js"&gt;&lt;/script&gt;
&lt;div class="xpay-pay" data-api-key="YOUR_API_KEY" data-amount="100"
     data-order-no="ORDER123" data-customer-name="Customer"&gt;&lt;/div&gt;</pre>

  <h3>3. Check status</h3>
  <pre>GET <?= e(APP_URL) ?>/api/status.php?api_key=YOUR_API_KEY&order_no=ORDER123</pre>

  <h3>4. Webhook</h3>
  <p>On status change XPay POSTs JSON to your <code>callback_url</code> with header <code>X-XPay-Signature</code> (HMAC-SHA256 with your partner secret).</p>

<?php elseif ($page === 'settings'): ?>
  <h2>Settings</h2>
  <form method="post" class="panel">
    <input type="hidden" name="action" value="save_settings">
    <label>Brand name</label><input name="brand_name" value="<?= e(setting('brand_name', 'XPay')) ?>" required>
    <label>Logo URL (optional, shown in QR centre)</label><input name="logo_url" value="<?= e(setting('logo_url')) ?>" placeholder="https://your-site.com/logo.png">
    <label>Support email</label><input name="support_email" value="<?= e(setting('support_email')) ?>">
    <label>Support WhatsApp</label><input name="support_whatsapp" value="<?= e(setting('support_whatsapp')) ?>" placeholder="919999999999">
    <label>API secret</label>
    <input id="api_secret" name="api_secret" value="<?= e(setting('api_secret')) ?>">
    <button type="button" class="secondary" onclick="fillRandom('api_secret', 'xps_')">Generate random API secret</button>

    <label>SMS token (APK uses this)</label>
    <input id="sms_token" name="sms_token" value="<?= e(setting('sms_token')) ?>">
    <button type="button" class="secondary" onclick="fillRandom('sms_token', 'sms_')">Generate random SMS token</button>
    <label>Match window (minutes)</label><input name="match_window" type="number" value="<?= e(setting('match_window', 30)) ?>">
    <label class="check"><input type="checkbox" name="auto_confirm" <?= setting('auto_confirm', 1) ? 'checked' : '' ?>> Auto-confirm payments from matching SMS</label>
    <label class="check"><input type="checkbox" name="require_utr" <?= setting('require_utr', 0) ? 'checked' : '' ?>> Require UTR in SMS before auto-confirm</label>
    <label>New admin password (leave blank to keep current)</label><input name="new_password" type="password">
    <button class="primary">Save settings</button>
  </form>
<?php endif; ?>

<script>
function fillRandom(id, prefix) {
  var bytes = new Uint8Array(16);
  crypto.getRandomValues(bytes);
  var hex = Array.from(bytes).map(function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  document.getElementById(id).value = prefix + hex;
}

function previewImage(input, previewId) {
  var preview = document.getElementById(previewId);
  if (!input.files || !input.files[0]) return;
  var reader = new FileReader();
  reader.onload = function (ev) { preview.src = ev.target.result; };
  reader.readAsDataURL(input.files[0]);
}

document.getElementById('upi_qr')?.addEventListener('change', function () { previewImage(this, 'upiPreview'); });
document.getElementById('bank_qr')?.addEventListener('change', function () { previewImage(this, 'bankPreview'); });
</script>
<?php require_once __DIR__ . '/_footer.php'; ?>
