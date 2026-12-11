# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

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
