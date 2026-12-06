-- DOTO Migration 002: 6 Domain Modules (Contacts, Ledger, Vault, Daily Logs, Academics, Maintenance)
-- Safe and idempotent for MySQL 8.0+ / MariaDB 10.3+

SET NAMES utf8mb4;

-- A. Contacts (Stakeholders & Collaborators)
CREATE TABLE IF NOT EXISTS `contacts` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `role` VARCHAR(120) DEFAULT NULL,
  `context` ENUM('syntista', 'freelance', 'college', 'personal') NOT NULL DEFAULT 'personal',
  `phone_or_handle` VARCHAR(150) DEFAULT NULL,
  `project_id` VARCHAR(36) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `last_contacted` DATE DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_contacts_user` (`user_id`, `context`),
  KEY `idx_contacts_project` (`project_id`),
  CONSTRAINT `fk_contacts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_contacts_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Optional many-to-many linking between projects and contacts
CREATE TABLE IF NOT EXISTS `project_contacts` (
  `id` VARCHAR(36) NOT NULL,
  `project_id` VARCHAR(36) NOT NULL,
  `contact_id` VARCHAR(36) NOT NULL,
  `relationship_note` VARCHAR(200) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_project_contact` (`project_id`, `contact_id`),
  KEY `idx_pc_contact` (`contact_id`),
  CONSTRAINT `fk_pc_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pc_contact` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- B. Ledger Entries (Finances & Project Ledger in INR)
CREATE TABLE IF NOT EXISTS `ledger_entries` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `type` ENUM('income', 'expense', 'receivable') NOT NULL,
  `amount_inr` DECIMAL(12, 2) NOT NULL,
  `category` VARCHAR(80) NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `project_id` VARCHAR(36) DEFAULT NULL,
  `status` ENUM('paid', 'pending') NOT NULL DEFAULT 'paid',
  `entry_date` DATE NOT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ledger_user_date` (`user_id`, `entry_date`),
  KEY `idx_ledger_user_type_status` (`user_id`, `type`, `status`),
  KEY `idx_ledger_project` (`project_id`),
  CONSTRAINT `fk_ledger_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ledger_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- C. Vault Snippets (Deploy Commands, Configs & Reference Notes)
CREATE TABLE IF NOT EXISTS `vault_snippets` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `type` ENUM('env_var', 'ssh_command', 'sql_snippet', 'credential_ref', 'architecture_note') NOT NULL,
  `project_id` VARCHAR(36) DEFAULT NULL,
  `content` TEXT NOT NULL,
  `tags` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_vault_user_type` (`user_id`, `type`),
  KEY `idx_vault_project` (`project_id`),
  KEY `idx_vault_title_tags` (`title`(120), `tags`(120)),
  FULLTEXT KEY `ft_vault_search` (`title`, `tags`, `content`),
  CONSTRAINT `fk_vault_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_vault_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- D. Daily Logs (Daily Reflection & Energy Journal)
CREATE TABLE IF NOT EXISTS `daily_logs` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `log_date` DATE NOT NULL,
  `energy_level` TINYINT UNSIGNED NOT NULL,
  `win_of_the_day` TEXT DEFAULT NULL,
  `blocker` TEXT DEFAULT NULL,
  `reflection` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_daily_logs_user_date` (`user_id`, `log_date`),
  KEY `idx_daily_logs_user` (`user_id`, `log_date`),
  CONSTRAINT `fk_daily_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- E. Academic Tracker (IGNOU BCA Coursework & Exams)
CREATE TABLE IF NOT EXISTS `academic_tracker` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `course_code` VARCHAR(32) NOT NULL,
  `course_title` VARCHAR(200) DEFAULT NULL,
  `semester` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `item_type` ENUM('assignment', 'lab', 'exam', 're_registration') NOT NULL,
  `due_date` DATE DEFAULT NULL,
  `status` ENUM('pending', 'in_progress', 'submitted', 'completed', 'graded') NOT NULL DEFAULT 'pending',
  `score` VARCHAR(32) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_academic_user_sem` (`user_id`, `semester`, `status`),
  KEY `idx_academic_due` (`user_id`, `due_date`),
  CONSTRAINT `fk_academic_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- F. Maintenance Logs (Physical Asset & Vehicle Upkeep)
CREATE TABLE IF NOT EXISTS `maintenance_logs` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `asset_name` VARCHAR(120) NOT NULL,
  `service_type` VARCHAR(150) NOT NULL,
  `odometer_or_metric` VARCHAR(80) DEFAULT NULL,
  `performed_date` DATE NOT NULL,
  `next_due_date` DATE DEFAULT NULL,
  `cost_inr` DECIMAL(10, 2) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_maintenance_user_asset` (`user_id`, `asset_name`),
  KEY `idx_maintenance_due` (`user_id`, `next_due_date`),
  CONSTRAINT `fk_maintenance_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
