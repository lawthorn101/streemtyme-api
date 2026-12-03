#!/usr/bin/env python3
"""
Manage the titles.amazon_url column by hand.

Streemtyme's "Find on Amazon" button falls back to a generic search link
when a title has no amazon_url set. This script lets you list what's in
the database and set/clear a specific title's link once you've found the
real product page yourself (PA-API access needs sales history first - see
the project notes for why this is a manual step for now).

Requires: pip install pymysql

Connection settings come from environment variables - fill these in
yourself rather than hardcoding credentials in this file:
  STREEMTYME_DB_HOST      (required)
  STREEMTYME_DB_PORT      (default: 3306)
  STREEMTYME_DB_USER      (required)
  STREEMTYME_DB_PASSWORD  (required)
  STREEMTYME_DB_NAME      (default: streemtyme)

Usage:
  python set-amazon-url.py list [--missing-only]
  python set-amazon-url.py set <title_id> <amazon_url>
  python set-amazon-url.py clear <title_id>
"""

import argparse
import os
import sys

import pymysql


def connect():
    host = os.environ.get("STREEMTYME_DB_HOST")
    user = os.environ.get("STREEMTYME_DB_USER")
    password = os.environ.get("STREEMTYME_DB_PASSWORD")

    if not host or not user or not password:
        sys.exit(
            "Missing DB connection settings - set STREEMTYME_DB_HOST, "
            "STREEMTYME_DB_USER, and STREEMTYME_DB_PASSWORD as environment "
            "variables first."
        )

    return pymysql.connect(
        host=host,
        port=int(os.environ.get("STREEMTYME_DB_PORT", 3306)),
        user=user,
        password=password,
        database=os.environ.get("STREEMTYME_DB_NAME", "streemtyme"),
        charset="utf8mb4",
        cursorclass=pymysql.cursors.DictCursor,
    )


def list_titles(missing_only: bool):
    conn = connect()
    try:
        with conn.cursor() as cursor:
            query = "SELECT id, type, name, release_date, amazon_url FROM titles"
            if missing_only:
                query += " WHERE amazon_url IS NULL"
            query += " ORDER BY name"
            cursor.execute(query)
            rows = cursor.fetchall()
    finally:
        conn.close()

    if not rows:
        print("No titles found.")
        return

    for row in rows:
        year = row["release_date"].year if row["release_date"] else "????"
        flag = "" if row["amazon_url"] else "  [no amazon_url]"
        print(f"{row['id']:>5}  {row['type']:<6} {row['name']} ({year}){flag}")


def set_url(title_id: int, url: str):
    conn = connect()
    try:
        with conn.cursor() as cursor:
            cursor.execute("SELECT id, name FROM titles WHERE id = %s", (title_id,))
            title = cursor.fetchone()
            if not title:
                sys.exit(f"No title with id {title_id}.")

            cursor.execute("UPDATE titles SET amazon_url = %s WHERE id = %s", (url, title_id))
        conn.commit()
    finally:
        conn.close()

    print(f"Set amazon_url for \"{title['name']}\" (id {title_id}) to:\n  {url}")


def clear_url(title_id: int):
    conn = connect()
    try:
        with conn.cursor() as cursor:
            cursor.execute("SELECT id, name FROM titles WHERE id = %s", (title_id,))
            title = cursor.fetchone()
            if not title:
                sys.exit(f"No title with id {title_id}.")

            cursor.execute("UPDATE titles SET amazon_url = NULL WHERE id = %s", (title_id,))
        conn.commit()
    finally:
        conn.close()

    print(f"Cleared amazon_url for \"{title['name']}\" (id {title_id}) - back to the generic search link.")


def main():
    parser = argparse.ArgumentParser(description="Manage titles.amazon_url by hand.")
    subparsers = parser.add_subparsers(dest="command", required=True)

    list_parser = subparsers.add_parser("list", help="List titles and their current amazon_url.")
    list_parser.add_argument("--missing-only", action="store_true", help="Only show titles with no amazon_url set.")

    set_parser = subparsers.add_parser("set", help="Set a title's amazon_url.")
    set_parser.add_argument("title_id", type=int)
    set_parser.add_argument("amazon_url")

    clear_parser = subparsers.add_parser("clear", help="Clear a title's amazon_url back to null.")
    clear_parser.add_argument("title_id", type=int)

    args = parser.parse_args()

    if args.command == "list":
        list_titles(args.missing_only)
    elif args.command == "set":
        set_url(args.title_id, args.amazon_url)
    elif args.command == "clear":
        clear_url(args.title_id)


if __name__ == "__main__":
    main()
