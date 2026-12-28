# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- "Client can edit" on every builder element (Advanced tab); on a section, row, column or grid it covers what is inside.
- Clients change texts, images and links of released elements in YOOtheme Pro's own builder, with live preview. The server
  rebuilds the page from the stored layout and refuses another structure.
- Choose clients: checkbox on the user screen (WordPress), user groups in the plugin settings (Joomla).
- "Edit content": admin menu, page list, page editor and admin bar (WordPress); dashboard and article form (Joomla).
- A pencil on released elements, for the agency and the client; clients see the others dimmed.
- Builder pages are guarded for clients in the CMS's own editors and APIs too.
- Clients read why something was not saved: an image or link that is not allowed, a page whose structure changed meanwhile, and
  copying, restoring or typing over a builder page outside the builder. The stored content stays as it was.

### Fixed

- WordPress: a client could hide a whole page layout, scripts included, inside the address of a released image or the
  description of a media file. Such an address is now refused, and a layout in a client's media description too.
  If you tried a development build with real clients, update and check the pages they saved.
- Both CMSs: text typed by a client could turn into live HTML for visitors: quotes in an image's alt text, encoded tags
  in a title or text shown in a lightbox, and links with a hidden `javascript:`. All are now stored as harmless text or
  refused. Text saved with an earlier development build stays as it is until it is edited: check those pages.
- "a < b" or "<3" typed by a client no longer cuts off the rest of the text.
- Joomla: with a malformed preview request a client could preview theme settings, templates and modules of their own,
  scripts included. The preview now takes nothing but the page. Nothing was published this way.
