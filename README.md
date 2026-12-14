# SEO Bridge for YOOtheme Pro

Open-source bridge (MIT) between YOOtheme Pro and the SEO plugin your site already
uses. It feeds that plugin with values it cannot see in a YOOtheme site: dynamic-template fields
as title, description and social image. It does **not** replace your SEO plugin.

**Status:** 0.4.0 — [released](https://github.com/lvl99pro/seo-bridge-for-yootheme-pro/releases/tag/v0.4.0). It has been tested on WordPress
(Yoast, Rank Math, All in One SEO, SEOPress, The SEO Framework, no SEO plugin) and Joomla (core schema.org on and off) with YOOtheme Pro 5.0.58.
The log of every step is in [docs/spike-phase0.md](docs/spike-phase0.md); the changes are in
[CHANGELOG.md](CHANGELOG.md).

The SEO Framework needs 5.0 or later. Other SEO plugins (Slim SEO, SmartCrawl, Squirrly) are detected and left alone: the bridge then
prints no head tags of its own, so nothing is duplicated; the Schema element still outputs its
structured data.

## Install

- **WordPress:** Plugins → Add New → Upload Plugin → `seo-bridge-wordpress-<version>.zip`, then
  activate it.
- **Joomla:** System → Install → Extensions → upload `seo-bridge-joomla-<version>.zip`, then enable
  **System - SEO Bridge for YOOtheme Pro** in the plugin manager.

Check the download against `SHA256SUMS` (`sha256sum -c SHA256SUMS`). Requirements: PHP 8.3+ and
YOOtheme Pro 5.0.53 or later.

**Security floor.** YOOtheme Pro 5.0.0–5.0.52 have an unauthenticated remote code execution in
the image handler (CVE-2026-102785, CVSS 10). The bridge turns builder image paths into URLs
through that code, so on those versions it stays off: no element, no head tags, no structured
data. Administrators who may update the theme (WordPress) or manage extensions (Joomla) see a
notice, and the log gets `event=seo_bridge.unsupported_yootheme level=WARN`. Update YOOtheme Pro
first; the bridge turns itself back on.
Plan: [`../docs/research/2026-12-10-seo-bridge-plan.md`](../docs/research/2026-12-10-seo-bridge-plan.md).

## Use

1. In the YOOtheme builder, add the **SEO** element (group *Yoolab*, last in the element list) to a template or a page layout.
   It renders nothing on the page.
2. Type values, or map them to content: first pick a source in **Advanced → Dynamic Content**
   (e.g. *Page*, or the template's post/article); then each field offers **Dynamic**.
3. Optional: tick **Structured data → Remove all structured data** to print no JSON-LD on that
   page (the SEO plugin's included).
4. For an event, a product, a business or a video page, add the **Schema** element (group
   *Yoolab*), pick the type (*Event*, *Product*, *Local business* or *Video*) and map its fields.
   It joins the SEO plugin's JSON-LD graph; with a required field empty it outputs nothing (Event:
   name, start date, location; Product: name, price, currency; Local business: name, street or
   city; Video: name, upload date, thumbnail — taken from YouTube for YouTube links). Opening
   hours are typed one group per line, e.g. `Mo-Fr 09:00-18:00`, `Su closed`.
5. Your SEO plugin keeps rendering the head. When it already describes the breadcrumbs, the
   theme's own breadcrumb schema (site breadcrumbs, Breadcrumbs element) steps aside; the visible
   trail stays. A value you wrote by hand on a post in that
   plugin always wins; otherwise the element's values replace the plugin's automatic ones.
   Joomla (no SEO extension) follows the same rule: a Meta Description set on the article, its
   category or its menu item, and a Browser Page Title set on its menu item, win over the element.
6. WordPress: **Tools → SEO Bridge** lists the templates and builder pages that hold the
   elements, what each one sets and which value wins with your SEO plugin, with links into the
   builder. The post editor shows a **SEO Bridge** box naming the template (matched the way the
   theme matches it) or layout that feeds that post.
   Joomla: the same help is the **How it works** tab of *System - SEO Bridge for YOOtheme Pro*
   (System → Plugins), and the article editor has a **SEO Bridge** tab naming the template or
   layout that feeds that article.

## Layout

| Path | What |
|---|---|
| `core/` | CMS-agnostic PHP: page data, JSON-LD graph rules (also meant for the static exporter) |
| `yootheme/` | YOOtheme module: the invisible "SEO" and "Schema" builder elements |
| `wordpress/` | WordPress plugin adapter (Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework, standalone) |
| `joomla/plg_system_seobridge/` | Joomla system plugin adapter (standalone head + core schema.org graph) |
| `bin/build.sh` | assembles the plugins and the reproducible release zips + `SHA256SUMS` into `dist/` |
| `bin/check_head.py` | end-to-end head assertions against a running site |
| `bin/check_schema.py` | end-to-end JSON-LD assertions (no duplicates, absolute image URLs, expected primary image) |
| `bin/check_deps_age.py` | refuses a `composer.lock` with any package younger than 7 days |
| `dev/fixtures/` | sandbox fixtures (templates, own-layout page/article, image proof) |
| `dev/run-wp-matrix.sh`, `dev/run-joomla-matrix.sh` | end-to-end checks of every host on the sandbox |
| `dev/clean-install.sh`, `dev/clean-install/` | installs the release zips on a disposable WordPress + Joomla (ports 8180/8190) and smoke-tests them |
| `dev/stubs/` | PHPStan stubs for the YOOtheme and Joomla symbols the bridge calls |
| `tests/` | PHPUnit tests (CMS-agnostic core) |

## Build and check

```bash
bin/build.sh                 # dist/seo-bridge-{wordpress,joomla}-<version>.zip + SHA256SUMS
dev/clean-install.sh         # install the zips on a fresh, disposable WP + Joomla and smoke-test
dev/run-wp-matrix.sh         # every WordPress host on the shared sandbox
dev/run-joomla-matrix.sh     # Joomla, core schema.org on and off
```

## Development

Dev tools come from Composer (`composer install`; they are not shipped in `dist/`). Versions
are pinned and `bin/check_deps_age.py` refuses any package younger than 7 days.

```bash
composer test       # PHPUnit
composer analyse    # PHPStan, level max, PHP 8.3 target
pre-commit install  # gitleaks, dependency age, PHPUnit and PHPStan before every commit
```

## License

MIT (see [LICENSE](LICENSE)). Security reports: [SECURITY.md](SECURITY.md).

---

Independent project, not affiliated with or endorsed by YOOtheme GmbH. YOOtheme and YOOtheme Pro
are trademarks of YOOtheme GmbH.
