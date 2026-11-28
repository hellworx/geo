<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML LineStyle, including the gx outer color/width and physical width
 * extensions.
 */
final class LineStyle extends StyleOperand
{
    use \GeoData\Model\Extension\UnknownChildren;

    private ?Color $color;
    private ?string $colorMode;
    private ?float $width;
    private ?Color $outerColor;
    private ?float $outerWidth;
    private ?float $physicalWidth;
    private ?bool $labelVisibility;

    public function __construct(
        ?Color $color = null,
        ?string $colorMode = null,
        ?float $width = null,
        ?Color $outerColor = null,
        ?float $outerWidth = null,
        ?float $physicalWidth = null,
        ?bool $labelVisibility = null
    ) {
        if ($colorMode !== null && !KmlValues::isColorMode($colorMode)) {
            throw new InvalidArgumentException('Invalid KML LineStyle colorMode.');
        }
        foreach (['width' => $width, 'outerWidth' => $outerWidth, 'physicalWidth' => $physicalWidth] as $name => $value) {
            if ($value !== null && (!is_finite($value) || $value < 0.0)) {
                throw new InvalidArgumentException(sprintf('KML LineStyle %s must not be negative.', $name));
            }
        }

        $this->color = $color;
        $this->colorMode = $colorMode;
        $this->width = $width;
        $this->outerColor = $outerColor;
        $this->outerWidth = $outerWidth;
        $this->physicalWidth = $physicalWidth;
        $this->labelVisibility = $labelVisibility;
    }

    public function getColor(): ?Color
    {
        return $this->color;
    }

    public function getColorMode(): ?string
    {
        return $this->colorMode;
    }

    public function getWidth(): ?float
    {
        return $this->width;
    }

    public function getOuterColor(): ?Color
    {
        return $this->outerColor;
    }

    public function getOuterWidth(): ?float
    {
        return $this->outerWidth;
    }

    public function getPhysicalWidth(): ?float
    {
        return $this->physicalWidth;
    }

    public function getLabelVisibility(): ?bool
    {
        return $this->labelVisibility;
    }
}
