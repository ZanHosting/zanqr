<?php

declare(strict_types=1);

namespace ZanHosting\ZanQR\_enum;

/** Structural role of a module inside a QR matrix. Cases can be added in any version, so a `match` on them needs a default. */
enum QrModuleType
{
    case DATA;
    case FINDER;
    case SEPARATOR;
    case ALIGNMENT;
    case TIMING;
    case FORMAT;
    case VERSION;
    case DARK_MODULE;
    case QUIET_ZONE;
    case LOGO;
}
