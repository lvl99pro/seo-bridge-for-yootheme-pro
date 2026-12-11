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

## Phase 1, step 1 — title template respected (2026-12-10)

**Rule now applied: what the user set explicitly in the host wins; the bridge fills gaps.**

| Host | Title | Description / image |
|---|---|---|
| Yoast | only the `%%title%%` variable is replaced (`wpseo_replacements`, current object only), so Yoast's separator, site name and per-post SEO title stay in charge | `wpseo_metadesc`, `wpseo_opengraph_desc`, `wpseo_opengraph_image` and `wpseo_twitter_image` are filled only when Yoast has no value |
| WordPress, no SEO plugin | `document_title_parts['title']` only; WordPress keeps its separator and site name | printed by the bridge |
| Joomla | the global "Site Name in Page Titles" setting is applied (`JPAGETITLE`), as Joomla's HtmlView does | written by the bridge |

**Evidence.** The fixtures bind the title with YOOtheme's `before` filter (`Bridge: `), so a
bridge-supplied title can be told apart from the host's default. `check_head.py` now takes the
exact expected `<title>`:

```
event=seo_bridge.check label=wp-yoast result=pass           # "Bridge: Static test post 14 - YOOtheme Lab"
event=seo_bridge.check label=wp-standalone result=pass      # "Bridge: Static test post 14 &#8211; YOOtheme Lab"
event=seo_bridge.check label=joomla-standalone result=pass  # "Bridge: SEO Bridge spike article"
overall_rc=0
```

**Explicit Yoast values win.** Post 540 was given a Yoast SEO title and a meta description by hand,
then fetched; the meta was removed afterwards:
- `<title>` = "Custom SEO title - YOOtheme Lab"
- description = "Description written by hand in Yoast."
- `og:title` and `og:description` follow the same values.

**Not tested:**
- Joomla with "Site Name in Page Titles" set to Before or After. The sandbox uses the default, None.
- A Joomla menu item with its own "Browser Page Title": the bridge currently overrides it.

## Phase 1, step 2 — Rank Math connector (2026-12-10)

**Result: Rank Math 1.0.283 receives title, description and image through its public hooks; the
same precedence rule now applies to Yoast.** Rank Math 1.0.284 was 2 days old, so 1.0.283
(2026-11-25) was installed to respect the 7-day dependency rule.

**One rule for every SEO plugin:**
1. A value the user wrote by hand on the post, in the SEO plugin, wins.
2. Otherwise the bridge value wins over the plugin's automatic fallbacks (excerpt, featured
   image, content image, default image). Binding the element in a YOOtheme template is itself an
   explicit choice.
3. The title keeps the plugin's template: only the title variable is replaced.

| | Rank Math | Yoast |
|---|---|---|
| Title | `rank_math/replacements`, `%title%` only, current object only | `wpseo_replacements`, `%%title%%` (unchanged) |
| Description | `rank_math/frontend/description` unless `rank_math_description`; og/twitter fall back to it | `wpseo_metadesc` unless `_yoast_wpseo_metadesc`; `wpseo_opengraph_desc` unless that or `_yoast_wpseo_opengraph-description` |
| Image | `rank_math/opengraph/{facebook,twitter}/add_images` unless `rank_math_{prefix}_image_id`; the prefix is read from the network object (`rank_math/opengraph/{network}`, priority 29) because `Image::$opengraph` is private | `wpseo_opengraph_image` + `_width/_height/_type` (taken from the attachment, so the tags match the new image) unless `_yoast_wpseo_opengraph-image(-id)`; `wpseo_add_opengraph_additional_images` adds the image when Yoast found none; `wpseo_twitter_image` unless `_yoast_wpseo_twitter-image(-id)` |

**Behaviour change for Yoast.** Step 1 only filled empty values, so Yoast's og:description
(the excerpt) and og:image (the featured image) beat the bridge. The new fixture exposed it.

**Evidence: `dev/run-wp-matrix.sh`** runs every WordPress host on post 540 and restores the
sandbox afterwards. The fixture now also prefixes the bound description with `Bridge: `, and
`check_head.py` takes an optional expected og:image suffix. `proof-static-image.php` binds
an image that is not the featured one, so the head shows which image won.

```
event=seo_bridge.check label=rankmath result=pass
event=seo_bridge.check label=rankmath-bridge-image result=pass
event=seo_bridge.check label=rankmath-explicit-wins result=pass
event=seo_bridge.check label=yoast result=pass
event=seo_bridge.check label=yoast-bridge-image result=pass
event=seo_bridge.check label=yoast-explicit-wins result=pass
event=seo_bridge.check label=standalone result=pass
event=seo_bridge.check label=standalone-bridge-image result=pass
event=seo_bridge.matrix overall_rc=0
event=seo_bridge.check label=joomla-standalone result=pass   # regression, unchanged code
```

**Sandbox gotcha.** Rank Math prints nothing on the front end until the setup wizard's account
step is connected or skipped (`Helper::is_invalid_registration`). The sandbox sets the option
`rank_math_registration_skip = 1`, which is the same as clicking "skip".

**Not tested:**
- A page where the SEO plugin finds no image at all; the Yoast `additional_images` path did not run.
- Rank Math's JSON-LD (`rank_math/json_ld`): schema is a later phase.
- Rank Math's "Twitter: use Facebook data" switched off, with a separate Twitter image.
- Non-post objects (archives, terms): the bridge only targets singular templates so far.
- No unit tests yet; only the end-to-end head checks above.

## Phase 1, step 3 — pages with their own builder layout (2026-12-10)

**Result: the SEO element works inside a page's or article's own layout (no template), on every
host.** The fixtures mix a dynamic title (`before` filter `Page: ` / `Layout: `) with a static
description and image typed in the element. Neither the page nor the article has an image of its
own, so the SEO plugin finds none and the bridge image must be added, not swapped. This covers the
gap left in step 2.

**Joomla bug found and fixed.** An article's own layout renders inside com_content, *before*
`HtmlView::_prepareDocument()` sets the page title. Writing the head at render time worked for
templates (they render later, in the theme) but the title was overwritten here. The Joomla plugin
now only collects at render time and writes at `onBeforeCompileHead`, after everything has
rendered. `Collector::listen` became unused and was removed.

**YOOtheme detail.** The "current page" source is `pages.singlePage` (the prefix is the post type
base: `posts.singlePost`, `pages.singlePage`). An unknown query name makes YOOtheme drop the
element silently. This only matters for hand-written fixtures; the builder UI lists valid sources.

**Evidence** (`dev/run-wp-matrix.sh`, new `dev/run-joomla-matrix.sh`; fixtures
`setup-wp-page.php`, `setup-joomla-layout.php`):

```
event=seo_bridge.check label=rankmath result=pass
event=seo_bridge.check label=rankmath-bridge-image result=pass
event=seo_bridge.check label=rankmath-page-layout result=pass
event=seo_bridge.check label=rankmath-explicit-wins result=pass
event=seo_bridge.check label=yoast result=pass
event=seo_bridge.check label=yoast-bridge-image result=pass
event=seo_bridge.check label=yoast-page-layout result=pass
event=seo_bridge.check label=yoast-explicit-wins result=pass
event=seo_bridge.check label=standalone result=pass
event=seo_bridge.check label=standalone-bridge-image result=pass
event=seo_bridge.check label=standalone-page-layout result=pass
event=seo_bridge.matrix overall_rc=0
event=seo_bridge.check label=joomla-template result=pass
event=seo_bridge.check label=joomla-page-layout result=pass
event=seo_bridge.matrix host=joomla overall_rc=0
```

**Not tested:**
- An element placed in the builder UI by hand: the fixtures write the layout JSON directly.
- Two SEO elements on one page (e.g. template + page layout). The first one rendered wins. On
  WordPress that is the one found before `wp_head`; on Joomla, the first in render order.
- Joomla menu items with their own "Browser Page Title": the bridge still overrides them.

## Phase 1, step 4 — unit tests and static analysis (2026-12-10)

**Tooling.** These dev dependencies were installed via Composer with the user's authorization.
They are pinned, and `vendor/` is kept out of git:
- PHPUnit 13.4.8
- PHPStan 2.3.7
- php-stubs/wordpress-stubs 7.1.5

Composer has no release-age gate, so `bin/check_deps_age.py` runs in pre-commit on
`composer.lock`. Its first run caught `phpunit/php-code-coverage` 14.6.1 (2 days old), which was
pinned back to 14.5.2. YOOtheme and Joomla have no stub packages: `dev/stubs/` declares only the
symbols the bridge calls, with signatures copied from their source.

**The tests found 4 real bugs in `PageSeoData`:**
1. Rich text lost word breaks: `<p>First</p><p>Second</p>` became "FirstSecond". Block tags now
   turn into a space before stripping.
2. Escaped markup came back as tags: `&lt;script&gt;` became `<script>`. Output was still escaped
   by the hosts, so this was not XSS, but the text was wrong. Fixed by stripping, decoding, then
   stripping again.
