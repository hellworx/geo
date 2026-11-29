<?php

namespace Geo\KML;

use Geo\Exception\InvalidArgumentException;
use Geo\Exception\RuntimeException;
use Geo\Model\Document;
use Geo\Model\FeatureInterface;
use Geo\Model\Geometry\Geometry;
use Geo\Model\Geometry\GeometryCollection;
use Geo\Model\Geometry\LinearRing;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\MultiLineString;
use Geo\Model\Geometry\MultiPoint;
use Geo\Model\Geometry\MultiPolygon;
use Geo\Model\Geometry\Point;
use Geo\Model\Geometry\Polygon;
use Geo\Model\Geometry\Position;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\TrackSegment;
use Geo\WriterInterface;

/**
 * XMLWriter based KML 2.2 writer for the GPS exchange subset.
 *
 * One Placemark is written per feature. Lines that carry coordTimes are
 * written as gx:Track/gx:MultiTrack, which keeps GPS point times. Styles,
 * overlays, tours and network links are not modelled.
 */
final class KMLWriter implements WriterInterface
{
    public const NS = KMLReader::NS;
    public const GX = KMLReader::GX;

    public function writeFile(Document $document, string $path): void
    {
        $temporary = $path . '.tmp.' . uniqid('', true);
        try {
            $writer = new \XMLWriter();
            if (!@$writer->openURI($temporary)) {
                throw new RuntimeException(sprintf('Unable to write KML file "%s".', $path));
            }
            $writer->setIndent(true);
            $writer->setIndentString('  ');
            $this->writeDocument($writer, $document);
            $writer->flush();
            if (!@rename($temporary, $path)) {
                throw new RuntimeException(sprintf('Unable to replace KML file "%s".', $path));
            }
        } catch (\Throwable $exception) {
            if (@is_file($temporary)) {
                @unlink($temporary);
            }
            throw $exception;
        }
    }

    public function writeString(Document $document): string
    {
        $writer = new \XMLWriter();
        $writer->openMemory();
        $writer->setIndent(true);
        $writer->setIndentString('  ');
        $this->writeDocument($writer, $document);

        return (string) $writer->outputMemory(true);
    }

    private function writeDocument(\XMLWriter $writer, Document $document): void
    {
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('kml');
        $writer->writeAttribute('xmlns', self::NS);
        $writer->writeAttribute('xmlns:gx', self::GX);
        $writer->startElement('Document');

        $metadata = $document->getMetadata();
        if ($metadata !== null) {
            $this->writeText($writer, 'name', $metadata->getName());
            $this->writeText($writer, 'description', $metadata->getDescription());
        }

        foreach ($document->getFeatures() as $feature) {
            if ($feature instanceof Track) {
                $segmentIndex = 0;
                foreach ($feature->getSegments() as $segment) {
                    if ($segment->getPoints() === []) {
                        $segmentIndex++;
                        continue;
                    }
                    $this->writePlacemark($writer, $feature, $segment, $segmentIndex);
                    $segmentIndex++;
                }
                continue;
            }
            $this->writePlacemark($writer, $feature);
        }

        $writer->endElement();
        $writer->endElement();
        $writer->endDocument();
    }

    private function writePlacemark(
        \XMLWriter $writer,
        FeatureInterface $feature,
        ?TrackSegment $segment = null,
        int $segmentIndex = 0
    ): void {
        $properties = clone ($feature->getProperties() ?? new \stdClass());
        if ($feature instanceof Track) {
            $properties->gpxType = 'track';
            $name = $feature->getName();
            $properties->gpxTrack = $name !== null && $name !== ''
                ? $name
                : 'track-' . spl_object_id($feature);
            $properties->gpxSegment = $segmentIndex;
        } elseif ($feature instanceof Route) {
            $properties->gpxType = 'route';
        }
        $writer->startElement('Placemark');

        if ($feature->hasId() && (is_string($feature->getId()) || is_int($feature->getId()))) {
            $id = (string) $feature->getId();
            $this->assertValidString($id, 'Placemark id');
            $writer->writeAttribute('id', $id);
        }

        $this->writeText($writer, 'name', $this->stringProperty($properties, 'name'));
        $this->writeText($writer, 'address', $this->stringProperty($properties, 'address'));
        $this->writeText($writer, 'description', $this->stringProperty($properties, 'description'));
        $this->writeTime($writer, $properties);
        $this->writeExtendedData($writer, $properties);
        if ($segment !== null) {
            $this->writeSegmentGeometry($writer, $segment);
        } else {
            $this->writeFeatureGeometry($writer, $feature, $properties);
        }

        $writer->endElement();
    }

