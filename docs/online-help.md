# Online Help

The question mark in the head of a page opens the help beside the page. It is only there when the page has a help file.

## Files

`translations/<language>/help/<page>.html`, where the page is the first part of the URL: `/player/device-management/5` has the file
`translations/en/help/player.html`. If the file is missing in the language of the user, the English one is shown.
`/playlist-item/composer/5` is the editor of the templates and takes `templates.html` (`HelpBuilder::SHARED_FILES`).

The file is a piece of HTML with a `<h1>`, without `<html>` and `<body>`. It is part of the source code and is not escaped: never put
input of users into it. Inline scripts are blocked.

A translation keeps the headings and the ids of the English file (`HelpFilesTest`). Names of buttons and fields are the ones of the
`.ini` files of the language.

Write `{PRODUCT_NAME}` instead of garlic-hub: an admin can change the name on the branding page. Only the links keep it.

The help is short and says what the page does not show. The details are in the documentation on garlic-signage.com: the last line of
every file links to its page there.

## Sections

The help opens at the first section which exists: the one of the open tab, of the part of the page with `data-help`, of the page.
Else it opens at the top:

| Page                                                           | id                                     |
|----------------------------------------------------------------|----------------------------------------|
| `/player`                                                      | none, the top                          |
| `/player/device-management/5`                                  | `help-device-management`               |
| its tab `data-tab="commands"`                                  | `help-device-management-commands`      |
| `/playlists/compose/5` with an element `data-help="multizone"` | `help-compose-multizone`               |
| the dialog of `/mediapool` with `data-help="upload"`           | `help-upload`, its tabs `help-linkTab` |

A modal dialog gets its own question mark when it, or an element in it, has `data-help` and the section exists. It needs a
`<header>` with a `.close-button`. The share dialog has `help-share` and the versions `help-versions` in the file of every module.

## Images

They are in `public/images/help/` and are included with `/images/help/<name>.png`. Use them sparingly: a screenshot has the language in which
it was taken (`player-menu.png` English, `player-menu-de.png` German and so on) and has to be taken again when the page changes.

## Code

`Shared\Layout\HelpBuilder` finds the file, `templates/layouts/main_layout.mustache` has the panel and `public/js/core/HelpPanel.js` opens it.
