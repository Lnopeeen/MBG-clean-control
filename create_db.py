#!/usr/bin/env python3
"""Initialize and seed the MBG Clean Control v2 SQLite database."""

from __future__ import annotations

import argparse
import sqlite3
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent
DB_PATH = BASE_DIR / "database" / "mbg_sanitasi.db"
SCHEMA_PATH = BASE_DIR / "database" / "schema.sql"


def create_database(reset: bool = False) -> None:
    DB_PATH.parent.mkdir(parents=True, exist_ok=True)

    if reset and DB_PATH.exists():
        DB_PATH.unlink()
        print(f"Removed existing database: {DB_PATH}")

    schema_sql = SCHEMA_PATH.read_text(encoding="utf-8")

    conn = sqlite3.connect(DB_PATH)
    try:
        conn.execute("PRAGMA foreign_keys = ON;")
        conn.executescript(schema_sql)
        conn.commit()

        rooms = conn.execute("SELECT COUNT(*) FROM rooms").fetchone()[0]
        indicators = conn.execute("SELECT COUNT(*) FROM indicators").fetchone()[0]
        distinct_ind = conn.execute("SELECT COUNT(DISTINCT code) FROM indicators").fetchone()[0]
        rules = conn.execute("SELECT COUNT(*) FROM rules").fetchone()[0]
        reports = conn.execute("SELECT COUNT(*) FROM reports").fetchone()[0]

        print(f"Database ready (v2): {DB_PATH}")
        print(f"  Rooms               : {rooms}")
        print(f"  Indicators (total)  : {indicators} ({distinct_ind} distinct)")
        print(f"  Rules               : {rules}")
        print(f"  Reports             : {reports}")
    finally:
        conn.close()


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description="Create & seed MBG Clean Control v2 SQLite DB.")
    parser.add_argument("--reset", action="store_true", help="Delete and recreate the database from scratch.")
    args = parser.parse_args()
    create_database(reset=args.reset)
