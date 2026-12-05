#!/usr/bin/env python3
"""
Bulk-match a batch of Apple TV titles (scraped from a tv.apple.com genre/
room/browse page) against our own titles table, and optionally write the
matches straight into title_links.

This exists because Apple TV's web pages are harvested a genre at a time
(action, comedy, dramas, kids & family, ...) by pasting page source into
chat - each batch can be 20-100+ titles, almost all of which aren't in our
catalog at all. Matching and reporting by hand doesn't scale; this script
does the matching and leaves a clear "missing" list for whoever's deciding
what (if anything) to import next.

Matching is name-only (no year), same normalization as
ImportNetflixCatalog's PHP normalizeTitle(): lowercase, drop a leading
the/a/an, collapse everything else to spaces. That's deliberately loose -
a batch is scraped Apple naming, which won't always match our TMDB-derived
name byte for byte. Ambiguous matches (2+ titles normalize the same way)
are reported separately rather than guessed at.

Requires: pip install pymysql

Usage:
  python match-apple-links.py <batch.json> [--type movie|tv] [--provider NAME] [--apply]

batch.json is a list of {"title": "...", "url": "..."} objects. --type
defaults to "movie" (Apple's browse/genre pages are movie-only; pass
--type tv for a TV-show batch). --provider defaults to "Apple TV" - pass
the exact TMDB watch_providers provider_name for whichever service the
batch came from (e.g. "Paramount Plus"), not a shortened/display name
(filter_providers' collapsed name) - title.links is looked up by exact
provider_name in providerHref() on the frontend, so it has to match byte
for byte or the curated link silently never shows up. Without --apply
this only prints a report (matched / ambiguous / missing) - nothing is
written. With --apply, every unambiguous match gets a --provider link
upserted into title_links (same as set-title-link.py's "set" command,
just batched).
"""

import argparse
import json
import re
import sys
from collections import defaultdict

from _db import connect


def normalize_title(title: str) -> str:
    title = title.lower().strip()
    title = re.sub(r"^(the|a|an)\s+", "", title)
    title = re.sub(r"[^a-z0-9]+", " ", title)
    return re.sub(r"\s+", " ", title).strip()


def load_batch(path: str):
    with open(path, "r", encoding="utf-8") as f:
        entries = json.load(f)
    seen_urls = set()
    deduped = []
    for entry in entries:
        if entry["url"] in seen_urls:
            continue
        seen_urls.add(entry["url"])
        deduped.append(entry)
    return deduped


def load_catalog(cursor, title_type: str):
    cursor.execute(
        "SELECT id, tmdb_id, type, name, release_date FROM titles WHERE type = %s",
        (title_type,),
    )
    by_norm = defaultdict(list)
    for row in cursor.fetchall():
        by_norm[normalize_title(row["name"])].append(row)
    return by_norm


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("batch_file")
    parser.add_argument("--type", choices=["movie", "tv"], default="movie")
    parser.add_argument("--provider", default="Apple TV", help="Exact TMDB provider_name to write into title_links (default: Apple TV).")
    parser.add_argument("--apply", action="store_true", help="Write matches to title_links instead of just reporting.")
    args = parser.parse_args()

    batch = load_batch(args.batch_file)

    conn = connect()
    try:
        with conn.cursor() as cursor:
            catalog = load_catalog(cursor, args.type)

            matched, ambiguous, missing = [], [], []
            for entry in batch:
                candidates = catalog.get(normalize_title(entry["title"]), [])
                if len(candidates) == 1:
                    matched.append((entry, candidates[0]))
                elif len(candidates) > 1:
                    ambiguous.append((entry, candidates))
                else:
                    missing.append(entry)

            if args.apply:
                for entry, row in matched:
                    cursor.execute(
                        """
                        INSERT INTO title_links (tmdb_id, type, provider, url, created_at, updated_at)
                        VALUES (%s, %s, %s, %s, NOW(), NOW())
                        ON DUPLICATE KEY UPDATE url = VALUES(url), updated_at = NOW()
                        """,
                        (row["tmdb_id"], row["type"], args.provider, entry["url"]),
                    )
                conn.commit()
    finally:
        conn.close()

    verb = "Set" if args.apply else "Would set"
    print(f"=== Matched ({len(matched)}) - {verb} {args.provider} link ===")
    for entry, row in matched:
        year = row["release_date"].year if row["release_date"] else "????"
        print(f"  [{row['id']:>5}] {row['name']} ({year})  <-  {entry['title']}")

    if ambiguous:
        print(f"\n=== Ambiguous ({len(ambiguous)}) - needs a manual pick, nothing written ===")
        for entry, rows in ambiguous:
            print(f"  \"{entry['title']}\" matches:")
            for row in rows:
                year = row["release_date"].year if row["release_date"] else "????"
                print(f"    [{row['id']:>5}] {row['name']} ({year})")

    print(f"\n=== Missing ({len(missing)}) - not in our catalog ===")
    for entry in missing:
        print(f"  {entry['title']}")

    if not args.apply and matched:
        print(f"\nRe-run with --apply to write the {len(matched)} matched link(s).")


if __name__ == "__main__":
    main()
