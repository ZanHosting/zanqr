<?php

declare(strict_types=1);

namespace ZanHosting\ZanQR\_enum;

/** Render style for QR modules. New styles extend this enum. */
enum QrModuleStyle: string
{
    case Square = 'square';
    case Circular = 'circular';
}
