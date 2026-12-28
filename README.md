# zanqr

`zanqr` is a standalone PHP QR code encoder (byte mode only, with no decoder). Use it when your PHP application needs to generate version 1–40 QR codes from UTF-8 strings and render clean SVG output without installing image extensions. It selects the QR version and mask automatically, preserves module roles in `QrMatrix` (as `QrModuleType` cases, which can be added in any version, so a `match` on them needs a default), and supports square or circular modules with optional space for a center logo.

## Installation

```sh
composer require zanhosting/zanqr
```

ZanHosting's PHP libraries are released together under one version number, and libraries that use each other must have the same version. Update them all at once, because Composer can leave a library unchanged when you name only that one:

```sh
composer update "zanhosting/*"
```

Versions follow [Calendar Versioning](https://calver.org) as year, month, and count: `2026.12.0` is the first version of December 2026. Code that works with one version keeps working with every later version of the same year, unless a security fix makes a change unavoidable. Anything marked `@internal` can change in any version.

Requires PHP 8.5 or newer, with no extra extensions.

## Usage

### Rendering an SVG directly

```php
use ZanHosting\ZanQR\ZanQR;
use ZanHosting\ZanQR\_dto\QrOptions;
use ZanHosting\ZanQR\_enum\QrEccLevel;
use ZanHosting\ZanQR\_enum\QrModuleStyle;

$qr = new ZanQR();
$svg = $qr->renderSvg(
    data: 'https://example.com',
    options: new QrOptions(
        eccLevel: QrEccLevel::M,
        moduleStyle: QrModuleStyle::CIRCULAR,
        quietZoneSize: 4,
    ),
);
```

### Encoding a matrix separately

```php
use ZanHosting\ZanQR\ZanQR;
use ZanHosting\ZanQR\_dto\QrOptions;

$qr = new ZanQR();
$options = new QrOptions();
$matrix = $qr->encode(data: 'Hello, world!', options: $options);

if ($matrix->isDark(x: 0, y: 0)) {
    // Module at (0, 0) is dark.
}

$svg = $qr->renderMatrixSvg(matrix: $matrix, options: $options);
```

## Main components

- `ZanQR`: Encodes data into a `QrMatrix` (`encode()`) and renders SVG markup directly (`renderSvg()`) or from an existing matrix (`renderMatrixSvg()`).
- `QrMatrix`: Holds the encoded module grid and module roles.
- `_dto\QrOptions`, `_enum\QrEccLevel`, and `_enum\QrModuleStyle`: Configuration value object and enums for error-correction levels and module shapes.

## Attribution

The encoding tables and logic follow ISO/IEC 18004 and are ported from `chillerlan/php-qrcode` 5.0.5 (MIT License), together with a GF(256) Reed-Solomon codec in the style of ZXing (Apache License 2.0).

## Security, contributing, and license

- **Security:** To report a vulnerability privately, follow the instructions in [SECURITY.md](SECURITY.md).
- **Contributing:** See [CONTRIBUTING.md](CONTRIBUTING.md) before opening a pull request.
- **License:** Licensed under the [Apache License 2.0](LICENSE); see [NOTICE](NOTICE) for third-party attributions.
