-- Migration 003: Personal Finance Extensions (Accounts / Wallets & Monthly Budgets)
-- Compatible with MySQL 8+ and MariaDB 10.3+
-- Note: Adding columns/FKs to existing `ledger_entries` is handled safely via `db.php` column checks.

SET FOREIGN_KEY_CHECKS = 1;

-- Personal finance accounts / wallets (UPI, Bank, Cash, Credit Card, Savings)
CREATE TABLE IF NOT EXISTS `finance_accounts` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `account_type` ENUM('bank', 'upi', 'cash', 'card', 'savings', 'other') NOT NULL DEFAULT 'bank',
  `opening_balance` DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fin_acc_user` (`user_id`, `is_default`),
  CONSTRAINT `fk_fin_acc_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Monthly spending limits (overall `_monthly_overall_` or per-category budgets)
CREATE TABLE IF NOT EXISTS `finance_budgets` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `category` VARCHAR(80) NOT NULL,
  `month_key` VARCHAR(10) NOT NULL DEFAULT 'default',
  `limit_inr` DECIMAL(12, 2) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_fin_budget_user_cat_month` (`user_id`, `category`, `month_key`),
  KEY `idx_fin_budget_user` (`user_id`),
  CONSTRAINT `fk_fin_budget_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