3. An array from a dynamic source became the text "Array" and raised a warning (title/description).
4. The same for the image field.

**PHPStan at level max found 21 issues.** All came from values used without checks at the
boundaries: YOOtheme config and layout JSON, SEO-plugin hook arguments, and Joomla's
`getApplication()`, which can return null. They were fixed with real checks, not suppressions.
Along the way the failure log now records only the URL path. A query string can carry tokens or
personal data.

**Evidence:**
```
composer test     → OK (21 tests, 26 assertions)
composer analyse  → [OK] No errors (level max, phpVersion 80100)
bin/check_deps_age.py → event=seo_bridge.deps_age result=pass packages=28 min_days=7
dev/run-wp-matrix.sh     → 11 checks pass, overall_rc=0 (after the fixes, redeployed)
dev/run-joomla-matrix.sh → 2 checks pass, overall_rc=0
```

**Not covered:**
- Unit tests for the adapters. They need WordPress/Joomla running; the sandbox matrices cover them.
- PHPStan on the YOOtheme element templates (`templates/*.php`): they rely on variables
  injected by YOOtheme.
- A real PHP 8.1 run. PHPStan checks 8.1 compatibility, but the tests run on PHP 8.6 because
  PHPUnit 13 needs 8.4 or later.

## Phase 1, step 5 — the real builder UI (2026-12-10)

**Result: the element works through the YOOtheme customizer UI, with static and dynamic values.**
Driven with playwright-cli (headed, own session) on WordPress + Yoast, on a new empty page
("SEO UI test"):

| Step in the UI | Outcome |
|---|---|
| Element library, search "SEO" | listed under **System** |
| Add to a new layout, open settings | Content tab: Title, Description, Social image, with help texts; Advanced tab: name, status, Dynamic Content |
| Type a title and a description with `<b>`, Save Layout | head: `<title>Typed in the builder UI - YOOtheme Lab</title>`, description without the tag |
| Advanced → Dynamic Content = **Page**, then Description → Dynamic → **Title**, Save | head: `description = "SEO UI test"`; the stored source is `pages.singlePage` / `title`, the same format as the fixtures |
| Open the fixture page | bound field shows "Title - Page"; the static image shows its preview |

**Bug found and fixed:** the element had no icon. The library and the builder tree showed a
broken image. Added our own `images/icon.svg` and `images/iconSmall.svg`, in the native line
style, declared with `${url:...}` like the core elements. Verified in the builder tree.

**UX note for the docs:** outside a template, the "Dynamic" buttons appear only after a source is
chosen in Advanced → Dynamic Content. This is standard YOOtheme behaviour, but it is the first
thing a user will miss. The README now says so.

Matrices re-run after the change: WordPress `overall_rc=0`, Joomla `overall_rc=0`.

**Not tested:**
- The large icon in the element library (only the small one, in the builder tree).
- The Joomla builder UI.
- Choosing an image from the media picker.
- Binding inside a *template* through the UI: templates were tested through fixtures only.

## Phase 1, step 6 — Joomla core schema.org connector (2026-12-10)

In the plan this belongs to phase 1 ("connectors for … Joomla core"). Phase 2 is the
analysis bridge.

**What Joomla core already does.** The system plugin builds the JSON-LD graph at
`onBeforeCompileHead` from the document title and description. The WebPage node therefore
already carried the bridge's values, but only by plugin order: both ran at the same priority. The
core content plugin then adds an `Article` node. That node takes `thumbnailUrl` (intro image) and
`image` (full article image) as **relative** URLs, which crawlers ignore.

**What the bridge adds.** `core/src/Schema/GraphEnricher.php` is pure and CMS-agnostic, with 9
unit tests:
- WebPage-like nodes without `primaryImageOfPage` get the bridge image as an `ImageObject`;
- Article-like nodes without `image` get the bridge image. An image the article set itself
  wins and is only made absolute;
- relative `image` / `thumbnailUrl` become absolute against `Uri::root()`.

The Joomla plugin now writes the head at `onBeforeCompileHead` with `Priority::HIGH`, so the order
is guaranteed rather than lucky. It enriches the graph at `onSchemaBeforeCompileHead` with
`Priority::LOW`, after the core content plugin has added the Article.

**Evidence** (`dev/run-joomla-matrix.sh`, new `bin/check_schema.py`: no duplicate `@id`, at most
one WebPage/Article, every image URL absolute, expected image on WebPage and Article):

```
event=seo_bridge.check label=joomla-template result=pass
event=seo_bridge.check label=joomla-page-layout result=pass
event=seo_bridge.schema_check label=joomla-template-schema result=pass nodes=4
event=seo_bridge.schema_check label=joomla-page-layout-schema result=pass nodes=4
event=seo_bridge.schema_check label=joomla-article-image-wins result=pass nodes=4
event=seo_bridge.matrix host=joomla overall_rc=0
```

Negative control, with the bridge plugin disabled:
`result=fail relative_url='images/joomla_black.png' webpage_image=None article_image=''`.

**Joomla behaviour to know.** The content plugin caches article schema for `cachetime` minutes
(`administrator/cache/schemaorg`), even with site caching off. The matrix edits the DB directly,
so it clears that cache. Whether an editor's normal save clears it was **not verified**.

**Not covered:**
- Category and blog views: only single articles were checked.
- Per-article schema saved in the schema.org tab.
- Rich Results Test / validator.schema.org (needs the public internet; only local parsing so far).
- The plan's other phase 1 items: theme RDFa suppression (none found in this template) and a
  per-page "no schema" switch.

## Phase 1, step 7 — Yoast and Rank Math JSON-LD graph (2026-12-10)

**Problem found.** Both plugins build their schema image from the featured image, not from
og:image. With the bridge image active:
- Yoast: the WebPage, Article and `#primaryimage` ImageObject pointed at the featured image,
  while `og:image` was the bridge image. On a page with no featured image there was no image node.
- Rank Math: the same, and its ImageObject `@id` **is** the image URL, so every node that
  references it (`primaryImageOfPage`, `BlogPosting.image`) carries the old URL as its key.

**Fix.** `core/src/Schema/PrimaryImage.php` is pure and CMS-agnostic, with 7 unit tests. It makes
the bridge image the page's primary image in a linked graph:
- an existing primary ImageObject gets the new URL, `contentUrl` and dimensions. Its caption is
  dropped, because it described the old picture;
- when the `@id` was the URL (Rank Math), the `@id` and every `{"@id": …}` reference follow;
- with no primary image, an ImageObject `#primaryimage` is created and linked from the page and
  from Article-like nodes without an image;
- `thumbnailUrl` strings that pointed at the old image are updated; array keys are kept (Rank Math
  keys its entities by name).

It runs under **the same rule as og:image**: not when the user set a social image by hand.
- Yoast: `wpseo_schema_graph`, unless `_yoast_wpseo_opengraph-image(-id)` is set.
- Rank Math: `rank_math/json_ld` at priority 120 (after its own entity hooks at 10 and 99),
  unless `rank_math_facebook_image_id` is set.

`bin/check_schema.py` now resolves `{"@id": …}` references to ImageObject nodes, and also checks
that every ImageObject `url` / `contentUrl` is absolute.

**Evidence** (`dev/run-wp-matrix.sh`, schema checks added for Yoast and Rank Math):

```
event=seo_bridge.schema_check label=rankmath-schema result=pass nodes=6
event=seo_bridge.schema_check label=rankmath-bridge-image-schema result=pass nodes=6
event=seo_bridge.schema_check label=rankmath-page-layout-schema result=pass nodes=6
event=seo_bridge.schema_check label=rankmath-explicit-wins-schema result=pass nodes=6
event=seo_bridge.schema_check label=yoast-schema result=pass nodes=5
event=seo_bridge.schema_check label=yoast-bridge-image-schema result=pass nodes=5
event=seo_bridge.schema_check label=yoast-page-layout-schema result=pass nodes=4
event=seo_bridge.schema_check label=yoast-explicit-wins-schema result=pass nodes=5
event=seo_bridge.matrix overall_rc=0   (20 checks: 12 head + 8 schema)
```

Negative control: with the bridge image active, expecting the featured image fails
(`webpage_image=…test-image-5.jpg article_image=…test-image-5.jpg`), so the check discriminates.
The Joomla matrix (5 checks) and `pre-commit run --all-files` also pass.

`composer analyse` now passes `--memory-limit=1G`, like the pre-commit hook: the default 128M
crashed a PHPStan worker once the new class was added.

**Not covered:**
- Rank Math's per-post Schema Generator entries (custom Article/Product schema saved on the post).
- Yoast/Rank Math schema on archives, categories and the home page; only singular posts and pages.
- Rich Results Test / validator.schema.org (needs the public internet).

## Phase 1, step 8 — per-page "no structured data" switch (2026-12-11)

