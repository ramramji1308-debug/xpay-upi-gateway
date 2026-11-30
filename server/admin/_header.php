<?php
if (isset($_GET['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}
require_once __DIR__ . '/../inc.php';
admin_required();
$page = $_GET['page'] ?? 'dashboard';
$brand = setting('brand_name', 'XPay');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($brand) ?> Admin</title>
<link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<header class="topbar">
  <div class="brand"><?= e($brand) ?> <span>Admin</span></div>
  <nav>
    <a href="index.php?page=dashboard" class="<?= $page === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
    <a href="index.php?page=orders" class="<?= $page === 'orders' ? 'active' : '' ?>">Orders</a>
    <a href="index.php?page=upi" class="<?= $page === 'upi' ? 'active' : '' ?>">UPI / QR</a>
    <a href="index.php?page=partners" class="<?= $page === 'partners' ? 'active' : '' ?>">Partners</a>
    <a href="index.php?page=sms" class="<?= $page === 'sms' ? 'active' : '' ?>">SMS Log</a>
    <a href="index.php?page=integrate" class="<?= $page === 'integrate' ? 'active' : '' ?>">Integrate</a>
    <a href="index.php?page=settings" class="<?= $page === 'settings' ? 'active' : '' ?>">Settings</a>
    <a href="logout.php">Sign out</a>
  </nav>
</header>
<main>
