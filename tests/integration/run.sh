#!/bin/sh
set -eu
cd "$(dirname "$0")"
python3 ../../scripts/package.py
sh ../package.sh ../../dist/html-templates-lite.zip
project="htl-integration-$$"
compose() {
    docker compose --env-file /dev/null -p "$project" -f compose.yaml "$@"
}
trap 'compose down --volumes' EXIT
compose run --rm cli