The plan names the switch but not its scope. Chosen meaning: **the page prints no JSON-LD at all**,
the SEO plugin's included. Use it when another tool outputs the schema, or when a page must have
none. Head values (title, description, image) are unaffected.

**UI:** a checkbox "Structured data — Remove all structured data (JSON-LD) from this page" in the
SEO element's Content tab (`seo_no_schema`). `PageSeoData::$noSchema` reads it as a boolean
(builder `true`, `"1"`, `"true"`; arrays and other values are off). An element with only the switch
on still counts as collected.

**Per host**, each through its own documented off switch:

| Host | How |
|---|---|
| Yoast | `wpseo_json_ld_output` returns `false` → `Schema_Presenter` prints nothing |
| Rank Math | `rank_math/json_ld` returns `[]` at `PHP_INT_MAX` → `JsonLD::json_ld()` returns early |
| WordPress standalone | nothing to do: the bridge prints no schema |
| Joomla core | the schema.org system plugin's `onBeforeCompileHead` listener is removed for the request |

**Joomla gotcha.** Removing that listener inside `onBeforeCompileHead` does nothing: the dispatcher
iterates a snapshot of the listeners. Emptying the graph is not enough either, because Joomla still
prints `{"@context":…,"@graph":[]}`. The bridge therefore removes the listener at `onBeforeRender`.
By then the component has rendered, so an element in a template or in an article's own layout has
been collected. **Limit:** an SEO element placed in a module renders later. It still feeds the head,
but its switch comes too late.

**Evidence:** `bin/check_schema.py <label> <url> absent` asserts that the page has no ld+json block.

```
event=seo_bridge.check label=rankmath-no-schema result=pass
event=seo_bridge.schema_check label=rankmath-no-schema-json-ld result=pass ld_json_blocks=0
event=seo_bridge.check label=yoast-no-schema result=pass
event=seo_bridge.schema_check label=yoast-no-schema-json-ld result=pass ld_json_blocks=0
event=seo_bridge.check label=standalone-no-schema result=pass
event=seo_bridge.schema_check label=standalone-no-schema-json-ld result=pass ld_json_blocks=0
event=seo_bridge.matrix overall_rc=0               (WP: 26 checks)
event=seo_bridge.check label=joomla-no-schema result=pass
event=seo_bridge.schema_check label=joomla-no-schema-json-ld result=pass ld_json_blocks=0
event=seo_bridge.matrix host=joomla overall_rc=0   (Joomla: 7 checks)
```

The first Joomla attempt (removal during `onBeforeCompileHead`) failed this check with
`ld_json_blocks=1`, which also shows that the check discriminates. After each matrix run the
fixtures are restored, and both sites print their graph again (re-checked). PHPUnit: 45 tests.

**Not covered:**
- The checkbox was not exercised through the builder UI. The fixture writes the same prop the
  field stores.
- The theme's own JSON-LD. YOOtheme's Joomla breadcrumbs template prints a BreadcrumbList
  `ld+json` (`templates/yootheme/templates/breadcrumbs.php`). The switch does not remove it; that
  belongs to the plan's "theme duplicate suppression" item. No such block was on the tested pages.
- Other Joomla schema extensions, and SEO plugins beyond Yoast/Rank Math.

## Phase 1, step 9 — theme duplicate suppression: breadcrumbs (2026-12-11)

**Survey first** (sandbox, YOOtheme 5.0.56). YOOtheme prints structured data of its own in three places:

| Source | Format | Duplicates the host? |
|---|---|---|
| Theme site breadcrumbs (setting, WP widget, Joomla breadcrumbs module) | JSON-LD `BreadcrumbList`, queued in `Metadata` as `script:schemaorg-breadcrumb` | WP: yes when Yoast/Rank Math print a BreadcrumbList. Joomla: no (core prints none) |
| Builder **Breadcrumbs** element | RDFa `BreadcrumbList` in its markup | same as above |
| Default post/page/article templates (no builder layout) | RDFa `Article` + `Person` | yes, but only on pages **without** a builder layout |

Pages built with the builder (template or own layout) had no theme duplicates at all. Scope chosen
with the user: **breadcrumbs only**; the `Article` RDFa on non-builder pages is documented below as
a limit.

**Rule.** The theme's breadcrumb schema steps aside when the host's final graph already has a
`BreadcrumbList`, or when the page's "no structured data" switch is on. Otherwise it stays: on
Joomla, or with Rank Math breadcrumbs off, it is the only one. The visible trail never changes.

**How** (public YOOtheme APIs only, no copied theme templates):
- `core/src/Schema/HostSchema.php` records the types of the host's final graph. On WordPress it
  hooks `wpseo_schema_graph` (`PHP_INT_MAX`) and `rank_math/json_ld` (999); both run in `wp_head`,
  before the body renders the breadcrumbs.
- `core/src/Schema/ThemeSchema.php` holds the rule (`suppressBreadcrumbs()`) and `stripRdfa()`. It
  removes `vocab`/`typeof`/`property` attributes inside tags and RDFa `<meta property>` tags, and
  leaves text alone.
- `yootheme/bootstrap.php` extends `YOOtheme\View` with two `addLoader()` filters:
  - `~theme/templates/breadcrumbs`: after rendering, `Metadata::del('script:schemaorg-breadcrumb')`.
    On WordPress it is printed later at `wp_footer`; on Joomla `del()` also unregisters the
    WebAssetManager inline script.
  - `*/elements/breadcrumbs/templates/template*`: the element's HTML goes through `stripRdfa()`.

Unit tests: 6 new (51 in total).

**Evidence.** `bin/check_schema.py` counts BreadcrumbList across JSON-LD **and** RDFa (optional
5th argument = expected count; otherwise at most one). `absent` mode now also requires no
schema.org RDFa. Fixtures: a Breadcrumbs element in the WP and Joomla test templates;
`dev/fixtures/theme-breadcrumbs.php on|off` switches the theme's site breadcrumbs for the WP run.
That setting lives in the theme mod `config`, not in the `yootheme` option; only that key is
touched, and it is restored at exit.

```
event=seo_bridge.schema_check label=rankmath-breadcrumbs-element result=pass nodes=6
event=seo_bridge.schema_check label=rankmath-breadcrumbs-theme result=pass nodes=6
event=seo_bridge.schema_check label=yoast-breadcrumbs-element result=pass nodes=5
event=seo_bridge.schema_check label=yoast-breadcrumbs-theme result=pass nodes=3
event=seo_bridge.schema_check label=standalone-breadcrumbs-element result=pass nodes=0   (RDFa kept)
event=seo_bridge.schema_check label=standalone-breadcrumbs-theme result=pass nodes=1     (JSON-LD kept)
event=seo_bridge.schema_check label=yoast-no-schema-json-ld result=pass ld_json_blocks=0 rdfa_vocab=0
event=seo_bridge.matrix overall_rc=0                (WP: 31 checks, 0 harness errors)
event=seo_bridge.schema_check label=joomla-template-schema result=pass nodes=4           (element RDFa kept: 1)
event=seo_bridge.schema_check label=joomla-no-schema-json-ld result=pass ld_json_blocks=0 rdfa_vocab=0
event=seo_bridge.matrix host=joomla overall_rc=0
```

Negative control, with the suppression disabled in the deployed copy only (then restored):
`neg-yoast-element … breadcrumbs=2` and `neg-yoast-theme … breadcrumbs=2`, both failing as expected.

**Harness hardening.** One run showed Yoast still active during the Rank Math phase, and the theme
setting not applied. The cause was a WP-CLI step that had failed silently (`wp()` swallowed errors),
either a flaky `docker compose run` or another session using the shared sandbox at the same time.
Now:
- a failed `wp` command emits `event=seo_bridge.matrix_error` and aborts the run;
- `use_host` verifies which SEO plugin is active;
- an EXIT trap restores the fixture, the theme setting and Yoast.
Three runs after the change: all 31 checks pass.

**Not covered / limits:**
- The `Article` + `Person` RDFa in YOOtheme's default templates, on pages **without** a builder
  layout. With an SEO plugin they describe the page twice; Yoast calls it a WebPage, the theme an
  Article. On WordPress those templates load through `get_template_part()`, which has no after-hook.
  Removing them would need a whole-page output buffer, which was rejected for its risk with cache
  plugins.
- The Joomla breadcrumbs module was not rendered in the tested layout. Its JSON-LD path is the same
  `~theme/templates/breadcrumbs` template, but it was only checked on WordPress.
- On Joomla, the switch reaches a Breadcrumbs element only if it renders after the SEO element.
  In the test template the SEO element comes first.
- The shared sandbox's theme mod `config` lost a `"edge_images":"test"` key (owned by the YOOedge
  Images tests) during this session. The fixture's read-modify-write keeps other keys (simulated
  round-trip identical). The YOOedge test removes that key itself, but a concurrent-write race with
  this fixture cannot be ruled out. It was not restored here.

