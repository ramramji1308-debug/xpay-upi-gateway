-- Run this if you already imported the first version of schema.sql
ALTER TABLE `upi_accounts`
  ADD COLUMN `upi_qr_path` VARCHAR(255) NOT NULL DEFAULT '' AFTER `is_default`,
  ADD COLUMN `bank_account` VARCHAR(60) NOT NULL DEFAULT '' AFTER `upi_qr_path`,
  ADD COLUMN `bank_ifsc` VARCHAR(30) NOT NULL DEFAULT '' AFTER `bank_account`,
  ADD COLUMN `bank_holder` VARCHAR(120) NOT NULL DEFAULT '' AFTER `bank_ifsc`,
  ADD COLUMN `bank_qr_path` VARCHAR(255) NOT NULL DEFAULT '' AFTER `bank_holder`;
