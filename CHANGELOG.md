# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- **Brazilian Portuguese, Spanish and German.** What a client reads in the builder, the marks and settings of the agency,
  every refusal, the user profile and the notices now appear in the language of the person who is signed in, on WordPress
  and on Joomla, the installer's messages included. Other regions of these languages (Portugal, Mexico, Austria) get the
  same texts in the builder, and every other language stays in English. What a client may change is the same in every
  language, also when a language file is missing or damaged.

## [0.3.1] - 2027-01-01

### Changed

- **WordPress 7.2 or newer is required** (it was 6.7). A site on an older WordPress keeps the version it has and gets no
  further updates, security fixes included: update WordPress first.
- **Joomla: new versions are offered on Joomla 5.4 and on 6.2 or newer only.** The installer already asks for Joomla 5.4.12
  or 6.2.2. A site on Joomla 6.0 or 6.1 is no longer offered an update that it would refuse to install.
- The code is now checked against WordPress's and Joomla's own code, on both Joomla lines, and for functions they have
  deprecated; it was checked against signatures written by hand. Where a CMS promises less than those signatures did, the
  code now checks what it gets. Nothing changes on your site.
- Development: the unit tests are now tested themselves. `composer mutate` puts some 960 small faults into the core (what a
  client may open, which values are taken from what the browser sends, how they are cleaned) and the update notice, one at a
  time, and fails when the tests notice fewer than 85 % of them. Nothing changes on your site.
- Development: a deprecation or a notice now fails the unit tests on every PHP. The test lab has two more sites, a
  WordPress on PHP 8.6 and a Joomla on PHP 8.5, where every suite fails when PHP reports anything about the plugin. The
  upgrade test proves on real sites that a site one step below the minimum is refused. The lab's images get their updates
  like every other dependency. Nothing changes on your site.
- Development: the builder is now tested in Chrome, Firefox and WebKit with the keyboard and with axe-core, for the agency
  and for a client, against YOOtheme's builder without the plugin. Nothing changes on your site.
- Development: the browsers and the upgrade test can run at the same time, each on its own copy of the lab (`LANE=<n>`).
  Nothing changes on your site.

## [0.3.0] - 2026-12-30

### Changed

- **WordPress 6.7 or newer is required** (it was 6.4).
- **PHP 8.4 or newer is now required** (it was 8.3). A site on PHP 8.3 keeps the version it has and gets no further
  updates: raise PHP first. Neither CMS installs this version on an older PHP.
