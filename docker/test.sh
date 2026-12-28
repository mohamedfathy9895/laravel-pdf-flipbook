#!/bin/sh
# Runs every PHP test: once without a database, and on each of the four
# supported databases, side by side. "limited" is a PHP that may not start
# programs, as on many shared hosts. "http" and "s3" upload to a real web server
# with the JavaScript client, and keep the files there or on S3. Run from the root of the repository.
# The code is copied first: reading it from a Windows drive is four times slower.
# The copy of vendor/ is kept until the installed packages change.
# Extra options go to PHPUnit: docker/test.sh --filter Limits
set -u
docker compose up -d --wait --quiet-pull mysql mariadb pgsql >/dev/null 2>&1 || { echo 'The test servers did not start.'; exit 1; }
logs=$(mktemp -d)
copy=$(mktemp -d)
tar -c --exclude=./.git --exclude=./vendor . | tar -x -C "$copy"
cache=${XDG_CACHE_HOME:-$HOME/.cache}/flipbook-kit-tests
vendor=$cache/$(cat vendor/composer/installed.json vendor/composer/autoload_*.php | cksum | tr ' ' -)
if [ ! -d "$vendor" ]; then
    rm -rf "$cache"
    mkdir -p "$vendor.new"
    tar -c -C vendor . | tar -x -C "$vendor.new" && mv "$vendor.new" "$vendor" || exit 1
fi
in_copy='cp -r /copy /work && cp -r /packages /work/vendor && cd /work && exec timeout 240 php "$@"'
run() {
    name=$1; suite=$2; shift 2
    FLIPBOOK_TEST_DB=$name docker compose run --rm -T -v "$copy:/copy:ro" -v "$vendor:/packages:ro" php sh -c "$in_copy" php vendor/bin/phpunit --colors=never \
        --do-not-cache-result --testsuite "$suite" "$@" >"$logs/$name" 2>&1
    echo $? >"$logs/$name.code"
    date +%s >"$logs/$name.end"
}
site() {
    name=$1; shift
    # The storage starts empty.
    [ $name = http ] || docker compose up -d --wait --quiet-pull --force-recreate s3 >/dev/null 2>&1
    docker compose run --rm -T -v "$copy:/copy:ro" -v "$vendor:/packages:ro" "$@" php sh -c 'cp -r /copy /work && cp -r /packages /work/vendor && cd /work && exec timeout 240 node --test --test-reporter=spec tests/js/' >"$logs/$name" 2>&1
    echo $? >"$logs/$name.code"
    date +%s >"$logs/$name.end"
}
FLIPBOOK_TEST_DB=sqlite
start=$(date +%s)
# Not PHPUnit, so left out when options are given.
if [ $# = 0 ]; then
    site http & site s3 -e S3_ENDPOINT=http://s3:7070 &
fi
run none unit,integration "$@" &
for database in sqlite mysql mariadb pgsql; do run "$database" feature "$@" & done
{
    docker compose run --rm -T -v "$copy:/copy:ro" -v "$vendor:/packages:ro" php sh -c "$in_copy" php \
        -d disable_functions=proc_open,exec,shell_exec,system,passthru,popen vendor/bin/phpunit --colors=never \
        --do-not-cache-result --testsuite feature --group no-programs "$@" >"$logs/limited" 2>&1
    echo $? >"$logs/limited.code"
    date +%s >"$logs/limited.end"
} &
wait
failed=0
[ $# = 0 ] && extra='http s3' || extra=
for name in none sqlite mysql mariadb pgsql limited $extra; do
    if [ "$(cat "$logs/$name.code")" = 0 ]; then
        echo "$name: $(grep -E '^(OK|No tests)|^Tests:|(pass|skipped) [0-9]' "$logs/$name" | tr '\n' ' ')($(($(cat "$logs/$name.end") - start)) s)"
    else
        failed=1; echo "$name: FAILED"; cat "$logs/$name"
    fi
done
rm -r "$logs" "$copy"
exit $failed
