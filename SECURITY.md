# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Use the repository's private vulnerability reporting: "Security" tab, then "Report a vulnerability".
- No GitHub account? Write to security@yoolab.dev.
- Include the affected version, the CMS (WordPress / Joomla), the YOOtheme Pro version, and the
  steps to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Supported versions

Only the latest release gets security fixes.

## Scope notes

- **What the plugin promises:** on a page built with YOOtheme Pro, a client changes only texts, images and links of released
  elements. Any request by a client that changes something else on such a page, or that reads theme settings, templates, the
  library or the API key through YOOtheme, is in scope. So is a script or `uk-*` attribute that survives the cleaning.
- **Who is a client:** WordPress capability `yoolab_client_mode` without `edit_theme_options`; Joomla member of a chosen
  group without `core.admin` on `com_templates`.
- **Allowed on purpose:** what the person's own role allows outside builder pages (other posts and articles, trash,
  media uploads). SVG files are the exception on WordPress: a client's upload must be a plain drawing.
- **Fail closed:** when the YOOtheme version is unknown or below 5.0.60, a client gets no access to the builder.
- **Not a boundary:** the icons, dimmed elements and hidden buttons in the editor. The server decides.
- **Data:** the plugin sets no cookies, makes no external requests and logs no content, names or tokens.
