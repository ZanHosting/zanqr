<?php

declare(strict_types=1);

namespace ZanHosting\ZanQR\_enum;

/** Structural role of a module inside a QR matrix. */
enum QrModuleType
{
    case Data;
    case Finder;
    case Separator;
    case Alignment;
    case Timing;
    case Format;
    case Version;
    case DarkModule;
    case QuietZone;
    case Logo;
}
