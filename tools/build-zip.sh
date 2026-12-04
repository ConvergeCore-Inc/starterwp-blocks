#!/usr/bin/env bash
# Builds the installable plugin zip from the committed files: tools/build-zip.sh [output.zip]
# The zip holds one folder, starterwp-blocks/, without tests, tools or repository files (see .gitattributes).
set -euo pipefail
cd "$(dirname "$0")/.."
out="${1:-starterwp-blocks.zip}"
git archive --format=zip --prefix=starterwp-blocks/ --output="$out" HEAD
echo "Built $out"
