# SEO Bridge for YOOtheme Pro

Open-source bridge (GPL-2.0-or-later) between YOOtheme Pro and the SEO plugin your site already
uses. It feeds that plugin with values it cannot see in a YOOtheme site: dynamic-template fields
as title, description and social image. It does **not** replace your SEO plugin.

**Status:** phase 1 in progress (Yoast, Rank Math, standalone WordPress, standalone Joomla) —
see [docs/spike-phase0.md](docs/spike-phase0.md). Not for production.
Plan: [`../docs/research/2026-12-10-seo-bridge-plan.md`](../docs/research/2026-12-10-seo-bridge-plan.md).

## Use

1. In the YOOtheme builder, add the **SEO** element (group *System*) to a template or a page layout.
   It renders nothing on the page.
2. Type values, or map them to content: first pick a source in **Advanced → Dynamic Content**
   (e.g. *Page*, or the template's post/article); then each field offers **Dynamic**.
3. Optional: tick **Structured data → Remove all structured data** to print no JSON-LD on that
   page (the SEO plugin's included).
4. For an event, a product, a business or a video page, add the **Schema** element (group
   *System*), pick the type (*Event*, *Product*, *Local business* or *Video*) and map its fields.
   It joins the SEO plugin's JSON-LD graph; with a required field empty it outputs nothing (Event:
   name, start date, location; Product: name, price, currency; Local business: name, street or
   city; Video: name, upload date, thumbnail — taken from YouTube for YouTube links). Opening
   hours are typed one group per line, e.g. `Mo-Fr 09:00-18:00`, `Su closed`.
5. Your SEO plugin keeps rendering the head. When it already describes the breadcrumbs, the
   theme's own breadcrumb schema (site breadcrumbs, Breadcrumbs element) steps aside; the visible
   trail stays. A value you wrote by hand on a post in that
   plugin always wins; otherwise the element's values replace the plugin's automatic ones.

## Layout

| Path | What |
|---|---|
| `core/` | CMS-agnostic PHP: page data, JSON-LD graph rules (also meant for the static exporter) |
| `yootheme/` | YOOtheme module: the invisible "SEO" and "Schema" builder elements |
| `wordpress/` | WordPress plugin adapter (Yoast, Rank Math, standalone) |
| `joomla/plg_system_seobridge/` | Joomla system plugin adapter (standalone head + core schema.org graph) |
| `bin/build.sh` | assembles installable plugins into `dist/` |
| `bin/check_head.py` | end-to-end head assertions against a running site |
| `bin/check_schema.py` | end-to-end JSON-LD assertions (no duplicates, absolute image URLs, expected primary image) |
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
