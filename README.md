# StreemTyme

A personal show/movie tracker — watchlists, episode-level progress, ratings, and private notes — built as a full web + mobile app. Multiple profiles per account (Netflix-style), catalog and streaming-availability data sourced from [TMDB](https://www.themoviedb.org/).

This is a portfolio project: a from-scratch build demonstrating backend API design, schema design, and infrastructure/CI-CD setup end to end, not a toy or tutorial clone.

## Status

Active development, live in production (`APP_ENV=production`, `APP_DEBUG=false`). Backend schema, TMDB/OMDb integration, auth (password + Google sign-in), multi-profile tracking (watch status, episode progress, ratings, notes), watchlist filter-by-streaming-service, user-submitted problem reports and show requests, and an admin dashboard API (curated title deep-links, filter-provider management, report review) are built and tested. The Angular frontend ([`streemtyme-web`](https://github.com/lawthorn101/streemtyme-web)) is also live, covering all of the above end to end. Not yet built: the Capacitor-wrapped mobile app shell.

## Stack

| Layer | Choice | Why |
|---|---|---|
| Backend | Laravel (PHP) | Reuses the hosting environment's existing Apache/PHP-FPM/MySQL stack rather than standing up new infrastructure; mature ORM and migration tooling for a relational, relationship-heavy schema. |
| Frontend | Angular | Single codebase shared across web and mobile via Capacitor. |
| Mobile | Capacitor | Wraps the same Angular web app for iOS and Android — one codebase instead of a parallel React Native build. |
| Database | MySQL | Dedicated least-privilege app user, separate from any admin/root DB account. |
| Data source | TMDB API | Metadata *and* streaming-provider availability (TMDB's `/watch/providers` endpoint, itself JustWatch-sourced) from a single, free, personal-use API key — no scraping of individual streaming services, no second data vendor. |
| Auth | Email + password, and Google sign-in | Started as email/password only, structured so OAuth providers could be added without a schema rewrite - Google was added on exactly that path, linking by email if an existing password account signs in with Google for the first time. |

**Explicitly avoided:** Node.js on the backend (PHP/Laravel fit the existing server and the relational schema better), scraping streaming services directly (ToS risk, app-store risk), and a second metadata/availability vendor (TMDB's own endpoint already covers it).

## Architecture: separate repo, separate origin

This repo is the Laravel API only, served at `api.streemtyme.com`. The Angular frontend is a **separate repo**, [`streemtyme-web`](https://github.com/lawthorn101/streemtyme-web), deployed independently to its own subdomain, `www.streemtyme.com` - its own Apache vhost, its own Let's Encrypt cert, its own CI/CD pipeline. There's no separate marketing site in front of the product, so there's no third `app.*`-style subdomain - `www` *is* the product, matching how most products are shaped before (if ever) they grow a standalone marketing site that needs to be split off from the app itself.

This is the standard decoupled API+SPA pattern rather than a monorepo, for a few concrete reasons specific to this project:

- **Independent deploys.** A frontend-only fix shouldn't need to touch the API's pipeline, and vice versa - each gets its own release cadence.
- **The mobile app wraps only the frontend.** Capacitor packages the Angular codebase for iOS/Android; keeping it in its own self-contained repo (no Laravel code alongside it) is what makes that wrapping clean.
- **Real CORS, not same-origin convenience.** Because the SPA and the API are genuinely different origins, cross-origin requests from `www.streemtyme.com` to `api.streemtyme.com` go through actual browser CORS handling in production, not a same-origin proxy trick that wouldn't reflect how a production deployment like this actually works. There's still no `config/cors.php` published in this repo - Laravel's `HandleCors` middleware is active on every request regardless (it's framework-default, not opt-in), running on its unmodified defaults. Worth a closer look (explicit `allowed_origins` instead of the framework default) before this ever needs to serve a second, less-trusted frontend.

`api.streemtyme.com`'s vhost + SSL were set up 2026-12-02 - DocumentRoot is `/var/www/public_html/api.streemtyme.com/laravel/public`, matching this server's standard per-site layout. `www.streemtyme.com` serves the built Angular app's static output, deployed via its own CI/CD pipeline (see [`streemtyme-web`](https://github.com/lawthorn101/streemtyme-web)).

## Data model

Core tables: `profiles` (multi-profile accounts), `titles` (movies + shows, unified, cached from TMDB), `episodes`, `watch_providers` (per-region streaming availability), `profile_title_status` / `profile_episode_status` (per-profile watch progress and favorites), `ratings` (private per-profile scores, aggregated into a public per-title average), `notes` (private, profile-scoped, optionally attached to a title or a specific episode).

Admin-curated tables (see [Admin dashboard](#admin-dashboard) below): `filter_providers` (the ordered, admin-managed list of streaming services offered as a watchlist "filter by service" option — ships with a `use_provider` flag so a discovered service can be hidden without deleting it, and a `domains` JSON column used to auto-detect which provider a user-submitted URL belongs to) and `title_links` (manually-curated deep links into a title on a specific provider, e.g. Apple TV or Amazon — keyed by `tmdb_id`/`type`, not `titles.id`, so it survives a future purge/re-import of the `titles` row it describes).

`title_reports` holds two related, profile-scoped user submissions reviewed together in the admin dashboard: a **problem report** (something's wrong with an existing title's link — `title_id` set) and a **show request** (a title not yet in the catalog — `requested_title` free text instead, no `title_id`). Either kind can carry an optional `url`; `platform` is never trusted from the client, it's always derived server-side via `FilterProvider::matchUrl()` against `filter_providers.domains`. `status` (`open`/`resolved`/`rejected`) is admin-managed only — there's no user-facing status view.

Design note: deleting a user cascades through their profiles and all profile-owned data (statuses, ratings, notes) — but never touches `titles`/`episodes`, since that's shared catalog data, not user-owned.

## TMDB integration

All catalog data (titles, episodes, streaming availability) is cached from [TMDB](https://www.themoviedb.org/documentation/api) rather than hit live on every request.

- `app/Services/Tmdb/TmdbClient.php` — a thin HTTP wrapper over TMDB's v3 REST API (Bearer-authenticated with a read access token). No caching logic here; it's purely raw API access, kept separate so the sync logic below can be tested independently of the HTTP layer.
- `app/Services/Tmdb/TitleSyncService.php` — the caching logic:
  - **Titles** are fetched once and reused until stale (`services.tmdb.stale_after_days`, default 7 days), then re-fetched and upserted — not re-fetched on every page view.
  - **Episodes** are synced per season, upserted on `(title_id, season_number, episode_number)`.
  - **Watch providers** are fully replaced on every sync (delete, then re-insert) across *every* region TMDB returns, not just one hardcoded region — this table is pure cache data, so replace-in-place is simpler and safer than diffing a list that can gain or lose entries at any time.
  - **Search is never cached** — a user's search box hits TMDB live every time; only a title the user actually adds gets persisted, so the cache doesn't balloon with one-off lookups.
- `php artisan tmdb:import {tmdb_id} {type}` — manual test harness that pulls one real title (and, for TV, its first season + watch providers) end to end; useful for verifying the integration without going through the API layer.

Required `.env` variables:

```
TMDB_READ_ACCESS_TOKEN=   # TMDB's v4 read access token (Bearer auth)
```

Optional, with sensible defaults (`config/services.php`):

```
TMDB_BASE_URL=https://api.themoviedb.org/3
TMDB_IMAGE_BASE_URL=https://image.tmdb.org/t/p
TMDB_STALE_AFTER_DAYS=7
```

## API reference

All endpoints are under `/api`. A Postman collection covering every endpoint below, with example bodies and a pre-request-populated `{{token}}` variable, is at [`postman/StreemTyme.postman_collection.json`](postman/StreemTyme.postman_collection.json) — import it to test against a running instance without hand-building requests.

### Authentication model

Every token is a Sanctum personal access token, sent as `Authorization: Bearer {token}`. There are two kinds, distinguished by **ability**, not by a separate auth system:

- **Account token** (ability: `account`) — issued by register/login. Can manage the account itself: list/create/edit/delete profiles, mint a profile token, log out. Cannot touch profile-scoped data.
- **Profile token** (abilities: `account`, `profile:{id}`) — issued by `POST /profiles/{profile}/token`. A superset of the account token (still works on every account-level endpoint above), plus it can reach profile-scoped endpoints — currently just `GET /profiles/current`, and where future status/ratings/notes endpoints will live. Which profile is "active" is encoded entirely in the token's `profile:{id}` ability, not in any server-side session — see [`ResolveActiveProfile`](app/Http/Middleware/ResolveActiveProfile.php) for why.
- **Admin ability** (additive `admin`, stacked onto whichever token above a request uses) — granted only when `users.is_admin` is true at the moment a token is minted (register/login/Google login, and profile-token minting too — all three go through the same `Controller::tokenAbilities()` helper, so none of them can drift out of sync on this). There's no API that sets `is_admin`; it's a direct database update only (see [RUNBOOK.md](RUNBOOK.md#admin-dashboard)), and it isn't mass-assignable on the `User` model even if it were. Unlocks `/api/admin/*`.

### Endpoints

| Method | Path | Auth | Description |
|---|---|---|---|
| POST | `/register` | none | Create an account, returns an account token |
| POST | `/login` | none | Returns an account token |
| POST | `/logout` | account or profile token | Revokes the token used for this request |
| GET | `/user` | account or profile token | The authenticated user |
| GET | `/profiles` | account or profile token | List the authenticated user's profiles |
| POST | `/profiles` | account or profile token | Create a profile |
| GET | `/profiles/current` | profile token | The profile active on this token |
| GET | `/profiles/{profile}` | account or profile token | Show a profile (must be yours) |
| PATCH | `/profiles/{profile}` | account or profile token | Update a profile (must be yours) |
| DELETE | `/profiles/{profile}` | account or profile token | Delete a profile (must be yours) |
| POST | `/profiles/{profile}/token` | account or profile token | Mint a token scoped to this profile (must be yours) |
| GET | `/titles/search` | account or profile token | Live search against TMDB (never cached) |
| POST | `/titles` | account or profile token | Import/refresh a title from TMDB by `tmdb_id`+`type` |
| GET | `/titles/{title}` | account or profile token | Show a cached title |
| GET | `/titles/{title}/episodes` | account or profile token | Sync + list one season's episodes (`?season=`, TV only) |
| GET | `/titles/{title}/status` | profile token | The active profile's watch status for a title |
| PUT | `/titles/{title}/status` | profile token | Set (creating if needed) the active profile's watch status |
| DELETE | `/titles/{title}/status` | profile token | Stop tracking a title on the active profile |
| GET | `/episodes/{episode}/status` | profile token | Whether the active profile has watched this episode |
| PUT | `/episodes/{episode}/status` | profile token | Mark an episode watched |
| DELETE | `/episodes/{episode}/status` | profile token | Mark an episode unwatched |
| GET | `/titles/{title}/rating` | profile token | The active profile's rating for a title |
| PUT | `/titles/{title}/rating` | profile token | Set (creating if needed) the active profile's rating (1-10) |
| DELETE | `/titles/{title}/rating` | profile token | Remove the active profile's rating |
| GET | `/notes` | profile token | List the active profile's notes (`?title_id=`/`?episode_id=` filter) |
| POST | `/notes` | profile token | Create a note, optionally attached to a title and/or episode |
| GET | `/notes/{note}` | profile token | Show a note (must belong to the active profile) |
| PATCH | `/notes/{note}` | profile token | Edit a note's body (must belong to the active profile) |
| DELETE | `/notes/{note}` | profile token | Delete a note (must belong to the active profile) |
| POST | `/title-reports` | profile token | Submit a problem report (`type: problem`, `title_id`) or a show request (`type: request`, `requested_title`); `platform` is derived server-side from an optional `url` |
| GET | `/filter-providers` | account or profile token | The active (`use_provider = true`) filter-provider list, ordered |
| GET | `/admin/filter-providers` | admin ability | Every filter-provider row, active and inactive alike |
| POST | `/admin/filter-providers` | admin ability | Create a filter-provider row |
| PATCH | `/admin/filter-providers/{filterProvider}` | admin ability | Update name/domains/order/active flag |
| DELETE | `/admin/filter-providers/{filterProvider}` | admin ability | Delete a filter-provider row |
| GET | `/admin/title-links` | admin ability | List title_links, joined to `titles` for display (`?q=` filters by title name or provider) |
| GET | `/admin/title-links/search-titles` | admin ability | Search our own catalog by name (`?q=`) — the "add a link" picker's title lookup |
| POST | `/admin/title-links` | admin ability | Create (or update, if the `tmdb_id`+`type`+`provider` triple already exists) a deep link |
| PATCH | `/admin/title-links/{titleLink}` | admin ability | Update a link's provider name and/or URL |
| DELETE | `/admin/title-links/{titleLink}` | admin ability | Delete a link |
| GET | `/admin/title-reports` | admin ability | List problem reports and show requests (`?type=`/`?status=` filter) |
| PATCH | `/admin/title-reports/{titleReport}` | admin ability | Update a report's status (`open`/`resolved`/`rejected`) |

### Tracking endpoints: design notes

Catalog browsing (`search`, `store`/import, `show`, `episodes`) only needs an **account token** - a title and its episodes are shared data, not owned by any one profile, so there's no reason to require an active profile just to look something up or import it. Everything else in this group is profile-scoped and requires a **profile token**, same as `/profiles/current`.

A few deliberate shape choices worth calling out:

- **Title status and rating are singleton resources set via `PUT`, not `POST`+`PATCH`.** There's exactly one status and one rating per profile per title, so "create if missing, otherwise update" is naturally one idempotent `PUT`, not two different request shapes depending on whether the row already exists yet. The response status (`200` vs `201`) tells you which happened, but the client doesn't need to know or care in advance.
- **`GET /titles/{title}/status` 404s if the title isn't tracked yet; `GET /episodes/{episode}/status` never does.** These look similar but aren't: a title's watch status is one of four real states (`plan_to_watch`/`watching`/`completed`/`dropped`), and "not tracked at all" is genuinely a fifth, different thing - worth a 404, not a fake default. An episode only ever has two states, watched or not, and "not watched yet" *is* the default - so that endpoint always returns `200` with `{"watched": false}` rather than making the client treat a 404 as a boolean.
- **`titles.avg_rating`/`rating_count` are a denormalized cache, not the source of truth.** They're recomputed from the `ratings` table after every rating write or delete (see `Title::recomputeRatingAggregate()`), so a title list view can sort/filter by rating without aggregating `ratings` on every request. If this table is ever rebuilt from scratch, re-running that aggregation for every title would reconstruct these two columns from nothing else.
- **Notes are the one tracking resource addressed by its own id** (`/notes/{note}`) rather than nested under a title/episode, since a note can exist on its own, attached to a title, or attached to a specific episode. That's also why it's the one tracking controller with an explicit ownership check, mirroring `ProfileController::authorizeOwnership()` - every other tracking endpoint scopes its query by the active profile's id directly, so there's no id to check ownership of in the first place.

### Example flow

```
POST /api/register
{ "name": "Ada Lovelace", "email": "ada@example.com", "password": "password123" }

→ 201
{ "user": { "id": 1, "name": "Ada Lovelace", "email": "ada@example.com" },
  "token": "1|abc123..." }
```

```
POST /api/profiles
Authorization: Bearer 1|abc123...
{ "name": "Ada" }

→ 201
{ "id": 1, "user_id": 1, "name": "Ada", "avatar_color": null }
```

```
POST /api/profiles/1/token
Authorization: Bearer 1|abc123...

→ 200
{ "token": "2|def456...",
  "profile": { "id": 1, "user_id": 1, "name": "Ada", "avatar_color": null } }
```

```
GET /api/profiles/current
Authorization: Bearer 2|def456...

→ 200
{ "id": 1, "user_id": 1, "name": "Ada", "avatar_color": null }
```

Continuing with that same profile token, importing a title and tracking it:

```
POST /api/titles
Authorization: Bearer 2|def456...
{ "tmdb_id": 27205, "type": "movie" }

→ 201 (200 if already cached)
{ "id": 1, "tmdb_id": 27205, "type": "movie", "name": "Inception", ..., "avg_rating": null, "rating_count": 0 }
```

```
PUT /api/titles/1/status
Authorization: Bearer 2|def456...
{ "status": "watching" }

→ 201 (200 if already tracked)
{ "id": 1, "profile_id": 1, "title_id": 1, "status": "watching", "is_favorite": false }
```

```
PUT /api/titles/1/rating
Authorization: Bearer 2|def456...
{ "rating": 9 }

→ 201 (200 if already rated)
{ "id": 1, "profile_id": 1, "title_id": 1, "rating": 9 }
```

```
GET /api/titles/1
Authorization: Bearer 2|def456...

→ 200
{ "id": 1, ..., "avg_rating": "9.00", "rating_count": 1 }
```

A validation failure (e.g. duplicate email on register, missing required field) returns `422` with Laravel's standard `{"message": ..., "errors": {"field": ["..."]}}` shape. Accessing another user's profile, or any profile-scoped route with an account-only token, returns `403`. No token at all, or an invalid/revoked one, returns `401`.

## Admin dashboard

An in-app `/admin` section in [`streemtyme-web`](https://github.com/lawthorn101/streemtyme-web) (lazy-loaded — its own JS chunk, never fetched by a non-admin visitor) gives the admin user a UI over the two admin-curated tables above. There's no role system beyond the single `is_admin` boolean — this is a personal project with one admin, not a multi-tenant product:

- **Filter Providers** — reorder, rename, toggle active/inactive, edit the comma-separated `domains` list used for report platform-detection, add, or delete `filter_providers` rows.
- **Title Links** — search/filter, add (search our own catalog for the title, pick it, enter provider + URL), edit, or delete `title_links` rows.
- **Reports** — review user-submitted problem reports and show requests (`title_reports`), filterable by type/status, with the detected platform and submitted URL surfaced for each row. Resolving a show request doesn't auto-create anything — add the title via Title Links' own catalog/TMDB-import flow first, then mark the request resolved here.

It deliberately lives inside the existing Angular app rather than a separate subdomain/vhost: the real security boundary is the API's `admin` Sanctum ability, not which origin served the HTML/JS, so a second subdomain would only add DNS/vhost/SSL/build-splitting overhead for a single-admin internal tool without adding real isolation. See [RUNBOOK.md](RUNBOOK.md#admin-dashboard) for how to grant `is_admin` to an account.

## Testing

**Approach: test-alongside, not strict TDD.** A new Feature test is written for each endpoint as it's built — covering the happy path plus the real failure/security cases (wrong credentials, a user touching another user's data) — rather than writing a failing test first and coding to make it pass. The API's shape is still actively evolving (e.g. the profile-token design changed mid-build), and strict red-green-refactor fights that kind of iteration; test-alongside gets the same payoff — regression safety, documented expected behavior — without rewriting tests every time the design shifts. Once an area of the API stabilizes, stricter TDD is a reasonable approach for extending it further.

Tests live in `tests/Feature/` (hit real routes via `postJson()`/`getJson()`, assert status codes and response shape) and `tests/Unit/`, using Laravel's stock PHPUnit setup — no extra tooling required. Run them with:

```
php artisan test
```

**Tests run against a real MySQL database, not SQLite** — deliberately, not just whatever Laravel's skeleton happened to ship with. Laravel's default `phpunit.xml` points tests at an in-memory SQLite database, which is fast and needs no setup, but our schema uses MySQL-specific `enum` columns (`titles.type`, `profile_title_status.status`, `watch_providers.provider_type`). SQLite has no native enum type — Laravel fakes it with a `CHECK` constraint — so a test can pass against SQLite's approximation and still fail against the real database's actual behavior, or the reverse. For a schema with engine-specific features, that's a real correctness gap, not just a style preference, so `phpunit.xml` is configured to use `DB_CONNECTION=mysql` against a dedicated `streemtyme_test` database instead (same `DB_USERNAME`/`DB_PASSWORD` as the real app, pulled from `.env` — only the database name differs). This database needs to exist and be granted to the app's DB user before running tests; it's wiped and re-migrated by Laravel's `RefreshDatabase` trait on every run, so it should never be used for anything but tests.

Current coverage: registration/login/logout (including wrong-password and duplicate-email rejection, and token invalidation on logout); the full profile-token authorization boundary — a user can't view, edit, or mint a token for another user's profile, an account-only token can't reach profile-scoped routes, and a token minted for one profile never resolves as a different profile even when both belong to the same user; and the tracking endpoints — title status/rating as singleton upserts (create vs. update both verified), the 404-vs-default-boolean distinction between title status and episode status, the rating aggregate recomputing correctly across multiple profiles and back to null when the last rating is removed, note ownership enforcement, and TMDB's live search/import/episode-sync calls mocked via `Http::fake()` so the suite never makes a real external request.

## Infrastructure & CI/CD

Day-to-day operational procedures (deploying, server access, the Netflix
catalog re-sync, force-resyncing TMDB/OMDb data) live in
[RUNBOOK.md](RUNBOOK.md), not here.

Hosted on a shared Linux box (Apache + PHP-FPM + MySQL). Secrets (DB credentials, TMDB API keys) are kept out of version control entirely — provided to the app via environment configuration, never committed.

Deployment: GitHub Actions, triggered on push to `main`, connects over SSH with a dedicated deploy key whose `authorized_keys` entry forces one fixed command regardless of what the workflow sends — `git checkout main && git pull origin main && php artisan migrate --force` — so the key can't run anything else even if the workflow or the secret were ever compromised. No self-hosted runner, no webhook listener exposed on the server. (This auto-migrate step went undocumented here for a while and was mistaken for a bug more than once — see [RUNBOOK.md](RUNBOOK.md#deploying-push-to-main) — until the actual `authorized_keys` entry was read instead of assumed.)

**The automatic push-trigger is reliable but slow.** GitHub's push-event delivery for this workflow has consistently landed 1–2.5 minutes after the actual `git push`, not immediately — observed across several deploys, every one of which did eventually fire correctly. This is GitHub-side event-delivery latency, not a misconfiguration: Actions is enabled with no throttling on this repo, and the workflow/key/host setup is otherwise unchanged. Since a `git pull` deploy is idempotent (harmless to run twice), the practice going forward is to not wait and see — immediately after pushing to `main`, trigger the deploy manually instead:

```
gh workflow run "Deploy — streemtyme.com" --repo lawthorn101/streemtyme-api
```

The delayed automatic run still shows up a couple of minutes later and is just a harmless no-op by then (nothing new left to pull).

## License

No license file is included. All rights reserved — this code is shared for portfolio/review purposes, not for reuse, and the repository does not accept external contributions.
