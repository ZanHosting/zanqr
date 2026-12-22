<?php

declare(strict_types=1);

namespace ZanHosting\ZanQR\_enum;

/**
 * QR error-correction level. Values are the row ordinals into the
 * capacity, format-pattern, and Reed-Solomon block tables.
 */
enum QrEccLevel: int
{
    case L = 0;
    case M = 1;
    case Q = 2;
    case H = 3;
}
