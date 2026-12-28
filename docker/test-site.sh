#!/bin/sh
# Runs the pages of the Laravel package in three browsers, against three real
# sites: one with its files on its own disk, one with S3, and one whose server
# has neither Ghostscript nor Poppler. Run from the root of the repository, after
# docker/build-viewer.sh. Extra options go to Playwright, as in test-viewer.sh.
set -u
. docker/viewer.sh
. docker/php.sh
docker compose up -d --wait --quiet-pull --force-recreate s3-site >/dev/null 2>&1 || { echo 'The storage did not start.'; exit 1; }
# "php" is then the name of the site for the browsers.
site=$(docker compose run -d --rm -T --use-aliases -v "$code:/copy:ro" -v "$vendor:/packages:ro" -e S3_ENDPOINT=http://s3-site:7070 php sh -c "$in_work && exec sh tests/Support/serve.sh")
for try in $(seq 60); do
    docker exec "$site" test -e /tmp/ready && break
    [ "$try" = 60 ] && { docker logs "$site"; echo 'The sites did not start.'; exit 1; }
    sleep 0.5
done
in_node npx playwright test --config playwright.site.config.ts "$@"; failed=$?
[ $failed = 0 ] || docker logs "$site" 2>&1 | grep -vE ' (Accepted|Closing|\[(200|201|204|206|302)\])' | tail -40
docker stop -t 1 "$site" >/dev/null
docker compose rm -sf s3-site >/dev/null 2>&1
rm -r "$logs" "$copy" "$code"
exit $failed
