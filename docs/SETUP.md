# Setup Guide — jikan-rest (Laravel 13)

## Deployment profiles

Run ./install.sh on a terminal for guided setup. Explicit profile selections
save a private .env backup on reconfiguration. External environment variables
take precedence over .env.

| Profile | Native command | Requirements |
| --- | --- | --- |
| Edge | ./install.sh --profile=edge --yes | pdo_sqlite, SQLite 3.45+, writable local storage |
| Standard (default) | ./install.sh --profile=standard --yes | MongoDB 8 |
| Standard PostgreSQL | ./install.sh --profile=standard --database=pgsql --yes | pdo_pgsql, PostgreSQL 16+ |

All profiles require the PHP extensions below including ext-mongodb for
serialization. Start with script/server or use --server serve at install
time and SERVER=serve script/server for a development runtime. Edge uses
one worker and native FTS5. Standard accepts --search=none, typesense or
meilisearch. Set service credentials before installation. The installer
prepares SQL tables, checks connectivity and reports catalogue size.
Run a search import after switching engines. Switching profiles does not copy
or delete existing data. See [SQL and migration instructions](SQL.md).

For a self-contained Edge container run
docker compose -f docker-compose.edge.yml up --build -d. Supply a persistent
APP_KEY and keep the named volume. The API binds to loopback port 8080.
The default docker-compose.yml remains the MongoDB Standard stack.

This checkout runs **without Docker** (native PHP/Mongo) or **with Docker** (see `docs/DOCKER.md`).
It targets Laravel 13, PHP 8.4, MongoDB; Octane is the production runtime (Swoole default,
FrankenPHP opt-in), search is Laravel Scout (Typesense **or** the Mongo `$text` fallback).

> Machine-specific notes for the dev box used to build this fork are in
> `docs/LOCAL_SETUP.md`; the canonical/general instructions are **this file**.

---

## Quick start (native)

For a new checkout, download and inspect `get.sh` from the reviewed ref.
Run `JIKAN_DIR=./jikan-rest bash get.sh --yes` to clone and install.
While the installer is under review it defaults to the Phase 3 branch.
Set `JIKAN_REF` to select a branch or tag with an executable installer.
Updates require a clean HTTPS clone on the requested branch and use
fast-forward only. Use `./install.sh` directly in an existing worktree.
The bootstrap clones or updates even when passing `--dry-run` to the installer.

```bash
./install.sh --check                # verify prerequisites (safe)
./install.sh                        # INTERACTIVE: guided with defaults
./install.sh --yes                  # accept every default, non-interactive
# normalized wrappers (github/scripts-to-rule-them-all):
#   script/bootstrap · script/setup · script/update · script/server · script/test
# then:
curl http://127.0.0.1:8000/up       # 200 OK
php vendor/bin/phpunit --no-coverage
```

### Options (also selectable interactively)

| Flag | What it does |
|---|---|
| `--server swoole\|frankenphp\|serve` | Runtime server (default `swoole`; needs `ext-swoole`). `serve` = plain `php artisan serve`; `frankenphp` downloads the opt-in static binary. |
| `--no-dev` | `composer install --no-dev` (production deps only). |
| `--with-redis` | Install/flag Redis (Homebrew) + `.env` keys. |
| `--with-typesense` | Download a native Typesense server (`/tmp/typesense`) + set `SCOUT_DRIVER=typesense`. |
| `--with-backend-suite` | `pip install` the `backend-quality-suite` CLI into `/tmp/bsq-venv` (drift audits — see `.backend-suite/`). |
| `--with-skills` | `composer require --dev laravel/boost` + install the four marketplace skills under `.ai/skills/`. |
| `--seed` | Seed genres and magazines. |
| `--index-all` | Seed metadata, then run the producer, anime and manga indexers sequentially with `--resume`. Start the API first and set `APP_URL` to its base URL (including port). Allow several days. Follow `storage/logs/index-all.log` and avoid overlapping runs. |
| `--env=local\|production` | Set `APP_ENV`. |
| `--check` | Prerequisites only. |
| `--dry-run` | Check prerequisites and preview installation without changing files or starting jobs. |
| `--yes` / `-y` | Accept every default, no prompts (CI-safe). |

> The integration toggles above (`--with-redis`…`--with-typesense`, `--with-backend-suite`,
> `--with-skills`, `--seed`) and the runtime choice are detailed section-by-section in
> `docs/PROVIDERS.md`.

Examples:
```bash
./install.sh --with-backend-suite --with-skills                 # dev + quality + skills
./install.sh --with-typesense --server frankenphp --env=production --no-dev --seed
```

---

## PHP & Composer discovery

`install.sh` (and `tools/dev/php`) resolve the PHP toolchain in this order:

1. **`PHP_BIN` env var** — always wins when set.
2. **`tools/dev/php`** — the local wrapper. On **macOS** it's the Homebrew `php@8.4`
   binary (it unsets `PHP_INI_SCAN_DIR`, which Homebrew requires). The file lives
   under `/tools/dev/`, which is **gitignored** — it does **not** exist on a fresh
   clone, so it only appears on machines where it was created locally.
3. **Distro PHP from PATH** — on **Linux / fresh clone** the fallback is `php` /
   `php8.4` on PATH (the wrapper prefers `php8.4 → php8.3 → php`) with
   `ext-mongodb` + `ext-pcntl` installed.