    private function writeSegmentGeometry(\XMLWriter $writer, TrackSegment $segment): void
    {
        $positions = [];
        $times = [];
        $hasTime = false;
        foreach ($segment->getPoints() as $point) {
            $positions[] = $point->getPosition();
            $time = $point->getTimeString()
                ?? $point->getTime()?->format(\DateTimeInterface::RFC3339_EXTENDED);
            $times[] = $time;
            $hasTime = $hasTime || $time !== null;
        }

        if ($hasTime) {
            $this->writeGxTrack($writer, $positions, $times);
        } elseif (count($positions) === 1) {
            $this->writePoint($writer, $positions[0]);
        } else {
            $this->writeLineString($writer, $positions);
        }
    }

    private function writeTime(\XMLWriter $writer, \stdClass $properties): void
    {
        $time = $this->stringProperty($properties, 'time');
        if ($time !== null) {
            $writer->startElement('TimeStamp');
            $this->writeText($writer, 'when', $time);
            $writer->endElement();

            return;
        }

        $begin = $this->stringProperty($properties, 'begin');
        $end = $this->stringProperty($properties, 'end');
        if ($begin === null && $end === null) {
            return;
        }
        $writer->startElement('TimeSpan');
        $this->writeText($writer, 'begin', $begin);
        $this->writeText($writer, 'end', $end);
        $writer->endElement();
    }

    private function writeExtendedData(\XMLWriter $writer, \stdClass $properties): void
    {
        $reserved = [
            'name' => true,
            'address' => true,
            'description' => true,
            'time' => true,
            'begin' => true,
            'end' => true,
            'coordTimes' => true,
            'links' => true,
        ];

        $values = [];
        foreach (get_object_vars($properties) as $name => $value) {
            if (isset($reserved[$name])) {
                continue;
            }
            if (is_string($value)) {
                $values[$name] = $value;
            } elseif (is_int($value)) {
                $values[$name] = (string) $value;
            } elseif (is_float($value)) {
                $values[$name] = $this->number($value);
            } elseif (is_bool($value)) {
                $values[$name] = $value ? 'true' : 'false';
            }
        }
        if ($values === []) {
            return;
        }

        $writer->startElement('ExtendedData');
        foreach ($values as $name => $value) {
            $this->assertValidString((string) $name, 'ExtendedData name');
            $this->assertValidString($value, 'ExtendedData value');
            $writer->startElement('Data');
            $writer->writeAttribute('name', (string) $name);
            $writer->writeElement('value', $value);
            $writer->endElement();
        }
        $writer->endElement();
    }

    private function writeFeatureGeometry(\XMLWriter $writer, FeatureInterface $feature, \stdClass $properties): void
    {
        if ($feature instanceof Route) {
            $this->writeRouteGeometry($writer, $feature);

            return;
        }

        $geometry = $feature->getGeometry();
        if ($geometry === null) {
            return;
        }
        $times = property_exists($properties, 'coordTimes') && is_array($properties->coordTimes)
            ? $properties->coordTimes
            : null;
        $this->writeGeometry($writer, $geometry, $times);
    }

