CREATE TABLE IF NOT EXISTS users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(45) NOT NULL UNIQUE,
 display_name VARCHAR(120) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role VARCHAR(20) NOT NULL DEFAULT 'tester',
 status VARCHAR(20) NOT NULL DEFAULT 'pending',
 theme VARCHAR(10) NOT NULL DEFAULT 'system',
 created_at DATETIME NOT NULL,
 verified_at DATETIME NULL,
 INDEX idx_users_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS settings (
 setting_key VARCHAR(100) PRIMARY KEY,
 setting_value TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS report_types (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(90) NOT NULL,
 sort_order INT NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS priorities (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(90) NOT NULL,
 weight INT NOT NULL DEFAULT 0,
 color CHAR(7) NOT NULL DEFAULT '#64748b',
 active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS reports (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tracking_token_hash CHAR(64) NOT NULL,
 title VARCHAR(200) NOT NULL,
 kind VARCHAR(12) NOT NULL DEFAULT 'bug',
 description MEDIUMTEXT NOT NULL,
 steps TEXT NULL,
 expected_result TEXT NULL,
 actual_result TEXT NULL,
 reporter_name VARCHAR(120) NOT NULL,
 reporter_email VARCHAR(190) NULL,
 reporter_user_id INT UNSIGNED NULL,
 occurred_at DATETIME NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 type_id INT UNSIGNED NOT NULL,
 priority_id INT UNSIGNED NOT NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'new',
 archived_at DATETIME NULL,
 assigned_to INT UNSIGNED NULL,
 internal_note TEXT NULL,
 INDEX idx_reports_status (status),
 INDEX idx_reports_created (created_at),
 INDEX idx_reports_priority (priority_id),
 INDEX idx_reports_type (type_id),
 INDEX idx_reports_reporter (reporter_user_id),
 INDEX idx_reports_archive (kind,archived_at,created_at),
 CONSTRAINT fk_reports_type FOREIGN KEY (type_id) REFERENCES report_types(id),
 CONSTRAINT fk_reports_priority FOREIGN KEY (priority_id) REFERENCES priorities(id),
 CONSTRAINT fk_reports_reporter FOREIGN KEY (reporter_user_id) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT fk_reports_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS attachments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 report_id BIGINT UNSIGNED NOT NULL,
 original_name VARCHAR(255) NOT NULL,
 stored_name CHAR(48) NOT NULL,
 mime VARCHAR(100) NOT NULL,
 size_bytes BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL,
 INDEX idx_attachments_report (report_id),
 CONSTRAINT fk_attachments_report FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS comments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 report_id BIGINT UNSIGNED NOT NULL,
 author_id INT UNSIGNED NOT NULL,
 body TEXT NOT NULL,
 created_at DATETIME NOT NULL,
 INDEX idx_comments_report (report_id),
 CONSTRAINT fk_comments_report FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE,
 CONSTRAINT fk_comments_author FOREIGN KEY (author_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS audit_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 report_id BIGINT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NULL,
 event VARCHAR(60) NOT NULL,
 detail TEXT NULL,
 created_at DATETIME NOT NULL,
 INDEX idx_audit_report (report_id),
 CONSTRAINT fk_audit_report FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE,
 CONSTRAINT fk_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS rate_limits (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 action_name VARCHAR(32) NOT NULL,
 ip_hash CHAR(64) NOT NULL,
 created_at DATETIME NOT NULL,
 INDEX idx_rate_key (action_name, ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS remember_tokens (
    selector CHAR(24) PRIMARY KEY,
    user_id INTEGER NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at VARCHAR(19) NOT NULL,
    created_at VARCHAR(19) NOT NULL
);

-- v1.5 developer tasks.
CREATE TABLE IF NOT EXISTS tasks (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(200) NOT NULL,
 description MEDIUMTEXT NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'backlog',
 priority VARCHAR(15) NOT NULL DEFAULT 'normal',
 assigned_to INT UNSIGNED NULL,
 created_by INT UNSIGNED NULL,
 source_report_id BIGINT UNSIGNED NULL,
 due_at DATE NULL,
 position INT NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 INDEX idx_tasks_board(status, position, id),
 INDEX idx_tasks_assignee(assigned_to),
 CONSTRAINT fk_tasks_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT fk_tasks_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT fk_tasks_source FOREIGN KEY (source_report_id) REFERENCES reports(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
