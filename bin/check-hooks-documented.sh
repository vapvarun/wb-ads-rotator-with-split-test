#!/usr/bin/env bash
# Gate: wbam_ hooks must have a docblock summary + one @param per argument,
# audit/manifest.json's hooks inventory must match the source, and the
# generated block of docs/website/developer-guide/010-hooks-and-filters.md
# must be what bin/generate-hooks-reference.php writes today.
#
# Wired into: composer verify / verify-no-test (Free), bin/verify.sh and
# bin/release-gate.sh (Pro), so the pre-push hook runs it.
set -uo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

status=0
php bin/check-hooks-documented.php || status=1

if ! php bin/generate-hooks-reference.php --check > /dev/null 2>&1; then
	echo "STALE HOOKS REFERENCE: docs/website/developer-guide/010-hooks-and-filters.md or audit/manifest.json"
	echo "  does not match the hook docblocks in the code. Run:"
	echo "    php bin/generate-hooks-reference.php"
	echo "  then commit the regenerated files."
	status=1
fi

exit "$status"
