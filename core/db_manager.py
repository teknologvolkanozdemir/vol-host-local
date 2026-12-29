#!/usr/bin/env python3
import os
import sqlite3
import hashlib
import secrets

DB_DIR = "/var/lib/volhostlocal"
DB_PATH = os.path.join(DB_DIR, "volhostlocal.db")


def get_connection():
    os.makedirs(DB_DIR, exist_ok=True)
    conn = sqlite3.connect(DB_PATH)
    conn.row_factory = sqlite3.Row
    return conn


def init_db():
    conn = get_connection()
    cur = conn.cursor()
    cur.execute("""
        CREATE TABLE IF NOT EXISTS admin_auth (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    """)
    cur.execute("""
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            max_sites INTEGER NOT NULL DEFAULT 5,
            max_emails INTEGER NOT NULL DEFAULT 10,
            status INTEGER NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    """)
    cur.execute("""
        CREATE TABLE IF NOT EXISTS sites (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            domain TEXT UNIQUE NOT NULL,
            doc_root TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    """)
    cur.execute("""
        CREATE TABLE IF NOT EXISTS mailboxes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            site_id INTEGER NOT NULL,
            email_address TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
        )
    """)
    conn.commit()
    conn.close()


def hash_password(password):
    salt = secrets.token_hex(16)
    dk = hashlib.pbkdf2_hmac("sha256", password.encode("utf-8"), salt.encode("utf-8"), 120000)
    return f"pbkdf2_sha256${salt}${dk.hex()}"


def verify_password(password, stored_hash):
    try:
        _, salt, expected = stored_hash.split("$")
        dk = hashlib.pbkdf2_hmac("sha256", password.encode("utf-8"), salt.encode("utf-8"), 120000)
        return secrets.compare_digest(dk.hex(), expected)
    except Exception:
        return False


def has_admin():
    init_db()
    conn = get_connection()
    row = conn.execute("SELECT id FROM admin_auth WHERE id = 1").fetchone()
    conn.close()
    return row is not None


def set_admin_credentials(username, password):
    init_db()
    conn = get_connection()
    pw_hash = hash_password(password)
    conn.execute(
        """
        INSERT INTO admin_auth (id, username, password_hash)
        VALUES (1, ?, ?)
        ON CONFLICT(id) DO UPDATE SET
            username = excluded.username,
            password_hash = excluded.password_hash
        """,
        (username.strip(), pw_hash),
    )
    conn.commit()
    conn.close()


if __name__ == "__main__":
    import sys
    init_db()
    if len(sys.argv) == 3 and sys.argv[1] == "set-admin-stdin":
        pw = sys.stdin.read().rstrip("\r\n")
        if len(pw) < 4:
            sys.exit(1)
        set_admin_credentials(sys.argv[2], pw)
        print("Yönetici kimlik bilgileri güncellendi.")
    elif len(sys.argv) == 4 and sys.argv[1] == "set-admin":
        set_admin_credentials(sys.argv[2], sys.argv[3])
        print("Yönetici kimlik bilgileri güncellendi.")
