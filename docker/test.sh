#!/bin/sh
# Runs every PHP test: once without a database, and on each of the four
# supported databases, side by side. Run from the root of the repository.
# Extra options go to PHPUnit: docker/test.sh --filter Limits
set -u
docker compose up -d --wait --quiet-pull mysql mariadb pgsql >/dev/null 2>&1 || { echo 'The test databases did not start.'; exit 1; }
logs=$(mktemp -d)
run() {
    name=$1; suite=$2; shift 2
    FLIPBOOK_TEST_DB=$name docker compose run --rm -T php timeout 240 vendor/bin/phpunit --colors=never \
        --do-not-cache-result --testsuite "$suite" "$@" >"$logs/$name" 2>&1
    echo $? >"$logs/$name.code"
}
FLIPBOOK_TEST_DB=sqlite
run none unit,integration "$@" &
for database in sqlite mysql mariadb pgsql; do run "$database" feature "$@" & done
wait
failed=0
for name in none sqlite mysql mariadb pgsql; do
    if [ "$(cat "$logs/$name.code")" = 0 ]; then
        echo "$name: $(grep -E '^(OK|No tests)|^Tests:' "$logs/$name")"
    else
        failed=1; echo "$name: FAILED"; cat "$logs/$name"
    fi
done
rm -r "$logs"
exit $failed
