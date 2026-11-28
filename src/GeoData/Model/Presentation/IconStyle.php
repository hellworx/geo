<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML IconStyle: icon, color, scale, heading and hot spot.
 */
final class IconStyle extends StyleOperand
{
    use \GeoData\Model\Extension\UnknownChildren;

    private ?Color $color;
    private ?string $colorMode;
    private ?float $scale;
    private ?float $heading;
    private ?Icon $icon;
    private ?HotSpot $hotSpot;

    public function __construct(
        ?Color $color = null,
        ?string $colorMode = null,
        ?float $scale = null,
        ?float $heading = null,
        ?Icon $icon = null,
        ?HotSpot $hotSpot = null
    ) {
        if ($colorMode !== null && !KmlValues::isColorMode($colorMode)) {
            throw new InvalidArgumentException('Invalid KML IconStyle colorMode.');
        }
        if ($scale !== null && (!is_finite($scale) || $scale < 0.0)) {
            throw new InvalidArgumentException('KML IconStyle scale must not be negative.');
        }
        if ($heading !== null && !is_finite($heading)) {
            throw new InvalidArgumentException('KML IconStyle heading must be finite.');
        }

        $this->color = $color;
        $this->colorMode = $colorMode;
        $this->scale = $scale;
        $this->heading = $heading;
        $this->icon = $icon;
        $this->hotSpot = $hotSpot;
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

    public function getHeading(): ?float
    {
        return $this->heading;
    }

    public function getIcon(): ?Icon
    {
        return $this->icon;
    }

    public function getHotSpot(): ?HotSpot
    {
        return $this->hotSpot;
    }
}
