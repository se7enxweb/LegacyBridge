# Exponential Legacy Bridge for Exponential Platform Legacy 6

[![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](LICENSE)
[![Packagist](https://img.shields.io/packagist/v/se7enxweb/legacy-bridge.svg)](https://packagist.org/packages/se7enxweb/legacy-bridge)

LegacyBridge runs the **Exponential legacy kernel** inside the Symfony-based **Exponential Platform**.
One installation serves both: the Platform's Symfony routes and controllers, and every legacy
module, template, design and extension, on one database with one login.

This is the **`6.x` branch**. It is the bridge for **Exponential Platform Legacy 6**.

LegacyBridge was originally developed by eZ Systems as eZ Platform Legacy Bridge, an extract of the
legacy compatibility layer of eZ Publish 5. 7x (se7enx.com) maintains this fork and its newer lines.

## What it does

- **Fallback routing.** A request that no Platform route handles is passed to the legacy kernel, so
  legacy modules and URL aliases keep working next to Symfony controllers.
- **Shared configuration.** Database, siteaccess, image, storage and cache settings of the Platform
  are mapped into the legacy INI settings at runtime, so both kernels use the same values.
- **The names of the database.** The Platform has other table names than Exponential, and a translator lets the
  legacy kernel work with them. On a database the project shares with an existing Exponential installation, the
  tables keep Exponential's names. The bridge then lets the legacy kernel use its own database classes, without the
  translator. This needs a version of the core that can use such a database; nothing is to be set in the bridge.
- **Shared login and session.** A user signed in on one side is signed in on the other; `legacy_mode`
  siteaccesses let the legacy administration interface run as the main application.
- **Cache purging across kernels.** Content published in either kernel clears the HTTP and
  persistence caches of both. How changes made through the Platform reach Exponential is described in
  [doc/platform-changes.md](doc/platform-changes.md).
- **Legacy from Symfony.** Legacy templates, modules and scripts can be called from Symfony code and
  the console.

## Requirements (this branch)

From this branch's `composer.json`:

| Package | Constraint |
|---|---|
| `php` | `>=8.4` |
| `se7enxweb/exponential-legacy-installer` | `^2.2.5` |
| `se7enxweb/exponential` | `dev-main` |
| `se7enxweb/ezplatform-xmltext-fieldtype` | `6.x-dev` |
| `se7enxweb/sevenx_exponential_platform_v5_database_translator` | `dev-main` |
| `se7enxweb/ngsymfonytools` | `v5.0.x-dev` |
| `ibexa/core` | `~6.0.x-dev` |
| `symfony/framework-bundle` | `^8.1` |
| `symfony/templating` | `^6.4` |

PHP 8.4 or newer (`>=8.4`); CI lints on PHP 8.4, 8.5 and 8.6.

- Composer package name on this branch: `se7enxweb/legacy-bridge`
- Branch alias: none
- Releases of this line: none yet; install the branch as `6.x-dev`

## Installation

**Recommended:** start from the [Exponential Platform Legacy](https://github.com/se7enxweb/exponential-platform-legacy/tree/6.x)
distribution (branch `6.x`), which already requires and configures the bridge.
[Exponential Platform Nexus](https://github.com/se7enxweb/exponential-platform-nexus/tree/6.x) (branch `6.x`) ships it as well.

To add the bridge to an existing project of this line:

```bash
composer require se7enxweb/legacy-bridge:6.x-dev
```

Register the bundle in `config/bundles.php`:

```php
eZ\Bundle\EzPublishLegacyBundle\EzPublishLegacyBundle::class => ['all' => true],
```

Then prepare the project for the legacy kernel and follow the instructions the command prints:

```bash
php bin/console exponential:legacy:init
```

[INSTALL.md](INSTALL.md) and [INSTALL-MANUALLY.md](INSTALL-MANUALLY.md) describe the manual steps in detail (virtual host rewrite rules,
legacy settings, folder permissions). They were written for the older `app/` project layout; in a
project of this line, `app/config/` is `config/` and `app/AppKernel.php` is `config/bundles.php`.

Console commands on this branch: `exponential:legacy:install-extensions`, `exponential:legacy:configure`, `exponential:legacy:script`, `exponential:legacy:init`, `exponential:legacy:symlink`, `exponential:legacy:assets-install`.

Upgrade notes: [doc/upgrade](doc/upgrade).

## All lines

| Branch | Install | Platform line | Symfony | PHP | Status |
|---|---|---|---|---|---|
| **[`6.x`](https://github.com/se7enxweb/LegacyBridge/tree/6.x)** (this branch) | `se7enxweb/legacy-bridge:6.x-dev` | Exponential Platform Legacy 6 / Nexus 6 (Ibexa 6 kernel) | 8.1 | 8.4+ | current (default branch) |
| [`5.x`](https://github.com/se7enxweb/LegacyBridge/tree/5.x) | `se7enxweb/legacy-bridge:^5.0.15` | Exponential Platform Legacy 5 (Ibexa 5 kernel) | 7.4 | 8.3+ | maintained |
| [`4.x`](https://github.com/se7enxweb/LegacyBridge/tree/4.x) | `se7enxweb/legacy-bridge:^4.0.0.8` | Exponential Platform Legacy 4.6 | 5.4 | 7.4 - 8.x | maintained |
| [`3.x`](https://github.com/se7enxweb/LegacyBridge/tree/3.x) | `se7enxweb/legacy-bridge:^3.0.0.37` | Exponential Platform Legacy 3.3 (kernel 1.3) | 5.4 | 8.0+ | maintained |
| [`master`](https://github.com/se7enxweb/LegacyBridge/tree/master) | `se7enxweb/legacy-bridge:^2.1` | Exponential Platform Legacy 2.5 (kernel 7.5) | 3.4 | 7.1.3+, 8.1 - 8.2 | maintained |
| [`1.5`](https://github.com/se7enxweb/LegacyBridge/tree/1.5) | `se7enxweb/legacy-bridge:~1.5.0` | eZ Platform 1.13 LTS (kernel 6.13) | 2.x / 3.x | 5.x / 7.x | historical |
| [`1.4`](https://github.com/se7enxweb/LegacyBridge/tree/1.4) | `se7enxweb/legacy-bridge:~1.4.0` | eZ Platform 1.11 - 1.13 (kernel 6.11+) | 2.x / 3.x | 5.x / 7.x | historical |
| [`1.3`](https://github.com/se7enxweb/LegacyBridge/tree/1.3) | `se7enxweb/legacy-bridge:~1.3.0` | eZ Platform 1.11 - 1.13 (kernel 6.11+) | 2.x / 3.x | 5.x / 7.x | historical |
| [`1.2`](https://github.com/se7enxweb/LegacyBridge/tree/1.2) | `se7enxweb/legacy-bridge:~1.2.0` | eZ Platform 1.x (kernel 6.x) | 2.x | 5.x / 7.x | historical |
| [`1.1`](https://github.com/se7enxweb/LegacyBridge/tree/1.1) | `se7enxweb/legacy-bridge:~1.1.0` | eZ Platform 1.x (kernel 6.x) | 2.x | 5.x / 7.x | historical |
| [`1.0`](https://github.com/se7enxweb/LegacyBridge/tree/1.0) | `se7enxweb/legacy-bridge:~1.0.0` | eZ Platform 1.x (kernel 6.x) | 2.x | 5.x / 7.x | historical |

*Current*: the default branch, where new work lands. *Maintained*: receives fixes and releases.
*Historical*: kept for reference, no further development. The 1.x releases were first published as
`ezsystems/legacy-bridge`; every line is available as `se7enxweb/legacy-bridge`.

## Related repositories

- [se7enxweb/LegacyBridge](https://github.com/se7enxweb/LegacyBridge): this repository
- [se7enxweb/exponential-legacy-installer](https://github.com/se7enxweb/exponential-legacy-installer): `se7enxweb/exponential-legacy-installer`
- [se7enxweb/exponential](https://github.com/se7enxweb/exponential): `se7enxweb/exponential`
- [se7enxweb/ezplatform-xmltext-fieldtype](https://github.com/se7enxweb/ezplatform-xmltext-fieldtype): `se7enxweb/ezplatform-xmltext-fieldtype`
- [se7enxweb/sevenx_exponential_platform_v5_database_translator](https://github.com/se7enxweb/sevenx_exponential_platform_v5_database_translator): `se7enxweb/sevenx_exponential_platform_v5_database_translator`
- [se7enxweb/ngsymfonytools](https://github.com/se7enxweb/ngsymfonytools): `se7enxweb/ngsymfonytools`
- [se7enxweb/exponential-platform-legacy](https://github.com/se7enxweb/exponential-platform-legacy): the distribution with the legacy kernel included
- [se7enxweb/exponential-platform-nexus](https://github.com/se7enxweb/exponential-platform-nexus): Exponential Platform Nexus
- Project site: <https://platform.exponential.earth>

## Issues and contributions

Report issues at <https://github.com/se7enxweb/LegacyBridge/issues> and name the branch (`6.x`) you use. Pull requests go
against the branch of the line they fix.

## Copyright

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.

- Copyright (C) 1999-2016 eZ Systems AS, the original authors, as stated in [LICENSE](LICENSE). Their
  work on this code base runs from 2012 to 2021.
- Copyright (C) 2025-2026 7x ([se7enx.com](https://se7enx.com)), for the changes made in this fork.

## License

This branch is licensed under the GNU General Public License, version 2.0 or (at your option) any later version
(SPDX: `GPL-2.0-or-later`), as declared in its `composer.json`. The full license text is in [LICENSE](LICENSE).
