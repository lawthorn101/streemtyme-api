#!/usr/bin/env python3
"""
Fetch the full Netflix catalog from whats-on-netflix.com's public library
API and save it to a JSON file, for use by sync-netflix-catalog.py's
--catalog-file option.

This exists as a separate step because the production server's IP gets
Cloudflare-bot-challenged (JS "One moment, please..." interstitial, no JSON
returned) when it calls this API directly, while a normal residential IP
does not. Run this script from a normal machine, then copy the resulting
file to the server for sync-netflix-catalog.py to read and match/write
against the database there (MySQL on that server only accepts localhost
connections, by design, so the match+write step has to run on the server).

Requires: pip install requests

Usage:
  python fetch-netflix-catalog.py [--output netflix_catalog.json]
"""

import argparse
import json
import time

import requests

API_URL = "https://www.whats-on-netflix.com/wp-json/won-library/v1/titles"
USER_AGENT = "streemtyme.com-personal-project (https://github.com/lawthorn101/streemtyme-api)"
PAGE_SIZE = 60
REQUEST_DELAY_SECONDS = 0.3

WON_TYPES = ["Movie", "TV"]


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


def main():
    parser = argparse.ArgumentParser(description="Fetch the Netflix catalog to a JSON file.")
    parser.add_argument("--output", default="netflix_catalog.json", help="Output JSON file path.")
    args = parser.parse_args()

    catalog = {}
    for won_type in WON_TYPES:
        print(f"Fetching Netflix catalog: {won_type}")
        catalog[won_type] = fetch_catalog(won_type)
        print()

    with open(args.output, "w", encoding="utf-8") as f:
        json.dump(catalog, f)

    total = sum(len(v) for v in catalog.values())
    print(f"Wrote {total} titles to {args.output}")


if __name__ == "__main__":
    main()
