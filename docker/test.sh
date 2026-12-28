#!/bin/sh
# Runs every PHP test: once without a database, and on each of the four
# supported databases, side by side. "limited" is a PHP that may not start
# programs, as on many shared hosts. Run from the root of the repository.
# The code is copied first: reading it from a Windows drive is four times slower.
# The copy of vendor/ is kept until the installed packages change.
# Extra options go to PHPUnit: docker/test.sh --filter Limits
set -u
docker compose up -d --wait --quiet-pull mysql mariadb pgsql >/dev/null 2>&1 || { echo 'The test databases did not start.'; exit 1; }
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
}
FLIPBOOK_TEST_DB=sqlite
run none unit,integration "$@" &
for database in sqlite mysql mariadb pgsql; do run "$database" feature "$@" & done
{
    docker compose run --rm -T -v "$copy:/copy:ro" -v "$vendor:/packages:ro" php sh -c "$in_copy" php \
        -d disable_functions=proc_open,exec,shell_exec,system,passthru,popen vendor/bin/phpunit --colors=never \
        --do-not-cache-result --testsuite feature --group no-programs "$@" >"$logs/limited" 2>&1
    echo $? >"$logs/limited.code"
} &
wait
failed=0
for name in none sqlite mysql mariadb pgsql limited; do
    if [ "$(cat "$logs/$name.code")" = 0 ]; then
        echo "$name: $(grep -E '^(OK|No tests)|^Tests:' "$logs/$name")"
    else
        failed=1; echo "$name: FAILED"; cat "$logs/$name"
    fi
done
rm -r "$logs" "$copy"
exit $failed
