#!/usr/bin/env python3
"""Asserts the JSON-LD graph of a page rendered with SEO Bridge.

Usage: check_schema.py <label> <url> <webpage-image-suffix> <article-image-suffix> [<breadcrumbs>]
                       [--event <name>] [--product <name>] [--business <name>] [--video <name>]
                       [--host-business <name>]
       check_schema.py <label> <url> absent

--event asserts exactly one Event named <name>, valid for Google's Event rich result: ISO 8601
startDate with an offset, a Place with an address or a VirtualLocation with a URL, absolute image
URLs, and mainEntityOfPage pointing at the page node when the graph has one.
--product asserts exactly one Product named <name> with an Offer carrying a numeric price (dot
decimal) and an ISO 4217 currency, absolute image/offer URLs and the same mainEntityOfPage link.
--business asserts exactly one bridge business node (@id ending in #localbusiness) named <name>,
with a street or a city, an absolute url, well-formed opening hours and geo, and the same link.
--host-business asserts the host plugin describes the business named <name> (exactly one node with
that name, not ours) and the bridge business node was dropped as a duplicate.
--video asserts exactly one VideoObject named <name> with an absolute thumbnail, an ISO 8601
uploadDate with an offset, a contentUrl or an embedUrl, a well-formed duration and the same link.

"absent" asserts the page prints no ld+json block and no schema.org RDFa at all (the "no structured
data" switch). <breadcrumbs> asserts how many BreadcrumbList the page describes, JSON-LD and RDFa
together (without it: at most one).

Pass "-" as a suffix to skip that check. Checks:
- every ld+json block parses; no two nodes share an @id; at most one WebPage and one Article;
- every image / thumbnailUrl / primaryImageOfPage.url is absolute (http/https);
- WebPage.primaryImageOfPage (else WebPage.image) and Article.image end with the given suffixes. Both may be a URL,
  an inline ImageObject or an {"@id": ...} reference to an ImageObject node (Yoast, Rank Math).
Prints one structured line; exit 1 on failure.
"""

from __future__ import annotations

import json
import re
import sys
import urllib.request
from collections import Counter

RDFA_VOCAB = re.compile(r'vocab="https?://schema\.org/?"')
RDFA_BREADCRUMBS = re.compile(r'typeof="BreadcrumbList"')
BLOCK = re.compile(
    r'<script[^>]*type="application/ld\+json"[^>]*>(.*?)</script>', re.DOTALL
)
PAGE_TYPES = {"WebPage", "ItemPage", "CollectionPage"}
ARTICLE_TYPES = {"Article", "BlogPosting", "NewsArticle"}


def types(node: dict) -> set[str]:
    value = node.get("@type", [])
    return set(value if isinstance(value, list) else [value])


def fetch(url: str) -> str:
    with urllib.request.urlopen(url, timeout=30) as response:
        return response.read().decode("utf-8", "replace")


def as_list(value: object) -> list:
    """A schema.org value that may be one item or a list (The SEO Framework unwraps single-item lists)."""
    if value is None:
        return []
    return value if isinstance(value, list) else [value]


def nodes_of(html: str) -> list[dict]:
    found: list[dict] = []
    for block in BLOCK.findall(html):
        data = json.loads(block)
        graph = data.get("@graph", [data]) if isinstance(data, dict) else data
        found.extend(n for n in graph if isinstance(n, dict))
    return found


def image_urls(node: dict) -> list[str]:
    urls = [node[k] for k in ("image", "thumbnailUrl") if isinstance(node.get(k), str)]
    primary = node.get("primaryImageOfPage")
    if isinstance(primary, dict) and isinstance(primary.get("url"), str):
        urls.append(primary["url"])
    return urls


def walk(value: object) -> list[dict]:
    """Every dict inside a JSON value, depth first."""
    found: list[dict] = []
    if isinstance(value, dict):
        found.append(value)
        for item in value.values():
            found += walk(item)
    elif isinstance(value, list):
        for item in value:
            found += walk(item)
    return found


def image_of(value: object, by_id: dict[str, dict]) -> str:
    """URL behind an image value: a string, an ImageObject, a reference, or a list of those."""
    if isinstance(value, list):
        return image_of(value[0], by_id) if value else ""
    if isinstance(value, str):
        return value
    if not isinstance(value, dict):
        return ""
    if set(value) == {"@id"}:
        value = by_id.get(value["@id"], {})
    return str(value.get("url") or value.get("contentUrl") or "")


ISO_WITH_OFFSET = re.compile(r"^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$")


