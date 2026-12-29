#!/bin/sh
# Makes demo/site: two sample magazines as PDFs, and a page that shows them. It
# can be put on any web server. Run it from the root of the repository.
#   sh docker/build-demo.sh          makes the folder
#   sh docker/build-demo.sh record   also records docs/images/flipbook.gif
set -u
. docker/viewer.sh
cp -r demo "$copy/demo" && rm -rf "$copy/demo/site"
in_node node demo/build.mjs && rm -rf demo/site && cp -r "$copy/demo/site" demo/site && echo 'demo/site is ready.'
code=$?
if [ $code = 0 ] && [ "${1:-}" = record ]; then
    in_node node demo/record.mjs && docker run --rm -v "$copy/demo/recorded:/r" jrottenberg/ffmpeg:7.1-alpine -v error -y -framerate 12.5 -i /r/frames/%04d.png \
        -vf 'scale=800:-1:flags=lanczos,split[a][b];[a]palettegen=max_colors=128:stats_mode=diff[p];[b][p]paletteuse=dither=none:diff_mode=rectangle' /r/flipbook.gif && mkdir -p docs/images && cp "$copy"/demo/recorded/*.gif docs/images/ && echo 'docs/images/flipbook.gif is new.'
    code=$?
fi
rm -r "$logs" "$copy"
exit $code
