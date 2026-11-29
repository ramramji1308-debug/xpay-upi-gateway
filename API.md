# XPay Gateway — Website API Documentation

Base URL: `https://pay.yourdomain.com`  
Replace this with the domain where you uploaded the `server/` files.

All request/response bodies are JSON. Form-encoded POST also works.

---

## 1. Create a payment order

**Endpoint:** `POST /api/create_order.php`

### Request body

| Field | Required | Description |
|---|---|---|
| `api_key` | Yes | Partner API key from Admin → Partners |
| `amount` | Yes | Amount in INR, e.g. `100` or `99.50` |
| `order_no` | No | Your own order ID. If omitted, XPay generates one |
| `customer_name` | No | Customer name |
| `customer_mobile` | No | Customer mobile number |
| `callback_url` | No | Webhook URL on your website |
| `note` | No | Internal note |
| `upi_id` | No | Use a specific active UPI ID added in Admin → UPI / QR |

### Example (JavaScript)

```js
const res = await fetch('https://pay.yourdomain.com/api/create_order.php', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({
    api_key: 'xpk_xxxxxxxxxxxxxxxx',
    amount: 100,
    order_no: 'ORDER123',
    customer_name: 'Ravi Kumar',
    customer_mobile: '9999999999',
    callback_url: 'https://your-site.com/xpay-callback.php'
  })
});
const data = await res.json();

if (data.success) {
  window.location.href = data.pay_url;   // redirect customer to payment page
} else {
  alert(data.error);
}
```

### Success response

```json
{
  "success": true,
  "order_no": "ORDER123",
  "amount": 100,
  "pay_url": "https://pay.yourdomain.com/pay.php?order=ORDER123&sig=...."
}
```

Redirect the customer to `pay_url`. Do **not** expose `pay_url` before creating the order, and do not modify it.

### Error responses

| HTTP | Response | Reason |
|---|---|---|
| 401 | `{"success":false,"error":"Invalid API key"}` | Wrong/inactive partner key |
| 400 | `{"success":false,"error":"Invalid amount"}` | Amount missing or <= 0 |
| 409 | `{"success":false,"error":"Order number already exists"}` | Duplicate `order_no` |

---

## 2. Check payment status

**Endpoint:** `GET /api/status.php?api_key=YOUR_API_KEY&order_no=ORDER123`

```js
const r = await fetch(
  'https://pay.yourdomain.com/api/status.php?api_key=xpk_xxx&order_no=ORDER123'
);
const d = await r.json();
```

### Success response

```json
{
  "success": true,
  "order_no": "ORDER123",
  "amount": 100,
  "status": "paid",
  "utr": "123456789012",
  "created_at": "2026-11-29 18:20:00",
  "paid_at": "2026-11-29 18:21:15"
}
```

Possible `status` values: `pending`, `paid`, `failed`, `expired`.

| HTTP | Response | Reason |
|---|---|---|
| 401 | `Invalid API key` | Wrong/inactive key |
| 404 | `Order not found` | Unknown order number |

Use this endpoint to poll status on a “payment processing” page, or rely on the webhook below.

---

## 3. Webhook (automatic payment notification)

When an order status changes (SMS auto-confirm, admin mark paid/failed), XPay POSTs JSON to your `callback_url`.

### Header

```
X-XPay-Signature: <HMAC-SHA256 of raw body using partner api_secret>
```

### Payload

```json
{
  "event": "order.paid",
  "order_no": "ORDER123",
  "amount": 100,
  "status": "paid",
  "utr": "123456789012",
  "timestamp": "2026-11-29T18:21:15+00:00"
}
```

`event` can be `order.paid`, `order.failed`, or `order.pending`.

### PHP verification example (`xpay-callback.php`)

```php
<?php
$raw  = file_get_contents('php://input');
$sig  = $_SERVER['HTTP_X_XPAY_SIGNATURE'] ?? '';
$expected = hash_hmac('sha256', $raw, 'xps_YOUR_PARTNER_SECRET');

if (!hash_equals($expected, $sig)) {
    http_response_code(401);
    exit('Invalid signature');
}

$data = json_decode($raw, true);

if (($data['status'] ?? '') === 'paid') {
    // TODO: verify amount and order_no match your database,
    // then mark your own order as paid.
    file_put_contents('xpay-paid.log', json_encode($data) . PHP_EOL, FILE_APPEND);
}

echo 'OK';
```

⚠️ Verify the signature **and** check that `order_no` and `amount` match your own record before delivering goods.

---

## 4. Button embed (no backend code needed on button click)

Add this to your website:

```html
<script src="https://pay.yourdomain.com/widget.js"></script>

<div class="xpay-pay"
     data-api-key="xpk_xxxxxxxxxxxxxxxx"
     data-amount="100"
     data-order-no="ORDER123"
     data-customer-name="Ravi Kumar"
     data-customer-mobile="9999999999"
     data-label="Pay ₹100">
</div>
```

Clicking the button creates the order and redirects the customer to `pay.php`.

---

## 5. iframe embed

Create the order first via `create_order.php`, then embed `pay_url`:

```html
<iframe src="PAY_URL_HERE" width="100%" height="720" style="border:0"></iframe>
```

For iframe flows, also pass `callback_url` when creating the order so your site gets notified.

---

## 6. SMS confirmation endpoint (used by XPay Confirm APK)

This is internal — the APK posts to it automatically. You normally do not call it from your website.

**Endpoint:** `POST /api/sms.php`

```json
{
  "token": "sms_token_from_admin_settings",
  "message": "Rs 100.00 credited to your account. UPI Ref 123456789012",
  "sender": "HDFCBNK",
  "timestamp": 1764412800
}
```

Response:

```json
{"success":true,"amount":100,"utr":"123456789012","status":"matched","matched_order_id":12}
```

`status` is `matched` when auto-confirmed, otherwise `unmatched`.

---

## 7. Setup checklist

1. Admin → **Partners** → create a partner. Copy `api_key` and `api_secret`.
2. Admin → **UPI / QR** → add UPI ID / bank details, set Default QR.
3. Admin → **Settings** → generate API secret and SMS token, save.
4. Install `XPayConfirm.apk` on your own phone, set gateway URL + SMS token, press **Send test**.
5. Create a test order of ₹1, open `pay_url`, pay from your own UPI app.
6. Confirm via `api/status.php` and/or webhook. Check Admin → **SMS Log**.

---

## Notes

- `pay_url` is signed with the **global API secret** from Admin → Settings. Do not share that secret publicly.
- Partner `api_secret` is only for webhook verification and must stay on your server.
- Auto-confirm relies on SMS amount matching. Keep **Require UTR** enabled for stricter matching, and verify manually in Admin → Orders when in doubt.
- Use only your own UPI accounts and genuine customer payments.
