#!/usr/bin/env python3
"""Fails when any package in composer.lock was published less than N days ago (default 7).

Composer has no built-in release-age gate, so this runs as a pre-commit hook whenever
composer.lock changes. New releases are where hijacked or broken versions show up first.

Usage: check_deps_age.py [<composer.lock>] [--min-days N]
"""

from __future__ import annotations

import argparse
import json
import sys
from datetime import UTC, datetime, timedelta
from pathlib import Path


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("lock", nargs="?", default="composer.lock")
    parser.add_argument("--min-days", type=int, default=7)
    args = parser.parse_args()

    lock = json.loads(Path(args.lock).read_text(encoding="utf-8"))
    cutoff = datetime.now(UTC) - timedelta(days=args.min_days)
    too_new = []
    packages = lock.get("packages", []) + lock.get("packages-dev", [])

    for package in packages:
        published = datetime.fromisoformat(package["time"])
        if published.tzinfo is None:
            published = published.replace(tzinfo=UTC)
        if published > cutoff:
            too_new.append(
                f"{package['name']}@{package['version']}({published.date()})"
            )

    result = "pass" if not too_new else "fail"
    print(
        f"event=seo_bridge.deps_age result={result} packages={len(packages)} "
        f"min_days={args.min_days} " + " ".join(too_new)
    )
    return 0 if not too_new else 1


if __name__ == "__main__":
    sys.exit(main())
