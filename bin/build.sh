#!/usr/bin/env bash
# Assembles installable plugin folders from the monorepo into dist/.
#   dist/wordpress/seo-bridge-for-yootheme-pro/  (WordPress plugin)
#   dist/joomla/plg_system_seobridge/            (Joomla system plugin)
# Both embed the shared core/ and yootheme/ module.
set -euo pipefail
cd "$(dirname "$0")/.."

log() { printf 'event=%s %s\n' "$1" "${2:-}"; }

rm -rf dist
wp=dist/wordpress/seo-bridge-for-yootheme-pro
jm=dist/joomla/plg_system_seobridge
mkdir -p "$wp" "$jm"

cp -R wordpress/. "$wp/"
cp -R joomla/plg_system_seobridge/. "$jm/"

for target in "$wp" "$jm"; do
  mkdir -p "$target/core"
  cp -R core/src "$target/core/"
  cp -R yootheme "$target/"
  cp LICENSE "$target/"
done

log build_done "wordpress=$wp joomla=$jm"
