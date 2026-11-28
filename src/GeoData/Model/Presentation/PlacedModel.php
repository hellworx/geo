<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Extension\ExtensionBag;

/**
 * A placed 3D model: resource link, georeference, orientation and scale.
 */
final class PlacedModel
{
    private ?ResourceLink $link;
    private ?Location $location;
    private ?Orientation $orientation;
    private ?Scale $scale;
    private ?string $altitudeMode;
    private ExtensionBag $unknown;

    public function __construct(
        ?ResourceLink $link = null,
        ?Location $location = null,
        ?Orientation $orientation = null,
        ?Scale $scale = null,
        ?string $altitudeMode = null,
        ?ExtensionBag $unknown = null
    ) {
        if ($altitudeMode !== null && !KmlValues::isAltitudeMode($altitudeMode)) {
            throw new InvalidArgumentException('Invalid KML Model altitudeMode.');
        }

        $this->link = $link;
        $this->location = $location;
        $this->orientation = $orientation;
        $this->scale = $scale;
        $this->altitudeMode = $altitudeMode;
        $this->unknown = $unknown ?? new ExtensionBag();
    }

    public function getLink(): ?ResourceLink
    {
        return $this->link;
    }

    public function getLocation(): ?Location
    {
        return $this->location;
    }

    public function getOrientation(): ?Orientation
    {
        return $this->orientation;
    }

    public function getScale(): ?Scale
    {
        return $this->scale;
    }

    public function getAltitudeMode(): ?string
    {
        return $this->altitudeMode;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
