#!/usr/bin/env bash
# WordPress host matrix for SEO Bridge: Rank Math, Yoast, AIOSEO, SEOPress, The SEO Framework and no
# SEO plugin, against the page-builder sandbox. Needs: dist/ built (bin/build.sh) and deployed, the five SEO
# plugins installed.
#
# For each host it proves, on post 540 (template "seobridge1"):
#   1. bridge values reach the head (title/description carry the fixture's "Bridge: " prefix);
#   2. the bridge image beats the host's automatic image (static image bound, not the featured one);
#   3. values the user set by hand on the post in the SEO plugin win over the bridge;
#   4. on page "seo-bridge-page" (its own builder layout, no template, no image of its own), the
#      element in the page layout feeds the head and its image is added.
# With Yoast, Rank Math and AIOSEO it also checks their JSON-LD graph (bin/check_schema.py): the page's
# primary image and the article image follow og:image (bridge image, or the hand-set one).
# Finally, with the element's "no structured data" switch on, the head keeps the bridge values and
# the page prints no ld+json block and no RDFa at all.
# Breadcrumbs: the post template holds a builder Breadcrumbs element (RDFa), and "sample-page" (no
# builder layout) shows the theme's site breadcrumbs (JSON-LD), switched on for the run. Each page
# must describe exactly one BreadcrumbList: the SEO plugin's when it has one, else the theme's.
# The post template also holds four Schema elements: one valid Event, Product, LocalBusiness and VideoObject per host.
# With The SEO Framework it also checks a category archive and a static front page (term and home page
# values typed in TSF win).
# Leaves the sandbox as found: fixture restored, test meta removed, Yoast active.
#
# Usage: dev/run-wp-matrix.sh [<sandbox-dir>]   (default: ../page-builder/sandbox)
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
sandbox="${1:-$root/../page-builder/sandbox}"
url="http://localhost:8080/static-test-post-14/"
page_url="http://localhost:8080/seo-bridge-page/"
plain_url="http://localhost:8080/sample-page/" # no builder layout: theme templates and breadcrumbs
featured="test-image-6.jpg" # attachment 526, the post's featured image
static="test-image-5.jpg"   # first other image in the library (proof-static-image.php)
title_yoast="Bridge: Static test post 14 - YOOtheme Lab"
title_core="Bridge: Static test post 14 &#8211; YOOtheme Lab"
rc=0

cd "$sandbox"

# Runs WP-CLI in the sandbox. A failed command aborts the run with an error event: a silently
# skipped step (plugin switch, fixture) would make later checks pass or fail for the wrong reason.
wp() {
	local err out rc=0
	err="$(mktemp)"
	# 512M: the shared sandbox loads many plugins (both SEO plugins at once during a switch) and
	# WP-CLI's default 128M runs out.
	out="$(docker compose run --rm -T -v "$root/dev/fixtures:/fx:ro" wp-cli php -d memory_limit=512M /usr/local/bin/wp "$@" 2>"$err")" || rc=$?
	if ((rc != 0)); then
		echo "event=seo_bridge.matrix_error rc=$rc cmd='wp $1 $2' stderr='$(grep -v '^Warning' "$err" | tail -n 1)'" >&2
	fi
	rm -f "$err"
	[[ -z "$out" ]] || printf '%s\n' "$out" | grep -v '^Warning' || true
	return "$rc"
}

check() {
	"$root/bin/check_head.py" "$@" || rc=1
}

# JSON-LD check, only where an SEO plugin prints a graph. Args: <label> <url> <page-img> <article-img>
schema() {
	# No page image to check: no SEO plugin, SEOPress free (no WebPage/Article nodes), The SEO
	# Framework (its WebPage node carries no image, no Article node).
	[[ "$host" == standalone || "$host" == seopress || "$host" == tsf ]] && return 0
	"$root/bin/check_schema.py" "$@" || rc=1
}

seo_plugins=(wordpress-seo seo-by-rank-math all-in-one-seo-pack wp-seopress autodescription)

use_host() {
	local want=""
	case "$1" in
	yoast) want=wordpress-seo ;;
	rankmath) want=seo-by-rank-math ;;
	aioseo) want=all-in-one-seo-pack ;;
	seopress) want=wp-seopress ;;
	tsf) want=autodescription ;;
	esac
	[[ -z "$want" ]] || want="$want "

	# The sandbox is shared: another session may switch plugins at the same moment. Try twice.
	# --skip-plugins: with SEOPress active, `wp plugin list` prints nothing (exit 0).
	local active="" attempt
	for attempt in 1 2; do
		wp plugin deactivate "${seo_plugins[@]}" >/dev/null
		[[ -z "$want" ]] || wp plugin activate "${want% }" >/dev/null
		active="$(wp plugin list --status=active --field=name --skip-plugins --skip-themes | grep -E '^(wordpress-seo|seo-by-rank-math|all-in-one-seo-pack|wp-seopress|autodescription)$' | tr '\n' ' ' || true)"
		[[ "$active" == "$want" ]] && break
		echo "event=seo_bridge.matrix_retry host=$1 attempt=$attempt active_seo_plugins='$active'" >&2
	done
	if [[ "$active" != "$want" ]]; then
		echo "event=seo_bridge.matrix_error host=$1 active_seo_plugins='$active'" >&2
		exit 1
	fi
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
	aioseo)
		wp eval-file /fx/aioseo-explicit.php on "http://localhost:8080/wp-content/uploads/2026/12/$featured"
		;;
	seopress)
		wp post meta update 540 _seopress_titles_title "Custom title %%sep%% %%sitetitle%%"
		wp post meta update 540 _seopress_titles_desc "Description written by hand."
		wp post meta update 540 _seopress_social_fb_img "http://localhost:8080/wp-content/uploads/2026/12/$featured"
		wp post meta update 540 _seopress_social_fb_img_attachment_id 526
		;;
	tsf)
		wp post meta update 540 _genesis_title "Custom title"
		wp post meta update 540 _genesis_description "Description written by hand."
		wp post meta update 540 _social_image_url "http://localhost:8080/wp-content/uploads/2026/12/$featured"
		wp post meta update 540 _social_image_id 526
		;;
	esac >/dev/null
}

