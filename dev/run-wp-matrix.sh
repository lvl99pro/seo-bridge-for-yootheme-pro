#!/usr/bin/env bash
# WordPress host matrix for SEO Bridge: Rank Math, Yoast and no SEO plugin, against the
# page-builder sandbox. Needs: dist/ built (bin/build.sh) and deployed, both SEO plugins installed.
#
# For each host it proves, on post 540 (template "seobridge1"):
#   1. bridge values reach the head (title/description carry the fixture's "Bridge: " prefix);
#   2. the bridge image beats the host's automatic image (static image bound, not the featured one);
#   3. values the user set by hand on the post in the SEO plugin win over the bridge;
#   4. on page "seo-bridge-page" (its own builder layout, no template, no image of its own), the
#      element in the page layout feeds the head and its image is added.
# With Yoast and Rank Math it also checks their JSON-LD graph (bin/check_schema.py): the page's
# primary image and the article image follow og:image (bridge image, or the hand-set one).
# Finally, with the element's "no structured data" switch on, the head keeps the bridge values and
# the page prints no ld+json block at all.
# Leaves the sandbox as found: fixture restored, test meta removed, Yoast active.
#
# Usage: dev/run-wp-matrix.sh [<sandbox-dir>]   (default: ../page-builder/sandbox)
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
sandbox="${1:-$root/../page-builder/sandbox}"
url="http://localhost:8080/static-test-post-14/"
page_url="http://localhost:8080/seo-bridge-page/"
featured="test-image-6.jpg" # attachment 526, the post's featured image
static="test-image-5.jpg"   # first other image in the library (proof-static-image.php)
title_yoast="Bridge: Static test post 14 - YOOtheme Lab"
title_core="Bridge: Static test post 14 &#8211; YOOtheme Lab"
rc=0

cd "$sandbox"

wp() {
	docker compose run --rm -T -v "$root/dev/fixtures:/fx:ro" wp-cli wp "$@" 2>/dev/null | grep -v '^Warning' || true
}

check() {
	"$root/bin/check_head.py" "$@" || rc=1
}

# JSON-LD check, only where an SEO plugin prints a graph. Args: <label> <url> <page-img> <article-img>
schema() {
	[[ "$host" == standalone ]] && return 0
	"$root/bin/check_schema.py" "$@" || rc=1
}

use_host() {
	case "$1" in
	rankmath) wp plugin deactivate wordpress-seo >/dev/null && wp plugin activate seo-by-rank-math >/dev/null ;;
	yoast) wp plugin deactivate seo-by-rank-math >/dev/null && wp plugin activate wordpress-seo >/dev/null ;;
	standalone) wp plugin deactivate seo-by-rank-math wordpress-seo >/dev/null ;;
	esac
}

# Post meta a user would set by hand in each plugin's post editor.
set_explicit() {
	case "$1" in
	rankmath)
		wp post meta update 540 rank_math_title "Custom title %sep% %sitename%"
		wp post meta update 540 rank_math_description "Description written by hand."
		wp post meta update 540 rank_math_facebook_image_id 526
		wp post meta update 540 rank_math_facebook_image "http://localhost:8080/wp-content/uploads/2026/12/$featured"
		;;
	yoast)
		wp post meta update 540 _yoast_wpseo_title "Custom title %%sep%% %%sitename%%"
		wp post meta update 540 _yoast_wpseo_metadesc "Description written by hand."
		wp post meta update 540 _yoast_wpseo_opengraph-image-id 526
		wp post meta update 540 _yoast_wpseo_opengraph-image "http://localhost:8080/wp-content/uploads/2026/12/$featured"
		;;
	esac >/dev/null
}

clear_explicit() {
	local key
	for key in rank_math_title rank_math_description rank_math_facebook_image_id rank_math_facebook_image \
		_yoast_wpseo_title _yoast_wpseo_metadesc _yoast_wpseo_opengraph-image-id _yoast_wpseo_opengraph-image; do
		wp post meta delete 540 "$key" >/dev/null
	done
}

wp eval-file /fx/setup-wp-page.php >/dev/null

for host in rankmath yoast standalone; do
	use_host "$host"
	title="$title_yoast"
	[[ "$host" == standalone ]] && title="$title_core"

	wp eval-file /fx/setup-wp.php >/dev/null
	check "$host" "$url" "Bridge: " "Bridge: Spike excerpt" "$title" "$featured"
	schema "$host-schema" "$url" "$featured" "$featured"

	wp eval-file /fx/proof-static-image.php >/dev/null
	check "$host-bridge-image" "$url" "Bridge: " "Bridge: Spike excerpt" "$title" "$static"
	schema "$host-bridge-image-schema" "$url" "$static" "$static"

	check "$host-page-layout" "$page_url" "Page: " "Static page description" "${title/Bridge: Static test post 14/Page: Bridge page fixture}" "$static"
	schema "$host-page-layout-schema" "$page_url" "$static" -

	if [[ "$host" != standalone ]]; then
		set_explicit "$host"
		check "$host-explicit-wins" "$url" "Custom title" "Description written by hand." \
			"Custom title - YOOtheme Lab" "$featured"
		schema "$host-explicit-wins-schema" "$url" "$featured" "$featured"
		clear_explicit
	fi

	wp eval-file /fx/setup-wp.php no-schema >/dev/null
	check "$host-no-schema" "$url" "Bridge: " "Bridge: Spike excerpt" "$title" "$featured"
	"$root/bin/check_schema.py" "$host-no-schema-json-ld" "$url" absent || rc=1
done

wp eval-file /fx/setup-wp.php >/dev/null
use_host yoast
echo "event=seo_bridge.matrix overall_rc=$rc"
exit "$rc"
