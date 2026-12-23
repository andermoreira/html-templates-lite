#!/bin/sh
set -eu
zipfile="$1"
unzip -tq "$zipfile"
files=$(unzip -Z1 "$zipfile")
for file in html-templates-lite.php uninstall.php includes/class-htl-renderer.php assets/admin.js languages/html-templates-lite-pt_BR.mo readme.txt; do
    printf '%s\n' "$files" | grep -Fxq "html-templates-lite/$file"
done
if printf '%s\n' "$files" | grep -Ev '^html-templates-lite/((assets|includes|languages)/([a-zA-Z0-9._-]+\.(js|css|php|mo))?|html-templates-lite.php|uninstall.php|readme.txt)?$'; then
    echo 'Unexpected distribution files' >&2
    exit 1
fi
