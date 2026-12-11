# SEO Bridge for YOOtheme Pro

Open-source bridge (GPL-2.0-or-later) between YOOtheme Pro and the SEO plugin your site already
uses. It feeds that plugin with values it cannot see in a YOOtheme site: dynamic-template fields
as title, description and social image. It does **not** replace your SEO plugin.

**Status:** phase 1 in progress (Yoast, Rank Math, standalone WordPress, standalone Joomla) —
see [docs/spike-phase0.md](docs/spike-phase0.md). Not for production.
Plan: [`../docs/research/2026-12-10-seo-bridge-plan.md`](../docs/research/2026-12-10-seo-bridge-plan.md).

## Layout

| Path | What |
|---|---|
| `core/` | CMS-agnostic PHP (also meant for the static exporter) |
| `yootheme/` | YOOtheme module: the invisible "SEO" builder element |
| `wordpress/` | WordPress plugin adapter (Yoast, Rank Math, standalone) |
| `joomla/plg_system_seobridge/` | Joomla system plugin adapter (standalone) |
| `bin/build.sh` | assembles installable plugins into `dist/` |
| `bin/check_head.py` | end-to-end head assertions against a running site |
| `bin/check_deps_age.py` | refuses a `composer.lock` with any package younger than 7 days |
| `dev/fixtures/` | sandbox fixtures (templates, own-layout page/article, image proof) |
| `dev/run-wp-matrix.sh`, `dev/run-joomla-matrix.sh` | end-to-end checks of every host on the sandbox |
| `dev/stubs/` | PHPStan stubs for the YOOtheme and Joomla symbols the bridge calls |
| `tests/` | PHPUnit tests (CMS-agnostic core) |

## Build and check

```bash
bin/build.sh
bin/check_head.py <label> <url> "<expected title>" "<expected description prefix>"
```

## Development

Dev tools come from Composer (`composer install`; they are not shipped in `dist/`). Versions
are pinned and `bin/check_deps_age.py` refuses any package younger than 7 days.

```bash
composer test       # PHPUnit
composer analyse    # PHPStan, level max, PHP 8.1 target
pre-commit install  # gitleaks, dependency age, PHPUnit and PHPStan before every commit
```
