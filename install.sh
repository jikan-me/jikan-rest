#!/usr/bin/env bash
#
# jikan-rest install.sh — interactive, option-driven native (non-Docker) setup.
#
# Interactive (recommended for humans): run with no flags on a terminal and it
# prompts for each choice with a sensible default. Non-interactive for CI/scripts:
# pass explicit flags (or --yes to accept every default). Idempotent — safe to
# re-run. See docs/SETUP.md and the normalized script/ wrappers.
#
# Flags
#   --profile=edge|standard                Edge uses SQLite. Standard defaults to MongoDB.
#   --database=mongodb|pgsql|sqlite        select storage for the chosen profile
#   --search=none|typesense|meilisearch    connect to an existing search service
#   --server swoole|frankenphp|serve       runtime (default swoole; needs ext-swoole)
#   --env=local|production                 cardinal env (default local)
#   --no-dev                               composer --no-dev (production deps)
#   --with-redis|--with-typesense|--with-backend-suite|--with-skills|--seed
#   --index-all                            after --seed, start the full producers/anime/manga
#                                          index in the background (takes days; resumable)
#   --yes | -y                             accept all defaults, no prompts
#   --check                                prerequisites only, then exit
#   --dry-run                              preview every step without executing or downloading
#   --version                              print version, exit
#   --help                                 this help
#
# Prerequisite-safe by design: everything checks prerequisites first, mutates
# only what it declares, and never prompts after anything has been written
# (each prompt happens BEFORE its step). Zero runtime deps — just bash.

set -euo pipefail

VERSION="1.1.0"

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$ROOT"

say()  { printf '\033[1;34m==> %s\033[0m\n' "$*"; }
ok()   { printf '\033[1;32m  ✓ %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m  ! %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }
have() { command -v "$1" >/dev/null 2>&1; }
run()  { if [[ "$DRY" == "1" ]]; then printf '\033[2m  [dry-run] %s\033[0m\n' "$*"; return 0; fi; "$@"; }

OS_NAME="$(uname -s)"

# Install hints per platform, so Linux users are not told to use Homebrew.
hint() { # $1 macOS hint  $2 Linux hint
  if [[ "$OS_NAME" == "Darwin" ]]; then printf '%s' "$1"; else printf '%s' "$2"; fi
}

if [[ -n "${PHP_BIN:-}" ]]; then
  PHP="$PHP_BIN"
elif [[ -x "$ROOT/tools/dev/php" ]]; then
  # Local macOS wrapper (gitignored, not in fresh checkouts).
  PHP="$ROOT/tools/dev/php"
else
  # Linux / fresh checkout: distro PHP from PATH.
  PHP="$(command -v php || true)"
fi
if [[ -z "$PHP" ]]; then
  die "no PHP found — install php8.4 + ext-mongodb + ext-pcntl, or set PHP_BIN"
fi
COMPOSER_PATH="${COMPOSER_BIN:-$(command -v composer || true)}"

SERVER="${SERVER:-swoole}"
APP_ENV_MODE="local"
DEV_DEPS=1
REDIS=0; TYPESENSE=0; BACKEND_SUITE=0; SKILLS=0; SEED=0; INDEX_ALL=0
CHECK_ONLY=0
DRY=0
SHOWN_FLAGS=0

is_tty() { [[ -t 0 && -t 1 ]]; }

# Prompt helper: ask=1 (because interactive), returns 0/1 and echoes the value.
ask_yn() { # $1 prompt  $2 default(y|n)  -> sets REPLY_YN
  local def="$2" hint="$2"
  [[ "$def" == "y" ]] && hint="Y/n" || hint="y/N"
  local a
  read -rp "$(printf '  %s [%s] ' "$1" "$hint")" a || true
  a="${a:-}"
  if [[ -z "$a" ]]; then REPLY_YN="$def"; else
    case "$a" in y|Y|yes|Yes|YES) REPLY_YN="y";; *) REPLY_YN="n";; esac
  fi
}

