<?php
require_once __DIR__ . '/config.php';

function db() {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function all($sql, $params = []) {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function one($sql, $params = []) {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetch();
}

function exec_sql($sql, $params = []) {
    $st = db()->prepare($sql);
    return $st->execute($params);
}

function setting($key, $default = '') {
    try {
        $row = one('SELECT `' . $key . '` AS v FROM settings WHERE id=1');
        return $row && $row['v'] !== null && $row['v'] !== '' ? $row['v'] : $default;
    } catch (Exception $e) {
        return $default;
    }
}

function set_setting($key, $value) {
    return exec_sql('UPDATE settings SET `' . $key . '`=?, updated_at=NOW() WHERE id=1', [$value]);
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function gen_key($prefix = 'xp_') {
    return $prefix . bin2hex(random_bytes(12));
}

function upload_image($field, $prefix) {
    if (empty($_FILES[$field]['tmp_name']) || !is_uploaded_file($_FILES[$field]['tmp_name'])) return '';
    $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) return '';
    $dir = __DIR__ . '/uploads';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $name = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (move_uploaded_file($_FILES[$field]['tmp_name'], $dir . '/' . $name)) {
        return 'uploads/' . $name;
    }
    return '';
}

function hmac_sign($data, $secret) {
    return hash_hmac('sha256', $data, $secret);
}

function admin_required() {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['xpay_admin'])) {
        header('Location: login.php');
        exit;
    }
}

function parse_sms($message) {
    $amount = null;
    $utr = '';
    if (preg_match('/(?:Rs\.?|₹|INR)\s*([0-9][0-9,]*\.?\d{0,2})/i', $message, $m)) {
        $amount = (float) str_replace(',', '', $m[1]);
    } elseif (preg_match('/\b([0-9][0-9,]*\.\d{2})\b/', $message, $m)) {
        $amount = (float) str_replace(',', '', $m[1]);
    }
    if (preg_match('/(?:UTR|Ref(?:erence)?|Txn(?: ID)?|Transaction ID)[^0-9A-Za-z]{0,20}([0-9A-Za-z]{8,20})/i', $message, $m)) {
        $utr = $m[1];
    } elseif (preg_match('/\b([0-9]{12})\b/', $message, $m)) {
        $utr = $m[1];
    }
    $positive = preg_match('/(credited|received|deposited|paid|success|collected)/i', $message)
        && !preg_match('/(debited|failed|declined|reversed)/i', $message);
    return [$amount, $utr, $positive];
}

function send_webhook($order) {
    if (empty($order['callback_url'])) return;
    $partner = $order['partner_id'] ? one('SELECT api_secret FROM partners WHERE id=?', [$order['partner_id']]) : null;
    $secret = $partner['api_secret'] ?? setting('api_secret');
    $payload = json_encode([
        'event' => 'order.' . $order['status'],
        'order_no' => $order['order_no'],
        'amount' => (float) $order['amount'],
        'status' => $order['status'],
        'utr' => $order['utr'],
        'timestamp' => date('c'),
    ]);
    $signature = hmac_sign($payload, $secret);
    if (function_exists('curl_init')) {
        $ch = curl_init($order['callback_url']);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'X-XPay-Signature: ' . $signature,
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_exec($ch);
        curl_close($ch);
    }
}

function mark_order($id, $status, $utr = '') {
    exec_sql('UPDATE orders SET status=?, utr=?, paid_at=? WHERE id=?', [
        $status,
        $utr,
        $status === 'paid' ? date('Y-m-d H:i:s') : null,
        $id,
    ]);
    $order = one('SELECT * FROM orders WHERE id=?', [$id]);
    if ($order) send_webhook($order);
}
