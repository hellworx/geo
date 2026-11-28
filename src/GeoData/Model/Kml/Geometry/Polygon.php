<?php

namespace GeoData\Model\Kml\Geometry;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Presentation\KmlValues;
use GeoData\Model\Presentation\TimeStamp;

/**
 * KML Polygon geometry: one outer boundary and any inner boundaries.
 */
final class Polygon extends AbstractGeometry
{
    private ?LinearRing $outerBoundary;
    /** @var list<LinearRing> */
    private array $innerBoundaries;
    private ?bool $extrude;
    private ?bool $tessellate;
    private ?string $altitudeMode;
    private string $altitudeModeNamespace;

    /**
     * @param array<int, LinearRing> $innerBoundaries
     */
    public function __construct(
        ?LinearRing $outerBoundary = null,
        array $innerBoundaries = [],
        ?bool $extrude = null,
        ?bool $tessellate = null,
        ?string $altitudeMode = null,
        ?string $id = null,
        ?string $targetId = null,
        string $altitudeModeNamespace = TimeStamp::NS_KML
    ) {
        parent::__construct($id, $targetId);
        if ($altitudeMode !== null && !KmlValues::isAltitudeMode($altitudeMode)) {
            throw new InvalidArgumentException('Invalid KML Polygon altitudeMode.');
        }
        if (!in_array($altitudeModeNamespace, [TimeStamp::NS_KML, TimeStamp::NS_GX], true)) {
            throw new InvalidArgumentException('A KML altitudeMode namespace must be the KML or gx namespace.');
        }

        $this->outerBoundary = $outerBoundary;
        $this->innerBoundaries = array_values($innerBoundaries);
        $this->extrude = $extrude;
        $this->tessellate = $tessellate;
        $this->altitudeMode = $altitudeMode;
        $this->altitudeModeNamespace = $altitudeModeNamespace;
    }

    public function getOuterBoundary(): ?LinearRing
    {
        return $this->outerBoundary;
    }

    /**
     * @return list<LinearRing>
     */
    public function getInnerBoundaries(): array
    {
        return $this->innerBoundaries;
    }

    public function getExtrude(): ?bool
    {
        return $this->extrude;
    }

    public function getTessellate(): ?bool
    {
        return $this->tessellate;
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
