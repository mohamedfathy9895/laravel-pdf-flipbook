#!/bin/sh
# Runs every test of the viewer: types, Node and three browsers, side by
# side. Run from the root of the repository. The installed packages are kept
# until package-lock.json changes. Extra options go to Playwright:
# docker/test-viewer.sh --project=firefox -g zoom
set -u
cache=${XDG_CACHE_HOME:-$HOME/.cache}/flipbook-kit-viewer
modules=$cache/$(cksum <packages/viewer/package-lock.json | tr ' ' -)
copy=$(mktemp -d)
logs=$(mktemp -d)
tar -c -C packages/viewer --exclude=./node_modules --exclude=./dist . | tar -x -C "$copy"
in_node() { docker compose run --rm -T -v "$copy:/viewer" -v "$modules:/viewer/node_modules" viewer "$@"; }
if [ ! -f "$modules/.done" ]; then
    rm -rf "$cache"; mkdir -p "$modules"
    in_node npm ci --no-audit --no-fund && touch "$modules/.done" || exit 1
fi
in_node node build.mjs || exit 1
in_node npx tsc --noEmit >"$logs/types" 2>&1 & types=$!
in_node npm test >"$logs/node" 2>&1 & node=$!
in_node npx playwright test "$@"; failed=$?
wait $node && grep -E '^ℹ (pass|fail)' "$logs/node" || { failed=1; cat "$logs/node"; }
wait $types || { failed=1; cat "$logs/types"; }
rm -r "$logs" "$copy"
exit $failed