- **Author:** Yoolab (https://yoolab.dev, hello@yoolab.dev) in the plugin headers and the licence. Nothing changes on your site.

### Added

- **Notice of new versions on WordPress.** The plugins screen shows new releases, with WordPress's own "update now" and
  automatic updates (off until you turn them on). The downloaded file must match the checksum of the release, or nothing
  is installed. Versions up to 0.2.1 do not look for updates on WordPress: install this one by hand, once. Joomla already
  shows new releases under *System → Update → Extensions*.
- Each release comes with a list of what is inside it (SBOM, CycloneDX format).

### Fixed

- **A damaged installation locks clients out instead of letting them in.** After an interrupted update, for example, nobody
  can check what a client sends. On Joomla, YOOtheme Pro alone would then have opened its whole builder to clients below
  Manager. Now clients get no builder and cannot change a page that has a layout until the plugin is installed again.
  Visitors and the agency go on as usual, and administrators of WordPress see a notice.
- **A fault in the plugin no longer takes a page or the agency's builder down.** The PHP error log gets one line that names
  the fault. Running out of memory or time cannot be caught this way.
- WordPress networks (multisite): uninstalling takes the client permission away on every site, not only on the main one.
- **Joomla shows when an update fixes a vulnerability**, also to a site that skipped the release with the fix.

## [0.2.1] - 2026-12-29

### Security

Update if people you do not fully trust edit pages as clients.

- **A text could carry a script into the page.** A text that looks like the address of an image or link, typed into a title, an
  alternative text or a link title, could end its place in the page and run as a script for every visitor. YOOtheme Pro completes
  such addresses in the finished page and did it inside texts too. Affected: WordPress, and Joomla only when its plugin
  "System - SEF" is off (it is on by default).
- **WordPress: an SVG file could carry a script into the page.** YOOtheme Pro accepts SVG files from everybody who may upload, and
  its option "Make SVG stylable with CSS" prints them into the page. SVG files a client uploads are now checked: a file with
  anything besides a drawing is refused, with the reason. Joomla checks them itself. The agency's uploads are not touched.
- **An address of several megabytes in a link kept the server busy** for minutes. Links are now limited to 8,192 characters.

**After the update**, look once through the texts and SVG files that such clients saved earlier: what is already stored is not
changed, and saving a page without editing the text does not clean it. Delete or retype what looks odd.

## [0.2.0] - 2026-12-28

Tested with YOOtheme Pro 5.0.60 on WordPress 7.2, Joomla 6.2.2 and Joomla 5.4.12.

### Added

- "Keep locked": release a whole section, row, column or grid and leave single elements or items in it out. The agency sees a lock
  on them in the builder. It wins over every "Client can edit" on the element and inside it.
- More content for clients: videos (a file of the site, YouTube or Vimeo) with poster image and title, table headings, the date and
  labels of a countdown, the texts of a newsletter form, places on a map, link titles, and the elements inside a Sublayout.

### Changed

- **After the update**, clients can also edit this content in everything that is already released. Tick "Keep locked" where you do
  not want that.

## [0.1.2] - 2026-12-28

Tested with YOOtheme Pro 5.0.60 on WordPress 7.2, Joomla 6.2.2 and Joomla 5.4.12.

### Added

- The agency sees next to "Client can edit" when an element is already released by the section, row, column or grid around it.

### Fixed

- A line break (`<br>`) in a title stays when a client edits the title.
- "Client can edit" is offered on pages only. In templates, the footer, menu items, widgets and modules it had no effect.
- WordPress: the classic editor and XML-RPC say when they did not take over a client's change to a builder page. Before, the page
  kept its content without a word.
- The log also shows what the block editor and the revision screen refused, and a client's save only once YOOtheme has stored it.

## [0.1.1] - 2026-12-28

Tested with YOOtheme Pro 5.0.60 on WordPress 7.2, Joomla 6.2.2 and Joomla 5.4.12.

### Fixed

- Accessibility of the client's editor: elements a client cannot edit carry a lock with a name for screen readers and stay
  readable, instead of only being paler; help texts have enough contrast; the panel of an element shows its title; a finger
  scrolls the list on touch screens.
- A text filled by dynamic content says so in the client's panel, instead of being missing without a word.
- A page without a layout tells a client that there is nothing to edit. "New Layout", "Library" and "Open Templates" are gone.
- WordPress: a client whose role cannot edit (Subscriber) no longer gets "Edit content", which led to an error page. The user
  screen says why.

## [0.1.0] - 2026-12-28

First release, for WordPress and Joomla. Tested with YOOtheme Pro 5.0.60 on WordPress 7.2, Joomla 6.2.2 and Joomla 5.4.12.

### Added

- "Client can edit" on every builder element (Advanced tab); on a section, row, column or grid it covers what is inside.
- Clients change texts, images and links of released elements in YOOtheme Pro's own builder, with live preview. The server
  rebuilds the page from the stored layout and refuses another structure.
- Choose clients: checkbox on the user screen (WordPress), user groups in the plugin settings (Joomla).
- "Edit content": admin menu, page list, page editor and admin bar (WordPress); dashboard and article form (Joomla).
- A pencil on released elements, for the agency and the client. Clients see the others dimmed, and no buttons to add, copy,
  move or delete.
- What clients type is cleaned: no scripts, no `uk-*` attributes, images from the site's own media folder only.
- Builder pages are guarded for clients in the CMS's own editors and APIs too.
- Clients read why something was not saved: an image or link that is not allowed, a page whose structure changed meanwhile, and
  copying, restoring or typing over a builder page outside the builder. The stored content stays as it was.
