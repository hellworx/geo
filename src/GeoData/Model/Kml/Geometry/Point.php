<?php

namespace GeoData\Model\Kml\Geometry;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Geometry\Position;
use GeoData\Model\Presentation\KmlValues;
use GeoData\Model\Presentation\TimeStamp;

/**
 * KML Point geometry.
 */
final class Point extends AbstractGeometry
{
    private Position $position;
    private ?bool $extrude;
    private ?string $altitudeMode;
    private string $altitudeModeNamespace;

    public function __construct(
        Position $position,
        ?bool $extrude = null,
        ?string $altitudeMode = null,
        ?string $id = null,
        ?string $targetId = null,
        string $altitudeModeNamespace = TimeStamp::NS_KML
    ) {
        parent::__construct($id, $targetId);
        if ($altitudeMode !== null && !KmlValues::isAltitudeMode($altitudeMode)) {
            throw new InvalidArgumentException('Invalid KML Point altitudeMode.');
        }
        if (!in_array($altitudeModeNamespace, [TimeStamp::NS_KML, TimeStamp::NS_GX], true)) {
            throw new InvalidArgumentException('A KML altitudeMode namespace must be the KML or gx namespace.');
        }

        $this->position = $position;
        $this->extrude = $extrude;
        $this->altitudeMode = $altitudeMode;
        $this->altitudeModeNamespace = $altitudeModeNamespace;
    }

    public function getPosition(): Position
    {
        return $this->position;
    }

    public function getExtrude(): ?bool
    {
        return $this->extrude;
    }

    public function getAltitudeMode(): ?string
    {
        return $this->altitudeMode;
    }

    public function getAltitudeModeNamespace(): string
    {
        return $this->altitudeModeNamespace;
    }
}
