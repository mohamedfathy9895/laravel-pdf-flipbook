#!/bin/sh
# Runs every test of the viewer: types, Node and three browsers, side by
# side. Run from the root of the repository. Extra options go to Playwright:
# docker/test-viewer.sh --project=firefox -g zoom
set -u
. docker/viewer.sh
in_node npx tsc --noEmit >"$logs/types" 2>&1 & types=$!
in_node npm test >"$logs/node" 2>&1 & node=$!
in_node npx playwright test "$@"; failed=$?
wait $node && grep -E '^ℹ (pass|fail)' "$logs/node" || { failed=1; cat "$logs/node"; }
wait $types || { failed=1; cat "$logs/types"; }
diff -rq "$copy/dist" resources/dist || { failed=1; echo 'resources/dist is old. Run: sh docker/build-viewer.sh'; }
rm -r "$logs" "$copy"
exit $failed