def event_failures(nodes: list[dict], pages: list[dict], name: str) -> list[str]:
    events = [n for n in nodes if "Event" in types(n)]
    if len(events) != 1 or events[0].get("name") != name:
        return [f"events={[e.get('name') for e in events]!r} expected={name!r}"]
    event, failures = events[0], []
    if not ISO_WITH_OFFSET.match(str(event.get("startDate", ""))):
        failures.append(f"event_start={event.get('startDate')!r}")
    locations = event.get("location")
    locations = locations if isinstance(locations, list) else [locations]
    for loc in locations:
        if not isinstance(loc, dict):
            failures.append("event_location=missing")
        elif loc.get("@type") == "Place":
            address = loc.get("address") or {}
            if not (address.get("streetAddress") or address.get("addressLocality")):
                failures.append("event_address=missing")
        elif not str(loc.get("url", "")).startswith(("http://", "https://")):
            failures.append(f"event_online_url={loc.get('url')!r}")
    for image in as_list(event.get("image")):
        if not str(image).startswith(("http://", "https://")):
            failures.append(f"event_image={image!r}")
    if pages and (event.get("mainEntityOfPage") or {}).get("@id") != pages[0].get(
        "@id"
    ):
        failures.append(f"event_main_entity={event.get('mainEntityOfPage')!r}")
    return failures


PRICE = re.compile(r"^\d+(\.\d+)?$")


def product_failures(nodes: list[dict], pages: list[dict], name: str) -> list[str]:
    products = [n for n in nodes if "Product" in types(n)]
    if len(products) != 1 or products[0].get("name") != name:
        return [f"products={[p.get('name') for p in products]!r} expected={name!r}"]
    product, failures = products[0], []
    offer = product.get("offers")
    if not isinstance(offer, dict) or offer.get("@type") != "Offer":
        return [f"product_offer={offer!r}"]
    if not PRICE.match(str(offer.get("price", ""))):
        failures.append(f"product_price={offer.get('price')!r}")
    if not re.match(r"^[A-Z]{3}$", str(offer.get("priceCurrency", ""))):
        failures.append(f"product_currency={offer.get('priceCurrency')!r}")
    for value in [*as_list(product.get("image")), offer.get("url", "")]:
        if not str(value).startswith(("http://", "https://")):
            failures.append(f"product_url={value!r}")
    if pages and (product.get("mainEntityOfPage") or {}).get("@id") != pages[0].get(
        "@id"
    ):
        failures.append(f"product_main_entity={product.get('mainEntityOfPage')!r}")
    return failures


def host_business_failures(nodes: list[dict], name: str) -> list[str]:
    named = [n for n in nodes if str(n.get("name", "")).strip().lower() == name.lower()]
    ours = [n for n in named if str(n.get("@id", "")).endswith("#localbusiness")]
    if len(named) != 1 or ours:
        return [f"host_business={[(n.get('@type'), n.get('@id')) for n in named]!r}"]
    return []


HHMM = re.compile(r"^([01]\d|2[0-3]):[0-5]\d$")


def business_failures(nodes: list[dict], pages: list[dict], name: str) -> list[str]:
    found = [n for n in nodes if str(n.get("@id", "")).endswith("#localbusiness")]
    if len(found) != 1 or found[0].get("name") != name:
        return [f"businesses={[b.get('name') for b in found]!r} expected={name!r}"]
    business, failures = found[0], []
    address = business.get("address") or {}
    if not (address.get("streetAddress") or address.get("addressLocality")):
        failures.append("business_address=missing")
    if not str(business.get("url", "")).startswith(("http://", "https://")):
        failures.append(f"business_url={business.get('url')!r}")
    for spec in business.get("openingHoursSpecification", []):
        if not (
            spec.get("dayOfWeek")
            and HHMM.match(str(spec.get("opens")))
            and HHMM.match(str(spec.get("closes")))
        ):
            failures.append(f"business_hours={spec!r}")
    # Rank Math writes the coordinates as strings; schema.org reads numeric text as a number.
    geo = business.get("geo")
    if geo is not None and not all(
        re.match(r"^-?\d{1,3}\.\d{5,}$", str(geo.get(k, "")))
        for k in ("latitude", "longitude")
    ):
        failures.append(f"business_geo={geo!r}")
    if pages and (business.get("mainEntityOfPage") or {}).get("@id") != pages[0].get(
        "@id"
    ):
        failures.append(f"business_main_entity={business.get('mainEntityOfPage')!r}")
    return failures


