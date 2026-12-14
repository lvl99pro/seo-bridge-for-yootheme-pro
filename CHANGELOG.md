# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Joomla: **How it works** tab on the plugin's edit screen (System → Plugins → System - SEO Bridge
  for YOOtheme Pro): how the elements work, which value wins, the templates and builder articles
  that hold an SEO or Schema element (what each sets, static or dynamic) and a button that opens
  the YOOtheme customizer. Read-only.
- Joomla: **SEO Bridge** tab on the article edit screen naming the YOOtheme template (matched like
  the theme does: category with or without child categories, tags, language) or the article's own
  builder layout that feeds its search and social values.

### Changed

- Joomla: what was set by hand now wins over the SEO element, as with the WordPress SEO plugins. A
  Meta Description of the article, its category or its menu item stays (og:description follows
  it), and so does a Browser Page Title of the menu item that links to the page (og:title follows
  it). The site's global Meta Description is a default and is still replaced. Before, the element
  replaced both.

## [0.4.0] — 2026-12-13

Upgrading keeps every element and its stored values; nothing changes for sites on Yoast, Rank Math,
AIOSEO, SEOPress or no SEO plugin. Sites on The SEO Framework 5.0+ start getting the SEO element's
values in TSF's head (values typed in TSF still win).

### Added

- WordPress: **The SEO Framework** (5.0+) adapter. The SEO element feeds its title (posts; TSF keeps
  its separator and site name), meta and social descriptions and social image through TSF's public
  filters for generated values, so whatever was typed in TSF (post, term, home page) still wins and
  the bridge only outranks TSF's automatic excerpt and featured image. Schema elements join TSF's
  graph, linked to its WebPage node; "no structured data" removes TSF's JSON-LD. The admin help
  page and post box name TSF.

### Fixed

- The SEO Framework: the theme's breadcrumb schema (RDFa from the Breadcrumbs element, JSON-LD
  from the site breadcrumbs) now steps aside when The SEO Framework describes the breadcrumbs, so
  the page carries one BreadcrumbList instead of two. The SEO Framework nests it inside its WebPage
  node, which the host-graph check now reads.

## [0.3.0] — 2026-12-13

Upgrading keeps every element and its stored values (field names are unchanged). Sites on PHP
8.1 or 8.2 must move to PHP 8.3 first: WordPress refuses to activate the update and the Joomla
installer stops with a message, so nothing breaks half-way.

### Added

- WordPress: **Tools → SEO Bridge** help page — how the elements work, which value wins with the
  active SEO plugin, the templates and builder pages that hold an SEO or Schema element (what each
  sets, static or dynamic) and links that open them in the YOOtheme customizer. Read-only: the
  settings stay in the builder. "How it works" link on the Plugins screen.
- WordPress: **SEO Bridge** box on the post edit screen naming the YOOtheme template (matched like
  the theme does: type, terms, language) or the builder layout that feeds the post's SEO, and
  whether the SEO plugin's per-post values take priority.

### Changed

- **PHP 8.3 or newer is required** (was 8.1): PHP 8.1 is end-of-life and 8.2 ends on
  2026-12-31. Declared in the WordPress header, the Joomla install script and `composer.json`.
