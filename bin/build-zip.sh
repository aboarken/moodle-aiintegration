#!/usr/bin/env bash
# Builds the installable plugin package from the committed files: dist/local_aiintegration-<release>.zip.
# The archive contains one folder, aiintegration/, as Moodle's plugin installer expects for a local plugin.
set -euo pipefail

cd "$(dirname "$0")/.."
release=$(sed -n "s/^\$plugin->release = '\(.*\)';/\1/p" version.php)
if [ -z "$release" ]; then
    echo "Could not read the release from version.php" >&2
    exit 1
fi
if [ -n "$(git status --porcelain)" ]; then
    echo "Warning: uncommitted changes are not included in the package." >&2
fi
mkdir -p dist
out="dist/local_aiintegration-$release.zip"
rm -f "$out"
# Files marked export-ignore in .gitattributes (CI configuration, this script, dist) are left out.
git archive --format=zip --prefix=aiintegration/ -o "$out" HEAD
echo "$out"
