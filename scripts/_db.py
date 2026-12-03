"""
Shared DB connection helper for the one-off scripts in this folder.

Prefers real STREEMTYME_DB_* environment variables if they're set, but
falls back to reading them straight out of Laravel's own .env (one
directory up) so these scripts work out of the box wherever the Laravel
app itself is already configured, with no manual export step - this
matters once they're wired into an admin dashboard, where there's no
shell session to export anything in.
"""

import os
import sys

import pymysql

ENV_PATH = os.path.join(os.path.dirname(__file__), "..", ".env")

LARAVEL_TO_OURS = {
    "DB_HOST": "STREEMTYME_DB_HOST",
    "DB_PORT": "STREEMTYME_DB_PORT",
    "DB_DATABASE": "STREEMTYME_DB_NAME",
    "DB_USERNAME": "STREEMTYME_DB_USER",
    "DB_PASSWORD": "STREEMTYME_DB_PASSWORD",
}


def _load_laravel_env():
    if not os.path.isfile(ENV_PATH):
        return

    with open(ENV_PATH, "r", encoding="utf-8") as f:
        for line in f:
            line = line.strip()
            if not line or line.startswith("#") or "=" not in line:
                continue

            key, _, value = line.partition("=")
            key = key.strip()
            if key not in LARAVEL_TO_OURS:
                continue

            value = value.strip().strip('"').strip("'")
            os.environ.setdefault(LARAVEL_TO_OURS[key], value)


def connect():
    _load_laravel_env()

    host = os.environ.get("STREEMTYME_DB_HOST")
    user = os.environ.get("STREEMTYME_DB_USER")
    password = os.environ.get("STREEMTYME_DB_PASSWORD")

    if not host or not user or not password:
        sys.exit(
            "Missing DB connection settings - set STREEMTYME_DB_HOST, "
            "STREEMTYME_DB_USER, and STREEMTYME_DB_PASSWORD as environment "
            "variables, or run this from a checkout where ../.env has "
            "DB_HOST/DB_USERNAME/DB_PASSWORD set (Laravel's own .env)."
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
