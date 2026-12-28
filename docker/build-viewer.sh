#!/bin/sh
# Builds packages/viewer into resources/dist, which is part of the repository:
# people who install the package with Composer have no build tools. Run it from
# the root of the repository after every change in packages/viewer/src.
set -u
. docker/viewer.sh
rm -rf resources/dist && cp -r "$copy/dist" resources/dist && echo 'resources/dist is up to date.'
code=$?
rm -r "$logs" "$copy"
exit $code
