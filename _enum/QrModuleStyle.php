<?php

declare(strict_types=1);

namespace ZanHosting\ZanQR\_enum;

/** Render style for QR modules. New styles extend this enum. */
enum QrModuleStyle: string
{
    case SQUARE = 'square';
    case CIRCULAR = 'circular';
}
