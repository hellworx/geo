<?php

namespace GeoData\Model\Kml;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Presentation\Color;
use GeoData\Model\Presentation\KmlValues;
use GeoData\Model\Presentation\LatLonBox;
use GeoData\Model\Presentation\ResourceLink;

/**
 * KML GroundOverlay: an image draped over a geographic quad.
 */
final class GroundOverlay extends AbstractFeature
{
    private ?Color $color;
    private ?int $drawOrder;
    private ?ResourceLink $icon;
    private ?float $altitude;
    private ?string $altitudeMode;
    private ?LatLonBox $latLonBox;
    private ?Geometry\GxLatLonQuad $latLonQuad;

    public function __construct(
        ?Color $color = null,
        ?int $drawOrder = null,
        ?ResourceLink $icon = null,
        ?float $altitude = null,
        ?string $altitudeMode = null,
        ?LatLonBox $latLonBox = null,
        ?Geometry\GxLatLonQuad $latLonQuad = null,
        ?string $id = null,
        ?string $targetId = null
    ) {
        parent::__construct($id, $targetId);
        if ($drawOrder !== null && $drawOrder < 0) {
            throw new InvalidArgumentException('KML GroundOverlay drawOrder must not be negative.');
        }
        if ($altitude !== null && !is_finite($altitude)) {
            throw new InvalidArgumentException('KML GroundOverlay altitude must be finite.');
        }
        if ($altitudeMode !== null && !KmlValues::isAltitudeMode($altitudeMode)) {
            throw new InvalidArgumentException('Invalid KML GroundOverlay altitudeMode.');
        }

        $this->color = $color;
        $this->drawOrder = $drawOrder;
        $this->icon = $icon;
        $this->altitude = $altitude;
        $this->altitudeMode = $altitudeMode;
        $this->latLonBox = $latLonBox;
        $this->latLonQuad = $latLonQuad;
    }

    public function getColor(): ?Color
    {
        return $this->color;
    }

    public function getDrawOrder(): ?int
    {
        return $this->drawOrder;
    }

    public function getIcon(): ?ResourceLink
    {
        return $this->icon;
    }

    public function getAltitude(): ?float
    {
        return $this->altitude;
    }

    public function getAltitudeMode(): ?string
    {
        return $this->altitudeMode;
    }

    public function getLatLonBox(): ?LatLonBox
    {
        return $this->latLonBox;
    }

    public function getLatLonQuad(): ?Geometry\GxLatLonQuad
    {
        return $this->latLonQuad;
    }

    public function setColor(?Color $color): void
    {
        $this->color = $color;
    }

    public function setDrawOrder(?int $drawOrder): void
    {
        if ($drawOrder !== null && $drawOrder < 0) {
            throw new InvalidArgumentException('KML GroundOverlay drawOrder must not be negative.');
        }
        $this->drawOrder = $drawOrder;
    }

    public function setIcon(?ResourceLink $icon): void
    {
        $this->icon = $icon;
    }

    public function setAltitude(?float $altitude): void
    {
        if ($altitude !== null && !is_finite($altitude)) {
            throw new InvalidArgumentException('KML GroundOverlay altitude must be finite.');
        }
        $this->altitude = $altitude;
    }

    public function setAltitudeMode(?string $altitudeMode): void
    {
        if ($altitudeMode !== null && !KmlValues::isAltitudeMode($altitudeMode)) {
            throw new InvalidArgumentException('Invalid KML GroundOverlay altitudeMode.');
        }
        $this->altitudeMode = $altitudeMode;
    }

    public function setLatLonBox(?LatLonBox $latLonBox): void
    {
        $this->latLonBox = $latLonBox;
    }

    public function setLatLonQuad(?Geometry\GxLatLonQuad $latLonQuad): void
    {
        $this->latLonQuad = $latLonQuad;
    }
}
