# Exponential Legacy Bridge, 1.5 branch (historical)

[![License: GPL-2.0](https://img.shields.io/badge/license-GPL--2.0-blue.svg)](LICENSE)
[![Packagist](https://img.shields.io/packagist/v/se7enxweb/legacy-bridge.svg)](https://packagist.org/packages/se7enxweb/legacy-bridge)

LegacyBridge runs the **Exponential legacy kernel** inside the Symfony-based **Exponential Platform**.
One installation serves both: the Platform's Symfony routes and controllers, and every legacy
module, template, design and extension, on one database with one login.

This is the **`1.5` branch**. It belongs to the eZ Platform 1.x line, as the Symfony platform was called at the time, and is kept for reference only: it receives no further development.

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
  persistence caches of both.
- **Legacy from Symfony.** Legacy templates, modules and scripts can be called from Symfony code and
  the console.

## Requirements (this branch)

From this branch's `composer.json`:

| Package | Constraint |
|---|---|
| `ezsystems/ezpublish-legacy-installer` | `^2.0.4` |
| `ezsystems/ezpublish-legacy` | `~2017.12.4` |
| `ezsystems/ezpublish-kernel` | `~6.13.4` |
| `ezsystems/ezplatform-xmltext-fieldtype` | `^1.7` |
| `sensio/distribution-bundle` | `^3.0.36 \| ^4.0.41 \| ^5.0.24` |
| `twig/twig` | `^1.35 \| ^2.5` |

The bridge sets no PHP constraint of its own; PHP comes from the ezpublish-kernel 6.x requirement (PHP 5.x / 7.x).

- Composer package name on this branch: `ezsystems/legacy-bridge`
- Branch alias: `dev-master` -> `1.5.x-dev`

## Installation

This line is historical. Its `v1.5.x` releases are the original eZ Systems releases, first published
as `ezsystems/legacy-bridge` (now abandoned on Packagist). This repository serves them as
`se7enxweb/legacy-bridge` too, together with the branch itself:

```bash
composer require se7enxweb/legacy-bridge:~1.5.0          # the last tagged release of the line
composer require se7enxweb/legacy-bridge:1.5.x-dev   # this branch
```

Register the bundle in `app/AppKernel.php`; it needs the kernel as its argument:

```php
new eZ\Bundle\EzPublishLegacyBundle\EzPublishLegacyBundle($this),
```

Then follow [INSTALL.md](INSTALL.md) for the rest of the procedure of that time.
For a new project, use a maintained line instead (see the table below).

Console commands on this branch: `ezpublish:legacybundles:install_extensions`, `ezpublish:configure`, `ezpublish:legacy:script`, `ezpublish:legacy:init`, `ezpublish:legacy:symlink`, `ezpublish:legacy:assets_install`.

## All lines

| Branch | Install | Platform line | Symfony | PHP | Status |
|---|---|---|---|---|---|
| [`6.x`](https://github.com/se7enxweb/LegacyBridge/tree/6.x) | `se7enxweb/legacy-bridge:6.x-dev` | Exponential Platform Legacy 6 / Nexus 6 (Ibexa 6 kernel) | 8.1 | 8.4+ | current (default branch) |
| [`5.x`](https://github.com/se7enxweb/LegacyBridge/tree/5.x) | `se7enxweb/legacy-bridge:^5.0.15` | Exponential Platform Legacy 5 (Ibexa 5 kernel) | 7.4 | 8.3+ | maintained |
| [`4.x`](https://github.com/se7enxweb/LegacyBridge/tree/4.x) | `se7enxweb/legacy-bridge:^4.0.0.8` | Exponential Platform Legacy 4.6 | 5.4 | 7.4 - 8.x | maintained |
| [`3.x`](https://github.com/se7enxweb/LegacyBridge/tree/3.x) | `se7enxweb/legacy-bridge:^3.0.0.37` | Exponential Platform Legacy 3.3 (kernel 1.3) | 5.4 | 8.0+ | maintained |
| [`master`](https://github.com/se7enxweb/LegacyBridge/tree/master) | `se7enxweb/legacy-bridge:^2.1` | Exponential Platform Legacy 2.5 (kernel 7.5) | 3.4 | 7.1.3+, 8.1 - 8.2 | maintained |
| **[`1.5`](https://github.com/se7enxweb/LegacyBridge/tree/1.5)** (this branch) | `se7enxweb/legacy-bridge:~1.5.0` | eZ Platform 1.13 LTS (kernel 6.13) | 2.x / 3.x | 5.x / 7.x | historical |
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
- [se7enxweb/exponential](https://github.com/se7enxweb/exponential): Exponential, the legacy kernel
- Project site: <https://platform.exponential.earth>

## Issues and contributions

Report issues at <https://github.com/se7enxweb/LegacyBridge/issues> and name the branch (`1.5`) you use. Pull requests go
against the branch of the line they fix.

## Copyright

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.

- Copyright (C) 1999-2016 eZ Systems AS, the original authors, as stated in [LICENSE](LICENSE). Their
  work on this code base runs from 2012 to 2019.
- Copyright (C) 2026 7x ([se7enx.com](https://se7enx.com)), for the changes made in this fork.

## License

This branch is licensed under the GNU General Public License, version 2.0
(SPDX: `GPL-2.0`), as declared in its `composer.json`. The full license text is in [LICENSE](LICENSE).