    private function writeRouteGeometry(\XMLWriter $writer, Route $route): void
    {
        $positions = [];
        $times = [];
        $hasTime = false;
        foreach ($route->getPoints() as $point) {
            $positions[] = $point->getPosition();
            $time = $point->getTimeString()
                ?? $point->getTime()?->format(\DateTimeInterface::RFC3339_EXTENDED);
            $times[] = $time;
            $hasTime = $hasTime || $time !== null;
        }

        if ($positions === []) {
            return;
        }
        if ($hasTime) {
            $this->writeGxTrack($writer, $positions, $times);
        } elseif (count($positions) === 1) {
            $this->writePoint($writer, $positions[0]);
        } else {
            $this->writeLineString($writer, $positions);
        }
    }

    /**
     * @param mixed $times A flat list of time strings/null or a list of such
     *     lists for a MultiLineString.
     */
    private function writeGeometry(\XMLWriter $writer, Geometry $geometry, mixed $times): void
    {
        if ($geometry instanceof Point) {
            if ($geometry->getPosition() !== null) {
                $this->writePoint($writer, $geometry->getPosition());
            }

            return;
        }
        if ($geometry instanceof MultiPoint) {
            $writer->startElement('MultiGeometry');
            foreach ($geometry->getPositions() as $position) {
                $this->writePoint($writer, $position);
            }
            $writer->endElement();

            return;
        }
        if ($geometry instanceof LinearRing) {
            $this->writeRing($writer, $geometry);

            return;
        }
        if ($geometry instanceof LineString) {
            $this->writeLineOrTrack($writer, $geometry->getPositions(), $times);

            return;
        }
        if ($geometry instanceof MultiLineString) {
            $this->writeMultiLine($writer, $geometry, $times);

            return;
        }
        if ($geometry instanceof Polygon) {
            $this->writePolygon($writer, $geometry);

            return;
        }
        if ($geometry instanceof MultiPolygon) {
            $writer->startElement('MultiGeometry');
            foreach ($geometry->getPolygons() as $polygon) {
                $this->writePolygon($writer, $polygon);
            }
            $writer->endElement();

            return;
        }
        if ($geometry instanceof GeometryCollection) {
            $writer->startElement('MultiGeometry');
            foreach ($geometry->getGeometries() as $child) {
                $this->writeGeometry($writer, $child, null);
            }
            $writer->endElement();
        }
    }

    private function writeMultiLine(\XMLWriter $writer, MultiLineString $geometry, mixed $times): void
    {
        $lines = $geometry->getLineStrings();
        if (is_array($times) && $this->isNestedTimes($times, count($lines))) {
            $writer->startElement('gx:MultiTrack');
            foreach ($lines as $index => $line) {
                $lineTimes = $times[$index];
                if (is_array($lineTimes) && count($lineTimes) === $line->count() && $this->hasTime($lineTimes)) {
                    $this->writeGxTrack($writer, $line->getPositions(), $lineTimes);
                } else {
                    $this->writeLineString($writer, $line->getPositions());
                }
            }
            $writer->endElement();

            return;
        }

        $writer->startElement('MultiGeometry');
        foreach ($lines as $line) {
            $this->writeLineString($writer, $line->getPositions());
        }
        $writer->endElement();
    }

    /**
     * @param list<Position> $positions
     */
    private function writeLineOrTrack(\XMLWriter $writer, array $positions, mixed $times): void
    {
        if (
            is_array($times)
            && !$this->isNestedTimes($times, 1)
            && count($times) === count($positions)
            && $this->hasTime($times)
        ) {
            $this->writeGxTrack($writer, $positions, $times);

            return;
        }

        $this->writeLineString($writer, $positions);
    }

    /**
     * @param list<Position> $positions
     */
    private function writeLineString(\XMLWriter $writer, array $positions): void
    {
        $writer->startElement('LineString');
        $writer->writeElement('coordinates', $this->coordinatesText($positions));
        $writer->endElement();
    }

    private function writePoint(\XMLWriter $writer, Position $position): void
    {
        $writer->startElement('Point');
        $writer->writeElement('coordinates', $this->coordinatesText([$position]));
        $writer->endElement();
    }

