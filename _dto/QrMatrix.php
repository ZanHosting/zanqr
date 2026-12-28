<?php

declare(strict_types=1);

namespace ZanHosting\ZanQR\_dto;

use ZanHosting\ZanQR\_enum\QrEccLevel;
use ZanHosting\ZanQR\_enum\QrModuleType;

/** Encoded QR matrix returned by ZanQR::encode(). */
final class QrMatrix
{
    /**
     * @param array<int, array<int, bool>> $dark Row-major dark flags, quiet
     *     zone included.
     * @param array<int, array<int, QrModuleType>> $types Row-major module roles.
     */
    public function __construct(
        public int $size = 0,
        public array $dark = [],
        public array $types = [],
        public int $version = 1,
        public QrEccLevel $eccLevel = QrEccLevel::L,
        public int $maskPattern = 0,
    ) {}

    public function isDark(int $x, int $y): bool
    {
        return $this->dark[$y][$x] ?? false;
    }
}
