#!/usr/bin/env bash
# bin/local-ci.sh - local-CI gate for WB Ad Manager (Free).
#
# One entry point for every quality, correctness and journey check, in the
# same order as Pro's bin/local-ci.sh and the GitHub CI jobs. Runs from a fresh
# clone with no GitHub Actions.
#
# Usage:
#   bash bin/local-ci.sh                # all stages
#   bash bin/local-ci.sh --no-journeys  # skip the browser journeys
#   bash bin/local-ci.sh --quick        # PHP lint + standards checks only
#
# PHPUnit (stage 1.4) runs when WP_TESTS_DIR points at an installed WP test
# scaffold (bin/install-wp-tests.sh); set WBAM_RUN_PRO_TESTS=1 to add the Pro
# suite, as CI does. Without a scaffold the stage is skipped with a warning.
#
# Exit 0 = green; non-zero = at least one stage failed (its output is printed).
# Stage tags: 1.x static, 2.x standards, 3.x manifest, 4.x journeys.

set -uo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLUGIN_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
cd "$PLUGIN_DIR"

MODE="full"
SITE_URL="${LOCAL_CI_SITE_URL:-http://wp-ads.local}"

while [ $# -gt 0 ]; do
  case "$1" in
    --no-journeys) MODE="no-journeys" ;;
    --quick)       MODE="quick" ;;
    --site)        SITE_URL="$2"; shift ;;
    *) echo "Unknown flag: $1"; exit 2 ;;
  esac
  shift
done

FAILED=()
GREEN="\033[0;32m"; RED="\033[0;31m"; YELLOW="\033[0;33m"; DIM="\033[2m"; RESET="\033[0m"
LOG="$(mktemp -t wbam-local-ci.XXXXXX)"
trap 'rm -f "$LOG"' EXIT

step() { printf "${DIM}[%s]${RESET} %s\n" "$1" "${@:2}"; }
pass() { printf "${GREEN}ok${RESET}  %s\n" "$*"; }
fail() { printf "${RED}FAIL${RESET}  %s\n" "$*"; FAILED+=("$1"); }
warn() { printf "${YELLOW}!${RESET}  %s\n" "$*"; }

run_stage() {
  local tag="$1"; local label="$2"; shift 2
  step "$tag" "$label"
  if "$@" > "$LOG" 2>&1; then
    pass "$label"
  else
    fail "$tag $label"
    sed 's/^/    /' "$LOG"
  fi
}

echo "=== WB Ad Manager (Free) local-CI ==="
echo "Mode: $MODE  ·  Site: $SITE_URL"
echo ""

# 1.x - Static checks

step "1.1" "PHP lint"
PHP_LINT_FAILED=0
while IFS= read -r -d '' file; do
  if ! php -l "$file" > /dev/null 2>&1; then
    fail "1.1 PHP lint: $file"
    php -l "$file" 2>&1 | sed 's/^/    /'
    PHP_LINT_FAILED=1
  fi
done < <(find . -type f -name '*.php' \
          -not -path './vendor/*' -not -path './node_modules/*' \
          -not -path './build/*' -not -path './dist/*' -not -path './.git/*' \
          -print0)
[ "$PHP_LINT_FAILED" = "0" ] && pass "PHP lint clean"

if [ "$MODE" != "quick" ]; then
  if [ -x vendor/bin/phpcs ]; then
    run_stage "1.2" "WPCS (phpcs)" composer lint
  else
    warn "1.2 WPCS skipped - run 'composer install' first"
  fi

  if [ -x vendor/bin/phpstan ]; then
    run_stage "1.3" "PHPStan" composer phpstan
  else
    warn "1.3 PHPStan skipped - vendor/bin/phpstan not present"
  fi

  if [ -n "${WP_TESTS_DIR:-}" ] && [ -f "${WP_TESTS_DIR}/includes/functions.php" ]; then
    run_stage "1.4" "PHPUnit" vendor/bin/phpunit
  else
    warn "1.4 PHPUnit skipped - set WP_TESTS_DIR to an installed WP test scaffold"
  fi
fi

# 2.x - Standards (cheap, always run)

run_stage "2.1" "Hooks documented + reference current" bash bin/check-hooks-documented.sh
run_stage "2.2" "Journey book in step" php bin/check-journey-book.php

TIME_CHECK="$HOME/.claude/skills/wp-plugin-development/scripts/time-standard-check.php"
if [ -f "$TIME_CHECK" ]; then
  run_stage "2.3" "Time standard" php "$TIME_CHECK" .
else
  warn "2.3 Time standard skipped - $TIME_CHECK not found"
fi

if [ -f ../wb-ad-manager-pro/bin/architecture-checks.sh ]; then
  run_stage "2.4" "Architecture invariants (Free/Pro contract)" composer arch-checks
else
  warn "2.4 Architecture checks skipped - no sibling wb-ad-manager-pro checkout"
fi

# 3.x - Manifest

if [ "$MODE" != "quick" ]; then
  if [ -f audit/manifest.json ]; then
    if php -r 'exit( null === json_decode( file_get_contents( "audit/manifest.json" ) ) ? 1 : 0 );'; then
      pass "3.1 Manifest is valid JSON"
    else
      fail "3.1 Manifest JSON invalid"
    fi
  else
    warn "3.1 No audit/manifest.json - run /wp-plugin-onboard"
  fi
fi

# 4.x - Journeys (browser-dependent)

if [ "$MODE" = "full" ]; then
  if [ -d audit/journeys ] && [ -f bin/run-journeys.sh ]; then
    if curl -fsS "$SITE_URL" > /dev/null 2>&1; then
      run_stage "4.1" "Customer journeys (browser+REST+DB)" bash bin/run-journeys.sh --site "$SITE_URL"
    else
      warn "4.1 Journeys skipped - site $SITE_URL is not reachable"
    fi
  fi
fi

echo ""
echo "=== Summary ==="
if [ ${#FAILED[@]} -eq 0 ]; then
  printf "${GREEN}local-CI green${RESET}\n"
  exit 0
fi
printf "${RED}local-CI failed: %d stage(s)${RESET}\n" "${#FAILED[@]}"
for stage in "${FAILED[@]}"; do
  printf "  ${RED}FAIL${RESET} %s\n" "$stage"
done
exit 1