ask_list() { # $1 prompt  $2 choices-comma  $3 default  -> REPLY_LIST
  local a
  printf '  %s\n' "$1"
  local -a names
  IFS="," read -ra names <<< "$2"
  for i in "${!names[@]}"; do printf '    [%s] %s\n' "$((i+1))" "${names[$i]}"; done
  read -rp "    choose [${3}]: " a || true
  a="${a:-}"
  if [[ "$a" =~ ^[1-9][0-9]*$ ]] && (( a >= 1 && a <= ${#names[@]} )); then
    REPLY_LIST="${names[$((a-1))]}"
  else
    REPLY_LIST="$3"
  fi
}

PROFILE=""
STORE=""
ENGINE=""
WORKERS=""
INTERACTIVE=0
if is_tty && [[ $# == 0 ]]; then INTERACTIVE=1; fi
# ------------------------------------------------------------- parse arguments
while [[ $# -gt 0 ]]; do
  case "$1" in
    --interactive) INTERACTIVE=1; shift ;;
    --profile=*) PROFILE="${1#*=}"; shift ;;
    --database=*) STORE="${1#*=}"; shift ;;
    --search=*) ENGINE="${1#*=}"; shift ;;
    --server)        [[ $# -gt 1 ]] || die "--server requires a runtime"; SERVER="$2"; shift 2 ;;
    --server=*)      SERVER="${1#*=}"; shift ;;
    --env=*)         APP_ENV_MODE="${1#*=}"; shift ;;
    --no-dev)        DEV_DEPS=0; shift ;;
    --with-redis)    REDIS=1; shift ;;
    --with-typesense) TYPESENSE=1; shift ;;
    --with-backend-suite) BACKEND_SUITE=1; shift ;;
    --with-skills)   SKILLS=1; shift ;;
    --seed)          SEED=1; shift ;;
    --index-all)     SEED=1; INDEX_ALL=1; shift ;;
    --yes|-y)        shift ;;
    --check)         CHECK_ONLY=1; shift ;;
    --dry-run)       DRY=1; shift ;;
    --version)       echo "install.sh $VERSION"; exit 0 ;;
    --help|-h)       sed -n '/^# jikan-rest install.sh/,/^[^#]/p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
    *) die "unknown option: $1 (see ./install.sh --help)" ;;
  esac
done

# ------------------------------------------------------------- interact if TTY
case "$SERVER" in swoole|frankenphp|serve) ;; *) die "unknown --server=$SERVER" ;; esac
case "$APP_ENV_MODE" in local|production) ;; *) die "unknown --env=$APP_ENV_MODE" ;; esac
if [[ "$INTERACTIVE" == "1" ]]; then
  printf '\n%s interactive? press Enter to accept the default at each prompt.\n' "$VERSION"
  ask_list "Deployment profile" "standard,edge" "standard"; PROFILE="$REPLY_LIST"
  if [[ "$PROFILE" == standard ]]; then
    ask_list "Database" "mongodb,pgsql" "mongodb"; STORE="$REPLY_LIST"
    ask_list "Search service" "none,typesense,meilisearch" "none"; ENGINE="$REPLY_LIST"
  fi
  ask_list "Application environment" "local,production" "local"; APP_ENV_MODE="$REPLY_LIST"
  ask_list "Runtime server" "swoole,frankenphp,serve" "swoole"; SERVER="$REPLY_LIST"
  ask_yn "Install dev dependencies (PHPUnit, PHPStan, Pint, …)" "y"; [[ "$REPLY_YN" == "n" ]] && DEV_DEPS=0
  printf '\nOptional integrations (each defaults to no):\n'
  ask_yn "  Redis (cache/queue)" "n"; [[ "$REPLY_YN" == "y" ]] && REDIS=1
  if [[ "$ENGINE" == typesense ]]; then
    ask_yn "  Install a local Typesense binary" "n"; [[ "$REPLY_YN" == "y" ]] && TYPESENSE=1
  fi
  ask_yn "  backend-quality-suite (audit CLI)" "n"; [[ "$REPLY_YN" == "y" ]] && BACKEND_SUITE=1
  ask_yn "  Laravel skills (laravel/boost)" "n"; [[ "$REPLY_YN" == "y" ]] && SKILLS=1
  ask_yn "  Seed genres/magazines now" "n"; [[ "$REPLY_YN" == "y" ]] && SEED=1
  printf '\n'
