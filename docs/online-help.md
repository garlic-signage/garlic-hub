# Online Help

The question mark in the head of a page opens the help beside the page. It is only there when the page has a help file.

## Files

`translations/<language>/help/<page>.html`, where the page is the first part of the URL: `/player/remote/5` has the file
`translations/en/help/player.html`. If the file is missing in the language of the user, the English one is shown.

The file is a piece of HTML with a `<h1>`, without `<html>` and `<body>`. It is part of the source code and is not escaped: never put
input of users into it. Inline scripts are blocked.

## Sections

The help opens at the section with the id of the page and its open tab. If there is none, at the one of the page, else at the top:

| Page                             | id                           |
|----------------------------------|------------------------------|
| `/player`                        | none, the top                |
| `/player/remote/5`               | `help-remote`                |
| its tab `data-tab="commands"`    | `help-remote-commands`       |

## Images

They are in `public/images/help/` and are included with `/images/help/<name>.png`. Use them sparingly: a screenshot has the language in which
it was taken and has to be taken again when the page changes.

## Code

`Shared\Layout\HelpBuilder` finds the file, `templates/layouts/main_layout.mustache` has the panel and `public/js/core/HelpPanel.js` opens it.
