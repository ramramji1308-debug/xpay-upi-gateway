<?php
require_once __DIR__ . '/inc.php';

header('Content-Type: text/plain');
echo "XPay database check\n";
echo "===================\n";

try {
    db();
    echo "DB connection: OK\n";
} catch (Throwable $e) {
    echo "DB connection: FAILED — " . $e->getMessage() . "\n";
    echo "\nCheck DB_HOST / DB_NAME / DB_USER / DB_PASS in config.php\n";
    exit;
}

function has_column($table, $column) {
    try {
        $st = db()->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $st->execute([$column]);
        return (bool) $st->fetch();
    } catch (Throwable $e) {
        return false;
    }
}

$tables = ['settings', 'upi_accounts', 'partners', 'orders', 'sms_events'];
foreach ($tables as $t) {
    try {
        db()->query("SELECT 1 FROM `$t` LIMIT 1");
        echo "Table $t: OK\n";
    } catch (Throwable $e) {
        echo "Table $t: MISSING — import schema.sql\n";
    }
}

$needed = ['upi_qr_path', 'bank_account', 'bank_ifsc', 'bank_holder', 'bank_qr_path'];
$missing = [];
foreach ($needed as $c) {
    echo "upi_accounts.$c: " . (has_column('upi_accounts', $c) ? 'OK' : 'MISSING') . "\n";
    if (!has_column('upi_accounts', $c)) $missing[] = $c;
}

if ($missing) {
    echo "\nACTION NEEDED: run upgrade.sql in phpMyAdmin, or import the new schema.sql.\n";
    echo "Missing columns: " . implode(', ', $missing) . "\n";
} else {
    echo "\nAll required columns are present. UPI save should work now.\n";
}

echo "\nUploads folder: ";
$dir = __DIR__ . '/uploads';
if (!is_dir($dir)) @mkdir($dir, 0755, true);
echo is_writable($dir) ? "writable\n" : "NOT WRITABLE — set chmod 755 on server/uploads\n";
