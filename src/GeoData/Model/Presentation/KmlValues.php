<?php

namespace GeoData\Model\Presentation;

/**
 * The finite KML enumeration values that are shared by several presentation
 * objects.
 */
final class KmlValues
{
    public const ALTITUDE_CLAMP_TO_GROUND = 'clampToGround';
    public const ALTITUDE_RELATIVE_TO_GROUND = 'relativeToGround';
    public const ALTITUDE_ABSOLUTE = 'absolute';
    public const ALTITUDE_CLAMP_TO_SEA_FLOOR = 'clampToSeaFloor';
    public const ALTITUDE_RELATIVE_TO_SEA_FLOOR = 'relativeToSeaFloor';

    public const COLOR_MODE_NORMAL = 'normal';
    public const COLOR_MODE_RANDOM = 'random';

    public const ALTITUDE_MODES = [
        self::ALTITUDE_CLAMP_TO_GROUND,
        self::ALTITUDE_RELATIVE_TO_GROUND,
        self::ALTITUDE_ABSOLUTE,
        self::ALTITUDE_CLAMP_TO_SEA_FLOOR,
        self::ALTITUDE_RELATIVE_TO_SEA_FLOOR,
    ];

    public const COLOR_MODES = [
        self::COLOR_MODE_NORMAL,
        self::COLOR_MODE_RANDOM,
    ];

    private function __construct()
    {
    }

    public static function isAltitudeMode(string $mode): bool
    {
        return in_array($mode, self::ALTITUDE_MODES, true);
    }

    public static function isColorMode(string $mode): bool
    {
        return in_array($mode, self::COLOR_MODES, true);
    }
}