fi

if [[ -z "$PROFILE" && ( -n "$STORE" || -n "$ENGINE" ) ]]; then PROFILE=standard; fi
if [[ "$TYPESENSE" == 1 && -n "$PROFILE" ]]; then
  [[ -z "$ENGINE" || "$ENGINE" == typesense ]] || die "Conflicting search engines."
  ENGINE=typesense
fi
case "$PROFILE" in
  edge)
    STORE="${STORE:-sqlite}"; ENGINE="${ENGINE:-none}"; WORKERS=" --workers=1"
    [[ "$STORE" == sqlite && "$ENGINE" == none ]] || die "Edge requires SQLite and native search."
    ;;
  standard)
    STORE="${STORE:-mongodb}"; ENGINE="${ENGINE:-none}"
    [[ "$STORE" == mongodb || "$STORE" == pgsql ]] || die "Standard requires mongodb or pgsql."
    case "$ENGINE" in none|typesense|meilisearch) ;; *) die "Unsupported search service" ;; esac
    ;;
  "") ;;
  *) die "Unknown deployment profile. Choose edge or standard." ;;
esac
if [[ -n "$PROFILE" ]]; then
  say "Profile $PROFILE / database $STORE / search $ENGINE"
  if [[ -n "${DB_CONNECTION:-}" && "$DB_CONNECTION" != "$STORE" ]]; then
    die "DB_CONNECTION overrides the chosen profile. Unset it or choose the same database."
  fi
fi

# --------------------------------------------------------------- prerequisites
check_prereqs() {
  say "Prerequisites"
  local missing=0 phpv
  [[ -x "$PHP" ]] || die "PHP not executable at $PHP — set PHP_BIN to your php 8.4 binary."
  # PHP_VERSION from PHP itself: `php -v` can be preceded by startup warnings.
  phpv="$("$PHP" -d display_startup_errors=0 -d display_errors=0 -r 'echo PHP_VERSION;' 2>/dev/null || true)"
  if [[ -z "$phpv" ]]; then
    warn "PHP at $PHP did not run"; missing=1
  elif "$PHP" -d display_startup_errors=0 -d display_errors=0 -r 'exit(version_compare(PHP_VERSION, "8.4.0", ">=") ? 0 : 1);' 2>/dev/null; then
    ok "PHP $phpv"
  else
    warn "PHP $phpv is too old — Jikan needs 8.4 or newer"; missing=1
  fi
  if [[ "$STORE" == sqlite || "$STORE" == pgsql ]]; then ok "SQL-only profile"; elif "$PHP" -d display_startup_errors=0 -d display_errors=0 -r 'exit(extension_loaded("mongodb") ? 0 : 1);' 2>/dev/null; then ok "ext-mongodb"; else
    warn "ext-mongodb missing — $(hint 'pecl install mongodb' 'apt install php8.4-mongodb (or pecl install mongodb)')"; missing=1
  fi
  if "$PHP" -d display_startup_errors=0 -d display_errors=0 -r 'exit(extension_loaded("pcntl") ? 0 : 1);' 2>/dev/null; then ok "ext-pcntl"; else
    warn "ext-pcntl missing — Octane needs it; it ships with php-cli on Linux and macOS (native Windows: use WSL)"; missing=1
  fi
  if [[ ! -f "$COMPOSER_PATH" || ! -r "$COMPOSER_PATH" ]]; then
    warn "Composer not found — install it from getcomposer.org or set COMPOSER_BIN"; missing=1
  else
    ok "Composer: $COMPOSER_PATH"
  fi
  if [[ "$STORE" == sqlite || "$STORE" == pgsql ]]; then
    if ! "$PHP" -r 'exit(extension_loaded("pdo_".$argv[1]) ? 0 : 1);' "$STORE"; then
      warn "Install pdo_$STORE for this database."; missing=1
    fi
  elif have mongosh && mongosh --quiet --eval 'db.runCommand({ping:1}).ok' >/dev/null 2>&1; then
    ok "MongoDB reachable"
  else
    # Not fatal: MongoDB may be remote, or mongosh absent. The app reads DB_HOST from .env.
    warn "MongoDB not reachable locally — $(hint 'brew services start mongodb-community' 'systemctl start mongod'), or set DB_HOST in .env"
  fi
  ok "OS: $OS_NAME $(uname -m)"
  MISSING="$missing"
}
MISSING=0
if [[ "$CHECK_ONLY" == "1" ]]; then
  check_prereqs
  [[ "$MISSING" == "1" ]] && die "missing prerequisites above — install them and run --check again"
  ok "ready to install"; exit 0
