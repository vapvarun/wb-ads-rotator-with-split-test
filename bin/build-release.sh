#!/usr/bin/env bash
# bin/build-release.sh - the portfolio's standard release-build name.
#
# The release build is `npm run release` (scripts/build-release.mjs): hooks
# gate, RTL + minified assets, .pot, then the zip from .distignore with its
# completeness checks. This wrapper only runs it from the plugin root, so the
# standard name and the real command never drift apart.
#
# Usage: bash bin/build-release.sh [extra args for build-release.mjs]
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
exec npm run release -- "$@"
