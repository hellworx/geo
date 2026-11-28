<?php

namespace GeoData\Model\Kml\Geometry;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Geometry\Position;
use GeoData\Model\Presentation\KmlValues;
use GeoData\Model\Presentation\TimeStamp;

/**
 * KML LinearRing geometry: a closed boundary.
 */
final class LinearRing extends AbstractGeometry
{
    /** @var list<Position> */
    private array $positions;
    private ?bool $extrude;
    private ?bool $tessellate;
    private ?string $altitudeMode;
    private string $altitudeModeNamespace;

    /**
     * @param array<int, Position> $positions
     */
    public function __construct(
        array $positions,
        ?bool $extrude = null,
        ?bool $tessellate = null,
        ?string $altitudeMode = null,
        ?string $id = null,
        ?string $targetId = null,
        string $altitudeModeNamespace = TimeStamp::NS_KML
    ) {
        parent::__construct($id, $targetId);
        if ($altitudeMode !== null && !KmlValues::isAltitudeMode($altitudeMode)) {
            throw new InvalidArgumentException('Invalid KML LinearRing altitudeMode.');
        }
        if (!in_array($altitudeModeNamespace, [TimeStamp::NS_KML, TimeStamp::NS_GX], true)) {
            throw new InvalidArgumentException('A KML altitudeMode namespace must be the KML or gx namespace.');
        }

        $this->positions = array_values($positions);
        $this->extrude = $extrude;
        $this->tessellate = $tessellate;
        $this->altitudeMode = $altitudeMode;
        $this->altitudeModeNamespace = $altitudeModeNamespace;
    }

    /**
     * @return list<Position>
     */
    public function getPositions(): array
    {
        return $this->positions;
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
