<?php

namespace Geo\GeoJSON;

use Geo\Exception\InvalidArgumentException;
use Geo\Exception\RuntimeException;
use Geo\Model\Document;
use Geo\Model\Feature;
use Geo\Model\FeatureInterface;
use Geo\Model\Geometry\BoundingBox;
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
use Geo\Model\GPS\Waypoint;
use Geo\WriterInterface;

/**
 * RFC 7946 GeoJSON writer.
 *
 * FeatureCollections are streamed one feature at a time when writing to a
 * file, so a large collection does not need one big JSON string. A GPX track
 * is emitted as one feature per segment, which keeps large tracks convertible
 * in bounded memory.
 */
final class GeoJSONWriter implements WriterInterface
{
    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE
        | JSON_PRESERVE_ZERO_FRACTION
        | JSON_THROW_ON_ERROR;

    /** @var list<string> */
    private const RESERVED_FEATURE_COLLECTION = [
        'type', 'bbox', 'features', 'coordinates', 'geometries', 'geometry', 'properties',
    ];
    /** @var list<string> */
    private const RESERVED_FEATURE = [
        'type', 'bbox', 'geometry', 'properties', 'id', 'features', 'coordinates', 'geometries',
    ];
    /** @var list<string> */
    private const RESERVED_GEOMETRY = [
        'type', 'bbox', 'coordinates', 'geometries', 'features', 'geometry', 'properties',
    ];

    /** @var resource|null */
    private $incrementalHandle = null;
    private ?string $incrementalPath = null;
    private ?string $incrementalTarget = null;
    private bool $incrementalMemory = false;
    private string $incrementalBuffer = '';
    private bool $incrementalFirst = true;
    private bool $incrementalOpen = false;
    private int $incrementalTrackIndex = 0;
    /** @var array<string, true> */
    private array $incrementalTrackNames = [];
    private ?BoundingBox $incrementalBbox = null;
    private int $incrementalDimensions = 0;

    public function writeFile(Document $document, string $path): void
    {
        $this->assertIncrementalClosed();
        // Write a sibling first and rename on success, so a validation or I/O
        // failure never truncates an existing destination.
        $temporary = $path . '.tmp.' . uniqid('', true);
        try {
            $this->writeFileTo($document, $temporary);
            if (!@rename($temporary, $path)) {
                throw new RuntimeException(sprintf('Unable to replace GeoJSON file "%s".', $path));
            }
        } catch (\Throwable $exception) {
            if (@is_file($temporary)) {
                @unlink($temporary);
            }
            throw $exception;
        }
    }

    private function writeFileTo(Document $document, string $path): void
    {
        if ($this->rootType($document) !== 'FeatureCollection') {
            $this->writeHandle($path, $this->writeString($document));

            return;
        }

        $handle = @fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException(sprintf('Unable to write GeoJSON file "%s".', $path));
        }

