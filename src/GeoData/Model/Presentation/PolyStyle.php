<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML PolyStyle: color, fill and outline flags.
 */
final class PolyStyle extends StyleOperand
{
    use \GeoData\Model\Extension\UnknownChildren;

    private ?Color $color;
    private ?string $colorMode;
    private ?bool $fill;
    private ?bool $outline;

    public function __construct(
        ?Color $color = null,
        ?string $colorMode = null,
        ?bool $fill = null,
        ?bool $outline = null
    ) {
        if ($colorMode !== null && !KmlValues::isColorMode($colorMode)) {
            throw new InvalidArgumentException('Invalid KML PolyStyle colorMode.');
        }

        $this->color = $color;
        $this->colorMode = $colorMode;
        $this->fill = $fill;
        $this->outline = $outline;
    }

    public function getColor(): ?Color
    {
        return $this->color;
    }

    public function getColorMode(): ?string
    {
        return $this->colorMode;
    }

    public function getFill(): ?bool
    {
        return $this->fill;
    }

    public function getOutline(): ?bool
    {
        return $this->outline;
    }
}
