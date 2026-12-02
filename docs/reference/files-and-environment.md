---
eyebrow: 'phpbm · Reference'
lede:    'What phpbm keeps on the machine and in a project, and the environment variables that move it.'
see_also:
  - { href: '../guide/sdks.md', meta: 'Guide' }
  - { href: '../guide/toolchains.md', meta: 'Guide' }
prev: { label: 'SDK and maintenance commands', href: '../commands/sdk.md' }
next: { label: 'Troubleshooting', href: './troubleshooting.md' }
---

# Files and environment

## On the machine

Everything lives under `~/.phpbm` (on Windows `%USERPROFILE%\.phpbm`):

| Path | Contents |
| --- | --- |
| `config.json` | Your settings. Only `"update-check": false` for now, which turns the update check off (`phpbm self-update --disable-check`). |
| `sdks/<name>/<version>/` | An installed SDK release, with `<version>.sha256` beside it. |
| `sdks/<name>/dev.link` | The directory of a linked SDK. |
| `toolchains/<name>/` | The SDK's toolchain (ESP-IDF and its tools for `esp32`). |
| `cache/downloads/` | Downloaded SDK, PHP and source archives, checked by sha256. |
| `cache/trees/` | Extracted and patched PHP sources, shared by every project. |
| `cache/board-packages.json` | Which packages drive which board block, read from the registry (one hour). |
| `cache/update-check.json` | When phpbm last looked for a newer release, the latest one found and the one you skipped (see [self-update](../commands/sdk.md#self-update)). |
| `cache/board-sources/` | The boards (`boards/<sdk>/*.json` and `boards/catalog.json` only) of the SDK's official board packages, for `phpbm init` (one hour). |

Only `cache/` is safe to delete at any time (`phpbm cache:clear`).

## In a project

| Path | Contents |
| --- | --- |
| `composer.json` | The project: packages and `extra.baremetal`. |
| `phpbm.lock` | The locked SDK. Commit it. |
| `project-src/` | The PHP sources (`extra.baremetal.src`). |
| `.phpbm/packages/` | The `bm-*` packages, installed by the conductor. |
| `.phpbm/manifest.json` | The resolved project and package graph, written by the conductor; phpbm reads only this. |
| `.phpbm/build/` | The firmware build. |
| `.phpbm/ide/board.php` | The board's pin names for the IDE (`Baremetal\Board\Pin`), written by phpbm init, phpbm board and phpbm build. Do not edit it. |

## Environment variables

| Variable | Default | Meaning |
| --- | --- | --- |
| `PHPBM_HOME` | `~/.phpbm` | Where phpbm keeps SDKs, toolchains and the cache. |
| `PHPBM_SDK_INDEX` | `https://github.com/php-baremetal/php-{name}-sdk/releases/latest/download/index.json` | The release index pattern; `{name}` is the SDK name. A local path or a `file://` URL also works. |
| `PHPBM_REPOSITORY` | `https://repository.php-baremetal.com` | The package registry `phpbm init` writes into new projects, and where phpbm reads the board packages and the official board packages of the SDK. |
| `PHPBM_NO_UPDATE_CHECK` | not set | Any value but `0` stops the check for a newer phpbm before each command. `--no-update-check` does the same for one command. |

SDKs read their own variables; for `esp32` see [Toolchains](../guide/toolchains.md).
