# Changelog

## 1.0.1

- Fixed: the first phpbm build of a project made by phpbm init failed with "`.phpbm/manifest.json` is older than composer.json". `composer require` writes the constraints it picked into composer.json after the install that writes the manifest. phpbm now compares composer.json with the content-hash in composer.lock, as Composer does, and only falls back to the file dates when there is no lock.

## 1.0.0

- Changed: phpbm reads the released SDKs: the default SDK index is
  `https://github.com/php-baremetal/php-{name}-sdk/releases/latest/download/index.json` again, instead of the
  previews of the esp32 SDK 2.0 (`releases/download/sdk-preview/index.json`). The esp32 SDK 2.0.0 is out; run
  `phpbm sdk:update` in a project that still uses a preview. `PHPBM_SDK_INDEX` still replaces the pattern.
- Changed: phpbm is no longer a preview: the README drops the preview warning.
- Added: before a command runs, phpbm looks for a newer stable release on GitHub (at most once a day, cached in
  `~/.phpbm/cache/update-check.json`) and asks: yes (update, then run the same command with the new version), no,
  or skip that version. It never asks without a terminal (`-n`, a pipe, `CI` set), nor for `list`, `help`,
  `completion`, `self-update` and `--version`.
- Added: phpbm self-update, which updates now (the PHAR, checked against `SHA256SUMS`, or a `composer global`
  install), and `--disable-check` / `--enable-check`, which write `"update-check"` in `~/.phpbm/config.json`.
- Added: the `--no-update-check` option on every command and the `PHPBM_NO_UPDATE_CHECK` variable turn the check
  off.

## 0.4.2

- Added: phpbm init, phpbm board (after a change of board or features) and phpbm build write `.phpbm/ide/board.php` for the IDE: the board's pin names (`pins` of the board file, php-baremetal/spec 1.5) as constants of `final class Baremetal\Board\Pin` (empty when the board has none) and, with the SDK option `board-constants` set to `global`, as global constants too. The file is rewritten only when its content changes.
- Changed: phpbm requires php-baremetal/spec ^1.5.
- Fixed: docs: `firmware-reserve` goes up to 8192 KB (the guide still said 4096).

## 0.4.1

- Added: phpbm reads `boards/catalog.json` of the SDK and of `bm-boards` packages. A board marked `"coming-soon": true` is not offered by phpbm init (nor by phpbm board --change, unless it is the current one) and never picked by default, but `--board <id>` and phpbm board <id> take it; phpbm discover lists it as `(coming soon)` without suggesting it. phpbm init and phpbm build greet once when the board is a coming-soon one. A missing or invalid catalog is ignored.

## 0.4.0

- Added: boards from Composer packages of type `bm-boards` (needs php-baremetal/spec 1.4.1). The boards in `boards/<sdk>/*.json` of the project's installed `bm-boards` packages are checked like the SDK's and work everywhere phpbm loads the SDK for a project: build, flash, sync, monitor, toolchain:install, sdk:update, phpbm board (by id and in the `--change` list, shown as `Name (id) · <package>`) and phpbm discover run in a project folder.
- Added: a board id that two sources define (the SDK, packages) is an error that names both and asks for the long form, `<vendor>/<package>:<id>` or `sdk:<id>`, which `extra.baremetal.board`, phpbm board and `phpbm init --board` accept.
- Added: phpbm init offers the boards of the official board packages the SDK lists in `sdk.json` (`board-packages`), shown as `Name (id) · <package>`. It reads each package's metadata from the registry (`PHPBM_REPOSITORY`), downloads the dist archive of its latest stable version and keeps only its `boards/<sdk>/*.json` files, cached for an hour in `~/.phpbm/cache/board-sources`; offline it uses the cache with a warning, or offers only the SDK's boards. Choosing a board of a package adds `"<package>": "^<major>.<minor>"` to the project's `require`.
- Added: when the chosen board's id is defined by more than one of the sources phpbm init lists (the SDK and an official package, or two packages), phpbm init writes the long form (`sdk:<id>` or `<vendor>/<package>:<id>`) in `extra.baremetal.board` instead of the short id.
- Changed: phpbm requires php-baremetal/spec ^1.4.

## 0.3.1

