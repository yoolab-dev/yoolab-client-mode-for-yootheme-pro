# Yoolab Client Mode for YOOtheme Pro

Your client opens the YOOtheme Pro builder and can change only the texts, images and links you released. The layout,
the styles and every other setting stay with you. For WordPress and Joomla, open source (MIT).

**Website:** [yoolab.dev/plugins/client-mode](https://yoolab.dev/plugins/client-mode/) · **Guide:** [yoolab.dev/docs/client-mode](https://yoolab.dev/docs/client-mode/)

**Status:** early (0.x), tested on real sites. Install the zip for your CMS from the
[latest release](https://github.com/yoolab-dev/yoolab-client-mode-for-yootheme-pro/releases/latest).

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with them;
it only uses YOOtheme Pro's extension points and ships no YOOtheme code.

Changes: [`CHANGELOG.md`](CHANGELOG.md).

## Requirements

| | Minimum |
|---|---|
| YOOtheme Pro | 5.0.60 (older 5.0.x have critical security flaws) |
| WordPress | 7.2 |
| Joomla | 5.4.12 or 6.2.2 |
| PHP | 8.4 |

Without YOOtheme Pro the plugin does nothing. With an older version, clients cannot use the builder.

## Set up

**0. Install.** WordPress: Plugins → Add New → Upload Plugin, then activate. Joomla: System → Install → Extensions, then enable
*System - Yoolab Client Mode for YOOtheme Pro* under System → Plugins.

**1. Say who is a client.**

| CMS | Where |
|---|---|
| WordPress | Give the person the role **Editor**, then tick **This user is a client** on Users → Edit (or Add New). It is the capability `yoolab_client_mode`, so a role editor can give it to a whole role. A role that cannot edit, such as Subscriber, gets no way in |
| Joomla | Create a user group below **Manager**, choose it in System → Plugins → *System - Yoolab Client Mode for YOOtheme Pro* → **Client groups**, and put the person in it |

People who manage the theme (WordPress `edit_theme_options`; Joomla Super Users and administrators of the
templates component) are never clients, whatever is ticked.

**2. Release the content.** In the builder, open an element and tick **Advanced → Client can edit**. On a section, row,
column or grid it covers everything inside, and the background image and title of a section or column too; a single grid item can be released on its own. Nothing is released until you do this.
An element that is released by what is around it says so next to the checkbox, and offers **Keep locked**: tick it to leave that element and everything inside it out of the release. A pencil marks what is released and has something a client can change. Clients see a lock on the other elements.

**3. Tell the client where to start: "Edit content".**

| CMS | Where the client finds it |
|---|---|
| WordPress | Admin menu, page list, page editor, and the admin bar on the page itself |
| Joomla | Dashboard, and the YOOtheme button of the article form |

A client's save goes live at once. There is no approval step.

## What a client can and cannot do

| Can | Cannot |
|---|---|
| Change texts, images, videos and links of released elements, grid items included | Add, remove, copy or move anything |
| See the change in the preview before saving | Change styles, settings, CSS, attributes or dynamic content |
| Edit the pages they may already edit in the CMS | Open templates, header, footer, menus, the library or the theme settings |
| | Edit HTML and Code elements, even when released |

Text is cleaned on save: no scripts, and no `uk-*` attributes. Titles are plain text, line breaks (`<br>`) included. Images must come from the site's own media folder, videos from there, YouTube or Vimeo. Links may
be pages of the site, web addresses, `mailto:`, `tel:`, `sms:` and `whatsapp:`. A value that is not allowed is
refused with a message, and the page keeps the old one.

**Stays with you, even when released:** the Search, Menu, Breadcrumbs, module, HTML and Code elements, icons, filter tags, what a
newsletter form does after sending, and fields filled by dynamic content.

### Good to know

- **If the plugin itself fails**, for example after an interrupted update, clients get no builder and cannot change a page that
  has a layout. Visitors and you go on as usual. The PHP error log has a line with `"event":"failed"`; installing the plugin
  again usually repairs it.

- **Joomla's Manager group.** By default it can open YOOtheme's whole customizer, API key included. That is how Joomla and
  YOOtheme set it up. A Manager in a client group is limited by this plugin; any other Manager is not.
- **The mark is part of the element.** Copy an element that is ticked itself, or save it to the library, and the copy is released
  too. An element released only through its section, row, column or grid loses that when you move it elsewhere.
- **Deactivating the plugin** gives clients back their plain CMS rights. On WordPress an Editor can then
  replace a builder page through the block editor; on Joomla a Manager gets the whole customizer.
- **Only builder pages are guarded.** Other posts and articles, and actions such as moving a page to the trash,
  follow the person's normal role.
- **You save a page while a client has it open:** YOOtheme tells the client that the page has been updated. **Save** there puts the
  client's released texts, images and links into your newer version, and nothing else. If you added, moved or removed elements,
  the save is refused with a message: the client copies the new texts, reloads and enters them again.
- **Copying a builder page and restoring an earlier version** are for you only. A client who tries gets a message that says so. The same
  goes for typing into the CMS's own editor on a builder page; its title and other fields still save.
- **Unticking a client** gives that person the plain rights of their role again, over builder pages too.

## Updates

New releases show up where the CMS lists updates. For that, the site asks this repository on GitHub for a small file with
the newest version. GitHub sees the server's IP address, as with any request; on WordPress the site's address is not sent.
The downloaded zip must match the checksum in that file. Versions up to 0.2.1 for WordPress do not look for updates: install
the next one by hand, once. WordPress in a network (multisite): activate the plugin for the network, or the network admin
sees no notice.

## How it works

The server never trusts the browser. On save and on preview it takes the *stored* layout, copies only the released values
from the request into it, cleans them, and ignores the rest. If the submitted layout has another structure, it answers 422.
The CMS's own editors and APIs go through the same guard, so a client cannot go around the builder.

The pencils and the locks are only comfort: if a YOOtheme update breaks them, the protection stays.

Client saves, and content refused in the builder, the CMS's own editors and their APIs, are written to the PHP error log as one JSON line (`"plugin":"clientmode"`), with ids and
field names only.

## Development

```bash
composer install && npm ci  # npm: axe-core for the suite in the browser, nothing of it is shipped
composer check              # pint, PHPStan level 10 (PHP 8.4, against WordPress's and Joomla's own code), unit tests
composer mutate             # do the unit tests notice when the core is wrong? (needs Docker, or PHP with pcov)
bin/build.sh all 0.0.0-dev  # dist/: both zips, their update files, SBOMs and SHA256SUMS
tests/e2e/run.sh            # real WordPress and Joomla, side by side: attacks, injected faults, the editor in a browser,
                            # the keyboard and axe-core with the plugin off and on
tests/e2e/upgrade.sh        # published release -> this one -> a later one, through each CMS's updater, and the refusal
                            # one step below each minimum
```

`modules/clientmode` decides (who, which routes, which fields, how layouts are merged) and calls no WordPress or Joomla
function; `modules/clientmode-wordpress` and `modules/clientmode-joomla` apply it.

**Unit tests.** A deprecation, a notice or a warning fails them, on every PHP. CI runs them on PHP 8.4 and, in the job
`newest-php`, on the newest PHP.

**Mutation testing.** `composer mutate` changes the core and the update notice one detail at a time (`>` becomes `>=`, a
call is removed) and runs the unit tests against each of some 960 changes. The score is the share the tests noticed: 85.0 %
today, and a run below the minimum in `tests/mutation/settings` fails. When it falls, a change came without a test that
would notice it going wrong; the run names each change that got through. How to read it, and which ones are known to
stay: [`tests/mutation/README.md`](tests/mutation/README.md). It runs before every push of plugin code, and CI runs it
in its own job.

**Languages.** English is the source and the fallback; Brazilian Portuguese, Spanish and German ship with the plugin.
The builder and the texts both CMSs share are in `modules/clientmode/languages/<locale>.json` (the English text is the
key), what only WordPress shows in `build/wordpress/languages/` (after a change: `msgfmt -c -o <name>.mo <name>.po`), what
only Joomla shows in `build/joomla/language/`. `languages/client.json` and `languages/client/<locale>.json` are something
else: they replace a few of YOOtheme's own texts, for a client only. `tests/Unit/TextsTest.php` fails when a text lacks a
translation. A text only says what was refused; nothing is allowed or refused because of one.

**The lab** ([`tests/e2e/`](tests/e2e/README.md), local only: YOOtheme Pro is commercial) has five sites. Two of them run the
newest PHP, set to report everything; every suite fails when PHP logs anything that names the plugin.

## Licence

MIT, see [`LICENSE`](LICENSE) and [`NOTICE`](NOTICE).
