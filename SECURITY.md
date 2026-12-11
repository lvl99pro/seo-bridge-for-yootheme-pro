# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Once the repository is published, use its private vulnerability reporting: the "Security" tab,
  then "Report a vulnerability".
- Include the affected version, the CMS (WordPress / Joomla), the SEO plugin and its version, the
  YOOtheme Pro version, and the steps to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Scope notes

- **No storage, no network.** The plugin writes no options, post meta, files or cookies, and makes
  no external requests. It reads the builder layout and the current request URL only.
- **Output.** The plugin prints into the page `<head>`, through the SEO plugin's filters, or into
  its own JSON-LD block:
  - text values go through tag stripping and entity decoding, so they hold no markup;
  - URLs must be absolute http(s). Quotes, angle brackets, backslashes and backticks reject a URL;
    spaces and non-ASCII characters are percent-encoded. The page URL built from the request is
    percent-encoded the same way;
  - the plugin's own JSON-LD blocks are encoded with `JSON_HEX_TAG | JSON_HEX_AMP`, so a value
    cannot close the `<script>` element even if it got past the checks above.
- **Who sets the values.** Only users who can edit YOOtheme layouts and templates. Dynamic
  content can bring in post or article data written by other users; it goes through the same
  checks.
- **Failures.** A Schema element that throws is skipped and logged as
  `event=seo_bridge.schema_error level=ERROR`; the page keeps rendering.