fi
check_prereqs
if [[ "$MISSING" == "1" && "$DRY" != "1" ]]; then
  die "missing prerequisites above — install them, then run install.sh again (nothing was written)"
fi

# ----------------------------------------------------------------- env + keys
# set_env KEY VALUE: replace or append a setting in .env (a preview line in --dry-run).
set_env() {
  if [[ "$DRY" == "1" ]]; then printf '\033[2m  [dry-run] set %s in .env\033[0m\n' "$1"; return 0; fi
  "$PHP" -r '
    $text = file_get_contents(".env");
    $pattern = "/^".preg_quote($argv[1], "/")."=.*$/m";
    $line = $argv[1]."=".$argv[2];
    $updated = preg_match($pattern, $text) ? preg_replace($pattern, $line, $text) : rtrim($text, "\r\n")."\n".$line."\n";
    if (file_put_contents(".env", $updated, LOCK_EX) === false) exit(1);
  ' "$1" "$2"
}

if [[ -n "$PROFILE" && -f .env && "$DRY" == 0 ]]; then
  backup="$(mktemp .env.backup.XXXXXXXX)"
  cat .env >"$backup"
  ok "Previous configuration saved in $backup"
fi
if [[ ! -f .env ]]; then
  run cp .env.dist .env
  [[ "$DRY" == "1" ]] || say "Created .env from .env.dist"
fi
set_env APP_ENV "$APP_ENV_MODE"
if [[ -n "$PROFILE" ]]; then
  set_env JIKAN_PROFILE "$PROFILE"
  set_env DB_CONNECTION "$STORE"
  set_env SCOUT_DRIVER "$ENGINE"
  if [[ "$PROFILE" == edge ]]; then
    set_env OCTANE_WORKERS 1
    set_env QUEUE_CONNECTION sync
  else
    set_env OCTANE_WORKERS auto
    set_env QUEUE_CONNECTION database
  fi
fi

# --------------------------------------------------------------------- deps
say "Composer install"
if [[ "$STORE" == sqlite || "$STORE" == pgsql ]]; then
  export COMPOSER=composer.sql.json
fi
if [[ "$DEV_DEPS" == "1" ]]; then
  run "$PHP" "$COMPOSER_PATH" install --no-interaction
else
  run "$PHP" "$COMPOSER_PATH" install --no-interaction --no-dev --optimize-autoloader
fi

if [[ "$DRY" != "1" ]]; then
  rm -f bootstrap/cache/packages.php bootstrap/cache/services.php
fi
if [[ "$DRY" == "1" ]] || ! grep -q '^APP_KEY=.' .env; then
  run "$PHP" artisan key:generate --force
  [[ "$DRY" == "1" ]] || say "Generated APP_KEY"
fi

# ------------------------------------------------------------------ services
if [[ "$REDIS" == "1" ]]; then
  say "Redis"
  if have redis-server; then
    ok "redis-server present"
  elif [[ "$(uname -s)" == "Darwin" ]]; then
    run brew install redis
  else
    warn "redis-server missing — install via your distro (e.g. apt install redis-server)"
  fi
  if [[ "$DRY" != "1" ]]; then
  rm -f bootstrap/cache/packages.php bootstrap/cache/services.php