def video_failures(nodes: list[dict], pages: list[dict], name: str) -> list[str]:
    videos = [n for n in nodes if "VideoObject" in types(n)]
    if len(videos) != 1 or videos[0].get("name") != name:
        return [f"videos={[v.get('name') for v in videos]!r} expected={name!r}"]
    video, failures = videos[0], []
    thumbs = as_list(video.get("thumbnailUrl"))
    if not thumbs or not all(
        str(t).startswith(("http://", "https://")) for t in thumbs
    ):
        failures.append(f"video_thumbnail={thumbs!r}")
    if not ISO_WITH_OFFSET.match(str(video.get("uploadDate", ""))):
        failures.append(f"video_upload_date={video.get('uploadDate')!r}")
    if not (video.get("contentUrl") or video.get("embedUrl")):
        failures.append("video_source=missing")
    duration = video.get("duration")
    if duration is not None and not re.match(
        r"^PT(\d+H)?(\d+M)?(\d+S)?$", str(duration)
    ):
        failures.append(f"video_duration={duration!r}")
    if pages and (video.get("mainEntityOfPage") or {}).get("@id") != pages[0].get(
        "@id"
    ):
        failures.append(f"video_main_entity={video.get('mainEntityOfPage')!r}")
    return failures


def option(name: str) -> str | None:
    if name not in sys.argv:
        return None
    i = sys.argv.index(name)
    value = sys.argv[i + 1]
    del sys.argv[i : i + 2]
    return value


def main() -> int:
    event_name = option("--event")
    product_name = option("--product")
    business_name = option("--business")
    video_name = option("--video")
    host_business = option("--host-business")
    label, url = sys.argv[1:3]
    html = fetch(url)
    if sys.argv[3:4] == ["absent"]:
        blocks = len(BLOCK.findall(html))
        rdfa = len(RDFA_VOCAB.findall(html))
        ok = blocks == 0 and rdfa == 0
        print(
            f"event=seo_bridge.schema_check label={label} result={'pass' if ok else 'fail'} "
            f"ld_json_blocks={blocks} rdfa_vocab={rdfa}"
        )
        return 0 if ok else 1

    page_suffix, article_suffix = sys.argv[3:5]
    expected_breadcrumbs = int(sys.argv[5]) if len(sys.argv) > 5 else None
    nodes = nodes_of(html)
    failures = []

    # Nested nodes count too: The SEO Framework puts its BreadcrumbList inside WebPage.
    breadcrumbs = sum(1 for n in walk(nodes) if "BreadcrumbList" in types(n))
    breadcrumbs += len(RDFA_BREADCRUMBS.findall(html))
    if expected_breadcrumbs is None and breadcrumbs > 1:
        failures.append(f"duplicate_breadcrumbs={breadcrumbs}")
    if expected_breadcrumbs is not None and breadcrumbs != expected_breadcrumbs:
        failures.append(f"breadcrumbs={breadcrumbs} expected={expected_breadcrumbs}")

    ids = Counter(n["@id"] for n in nodes if "@id" in n)
    if dup := [i for i, c in ids.items() if c > 1]:
        failures.append(f"duplicate_ids={dup}")

    pages = [n for n in nodes if types(n) & PAGE_TYPES]
    articles = [n for n in nodes if types(n) & ARTICLE_TYPES]
    if len(pages) > 1 or len(articles) > 1:
        failures.append(f"pages={len(pages)} articles={len(articles)}")

    for node in nodes:
        for image in image_urls(node):
            if not image.startswith(("http://", "https://")):
                failures.append(f"relative_url={image!r}")

    # Nested objects count too: AIOSEO points primaryImageOfPage at an ImageObject inlined in
    # WebPage.image. Top-level nodes win over a nested copy with the same @id.
    by_id = {
        n["@id"]: n for n in walk(nodes) if len(n) > 1 and isinstance(n.get("@id"), str)
    }
    by_id.update({n["@id"]: n for n in nodes if isinstance(n.get("@id"), str)})
    for node in nodes:
        if types(node) & {"ImageObject"}:
            for key in ("url", "contentUrl"):
                value = node.get(key)
                if isinstance(value, str) and not value.startswith(
                    ("http://", "https://")
                ):
                    failures.append(f"relative_url={value!r}")

    if page_suffix != "-":
        # AIOSEO declares the page image as WebPage.image when it has no primaryImageOfPage.
        page = pages[0] if pages else {}
        primary = image_of(page.get("primaryImageOfPage") or page.get("image"), by_id)
        if not primary.endswith(page_suffix):
            failures.append(f"webpage_image={primary!r}")
    if article_suffix != "-":
        image = image_of(articles[0].get("image"), by_id) if articles else ""
        if not image.endswith(article_suffix):
            failures.append(f"article_image={image!r}")

    if event_name is not None:
        failures += event_failures(nodes, pages, event_name)
    if product_name is not None:
        failures += product_failures(nodes, pages, product_name)
    if business_name is not None:
        failures += business_failures(nodes, pages, business_name)
    if video_name is not None:
        failures += video_failures(nodes, pages, video_name)
    if host_business is not None:
        failures += host_business_failures(nodes, host_business)

    result = "pass" if not failures else "fail"
    print(
        f"event=seo_bridge.schema_check label={label} result={result} nodes={len(nodes)} "
        + " ".join(failures)
    )
    return 0 if not failures else 1


if __name__ == "__main__":
    sys.exit(main())