clear_explicit() {
	# One call; delete_post_meta() is a no-op for absent keys (wp post meta delete errors on them).
	# shellcheck disable=SC2016 # PHP code: $key must reach PHP unexpanded
	wp eval 'foreach (["rank_math_title", "rank_math_description", "rank_math_facebook_image_id",
		"rank_math_facebook_image", "_yoast_wpseo_title", "_yoast_wpseo_metadesc",
		"_yoast_wpseo_opengraph-image-id", "_yoast_wpseo_opengraph-image", "_seopress_titles_title",
		"_seopress_titles_desc", "_seopress_social_fb_img", "_seopress_social_fb_img_attachment_id",
		"_genesis_title", "_genesis_description", "_social_image_url", "_social_image_id"] as $key) {
		delete_post_meta(540, $key);
	}' >/dev/null
	wp eval-file /fx/aioseo-explicit.php off >/dev/null
}

wp eval-file /fx/setup-wp-page.php >/dev/null
# A run that died before its EXIT trap can leave the archive template or the static front page behind.
wp eval-file /fx/setup-wp-archive-front.php archive off >/dev/null
wp eval-file /fx/setup-wp-archive-front.php front off >/dev/null
wp eval-file /fx/theme-breadcrumbs.php on >/dev/null
# Leave the sandbox as found even when a step aborts: fixture, theme setting, Yoast active.
# shellcheck disable=SC2329 # invoked by the EXIT trap below
restore() {
	wp eval-file /fx/theme-breadcrumbs.php off >/dev/null || true
	wp eval-file /fx/setup-wp-archive-front.php archive off >/dev/null || true
	wp eval-file /fx/setup-wp-archive-front.php front off >/dev/null || true
	wp eval-file /fx/rankmath-local.php off >/dev/null || true
	wp eval-file /fx/setup-wp.php >/dev/null || true
	clear_explicit || true
	wp plugin deactivate seo-by-rank-math all-in-one-seo-pack wp-seopress autodescription >/dev/null || true
	wp plugin activate wordpress-seo >/dev/null || true
}
trap restore EXIT

# Breadcrumb count, JSON-LD and RDFa together, on every host (no JSON-LD expectations otherwise).
breadcrumbs() {
	"$root/bin/check_schema.py" "$1" "$2" - - 1 || rc=1
}

for host in rankmath yoast aioseo seopress tsf standalone; do
	use_host "$host"
	title="$title_yoast"
	[[ "$host" == standalone ]] && title="$title_core"

	wp eval-file /fx/setup-wp.php >/dev/null
	check "$host" "$url" "Bridge: " "Bridge: Spike excerpt" "$title" "$featured"
	# Schema elements (Event, name bound to the post title; Product, LocalBusiness and Video, static): merged into the host graph, linked to
	# its page node; with no SEO plugin, printed as the bridge's own graph.
	"$root/bin/check_schema.py" "$host-event" "$url" - - --event "Static test post 14" --product "Bridge test mug" --business "Bridge test bakery" --video "Bridge test video" || rc=1
	if [[ "$host" == rankmath ]]; then
		# Live dedup: Rank Math Local SEO describes the same business (a subtype outside our list,
		# typed [Florist, Organization]) -> only its node; under another name ours stays.
		wp eval-file /fx/rankmath-local.php on "Bridge test bakery" Florist >/dev/null
		"$root/bin/check_schema.py" rankmath-local-dedup "$url" - - --host-business "Bridge test bakery" || rc=1
		wp eval-file /fx/rankmath-local.php on "Another shop" Florist >/dev/null
		"$root/bin/check_schema.py" rankmath-local-other-name "$url" - - --business "Bridge test bakery" || rc=1
		wp eval-file /fx/rankmath-local.php off >/dev/null
	fi
	breadcrumbs "$host-breadcrumbs-element" "$url"
	breadcrumbs "$host-breadcrumbs-theme" "$plain_url"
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

# The SEO Framework on a category archive and a static front page: the bridge feeds description and
# image (archives keep TSF's own title), and what was typed in TSF for the term or the home page wins.
use_host tsf
cat_url="http://localhost:8080/category/uncategorized/"
home_url="http://localhost:8080/"
wp eval-file /fx/setup-wp-archive-front.php archive on >/dev/null
check tsf-archive "$cat_url" "Category: Uncategorized" "Archive description typed" "Category: Uncategorized - YOOtheme Lab" "$static"
wp eval-file /fx/setup-wp-archive-front.php archive own >/dev/null
check tsf-archive-own "$cat_url" "Category: Uncategorized" "Term description written by hand." "Category: Uncategorized - YOOtheme Lab" "$static"
wp eval-file /fx/setup-wp-archive-front.php archive off >/dev/null
wp eval-file /fx/setup-wp-archive-front.php front on >/dev/null
check tsf-front "$home_url" "Page: " "Static page description" "Page: Bridge page fixture" "$static"
wp eval-file /fx/setup-wp-archive-front.php front own >/dev/null
check tsf-front-own "$home_url" "Page: " "Home description written by hand." "Page: Bridge page fixture" "$static"
wp eval-file /fx/setup-wp-archive-front.php front off >/dev/null

echo "event=seo_bridge.matrix overall_rc=$rc"
exit "$rc"
