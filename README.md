# StreemTyme

A personal show/movie tracker — watchlists, episode-level progress, ratings, and private notes — built as a full web + mobile app. Multiple profiles per account (Netflix-style), catalog and streaming-availability data sourced from [TMDB](https://www.themoviedb.org/).

This is a portfolio project: a from-scratch build demonstrating backend API design, schema design, and infrastructure/CI-CD setup end to end, not a toy or tutorial clone.

## Status

Early development. Backend schema and models are in place and verified; the Laravel API layer, the Angular frontend, and the mobile app shell are not yet built.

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

## Infrastructure & CI/CD

Hosted on a shared Linux box (Apache + PHP-FPM + MySQL). Secrets (DB credentials, TMDB API keys) are kept out of version control entirely — provided to the app via environment configuration, never committed.

Deployment: GitHub Actions, triggered on push to `main`, connects over SSH with a dedicated **read-only** deploy key scoped to this repository only, and runs a `git pull` on the server. No self-hosted runner, no webhook listener exposed on the server — the only thing that reaches the box is an outbound-initiated, key-scoped `git pull`.

## License

No license file is included. All rights reserved — this code is shared for portfolio/review purposes, not for reuse, and the repository does not accept external contributions.
