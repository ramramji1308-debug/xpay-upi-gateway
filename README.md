# XPay UPI Gateway

White-label UPI payment gateway for Hostinger shared hosting. **No Paytm API keys required.**

## How it works

1. Your website creates an order through `api/create_order.php` and redirects the customer to the hosted `pay.php` page.
2. `pay.php` shows a UPI QR and deep link generated from your own UPI ID (`upi://pay?pa=...&am=...&tn=...`).
3. The customer pays with any UPI app and optionally submits the UTR.
4. The **XPay Confirm APK** on your own Android phone reads the payment SMS, extracts the amount/UTR, and POSTs it to `api/sms.php`.
5. The gateway matches it with a recent pending order and marks it paid. Admin can always override manually.

## Hostinger setup (shared hosting)

1. In Hostinger, create a MySQL database and user. Note the DB name, user and password.
2. Upload the contents of `server/` into `public_html` (or into a subdomain folder such as `public_html/pay`).
3. Import `server/schema.sql` via phpMyAdmin. If you already imported the first version, run `server/upgrade.sql` instead.
4. Edit `server/config.php`:
   - `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
   - `APP_URL` → your full URL, e.g. `https://pay.yourdomain.com`
5. Visit `https://your-domain/admin/login.php`.

**Default admin:** `admin` / `XPayAdmin@2026`  
Change it in **Admin → Settings → New admin password** immediately.

Also change in Admin → Settings:
- `API secret` (used to sign payment links)
- `SMS token` (used by the APK)

## Admin panel — full control

- **Dashboard** — order, paid, pending, SMS, partner and UPI counts
- **Orders** — filter, mark paid/failed/pending, edit UTR, delete
- **UPI / QR** — add/edit/delete UPI IDs, merchant name, activate and set the default QR
- **Partners** — create resellers with their own API key and secret
- **SMS Log** — every SMS from the APK, match to an order manually if needed
- **Integrate** — ready copy/paste snippets
- **Settings** — brand name, logo URL, support email/WhatsApp, auto-confirm rules, match window, tokens, admin password. **Generate random API secret / SMS token** buttons are provided under each field.

## Change UPI / QR / Bank

Admin → **UPI / QR**. Add each UPI ID with a label and merchant name, tick **Default QR** for the one to use. Per-order UPI can also be chosen by passing `upi_id` in `create_order.php`.

- **Upload UPI QR from gallery** — choose an image; it is shown on the payment page instead of the generated QR.
- **Bank details** — account number, IFSC and holder name.
- **Upload bank MQR from gallery** — bank QR image shown in the “Pay by bank transfer” section on the payment page.

Uploaded images are saved in `server/uploads/`. Keep that folder writable.

## Add the gateway to your website

Full developer documentation with webhook verification and copy/paste examples: **[API.md](API.md)**

### 1. Redirect flow
```js
const res = await fetch('https://pay.yourdomain.com/api/create_order.php', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({
    api_key: 'YOUR_API_KEY',
    amount: 100,
    order_no: 'ORDER123',
    customer_name: 'Customer Name',
    customer_mobile: '9999999999',
    callback_url: 'https://your-site.com/callback.php'
  })
});
const data = await res.json();
window.location.href = data.pay_url;
```

### 2. Button embed
```html
<script src="https://pay.yourdomain.com/widget.js"></script>
<div class="xpay-pay" data-api-key="YOUR_API_KEY" data-amount="100"
     data-order-no="ORDER123" data-customer-name="Customer"></div>
```

### 3. Check status
```
GET https://pay.yourdomain.com/api/status.php?api_key=YOUR_API_KEY&order_no=ORDER123
```

### 4. Webhook
When an order changes status, XPay POSTs JSON to your `callback_url` with header `X-XPay-Signature` (HMAC-SHA256 using the partner secret):
```json
{"event":"order.paid","order_no":"ORDER123","amount":100,"status":"paid","utr":"123456789012","timestamp":"..."}
```

## XPay Confirm APK

Install `XPayConfirm.apk` on your own Android phone, grant SMS permission, then open the app and set:

- **Gateway URL** — `https://pay.yourdomain.com`
- **SMS token** — the same token from Admin → Settings

Press **Save settings** and **Send test**. The SMS log should show the test message. From then on, payment SMS messages are forwarded automatically. Only credit messages containing an amount are sent.

## Resale notes

- Create one **Partner** per reseller in Admin → Partners. Each gets a separate API key/secret and webhook.
- Brand name, logo, support contacts and UPI IDs are all white-label.
- Auto-confirm is based on SMS matching, not a bank API. Keep **Require UTR** on if you want stricter matching, and let admins verify manually when in doubt.
- Use only your own UPI accounts and your customers' genuine payments. Do not use other people's SMS or payment data.

## Files

- `server/` — complete PHP application to upload to Hostinger
- `server/schema.sql` — database schema
- `android/` — Kotlin source for the companion APK
- `XPayConfirm.apk` — built companion APK
- `server/assets/qrcode.min.js` — local QR generator (no external API)
