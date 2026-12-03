#!/usr/bin/env bash
#
# Tag a release and push it so Packagist picks up the new version.
#
# The package no longer stores a "version" field in composer.json on purpose:
# Packagist derives the version from the git tag (vX.Y.Z). Do not re-add it.
#
# Usage:
#   bin/release.sh                 # bump patch (e.g. v1.0.0 -> v1.0.1)
#   bin/release.sh minor           # bump minor (v1.0.0 -> v1.1.0)
#   bin/release.sh major           # bump major (v1.0.0 -> v2.0.0)
#   bin/release.sh 1.2.3           # explicit version (v prefix optional)
#   bin/release.sh patch -m "Add Laravel 13 support"
#   bin/release.sh patch --no-push # tag locally, do not push
#   bin/release.sh patch --skip-tests
#   bin/release.sh patch --dry-run
#   bin/release.sh patch --no-packagist  # never prompt for a Packagist update
#
# After pushing, the script asks whether to trigger a Packagist update and,
# if so, prompts for your username and API token (token is hidden, not echoed).
# Press Enter on the token prompt to skip. You can also supply them up front:
#
#   PACKAGIST_USERNAME=your-packagist-user
#   PACKAGIST_API_TOKEN=your-api-token
#   PACKAGIST_REPOSITORY=https://github.com/hakhant21/ai-context
#
set -euo pipefail

REPO_URL_DEFAULT="https://github.com/hakhant21/ai-context"

bump="patch"
message=""
push=1
tests=1
dry_run=0
packagist=1

while [[ $# -gt 0 ]]; do
  case "$1" in
    patch|minor|major) bump="$1"; shift ;;
    -m|--message) message="$2"; shift 2 ;;
    --no-push) push=0; shift ;;
    --skip-tests) tests=0; shift ;;
    --no-packagist) packagist=0; shift ;;
    --dry-run) dry_run=1; shift ;;
    -h|--help) sed -n '2,26p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
    v[0-9]*|[0-9]*) bump="$1"; shift ;;
    *) echo "Unknown argument: $1" >&2; exit 1 ;;
  esac
done

run() {
  if [[ $dry_run -eq 1 ]]; then
    echo "[dry-run] $*"
  else
    "$@"
  fi
}

# --- sanity checks -----------------------------------------------------------
if ! git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
  echo "Not inside a git repository." >&2
  exit 1
fi

branch="$(git rev-parse --abbrev-ref HEAD)"
if [[ "$branch" == "HEAD" ]]; then
  echo "Detached HEAD; check out a branch before releasing." >&2
  exit 1
fi

if [[ -n "$(git status --porcelain)" ]]; then
  echo "Working tree is not clean. Commit or stash your changes first:" >&2
  git status --short >&2
  exit 1
fi

git fetch --tags --prune origin >/dev/null

# --- work out the next version ----------------------------------------------
latest="$(git describe --tags --abbrev=0 --match 'v[0-9]*' 2>/dev/null || echo 'v0.0.0')"
version="${latest#v}"
IFS=. read -r major minor patch <<< "$version"
patch="${patch%%-*}"

case "$bump" in
  patch) new="v${major}.${minor}.$((patch + 1))" ;;
  minor) new="v${major}.$((minor + 1)).0" ;;
  major) new="v$((major + 1)).0.0" ;;
  v[0-9]*|[0-9]*)
    new="v${bump#v}"
    if ! [[ "$new" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
      echo "Invalid explicit version: $bump (expected vX.Y.Z)" >&2
      exit 1
    fi
    ;;
  *) echo "Invalid bump: $bump" >&2; exit 1 ;;
esac

if git rev-parse -q --verify "refs/tags/$new" >/dev/null; then
  echo "Tag $new already exists." >&2
  exit 1
fi

if [[ -z "$message" ]]; then
  message="Release $new"
fi

echo "Latest tag : $latest"
echo "Next tag   : $new"
echo "Branch     : $branch"
echo "Message    : $message"
echo

# --- optional pre-flight -----------------------------------------------------
if [[ -f composer.json ]]; then
  run composer validate --no-check-publish
fi

if [[ $tests -eq 1 && -x vendor/bin/phpunit ]]; then
  run vendor/bin/phpunit
fi

# --- tag, push ---------------------------------------------------------------
run git tag -a "$new" -m "$message"

if [[ $push -eq 1 ]]; then
  run git push origin "$branch"
  run git push origin "$new"
else
  echo "Skipping push (--no-push). Push manually with: git push origin $branch $new"
fi

# --- optional Packagist refresh ---------------------------------------------
if [[ $push -eq 1 && $dry_run -eq 0 && $packagist -eq 1 ]]; then
  repo="${PACKAGIST_REPOSITORY:-$REPO_URL_DEFAULT}"
  user="${PACKAGIST_USERNAME:-}"
  token="${PACKAGIST_API_TOKEN:-}"

  if [[ -z "$token" && -t 0 ]]; then
    echo
    read -r -p "Trigger a Packagist update now? [Y/n] " answer
    case "${answer:-Y}" in
      [yY]|[yY][eE][sS])
        if [[ -z "$user" ]]; then
          read -r -p "Packagist username [hakhant]: " user
          user="${user:-hakhant21}"
        fi
        read -r -s -p "Packagist API token (hidden, Enter to skip): " token
        echo
        ;;
      *)
        token=""
        ;;
    esac
  fi

  if [[ -n "$token" ]]; then
    echo "Requesting Packagist update for $repo ..."
    if curl -fsS -X POST \
      "https://packagist.org/api/update-package?username=${user:-hakhant21}&apiToken=${token}" \
      -H "Content-Type: application/json" \
      -d "{\"repository\":\"${repo}\"}" >/dev/null; then
      echo "Packagist update requested."
    else
      echo "Packagist request failed; update the package manually at https://packagist.org/packages/hakhant/laravel-ai-context"
    fi
  else
    echo "Skipping the Packagist API call (no token). Packagist still picks up the pushed tag automatically."
  fi
fi

echo
echo "Released $new."
echo "Packagist will normally pick up the tag within a minute."
echo "If not, click 'Update' at https://packagist.org/packages/hakhant/laravel-ai-context"
