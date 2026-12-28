# Used by the other scripts for the viewer. Builds it in a copy ($copy), because
# a Windows drive is slow. The installed packages are kept until
# package-lock.json changes.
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
