<?php

namespace Geo\KML;

use Geo\Exception\InvalidArgumentException;
use Geo\Exception\RuntimeException;
use Geo\Model\Document;
use Geo\Model\Feature;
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
use Geo\Model\GPS\Waypoint;
use Geo\Model\TimeString;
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
            if (!$this->writeDocument($writer, $document)) {
                throw new RuntimeException(sprintf('Unable to finish KML file "%s".', $path));
            }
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
        if (!$this->writeDocument($writer, $document)) {
            throw new RuntimeException('Unable to finish the KML document.');
        }

        return (string) $writer->outputMemory(true);
    }

    private function writeDocument(\XMLWriter $writer, Document $document): bool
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

        $trackNames = $this->trackNames($document);
        foreach ($document->getFeatures() as $feature) {
            if ($feature instanceof Track) {
                $trackName = $trackNames[spl_object_id($feature)] ?? null;
                $segmentIndex = 0;
                foreach ($feature->getSegments() as $segment) {
                    if ($segment->getPoints() === []) {
                        $segmentIndex++;
                        continue;
                    }
                    $this->writePlacemark($writer, $feature, $segment, $segmentIndex, $trackName);
                    $segmentIndex++;
                }
                continue;
            }
            $this->writePlacemark($writer, $feature);
        }

        $geometry = $document->getGeometry();
        if ($geometry !== null) {
            $this->writePlacemark($writer, new Feature($geometry));
        }

        $writer->endElement();
        $writer->endElement();

        return $writer->endDocument();
    }

    private function writePlacemark(
        \XMLWriter $writer,
        FeatureInterface $feature,
        ?TrackSegment $segment = null,
        int $segmentIndex = 0,
        ?string $trackName = null
    ): void {
        $properties = clone ($feature->getProperties() ?? new \stdClass());
        if ($feature instanceof Track) {
            $properties->gpxType = 'track';
            $properties->gpxTrack = $trackName ?? 'track-' . spl_object_id($feature);
            $properties->gpxSegment = $segmentIndex;
        } elseif ($feature instanceof Route) {
            $properties->gpxType = 'route';
        } elseif ($feature instanceof Waypoint) {
            $properties->gpxType = 'waypoint';
        }
        $writer->startElement('Placemark');

        if ($feature->hasId()) {
            $id = $feature->getId();
            if (!is_string($id) && !is_int($id)) {
                throw new InvalidArgumentException('A KML Placemark id must be a string or integer.');
            }
            $id = (string) $id;
            $this->assertValidId($id);
            $writer->writeAttribute('id', $id);
        }

        $this->writeText($writer, 'name', $this->stringProperty($properties, 'name'));
        $this->writeText($writer, 'address', $this->stringProperty($properties, 'address'));
        $description = $this->stringProperty($properties, 'description');
        if ($description === null) {
            $description = $this->stringProperty($properties, 'desc');
            if ($description !== null) {
                unset($properties->desc);
            }
        }
        $this->writeText($writer, 'description', $description);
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

        if ($hasTime && $this->isSafeTimes($times, count($positions))) {
            $this->writeGxTrack($writer, $positions, $times);
        } elseif (count($positions) === 1) {
            $this->writePoint($writer, $positions[0]);
        } else {
            $this->writeLineString($writer, $positions);
        }
    }

    private function writeTime(\XMLWriter $writer, \stdClass $properties): void
    {
        $time = $this->propertyValue($properties, 'time');
        if ($time !== null) {
            $this->assertKmlTime($time, 'time');
            $writer->startElement('TimeStamp');
            $this->writeText($writer, 'when', $time);
            $writer->endElement();

            return;
        }

        $begin = $this->propertyValue($properties, 'begin');
        $end = $this->propertyValue($properties, 'end');
        if ($begin !== null) {
            $this->assertKmlTime($begin, 'begin');
        }
        if ($end !== null) {
            $this->assertKmlTime($end, 'end');
        }
        if ($begin === null && $end === null) {
            return;
        }
        $writer->startElement('TimeSpan');
        $this->writeText($writer, 'begin', $begin);
        $this->writeText($writer, 'end', $end);
        $writer->endElement();
    }

    /**
     * Reads a time property without silently discarding a non-string value.
     */
    private function propertyValue(\stdClass $properties, string $name): ?string
    {
        if (!property_exists($properties, $name)) {
            return null;
        }
        $value = $properties->{$name};
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException(sprintf('A KML %s value must be a string.', $name));
        }

        return $value;
    }

    /**
     * KML's dateTimeType is the union of xsd:dateTime, date, gYearMonth and
     * gYear. Reject anything outside it so output stays schema-valid.
     */
    private function assertKmlTime(string $value, string $field): void
    {
        if ($value === '') {
            throw new InvalidArgumentException(sprintf('A KML %s value must not be empty.', $field));
        }
        if (!$this->isKmlTime($value)) {
            throw new InvalidArgumentException(sprintf('Invalid KML %s value "%s".', $field, $value));
        }
    }

    private function isKmlTime(string $value): bool
    {
        if (
            preg_match(
                '/^(-?\d{4,})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.\d+)?(Z|[+-]\d{2}:\d{2})?$/',
                $value,
                $matches
            ) === 1
        ) {
            return $this->validDate($matches[1], $matches[2], $matches[3])
                && (int) $matches[4] < 24
                && (int) $matches[5] < 60
                && (int) $matches[6] <= 60
                && $this->validTimezone($matches[7] ?? '');
        }
        if (preg_match('/^(-?\d{4,})-(\d{2})-(\d{2})(Z|[+-]\d{2}:\d{2})?$/', $value, $matches) === 1) {
            return $this->validDate($matches[1], $matches[2], $matches[3])
                && $this->validTimezone($matches[4] ?? '');
        }
        if (preg_match('/^(-?\d{4,})-(\d{2})(Z|[+-]\d{2}:\d{2})?$/', $value, $matches) === 1) {
            $month = (int) $matches[2];

            return $month >= 1 && $month <= 12 && $this->validTimezone($matches[3] ?? '');
        }
        if (preg_match('/^(-?\d{4,})(Z|[+-]\d{2}:\d{2})?$/', $value, $matches) === 1) {
            return trim(ltrim($matches[1], '-'), '0') !== ''
                && $this->validTimezone($matches[2] ?? '');
        }

        return false;
    }

    private function validDate(string $year, string $month, string $day): bool
    {
        $monthNumber = (int) $month;
        $dayNumber = (int) $day;
        if (trim(ltrim($year, '-'), '0') === '' || $monthNumber < 1 || $monthNumber > 12 || $dayNumber < 1) {
            return false;
        }
        $yearNumber = (int) $year;
        $leap = $yearNumber % 4 === 0 && ($yearNumber % 100 !== 0 || $yearNumber % 400 === 0);
        $days = [31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];

        return $dayNumber <= $days[$monthNumber - 1];
    }

    private function validTimezone(string $timezone): bool
    {
        return $timezone === '' || TimeString::isValidTimezone($timezone);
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
        if ($hasTime && $this->isSafeTimes($times, count($positions))) {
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
            $position = $geometry->getPosition();
            if ($position === null) {
                $writer->startElement('Point');
                $writer->endElement();

                return;
            }
            if (
                is_array($times)
                && !$this->isNestedTimes($times, 1)
                && $this->isSafeTimes($times, 1)
                && $this->hasTime($times)
            ) {
                $this->writeGxTrack($writer, [$position], $times);

                return;
            }
            $this->writePoint($writer, $position);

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
            $children = $geometry->getGeometries();
            $nested = $this->nestedChildTimes($times, count($children))
                ?? $this->flatTimes($times, array_map(
                    fn (Geometry $child): int => $this->geometryPositionCount($child),
                    $children
                ));
            $writer->startElement('MultiGeometry');
            foreach ($children as $index => $child) {
                $childTimes = $nested === null ? null : ($nested[$index] ?? null);
                $this->writeGeometry($writer, $child, $childTimes);
            }
            $writer->endElement();
        }
    }

    private function writeMultiLine(\XMLWriter $writer, MultiLineString $geometry, mixed $times): void
    {
        $lines = $geometry->getLineStrings();
        $nested = $this->nestedLineTimes($times, $lines)
            ?? $this->flatTimes($times, array_map(
                static fn (LineString $line): int => $line->count(),
                $lines
            ));
        if ($nested !== null) {
            $allSafe = true;
            foreach ($lines as $index => $line) {
                $lineTimes = $this->lineTimes($nested, $index, $line);
                if (!$this->isSafeTimes($lineTimes, $line->count())) {
                    $allSafe = false;
                    break;
                }
            }

            if ($allSafe) {
                $writer->startElement('gx:MultiTrack');
                foreach ($lines as $index => $line) {
                    $this->writeGxTrack($writer, $line->getPositions(), $this->lineTimes($nested, $index, $line));
                }
                $writer->endElement();

                return;
            }

            $writer->startElement('MultiGeometry');
            foreach ($lines as $index => $line) {
                $lineTimes = $this->lineTimes($nested, $index, $line);
                if ($this->hasTime($lineTimes) && $this->isSafeTimes($lineTimes, $line->count())) {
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
            && $this->isSafeTimes($times, count($positions))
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
            $this->writePolygonRing($writer, $ring, $index === 0);
            $writer->endElement();
        }
        $writer->endElement();
    }

    /**
     * KML 2.2 expects a counterclockwise exterior ring and clockwise holes.
     */
    private function writePolygonRing(\XMLWriter $writer, LinearRing $ring, bool $exterior): void
    {
        $positions = $ring->getPositions();
        if ($positions !== [] && $this->isCounterClockwise($ring) !== $exterior) {
            $positions = array_reverse($positions);
        }
        $writer->startElement('LinearRing');
        $writer->writeElement('coordinates', $this->coordinatesText($positions));
        $writer->endElement();
    }

    private function isCounterClockwise(LinearRing $ring): bool
    {
        $positions = $ring->getPositions();
        $count = count($positions);
        if ($count < 2) {
            return false;
        }

        // Unwrap longitudes so an antimeridian-crossing edge does not flip
        // the signed area.
        $xs = [$positions[0]->getLongitude()];
        for ($index = 1; $index < $count; $index++) {
            $delta = $positions[$index]->getLongitude() - $positions[$index - 1]->getLongitude();
            if ($delta > 180.0) {
                $delta -= 360.0;
            } elseif ($delta < -180.0) {
                $delta += 360.0;
            }
            $xs[] = $xs[$index - 1] + $delta;
        }

        $area = 0.0;
        for ($index = 0; $index + 1 < $count; $index++) {
            $area += $xs[$index] * $positions[$index + 1]->getLatitude()
                - $xs[$index + 1] * $positions[$index]->getLatitude();
        }

        return $area > 0.0;
    }

    /**
     * @param list<Position> $positions
     * @param array<int|string, mixed> $times
     */
    private function writeGxTrack(\XMLWriter $writer, array $positions, array $times): void
    {
        $writer->startElement('gx:Track');
        foreach ($times as $time) {
            if ($time === null) {
                continue;
            }
            if (!is_string($time)) {
                throw new InvalidArgumentException('KML coordTimes entries must be strings or null.');
            }
            $this->assertKmlTime($time, 'coordTimes');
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
            // KML coordinate tuples are longitude,latitude[,altitude]; any
            // further GeoJSON ordinates have no KML meaning.
            $tuples[] = implode(',', array_map(
                fn (float $value): string => $this->number($value),
                array_slice($position->toArray(), 0, 3)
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

    /**
     * gx:Track writes only one <when> per non-null time, so nulls are safe
     * only when every null follows all timestamps.
     *
     * @param array<int|string, mixed> $times
     */
    private function isSafeTimes(array $times, int $positions): bool
    {
        if (count($times) !== $positions) {
            return false;
        }
        $seenNull = false;
        foreach ($times as $time) {
            if ($time === null) {
                $seenNull = true;
            } elseif ($seenNull || !is_string($time)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param mixed $times
     * @return array<int|string, mixed>|null
     */
    private function nestedChildTimes(mixed $times, int $children): ?array
    {
        if (!is_array($times) || count($times) !== $children) {
            return null;
        }
        foreach ($times as $value) {
            if (!is_array($value) && $value !== null) {
                return null;
            }
        }

        return $times;
    }

    /**
     * Splits a flat coordTimes list into per-part lists. Returns null when the
     * input is not a flat list or its length does not match the parts.
     *
     * @param list<int> $counts
     * @return list<array<int, mixed>>|null
     */
    private function flatTimes(mixed $times, array $counts): ?array
    {
        if (!is_array($times) || count($times) !== array_sum($counts)) {
            return null;
        }
        $values = array_values($times);
        foreach ($values as $value) {
            if ($value !== null && !is_string($value)) {
                return null;
            }
        }
        $split = [];
        $offset = 0;
        foreach ($counts as $count) {
            $split[] = array_slice($values, $offset, $count);
            $offset += $count;
        }

        return $split;
    }

    private function geometryPositionCount(Geometry $geometry): int
    {
        if ($geometry instanceof Point) {
            return $geometry->getPosition() === null ? 0 : 1;
        }
        if ($geometry instanceof MultiPoint) {
            return count($geometry->getPositions());
        }
        if ($geometry instanceof LineString) {
            return $geometry->count();
        }
        if ($geometry instanceof MultiLineString) {
            $count = 0;
            foreach ($geometry->getLineStrings() as $line) {
                $count += $line->count();
            }

            return $count;
        }
        if ($geometry instanceof Polygon) {
            $count = 0;
            foreach ($geometry->getRings() as $ring) {
                $count += $ring->count();
            }

            return $count;
        }
        if ($geometry instanceof MultiPolygon) {
            $count = 0;
            foreach ($geometry->getPolygons() as $polygon) {
                foreach ($polygon->getRings() as $ring) {
                    $count += $ring->count();
                }
            }

            return $count;
        }
        if ($geometry instanceof GeometryCollection) {
            $count = 0;
            foreach ($geometry->getGeometries() as $child) {
                $count += $this->geometryPositionCount($child);
            }

            return $count;
        }

        return 0;
    }

    /**
     * @param list<LineString> $lines
     * @return array<int|string, mixed>|null
     */
    private function nestedLineTimes(mixed $times, array $lines): ?array
    {
        if (!is_array($times) || count($times) !== count($lines)) {
            return null;
        }
        $nested = false;
        foreach ($times as $value) {
            if (is_array($value)) {
                $nested = true;
            } elseif ($value !== null) {
                return null;
            }
        }

        return $nested ? $times : null;
    }

    /**
     * @param array<int|string, mixed> $nested
     * @return list<string|null>
     */
    private function lineTimes(array $nested, int $index, LineString $line): array
    {
        $value = $nested[$index] ?? null;

        return is_array($value) ? array_values($value) : array_fill(0, $line->count(), null);
    }

    /**
     * Track names stay unique so GPX tracks with the same name do not merge
     * when the KML is converted back.
     *
     * @return array<int, string>
     */
    private function trackNames(Document $document): array
    {
        $names = [];
        $used = [];
        $index = 0;
        foreach ($document->getFeatures() as $feature) {
            if (!$feature instanceof Track) {
                continue;
            }
            $name = $feature->getName();
            $candidate = $name !== null && $name !== '' ? $name : 'track-' . $index;
            if (isset($used[$candidate])) {
                $suffix = $index;
                $candidate = 'track-' . $suffix;
                while (isset($used[$candidate])) {
                    $suffix++;
                    $candidate = 'track-' . $suffix;
                }
            }
            $used[$candidate] = true;
            $names[spl_object_id($feature)] = $candidate;
            $index++;
        }

        return $names;
    }

    private function assertValidId(string $id): void
    {
        $this->assertValidString($id, 'Placemark id');
        if (preg_match('/^[A-Za-z_][A-Za-z0-9._-]*$/D', $id) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'KML Placemark id "%s" is not a valid XML ID.',
                $id
            ));
        }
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
        $formatted = sprintf('%.' . $decimals . 'F', $value);
        if (str_contains($formatted, '.')) {
            $formatted = rtrim(rtrim($formatted, '0'), '.');
        }

        return $formatted === '-0' || $formatted === '' ? '0' : $formatted;
    }
}
