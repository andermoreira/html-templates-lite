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

# The plugin header, asset cache version and WordPress distribution must agree.
python3 - "$zipfile" <<'PY'
import re
import sys
from zipfile import ZipFile

with ZipFile(sys.argv[1]) as package:
    root = "html-templates-lite/"
    plugin = package.read(root + "html-templates-lite.php").decode()
    readme = package.read(root + "readme.txt").decode()
    version = re.search(r"^ \* Version:\s+(\d+\.\d+\.\d+)$", plugin, re.M)
    if not version:
        sys.exit("Missing plugin version")
    version = version.group(1)
    if (f"define( 'HTL_VERSION', '{version}' );" not in plugin
            or f"Stable tag: {version}" not in readme.splitlines()
            or f"= {version} =" not in readme.splitlines()):
        sys.exit("Inconsistent package versions")
    for path in re.findall(r"require_once HTL_PLUGIN_DIR \. '([^']+)'", plugin):
        if root + path not in package.namelist():
            sys.exit(f"Missing required plugin file: {path}")
PY
