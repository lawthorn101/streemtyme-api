#!/usr/bin/env python3
"""
Sync real Netflix deep links into title_links from whats-on-netflix.com's
public library API.

whats-on-netflix.com publishes its full "Complete List of Movies/TV Series
on Netflix" catalog through a public, unauthenticated JSON endpoint (the
same one its own library pages call to lazy-load results) - robots.txt
doesn't disallow /library/, and no login is required. It shares no id with
TMDB, so titles are matched to our own titles table by normalized name +
release year + type. Any title with zero or more than one match is left
alone and reported rather than guessed at - a wrong link is worse than no
link, and falling back to the generic TMDB watch page (see watchLink() on
the frontend) is always the safe default.

This script needs to run where the database is reachable (production's
MySQL only accepts localhost connections, by design), but the production
server's IP gets Cloudflare-bot-challenged by whats-on-netflix.com (no
normal IP does). So: pass --catalog-file with a file produced by
fetch-netflix-catalog.py (run that part from a normal machine) instead of
fetching live. Live fetching (no --catalog-file) still works fine from a
normal machine/network.

Requires: pip install requests pymysql

Connection settings come from environment variables, same as
set-title-link.py:
  STREEMTYME_DB_HOST      (required)
  STREEMTYME_DB_PORT      (default: 3306)
  STREEMTYME_DB_USER      (required)
  STREEMTYME_DB_PASSWORD  (required)
  STREEMTYME_DB_NAME      (default: streemtyme)

Usage:
  python sync-netflix-catalog.py [--dry-run] [--catalog-file netflix_catalog.json]
"""

import argparse
import json
import os
import re
import sys
import time

import pymysql
import requests

API_URL = "https://www.whats-on-netflix.com/wp-json/won-library/v1/titles"
USER_AGENT = "streemtyme.com-personal-project (https://github.com/lawthorn101/streemtyme-api)"
PAGE_SIZE = 60
REQUEST_DELAY_SECONDS = 0.3

WON_TYPE_TO_OUR_TYPE = {"Movie": "movie", "TV": "tv"}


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


def normalize_title(title):
    title = title.lower().strip()
    title = re.sub(r"^(the|a|an)\s+", "", title)
    title = re.sub(r"[^a-z0-9]+", " ", title)
    return re.sub(r"\s+", " ", title).strip()


def fetch_catalog(won_type):
    items = []
    page = 1
    while True:
        response = requests.get(
            API_URL,
            params={"page": page, "per_page": PAGE_SIZE, "type": won_type, "_ver": 1},
            headers={"User-Agent": USER_AGENT},
            timeout=15,
        )
        response.raise_for_status()
        data = response.json()
        items.extend(data["items"])

        print(f"  fetched page {data['page']}/{data['pages']} ({len(items)}/{data['total']} titles)")

        if data["page"] >= data["pages"]:
            break
        page += 1
        time.sleep(REQUEST_DELAY_SECONDS)

    return items


def load_catalog_from_file(path):
    with open(path, "r", encoding="utf-8") as f:
        return json.load(f)


def load_our_titles(cursor):
    cursor.execute("SELECT id, tmdb_id, type, name, release_date FROM titles")
    index = {}
    for row in cursor.fetchall():
        if not row["release_date"]:
            continue
        key = (normalize_title(row["name"]), row["release_date"].year, row["type"])
        index.setdefault(key, []).append(row)
    return index


def sync(dry_run, catalog_file):
    conn = connect()
    try:
        with conn.cursor() as cursor:
            our_titles = load_our_titles(cursor)
            print(f"Loaded {sum(len(v) for v in our_titles.values())} of our own titles to match against.\n")

            catalog = load_catalog_from_file(catalog_file) if catalog_file else None

            matched = []
            ambiguous = []

            for won_type, our_type in WON_TYPE_TO_OUR_TYPE.items():
                if catalog is not None:
                    items = catalog.get(won_type, [])
                    print(f"Using cached Netflix catalog: {won_type} ({len(items)} titles)")
                else:
                    print(f"Fetching Netflix catalog: {won_type}")
                    items = fetch_catalog(won_type)

                for item in items:
                    # Ongoing/renewed shows get a range like "2023-" or
                    # "2020-2021" here, not a plain year - take the leading
                    # 4 digits (the show's start year, matching our own
                    # release_date/first-air-date year) rather than requiring
                    # the whole field to be a single year.
                    year_match = re.match(r"(\d{4})", str(item.get("year") or ""))
                    if not year_match:
                        continue

                    key = (normalize_title(item["title"]), int(year_match.group(1)), our_type)
                    candidates = our_titles.get(key, [])

                    if len(candidates) == 1:
                        matched.append((candidates[0]["tmdb_id"], our_type, item["netflixlink"], item["title"]))
                    elif len(candidates) > 1:
                        ambiguous.append(item["title"])
                print()

            print(f"Matched {len(matched)} title(s) in our own titles table.")
            if ambiguous:
                print(f"Skipped {len(ambiguous)} ambiguous match(es) (more than one of our titles share that name/year/type):")
                for title in ambiguous:
                    print(f"  - {title}")

            if dry_run:
                print("\n--dry-run: not writing to the database.")
                return

            for tmdb_id, our_type, url, name in matched:
                cursor.execute(
                    """
                    INSERT INTO title_links (tmdb_id, type, provider, url, created_at, updated_at)
                    VALUES (%s, %s, 'Netflix', %s, NOW(), NOW())
                    ON DUPLICATE KEY UPDATE url = VALUES(url), updated_at = NOW()
                    """,
                    (tmdb_id, our_type, url),
                )
        conn.commit()
        print(f"\nWrote {len(matched)} Netflix link(s) to title_links.")
    finally:
        conn.close()


def main():
    parser = argparse.ArgumentParser(description="Sync Netflix deep links into title_links.")
    parser.add_argument("--dry-run", action="store_true", help="Match and report, but don't write to the database.")
    parser.add_argument(
        "--catalog-file",
        help="Read the Netflix catalog from this JSON file (from fetch-netflix-catalog.py) instead of fetching it live.",
    )
    args = parser.parse_args()
    sync(args.dry_run, args.catalog_file)


if __name__ == "__main__":
    main()
