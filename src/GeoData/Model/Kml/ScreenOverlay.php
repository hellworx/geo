<?php

namespace GeoData\Model\Kml;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Presentation\Color;
use GeoData\Model\Presentation\ResourceLink;
use GeoData\Model\Presentation\Vec2;

/**
 * KML ScreenOverlay: an image fixed to the screen, with optional rotation.
 */
final class ScreenOverlay extends AbstractFeature
{
    private ?Color $color;
    private ?int $drawOrder;
    private ?Vec2 $overlayXY;
    private ?Vec2 $screenXY;
    private ?Vec2 $rotationXY;
    private ?Vec2 $size;
    private ?float $rotation;
    private ?ResourceLink $icon;

    public function __construct(
        ?Color $color = null,
        ?int $drawOrder = null,
        ?Vec2 $overlayXY = null,
        ?Vec2 $screenXY = null,
        ?Vec2 $rotationXY = null,
        ?Vec2 $size = null,
        ?float $rotation = null,
        ?ResourceLink $icon = null,
        ?string $id = null,
        ?string $targetId = null
    ) {
        parent::__construct($id, $targetId);
        if ($drawOrder !== null && $drawOrder < 0) {
            throw new InvalidArgumentException('KML ScreenOverlay drawOrder must not be negative.');
        }
        if ($rotation !== null && !is_finite($rotation)) {
            throw new InvalidArgumentException('KML ScreenOverlay rotation must be finite.');
        }

        $this->color = $color;
        $this->drawOrder = $drawOrder;
        $this->overlayXY = $overlayXY;
        $this->screenXY = $screenXY;
        $this->rotationXY = $rotationXY;
        $this->size = $size;
        $this->rotation = $rotation;
        $this->icon = $icon;
    }

    public function getColor(): ?Color
    {
        return $this->color;
    }

    public function getDrawOrder(): ?int
    {
        return $this->drawOrder;
    }

    public function getOverlayXY(): ?Vec2
    {
        return $this->overlayXY;
    }

    public function getScreenXY(): ?Vec2
    {
        return $this->screenXY;
    }

    public function getRotationXY(): ?Vec2
    {
        return $this->rotationXY;
    }

    public function getSize(): ?Vec2
    {
        return $this->size;
    }

    public function getRotation(): ?float
    {
        return $this->rotation;
    }

    public function getIcon(): ?ResourceLink
    {
        return $this->icon;
    }

    public function setColor(?Color $color): void
    {
        $this->color = $color;
    }

    public function setDrawOrder(?int $drawOrder): void
    {
        $this->drawOrder = $drawOrder;
    }

    public function setOverlayXY(?Vec2 $overlayXY): void
    {
        $this->overlayXY = $overlayXY;
    }

    public function setScreenXY(?Vec2 $screenXY): void
    {
        $this->screenXY = $screenXY;
    }

    public function setRotationXY(?Vec2 $rotationXY): void
    {
        $this->rotationXY = $rotationXY;
    }

    public function setSize(?Vec2 $size): void
    {
        $this->size = $size;
    }

    public function setRotation(?float $rotation): void
    {
        $this->rotation = $rotation;
    }

    public function setIcon(?ResourceLink $icon): void
    {
        $this->icon = $icon;
    }
}
