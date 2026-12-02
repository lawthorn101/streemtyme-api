# StreemTyme

A personal show/movie tracker — watchlists, episode-level progress, ratings, and private notes — built as a full web + mobile app. Multiple profiles per account (Netflix-style), catalog and streaming-availability data sourced from [TMDB](https://www.themoviedb.org/).

This is a portfolio project: a from-scratch build demonstrating backend API design, schema design, and infrastructure/CI-CD setup end to end, not a toy or tutorial clone.

## Status

Early development. Backend schema, TMDB integration, and auth/profile API endpoints are in place and tested; core tracking endpoints (status, ratings, notes), the Angular frontend, and the mobile app shell are not yet built.

## Stack

| Layer | Choice | Why |
|---|---|---|
| Backend | Laravel (PHP) | Reuses the hosting environment's existing Apache/PHP-FPM/MySQL stack rather than standing up new infrastructure; mature ORM and migration tooling for a relational, relationship-heavy schema. |
| Frontend | Angular | Single codebase shared across web and mobile via Capacitor. |
| Mobile | Capacitor | Wraps the same Angular web app for iOS and Android — one codebase instead of a parallel React Native build. |
| Database | MySQL | Dedicated least-privilege app user, separate from any admin/root DB account. |
| Data source | TMDB API | Metadata *and* streaming-provider availability (TMDB's `/watch/providers` endpoint, itself JustWatch-sourced) from a single, free, personal-use API key — no scraping of individual streaming services, no second data vendor. |
| Auth | Email + password | Structured so OAuth providers can be added later without a schema rewrite. |

**Explicitly avoided:** Node.js on the backend (PHP/Laravel fit the existing server and the relational schema better), scraping streaming services directly (ToS risk, app-store risk), and a second metadata/availability vendor (TMDB's own endpoint already covers it).

## Data model

Core tables: `profiles` (multi-profile accounts), `titles` (movies + shows, unified, cached from TMDB), `episodes`, `watch_providers` (per-region streaming availability), `profile_title_status` / `profile_episode_status` (per-profile watch progress and favorites), `ratings` (private per-profile scores, aggregated into a public per-title average), `notes` (private, profile-scoped, optionally attached to a title or a specific episode).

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

A validation failure (e.g. duplicate email on register, missing required field) returns `422` with Laravel's standard `{"message": ..., "errors": {"field": ["..."]}}` shape. Accessing another user's profile, or any profile-scoped route with an account-only token, returns `403`. No token at all, or an invalid/revoked one, returns `401`.

## Testing

**Approach: test-alongside, not strict TDD.** A new Feature test is written for each endpoint as it's built — covering the happy path plus the real failure/security cases (wrong credentials, a user touching another user's data) — rather than writing a failing test first and coding to make it pass. The API's shape is still actively evolving (e.g. the profile-token design changed mid-build), and strict red-green-refactor fights that kind of iteration; test-alongside gets the same payoff — regression safety, documented expected behavior — without rewriting tests every time the design shifts. Once an area of the API stabilizes, stricter TDD is a reasonable approach for extending it further.

Tests live in `tests/Feature/` (hit real routes via `postJson()`/`getJson()`, assert status codes and response shape) and `tests/Unit/`, using Laravel's stock PHPUnit setup — no extra tooling required. Run them with:

```
php artisan test
```

**Tests run against a real MySQL database, not SQLite** — deliberately, not just whatever Laravel's skeleton happened to ship with. Laravel's default `phpunit.xml` points tests at an in-memory SQLite database, which is fast and needs no setup, but our schema uses MySQL-specific `enum` columns (`titles.type`, `profile_title_status.status`, `watch_providers.provider_type`). SQLite has no native enum type — Laravel fakes it with a `CHECK` constraint — so a test can pass against SQLite's approximation and still fail against the real database's actual behavior, or the reverse. For a schema with engine-specific features, that's a real correctness gap, not just a style preference, so `phpunit.xml` is configured to use `DB_CONNECTION=mysql` against a dedicated `streemtyme_test` database instead (same `DB_USERNAME`/`DB_PASSWORD` as the real app, pulled from `.env` — only the database name differs). This database needs to exist and be granted to the app's DB user before running tests; it's wiped and re-migrated by Laravel's `RefreshDatabase` trait on every run, so it should never be used for anything but tests.

Current coverage: registration/login/logout (including wrong-password and duplicate-email rejection, and token invalidation on logout), and the full profile-token authorization boundary — a user can't view, edit, or mint a token for another user's profile, an account-only token can't reach profile-scoped routes, and a token minted for one profile never resolves as a different profile even when both belong to the same user.

## Infrastructure & CI/CD

Hosted on a shared Linux box (Apache + PHP-FPM + MySQL). Secrets (DB credentials, TMDB API keys) are kept out of version control entirely — provided to the app via environment configuration, never committed.

Deployment: GitHub Actions, triggered on push to `main`, connects over SSH with a dedicated **read-only** deploy key scoped to this repository only, and runs a `git pull` on the server. No self-hosted runner, no webhook listener exposed on the server — the only thing that reaches the box is an outbound-initiated, key-scoped `git pull`.

**The automatic push-trigger is reliable but slow.** GitHub's push-event delivery for this workflow has consistently landed 1–2.5 minutes after the actual `git push`, not immediately — observed across several deploys, every one of which did eventually fire correctly. This is GitHub-side event-delivery latency, not a misconfiguration: Actions is enabled with no throttling on this repo, and the workflow/key/host setup is otherwise unchanged. Since a `git pull` deploy is idempotent (harmless to run twice), the practice going forward is to not wait and see — immediately after pushing to `main`, trigger the deploy manually instead:

```
gh workflow run "Deploy — streemtyme.com" --repo lawthorn101/streemtyme
```

The delayed automatic run still shows up a couple of minutes later and is just a harmless no-op by then (nothing new left to pull).

## License

No license file is included. All rights reserved — this code is shared for portfolio/review purposes, not for reuse, and the repository does not accept external contributions.
