#!/usr/bin/env python3
"""Asserts the JSON-LD graph of a page rendered with SEO Bridge.

Usage: check_schema.py <label> <url> <webpage-image-suffix> <article-image-suffix>
       check_schema.py <label> <url> absent

"absent" asserts the page prints no ld+json block at all (the "no structured data" switch).

Pass "-" as a suffix to skip that check. Checks:
- every ld+json block parses; no two nodes share an @id; at most one WebPage and one Article;
- every image / thumbnailUrl / primaryImageOfPage.url is absolute (http/https);
- WebPage.primaryImageOfPage and Article.image end with the given suffixes. Both may be a URL,
  an inline ImageObject or an {"@id": ...} reference to an ImageObject node (Yoast, Rank Math).
Prints one structured line; exit 1 on failure.
"""

from __future__ import annotations

import json
import re
import sys
import urllib.request
from collections import Counter

BLOCK = re.compile(
    r'<script[^>]*type="application/ld\+json"[^>]*>(.*?)</script>', re.DOTALL
)
PAGE_TYPES = {"WebPage", "ItemPage", "CollectionPage"}
ARTICLE_TYPES = {"Article", "BlogPosting", "NewsArticle"}


def types(node: dict) -> set[str]:
    value = node.get("@type", [])
    return set(value if isinstance(value, list) else [value])


def nodes_of(url: str) -> list[dict]:
    with urllib.request.urlopen(url, timeout=30) as response:
        html = response.read().decode("utf-8", "replace")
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


def main() -> int:
    label, url = sys.argv[1:3]
    if sys.argv[3:4] == ["absent"]:
        with urllib.request.urlopen(url, timeout=30) as response:
            blocks = BLOCK.findall(response.read().decode("utf-8", "replace"))
        result = "pass" if not blocks else "fail"
        print(
            f"event=seo_bridge.schema_check label={label} result={result} ld_json_blocks={len(blocks)}"
        )
        return 0 if not blocks else 1

    page_suffix, article_suffix = sys.argv[3:5]
    nodes = nodes_of(url)
    failures = []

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

    by_id = {n["@id"]: n for n in nodes if isinstance(n.get("@id"), str)}
    for node in nodes:
        if types(node) & {"ImageObject"}:
            for key in ("url", "contentUrl"):
                value = node.get(key)
                if isinstance(value, str) and not value.startswith(
                    ("http://", "https://")
                ):
                    failures.append(f"relative_url={value!r}")

    if page_suffix != "-":
        primary = image_of(pages[0].get("primaryImageOfPage"), by_id) if pages else ""
        if not primary.endswith(page_suffix):
            failures.append(f"webpage_image={primary!r}")
    if article_suffix != "-":
        image = image_of(articles[0].get("image"), by_id) if articles else ""
        if not image.endswith(article_suffix):
            failures.append(f"article_image={image!r}")

    result = "pass" if not failures else "fail"
    print(
        f"event=seo_bridge.schema_check label={label} result={result} nodes={len(nodes)} "
        + " ".join(failures)
    )
    return 0 if not failures else 1


if __name__ == "__main__":
    sys.exit(main())
