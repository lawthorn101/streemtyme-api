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
   (The deploy is idempotent, so the delayed automatic run landing later is
   a harmless no-op.)
4. The server-side deploy already runs `php artisan migrate --force` for
   you (see the `streemtyme-ci-deploy` key's forced command in
   `claude-code-access`'s `~/.ssh/authorized_keys` - it's
   `git checkout main && git pull origin main && php artisan migrate --force`,
   not just a bare `git pull` like the GitHub Actions workflow file's own
   comment claims). Running `php artisan migrate` yourself afterward is a
   safe no-op check, not a required step - "Nothing to migrate" right after
   a deploy is the *expected*, correct result, not a sign anything's wrong
   (this was chased as an open mystery across a few sessions before the
   forced command was actually read instead of assumed).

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
- Production's `.env` is `APP_ENV=production` / `APP_DEBUG=false` (flipped
  2026-12-05, confirmed stable) - don't flip `APP_DEBUG` back to `true` on
  this box, it's live. After any manual `.env` edit on the server, run
  `php artisan config:clear && php artisan config:cache` - Laravel caches
  config on first read otherwise, so the edit silently won't take effect.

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

For a one-off add/edit/delete, the [admin dashboard](#admin-dashboard)'s
Title Links page is easier than any of this - it searches our own catalog
for the title (falling back to a live TMDB search + import if it isn't
cached yet), so there's no need to know its `title_id` ahead of time, or
to SSH in and run `tmdb:import` by hand first. The CLI below is still the
right tool for anything scripted or bulk (it's what the Apple TV batch
matcher below writes through).

Run on the server (needs DB access); credentials auto-read from `.env` the
same way as the Netflix sync above.

```
.venv-scripts/bin/python scripts/set-title-link.py list [--provider Amazon]
.venv-scripts/bin/python scripts/set-title-link.py set <title_id> <provider> <url>
.venv-scripts/bin/python scripts/set-title-link.py clear <title_id> <provider>
```

## Bulk-matching Apple TV (or any) scraped title batches

`scripts/match-apple-links.py` matches a batch of `{title, url}` pairs
(scraped from a tv.apple.com genre/room/browse page, saved as a new JSON
file under `scripts/data/`) against our own `titles` by normalized name,
and reports Matched / Ambiguous / Missing. Run on the server (same DB
access as the scripts above):

```
.venv-scripts/bin/python scripts/match-apple-links.py scripts/data/<batch>.json            # report only
.venv-scripts/bin/python scripts/match-apple-links.py scripts/data/<batch>.json --apply     # write the matches
```

Defaults to `--type movie`; pass `--type tv` for a TV-show batch. Always
run report-only first and sanity-check the Matched list (normalized-name
matching with no year check can produce a false positive, e.g. two
different movies that both reduce to the same name once "The" is
stripped) before re-running with `--apply`.

## Watchlist "filter by service"

`filter_providers` (table + `FilterProvider` model) is the ordered list of
streaming services offered as a watchlist filter button - a real table
from day one, not a hardcoded frontend list, since the [admin
dashboard](#admin-dashboard) now CRUDs this table directly (reorder,
rename, toggle, add, delete - day-to-day curation belongs there, not in
these CLI commands). Streaming-only by design (`flatrate`/`free`/`ads`
watch_provider types) - "available to buy" is a separate concern already
covered by the Amazon Associates search link, not this filter.

`GET /watchlist` always returns a `matched_providers` array per item
(which of `filter_providers`' names this title streams on, matching either
an exact `title_links` provider or a TMDB `watch_providers` family-prefix
match - "Apple TV" also catches "Apple TV Plus"/"Apple TV Amazon Channel"),
and accepts an optional `?provider=<name>` to filter server-side too -
though the frontend currently filters client-side off `matched_providers`
instead, same pattern as the existing status filter.

Each row also has a `domains` column (comma-separated in the admin UI, stored as a JSON array) — the list of hostnames `FilterProvider::matchUrl()` matches a user-submitted URL against to auto-detect its platform for the [Reports](#reports-problem-reports--show-requests) queue below. Edit it directly on the admin dashboard's Filter Providers page (saves on blur); there's no CLI for it since it's low-volume, one-off curation, same reasoning as the admin UI itself. A provider with no domains set just won't auto-detect — admin review always has the raw URL to fall back on.

To (re)populate `filter_providers` from whatever streaming services
actually show up in our own `watch_providers` data (titles only get
`watch_providers` synced on-demand when viewed, so this reflects whatever's
been browsed so far, not all of TMDB):

```
php artisan filter-providers:sync             # report only
php artisan filter-providers:sync --apply     # write the discovered list
```

This collapses TMDB/JustWatch's many near-duplicate provider_name variants
(ad tiers, channel bundles) down to one filter option per real service via
a shortest-name-first prefix heuristic, and is region-locked to US (same
`PROVIDER_REGION` as the frontend) - `watch_providers` stores every region
TMDB returns, not just this one. Re-run `--apply` periodically as more
titles get their `watch_providers` synced.

To hide a discovered service from the live filter buttons without
deleting its row (so a later `--apply` doesn't just re-add it) - or just
flip the switch on the admin dashboard's Filter Providers page instead,
same effect:

```
php artisan filter-providers:toggle "<name>" off   # hide it
php artisan filter-providers:toggle "<name>" on    # show it again
```

## Reports: problem reports + show requests

`title_reports` (table + `TitleReport` model) holds two kinds of
user-submitted feedback under one `type` discriminator, since both are
"something's off/missing, an admin should look at it" and go through the
same review queue:

- **`problem`** - "something's wrong with this listing" on an existing
  title's page. Requires `title_id`; `requested_title` is prohibited.
- **`request`** - "I like a show that's not in the database yet." Free
  text only for now (`requested_title`, no live TMDB autocomplete);
  `title_id` is prohibited.

Both are logged-in only (scoped to the submitting `profile_id`, same
pattern as Notes/Ratings/Statuses - there's no anonymous submission path),
and both carry an optional `url` + free-text `description`. If a `url` is
given, `FilterProvider::matchUrl()` (see [above](#watchlist-filter-by-service))
derives a `platform` from it server-side at submission time - the client
never sends or can spoof `platform` directly. A provider with no `domains`
configured just leaves `platform` null; the admin queue always has the
raw `url` to fall back on.

Entry points on the frontend: a "Report a problem" toggle-form on each
title's detail page (for `problem`), and a "Don't see it? Request it"
form on the search page when a search comes back empty (for `request`).

Review happens on the [admin dashboard](#admin-dashboard)'s Reports page -
filterable by type/status, each report shows its linked title (for
problems) or requested title text (for requests), the submitting
profile, the URL/platform if given, and a status dropdown
(`open`/`resolved`/`rejected`). **Resolving a show request doesn't
auto-create anything** - add the title via Title Links' own
catalog-search/TMDB-import flow first (same as adding any other link),
then come back and mark the request resolved here. There's no
auto-link-creation from a resolved request by design, since the request
is just free text with no guarantee it matches a specific TMDB entry.

## Admin dashboard

An in-app `/admin` section in streemtyme-web (lazy-loaded, its own JS chunk -
a non-admin visitor never fetches it) replaces hand-running
`set-title-link.py` and the `filter-providers:*` artisan commands above
for day-to-day, one-off curation. `match-apple-links.py` (bulk-matching a
whole scraped batch at once) and `filter-providers:sync` (discovering new
services from `watch_providers`) still only exist as CLI commands - the
admin UI manages individual rows, it doesn't do bulk discovery/import:

- **Filter Providers** - the same `filter_providers` table as above, but
  full CRUD: reorder, rename, toggle active/inactive, delete, or add a new
  one by hand, all from the UI instead of artisan commands.
- **Title Links** - full CRUD over `title_links`: search/filter the
  existing list, add a new link (search our own catalog for the title,
  pick it, enter provider + URL), edit, or delete. If the title isn't in
  our catalog yet, the same picker falls back to a live TMDB search with
  an "Import" button right there - no SSH/tinker/`tmdb:import` needed to
  get an untracked show or movie into `titles` before linking it.
  - **Bulk import** - paste many `Title | Provider | URL` lines at once
    (one per line, `#`-prefixed lines ignored) and it resolves each against
    the local catalog, falling back to a live TMDB search/import the same
    way the single-add picker does. Add `(Year)` after a title to pick the
    right one when more than one title shares a name (e.g. a reboot vs. the
    original). Anything that comes back with more than one plausible match
    is flagged for a manual pick instead of guessing.
- **Reports** - see the [dedicated section](#reports-problem-reports--show-requests)
  below.

There's no admin signup flow by design - `is_admin` isn't mass-assignable
(not in `User`'s fillable list), so the only way to grant it is directly on
the server:

```
php artisan tinker
>>> \App\Models\User::where('email', 'you@example.com')->update(['is_admin' => true]);
```

The grant takes effect on that user's *next login* (or Google sign-in) -
the `admin` Sanctum ability is baked into the token at mint time
(`Controller::tokenAbilities`), not checked against the database on every
request, so an already-logged-in session won't pick it up until they log
out and back in.

**Gotcha already hit once:** logging in isn't the only place a token gets
minted. `ProfileController::mintToken` issues a *second*, profile-scoped
token the first time any profile-scoped endpoint is hit (see
`Auth.ensureProfileToken` on the frontend) - and since that call
*replaces* the stored token client-side, it has to also go through
`tokenAbilities()` rather than a bare `['account', "profile:{id}"]`
literal, or an admin's session silently loses the `admin` ability the
moment they load the watchlist. Already fixed, but worth remembering if a
future token-minting path gets added: anywhere a token is created needs to
run through the shared helper, not reinvent its own ability list.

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
