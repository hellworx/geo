<?php

namespace GeoData\Model\Kml\Geometry;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Presentation\KmlValues;

/**
 * gx:MultiTrack: several gx:Track geometries, optionally interpolated.
 */
final class GxMultiTrack extends AbstractGeometry
{
    /** @var list<GxTrack> */
    private array $tracks;
    private ?bool $interpolate;
    private ?string $altitudeMode;

    /**
     * @param array<int, GxTrack> $tracks
     */
    public function __construct(
        array $tracks = [],
        ?bool $interpolate = null,
        ?string $altitudeMode = null,
        ?string $id = null,
        ?string $targetId = null
    ) {
        parent::__construct($id, $targetId);
        if ($altitudeMode !== null && !KmlValues::isAltitudeMode($altitudeMode)) {
            throw new InvalidArgumentException('Invalid gx:MultiTrack altitudeMode.');
        }

        $this->tracks = array_values($tracks);
        $this->interpolate = $interpolate;
        $this->altitudeMode = $altitudeMode;
    }

    /**
     * @return list<GxTrack>
     */
    public function getTracks(): array
    {
        return $this->tracks;
    }

    public function getInterpolate(): ?bool
    {
        return $this->interpolate;
    }

    public function getAltitudeMode(): ?string
    {
        return $this->altitudeMode;
    }
}
