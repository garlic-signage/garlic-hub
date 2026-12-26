[![tests](https://github.com/garlic-signage/garlic-hub/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/garlic-signage/garlic-hub/actions/workflows/tests.yml)
[![release](https://img.shields.io/github/v/release/garlic-signage/garlic-hub)](https://github.com/garlic-signage/garlic-hub/releases/latest)
[![garlic-hub coverage](https://raw.githubusercontent.com/garlic-signage/garlic-hub/badges/coverage.svg)](https://github.com/garlic-signage/garlic-hub/actions/workflows/tests.yml)
[![garlic-hub mutation score](https://raw.githubusercontent.com/garlic-signage/garlic-hub/badges/mutation.svg)](https://github.com/garlic-signage/garlic-hub/actions/workflows/mutation.yml)
[![phpstan level](https://github.com/garlic-signage/garlic-hub/blob/main/misc/phpstan-level.svg)](https://github.com/garlic-signage/garlic-hub/blob/main/misc/phpstan-level.svg)
[![php version](https://github.com/garlic-signage/garlic-hub/blob/main/misc/php-version.svg)](https://github.com/garlic-signage/garlic-hub/blob/main/misc/php-version.svg)

# Garlic-Hub: Digital Signage Management

Garlic-Hub manages your digital signage network — devices, content and playlists —
from a single self-hosted interface. No SaaS, no per-device fees, no vendor lock-in.

![Garlic-Hub Mediapool Screenshot](docs/media/showcase.gif)

## Part of the GarlicSignage Ecosystem

| Project                                                             | Role                                        |
|---------------------------------------------------------------------|---------------------------------------------|
| [garlic-player](https://github.com/garlic-signage/garlic-player)    | SMIL media player                           |
| **garlic-hub**                                                      | Device and content management ← you are here |
| [garlic-launcher](https://github.com/garlic-signage/garlic-launcher) | Root-free Android kiosk launcher           |
| [garlic-daemon](https://github.com/garlic-signage/garlic-daemon)    | systemd-based player maintenance            |
| [garlic-proxy](https://github.com/garlic-signage/garlic-proxy)      | Proxy for restricted networks               |

## Live Demo

See garlic-hub in action: https://garlic-hub.com

- login: `admin`
- password: `Demo1234!`

The demo is deleted and rebuilt regularly.

## Installation

- [User Installation Guide](https://garlic-signage.com/garlic-hub/installation/)
- [Raspberry Pi Image](docs/raspberry-pi.md) — ready-to-run image for the Raspberry Pi, written with the Raspberry Pi Imager; updates by button or, when switched on, at night
- [Connecting Media Players](https://garlic-signage.com/garlic-hub/docs/tutorials/connect-media-player/)
- [Proxmox LXC Helper Script](https://forge.canaryblue.org/CanaryBlue-Public/garlic-hub-lxc) (community contribution, maintained by @SB-CanaryBlue)

## Features

The interface is available in English, German, Spanish, French, Greek and Russian.

| Feature                | Status | Description                                                                                                                                                                                         |
|------------------------|--------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| **Media**              | ✅     | Folders with uploads from files, links, screencasts, camera and stock platforms; search by tags, name and description                                                                               |
| **Online Help**        | 🧪     | Opens beside the page or dialog at the matching section, works without internet, in all languages of the interface                                                                                  |
| **Playlists**          | ✅     | Export in the industry-standard SMIL format, graphical editor for display zones, preview in the browser; 🧪 settings per item: disable, lock, log, scaling and alignment                            |
| **Transitions**        | 🧪     | Crossfade and wipes between media, defined by an admin, chosen for all, per playlist or per item, see [Transitions](docs/transitions.md)                                                           |
| **Scheduling**         | ✅     | Play by date and time, or triggered by access keys, touch/click, date/time or network                                                                                                               |
| **Templates**          | ✅     | Graphical editor for image templates                                                                                                                                                                |
| **Players**            | ✅     | Register on first contact, a player on the same machine is connected automatically; push playlists to players in the intranet; 🧪 location and owner per player                                     |
| **Screen times**       | 🧪     | Weekly table with the times when the screen is on, black outside of them; for garlic-player and the newer IAdea players, no supervisor needed                                                       |
| **Device management**  | 🧪     | Commands, configuration and firmware updates for garlic-player with a supervisor (e.g. garlic-launcher) and for IAdea players                                                                       |
| **Player reports**     | 🧪     | Plays with statistics per player, playlist and medium, events, system, connection and inventory, CSV download, kept by garlic-hub or garlic-analytics, see [Player Reports](docs/player-reports.md) |
| **Users and security** | ✅     | Roles per module, sharing of units and folders, two-factor authentication, single sign-on with OpenID Connect, OAuth2 for the API, audit log                                                        |
| **Workflow**           | ✅     | Versions of playlists and templates which can be restored, release of playlists by an admin                                                                                                         |
| **Branding**           | 🧪     | Own product name, colors, logo and favicon, own placeholder images for players without content, with the player ID on request                                                                       |
| **AI helpers**         | ✅     | Correct texts, tag media, fill playlists and generate images with a local model or a provider, see [AI Helpers](docs/ai.md)                                                                         |

✅ released · 🧪 in testing on `main`, not yet in a release

Planned work: [Milestones](https://github.com/garlic-signage/garlic-hub/milestones)

## Development

### Requirements

- PHP 8.4 with the extensions curl, fileinfo, imagick, intl, mbstring, openssl, simplexml and zip
- Composer
- SQLite or MariaDB
- Docker with [DDEV](https://ddev.com) (recommended for local development)

### Quick Start

```bash
git clone https://github.com/garlic-signage/garlic-hub.git
cd garlic-hub
ddev start
ddev composer install
cp .env.dist .env        # then fill in the values
ddev exec bash dev-install.sh
```

Then open https://garlic-hub.ddev.site and create the admin user. The full guide is in [docs/install.md](docs/install.md).

### Tests and Static Analysis

```bash
ddev exec vendor/bin/phpunit                                          # everything except the browser tests
ddev exec vendor/bin/paratest                                         # the same in parallel processes, much faster
ddev exec vendor/bin/phpunit --testsuite unit                         # fast unit tests with mocks
ddev exec vendor/bin/phpunit --testsuite integration                  # real database, real migrations, real services
ddev exec vendor/bin/phpunit --testsuite integration --group db       # only repository tests
ddev exec vendor/bin/phpunit --testsuite integration --group acl      # only who-sees-and-may-do-what tests
ddev exec vendor/bin/phpunit --testsuite integration --group io       # only tests with real files etc., no database
ddev exec vendor/bin/phpunit --testsuite architecture                 # layers, module dependencies, groups of the tests
ddev exec vendor/bin/phpunit --testsuite blackbox                     # the real application behind a web server, asked over HTTP
ddev exec vendor/bin/phpunit --testsuite browser                      # the JavaScript in a headless Chromium, not in the default run
ddev exec vendor/bin/phpstan analyze
cd tests/Js && deno test                                              # the logic of the JavaScript with Deno, without a browser
```

`bin/check-code.sh` runs the tests with coverage and the static analysis.

Mutation tests with [Infection](https://infection.github.io) show tests which run the code but would not notice a
change of it. Run them regularly, at least before a release:

```bash
ddev exec bin/infection.sh           # the whole code base
ddev exec bin/infection.sh v1.2.0    # only the lines changed since this git ref
```

The report is in `var/infection/infection.html`. The rules for the tests and the markers are in
[docs/coding-standards.md](docs/coding-standards.md#mutation-tests).

GitHub runs them over the whole code once a month (`.github/workflows/mutation.yml`, also by hand under Actions)
and shows the mutation score in the badge above; the reports are kept as artifacts of the run.

The JavaScript has its own mutation tests with [StrykerJS](https://stryker-mutator.io), in Docker on the host, not in
ddev:

```bash
bin/stryker.sh                       # all groups of public/js one after another (takes hours)
bin/stryker.sh core uploads          # only these groups, the list is in the script
```

The reports are in `var/stryker/<group>.html`, the surviving mutants are listed at the end of each group.

### Tech Stack

- PHP 8.4 with strict types, PHPStan level 8, PHPUnit 12
- [Slim 4](https://www.slimframework.com) with PSR-7/PSR-15 middleware and [PHP-DI](https://php-di.org)
- [Doctrine DBAL](https://www.doctrine-project.org/projects/dbal.html) with SQL migrations
- [Mustache](https://github.com/bobthecow/mustache.php) templates
- league/oauth2-server, Flysystem, Monolog, phpfastcache, Symfony Console
- Vanilla JavaScript (ES modules) and a few external libraries such as fabric.js

## Developer Documentation

**Start here**
- [Architecture](ARCHITECTURE.md) — layers, request flow and every directory explained
- [Installation](docs/install.md)
- [Raspberry Pi Image](docs/raspberry-pi.md) — write the image with the Raspberry Pi Imager
- [Load Tests](docs/load-tests.md) — how to run them and the results of a Raspberry Pi 4 with 1 GB
- [Coding Standards](docs/coding-standards.md)

**Concepts**
- [Controller](docs/controller.md)
- [Datatables](docs/datatable.md)
- [DI Container](docs/di-container.md)
- [Exceptions](docs/exceptions.md)
- [Input, Validation and Escaping](docs/escaping.md)
- [Online Help](docs/online-help.md) — how to write a help text
- [User Administration](docs/user-administration.md) — roles and access levels
- [API and OAuth2](docs/oauth2.md)
- [CLI](docs/cli.md)
- [AI Helpers](docs/ai.md) — setting up the AI, the helpers, security and how to add one

**How-tos**
- [Paginator](docs/paginator.md)
- [Connect a Media Player](docs/connect-media-player.md)
- [Player Reports](docs/player-reports.md) — how garlic-hub takes them in and where the history is
- [Transitions](docs/transitions.md) — the types, what the players get and the picture between two media
- [Multizone Presets](docs/multizone-presets.md) — the fixed layouts of the zone editor and their file
- [Multizone Export](docs/multizone-export.md) — why the export of a multizone playlist exports nothing of its zones

## Security

Vulnerability reports: see [SECURITY.md](SECURITY.md).

Before reporting, please read the [Threat Model](docs/threat-model.md). It
documents which properties garlic-hub protects, which behaviours are deliberate
design decisions arising from the constraints of unattended signage hardware,
and what is in and out of scope.

A CycloneDX SBOM is generated for each release and attached to the
[release assets](https://github.com/garlic-signage/garlic-hub/releases).

## Contributing

PRs and issues are welcome. The project is in active development, so code and APIs may still change.
See [CONTRIBUTING.md](CONTRIBUTING.md) for the checks to run before a PR, what the CI requires and how to write tests.

## License

[GNU Affero General Public License v3.0](https://www.gnu.org/licenses/agpl-3.0.en.html)

Note: the AGPL requires that modifications — including server-side deployments —
are released under the same license.