## Phase 2 spike — what the editors' SEO analysis already sees (2026-12-11)

The plan's phase 2 ("analysis bridge") assumed that Yoast and Rank Math analyse nothing of a
builder page. **Measured: that premise is mostly wrong.**

**Why.** When the builder saves a page with its own layout, YOOtheme writes into `post_content` the
layout rendered in the `content` context. That is simple HTML per element: `<h2>`, the text, and
`<img alt>`. Then come `<!--more-->` and the layout JSON as an HTML comment
(`PageController::savePage`: `"{$introtext}\n<!--more-->\n<!-- {$fulltext} -->"`). The editor
analysis reads `post_content`, so it reads that HTML. The JSON is a comment, and it is ignored.

**Fixture:** `dev/fixtures/setup-analysis-page.php`, page 887 "seo-bridge-analysis". It is saved
the same way `savePage` saves, with focus keyphrase "maple syrup", and holds:
- a static H2 and a static paragraph, both with the keyphrase;
- an image with alt text;
- one **dynamic** H3 bound to the page title.

**Evidence** (block editor, playwright-cli headed, values read from each plugin's editor store):

| Plugin | Input it analyses | Results on builder content |
|---|---|---|
| Yoast | `getEditorDataContent()` = the H2, paragraph and image HTML, then the comment | Keyphrase in subheading: good; Images: good; Keyphrase in introduction: good; density counts 2; text length 22 words (JSON not counted) |
| Rank Math 1.0.283 | the same post content | `keywordInContent`, `keywordInSubheadings`, `keywordInImageAlt`, `contentHasAssets`: true |

**The real gaps** (much smaller than planned):
1. **Dynamic content is missing.** The `content` context renders nothing for an element bound to a
   source, so the H3 bound to the title is absent. This matters when a page binds custom fields
   (ACF, Joomla fields), not core fields the plugins already know.
2. **Freshness.** The HTML is rewritten only when the builder saves. Editing the layout and then
   looking at the analysis without saving shows the previous version.
3. **Template-rendered posts.** The analysis sees the post's own content, which is normal WP. The
   template's own elements are not seen, but they are site-wide, not per-post content.

**Not covered:** Joomla, which has no editor analysis in core, and other analysis plugins.

## Phase 3, step 1 — typed schema: Event (2026-12-11)

User choices: **Event** first, declared through **one generic "Schema" element** with a type
selector (`yootheme/elements/seo_schema`). Other types will be added to the same element.

**Element.** Invisible, group *System*, with tabs Content, Location, Tickets and Advanced:
- Content: name, start, end, description, image, status, attendance;
- Location: venue, street, city, postal code, region, country, online URL;
- Tickets: URL, price, currency, organizer, performer.
Every text field accepts dynamic content.

**Core** (pure, unit-tested; 71 tests in total):
- `Schema\EventSchema` builds the node only when Google's required fields are valid: a name, a
  start date, and a location (a Place with a street or city; online: a VirtualLocation URL; both:
  both). Otherwise it outputs **nothing**, because a partial Event is misleading schema under
  Google's policy.
- Dates must start with `YYYY-MM-DD`. They become ISO 8601 with an offset, in the site's time zone
  unless one is given. Free text ("next friday") is rejected.
- Invalid optional values are dropped one by one: an end before the start, a non-numeric price, a
  non-ISO currency, a relative URL that cannot be resolved. A comma decimal becomes a dot.
- `Schema\TypedNodes` builds the nodes (ids `#event`, `#event-2`, …) and merges them into a host
  graph. Each gets `mainEntityOfPage` pointing at the host's page node. A list graph gets them
  appended; Rank Math's keyed graph gets `seoBridgeEvent1`… keys.
- `Collector::collectSchema()` keeps every Schema element's props; a page may describe several.
- `Text::plain()` is the text normaliser, moved out of `PageSeoData` and now shared.

**Per host**, always one graph:

| Host | How |
|---|---|
| Yoast | `wpseo_schema_graph` (30) |
| Rank Math | `rank_math/json_ld` (130, after its entities and the image rewrite) |
| WordPress standalone | the bridge prints its own `ld+json` graph in `wp_head` |
| Joomla core | the bridge queues its own `ld+json` asset at `onBeforeCompileHead`; when the core schema.org plugin builds its graph, the nodes are merged at `onSchemaBeforeCompileHead` and the bridge's asset is disabled |

The WordPress resolver now renders **every** SEO and Schema node before `wp_head`, not just the
first SEO node. For the SEO element, the first non-empty one still wins. The "no structured data"
switch suppresses typed nodes as well.

**Evidence.** `check_schema.py --event <name>` asserts exactly one Event with that name, an ISO
start date with an offset, a Place address or a VirtualLocation URL, absolute images, and
`mainEntityOfPage` pointing at the page node. The fixture's Schema element binds the name to the
post/article title (dynamic) and uses a relative image path.

```
event=seo_bridge.schema_check label=rankmath-event result=pass nodes=7
event=seo_bridge.schema_check label=yoast-event result=pass nodes=6
event=seo_bridge.schema_check label=standalone-event result=pass nodes=1
event=seo_bridge.matrix overall_rc=0                       (WP: 34 checks)
event=seo_bridge.schema_check label=joomla-event result=pass nodes=5
event=seo_bridge.schema_check label=joomla-event-standalone result=pass nodes=1   (core schema.org off)
event=seo_bridge.matrix host=joomla overall_rc=0           (Joomla: 10 checks)
```

On Joomla with the core plugin on, the page has one ld+json block: Organization, WebSite,
WebPage, Article, Event. The bridge's own asset was disabled as designed.

**Not covered:**
- **Google's Rich Results Test**, this phase's exit criterion. It is a hosted service: the page has
  to be publicly reachable (e.g. through a Cloudflare Tunnel), so it needs approval.
- The Schema element through the builder UI. Only fixtures were used, which write the same props.
- Repeating events (one element per date for now), `offers.availability` / `validFrom`, and
  performer as a Person.
- Joomla time zone: read from the global `offset`; a user's own zone is not considered.

## Phase 3, step 2 — the Schema element in the real builder UI (2026-12-11)

Driven with playwright-cli (headed, own session), on WordPress + Yoast, page 594 "SEO UI test":

| Step in the UI | Outcome |
|---|---|
| Add Element → search "Schema" | listed under **System** with its `{•}` icon |
| Open settings | tabs Content / Location / Tickets / Advanced, help texts shown |
| Type name "Concert typed in the UI", start "2027-06-01 20:00", venue "City Hall", city "Curitiba", Save Layout | one ld+json block; Event in Yoast's graph with `startDate` `2027-06-01T20:00:00+00:00`, a Place with address, `mainEntityOfPage` → the page |
| Advanced → Dynamic Content = **Page**, then Name → Dynamic → **Title**, Save | Event `name` = "SEO UI test"; stored as `source.query.name = pages.singlePage`, `event_name ← title`, the same format as the fixtures |

**Bug found and fixed.** The selects (Type, Status, Attendance) showed **empty**, and the saved
layout had no `schema_type`, `event_status` or `event_attendance`. The output was still right,
because the core assumes Event / scheduled / offline when they are missing, but the UI was
misleading. The element now declares `defaults` with those same values. After a redeploy and a
reload, Type shows "Event" and the dynamic binding is kept.

Re-run after the fix: WP matrix 34/34, Joomla matrix pass, pre-commit pass.

**Not covered:** the Joomla builder UI (only fixtures on Joomla).

## Phase 3, step 3 — Google Rich Results Test on the Event (2026-12-11)

**Method.** Code mode on search.google.com/test/rich-results, no login. The input was the
JSON-LD block (5.8 KB) of the sandbox post "Static test post 14" with Yoast active. It holds
test data only: localhost:8080 and example.test URLs, no names, no emails. The URL mode was not
used, because the sandbox is not publicly reachable.

**Result: 3 valid items** (Article, Breadcrumbs, **Event**). No critical errors. The Event
qualifies for the rich result.

The Event has 7 non-critical warnings:

| Warning | Cause | Action |
|---|---|---|
| `organizer`, `description`, `performer` missing | the fixture leaves these fields empty; the element supports all three | none |
| `image` URL invalid | `localhost` is not a public URL | none (test artifact) |
| `offers.url` invalid | `example.test` is a reserved domain | none (test artifact) |
| `offers.availability` missing | **the element has no field for it** | candidate: a select (InStock / SoldOut / PreOrder) |
| `offers.validFrom` missing | **the element has no field for it** | candidate: a datetime field |

**Not covered:** the URL mode (it needs a public page, e.g. through a tunnel). The Article
warnings come from Yoast's own node and test data (empty author), not from the bridge.

## Phase 3, step 4 — complete the Offer (2026-12-11)

These are the two real gaps the Rich Results Test found. The Tickets tab gets two new fields:

- **Availability**: a select with Not specified / In stock / Limited / Pre-order / Sold out,
  which maps to `https://schema.org/InStock`, `LimitedAvailability`, `PreOrder` and `SoldOut`.
  The default is *Not specified*, and then the key is left out: claiming that tickets are
  available is a promise, so the bridge never assumes it.
- **On sale from**: a date, giving `validFrom`. It is parsed like the start date (the site time
  zone when no offset is given). Free text is dropped.

Unknown values are dropped one by one, and the Offer keeps its other keys. Evidence:

- PHPUnit 71/71 (the optional-fields test and the bad-values test cover both fields);
- PHPStan max: 0 errors;
- WP matrix 34/34 and Joomla matrix pass;
- live post 14 prints an Offer with `availability: InStock` and
  `validFrom: 2027-03-01T10:00:00+00:00`.

**Not covered:** no new Rich Results run (the two fields follow Google's documented format);
the Joomla fixture has no Offer.

## Phase 3, step 5 — typed schema: Product (2026-12-11)

**Scope.** The Schema element gets a second type, *Product*, with one Offer. The requirements
come from Google's product snippet and merchant listing docs (read 2026-12-11):

- the snippet needs `name` plus one of `offers` / `review` / `aggregateRating`;
- merchant listings need `name`, `image`, and an Offer with `price` and `priceCurrency`.

**Rule chosen.** The node is output only with a name, a price and an ISO 4217 currency, which is
the Offer path. The image is optional but recommended in the UI, because merchant listings need
it. There are **no rating or review fields**: a site rating its own product is not something the
bridge should automate, and Google treats fake reviews as spam.

| Field | Output | Validation |
|---|---|---|
| Name (required) | `name` | plain text |
| Description, Image, Brand | `description`, `image` (absolute), `brand` → Brand | |
| SKU / GTIN | `sku` / `gtin` | SKU without whitespace; GTIN 8, 12, 13 or 14 digits (spaces and dashes removed) |
| Price, Currency (required) | `offers.price` / `offers.priceCurrency` | number ≥ 0, comma becomes a dot / `^[A-Z]{3}$` |
| Availability, Condition | `offers.availability` / `offers.itemCondition` | schema.org enum; Not specified → omitted |
| Price valid until | `offers.priceValidUntil` | `YYYY-MM-DD` |
| Buy URL | `offers.url` | absolute; defaults to the page |

The validators the Event and the Product share (date, URL, price, currency, availability) moved
into `core/src/Schema/Fields.php`. `@id` is `page#product`, `#product-2`…, counted apart from
Events.

**UI.** Each type's fields carry `show: $match(schema_type, '^Event$')` (or `'^Product$'`). In
the real builder (page 594, Yoast), switching Type to Product hides every event field and shows
the product fields; the selects start at "Not specified". Typing the name "UI mug", the price
"12,50" and the currency "eur", then saving, gave a Product with price `12.50`, currency `EUR`,
an Offer URL equal to the page, and `mainEntityOfPage` → the page. The page was then set back to
Event.

**Evidence:**

- PHPUnit 82/82 (`ProductSchemaTest`, plus `TypedNodesTest` for separate counting);
- PHPStan max: 0 errors;
- WP matrix 34/34: the post template now also holds a Product element, and `check_schema.py
  --product` validates it on Rank Math, Yoast and standalone;
- Joomla matrix pass (Event only);
- pre-commit pass.

**Not covered:** no Rich Results Test on the Product yet; no Product in the Joomla fixture;
merchant-listing extras (shipping, return policy) are left out on purpose.

## Phase 3, step 6 — Rich Results Test on the Product (2026-12-11)

**Method.** Same as step 3: code mode, no login. The input was the JSON-LD (6.9 KB) of "Static
test post 14", which now holds an Event and a Product. It contains test data only (localhost:8080,
example.test).

**Result.** 5 items were detected:

| Rich result | Verdict | Issues |
|---|---|---|
| Product snippets | **valid** | `aggregateRating`, `review` missing (optional; Google warns about them whenever only `offers` is given, as its docs say) |
| Merchant listings | invalid | **critical:** `image` URL not valid, because it is on `localhost`; optional: `description`, `shippingDetails`, `hasMerchantReturnPolicy` missing |
| Events | valid | same optional warnings as step 3 |
| Article, Breadcrumbs | valid | Yoast's own nodes |

**Reading.**

- The only critical error comes from the test environment. A public site gives a fetchable image
  URL, which the bridge already makes absolute. Still, the merchant-listing image needs one check
  on a public URL (a tunnel), the step's open gap.
- Shipping and return policy are left out on purpose: they are store-wide policies with several
  required sub-fields each. Their natural home is the shop plugin (e.g. WooCommerce) or a
  site-level setting, not a per-page element.
- No ratings or reviews, as decided in step 5.

## Phase 3, step 7 — Product (and the full Event Offer) on Joomla (2026-12-11)

The Joomla fixture now matches the WordPress one:

- The Event gets a complete Offer: tickets URL, price `45,50`, BRL, availability *Pre-order*,
  and an on-sale date.
- A second Schema element holds a Product: a relative image, GTIN `0 12345-67890 5`, price
  `39,90`, currency `eur`, condition *Used*, and a valid-until date.

`dev/run-joomla-matrix.sh` checks both nodes with `--event … --product "Bridge test mug"`, on the
core schemaorg graph and in standalone mode (core plugin off).

**Evidence:**

- Joomla matrix `overall_rc=0`, with `joomla-event` (6 nodes) and `joomla-event-standalone`
  (2 nodes) passing;
- the Product output has the image `http://127.0.0.1:8090/images/headers/maple.jpg` (absolute),
  `gtin` `012345678905`, `price` `39.90`, `EUR`, `UsedCondition`, `priceValidUntil` `2027-12-31`,
  the Offer URL equal to the article URL, and `mainEntityOfPage` → the core WebPage node;
- the Event Offer has `PreOrder` and `validFrom`;
- negative control: `--product "Wrong name"` fails (`products=['Bridge test mug']`).

**Not covered:** the Joomla builder UI (as before, Joomla is fixture-only).

## Phase 3, step 8 — typed schema: LocalBusiness (2026-12-11)

**Requirements** (Google's local business docs, read 2026-12-11):

- **required:** `name` and `address`;
- **recommended:** `geo` (at least 5 decimals), `openingHoursSpecification`, `telephone` with the
  country code, `priceRange` (under 100 characters), `url`, `image`, and `menu` / `servesCuisine`
  for food businesses;
- use the most specific subtype;
- ratings and reviews only on sites that review *other* businesses.

**Rule chosen.** The node is output only with a name and a street or a city, the same rule as the
Event's Place. It has no rating or review fields. `@type` comes from a 25-entry subtype select
(Restaurant, Bakery, Dentist, Store…; unknown → `LocalBusiness`). `url` defaults to the page.
Coordinates need both values in range with at least 5 decimals, otherwise `geo` is left out.

**Opening hours** (`core/src/Schema/OpeningHours.php`) are typed one group per line, using
schema.org's day codes. Each line becomes one or more `OpeningHoursSpecification`:

| Line | Output |
|---|---|
| `Mo-Fr 09:00-18:00` | Monday…Friday, 09:00–18:00 |
| `Sa 09:00-12:00, 14:00-17:00` | two specs for Saturday |
| `Mo,We,Fr 08:00-12:00`, `Sa-Mo …` | lists and wrapping ranges |
| `Sa 22:00-03:00` | one spec, closes after midnight (Google's late-night form) |
| `Su closed` | opens = closes = `00:00` (Google's closed-all-day form) |
| `Mo-Su 24h` | `00:00`–`23:59` (Google's all-day form) |

A line that does not parse is dropped and the others are kept, because one typo must not erase
the whole week.

**Duplicates.** `TypedNodes::merge` skips the bridge's business when the host graph already has a
business node **with the same name** (case-insensitive). The SEO plugin's configuration wins, and
the same business twice is a duplicate. A different name means another location and is kept.
This is covered by a unit test only: the sandbox's hosts print no business node (Yoast is set to
"company" with no local add-on; Rank Math Local SEO is not configured).

**UI.** Type "Local business" shows only the business fields (Content / Location / a new **Hours**
tab). The subtype select lists the 25 types. This was checked in the builder without saving.

**Evidence:**

- PHPUnit 93/93 (`OpeningHoursTest`, `LocalBusinessSchemaTest`, merge dedup);
- PHPStan max: 0 errors;
- WP matrix 34/34 and Joomla matrix pass. Both fixtures add a Bakery, and `check_schema.py
  --business` checks the address, absolute url, hours (HH:MM), geo and `mainEntityOfPage`;
- negative control: `--business "Wrong"` fails.

**Finding.** Rank Math writes `geo.latitude` / `longitude` as strings (`"-25.428954"`). schema.org
reads numeric text as a number, so the check accepts both forms.

**Incident (not SEO Bridge).** One Joomla run returned HTTP 500 site-wide: another project's
plugin (Layout Sync) was missing `core/Diff.php` in the shared sandbox, mid-deploy. The run passed
on retry once that deploy finished. Nothing was changed in the other plugin.

**Not covered:** a Rich Results Test on the business, the live host dedup (it needs a host
configured with a business), and the merchant-listing image on a public URL (step 6).

## Phase 3, step 9 — Rich Results Test on the LocalBusiness (2026-12-11)

**Method.** Same as steps 3 and 6: code mode, no login. The input was the JSON-LD (8.8 KB) of
"Static test post 14", now with an Event, a Product and a Bakery. It holds test data only
(localhost:8080, example.test, a fictitious phone number).

**Result.** 7 items were detected:

| Rich result | Verdict | Issues |
|---|---|---|
| **Local businesses** | **valid** | optional `servesCuisine`, `priceRange`, `image` missing |
| Organization | valid | optional `postalCode` missing. The Bakery also counts as an Organization, since LocalBusiness is a subtype |
| Product snippets, Events | valid | as in steps 3 and 6 |
| Merchant listings | invalid | the `localhost` image only, as in step 6 |
| Article, Breadcrumbs | valid | Yoast's own nodes |

Every warning on the business is a field that the fixture leaves empty and the element supports.
The opening hours, `geo` and `telephone` raised no issue.

## Phase 3, step 10 — typed schema: VideoObject (2026-12-11)

**Requirements** (Google's video docs, read 2026-12-11):

- **required:** `name`, `thumbnailUrl`, `uploadDate` (ISO 8601; a time zone is recommended);
- **recommended:** `contentUrl` (the file, preferred) or `embedUrl` (the player, never the page the
  video lives on), `description`, `duration` (ISO 8601), and `expires` (only for videos that
  expire).
- Video features show only on a **watch page**, where the video is the page's main content.

**Rule chosen.** The node is output only with a name, an upload date and a thumbnail. One **Video
URL** field is classified by the bridge:

| Input | Output |
|---|---|
| YouTube (`watch?v=`, `youtu.be/`, `embed/`, `shorts/`, `live/`, nocookie) | `embedUrl` `https://www.youtube.com/embed/ID`, and the **thumbnail is derived** (`https://i.ytimg.com/vi/ID/hqdefault.jpg`) when none is set |
| Vimeo (`vimeo.com/ID`, `player.vimeo.com/video/ID`) | `embedUrl` `https://player.vimeo.com/video/ID`; the thumbnail must be set (no API call) |
| A file (`.mp4 .m4v .webm .ogv .ogg .mov .m3u8 .mpd`), relative paths made absolute | `contentUrl` |
| Anything else | dropped, because it is probably the page itself, which Google forbids |

So a YouTube video needs only a name and a date.

**Duration** is typed the way people write it: `4:35` → `PT4M35S`, `1:02:10` → `PT1H2M10S`,
`95` → `PT1M35S`. An ISO value is kept as typed; zero or text is dropped.

`expires` is kept only after `uploadDate`. Key moments (`Clip`, `SeekToAction`) and live badges
are out of scope for this step. The name field's help text explains the watch-page rule.

**Evidence:**

- PHPUnit 117/117 (`VideoSchemaTest`: required fields, 9 URL forms, 8 duration forms);
- PHPStan max: 0 errors;
- WP matrix 34/34 and Joomla matrix pass. Both fixtures add a YouTube video, and `check_schema.py
  --video` checks the absolute thumbnail, the ISO upload date with an offset, the
  contentUrl/embedUrl, the duration and `mainEntityOfPage`;
- the live node has the derived YouTube thumbnail, `embedUrl`, and `PT3M33S`;
- negative control: `--video Wrong` fails;
- builder UI: type "Video" shows only its 7 fields (checked without saving).

**Not covered:** a Rich Results Test on the video.

## Phase 3, step 11 — Rich Results Test on the VideoObject (2026-12-11)

**Method.** Same as before: code mode, no login. The input was the JSON-LD (9.4 KB) of "Static
test post 14", with an Event, a Product, a Bakery and a YouTube video (a public video id).

**Result.** 8 items were detected:

- **Videos: valid**, with one optional warning: `description` is missing, because the fixture
  leaves it empty; the element supports it.
- The YouTube-derived thumbnail and `embedUrl` were accepted.
- Event, Product snippet, Local business and Organization are still valid. The merchant listing
  is still invalid only because of the `localhost` image (step 6).

With this, all four types the Schema element offers (Event, Product, LocalBusiness,
VideoObject) passed Google's Rich Results Test.

## Phase 3, step 12 — independent review and hardening (2026-12-11)

**Method.** A fresh reviewer got the phase 3 diff (`ccd5a07^..HEAD`, core and adapters) and the
intended rules, without this log's conclusions. It worked read-only and reported 12 findings. Each
one was checked against the code (and, for the host printers, against the Yoast / Rank Math
sources in the sandbox) before being fixed.

| # | Finding | Status | Fix |
|---|---|---|---|
| 1 | Video duration `99999999999999999999:00` overflows to a float; `intdiv()` throws a TypeError and the page fatals | confirmed | the first part takes at most 6 digits, the others `[0-5]\d`. In addition, `TypedNodes::build` catches per element: a throwing element is skipped, the others still build, and the error comes back in `$errors`, which both adapters log as `event=seo_bridge.schema_error level=ERROR` |
| 2 | URLs skip `Text::plain`, so `https://x/"…</script><script>…` was accepted | confirmed in part | Yoast escapes `/`, so it was safe. Rank Math prints with `JSON_UNESCAPED_SLASHES` and was only saved by `wp_kses_post_deep`, which is fragile. `Fields::url` now percent-encodes spaces and non-ASCII, rejects `< > " ' \ ` and the backtick, and requires a host and `FILTER_VALIDATE_URL` |
| 3 | Only the start of a date was checked: `2026-02-31` rolled over to `03-03`, and `2026-12-11 +1 week` was accepted | confirmed | the whole value must match `YYYY-MM-DD[ HH:MM[:SS]][offset]`, plus `checkdate()` |
| 4 | A date with no time became midnight (`…T00:00:00-03:00`) | confirmed | `Fields::iso`: a date stays a date (all-day events, upload dates) |
| 5 | Event Offer with a price but an invalid currency kept the `price` | confirmed | price and currency are kept as a pair, or both dropped |
| 6 | `is_numeric` accepted `1e3` as a price | confirmed | `^\d+(\.\d+)?$` |
| 7 | WP non-singular page URL in a subdirectory install: `home_url('/blog/events/')` gave `…/blog/blog/events/` | confirmed by reading | origin of `home_url()` + request path |
| 8 | Joomla `@id` / url fallbacks carried `utm_*`, `fbclid`… | confirmed | `Fields::withoutTracking` in `TypedNodes::build` (both CMSs) |
| 9 | `0:75` was accepted as a duration; `Mo - Fr` and `9:00` were dropped as hours | confirmed | stricter duration; spaced day ranges and one-digit hours are accepted (output padded to `09:00`) |
| 10 | `Text::plain("Promo <10%")` cut the text at the bare `<` | confirmed | `strip_tags` runs only when a real tag is present |
| 11 | A host business typed `["Organization","Place","AutoDealer"]` was not recognised, so it was duplicated | plausible, fixed | a top-level `Place` counts as a business |
| 12 | Invalid UTF-8 made `json_encode` return false and drop the whole graph silently | plausible, fixed | `JSON_INVALID_UTF8_SUBSTITUTE`, plus an ERROR log when encoding fails |

**Regression tests:** `FieldsTest` covers dates, URLs (including the script breakout), prices,
tracking parameters, the bare `<`, and the per-element error path. There are also Event cases
(a price without a currency, an all-day event), Video durations (`0:75`, overflow), spaced hours,
and the host `Place` dedup.

**Found while re-running:** a flaky fixture, not caused by this change. `setup-wp.php` set "the
newest image" as the featured image, but attachments 525 and 526 share the same `post_date`, so
the pick was a database tie. Once it picked 525, all three hosts failed the image checks. The
fixture now pins attachment 526, which the matrix expects.

**Evidence:**

- PHPUnit 145/145;
- PHPStan max: 0 errors;
- WP matrix 34/34; Joomla matrix pass;
- a Joomla article requested with `&utm_source=x&fbclid=y` prints `@id` and Offer url without
  them.

**Not covered:** #7 on a real subdirectory install (the sandbox runs at the root); the adapters
have no unit tests (they are covered only by the matrices).

## Phase 3 — summary (2026-12-11)

The **Schema** element (group *System*) emits typed schema.org nodes. They are merged into the
SEO plugin's graph (Yoast, Rank Math, Joomla core) and linked to its page node, or printed on their
own when no SEO plugin is active.

| Type | Required (else no node) | Notable | Google Rich Results Test |
|---|---|---|---|
| Event | name, start date, location (street/city or online URL) | status, attendance, Offer with availability / on-sale date | valid |
| Product | name, price, currency | brand, SKU, GTIN, availability, condition; no ratings | snippet valid; merchant listing blocked only by the `localhost` image |
| LocalBusiness | name, street or city | 25 subtypes, typed opening hours, geo (5+ decimals); a host business with the same name wins | valid (also counted as Organization) |
| VideoObject | name, upload date, thumbnail | one URL field: YouTube (thumbnail derived) / Vimeo / file; durations like `4:35` | valid |

Shared rules:

- fields accept dynamic content;
- an invalid optional value is dropped on its own; a missing required one drops the node;
- every URL is absolute and script-safe;
- one failing element is logged and skipped.

Tests: 145 unit tests; the WP matrix (Rank Math, Yoast, standalone) and the Joomla matrix (core
schemaorg on and off) check every type with `bin/check_schema.py`.

Open items:

- the merchant-listing image on a public URL (needs a tunnel);
- the live host dedup (needs a host configured with a business);
- key moments for videos;
- the Joomla builder UI (fixture-only);
- YOOtheme 5.1, once it is released.

## Release 0.1.0 — packaging and clean install (2026-12-11)

**Packages.** `bin/build.sh` now produces:

- `dist/seo-bridge-wordpress-0.1.0.zip`, with the folder `seo-bridge-for-yootheme-pro/` inside;
- `dist/seo-bridge-joomla-0.1.0.zip`, with the manifest at the zip root;
- `dist/SHA256SUMS`.

The version is read from the WordPress header; the build fails if the Joomla manifest has a
different one. Entries are sorted and timestamps fixed, so two builds give identical bytes
(checked). The zips contain no `vendor/`, tests, `dev/` or git files.

```
7339b308c1afd76a7f54a479b2ef7ca0c622965976b4ed06b7d4f878f417543b  seo-bridge-joomla-0.1.0.zip
bc1aaa7409c6cdf29b351ec4a036a42aaf5f876e93b2070624cc38b099c14edc  seo-bridge-wordpress-0.1.0.zip
```

**Clean install** (`dev/clean-install.sh`). A disposable stack (`dev/clean-install/compose.yml`,
project `seobridge-clean`, ports 8180/8190) uses the sandbox's images, pinned by digest. Nothing
new was pulled. The script:

1. installs WordPress and Joomla, YOOtheme Pro 5.0.56, and **the zips the way a site owner
   would**: `wp plugin install <zip> --activate`, and Joomla CLI `extension:install` followed by
   enabling the plugin;
2. smoke-tests:
   - the plugin is active or enabled, at version 0.1.0;
   - a builder page renders (HTTP 200) with the bridge title in the head;
   - `check_schema.py` passes: Event and Product on WordPress; Event, Product, LocalBusiness and
     Video on Joomla;
   - the web server log has no PHP fatal or warning from the plugin. The filter was checked to
     catch the plugin's errors and ignore other plugins';
3. removes the stack, volumes included (checked: 0 containers and 0 volumes left).

A run takes about 45 s and gives `overall_rc=0`.

**Security checks:**

- gitleaks: no leaks in the history or inside the zips;
- osv-scanner: no issues in `composer.lock` (28 packages, all dev-only; nothing ships);
- opengrep (`p/php` + `p/security-audit`, 30 files): 0 findings.

**Found while writing SECURITY.md.** The only request input the plugin reads is `REQUEST_URI`.
On non-singular pages it becomes the page URL, and so the `@id` and URL fallbacks. A crafted
path (`/tag/"</script>/`) could reach a host printing JSON with unescaped slashes (Rank Math).
`TypedNodes::build` now percent-encodes every character outside RFC 3986, plus quotes, in the
page URL, for both CMSs. Unit test: no `<` left in the encoded nodes.

**Also added:**

- `CHANGELOG.md` (Keep a Changelog);
- `SECURITY.md` (private reporting; no storage and no network; output rules);
- an Install section in the README.

**Evidence (final code):**

- PHPUnit 146/146;
- PHPStan max: 0 errors;
- WP matrix 34/34; Joomla matrix pass;
- clean install `overall_rc=0`;
- pre-commit pass.

**Not covered:**

- the install was not done through the admin upload screens (CLI only; same installer code
  underneath);
- the clean install has no SEO plugin (the hosts are covered by the sandbox matrices);
- the request-path encoding was not exercised live (unit test only);
- nothing is published.

## Phase 3, step 13 — the Schema element in the Joomla builder UI (2026-12-11)

**Goal:** edit the Schema element in the real Joomla customizer, as already done on WordPress.

**Bug found (affects 0.1.0):**

- the customizer showed `seo_bridge` and `seo_schema` as unknown `?` elements, so they could
  not be added or edited on Joomla;
- cause: the system plugin loaded the YOOtheme module (`yootheme/bootstrap.php`) only for the
  site client, but the builder runs in the administrator (`com_ajax` customizer + its AJAX
  calls);
- the element list reaches the customizer as `window.yootheme.builder.elements`, written by
  YOOtheme's `LoadBuilderData` listener from `Builder::getTypes()` — not by `builder/schema`.

**Fix:** `SeoBridge::onAfterInitialise` loads the module for the site and the administrator,
but `booted` (head and schema output) stays site-only.

**Evidence (headed browser, Joomla sandbox):**

- after the fix, `yootheme.builder.elements` has 63 types, including `seo_bridge` and
  `seo_schema` in the System group; the template shows "SEO" and four "Schema" items with
  their icons;
- show/hide: Product shows only Name, Description, Image, Brand, SKU, GTIN; switching to Event
  shows only the Event fields; back to Product restores them;
- edit + Save Layout: name "UI mug", price "12,50", currency "usd" → front end
  `"name": "UI mug"`, `"price": "12.50"`, `"priceCurrency": "USD"`;
- fixture restored by the Joomla matrix (pass, including `--product "Bridge test mug"`);
- WP matrix pass; clean install `overall_rc=0`; pre-commit pass;
- admin and site pages return 200 with no PHP warnings from the plugin.

**Add element (follow-up, same day, on 0.1.1):** the element picker lists SEO and Schema in
the System group; picking Schema adds it to the column and it opens with type Event and empty
fields. The change was discarded (Cancel → OK); the front end kept one node of each type and
the Joomla matrix passed. The only console errors are YOOtheme's own `customizer.js`
("Permissions policy violation: unload"), not the plugin's.

**Not covered:** the clean install does not open the Joomla customizer.

## Release 0.1.1 — Joomla builder fix (2026-12-11)

Patch release for the step 13 bug. Version bumped in both manifests, README and CHANGELOG.
Two builds gave identical sums:

```
932ebc4d587eb6f8a9f492f44fd64bac364c096a1390c3c0748fa06cb5e73fe3  seo-bridge-joomla-0.1.1.zip
11abf99b7ed5bf1c27c9b6d796910d38f02042838d5d6b4747726fdb3c34e55e  seo-bridge-wordpress-0.1.1.zip
```

Clean install from these zips: WP and Joomla plugins at 0.1.1, `overall_rc=0`, teardown done.
Not published.

## Phase 3, step 14 — live dedup against a host business node (2026-12-11)

**Goal:** check, on a real host, that our LocalBusiness is dropped when the SEO plugin already
describes the same business.

**What the hosts emit:**

- Rank Math free, Local SEO module, "Company" + a business type: on singular pages the publisher
  is `[<type>, "Organization"]` (e.g. `["Florist", "Organization"]`) named after the knowledge
  graph name; Rank Math offers far more subtypes than our 25;
- Yoast free and Joomla core: a plain `Organization` publisher (no local business);
- Yoast Local SEO (paid, not in the sandbox): `["Organization", "Place", <type>]`, already covered
  by the Place rule.

**Probe (Rank Math, same name):** Bakery → 1 node (theirs), deduped; Florist → 2 nodes
(`["Florist","Organization"]` + our Bakery): a duplicate, because Florist is outside our list.

**Fix:** a host node also counts as a business when it is an Organization with another type next
to it, except Person (Rank Math's person-on-singular shape). A plain Organization, a
Person + Organization, or a WebPage with the same name keeps our node, which adds address, hours
and geo the publisher does not have. Unit tests for both sides.

**Permanent live check:** `dev/fixtures/rankmath-local.php` (on/off, original settings kept in an
option until "off", also called by the matrix trap) + `check_schema.py --host-business <name>`
(exactly one node with the name, not ours). In the Rank Math run of the WP matrix:

- `rankmath-local-dedup` (Florist, same name) — negative control first, on the deployed copy
  without the fix: **fail** with both nodes listed; with the fix: pass, 9 nodes;
- `rankmath-local-other-name` (Florist, another name): our node stays — pass.

WP matrix 36/36, Joomla matrix pass, clean install `overall_rc=0`, PHPUnit 148/148, PHPStan max 0.

**Two sandbox findings on the way:**

- WP-CLI ran out of its 128M default with the shared sandbox's plugin set (both SEO plugins on
  during a switch): the matrix now runs it with `memory_limit=512M`;
- the fixed 2000-01-01 zip mtime kept the old code in opcache after a `docker cp` deploy
  (opcache revalidates by mtime). A site updating through an extractor that restores zip mtimes
  (WordPress's PclZip fallback) would hit the same. `bin/build.sh` now stamps the last commit's
  time (`SOURCE_DATE_EPOCH` convention): still reproducible (two builds, identical sums), and newer
  on every release.

**Not covered:** Yoast Local SEO (paid) live; other SEO plugins (AIOSEO, SEOPress).

## Release 0.1.2 — host business dedup + commit-time zip mtimes (2026-12-11)

Patch release for step 14. The zips now carry the release commit's time, so their sums are only
known after that commit: they are recorded in the annotated tag `v0.1.2`, and `bin/build.sh` on a
checkout of the tag reproduces them.

## Phase 4, step 1 — AIOSEO and SEOPress adapters (2026-12-11)

**Hosts:** All in One SEO 5.0.6.2 and SEOPress 10.4, free versions from wordpress.org (both older
than 7 days), installed inactive in the sandbox; the matrix activates one SEO plugin at a time.

**Bug found first (0.1.x):** neither was detected, so the bridge ran its "no SEO plugin" mode next
to them. Negative control (matrix before the adapters): AIOSEO 21 failures — duplicate
description/og:title/og:description, builder title lost, two BreadcrumbLists, typed nodes not
linked to the page, "no structured data" switch ignored.

**Integration points** (read from each plugin's code; summary):

| | AIOSEO | SEOPress |
|---|---|---|
| Title | `aioseo_title` (final string; the post's own title swapped, template kept) | `seopress_titles_template_replace_array` (`%%post_title%%`/`%%title%%` positions) |
| Description | `aioseo_description` (also og/twitter) | `seopress_titles_desc` (og/twitter derive) |
| Image | `aioseo_facebook_tags` / `aioseo_twitter_tags` | `seopress_social_og_thumb` / `…twitter_card_thumb` (HTML block) |
| Set by hand | table `aioseo_posts` via `aioseo()->meta->metaData->getMetaData()` | `_seopress_*` post meta |
| JSON-LD | one graph, `aioseo_schema_output`; `aioseo_schema_disable` | no page graph: bridge's own block; schema blocks emptied for the switch |

**Gotchas:**

- AIOSEO replaces smart tags (`#tag`) in every JSON-LD string after the filter, then unescapes
  `&#35;`: our typed nodes are escaped with its convention first.
- AIOSEO's page image is inline (`WebPage.image`, `#mainImage`, referenced by
  `primaryImageOfPage`); `PrimaryImage` now updates inline page/post images that showed the old
  page image (unit test), and `check_schema.py` resolves nested `@id`s.
- AIOSEO: one description filter serves meta, og and twitter; with any description set by hand,
  the bridge leaves all three alone (conservative).
- With SEOPress active, `wp plugin list` prints nothing (exit 0): the matrix reads plugin state
  with `--skip-plugins`.
- Shared sandbox: other sessions switch plugins and upload images during runs. `use_host` retries
  once (it caught two real conflicts); the static-image fixtures are pinned to
  `test-image-5.jpg` (a White Label test image had become "the first other image").

**Evidence:** WP matrix 58/58 (Rank Math, Yoast, AIOSEO, SEOPress, standalone: head, bridge
image, page layout, set-by-hand wins, typed nodes, breadcrumbs, no-schema switch); Joomla matrix
pass; clean install `overall_rc=0`; PHPUnit 149/149; PHPStan max 0; no PHP warnings from the plugin.

**Not covered:** AIOSEO Pro and SEOPress PRO (paid: PRO schemas, breadcrumbs, Local SEO); SEOPress
graph mode (10.4 option); the "other SEO plugin" guard was not run live (The SEO Framework etc.
not installed); Rich Results Test on the AIOSEO graph.

## Phase 4, step 2 — Rich Results Test on the AIOSEO graph (2026-12-11)

Code-paste mode, no login (user-approved payload): the single `aioseo-schema` block of "Static test
post 14" with AIOSEO 5.0.6.2 active — AIOSEO's WebPage, BlogPosting, Organization, WebSite and
BreadcrumbList plus the bridge's Event, Product, Bakery and VideoObject merged into it.

| Rich result | Result |
|---|---|
| Product snippets | valid (non-critical warnings) |
| Merchant listings | invalid: only critical error "image URL not valid" — the localhost image, as with Yoast; plus optional description / shipping / returns |
| Articles | valid |
| Breadcrumbs | valid |
| Events | valid |
| Local businesses | valid |
| Organization | valid |
| Videos | valid |

The merge into AIOSEO's graph (escaped smart tags, `mainEntityOfPage` to `#webpage`) keeps every
type valid; the merchant listing still needs an image on a public URL (open item).

## Phase 4, step 3 — security floor YOOtheme Pro 5.0.53 (0.2.1, 2026-12-11)

YOOtheme Pro 5.0.0–5.0.52 have an unauthenticated RCE in the image handler (CVE-2026-102785,
CVSS 10); the bridge calls `Url::to` on builder image paths, so below 5.0.53 it now stays off.
Rule in `core/src/ThemeVersion.php` (unit-tested; unknown or malformed version fails closed).

- WordPress reads `app(Config)->get('theme.version')` at `after_setup_theme` 20.
- Joomla cannot: YOOtheme fills the Joomla theme config in `ThemeLoader::initTheme`, after
  `onAfterInitialise`, so the value is `null` there (first attempt switched the bridge off on
  5.0.56 — the matrix caught it). It reads `templates/yootheme/templateDetails.xml` instead, and
  before the "is YOOtheme booted" test, because the administrator dashboard does not boot YOOtheme
  and that is where the notice must show.

Evidence on the sandbox (YOOtheme 5.0.56):

| Check | WordPress | Joomla |
|---|---|---|
| Matrix on a supported version | 58/58 | 9/9 |
| Front end faking 5.0.52 | no bridge title, page 200 | no bridge title, no typed nodes, page 200 |
| Faking 5.0.53 | bridge on | — |
| Admin notice, logged-in admin | shown | shown (system warning) |
| Login screen | no notice | no notice |
| Log | one `seo_bridge.unsupported_yootheme level=WARN version=5.0.52` per admin request | same |

How the old version was faked without touching other sandbox users: WordPress — mu-plugin
`dev/fixtures/fake-yootheme-version.php`, active only for requests with the header
`X-Seo-Bridge-Fake-Yootheme`; Joomla — the template manifest's `<version>` swapped for the run and
restored by a trap (only the bridge reads it at runtime).

## Phase 4, step 4 — "other SEO plugin" guard, live with The SEO Framework 5.2.3 (2026-12-11)

TSF installed in the sandbox (inactive afterwards), Yoast switched off for the run and restored.
Bridge 0.2.1 detects it (`THE_SEO_FRAMEWORK_VERSION` → host `other`):

| Page | title / description / og:title | og:image / twitter:image | JSON-LD |
|---|---|---|---|
| static-test-post-14 (template) | 1 / 1 / 1, TSF's values | 1 / 1 | TSF `WebSite`+`WebPage`; bridge block `Event`, `Product`, `Bakery`, `VideoObject` |
| seo-bridge-page (own layout) | 1 / 1 / 1 | 0 / 0 | TSF only |
| sample-page (no layout) | 1 / 1 / 1 | 0 / 0 | TSF only |

No duplicated head tag: the guard works. Gap: on the post, TSF nests its own `BreadcrumbList` in
`WebPage` while the template's builder Breadcrumbs element prints RDFa, so the page describes two
breadcrumb lists (with Yoast / Rank Math / AIOSEO the theme's steps aside). Not an error for Google,
but it breaks the "one BreadcrumbList" rule; closing it needs a TSF adapter (read its graph, like
`HostSchema::record`).

## Phase 4, step 5 — Merchant listing with a public image (2026-12-11)

The only critical Rich Results error left (Yoast and AIOSEO runs) was the Product image on
`localhost`. To prove that, a copy of `test-image-5.jpg` alone was served by a local
`python -m http.server` (127.0.0.1) behind a temporary Cloudflare quick tunnel; the post's JSON-LD
(Yoast graph, bridge 0.2.1) was pasted in code mode with only the Product `image` switched to the
tunnel URL. Sandbox not exposed; tunnel and server stopped right after.

Result: **8 valid items**, Merchant listings **valid** (non-critical: optional `description`,
`hasMerchantReturnPolicy`, `shippingDetails`), plus Product snippets, Articles, Breadcrumbs,
Events, Local businesses, Organization, Videos. On a public site the bridge's merchant listing is
eligible as is.
