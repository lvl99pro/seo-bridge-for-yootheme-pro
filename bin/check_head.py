#!/usr/bin/env python3
"""Asserts the SEO head of a page rendered with SEO Bridge.

Usage: check_head.py <label> <url> <title-prefix> <description-prefix> [<exact-title> [<image-suffix>]]

<exact-title>, when given and non-empty, must equal <title>: it proves the host kept its title template.
<image-suffix>, when given, must end og:image: it proves which image won.

Checks: <title>, meta description, og:title, og:description, absolute og:image that
returns HTTP 200, no duplicated tags. Prints one structured line; exit 1 on failure.
"""

from __future__ import annotations

import re
import sys
import urllib.request
from collections import Counter

TAG = re.compile(
    r'<meta (?:name|property)="(description|og:title|og:description|og:image)" content="([^"]*)"'
)


def fetch(url: str) -> str:
    with urllib.request.urlopen(url, timeout=30) as response:
        return response.read().decode("utf-8", "replace")


def status(url: str) -> int:
    try:
        with urllib.request.urlopen(url, timeout=30) as response:
            return response.status
    except Exception:  # noqa: BLE001 - any failure means the image is unusable
        return 0


def main() -> int:
    label, url, title, description = sys.argv[1:5]
    exact_title = sys.argv[5] if len(sys.argv) > 5 and sys.argv[5] else None
    image_suffix = sys.argv[6] if len(sys.argv) > 6 else ""
    head = fetch(url).split("</head>", 1)[0]
    found = TAG.findall(head)
    tags = dict(found)
    page_title = (re.findall(r"<title>(.*?)</title>", head) or [""])[0]
    duplicates = [k for k, n in Counter(k for k, _ in found).items() if n > 1]
    image = tags.get("og:image", "")

    failures = []
    if not page_title.startswith(title) or (
        exact_title is not None and page_title != exact_title
    ):
        failures.append(f"title={page_title!r}")
    for key in ("description", "og:description"):
        if not tags.get(key, "").startswith(description):
            failures.append(f"{key}={tags.get(key)!r}")
    if tags.get("og:title") is None or not tags["og:title"].startswith(title):
        failures.append(f"og:title={tags.get('og:title')!r}")
    if (
        not image.startswith(("http://", "https://"))
        or not image.endswith(image_suffix)
        or status(image) != 200
    ):
        failures.append(f"og:image={image!r}")
    if duplicates:
        failures.append(f"duplicates={duplicates}")

    result = "pass" if not failures else "fail"
    print(f"event=seo_bridge.check label={label} result={result} " + " ".join(failures))
    return 0 if not failures else 1


if __name__ == "__main__":
    sys.exit(main())
