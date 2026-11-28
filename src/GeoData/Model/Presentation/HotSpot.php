<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * The KML IconStyle hotSpot definition.
 */
final class HotSpot
{
    public const UNITS_FRACTION = 'fraction';
    public const UNITS_PIXELS = 'pixels';
    public const UNITS_INSET_PIXELS = 'insetPixels';

    private float $x;
    private float $y;
    private string $xUnits;
    private string $yUnits;

    public function __construct(float $x, float $y, string $xUnits = self::UNITS_FRACTION, string $yUnits = self::UNITS_FRACTION)
    {
        if (!in_array($xUnits, [self::UNITS_FRACTION, self::UNITS_PIXELS, self::UNITS_INSET_PIXELS], true)) {
            throw new InvalidArgumentException('Invalid KML hotSpot xUnits.');
        }
        if (!in_array($yUnits, [self::UNITS_FRACTION, self::UNITS_PIXELS, self::UNITS_INSET_PIXELS], true)) {
            throw new InvalidArgumentException('Invalid KML hotSpot yUnits.');
        }

        $this->x = $x;
        $this->y = $y;
        $this->xUnits = $xUnits;
        $this->yUnits = $yUnits;
    }

    public function getX(): float
    {
        return $this->x;
    }

    public function getY(): float
    {
        return $this->y;
    }

    public function getXUnits(): string
    {
        return $this->xUnits;
    }

    public function getYUnits(): string
    {
        return $this->yUnits;
    }
}
