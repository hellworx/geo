<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML LabelStyle: color and scale of a feature label.
 */
final class LabelStyle extends StyleOperand
{
    use \GeoData\Model\Extension\UnknownChildren;

    private ?Color $color;
    private ?string $colorMode;
    private ?float $scale;

    public function __construct(?Color $color = null, ?string $colorMode = null, ?float $scale = null)
    {
        if ($colorMode !== null && !KmlValues::isColorMode($colorMode)) {
            throw new InvalidArgumentException('Invalid KML LabelStyle colorMode.');
        }
        if ($scale !== null && (!is_finite($scale) || $scale < 0.0)) {
            throw new InvalidArgumentException('KML LabelStyle scale must not be negative.');
        }

        $this->color = $color;
        $this->colorMode = $colorMode;
        $this->scale = $scale;
    }

    public function getColor(): ?Color
    {
        return $this->color;
    }

    public function getColorMode(): ?string
    {
        return $this->colorMode;
    }

    public function getScale(): ?float
    {
        return $this->scale;
    }
}
