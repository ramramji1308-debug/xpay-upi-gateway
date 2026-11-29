-- XPay UPI Gateway schema
CREATE TABLE IF NOT EXISTS `settings` (
  `id` INT(1) NOT NULL PRIMARY KEY,
  `brand_name` VARCHAR(100) NOT NULL DEFAULT 'XPay',
  `logo_url` VARCHAR(255) NOT NULL DEFAULT '',
  `support_email` VARCHAR(120) NOT NULL DEFAULT '',
  `support_whatsapp` VARCHAR(30) NOT NULL DEFAULT '',
  `auto_confirm` TINYINT(1) NOT NULL DEFAULT 1,
  `require_utr` TINYINT(1) NOT NULL DEFAULT 0,
  `match_window` INT(11) NOT NULL DEFAULT 30,
  `api_secret` VARCHAR(100) NOT NULL DEFAULT 'change_this_api_secret',
  `sms_token` VARCHAR(100) NOT NULL DEFAULT 'change_this_sms_token',
  `admin_pass_hash` VARCHAR(128) NOT NULL DEFAULT '6a49a8cf86ad97cfe7107454970ee937cce6fc9f4b58f598314ffe8b91517642',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `settings` (`id`) VALUES (1);

CREATE TABLE IF NOT EXISTS `upi_accounts` (
  `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `label` VARCHAR(100) NOT NULL,
  `upi_id` VARCHAR(120) NOT NULL,
  `merchant_name` VARCHAR(120) NOT NULL DEFAULT 'XPay',
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `upi_qr_path` VARCHAR(255) NOT NULL DEFAULT '',
  `bank_account` VARCHAR(60) NOT NULL DEFAULT '',
  `bank_ifsc` VARCHAR(30) NOT NULL DEFAULT '',
  `bank_holder` VARCHAR(120) NOT NULL DEFAULT '',
  `bank_qr_path` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `partners` (
  `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(120) NOT NULL DEFAULT '',
  `mobile` VARCHAR(30) NOT NULL DEFAULT '',
  `api_key` VARCHAR(60) NOT NULL,
  `api_secret` VARCHAR(100) NOT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_api_key` (`api_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `orders` (
  `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `order_no` VARCHAR(100) NOT NULL,
  `partner_id` INT(11) DEFAULT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `customer_name` VARCHAR(120) NOT NULL DEFAULT '',
  `customer_mobile` VARCHAR(30) NOT NULL DEFAULT '',
  `upi_account_id` INT(11) DEFAULT NULL,
  `status` ENUM('pending','paid','failed','expired') NOT NULL DEFAULT 'pending',
  `utr` VARCHAR(80) NOT NULL DEFAULT '',
  `note` TEXT NOT NULL,
  `callback_url` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `paid_at` DATETIME DEFAULT NULL,
  UNIQUE KEY `uniq_order_no` (`order_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `sms_events` (
  `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `sender` VARCHAR(40) NOT NULL DEFAULT '',
  `message` TEXT NOT NULL,
  `amount` DECIMAL(10,2) DEFAULT NULL,
  `utr` VARCHAR(80) NOT NULL DEFAULT '',
  `matched_order_id` INT(11) DEFAULT NULL,
  `status` ENUM('matched','unmatched','manual','ignored') NOT NULL DEFAULT 'unmatched',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
