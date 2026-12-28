#!/usr/bin/env bash
#
# jikan-rest get.sh — one-line bootstrap:
#
#   curl -fsSL https://raw.githubusercontent.com/jikan-me/jikan-rest/stack/615-03-response-efficiency/get.sh | bash
#   curl -fsSL https://raw.githubusercontent.com/jikan-me/jikan-rest/stack/615-03-response-efficiency/get.sh | bash -s -- --yes
#
# Clones (or updates) jikan-rest into ./jikan-rest, then hands over to
# install.sh with any arguments you pass after `--`. Read it before you pipe it:
# it only runs git and the repository's own installer.
#
# Environment
#   JIKAN_DIR   where to clone (default ./jikan-rest)
#   JIKAN_REF   branch or tag to check out (default stack/615-03-response-efficiency)

set -euo pipefail

# Everything lives in a function that runs on the last line, so a truncated
# download can never execute half a script.
main() {
  local repo="https://github.com/jikan-me/jikan-rest.git"
  local dir="${JIKAN_DIR:-jikan-rest}"
  local ref="${JIKAN_REF:-stack/615-03-response-efficiency}"

  say() { printf '\033[1;34m==> %s\033[0m\n' "$*"; }
  die() { printf '\033[1;31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }

  command -v git >/dev/null 2>&1 || die "git is required — install it, then run this again"
  case "$(uname -s)" in
    Linux|Darwin) ;;
    *) die "run this on Linux, macOS or inside WSL (native Windows has no pcntl)" ;;
  esac

  if [[ -e "$dir" || -L "$dir" ]]; then
    [[ -d "$dir/.git" && ! -L "$dir" ]] || die "choose an unused JIKAN_DIR or a Jikan clone"
    [[ "$(git -C "$dir" remote get-url origin)" == "$repo" ]] || die "unexpected origin in $dir"
    [[ "$(git -C "$dir" branch --show-current)" == "$ref" ]] || die "checkout is on another branch"
    [[ -z "$(git -C "$dir" status --porcelain)" ]] || die "save local changes before updating"
    git -C "$dir" fetch --quiet origin "refs/heads/$ref"
    git -C "$dir" merge-base --is-ancestor HEAD FETCH_HEAD || die "local commits would diverge"
    git -C "$dir" merge --ff-only FETCH_HEAD
  else
    say "Cloning jikan-rest ($ref) into $dir"
    git clone --quiet --depth 1 --branch "$ref" -- "$repo" "$dir"
  fi

  cd -- "$dir"
  [[ -x ./install.sh ]] || die "selected ref has no executable install.sh"
  say "Running install.sh"
  # stdin is this script when piped; give the installer the terminal back so it can prompt.
  if [[ -t 1 ]] && { : </dev/tty; } 2>/dev/null; then
    exec ./install.sh "$@" </dev/tty
  else
    exec ./install.sh "$@"
  fi
}

main "$@"
