#!/usr/bin/env bash
# The checks CLAUDE.md asks for before committing. Run from anywhere: tools/check.sh
set -euo pipefail
cd "$(dirname "$0")/.."
fail=0
while IFS= read -r f; do php -l "$f" >/dev/null || fail=1; done < <(git ls-files '*.php')
while IFS= read -r f; do node --check "$f" || fail=1; done < <(git ls-files '*.js' '*.cjs' '*.mjs')
while IFS= read -r f; do php -r 'json_decode(file_get_contents($argv[1])); exit(json_last_error() ? 1 : 0);' "$f" || { echo "Invalid JSON: $f"; fail=1; }; done < <(git ls-files '*.json')
header=$(sed -n 's/^ \* Version: *//p' starterwp-blocks.php)
constant=$(sed -n "s/^define('SWP_BLOCKS_VERSION', '\(.*\)');/\1/p" starterwp-blocks.php)
if [ -z "$header" ] || [ "$header" != "$constant" ]; then echo "Version header ($header) and SWP_BLOCKS_VERSION ($constant) differ"; fail=1; fi
[ "$fail" = 0 ] && echo "Checks passed (version $header)"
exit "$fail"
