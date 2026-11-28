<?php

namespace GeoData\Model\Kml\Geometry;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Data\ExtendedData;
use GeoData\Model\Presentation\KmlTime;
use GeoData\Model\Presentation\KmlValues;
use GeoData\Model\Presentation\TimeStamp;

/**
 * gx:Track: a time-stamped track with per-point coordinates, angles and
 * schema-backed sensor arrays.
 *
 * The arrays are kept in parallel lists rather than zipped, because KML allows
 * them to be present or absent independently and order is meaningful.
 */
final class GxTrack extends AbstractGeometry
{
    /** @var list<KmlTime> */
    private array $whens;
    /** @var list<GxCoord> */
    private array $coords;
    /** @var list<GxAngle> */
    private array $angles;
    private ?ExtendedData $extendedData;
    private ?Model $model;
    private ?string $altitudeMode;
    private ?bool $extrude;
    private ?bool $tessellate;

    /**
     * @param array<int, KmlTime> $whens
     * @param array<int, GxCoord> $coords
     * @param array<int, GxAngle> $angles
     */
    public function __construct(
        array $whens = [],
        array $coords = [],
        array $angles = [],
        ?ExtendedData $extendedData = null,
        ?Model $model = null,
        ?string $altitudeMode = null,
        ?string $id = null,
        ?string $targetId = null,
        ?bool $extrude = null,
        ?bool $tessellate = null
    ) {
        parent::__construct($id, $targetId);
        if ($altitudeMode !== null && !KmlValues::isAltitudeMode($altitudeMode)) {
            throw new InvalidArgumentException('Invalid gx:Track altitudeMode.');
        }
        if ($angles !== [] && count($angles) !== count($coords)) {
            throw new InvalidArgumentException('gx:Track angles must match the number of coordinates.');
        }

        $this->whens = array_values($whens);
        $this->coords = array_values($coords);
        $this->angles = array_values($angles);
        $this->extendedData = $extendedData;
        $this->model = $model;
        $this->altitudeMode = $altitudeMode;
        $this->extrude = $extrude;
        $this->tessellate = $tessellate;
    }

    /**
     * @return list<KmlTime>
     */
    public function getWhens(): array
    {
        return $this->whens;
    }

    /**
     * @return list<GxCoord>
     */
    public function getCoords(): array
    {
        return $this->coords;
    }

    /**
     * @return list<GxAngle>
     */
    public function getAngles(): array
    {
        return $this->angles;
    }

    public function getExtendedData(): ?ExtendedData
    {
        return $this->extendedData;
    }

    public function getModel(): ?Model
    {
        return $this->model;
    }

    public function getAltitudeMode(): ?string
    {
        return $this->altitudeMode;
    }

    public function getAltitudeModeNamespace(): string
    {
        return TimeStamp::NS_GX;
    }

    public function getExtrude(): ?bool
    {
        return $this->extrude;
    }

    public function getTessellate(): ?bool
    {
        return $this->tessellate;
    }
}