Composer falls back from `COMPOSER_BIN` → `composer` on PATH.

Examples:
```bash
./install.sh --dry-run --yes                     # preview every step, execute nothing
PHP_BIN=/usr/bin/php8.4 php artisan …  # force a specific PHP (any OS)
```

---

## Manual native setup (what the installer automates)

1. **PHP 8.4 + MongoDB driver**
   `brew install php@8.4 && pecl install mongodb`. (Herd-Lite's bundled PHP cannot upgrade
   `ext-mongodb` past 1.20 — use Homebrew `php@8.4`, run via the **`tools/dev/php`** wrapper:
   it unsets `PHP_INI_SCAN_DIR` which Homebrew requires.)
2. **MongoDB** — `brew install mongodb-community && brew services start mongodb-community`
   (default DB `jikan`, test DB `jikan_tests`).
3. **Deps** — `php /opt/homebrew/bin/composer install`
4. **Env** — `cp .env.dist .env && php artisan key:generate`, then `php artisan migrate` (MongoDB indexes)
   `.env.dist` is the **canonical env reference** (the full env surface — every key
   the app and the container entrypoint read); only `APP_ENV`, `APP_DEBUG`, `APP_URL`, `APP_KEY` should differ from it.
5. **Runtime**
   - Swoole (default): `pecl install swoole` once, then
     `OCTANE_SERVER=swoole php artisan octane:start --server=swoole --port=8000`
   - FrankenPHP (opt-in): download the static binary, then
     `OCTANE_SERVER=frankenphp php artisan octane:start --server=frankenphp --port=8000`
   - Dev on the built-in server: `php artisan serve --host=127.0.0.1 --port=8000`
6. **Verify**
   ```bash
   curl http://127.0.0.1:8000/up                       # 200 OK
   php vendor/bin/phpunit --no-coverage       # all green
   php artisan config:cache                   # config-cache safe
   ```

---

## Service / integration decisions

| Concern | Default | Options |
|---|---|---|
| Search | Mongo `$text` (no server needed) | Typesense via `SCOUT_DRIVER=typesense` + native binary or `docker compose` |
| Cache | `file` (`CACHE_DRIVER=file`; do not use `array` under Octane) | Redis to share across containers (`CACHE_DRIVER=redis`) |
| Runtime | Swoole | FrankenPHP (`OCTANE_SERVER=frankenphp`), `php artisan serve`, or Docker |
| Static analysis | PHPStan level 7 (two committed baselines) + Pint | `composer phpstan` · `composer pint` |
| API docs | Scalar reference at `v4/docs`; OpenAPI spec at `v4/docs/openapi` (l5-swagger-generated; legacy `/v4/api-docs` 301s there) | Swagger UI endpoint disabled by design |
| Audits | `backend-quality-suite` (`.backend-suite/`) | CLI from `/tmp/bsq-venv` (or `pip install git+…@main`) |
| Agent skills | `laravel/boost` + `.ai/skills/*` | dev-only |

## Integration checks
```bash
/tmp/bsq-venv/bin/backend-suite audit rate-limit          # throttle:v4 covers every action
/tmp/bsq-venv/bin/backend-suite audit cache-ttl-coverage  # every route action has a TTL entry
/tmp/bsq-venv/bin/backend-suite audit error-shape         # envelope {status,type,message,error,report_url} intact
```

---

## Agent prompt (for an AI/agent to install this project)

> **Task:** install and verify the jikan-rest project at `<path>` natively (no Docker).
>
> 1. Run `./install.sh --check` and confirm the prerequisites; fix any missing
>    prerequisites (Homebrew `php@8.4` + `pecl install mongodb` + `mongodb-community`).
> 2. Run `./install.sh` (defaults: Mongo + Swoole, local env). If the operator wants
>    extra services, use `--with-typesense`, `--with-backend-suite`, `--with-skills`,
>    `--server frankenphp`.
> 3. Start the server (Swoole unless another `--server` was chosen) and verify:
>    `curl http://127.0.0.1:8000/up` → `200`, `curl http://127.0.0.1:8000/v4/genres/anime` → `200`.
> 4. Run `php vendor/bin/phpunit --no-coverage` → all tests green,
>    and `php artisan config:cache` boots.
> 5. If `--with-backend-suite` was requested, run the key audits
>    (`rate-limit`, `cache-ttl-coverage`, `error-shape`) and report results.
> 6. Report exactly what was installed, which server is running, and the health-check output.
> Do **not** push anything upstream; keep all work on the current branch.

---

## Related
- `docs/DOCKER.md` — full Docker Compose stack (app + Mongo + Redis + Typesense).
- `docs/PROVIDERS.md` — providers/services: what's included vs needs setup (LLM-friendly digest).
- `script/` — normalized install wrappers (`setup` · `bootstrap` · `update` · `server` · `test` · `cibuild`).
- `docs/LOCAL_SETUP.md` — machine-specific notes for the original dev box.
- `docs/TROUBLESHOOTING.md` · `docs/UPSTREAM_ISSUES.md` (parser issues, resolved by jikan v5) ·
  `.backend-suite/` (quality audits) · `.ai/skills/` (agent skills).