    private function writeRing(\XMLWriter $writer, LinearRing $ring): void
    {
        $writer->startElement('LinearRing');
        $writer->writeElement('coordinates', $this->coordinatesText($ring->getPositions()));
        $writer->endElement();
    }

    private function writePolygon(\XMLWriter $writer, Polygon $polygon): void
    {
        $writer->startElement('Polygon');
        foreach ($polygon->getRings() as $index => $ring) {
            $writer->startElement($index === 0 ? 'outerBoundaryIs' : 'innerBoundaryIs');
            $this->writeRing($writer, $ring);
            $writer->endElement();
        }
        $writer->endElement();
    }

    /**
     * @param list<Position> $positions
     * @param list<string|null> $times
     */
    private function writeGxTrack(\XMLWriter $writer, array $positions, array $times): void
    {
        $writer->startElement('gx:Track');
        foreach ($times as $time) {
            if ($time === null) {
                continue;
            }
            $this->writeText($writer, 'when', $time);
        }
        foreach ($positions as $position) {
            $altitude = $position->getAltitude() ?? 0.0;
            $writer->writeElement(
                'gx:coord',
                $this->number($position->getLongitude())
                . ' ' . $this->number($position->getLatitude())
                . ' ' . $this->number($altitude)
            );
        }
        $writer->endElement();
    }

    /**
     * @param list<Position> $positions
     */
    private function coordinatesText(array $positions): string
    {
        $tuples = [];
        foreach ($positions as $position) {
            $tuples[] = implode(',', array_map(
                fn (float $value): string => $this->number($value),
                $position->toArray()
            ));
        }

        return implode(' ', $tuples);
    }

    /**
     * @param array<int|string, mixed> $times
     */
    private function isNestedTimes(array $times, int $lines): bool
    {
        if (count($times) !== $lines) {
            return false;
        }
        foreach ($times as $value) {
            if (!is_array($value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int|string, mixed> $times
     */
    private function hasTime(array $times): bool
    {
        foreach ($times as $time) {
            if ($time !== null) {
                return true;
            }
        }

        return false;
    }

    private function stringProperty(\stdClass $properties, string $name): ?string
    {
        if (!property_exists($properties, $name)) {
            return null;
        }
        $value = $properties->{$name};

        return is_string($value) ? $value : null;
    }

    private function writeText(\XMLWriter $writer, string $element, ?string $value): void
    {
        if ($value === null) {
            return;
        }
        $this->assertValidString($value, $element);

        $writer->writeElement($element, $value);
    }

    private function assertValidString(?string $value, string $field): void
    {
        if ($value === null) {
            return;
        }
        if (preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('KML field "%s" must be valid UTF-8.', $field));
        }
        if (preg_match('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', $value) === 1) {
            throw new InvalidArgumentException(sprintf('KML field "%s" contains invalid XML characters.', $field));
        }
    }

    private function number(float $value): string
    {
        if (!is_finite($value)) {
            throw new InvalidArgumentException('KML numeric values must be finite.');
        }
        if ($value === 0.0) {
            return '0';
        }
        $encoded = json_encode($value, JSON_PRESERVE_ZERO_FRACTION);
        if (is_string($encoded) && preg_match('/[eE]/', $encoded) !== 1) {
            return $encoded;
        }

        $decimals = 15;
        if (is_string($encoded) && preg_match('/^-?\d+(?:\.(\d+))?[eE]([+-]?\d+)$/', $encoded, $matches) === 1) {
            $fractionDigits = strlen($matches[1]);
            $decimals = max(0, -((int) $matches[2]) + $fractionDigits);
            $decimals = min($decimals, 324);
        }
        $formatted = rtrim(rtrim(sprintf('%.' . $decimals . 'F', $value), '0'), '.');

        return $formatted === '-0' || $formatted === '' ? '0' : $formatted;
    }
}
