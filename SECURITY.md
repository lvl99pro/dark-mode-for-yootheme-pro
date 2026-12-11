# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Once the repository is published, use its private vulnerability reporting: "Security" tab, then
  "Report a vulnerability".
- Include the affected version, the CMS (WordPress / Joomla), the YOOtheme Pro version, and the
  steps to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Scope notes

- **Network and storage:** the plugin sets no cookies and makes no external requests. The visitor's
  choice is stored in `localStorage['darkmode']`, which counts as a functional preference.
- **Capture and remove:**
  - WordPress: they require the `edit_theme_options` capability and a nonce;
  - Joomla: they run only in the administrator, through `com_ajax`, and require `core.admin` plus
    Joomla's form token. The template style id must belong to a YOOtheme Pro site style;
  - the handler only writes fixed file names (`theme.{id}.alt[.diff][.rtl].css`) into
    `wp-content/uploads/darkmode/` (Joomla: `images/darkmode/`), so no request input reaches a path.
- **Captured sheets:** before a sheet is served, the plugin checks that:
  - it starts with YOOtheme's compiled-sheet header;
  - it is at most 2 MB;
  - it contains no `</style` and no `<script`.
- **Inline head script:** it is a static file and contains no server-provided values.