- **Author:** Lucas C.S. (https://github.com/lucascouts) in the WordPress plugin header and the
  Joomla manifest, which showed no author before.
- **Dev stubs wording and licence label:** `dev/stubs/` (PHPStan only, never shipped) is now
  described as hand-written declarations under the MIT licence, instead of signatures copied
  from YOOtheme Pro under GPL-2.0-or-later; stub return types match the real APIs. The README
  gains the non-affiliation notice, and `.gitattributes` keeps dev-only paths out of
  `git archive` exports.
- Both elements moved to the **Yoolab** group in the element picker, icons in #4f5bf0.
- Joomla: install script refuses Joomla below 5.4 and PHP below 8.1; plugin name, description and
  the YOOtheme version notice come from language files (en-GB); the plugin is built without the
  dispatcher constructor argument, which Joomla 7 removes.
- Schema element: date fields (event start/end, tickets on sale, price valid until, video upload
  and expiry) use YOOtheme's calendar picker instead of free text, and still accept dynamic
  dates. The calendar's value (UTC with milliseconds) is shown back in the site time zone, so a
  date-only output keeps the day that was picked; any other explicit offset is kept.

### Fixed

- Archive templates (category, tag, author) on WordPress: the queried term or user ID was used as
  a post ID, so a hand-set value on an unrelated post with the same number could block the bridge
  description/image, and with AIOSEO the wrong text could be swapped in the title. Hand-set values
  are now read from the term (Yoast taxonomy meta, Rank Math / SEOPress term meta); the bridge title
  applies to posts only (archive title templates use term variables).
- Text with invalid UTF-8 no longer loses the whole value (the bad bytes become "?").
- SEOPress: the bridge title is escaped like SEOPress's own values before it reaches `<title>`.
- Schema element: no more empty tabs. YOOtheme draws every tab whatever the type, so *Hours*,
  *Location* and *Offer* sat empty for the types that do not use them. The fields now live in two
  tabs, *Content* and *Details*, both filled for every type; field names and stored values are
  unchanged.

### Security

- Error logs carry the request path only, never the query string (Joomla logged the full URL).

## [0.2.1] — 2026-12-11

### Security

- Refuses to run on YOOtheme Pro below **5.0.53**: 5.0.0–5.0.52 have an unauthenticated remote
  code execution in the image handler (CVE-2026-102785, CVSS 10), and the bridge resolves builder
  image paths through it. On those versions the plugin registers no element and prints nothing;
  an unknown version is treated the same way. Administrators allowed to update the theme
  (WordPress) or manage extensions (Joomla) see a notice — never on the login screen — and admin
  requests log `event=seo_bridge.unsupported_yootheme level=WARN version=… minimum=5.0.53`.
  WordPress reads the version from YOOtheme's config; Joomla from the template manifest, because
  YOOtheme fills its Joomla theme config only after the bridge has to boot.

## [0.2.0] — 2026-12-11

### Added

- **All in One SEO** (Lite/Pro) and **SEOPress** (free/PRO) on WordPress, with the same rule as
  Yoast and Rank Math (a value set by hand in the SEO plugin wins):
  - AIOSEO: title (the post-title part of the user's template), description, og/twitter image,
    JSON-LD graph (primary image, typed nodes linked to the page, "no structured data" switch);
  - SEOPress: title (`%%post_title%%` variable), description, og/twitter image; typed nodes in
    the bridge's own JSON-LD block (SEOPress free has no page graph); "no structured data" switch.

### Fixed

- With AIOSEO or SEOPress active, 0.1.x printed a second set of description / og:* tags next
  to the SEO plugin's, and the builder title was lost; with AIOSEO, the theme's breadcrumbs
  doubled the plugin's BreadcrumbList. Other known SEO plugins without an adapter are now left
  alone instead of getting duplicate tags.
- Hosts that inline the page image (AIOSEO's WebPage and post `image`) get the bridge image there
  too, not only in `primaryImageOfPage`.

## [0.1.3] — 2026-12-11

### Changed

- Licence: MIT (was GPL-2.0-or-later). The PHPStan stubs in `dev/stubs/` keep their upstream
  licence; they are not part of the packages.

### Added

- CI on GitHub Actions: lockfile age, PHP syntax, shellcheck, PHPUnit, PHPStan, release build.

## [0.1.2] — 2026-12-11

### Fixed

- A LocalBusiness was output twice when Rank Math's Local SEO described the same business with
  a type outside the element's list (e.g. `["Florist", "Organization"]`); the host's node now wins.
- Release zips stamp files with the last commit's time instead of a fixed 2000-01-01, so an
  update never keeps the previous version's code in opcache.

## [0.1.1] — 2026-12-11

### Fixed

- Joomla: the SEO and Schema elements showed as unknown (`?`) in the builder, because the
  plugin registered them only on the site; they are now registered in the administrator too.

## [0.1.0] — 2026-12-11

First packaged version, for WordPress and Joomla.

### Added

- **SEO element** (builder group *System*, renders nothing). It feeds the page title, meta
  description and social image from layout or dynamic-template fields:
  - to **Yoast** and **Rank Math** on WordPress, or the core head when no SEO plugin is active;
  - to the core head and schema.org graph on Joomla.

  A value set by hand in the SEO plugin always wins; otherwise the element's value replaces the
  plugin's automatic one.
- The JSON-LD primary image follows the social image (Yoast, Rank Math).
- A per-page **"Remove all structured data"** switch.
- The theme's breadcrumb schema steps aside when the SEO plugin already describes the breadcrumbs.
  The visible trail stays.
- **Schema element** with typed structured data, merged into the SEO plugin's graph or printed on
  its own:
  - **Event**: status, attendance, an Offer with availability and the on-sale date;
  - **Product**: one Offer, brand, SKU, GTIN, condition;
  - **Local business**: 25 subtypes, opening hours typed one group per line, coordinates;
  - **Video**: one URL field for YouTube (thumbnail derived), Vimeo or a file; durations like
    `4:35`.

  Required fields are enforced: without them no node is output. All four types pass Google's Rich
  Results Test.

### Security

- Every URL in the structured data is absolute and script-safe: quotes and angle brackets are
  rejected or percent-encoded, including the page URL built from the request.
- One failing Schema element is skipped and logged; it never breaks the page.

[0.1.0]: docs/spike-phase0.md