        $completed = false;
        try {
            $head = ['"type":"FeatureCollection"'];
            $bbox = $document->getBoundingBox();
            if ($bbox !== null) {
                $this->assertFeatureCollectionBbox($bbox, $document);
                $head[] = '"bbox":' . $this->encode($bbox->toArray(), 'FeatureCollection bbox');
            }
            $this->write($handle, '{' . implode(',', $head) . ',"features":[', $path);

            $first = true;
            foreach ($this->featureObjects($document) as $object) {
                $encoded = $this->encode($object, 'Feature');
                $this->write($handle, $first ? "\n" . $encoded : ",\n" . $encoded, $path);
                $first = false;
            }
            $this->write($handle, $first ? ']' : "\n]", $path);

            foreach ($document->getForeignMembers() as $name => $value) {
                if (in_array((string) $name, self::RESERVED_FEATURE_COLLECTION, true)) {
                    continue;
                }
                $this->write(
                    $handle,
                    ',' . $this->encode((string) $name, 'foreign member name')
                    . ':' . $this->encode($value, 'foreign member "' . $name . '"'),
                    $path
                );
            }
            $this->write($handle, "}\n", $path);
            $completed = true;
        } finally {
            $closed = @fclose($handle);
            if ($completed && !$closed) {
                throw new RuntimeException(sprintf('Unable to close GeoJSON file "%s".', $path));
            }
        }
    }

    public function writeString(Document $document): string
    {
        $this->assertIncrementalClosed();
        $rootType = $this->rootType($document);

        if ($rootType === 'Feature') {
            $objects = iterator_to_array($this->featureObjects($document), false);
            if (count($objects) !== 1) {
                throw new InvalidArgumentException('A GeoJSON Feature root requires exactly one feature.');
            }
            $object = $objects[0];
        } elseif ($rootType === 'FeatureCollection') {
            $object = new \stdClass();
            $object->type = 'FeatureCollection';
            $bbox = $document->getBoundingBox();
            if ($bbox !== null) {
                $this->assertFeatureCollectionBbox($bbox, $document);
            }
            $this->applyBbox($object, $bbox);
            $object->features = iterator_to_array($this->featureObjects($document), false);
            $this->applyForeignMembers($object, $document->getForeignMembers(), self::RESERVED_FEATURE_COLLECTION);
        } else {
            $geometry = $document->getGeometry();
            if ($geometry === null) {
                $geometry = new GeometryCollection([]);
            }
            $object = $this->geometryToObject($geometry);
            $bbox = $document->getBoundingBox();
            if ($bbox !== null) {
                $this->assertBboxDimensions($bbox, $geometry);
            } else {
                $bbox = $geometry->getBoundingBox();
            }
            $this->applyBbox($object, $bbox);
            $this->applyForeignMembers($object, $document->getForeignMembers(), self::RESERVED_GEOMETRY);
        }

        return $this->encode($object, 'GeoJSON document') . "\n";
    }

    /**
     * Opens an incremental FeatureCollection written to a file.
     */
    public function start(string $path, ?BoundingBox $bbox = null): void
    {
        $this->assertIncrementalClosed();
        // Write a sibling first and rename in end(), so a failure never
        // truncates or replaces an existing destination.
        $temporary = $path . '.tmp.' . uniqid('', true);
        $handle = @fopen($temporary, 'wb');
        if ($handle === false) {
            throw new RuntimeException(sprintf('Unable to write GeoJSON file "%s".', $path));
        }
        $this->incrementalHandle = $handle;
        $this->incrementalPath = $temporary;
        $this->incrementalTarget = $path;
        $this->incrementalMemory = false;
        $this->incrementalBuffer = '';
        try {
            $this->startIncremental($bbox);
        } catch (\Throwable $exception) {
            $this->abortIncremental();
            throw $exception;
        }
    }

    /**
     * Opens an incremental FeatureCollection kept in memory; end() returns it.
     */
    public function startString(?BoundingBox $bbox = null): void
    {
        $this->assertIncrementalClosed();
        $this->incrementalHandle = null;
        $this->incrementalPath = null;
        $this->incrementalTarget = null;
        $this->incrementalMemory = true;
        $this->incrementalBuffer = '';
        try {
            $this->startIncremental($bbox);
        } catch (\Throwable $exception) {
            $this->abortIncremental();
            throw $exception;
        }
    }

    public function __destruct()
    {
        if ($this->incrementalTarget !== null) {
            $this->abortIncremental();
        }
    }

    /**
     * Writes one feature to an incremental document. A GPX track expands to
     * one feature per non-empty segment.
     */
    public function writeFeature(FeatureInterface $feature): void
    {
        if (!$this->incrementalOpen) {
            throw new RuntimeException('The GeoJSON writer has no open document; call start() first.');
        }

        try {
            if ($feature instanceof Track) {
                $name = $this->allocateTrackName(
                    $feature->getName(),
                    $this->incrementalTrackNames,
                    $this->incrementalTrackIndex
                );
                foreach ($this->trackSegmentObjects($feature, $name) as $object) {
                    $this->appendIncremental($object);
                }

                return;
            }

            $this->appendIncremental($this->featureToObject($feature));
        } catch (\Throwable $exception) {
            $this->abortIncremental();
            throw $exception;
        }
    }

    /**
     * Closes an incremental document. Returns the GeoJSON for startString(),
     * or null for start().
     */
    public function end(): ?string
    {
        if (!$this->incrementalOpen) {
            throw new RuntimeException('The GeoJSON writer has no open document; call start() first.');
        }

        try {
            $this->assertIncrementalBbox();
            $this->incrementalOpen = false;
            $this->appendRaw("]}\n");
        } catch (\Throwable $exception) {
            $this->abortIncremental();
            throw $exception;
        }

        if ($this->incrementalMemory) {
            $output = $this->incrementalBuffer;
            $this->resetIncrementalState();

            return $output;
        }

        $handle = $this->incrementalHandle;
        $temporary = $this->incrementalPath;
        $target = $this->incrementalTarget;
        $this->incrementalHandle = null;
        $this->incrementalPath = null;
        $this->incrementalTarget = null;
        try {
            if ($handle === null || $temporary === null || $target === null) {
                throw new RuntimeException('The GeoJSON writer has no open output.');
            }
            $closed = @fclose($handle);
            $handle = null;
            if (!$closed) {
                throw new RuntimeException(sprintf('Unable to close GeoJSON file "%s".', $target));
            }
            if (!@rename($temporary, $target)) {
                throw new RuntimeException(sprintf('Unable to replace GeoJSON file "%s".', $target));
            }
        } catch (\Throwable $exception) {
            if ($handle !== null) {
                @fclose($handle);
            }
            if ($temporary !== null && @is_file($temporary)) {
                @unlink($temporary);
            }
            $this->resetIncrementalState();
            throw $exception;
        }

        $this->resetIncrementalState();

        return null;
    }

    private function rootType(Document $document): string
    {
        $rootType = $document->getRootType();
        if ($rootType === 'Feature' || $rootType === 'FeatureCollection') {
            return $rootType;
        }

        return $document->getGeometry() !== null ? 'Geometry' : 'FeatureCollection';
    }

    /**
     * One GeoJSON feature per input feature; a GPX track expands to one
     * feature per non-empty segment.
     *
     * @return \Generator<int, \stdClass>
     */
    private function featureObjects(Document $document): \Generator
    {
        $trackNames = $this->trackNames($document);
        $trackIndex = 0;
        foreach ($document->getFeatures() as $feature) {
            if ($feature instanceof Track) {
                $name = $trackNames[spl_object_id($feature)] ?? 'track-' . $trackIndex;
                yield from $this->trackSegmentObjects($feature, $name);
                $trackIndex++;
                continue;
            }

            yield $this->featureToObject($feature);
        }
    }

    /**
     * @return \Generator<int, \stdClass>
     */
    private function trackSegmentObjects(Track $track, string $name): \Generator
    {
        $segmentIndex = 0;
        foreach ($track->getSegments() as $segment) {
            $points = $segment->getPoints();
            if ($points === []) {
                $segmentIndex++;
                continue;
            }
            yield $this->trackSegmentObject($track, $points, $name, $segmentIndex);
            $segmentIndex++;
        }
    }

    /**
     * @param list<\Geo\Model\GPS\TrackPoint> $points
     */
    private function trackSegmentObject(Track $track, array $points, string $name, int $segmentIndex): \stdClass
    {
        $positions = [];
        $times = [];
        $hasTime = false;
        foreach ($points as $point) {
            $positions[] = $point->getPosition();
            $time = $point->getTimeString()
                ?? $point->getTime()?->format(\DateTimeInterface::RFC3339_EXTENDED);
            $times[] = $time;
            $hasTime = $hasTime || $time !== null;
        }

        $geometry = count($positions) === 1
            ? new Point($positions[0])
            : new LineString($positions);

        $properties = $track->getProperties();
        $properties = $properties === null ? new \stdClass() : clone $properties;
        $properties->gpxType = 'track';
        $properties->gpxTrack = $name;
        $properties->gpxSegment = $segmentIndex;
        if ($hasTime) {
            $properties->coordTimes = $times;
        }

        return $this->objectFromParts($geometry, $properties, null, null, []);
    }

    private function featureToObject(FeatureInterface $feature): \stdClass
    {
        $properties = $feature->getProperties();
        if ($feature instanceof Waypoint) {
            $properties = $properties === null ? new \stdClass() : clone $properties;
            $properties->gpxType = 'waypoint';
            $times = $this->coordTimes([$feature]);
            if ($times !== null) {
                $properties->coordTimes = $times;
            }
        } elseif ($feature instanceof Route) {
            $properties = $properties === null ? new \stdClass() : clone $properties;
            $properties->gpxType = 'route';
            $times = $this->coordTimes($feature->getPoints());
            if ($times !== null) {
                $properties->coordTimes = $times;
            }
        }

        $foreign = $feature instanceof Feature ? $feature->getForeignMembers() : [];

        return $this->objectFromParts(
            $feature->getGeometry(),
            $properties,
            $feature->hasId() ? $feature->getId() : null,
            $feature->getBoundingBox(),
            $foreign
        );
    }

    /**
     * @param array<int, \Geo\Model\GPS\Point> $points
     * @return list<string|null>|null
     */
    private function coordTimes(array $points): ?array
    {
        $times = [];
        $hasTime = false;
        foreach ($points as $point) {
            $time = $point->getTimeString()
                ?? $point->getTime()?->format(\DateTimeInterface::RFC3339_EXTENDED);
            $times[] = $time;
            $hasTime = $hasTime || $time !== null;
        }

        return $hasTime ? $times : null;
    }

    /**
     * @param array<string, mixed> $foreign
     */
    private function objectFromParts(
        ?Geometry $geometry,
        ?\stdClass $properties,
        mixed $id,
        ?BoundingBox $bbox,
        array $foreign
    ): \stdClass {
        $object = new \stdClass();
        $object->type = 'Feature';
        if ($id !== null) {
            if (!is_string($id) && !is_int($id) && !is_float($id)) {
                throw new InvalidArgumentException('A GeoJSON feature id must be a string or number.');
            }
            if (is_float($id) && !is_finite($id)) {
                throw new InvalidArgumentException('A GeoJSON feature id must be finite.');
            }
            $object->id = $id;
        }
        $object->geometry = $geometry !== null ? $this->geometryToObject($geometry) : null;
        $object->properties = $properties;
        if ($bbox !== null && $geometry !== null) {
            $this->assertBboxDimensions($bbox, $geometry);
        }
        $this->applyBbox($object, $bbox);
        $this->applyForeignMembers($object, $foreign, self::RESERVED_FEATURE);

        return $object;
    }

    /**
     * @return array<int, string>
     */
    private function trackNames(Document $document): array
    {
        $names = [];
        $used = [];
        $index = 0;
        foreach ($document->getFeatures() as $feature) {
            if ($feature instanceof Track) {
                $names[spl_object_id($feature)] = $this->allocateTrackName(
                    $feature->getName(),
                    $used,
                    $index
                );
            }
        }

        return $names;
    }

    /**
     * Keeps the first non-empty track name, then fills duplicates and generated
     * key collisions with the next free track-<index>. The same rule is used by
     * the whole-document and incremental writers so their output always agrees.
     *
     * @param array<string, true> $used
     */
    private function allocateTrackName(?string $name, array &$used, int &$index): string
    {
        if ($name !== null && $name !== '' && !isset($used[$name])) {
            $used[$name] = true;

            return $name;
        }

        while (true) {
            $candidate = 'track-' . $index;
            $index++;
            if (!isset($used[$candidate])) {
                $used[$candidate] = true;

                return $candidate;
            }
        }
    }

    private function startIncremental(?BoundingBox $bbox): void
    {
        $this->incrementalOpen = true;
        $this->incrementalFirst = true;
        $this->incrementalTrackIndex = 0;
        $this->incrementalTrackNames = [];
        $this->incrementalBbox = $bbox;
        $this->incrementalDimensions = 0;

        $head = '{"type":"FeatureCollection"';
        if ($bbox !== null) {
            $head .= ',"bbox":' . $this->encode($bbox->toArray(), 'FeatureCollection bbox');
        }
        $this->appendRaw($head . ',"features":[');
    }

    private function appendIncremental(\stdClass $object): void
    {
        $this->incrementalDimensions = max(
            $this->incrementalDimensions,
            $this->objectGeometryDimensions($object)
        );
        $encoded = $this->encode($object, 'Feature');
        $this->appendRaw(($this->incrementalFirst ? '' : ',') . $encoded);
        $this->incrementalFirst = false;
    }

    private function assertIncrementalBbox(): void
    {
        if (
            $this->incrementalBbox !== null
            && $this->incrementalDimensions > 0
            && $this->incrementalBbox->getDimensions() !== $this->incrementalDimensions
        ) {
            throw new InvalidArgumentException(sprintf(
                'A GeoJSON bbox has %d dimensions but its features have %d.',
                $this->incrementalBbox->getDimensions(),
                $this->incrementalDimensions
            ));
        }
    }

    private function objectGeometryDimensions(\stdClass $object): int
    {
        $geometry = $object->geometry ?? null;
        if (!$geometry instanceof \stdClass) {
            return 0;
        }

        return $this->geoJSONGeometryDimensions($geometry);
    }

    private function geoJSONGeometryDimensions(\stdClass $geometry): int
    {
        if (($geometry->type ?? null) === 'GeometryCollection') {
            $dimensions = 0;
            foreach ($geometry->geometries ?? [] as $child) {
                if ($child instanceof \stdClass) {
                    $dimensions = max($dimensions, $this->geoJSONGeometryDimensions($child));
                }
            }

            return $dimensions;
        }

        $coordinates = $geometry->coordinates ?? null;
        if (!is_array($coordinates)) {
            return 0;
        }

        return $this->coordinateDimensions($coordinates);
    }

    /**
     * @param array<int, mixed> $coordinates
     */
    private function coordinateDimensions(array $coordinates): int
    {
        if ($coordinates === []) {
            return 0;
        }
        if (is_int($coordinates[0]) || is_float($coordinates[0])) {
            return count($coordinates);
        }

        $dimensions = 0;
        foreach ($coordinates as $child) {
            if (is_array($child)) {
                $dimensions = max($dimensions, $this->coordinateDimensions($child));
            }
        }

        return $dimensions;
    }

    private function abortIncremental(): void
    {
        $handle = $this->incrementalHandle;
        if ($handle !== null) {
            @fclose($handle);
        }
        $temporary = $this->incrementalTarget !== null ? $this->incrementalPath : null;
        if ($temporary !== null && @is_file($temporary)) {
            @unlink($temporary);
        }
        $this->resetIncrementalState();
    }

    private function resetIncrementalState(): void
    {
        $this->incrementalHandle = null;
        $this->incrementalPath = null;
        $this->incrementalTarget = null;
        $this->incrementalMemory = false;
        $this->incrementalBuffer = '';
        $this->incrementalOpen = false;
        $this->incrementalFirst = true;
        $this->incrementalTrackIndex = 0;
        $this->incrementalTrackNames = [];
        $this->incrementalBbox = null;
        $this->incrementalDimensions = 0;
    }

    private function appendRaw(string $contents): void
    {
        if ($this->incrementalMemory) {
            $this->incrementalBuffer .= $contents;

            return;
        }
        $handle = $this->incrementalHandle;
        $path = $this->incrementalPath;
        if ($handle === null || $path === null) {
            throw new RuntimeException('The GeoJSON writer has no open output.');
        }
        $this->write($handle, $contents, $path);
    }

    private function assertIncrementalClosed(): void
    {
        if ($this->incrementalOpen || $this->incrementalHandle !== null) {
            throw new RuntimeException('The GeoJSON writer already has an open document.');
        }
    }

    private function geometryToObject(Geometry $geometry): \stdClass
    {
        $object = new \stdClass();
        $object->type = $geometry->getType();

        if ($geometry instanceof Point) {
            $object->coordinates = $geometry->getPosition() === null
                ? []
                : $geometry->getPosition()->toArray();
        } elseif ($geometry instanceof MultiPoint) {
            $object->coordinates = $this->positionsToArrays($geometry->getPositions());
        } elseif ($geometry instanceof LinearRing) {
            $this->assertRing($geometry, true);
            $object->type = 'LineString';
            $object->coordinates = $this->positionsToArrays($geometry->getPositions());
        } elseif ($geometry instanceof LineString) {
            $this->assertLineString($geometry, true);
            $object->coordinates = $this->positionsToArrays($geometry->getPositions());
        } elseif ($geometry instanceof MultiLineString) {
            $object->coordinates = [];
            foreach ($geometry->getLineStrings() as $line) {
                $this->assertLineString($line, false);
                $object->coordinates[] = $this->positionsToArrays($line->getPositions());
            }
        } elseif ($geometry instanceof Polygon) {
            $object->coordinates = $this->ringsToArrays($geometry->getRings(), true);
        } elseif ($geometry instanceof MultiPolygon) {
            $object->coordinates = [];
            foreach ($geometry->getPolygons() as $polygon) {
                $object->coordinates[] = $this->ringsToArrays($polygon->getRings(), false);
            }
        } elseif ($geometry instanceof GeometryCollection) {
            $object->geometries = [];
            foreach ($geometry->getGeometries() as $child) {
                $object->geometries[] = $this->geometryToObject($child);
            }
        } else {
            throw new InvalidArgumentException(sprintf('Unsupported geometry "%s".', get_class($geometry)));
        }

        $bbox = $geometry->getBoundingBox();
        if ($bbox !== null) {
            $this->assertBboxDimensions($bbox, $geometry);
        }
        $this->applyBbox($object, $bbox);
        $this->applyForeignMembers($object, $geometry->getForeignMembers(), self::RESERVED_GEOMETRY);

        return $object;
    }

    /**
     * @param list<Position> $positions
     * @return list<array<int, float>>
     */
    private function positionsToArrays(array $positions): array
    {
        $arrays = [];
        foreach ($positions as $position) {
            $arrays[] = $position->toArray();
        }

        return $arrays;
    }

    /**
     * @param list<LinearRing> $rings
     * @param bool $allowEmpty true only for a Polygon whose whole coordinate
     *     array is empty; an empty ring or an empty ring list inside a
     *     MultiPolygon polygon is invalid
     * @return list<array<int, array<int, float>>>
     */
    private function ringsToArrays(array $rings, bool $allowEmpty): array
    {
        if ($rings === []) {
            if ($allowEmpty) {
                return [];
            }
            throw new InvalidArgumentException('A GeoJSON Polygon needs at least one ring.');
        }

        $arrays = [];
        foreach ($rings as $index => $ring) {
            $this->assertRing($ring, false);
            $positions = $ring->getPositions();
            if ($positions !== [] && $this->isCounterClockwise($ring) !== ($index === 0)) {
                $positions = array_reverse($positions);
            }
            $arrays[] = $this->positionsToArrays($positions);
        }

        return $arrays;
    }

    private function assertLineString(LineString $line, bool $allowEmpty): void
    {
        if ($line->count() === 0) {
            if ($allowEmpty) {
                return;
            }
            throw new InvalidArgumentException('A GeoJSON LineString must not be empty.');
        }
        if ($line->count() < 2) {
            throw new InvalidArgumentException('A GeoJSON LineString needs at least two positions.');
        }
    }

    private function assertRing(LinearRing $ring, bool $allowEmpty): void
    {
        if ($ring->count() === 0) {
            if ($allowEmpty) {
                return;
            }
            throw new InvalidArgumentException('A GeoJSON linear ring must not be empty.');
        }
        if ($ring->count() < 4) {
            throw new InvalidArgumentException('A GeoJSON linear ring needs at least four positions.');
        }
        if (!$ring->isClosed()) {
            throw new InvalidArgumentException('A GeoJSON linear ring must be closed.');
        }
    }

    private function assertFeatureCollectionBbox(BoundingBox $bbox, Document $document): void
    {
        $dimensions = 0;
        foreach ($document->getFeatures() as $feature) {
            if ($feature->getGeometry() !== null) {
                $dimensions = max($dimensions, $this->geometryDimensions($feature->getGeometry()));
            }
        }
        if ($dimensions > 0 && $bbox->getDimensions() !== $dimensions) {
            throw new InvalidArgumentException(sprintf(
                'A GeoJSON bbox has %d dimensions but its features have %d.',
                $bbox->getDimensions(),
                $dimensions
            ));
        }
    }

    private function assertBboxDimensions(BoundingBox $bbox, Geometry $geometry): void
    {
        $dimensions = $this->geometryDimensions($geometry);
        if ($dimensions > 0 && $bbox->getDimensions() !== $dimensions) {
            throw new InvalidArgumentException(sprintf(
                'A GeoJSON bbox has %d dimensions but its geometry has %d.',
                $bbox->getDimensions(),
                $dimensions
            ));
        }
    }

    private function geometryDimensions(Geometry $geometry): int
    {
        if ($geometry instanceof Point) {
            return $geometry->getPosition() === null ? 0 : count($geometry->getPosition()->toArray());
        }
        if ($geometry instanceof MultiPoint || $geometry instanceof LineString) {
            return $this->positionsDimensions($geometry->getPositions());
        }
        if ($geometry instanceof MultiLineString) {
            $dimensions = 0;
            foreach ($geometry->getLineStrings() as $line) {
                $dimensions = max($dimensions, $this->positionsDimensions($line->getPositions()));
            }

            return $dimensions;
        }
        if ($geometry instanceof Polygon) {
            $dimensions = 0;
            foreach ($geometry->getRings() as $ring) {
                $dimensions = max($dimensions, $this->positionsDimensions($ring->getPositions()));
            }

            return $dimensions;
        }
        if ($geometry instanceof MultiPolygon) {
            $dimensions = 0;
            foreach ($geometry->getPolygons() as $polygon) {
                $dimensions = max($dimensions, $this->geometryDimensions($polygon));
            }

            return $dimensions;
        }
        if ($geometry instanceof GeometryCollection) {
            $dimensions = 0;
            foreach ($geometry->getGeometries() as $child) {
                $dimensions = max($dimensions, $this->geometryDimensions($child));
            }

            return $dimensions;
        }

        return 0;
    }

    /**
     * @param list<Position> $positions
     */
    private function positionsDimensions(array $positions): int
    {
        $dimensions = 0;
        foreach ($positions as $position) {
            $dimensions = max($dimensions, count($position->toArray()));
        }

        return $dimensions;
    }

    private function isCounterClockwise(LinearRing $ring): bool
    {
        $positions = $ring->getPositions();
        $count = count($positions);
        if ($count < 2) {
            return false;
        }

        // Unwrap the whole ring into one continuous longitude sequence so
        // antimeridian-crossing edges do not flip the computed signed area.
        $xs = [];
        $xs[] = $positions[0]->getLongitude();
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
            $x1 = $xs[$index];
            $y1 = $positions[$index]->getLatitude();
            $x2 = $xs[$index + 1];
            $y2 = $positions[$index + 1]->getLatitude();

            $area += $x1 * $y2 - $x2 * $y1;
        }

        return $area > 0.0;
    }

    /**
     * Writes a complete string to a new file, checking every partial write and
     * the final close.
     */
    private function writeHandle(string $path, string $contents): void
    {
        $handle = @fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException(sprintf('Unable to write GeoJSON file "%s".', $path));
        }

        $completed = false;
        try {
            $this->write($handle, $contents, $path);
            $completed = true;
        } finally {
            if ($completed && !@fclose($handle)) {
                throw new RuntimeException(sprintf('Unable to close GeoJSON file "%s".', $path));
            }
            if (!$completed) {
                @fclose($handle);
            }
        }
    }

    /**
     * @param resource $handle
     */
    private function write($handle, string $contents, string $path): void
    {
        $length = strlen($contents);
        $offset = 0;
        while ($offset < $length) {
            $written = @fwrite($handle, substr($contents, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException(sprintf('Unable to write GeoJSON file "%s".', $path));
            }
            $offset += $written;
        }
    }

    /**
     * Encodes with the writer flags, turning the native JSON exception into
     * the library's input-data exception.
     */
    private function encode(mixed $value, string $context): string
    {
        try {
            return json_encode($value, self::JSON_FLAGS);
        } catch (\JsonException $exception) {
            throw new InvalidArgumentException(
                sprintf('Unable to encode GeoJSON %s: %s', $context, $exception->getMessage()),
                0,
                $exception
            );
        }
    }

    private function applyBbox(\stdClass $object, ?BoundingBox $bbox): void
    {
        if ($bbox !== null) {
            $object->bbox = $bbox->toArray();
        }
    }

    /**
     * @param array<string, mixed> $members
     * @param list<string> $reserved
     */
    private function applyForeignMembers(\stdClass $object, array $members, array $reserved): void
    {
        foreach ($members as $name => $value) {
            if (in_array((string) $name, $reserved, true)) {
                continue;
            }
            $object->{$name} = $value;
        }
    }
}