fi
if [[ "$DRY" == "1" ]] || ! grep -q '^REDIS_HOST=.' .env; then set_env REDIS_HOST 127.0.0.1; fi
  if [[ "$DRY" != "1" ]]; then
  rm -f bootstrap/cache/packages.php bootstrap/cache/services.php
fi
if [[ "$DRY" == "1" ]] || ! grep -q '^REDIS_PORT=.' .env; then set_env REDIS_PORT 6379; fi
fi

if [[ "$TYPESENSE" == "1" ]]; then
  say "Typesense (native binary, port 8108)"
  TDIR="${TYPESENSE_DIR:-/tmp/typesense}"
  if [[ ! -x "$TDIR/typesense-server" ]]; then
    run mkdir -p "$TDIR"
    ARCH="$(uname -m | sed 's/x86_64/amd64/;s/aarch64/arm64/')"; OS="$(uname | tr '[:upper:]' '[:lower:]')"
    run curl -fsSL -o /tmp/typesense.tar.gz "https://dl.typesense.org/releases/27.0/typesense-server-27.0-${OS}-${ARCH}.tar.gz"
    run tar -xzf /tmp/typesense.tar.gz -C "$TDIR"
  fi
  ok "binary at $TDIR/typesense-server"
  # A random key per install, never a shared default.
  TS_KEY=""
  [[ "$DRY" == "1" ]] || TS_KEY="$(grep '^TYPESENSE_API_KEY=' .env | cut -d= -f2- || true)"
  if [[ -z "$TS_KEY" || "$TS_KEY" == '""' ]]; then
    TS_KEY="$("$PHP" -r 'echo bin2hex(random_bytes(16));')"
    set_env TYPESENSE_API_KEY "$TS_KEY"
  fi
  set_env SCOUT_DRIVER typesense
  echo "    run: $TDIR/typesense-server --data-dir=${TDIR}-data --api-key=<TYPESENSE_API_KEY from .env> --api-port=8108"
  # (typesense has no --port flag; --api-port is the real one — v26+ renamed --listen-port)
fi

if [[ "$BACKEND_SUITE" == "1" ]]; then
  say "backend-quality-suite CLI"
  run python3 -m venv /tmp/bsq-venv
  run /tmp/bsq-venv/bin/pip install -q "git+https://github.com/irfan-dahir/backend-quality-suite.git@main"
  ok "backend-suite at /tmp/bsq-venv/bin/backend-suite"
fi

if [[ "$SKILLS" == "1" ]]; then
  say "Laravel skills (laravel/boost)"
  run "$PHP" "$COMPOSER_PATH" require --dev laravel/boost
  run "$PHP" artisan package:discover
  run "$PHP" artisan boost:add-skill jeffallan/claude-skills --skill laravel-specialist
  run "$PHP" artisan boost:add-skill jeffallan/claude-skills --skill php-pro
  run "$PHP" artisan boost:add-skill affaan-m/ecc --skill laravel-security
  run "$PHP" artisan boost:add-skill affaan-m/everything-claude-code --skill laravel-patterns
  ok "skills installed under .ai/skills/"
fi

if [[ -n "$PROFILE" ]]; then
  run "$PHP" artisan config:clear
  if [[ "$STORE" != mongodb ]]; then run "$PHP" artisan jikan:prepare-store; fi
  run "$PHP" artisan jikan:doctor || die "Check provider settings in .env, start the selected services and run php artisan jikan:doctor again."
  if [[ "$DRY" != 1 ]]; then
    "$PHP" -r '
      require "vendor/autoload.php";
      $app = require "bootstrap/app.php";
      $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
      $count = app(App\Storage\DocumentStore::class)->count("anime");
      echo "Stored anime: ".$count.PHP_EOL;
      if (!$count) echo "Empty catalogue. Start the API and set APP_URL before running php artisan indexer:anime.".PHP_EOL;
    '
  fi
fi

