#!/bin/sh
# Runs every PHP test: once without a database, and on each of the four
# supported databases, side by side. "limited" is a PHP that may not start
# programs, as on many shared hosts. "http" and "s3" upload to a real web server
# with the JavaScript client, and keep the files there or on S3. Run from the root of the repository.
# Extra options go to PHPUnit: docker/test.sh --filter Limits
set -u
docker compose up -d --wait --quiet-pull mysql mariadb pgsql >/dev/null 2>&1 || { echo 'The test servers did not start.'; exit 1; }
# The feature tests run in three parts, which need a database each. It may be there already.
for server in mysql mariadb; do
    docker compose exec -T $server $server -uroot -pflipbook -e 'CREATE DATABASE IF NOT EXISTS flipbook_2; CREATE DATABASE IF NOT EXISTS flipbook_3' >/dev/null 2>&1 &
done
docker compose exec -T pgsql sh -c 'createdb -U postgres flipbook_2; createdb -U postgres flipbook_3' >/dev/null 2>&1 &
wait
logs=$(mktemp -d)
. docker/php.sh
in_copy="$in_work"' && exec timeout 240 php "$@"'
run() {
    name=$1; database=$2; schema=$3; suite=$4; shift 4
    FLIPBOOK_TEST_DB=$database FLIPBOOK_TEST_SCHEMA=$schema docker compose run --rm -T $mounts php sh -c "$in_copy" php vendor/bin/phpunit --colors=never \
        --do-not-cache-result --testsuite "$suite" "$@" >"$logs/$name" 2>&1
    echo $? >"$logs/$name.code"
    date +%s >"$logs/$name.end"
}
site() {
    name=$1; shift
    # The storage starts empty.
    [ $name = http ] || docker compose up -d --wait --quiet-pull --force-recreate s3 >/dev/null 2>&1
    docker compose run --rm -T $mounts "$@" php sh -c "$in_work"' && exec timeout 240 node --test --test-reporter=spec tests/js/' >"$logs/$name" 2>&1
    echo $? >"$logs/$name.code"
    date +%s >"$logs/$name.end"
}
FLIPBOOK_TEST_DB=sqlite
start=$(date +%s)
# Not PHPUnit, so left out when options are given.
if [ $# = 0 ]; then
    site http & site s3 -e S3_ENDPOINT=http://s3:7070 &
fi
run none sqlite flipbook unit,integration "$@" &
for each in sqlite mysql mariadb pgsql; do
    run "$each" "$each" flipbook feature "$@" &
    run "$each-2" "$each" flipbook_2 processing "$@" &
    run "$each-3" "$each" flipbook_3 pages "$@" &
done
{
    docker compose run --rm -T $mounts php sh -c "$in_copy" php \
        -d disable_functions=proc_open,exec,shell_exec,system,passthru,popen vendor/bin/phpunit --colors=never \
        --do-not-cache-result --testsuite feature,pages,processing --group no-programs "$@" >"$logs/limited" 2>&1
    echo $? >"$logs/limited.code"
    date +%s >"$logs/limited.end"
} &
wait
failed=0
[ $# = 0 ] && extra='http s3' || extra=
for name in none sqlite sqlite-2 sqlite-3 mysql mysql-2 mysql-3 mariadb mariadb-2 mariadb-3 pgsql pgsql-2 pgsql-3 limited $extra; do
    if [ "$(cat "$logs/$name.code")" = 0 ]; then
        echo "$name: $(grep -E '^(OK|No tests)|^Tests:|(pass|skipped) [0-9]' "$logs/$name" | tr '\n' ' ')($(($(cat "$logs/$name.end") - start)) s)"
    else
        failed=1; echo "$name: FAILED"; cat "$logs/$name"
    fi
done
rm -r "$logs" "$code"
exit $failed
