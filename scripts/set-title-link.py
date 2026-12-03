#!/usr/bin/env python3
"""
Manage the title_links table by hand - our own curated deep links to a
title on a streaming provider (Amazon, Netflix, Apple, Hulu, Disney, ...).

title_links is keyed by (tmdb_id, type, provider), not titles.id - titles is
TMDB-cached content subject to TMDB's 6-month cache cap and purge-on-
termination duty, so this data lives in its own table to survive a future
purge/re-import of the titles row it describes. provider is free text, not
an enum, so a new provider never needs a migration - just use its name
consistently (e.g. "Amazon", "Netflix", "Apple").

Requires: pip install pymysql

Connection settings come from environment variables - fill these in
yourself rather than hardcoding credentials in this file:
  STREEMTYME_DB_HOST      (required)
  STREEMTYME_DB_PORT      (default: 3306)
  STREEMTYME_DB_USER      (required)
  STREEMTYME_DB_PASSWORD  (required)
  STREEMTYME_DB_NAME      (default: streemtyme)

Usage:
  python set-title-link.py list [--provider <name>]
  python set-title-link.py set <title_id> <provider> <url>
  python set-title-link.py clear <title_id> <provider>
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


def find_title(cursor, title_id: int):
    cursor.execute("SELECT id, tmdb_id, type, name FROM titles WHERE id = %s", (title_id,))
    title = cursor.fetchone()
    if not title:
        sys.exit(f"No title with id {title_id}.")
    return title


def list_links(provider: str | None):
    conn = connect()
    try:
        with conn.cursor() as cursor:
            query = (
                "SELECT t.id, t.type, t.name, t.release_date, tl.provider, tl.url "
                "FROM titles t "
                "JOIN title_links tl ON tl.tmdb_id = t.tmdb_id AND tl.type = t.type"
            )
            params = ()
            if provider:
                query += " WHERE tl.provider = %s"
                params = (provider,)
            query += " ORDER BY t.name, tl.provider"
            cursor.execute(query, params)
            rows = cursor.fetchall()
    finally:
        conn.close()

    if not rows:
        print("No title_links found.")
        return

    for row in rows:
        year = row["release_date"].year if row["release_date"] else "????"
        print(f"{row['id']:>5}  {row['type']:<6} {row['name']} ({year})  [{row['provider']}]  {row['url']}")


def set_link(title_id: int, provider: str, url: str):
    conn = connect()
    try:
        with conn.cursor() as cursor:
            title = find_title(cursor, title_id)
            cursor.execute(
                """
                INSERT INTO title_links (tmdb_id, type, provider, url, created_at, updated_at)
                VALUES (%s, %s, %s, %s, NOW(), NOW())
                ON DUPLICATE KEY UPDATE url = VALUES(url), updated_at = NOW()
                """,
                (title["tmdb_id"], title["type"], provider, url),
            )
        conn.commit()
    finally:
        conn.close()

    print(f"Set {provider} link for \"{title['name']}\" (id {title_id}) to:\n  {url}")


def clear_link(title_id: int, provider: str):
    conn = connect()
    try:
        with conn.cursor() as cursor:
            title = find_title(cursor, title_id)
            cursor.execute(
                "DELETE FROM title_links WHERE tmdb_id = %s AND type = %s AND provider = %s",
                (title["tmdb_id"], title["type"], provider),
            )
            deleted = cursor.rowcount
        conn.commit()
    finally:
        conn.close()

    if deleted:
        print(f"Cleared {provider} link for \"{title['name']}\" (id {title_id}).")
    else:
        print(f"\"{title['name']}\" (id {title_id}) had no {provider} link set.")


def main():
    parser = argparse.ArgumentParser(description="Manage the title_links table by hand.")
    subparsers = parser.add_subparsers(dest="command", required=True)

    list_parser = subparsers.add_parser("list", help="List curated title links.")
    list_parser.add_argument("--provider", help="Only show links for this provider (e.g. Amazon, Netflix).")

    set_parser = subparsers.add_parser("set", help="Set a title's link for a provider.")
    set_parser.add_argument("title_id", type=int)
    set_parser.add_argument("provider")
    set_parser.add_argument("url")

    clear_parser = subparsers.add_parser("clear", help="Clear a title's link for a provider.")
    clear_parser.add_argument("title_id", type=int)
    clear_parser.add_argument("provider")

    args = parser.parse_args()

    if args.command == "list":
        list_links(args.provider)
    elif args.command == "set":
        set_link(args.title_id, args.provider, args.url)
    elif args.command == "clear":
        clear_link(args.title_id, args.provider)


if __name__ == "__main__":
    main()