if [[ "$SEED" == "1" ]]; then
  say "Seeding genres and magazines"
  run "$PHP" artisan indexer:genres
  run "$PHP" artisan indexer:common
  [[ "$DRY" == "1" ]] || ok "genres/magazines seeded"
fi

if [[ "$INDEX_ALL" == "1" ]]; then
  say "Full index (producers, anime, manga) — this takes days"
  LOG="storage/logs/index-all.log"
  # Resumable: --resume picks up where an interrupted run stopped, so re-running is safe.
  if [[ "$DRY" == "1" ]]; then
    printf '\033[2m  [dry-run] nohup indexer:producers, indexer:anime, indexer:manga (--resume) >> %s &\033[0m\n' "$LOG"
  else
    "$PHP" -r '
      require "vendor/autoload.php";
      $app = require "bootstrap/app.php";
      $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
      $url = rtrim(config("app.url"), "/")."/up";
      $ctx = stream_context_create(["http" => ["timeout" => 5]]);
      exit(@file_get_contents($url, false, $ctx) === "OK" ? 0 : 1);
    ' || die "Start the Jikan server at APP_URL before using --index-all."
    nohup bash -ec 'for family in producers anime manga; do "$1" artisan "indexer:$family" --resume; done' index-all "$PHP" >>"$LOG" 2>&1 &
    ok "running in the background (pid $!) — follow it with: tail -f $LOG"
  fi

fi

# -------------------------------------------------------------------- runtime
# Show "php" when it is the one on PATH, the full path otherwise.
PHP_SHOWN="$PHP"; [[ "$PHP" == "$(command -v php || true)" ]] && PHP_SHOWN="php"

start_hint() {
  case "$SERVER" in
    serve)      echo "  $PHP_SHOWN artisan serve --host=127.0.0.1 --port=8000" ;;
    swoole)     echo "  $PHP_SHOWN artisan octane:start --server=swoole --port=8000$WORKERS" ;;
    frankenphp) echo "  $PHP_SHOWN artisan octane:start --server=frankenphp --port=8000$WORKERS" ;;
  esac
}

case "$SERVER" in
  serve) : ;;
  swoole)
    if "$PHP" -r 'exit(extension_loaded("swoole") || extension_loaded("openswoole") ? 0 : 1);'; then
      ok "ext-swoole $("$PHP" -r 'echo phpversion("swoole") ?: phpversion("openswoole");')"
    else
      warn "ext-swoole missing — install it (pecl install swoole) or use --server serve"
    fi
    ;;
  frankenphp)
    say "FrankenPHP (opt-in — binary not shipped in-repo)"
    FDIR="${FPHP_DIR:-/tmp/frankenphp}"; run mkdir -p "$FDIR"
    # FrankenPHP lives under php/frankenphp; asset names are
    # frankenphp-{mac|linux}-{arm64|aarch64|x86_64}.
    case "$(uname -s)" in
      Darwin) FOS="mac";;
      Linux)  FOS="linux";;
      *) die "unsupported OS for frankenphp binary" ;;
    esac
    ARCH="$(uname -m | sed 's/arm64/aarch64/')"
    if [[ ! -x "$FDIR/frankenphp" ]]; then
      run curl -fsSL -o "$FDIR/frankenphp" "https://github.com/php/frankenphp/releases/latest/download/frankenphp-${FOS}-${ARCH}"
      run chmod +x "$FDIR/frankenphp"
    fi
    ok "binary at $FDIR/frankenphp"
    ;;
  *) die "unknown --server=$SERVER (swoole|frankenphp|serve)" ;;
esac

# --------------------------------------------------------------------- summary
if [[ "$DRY" == "1" ]]; then say "Dry run complete — nothing was changed. A real run ends with:"; else say "Install complete — next, start it with:"; fi
start_hint
echo
echo "  Health:   curl http://127.0.0.1:8000/up"
echo "  Tests:    $PHP_SHOWN vendor/bin/phpunit --no-coverage"
echo "  Docs:     docs/SETUP.md · docs/PROVIDERS.md · docs/DOCKER.md"
echo "  Wrappers: script/setup · script/bootstrap · script/update · script/server · script/test"