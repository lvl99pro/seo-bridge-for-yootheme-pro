#!/usr/bin/env bash
# Joomla checks for SEO Bridge against the page-builder sandbox (no SEO extension: standalone).
#   1. article 2 rendered through the "seobridge1" article template;
#   2. article "seo-bridge-layout", whose own builder layout holds the SEO element. Its layout
#      renders inside the component, before com_content sets the title: proves the deferred write.
#   3. the core schema.org graph: bridge image on WebPage and Article, absolute URLs, no
#      duplicate nodes; an article's own "Full article image" wins over the bridge image.
#   4. a Schema element (Event) merged into the core graph, linked to its WebPage; with the core
#      schema.org plugin off, printed as the bridge's own graph;
#   5. the element's "no structured data" switch: head unchanged, no ld+json and no RDFa on the page;
#   6. a Meta Description typed on the article wins over the element's description.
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
	docker exec "$container" php "/tmp/$1" "${@:2}" | sed -n 's/.*\(article=[0-9]*\).*/\1/p'
}

template_id="$(fixture setup-joomla.php)"
layout_id="$(fixture setup-joomla-layout.php)"

"$root/bin/check_head.py" joomla-template "$base&id=${template_id#article=}" "Bridge: " "Spike teaser" \
	"Bridge: SEO Bridge spike article" "joomla_black.png" || rc=1
"$root/bin/check_head.py" joomla-page-layout "$base&id=${layout_id#article=}" "Layout: " "Static article description" \
	"Layout: SEO Bridge layout article" "maple.jpg" || rc=1

schema() {
	"$root/bin/check_schema.py" "$@" || rc=1
}

# Sets (or clears, with "") the "Full article image" of an article, as an editor would.
full_image() {
	docker exec "$container" php -r '
		require "/var/www/html/configuration.php";
		$c = new JConfig(); $db = new mysqli($c->host, $c->user, $c->password, $c->db);
		$id = (int) $argv[1]; $image = $argv[2];
		$row = $db->query("SELECT images FROM {$c->dbprefix}content WHERE id = $id")->fetch_row();
		$images = json_decode($row[0] ?: "{}", true) ?: [];
		$images["image_fulltext"] = $image;
		$json = json_encode($images);
		$stmt = $db->prepare("UPDATE {$c->dbprefix}content SET images = ? WHERE id = ?");
		$stmt->bind_param("si", $json, $id);
		$stmt->execute();
	' "$1" "$2"
	# The core content plugin caches article schema for "cachetime" minutes (even with site caching
	# off). An editor's save goes through Joomla; this direct DB edit does not, so drop that cache.
	docker exec "$container" rm -rf /var/www/html/administrator/cache/schemaorg /var/www/html/cache/schemaorg
}

# Sets (or clears, with "") the article's own Meta Description, as an editor would.
metadesc() {
	docker exec "$container" php -r '
		require "/var/www/html/configuration.php";
		$c = new JConfig(); $db = new mysqli($c->host, $c->user, $c->password, $c->db);
		$id = (int) $argv[1]; $desc = $argv[2];
		$stmt = $db->prepare("UPDATE {$c->dbprefix}content SET metadesc = ? WHERE id = ?");
		$stmt->bind_param("si", $desc, $id);
		$stmt->execute();
	' "$1" "$2"
}

# A Meta Description typed on the article wins over the element (head and og:description); the
# element's title still applies.
metadesc "${template_id#article=}" "Description written by hand."
"$root/bin/check_head.py" joomla-own-description "$base&id=${template_id#article=}" "Bridge: " "Description written by hand." \
	"Bridge: SEO Bridge spike article" "joomla_black.png" || rc=1
metadesc "${template_id#article=}" ""

# Known starting state: no "Full article image" (also clears the schema cache).
full_image "${template_id#article=}" ""
# The template holds a builder Breadcrumbs element; Joomla core prints no BreadcrumbList, so the
# element's RDFa one is kept (exactly one).
schema joomla-template-schema "$base&id=${template_id#article=}" joomla_black.png joomla_black.png 1
# Schema element (Event, name bound to the article title), merged into the core graph.
schema joomla-event "$base&id=${template_id#article=}" - - --event "SEO Bridge spike article" --product "Bridge test mug" --business "Bridge test bakery" --video "Bridge test video"
schema joomla-page-layout-schema "$base&id=${layout_id#article=}" maple.jpg maple.jpg

full_image "${template_id#article=}" "images/headers/raindrops.jpg"
schema joomla-article-image-wins "$base&id=${template_id#article=}" joomla_black.png raindrops.jpg
full_image "${template_id#article=}" ""

# Core schema.org plugin off: nobody builds a graph, so the bridge prints the Event itself.
schemaorg_plugin() {
	docker exec "$container" php -r '
		require "/var/www/html/configuration.php";
		$c = new JConfig(); $db = new mysqli($c->host, $c->user, $c->password, $c->db);
		$on = (int) $argv[1];
		$stmt = $db->prepare("UPDATE {$c->dbprefix}extensions SET enabled = ? WHERE type = \"plugin\" AND folder = \"system\" AND element = \"schemaorg\"");
		$stmt->bind_param("i", $on);
		$stmt->execute();
	' "$1"
}
trap 'schemaorg_plugin 1; metadesc "${template_id#article=}" ""' EXIT
schemaorg_plugin 0
schema joomla-event-standalone "$base&id=${template_id#article=}" - - --event "SEO Bridge spike article" --product "Bridge test mug" --business "Bridge test bakery" --video "Bridge test video"
schemaorg_plugin 1

fixture setup-joomla.php no-schema >/dev/null
"$root/bin/check_head.py" joomla-no-schema "$base&id=${template_id#article=}" "Bridge: " "Spike teaser" \
	"Bridge: SEO Bridge spike article" "joomla_black.png" || rc=1
"$root/bin/check_schema.py" joomla-no-schema-json-ld "$base&id=${template_id#article=}" absent || rc=1
fixture setup-joomla.php >/dev/null

echo "event=seo_bridge.matrix host=joomla overall_rc=$rc"
exit "$rc"
