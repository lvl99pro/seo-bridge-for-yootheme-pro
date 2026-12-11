# SEO Bridge for YOOtheme Pro

Open-source bridge (GPL-2.0-or-later) between YOOtheme Pro and the SEO plugin your site already
uses. It feeds that plugin with values it cannot see in a YOOtheme site: dynamic-template fields
as title, description and social image. It does **not** replace your SEO plugin.

**Status:** phase 0 spike — see [docs/spike-phase0.md](docs/spike-phase0.md). Not for production.
Plan: [`../docs/research/2026-12-10-seo-bridge-plan.md`](../docs/research/2026-12-10-seo-bridge-plan.md).

## Layout

| Path | What |
|---|---|
| `core/` | CMS-agnostic PHP (also meant for the static exporter) |
| `yootheme/` | YOOtheme module: the invisible "SEO" builder element |
| `wordpress/` | WordPress plugin adapter (Yoast + standalone) |
| `joomla/plg_system_seobridge/` | Joomla system plugin adapter (standalone) |
| `bin/build.sh` | assembles installable plugins into `dist/` |
| `bin/check_head.py` | end-to-end head assertions against a running site |
| `dev/fixtures/` | sandbox fixtures used by the spike |

## Build and check

```bash
bin/build.sh
bin/check_head.py <label> <url> "<expected title>" "<expected description prefix>"
```
