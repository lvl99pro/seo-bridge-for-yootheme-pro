#!/usr/bin/env bash
# Assembles installable plugin folders from the monorepo into dist/, then the release zips.
#   dist/wordpress/seo-bridge-for-yootheme-pro/  (WordPress plugin)
#   dist/joomla/plg_system_seobridge/            (Joomla system plugin)
#   dist/seo-bridge-wordpress-<version>.zip      (folder seo-bridge-for-yootheme-pro/ inside)
#   dist/seo-bridge-joomla-<version>.zip         (manifest at the zip root, as Joomla expects)
#   dist/SHA256SUMS
# Both embed the shared core/ and yootheme/ module. The version comes from the WordPress plugin
# header and must match the Joomla manifest.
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

version="$(sed -n 's/^ \* Version: *//p' wordpress/seo-bridge-for-yootheme-pro.php)"
jversion="$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' joomla/plg_system_seobridge/seobridge.xml)"
if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ || "$version" != "$jversion" ]]; then
  echo "event=build_error reason=version_mismatch wordpress='$version' joomla='$jversion'" >&2
  exit 2
fi

# Sorted entries and a fixed timestamp: the same source gives the same zip bytes. The timestamp is
# the last commit's (SOURCE_DATE_EPOCH convention), not a constant: an update must carry newer
# mtimes than the files it replaces, or an opcache that revalidates by mtime keeps the old code
# (some extractors, like WordPress's PclZip fallback, restore the zip's mtimes).
epoch="${SOURCE_DATE_EPOCH:-$(git log -1 --format=%ct)}"
if [[ ! "$epoch" =~ ^[0-9]+$ ]]; then
  echo "event=build_error reason=no_source_date_epoch" >&2
  exit 2
fi
find dist/wordpress dist/joomla -exec touch -h -d "@$epoch" {} +
(cd dist/wordpress && find seo-bridge-for-yootheme-pro -print | LC_ALL=C sort | zip -qX "../seo-bridge-wordpress-$version.zip" -@)
(cd "$jm" && find . -mindepth 1 -printf '%P\n' | LC_ALL=C sort | zip -qX "../../seo-bridge-joomla-$version.zip" -@)
(cd dist && sha256sum seo-bridge-*-"$version".zip >SHA256SUMS)

log build_done "version=$version wordpress=$wp joomla=$jm zips=dist/seo-bridge-{wordpress,joomla}-$version.zip"
