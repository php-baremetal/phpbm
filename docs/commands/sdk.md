---
eyebrow: 'phpbm · Commands'
lede:    'Install, list, update, link and remove SDKs, install a toolchain, clear the download cache, and update phpbm.'
see_also:
  - { href: '../guide/sdks.md', meta: 'Guide' }
  - { href: '../guide/toolchains.md', meta: 'Guide' }
prev: { label: 'Project commands', href: './project.md' }
next: { label: 'Files and environment', href: '../reference/files-and-environment.md' }
---

# SDK and maintenance commands

| Command | Needs a project | What it does |
| --- | --- | --- |
| `sdk:install` | no | Install an SDK release. |
| `sdk:list` | no | List installed and linked SDKs. |
| `sdk:update` | yes | Move the project to the newest SDK its constraint allows. |
| `sdk:link` | no | Use a local SDK directory instead of releases. |
| `sdk:remove` | no | Remove an installed version or a link. |
| `toolchain:install` | yes | Install the toolchain of the project's SDK. |
| `cache:clear` | no | Delete downloads and prepared source trees. |
| `self-update` | no | Update phpbm to the latest release, or turn the update check off and on. |

## sdk:install

<!-- @method name="phpbm sdk:install name[@constraint]" -->

Reads the SDK's release index and installs the newest version that satisfies the constraint (any version when
there is none): `phpbm sdk:install esp32`, `phpbm sdk:install esp32@^2.0`, `phpbm sdk:install esp32@2.0.0`.
An already installed version is left as it is.

## sdk:list

<!-- @method name="phpbm sdk:list" -->

A table of SDK, version and location. A linked SDK shows as version `dev` with the linked directory.

## sdk:update

<!-- @method name="phpbm sdk:update" -->

In a project: picks the newest version that satisfies `extra.baremetal.sdk`, installs it if needed, rewrites
`phpbm.lock` and prints the change. It is the only command that moves a locked project to another SDK version.

## sdk:link

<!-- @method name="phpbm sdk:link name dir" -->

Makes `dir` (an SDK checkout with its `sdk.json`) the `name` SDK for every project, in place of the releases.
The directory must hold the SDK of that name. Linked SDKs are never locked.

## sdk:remove

<!-- @method name="phpbm sdk:remove name@version" -->

`phpbm sdk:remove esp32@2.0.0` deletes that installed version; `phpbm sdk:remove esp32@dev` removes the link
and leaves the linked directory alone. A project locked to a removed version installs it again on its next build.

## toolchain:install

<!-- @method name="phpbm toolchain:install" -->

In a project: installs the toolchain of its SDK into `~/.phpbm/toolchains/<sdk>`, or reports the version
already there. See [Toolchains](../guide/toolchains.md).

## cache:clear

<!-- @method name="phpbm cache:clear" -->

Deletes `~/.phpbm/cache`: the downloaded SDK and PHP archives and the patched source trees. Installed SDKs,
toolchains and projects are kept; the next build downloads and prepares what it needs again. It also forgets a
version skipped at the update prompt.

## self-update

<!-- @method name="phpbm self-update [--disable-check] [--enable-check]" -->

Asks GitHub for the latest stable release now and, when it is newer, installs it without asking. A PHAR replaces
itself: phpbm downloads `phpbm.phar` and `SHA256SUMS` of the release, checks the sha256 and puts the new file in
place of the old one, with the same permissions. When the PHAR's folder is not writable (for example
`/usr/local/bin`), run `sudo phpbm self-update` or download the PHAR by hand. A global Composer install runs
`composer global require php-baremetal/phpbm:^<major>.<minor>`. Any other install (a project dependency, a
source checkout) is not updated: phpbm prints the command to run. When the update fails, phpbm prints the error
and how to update by hand.

<!-- @params heading="Options" -->
<!-- @param name="--disable-check" type="flag" -->
Stops the update check at every launch: writes `"update-check": false` in `~/.phpbm/config.json`. Does not update.
<!-- @endparam -->
<!-- @param name="--enable-check" type="flag" -->
Turns the update check back on: writes `"update-check": true`. Does not update.
<!-- @endparam -->
<!-- @endparams -->

### The update check

Before a command runs, phpbm looks for a newer stable release (at most once a day; the answer is kept in
`~/.phpbm/cache/update-check.json`). When there is one it asks:

```
phpbm 1.1.0 is available (you have 1.0.0). Update now?
  [yes ] update, then run the command
  [no  ] run the command now, ask again next time
  [skip] skip 1.1.0, ask again for a newer version
```

`yes` (the default) updates as `self-update` does, then runs the same command again with the new version; if the
update fails, the command runs with the current version. `no` runs the command and asks again next time. `skip`
does not ask again until a newer version comes out. Offline the check is silent and tried again a day later.

phpbm does not check when `PHPBM_NO_UPDATE_CHECK` is set (to anything but `0`), with `--no-update-check` (every
command accepts it), after `phpbm self-update --disable-check`, without a terminal (`-n`, input from a pipe, `CI`
set), for `list`, `help`, `completion`, `self-update` and `--version`, and when phpbm runs from sources.
