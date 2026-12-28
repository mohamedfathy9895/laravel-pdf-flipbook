# Used by the other scripts for the PHP package. Puts the code into $code and the
# installed packages into $vendor, because reading them from a Windows drive is
# many times slower. The packages are kept until they change.
code=$(mktemp -d)
tar -c --exclude=./.git --exclude=./vendor --exclude=./packages . | tar -x -C "$code"
php_cache=${XDG_CACHE_HOME:-$HOME/.cache}/flipbook-kit-tests
vendor=$php_cache/$(cat vendor/composer/installed.json vendor/composer/autoload_*.php | cksum | tr ' ' -)
if [ ! -d "$vendor" ]; then
    mkdir -p "$vendor.$$"
    tar -c -C vendor . | tar -x -C "$vendor.$$" || exit 1
    # Another script may have been faster.
    mv -T "$vendor.$$" "$vendor" 2>/dev/null || rm -rf "$vendor.$$"
    find "$php_cache" -mindepth 1 -maxdepth 1 -mtime +1 ! -path "$vendor*" -exec rm -rf {} +
fi
in_work='cp -r /copy /work && cp -r /packages /work/vendor && cd /work'
