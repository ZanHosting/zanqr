<?php

declare(strict_types=1);

namespace ZanHosting\ZanQR\_dto;

use ZanHosting\ZanQR\_enum\QrEccLevel;
use ZanHosting\ZanQR\_enum\QrModuleStyle;

/** Encoding and rendering options for ZanQR. */
final class QrOptions
{
    /**
     * @param int $maskPattern -1 selects the best mask by penalty evaluation,
     *     0-7 forces one.
     * @param int $logoSize Side length, in modules, of the cleared center
     *     square. 0 disables.
     * @param string $logoSvg Raw SVG fragment drawn inside the cleared square,
     *     relative to its top-left corner.
     */
    public function __construct(
        public QrEccLevel $eccLevel = QrEccLevel::L,
        public QrModuleStyle $moduleStyle = QrModuleStyle::SQUARE,
        public float $circleRadius = 0.4,
        public string $darkColor = '#000',
        public string $lightColor = '#fff',
        public bool $drawLightModules = false,
        public int $quietZoneSize = 4,
        public int $maskPattern = -1,
        public int $minVersion = 1,
        public int $maxVersion = 40,
        public int $logoSize = 0,
        public string $logoSvg = '',
    ) {}
}
