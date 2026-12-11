#!/usr/bin/env bash
# Joomla checks for SEO Bridge against the page-builder sandbox (no SEO extension: standalone).
#   1. article 2 rendered through the "seobridge1" article template;
#   2. article "seo-bridge-layout", whose own builder layout holds the SEO element. Its layout
#      renders inside the component, before com_content sets the title: proves the deferred write.
# Needs: dist/ built (bin/build.sh) and deployed to plugins/system/seobridge.
#
# Usage: dev/run-joomla-matrix.sh [<joomla-container>]   (default: yootheme-lab-joomla-1)
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
container="${1:-yootheme-lab-joomla-1}"
base="http://127.0.0.1:8090/index.php?option=com_content&view=article&catid=2"
rc=0

fixture() {
	docker cp "$root/dev/fixtures/$1" "$container:/tmp/$1"
	docker exec "$container" php "/tmp/$1" | sed -n 's/.*\(article=[0-9]*\).*/\1/p'
}

template_id="$(fixture setup-joomla.php)"
layout_id="$(fixture setup-joomla-layout.php)"

"$root/bin/check_head.py" joomla-template "$base&id=${template_id#article=}" "Bridge: " "Spike teaser" \
	"Bridge: SEO Bridge spike article" "joomla_black.png" || rc=1
"$root/bin/check_head.py" joomla-page-layout "$base&id=${layout_id#article=}" "Layout: " "Static article description" \
	"Layout: SEO Bridge layout article" "maple.jpg" || rc=1

echo "event=seo_bridge.matrix host=joomla overall_rc=$rc"
exit "$rc"
