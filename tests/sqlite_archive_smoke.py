"""Small SQLite schema regression test. Run: python3 tests/sqlite_archive_smoke.py"""
from pathlib import Path
import sqlite3


SCHEMA = (Path(__file__).resolve().parent.parent / "app/schema_sqlite.sql").read_text()


def setup(schema: str) -> sqlite3.Connection:
    db = sqlite3.connect(":memory:")
    db.execute("PRAGMA foreign_keys=ON")
    db.executescript(schema)
    return db


def test_fresh_schema() -> None:
    db = setup(SCHEMA)
    db.execute("INSERT INTO users(username,display_name,email,password_hash,role,status,created_at) VALUES(?,?,?,?,?,?,?)",
               ("tester", "Тестировщик", "tester@example.com", "hash", "tester", "approved", "2026-11-26 10:00:00"))
    uid = db.execute("SELECT id FROM users").fetchone()[0]
    db.execute("INSERT INTO report_types(name) VALUES('Интерфейс')")
    db.execute("INSERT INTO priorities(name) VALUES('Средняя')")
    db.execute("INSERT INTO reports(tracking_token_hash,title,description,reporter_name,created_at,updated_at,type_id,priority_id,status) VALUES(?,?,?,?,?,?,?,?,?)",
               ("token", "Ошибка в меню", "Не открывается список", "Пользователь", "2026-11-26 10:00:00", "2026-11-26 10:00:00", 1, 1, "done"))
    rid = db.execute("SELECT id FROM reports").fetchone()[0]
    db.execute("INSERT INTO attachments(report_id,original_name,stored_name,mime,size_bytes,created_at) VALUES(?,?,?,?,?,?)",
               (rid, "screen.png", "a" * 48, "image/png", 100, "2026-11-26 10:00:00"))
    db.execute("INSERT INTO tasks(title,source_report_id,created_at,updated_at) VALUES(?,?,?,?)",
               ("Исправить меню", rid, "2026-11-26 10:00:00", "2026-11-26 10:00:00"))
    db.execute("UPDATE reports SET archived_at=? WHERE id=?", ("2026-11-26 11:00:00", rid))
    assert db.execute("SELECT COUNT(*) FROM reports WHERE archived_at IS NULL").fetchone()[0] == 0
    assert db.execute("SELECT COUNT(*) FROM reports WHERE archived_at IS NOT NULL").fetchone()[0] == 1
    db.execute("UPDATE reports SET archived_at=NULL WHERE id=?", (rid,))
    assert db.execute("SELECT COUNT(*) FROM reports WHERE archived_at IS NULL").fetchone()[0] == 1
    db.execute("UPDATE reports SET archived_at='2026-11-26 12:00:00' WHERE id=?", (rid,))
    db.execute("UPDATE tasks SET source_report_id=NULL WHERE source_report_id=?", (rid,))
    db.execute("DELETE FROM reports WHERE id=?", (rid,))
    assert db.execute("SELECT COUNT(*) FROM attachments").fetchone()[0] == 0
    assert db.execute("SELECT source_report_id FROM tasks").fetchone()[0] is None
    # A literal search for '%' must not match all users.
    pattern = "%" + "%".replace("%", "!%") + "%"
    assert db.execute("SELECT COUNT(*) FROM users WHERE display_name LIKE ? ESCAPE '!'", (pattern,)).fetchone()[0] == 0
    assert db.execute("SELECT COUNT(*) FROM users WHERE username LIKE ?", ("%test%",)).fetchone()[0] == 1
    db.close()


def test_legacy_schema() -> None:
    legacy = SCHEMA.replace(" archived_at TEXT DEFAULT NULL,\n", "").replace(
        "CREATE INDEX IF NOT EXISTS idx_reports_archive ON reports(kind,archived_at,created_at);\n", "")
    db = setup(legacy)
    columns = {row[1] for row in db.execute("PRAGMA table_info(reports)")}
    assert "archived_at" not in columns
    # Same additive DDL used by ensure_report_archive_v17 for an existing DB.
    db.execute("ALTER TABLE reports ADD COLUMN archived_at TEXT DEFAULT NULL")
    db.execute("CREATE INDEX IF NOT EXISTS idx_reports_archive ON reports(kind,archived_at,created_at)")
    db.execute("CREATE INDEX IF NOT EXISTS idx_reports_archive ON reports(kind,archived_at,created_at)")
    assert "archived_at" in {row[1] for row in db.execute("PRAGMA table_info(reports)")}
    db.close()


if __name__ == "__main__":
    test_fresh_schema()
    test_legacy_schema()
    print("PASS: fresh SQLite, legacy migration, archive/restore, delete, user search")
