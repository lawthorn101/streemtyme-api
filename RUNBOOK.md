# Operations Runbook

Day-to-day procedures for running and maintaining streemtyme.com. For
architecture, data model, and API reference, see [README.md](README.md).

## Deploying (push to main)

1. Merge your feature branch into `dev`, then `dev` into `main`, both with
   `--no-ff`.
2. Push:
   ```
   ./scripts/push-main.sh            # both streemtyme-api and streemtyme-web
   ./scripts/push-main.sh --api      # streemtyme-api only
   ./scripts/push-main.sh --web      # streemtyme-web only
   locally: /c/repos/sites/streemtyme.com/scripts/./push-main.sh --api
   ```
3. GitHub Actions' push-trigger for this repo has observed delays of
   1-2.5 minutes. Don't wait on it - trigger the deploy manually right
   after pushing:
   ```
   gh workflow run "Deploy — streemtyme.com" --repo lawthorn101/streemtyme-api
   ```
   (`git pull` deploys are idempotent, so the delayed automatic run landing
   later is a harmless no-op.)

## Server access

- SSH as your own personal user - root login is disabled by design:
  ```
  ssh youruser@yourserver
  sudo -i
  ```
- Laravel project root: `/var/www/public_html/api.streemtyme.com/laravel`
- If `git pull` on the server complains about "detected dubious ownership"
  (running as root against a www-data-owned checkout), fix once with:
  ```
  git config --global --add safe.directory /var/www/public_html/api.streemtyme.com/laravel
  ```

## Netflix catalog re-sync

Matches real Netflix deep links into `title_links` by title/year/type. This
is a two-machine process, by necessity:

- whats-on-netflix.com Cloudflare-challenges the production server's
  datacenter IP (confirmed: identical request gets real JSON from a normal
  IP, an HTML "One moment, please..." interstitial from the server). The
  catalog fetch has to run somewhere else.
- Production's MySQL only accepts localhost connections, by design. The
  DB write has to run on the server.

So: fetch locally, sync on the server.

1. **Locally** - fetch the catalog (network access to whats-on-netflix.com,
   no DB needed):
   ```
   cd C:\repos\sites\streemtyme.com\streemtyme-api
   .\.venv-scripts\Scripts\python.exe scripts\fetch-netflix-catalog.py --output netflix_catalog.json
   ```
2. **Upload** the resulting JSON to the server:
   ```
   scp netflix_catalog.json youruser@yourserver:/var/www/public_html/api.streemtyme.com/laravel/
   ```
3. **On the server** - match + write to the DB (DB access, no network to
   whats-on-netflix.com needed):
   ```
   cd /var/www/public_html/api.streemtyme.com/laravel
   .venv-scripts/bin/python scripts/sync-netflix-catalog.py --catalog-file netflix_catalog.json
   ```
   Add `--dry-run` to preview matches without writing anything.

   DB credentials are read automatically from the server's own `.env` (see
   `scripts/_db.py`) - no manual `export` needed.

## Curating a manual title link (any provider)

Run on the server (needs DB access); credentials auto-read from `.env` the
same way as the Netflix sync above.

```
.venv-scripts/bin/python scripts/set-title-link.py list [--provider Amazon]
.venv-scripts/bin/python scripts/set-title-link.py set <title_id> <provider> <url>
.venv-scripts/bin/python scripts/set-title-link.py clear <title_id> <provider>
```

## Force a fresh resync of TMDB/OMDb data

Titles normally only refresh when stale (`TMDB_STALE_AFTER_DAYS` /
`OMDB_STALE_AFTER_DAYS` in `.env`, default 7 days each). To force one now,
on the server from the Laravel project root:

```
php artisan tmdb:import <tmdb_id> <movie|tv> --force   # one title
php artisan titles:resync-all                           # every cached title
```

## Known limitation: Rotten Tomatoes ratings

OMDb's Rotten Tomatoes data partnership is permanently dead - `tomato*`
fields and the `"Rotten Tomatoes"` ratings-array entry never come back,
even with the legacy `tomatoes=true` param. This is a confirmed OMDb-side
limitation, not a bug in our integration - nothing to fix here. IMDb
rating and Metascore still work fine through the same OMDb call.
