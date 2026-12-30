# Exponential Legacy Bridge for Exponential Platform Legacy 2.5

[![License: GPL-2.0](https://img.shields.io/badge/license-GPL--2.0-blue.svg)](LICENSE)
[![Packagist](https://img.shields.io/packagist/v/se7enxweb/legacy-bridge.svg)](https://packagist.org/packages/se7enxweb/legacy-bridge)

LegacyBridge runs the **Exponential legacy kernel** inside the Symfony-based **Exponential Platform**.
One installation serves both: the Platform's Symfony routes and controllers, and every legacy
module, template, design and extension, on one database with one login.

This is the **`master` branch**. It is the bridge for **Exponential Platform Legacy 2.5**.

LegacyBridge was originally developed by eZ Systems as eZ Platform Legacy Bridge, an extract of the
legacy compatibility layer of eZ Publish 5. 7x (se7enx.com) maintains this fork and its newer lines.

## What it does

- **Fallback routing.** A request that no Platform route handles is passed to the legacy kernel, so
  legacy modules and URL aliases keep working next to Symfony controllers.
- **Shared configuration.** Database, siteaccess, image, storage and cache settings of the Platform
  are mapped into the legacy INI settings at runtime, so both kernels use the same values.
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
| `se7enxweb/ezpublish-legacy-installer` | `^2.0.4` |
| `se7enxweb/exponential` | `^6.0.10` |
| `se7enxweb/ezpublish-kernel` | `^7.5.24` |
| `se7enxweb/ezplatform-xmltext-fieldtype` | `^1.8` |
| `se7enxweb/sensio-distribution-bundle` | `^5.0.24` |
| `se7enxweb/twig` | `^1.35 \|\| ^2.5` |

The bridge sets no PHP constraint of its own; the Exponential Platform Legacy 2.5 distribution allows PHP `^7.1.3 || ^8.1 || ^8.2`.

- Composer package name on this branch: `se7enxweb/legacy-bridge`
- Branch alias: `dev-master` -> `2.1.x-dev`
- Releases of this line: `v2.0.0` to `v2.1.12`

## Installation

**Recommended:** start from the [Exponential Platform Legacy](https://github.com/se7enxweb/exponential-platform-legacy/tree/2.5.0.3)
distribution (branch `2.5.0.3`), which already requires and configures the bridge.

To add the bridge to an existing project of this line:

```bash
composer require se7enxweb/legacy-bridge:^2.1
```

Register the bundle in `app/AppKernel.php`; it needs the kernel as its argument:

```php
new eZ\Bundle\EzPublishLegacyBundle\EzPublishLegacyBundle($this),
```

Then prepare the project for the legacy kernel and follow the instructions the command prints:

```bash
php bin/console ezpublish:legacy:init
```

[INSTALL.md](INSTALL.md) and [INSTALL-MANUALLY.md](INSTALL-MANUALLY.md) describe the remaining steps (virtual host rewrite rules, legacy
settings, folder permissions).

Console commands on this branch: `ezpublish:legacybundles:install_extensions`, `ezpublish:configure`, `ezpublish:legacy:script`, `ezpublish:legacy:init`, `ezpublish:legacy:symlink`, `ezpublish:legacy:assets_install`.

Upgrade notes: [doc/upgrade](doc/upgrade).

## All lines

| Branch | Install | Platform line | Symfony | PHP | Status |
|---|---|---|---|---|---|
| [`6.x`](https://github.com/se7enxweb/LegacyBridge/tree/6.x) | `se7enxweb/legacy-bridge:6.x-dev` | Exponential Platform Legacy 6 / Nexus 6 (Ibexa 6 kernel) | 8.1 | 8.4+ | current (default branch) |
| [`5.x`](https://github.com/se7enxweb/LegacyBridge/tree/5.x) | `se7enxweb/legacy-bridge:^5.0.15` | Exponential Platform Legacy 5 (Ibexa 5 kernel) | 7.4 | 8.3+ | maintained |
| [`4.x`](https://github.com/se7enxweb/LegacyBridge/tree/4.x) | `se7enxweb/legacy-bridge:^4.0.0.8` | Exponential Platform Legacy 4.6 | 5.4 | 7.4 - 8.x | maintained |
| [`3.x`](https://github.com/se7enxweb/LegacyBridge/tree/3.x) | `se7enxweb/legacy-bridge:^3.0.0.37` | Exponential Platform Legacy 3.3 (kernel 1.3) | 5.4 | 8.0+ | maintained |
| **[`master`](https://github.com/se7enxweb/LegacyBridge/tree/master)** (this branch) | `se7enxweb/legacy-bridge:^2.1` | Exponential Platform Legacy 2.5 (kernel 7.5) | 3.4 | 7.1.3+, 8.1 - 8.2 | maintained |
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
- [se7enxweb/ezpublish-legacy-installer](https://github.com/se7enxweb/ezpublish-legacy-installer): `se7enxweb/ezpublish-legacy-installer`
- [se7enxweb/exponential](https://github.com/se7enxweb/exponential): `se7enxweb/exponential`
- [se7enxweb/ezpublish-kernel](https://github.com/se7enxweb/ezpublish-kernel): `se7enxweb/ezpublish-kernel`
- [se7enxweb/ezplatform-xmltext-fieldtype](https://github.com/se7enxweb/ezplatform-xmltext-fieldtype): `se7enxweb/ezplatform-xmltext-fieldtype`
- [se7enxweb/SensioDistributionBundle](https://github.com/se7enxweb/SensioDistributionBundle): `se7enxweb/sensio-distribution-bundle`
- [se7enxweb/Twig](https://github.com/se7enxweb/Twig): `se7enxweb/twig`
- [se7enxweb/exponential-platform-legacy](https://github.com/se7enxweb/exponential-platform-legacy): the distribution with the legacy kernel included
- Project site: <https://platform.exponential.earth>

## Issues and contributions

Report issues at <https://github.com/se7enxweb/LegacyBridge/issues> and name the branch (`master`) you use. Pull requests go
against the branch of the line they fix.

## Copyright

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.

- Copyright (C) 1999-2016 eZ Systems AS, the original authors, as stated in [LICENSE](LICENSE). Their
  work on this code base runs from 2012 to 2021.
- Copyright (C) 2025-2026 7x ([se7enx.com](https://se7enx.com)), for the changes made in this fork.

## License

This branch is licensed under the GNU General Public License, version 2.0
(SPDX: `GPL-2.0`), as declared in its `composer.json`. The full license text is in [LICENSE](LICENSE).
