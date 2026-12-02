<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>

## Branching workflow

Never commit or push directly to `main` or `dev`. Always create a feature branch off `dev` (e.g. `feature-<short-description>`), commit there, then merge in this order before pushing: `feature` → `dev` → `main`.

A push to `main` triggers an automatic deploy to streemtyme.com via GitHub Actions ([.github/workflows/deploy.yml](.github/workflows/deploy.yml)) — treat pushes to `main` accordingly, since they aren't just a local git operation.

If you notice `dev` has fallen behind `main` (e.g. a PR merged straight to `main`), fast-forward `dev` up to match rather than leaving the branches diverged.

Keep feature branches around after merging into `dev` — don't delete them for now. We're still pre-MVP and want them visible on GitHub; branch cleanup is a deliberate pass to do once the MVP is reached, not an automatic step after every merge.

**Planned, once MVP is reached:** switch `dev` → `main` merges to required pull requests (branch protection requiring review/approval), instead of the direct local merges used during this pre-MVP phase. Flag this to the user when nearing MVP rather than assuming it's still fine to merge to `main` directly.
