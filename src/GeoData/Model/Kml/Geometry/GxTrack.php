<?php

namespace GeoData\Model\Kml\Geometry;

use GeoData\Model\Data\ExtendedData;
use GeoData\Model\Data\GxSimpleArrayData;
use GeoData\Model\Data\SchemaData;
use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Extension\XmlElement;
use GeoData\Model\GPS\Track as GpsTrack;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\GPS\TrackSegment;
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
        ?string $targetId = null
    ) {
        parent::__construct($id, $targetId);
        if ($altitudeMode !== null && !KmlValues::isAltitudeMode($altitudeMode)) {
            throw new \InvalidArgumentException('Invalid gx:Track altitudeMode.');
        }
        if ($angles !== [] && count($angles) !== count($coords)) {
            throw new \InvalidArgumentException('gx:Track angles must match the number of coordinates.');
        }

        $this->whens = array_values($whens);
        $this->coords = array_values($coords);
        $this->angles = array_values($angles);
        $this->extendedData = $extendedData;
        $this->model = $model;
        $this->altitudeMode = $altitudeMode;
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

    /**
     * Maps this track to the common GPS model. Timestamps, angles and schema
     * arrays all survive: full timestamps become GPX times, partial dates and
     * gx values stay as extensions on the matching point.
     */
    public function toTrack(): GpsTrack
    {
        $points = [];
        foreach ($this->coords as $index => $coord) {
            $point = new TrackPoint($coord->toPosition());
            $when = $this->whens[$index] ?? null;
            if ($when !== null) {
                if ($when->getDateTime() !== null) {
                    $point->setTime($when->getDateTime());
                } else {
                    $extension = new XmlElement(TimeStamp::NS_GX, 'when', 'gx');
                    $extension->addChild($when->getText());
                    $point->getExtensions()->add($extension);
                }
            }
            $angle = $this->angles[$index] ?? null;
            if ($angle !== null) {
                $extension = new XmlElement(TimeStamp::NS_GX, 'angles', 'gx');
                $extension->addChild(implode(' ', [
                    $this->formatNumber($angle->getHeading()),
                    $this->formatNumber($angle->getTilt()),
                    $this->formatNumber($angle->getRoll()),
                ]));
                $point->getExtensions()->add($extension);
            }
            if ($this->extendedData !== null) {
                foreach ($this->extendedData->getSchemaData() as $schemaData) {
                    foreach ($schemaData->getArrays() as $array) {
                        $value = $array->getValues()[$index] ?? null;
                        if ($value === null) {
                            continue;
                        }
                        $point->getExtensions()->add($this->arrayValueElement($array, $value));
                    }
                }
            }
            $points[] = $point;
        }

        $track = new GpsTrack();
        $track->addSegment(new TrackSegment($points));

        return $track;
    }

    /**
     * Builds a gx:Track from a common GPS track, keeping per-point angles and
     * schema arrays found in point extensions.
     */
    public static function fromTrack(GpsTrack $track, ?ExtendedData $extendedData = null): self
    {
        $whens = [];
        $coords = [];
        /** @var list<GxAngle|null> $angleValues */
        $angleValues = [];
        /** @var array<string, array<int, string>> $arrayValues */
        $arrayValues = [];
        $pointIndex = 0;

        foreach ($track->getSegments() as $segment) {
            foreach ($segment->getPoints() as $point) {
                $timeText = self::pointTimeText($point->getTime(), $point->getTimeString());
                if ($timeText === null) {
                    throw new \InvalidArgumentException(
                        'A gx:Track needs a timestamp for every point; convert untimed segments to LineString.'
                    );
                }
                $whens[] = new KmlTime($timeText);
                $position = $point->getPosition();
                $coords[] = new GxCoord($position->getLongitude(), $position->getLatitude(), $position->getAltitude());
                $angleValues[] = self::findAngle($point->getExtensions());
                foreach ($point->getExtensions()->findByNamespace(TimeStamp::NS_GX) as $extension) {
                    if ($extension->getLocalName() !== 'SimpleArrayData' || $extension->getAttribute('name') === null) {
                        continue;
                    }
                    $name = (string) $extension->getAttribute('name');
                    $offset = 0;
                    foreach ($extension->getChildren() as $child) {
                        if ($child instanceof XmlElement && $child->getLocalName() === 'value') {
                            $arrayValues[$name][$pointIndex + $offset] = $child->getText();
                            $offset++;
                        }
                    }
                }
                $pointIndex++;
            }
        }

        // Only keep complete angle sets and arrays: gx:Track needs one entry per
        // coordinate, and padding would invent data.
        $angles = [];
        if ($angleValues !== [] && count(array_filter($angleValues)) === count($angleValues)) {
            /** @var list<GxAngle> $angles */
            $angles = $angleValues;
        }

        $arrayData = [];
        foreach ($arrayValues as $name => $values) {
            if (count($values) !== $pointIndex) {
                continue;
            }
            ksort($values);
            if (array_keys($values) !== range(0, $pointIndex - 1)) {
                continue;
            }
            $arrayData[] = new GxSimpleArrayData($name, array_values($values));
        }
        if ($arrayData !== []) {
            $extendedData = new ExtendedData($extendedData?->getData() ?? [], [new SchemaData(null, [], $arrayData)]);
        }

        return new self($whens, $coords, $angles, $extendedData);
    }

    private function arrayValueElement(GxSimpleArrayData $array, string $value): XmlElement
    {
        $element = new XmlElement(TimeStamp::NS_GX, 'SimpleArrayData', 'gx');
        $element->addAttribute(new \GeoData\Model\Extension\XmlAttribute(null, 'name', $array->getName()));
        $valueElement = new XmlElement(TimeStamp::NS_GX, 'value', 'gx');
        $valueElement->addChild($value);
        $element->addChild($valueElement);

        return $element;
    }

    private static function findAngle(ExtensionBag $extensions): ?GxAngle
    {
        foreach ($extensions->findByNamespace(TimeStamp::NS_GX) as $extension) {
            if ($extension->getLocalName() !== 'angles') {
                continue;
            }
            $parts = preg_split('/\s+/', trim($extension->getText())) ?: [];
            if (count($parts) < 3) {
                continue;
            }

            return new GxAngle((float) $parts[0], (float) $parts[1], (float) $parts[2]);
        }

        return null;
    }

    private static function pointTimeText(?\DateTimeImmutable $time, ?string $timeString): ?string
    {
        if ($timeString !== null && $timeString !== '') {
            return $timeString;
        }
        if ($time !== null) {
            return $time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        }

        return null;
    }

    private function formatNumber(float $value): string
    {
        $encoded = json_encode($value);
        if (is_string($encoded) && preg_match('/[eE]/', $encoded) !== 1) {
            return $encoded;
        }
        $formatted = rtrim(rtrim(sprintf('%.15F', $value), '0'), '.');

        return $formatted === '-0' || $formatted === '' ? '0' : $formatted;
    }
}
