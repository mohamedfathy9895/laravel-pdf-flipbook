# Three sites for packages/viewer/test/site: see docker/test-site.sh.
set -e
site() {
    name=$1; port=$2; shift 2
    (
        export SITE=/tmp/$name SITE_URL=http://php:$port PHP_CLI_SERVER_WORKERS=6 SITE_COMMANDS=1 "$@"
        mkdir -p "$SITE/public"; : >"$SITE/site.sqlite"
        for command in migrate assets; do php tests/Support/site.php $command; done
        if [ "$name" = s3 ]; then
            php tests/Support/site.php bucket
            php tests/Support/site.php cors "$SITE_URL"
        fi
        exec php -d upload_max_filesize=2M -d post_max_size=2M -d display_errors=0 -S 0.0.0.0:$port -t "$SITE/public" tests/Support/site.php
    ) &
}
site local 8123
site s3 8124 FLIPBOOK_DISK=s3 FLIPBOOK_UPLOADS_DISK=s3 FLIPBOOK_LINK_MINUTES=0.05
site bare 8125 FLIPBOOK_GHOSTSCRIPT= FLIPBOOK_PDFTOTEXT= FLIPBOOK_PDFINFO= FLIPBOOK_PDFTOPPM= FLIPBOOK_MAX_PAGES=20 FLIPBOOK_THEME=dark 'FLIPBOOK_EMBED_DOMAINS=friend.test, *.friend.test'
for port in 8123 8124 8125; do
    until php -r "exit(@fsockopen('127.0.0.1', $port) ? 0 : 1);"; do sleep 0.2; done
done
touch /tmp/ready
wait
