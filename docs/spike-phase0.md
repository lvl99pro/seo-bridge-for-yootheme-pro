# Phase 0 spike — results (2026-12-10)

**Question:** can values mapped in a YOOtheme Pro dynamic template reach the page `<head>`?
On WordPress through Yoast, and on Joomla without any SEO extension?

**Answer: yes, on both CMSs.** The rendered head was checked with `bin/check_head.py` in all three
scenarios below.

## Setup

- **Sandbox:** `page-builder/sandbox` (WordPress 7.1.5 / PHP 8.4 on :8080, Joomla 6 on :8090),
  YOOtheme Pro **5.0.56**, cpuset 0-7.
- **Yoast SEO:** 29.0, published 2026-12-02 on WordPress.org (≥ 7 days before install).
- **Fixtures** (reproducible) in `dev/fixtures/`:
  - **WordPress:** post 540 gets an excerpt and a featured image, plus a `single-post` template.
  - **Joomla:** a plain article `seo-bridge-spike` (id 2), plus a `com_content.article` template.
- **SEO element bindings in each template:**
  - WordPress: Title ← `title`, Description ← `excerpt`, Image ← `featuredImage.url`
  - Joomla: Title ← `title`, Description ← `teaser`, Image ← `images.image_intro`

## How it works

| Piece | Mechanism |
|---|---|
| Element | `yootheme/elements/seo_bridge`: an invisible builder element. Its fields accept dynamic content through YOOtheme's own panel; its template renders no markup and passes the resolved props to `Collector`. |
| Module loading | WordPress: `after_setup_theme` → `YOOtheme\app()->load()`. Joomla: `onAfterInitialise` at `Priority::NORMAL`, after YOOtheme's `Priority::HIGH`. |
| WordPress timing | YOOtheme matches the template in `template_include` (priority 20) and stores it in config `app.template`; the layout renders later, inside `<body>`. At priority 999 the bridge renders **only the SEO node** (prerender transforms resolve the sources), before `wp_head`. |
| Joomla timing | `<head>` is compiled after the component and template render, so the element writes the document head while it renders. |
| Yoast | values handed over through `wpseo_title`, `wpseo_metadesc`, `wpseo_opengraph_*` and `wpseo_twitter_*`. Yoast still prints the head. |
| Standalone | prints `description`, `og:*` and `twitter:card` only when no SEO plugin is active. |

## Evidence

`bin/check_head.py` asserts:
- `<title>` and meta description;
- `og:title` and `og:description`;
- an absolute `og:image` that answers HTTP 200;
- no duplicated tags.

```
event=seo_bridge.check label=wp-yoast result=pass
event=seo_bridge.check label=wp-standalone result=pass
event=seo_bridge.check label=joomla-standalone result=pass
overall_rc=0
```

Same page with the bridge switched off, to show what the bridge adds:

| Field | WordPress: Yoast alone | WordPress: Yoast + bridge |
|---|---|---|
| `<title>` | Static test post 14 - YOOtheme Lab | Static test post 14 |
| description | *(absent)* | Spike excerpt: this teaser should become the meta description. |
| og:title | Static test post 14 - YOOtheme Lab | Static test post 14 |
| twitter:image | *(absent)* | http://localhost:8080/wp-content/uploads/2026/12/test-image-6.jpg |

| Field | Joomla: bridge off | Joomla: bridge on |
|---|---|---|
| description | *(absent)* | Spike teaser: this intro text should become the meta description. |
| og:title / og:description | *(absent)* | from title / teaser |
| og:image | *(absent)* | http://127.0.0.1:8090/images/joomla_black.png |

Lint: `php -l` on every PHP file, `shellcheck bin/build.sh`, `ruff check bin/check_head.py` — clean.

## Findings to carry into phase 1

1. **Title template.** The bridge replaced Yoast's whole title and dropped the " - Site name"
   suffix. Phase 1 must keep the host's title template. With Yoast, feed a replacement variable
   instead of the final string.
2. **Absolute image URLs differ per CMS.**
   - WordPress: `Url::to($path, [], $secure)` returns an absolute URL.
   - Joomla: the same call returns `http:/path`, because YOOtheme's base URL there has no host. The Joomla adapter now prefixes scheme, host and port itself.
3. **Builder pages are a different case from templates.** An article or post with its own builder
   layout never gets a template. The WordPress adapter already reads the SEO node from the post's
   own layout, but this was **not tested**. Joomla needs no special case, because the element writes
   the head at render time either way — also **not tested**.
4. **Where templates are stored.**
   - WordPress: option `yootheme`, key `templates` (not the theme mod).
   - Joomla: `#__extensions.custom_data` of `plg_system_yootheme`.
   - Fixtures must use these stores.
5. **The element renders twice on WordPress:** once early for the head and once in the body. The
   Collector keeps the first result, and the body render outputs nothing. The cost of the extra
   source query was not measured.
6. **Debug logging** is behind the constant `SEO_BRIDGE_DEBUG` (`event=seo_bridge.resolve …`).
   Failures are always logged as `event=seo_bridge.resolve_failed`.

## Not covered by this spike

- YOOtheme **5.1 beta** — only 5.0.56 was tested.
- Rank Math, the Joomla core schema.org plugins, JSON-LD merge.
- The builder UI: the element was created by fixture, not dragged in the editor. Whether the
  dynamic-content picker shows the new fields was not checked.
- No unit tests or PHPStan yet. Evidence is end-to-end only.

## Sandbox changes left in place

- **WordPress:**
  - Yoast 29.0 and SEO Bridge installed and active.
  - `SEO_BRIDGE_DEBUG` set in `wp-config.php`.
  - Template `seobridge1` added.
  - Post 540 edited (excerpt, thumbnail).
- **Joomla:**
  - Plugin installed and enabled.
  - Template `seobridge1` and article 2 added.
  - Article 1's introtext and images were overwritten by the first fixture run; its original content was not saved. Its title was restored.
