-- BugBoard v1.2 — SQLite schema (SQLite 3.35+, foreign_keys enabled by PDO).
CREATE TABLE IF NOT EXISTS users (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 username TEXT NOT NULL UNIQUE,
 display_name TEXT NOT NULL,
 email TEXT NOT NULL UNIQUE,
 password_hash TEXT NOT NULL,
 role TEXT NOT NULL DEFAULT 'tester',
 status TEXT NOT NULL DEFAULT 'pending',
 theme TEXT NOT NULL DEFAULT 'system',
 created_at TEXT NOT NULL,
 verified_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_users_status ON users(status);
CREATE TABLE IF NOT EXISTS settings (
 setting_key TEXT PRIMARY KEY,
 setting_value TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS report_types (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 name TEXT NOT NULL,
 sort_order INTEGER NOT NULL DEFAULT 0,
 active INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS priorities (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 name TEXT NOT NULL,
 weight INTEGER NOT NULL DEFAULT 0,
 color TEXT NOT NULL DEFAULT '#64748b',
 active INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS reports (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 tracking_token_hash TEXT NOT NULL,
 title TEXT NOT NULL,
 kind TEXT NOT NULL DEFAULT 'bug',
 description TEXT NOT NULL,
 steps TEXT,
 expected_result TEXT,
 actual_result TEXT,
 reporter_name TEXT NOT NULL,
 reporter_email TEXT,
 reporter_user_id INTEGER,
 occurred_at TEXT,
 created_at TEXT NOT NULL,
 updated_at TEXT NOT NULL,
 type_id INTEGER NOT NULL,
 priority_id INTEGER NOT NULL,
 status TEXT NOT NULL DEFAULT 'new',
 archived_at TEXT DEFAULT NULL,
 assigned_to INTEGER,
 internal_note TEXT,
 FOREIGN KEY (type_id) REFERENCES report_types(id),
 FOREIGN KEY (priority_id) REFERENCES priorities(id),
 FOREIGN KEY (reporter_user_id) REFERENCES users(id) ON DELETE SET NULL,
 FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_reports_status ON reports(status);
CREATE INDEX IF NOT EXISTS idx_reports_created ON reports(created_at);
CREATE INDEX IF NOT EXISTS idx_reports_priority ON reports(priority_id);
CREATE INDEX IF NOT EXISTS idx_reports_type ON reports(type_id);
CREATE INDEX IF NOT EXISTS idx_reports_reporter ON reports(reporter_user_id);
CREATE INDEX IF NOT EXISTS idx_reports_archive ON reports(kind,archived_at,created_at);
CREATE TABLE IF NOT EXISTS attachments (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 report_id INTEGER NOT NULL,
 original_name TEXT NOT NULL,
 stored_name TEXT NOT NULL,
 mime TEXT NOT NULL,
 size_bytes INTEGER NOT NULL,
 created_at TEXT NOT NULL,
 FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_attachments_report ON attachments(report_id);
CREATE TABLE IF NOT EXISTS comments (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 report_id INTEGER NOT NULL,
 author_id INTEGER NOT NULL,
 body TEXT NOT NULL,
 created_at TEXT NOT NULL,
 FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE,
 FOREIGN KEY (author_id) REFERENCES users(id)
);
CREATE INDEX IF NOT EXISTS idx_comments_report ON comments(report_id);
CREATE TABLE IF NOT EXISTS audit_log (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 report_id INTEGER NOT NULL,
 actor_id INTEGER,
 event TEXT NOT NULL,
 detail TEXT,
 created_at TEXT NOT NULL,
 FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE,
 FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_audit_report ON audit_log(report_id);
CREATE TABLE IF NOT EXISTS rate_limits (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 action_name TEXT NOT NULL,
 ip_hash TEXT NOT NULL,
 created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_rate_key ON rate_limits(action_name, ip_hash, created_at);

CREATE TABLE IF NOT EXISTS remember_tokens (
    selector CHAR(24) PRIMARY KEY,
    user_id INTEGER NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at VARCHAR(19) NOT NULL,
    created_at VARCHAR(19) NOT NULL
);

-- v1.5 Trello-style task board. Links to bugs or suggestions are optional.
CREATE TABLE IF NOT EXISTS tasks (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 title TEXT NOT NULL,
 description TEXT NOT NULL DEFAULT '',
 status TEXT NOT NULL DEFAULT 'backlog',
 priority TEXT NOT NULL DEFAULT 'normal',
 assigned_to INTEGER,
 created_by INTEGER,
 source_report_id INTEGER,
 due_at TEXT,
 position INTEGER NOT NULL DEFAULT 0,
 created_at TEXT NOT NULL,
 updated_at TEXT NOT NULL,
 FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
 FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
 FOREIGN KEY (source_report_id) REFERENCES reports(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_tasks_board ON tasks(status, position, id);
CREATE INDEX IF NOT EXISTS idx_tasks_assignee ON tasks(assigned_to);