- Fixed: phpbm 0.3.0 got php-baremetal/spec 1.3.0 (in the PHAR and through Composer), whose published copy still refused a board-overrides entry for a block the board does not have ("board-overrides: board '...' has no 'microsd' to override"), so adding a block did not work. phpbm now requires php-baremetal/spec 1.3.1, which adds the block when the entry gives its `type`.
- Fixed: two tests compared paths with `/` only, so the test run failed on Windows and stopped the release before the PHAR was built (0.3.0 has no PHAR for this reason). The PHAR of 0.3.1 carries the 0.3.0 changes too.

## 0.3.0

- Added: extra.baremetal.board-overrides can add a block the board does not have, written whole with its `type` (needs php-baremetal/spec 1.3), for example a microSD slot on a generic board. Every check of the board (the runtime's and the storage's capabilities, microsd assets) and the build see the board after the overrides. An added block must be named after a block kind of the SDK (its board files and chips) or of an installed package (extra.baremetal.board-blocks), optionally with a suffix (led-2), and an added microsd or network block must have a type the chip supports.
- Changed: phpbm board takes the new board with the overrides that stay: an override that adds a block stays on a board without that block and counts for the runtime and storage check and for the features offered; an override whose `type` differs from the new board's block, an added block whose type the new chip does not support, and an override that gave the `type` but only some keys of a block the old board had (a partial block, on a new board without it) are listed and removed like one of a block the new board does not have. phpbm board without a new board offers the features of the blocks the overrides add too.
- Added: phpbm image:convert, which turns a PNG (any color type and bit depth, interlaced or not) into a .sli image for Slate, with Slate's ordered dither; pure PHP with zlib, no GD.
- Added: asset folders (extra.baremetal.assets, needs php-baremetal/spec 1.3). phpbm checks them at every build, flash and sync (the folder exists, the storage is one of the SDK's, microsd needs a board with a microSD slot, embedded needs the code on embedded storage, no two files give the same image, no embedded image takes the place of a source file), turns their PNG files into .sli images (cached by content in ~/.phpbm/cache/assets) and skips other files with a warning.
- Added: embedded assets go into the flash image of the code: phpbm puts the sources and the converted images together in .phpbm/build/app, which the SDK images and sizes the storage partition on; phpbm sync says when they changed since the last build and need phpbm flash.
- Added: phpbm hands the SDK every converted asset (BuildPlan::$assets, all storages) at build, flash and sync, and, with embedded assets, the staging folder as the folder of the flash image (BuildPlan::$imageDir); the SDK copies the microsd assets to the card with the sync of phpbm flash and phpbm sync (only changed files; deletions only inside the asset folders).
- Changed: when the sync after phpbm flash fails, the message names what was being copied: the sources and/or the microSD assets (a declared microsd folder counts, even an empty one, as in the SDK). phpbm sync's help and the README name the microSD assets too.
- Fixed: on Windows, .tar, .tar.gz and .tar.bz2 archives are extracted by phpbm itself instead of tar.exe, which skipped the files with non-ASCII names (the Japanese ones of the PHP 8.5 sources) and failed at "preparing PHP"; .tar.xz and .tar.zst still go through tar.

## 0.2.0

- Added: options of type "set" (a list of allowed values) in extra.baremetal.options, as declared by packages (needs php-baremetal/spec 1.2).

## 0.1.1

- Fixed: on Windows, Composer found as a path with '/' (on the PATH or in PHPBM_COMPOSER) is started with '\' separators, which cmd.exe needs to run a .bat.

## 0.1.0

- Added: options declared by installed native packages are accepted in extra.baremetal.options and resolved with their defaults.
- Added: phpbm board adds or removes the board's features, or changes the board and offers the new board's features.
- Added: phpbm init offers the board's features (display, LED, I2C…) as checkboxes and installs their packages, with the runtime's and storage's, through Composer; --features and --no-install.
- Added: phpbm font:bake, which turns a TTF (TrueType outlines) or BDF font into a GFX header for ext-display.
- Added: fonts. phpbm collects the default font, font packages, the project font folder and extra.baremetal.fonts.bake, bakes TTF and BDF sources (cached in ~/.phpbm/cache/fonts) and hands them to the SDK.
- Fixed: on Windows, phpbm init and phpbm board accept Composer installed as composer.bat (as the Windows installer sets it up): a command on the PATH is looked up with the PATHEXT extensions and judged runnable by its extension, where PHP's is_executable() only accepts binaries.
- Fixed: on Windows, project paths are printed and handed to the SDK with '/' only (no more `C:\Users\u\proj/.phpbm/build`), so font paths match the project directory.
- Fixed: phpbm font:bake accepts an absolute --out on Windows (C:\fonts, C:/fonts), which it used to put inside the working directory.
