<?php

namespace GeoData\GeoJSON;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Exception\RuntimeException;
use GeoData\Model\Document;
use GeoData\Model\Feature;
use GeoData\Model\Geometry\BoundingBox;
use GeoData\Model\Geometry\EmptyPoint;
use GeoData\Model\Geometry\Geometry;
use GeoData\Model\Geometry\GeometryCollection;
use GeoData\Model\Geometry\LinearRing;
use GeoData\Model\Geometry\LineString;
use GeoData\Model\Geometry\MultiLineString;
use GeoData\Model\Geometry\MultiPoint;
use GeoData\Model\Geometry\MultiPolygon;
use GeoData\Model\Geometry\Point;
use GeoData\Model\Geometry\Polygon;
use GeoData\Model\Geometry\Position;
use GeoData\WriterInterface;

/**
 * RFC 7946 GeoJSON writer.
 *
 * FeatureCollections are streamed one feature at a time when writing to a file,
 * so a large collection does not need one big JSON string.
 */
final class GeoJSONWriter implements WriterInterface
{
    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE
        | JSON_PRESERVE_ZERO_FRACTION
        | JSON_THROW_ON_ERROR;

    public function writeFile(Document $document, string $path): void
    {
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
            foreach ($document->getFeatures() as $feature) {
                $encoded = $this->encode($this->featureToObject($feature), 'Feature');
                $this->write($handle, $first ? "\n" . $encoded : ",\n" . $encoded, $path);
                $first = false;
            }
            $this->write($handle, $first ? ']' : "\n]", $path);

            foreach ($document->getForeignMembers() as $name => $value) {
                if (in_array((string) $name, ['type', 'bbox', 'features'], true)) {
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
        $rootType = $this->rootType($document);

        if ($rootType === 'Feature') {
            $features = $document->getFeatures();
            if (count($features) !== 1) {
                throw new InvalidArgumentException('A GeoJSON Feature root requires exactly one feature.');
            }
            $object = $this->featureToObject($features[0]);
        } elseif ($rootType === 'FeatureCollection') {
            $object = new \stdClass();
            $object->type = 'FeatureCollection';
            $bbox = $document->getBoundingBox();
            if ($bbox !== null) {
                $this->assertFeatureCollectionBbox($bbox, $document);
            }
            $this->applyBbox($object, $bbox);
            $features = [];
            foreach ($document->getFeatures() as $feature) {
                $features[] = $this->featureToObject($feature);
            }
            $object->features = $features;
            $this->applyForeignMembers($object, $document->getForeignMembers(), ['type', 'bbox', 'features']);
        } else {
            $geometry = $document->getGeometry();
            if ($geometry === null) {
                $geometry = new GeometryCollection([]);
            }
            $object = $this->geometryToObject($geometry);
            $this->applyBbox($object, $document->getBoundingBox() ?? $geometry->getBoundingBox());
            $reserved = ['type', 'bbox', $geometry instanceof GeometryCollection ? 'geometries' : 'coordinates'];
            $this->applyForeignMembers($object, $document->getForeignMembers(), $reserved);
        }

        return $this->encode($object, 'GeoJSON document') . "\n";
    }

    private function rootType(Document $document): string
    {
        $rootType = $document->getRootType();
        if ($rootType === 'Feature' || $rootType === 'FeatureCollection') {
            return $rootType;
        }
        return $document->getGeometry() !== null ? 'Geometry' : 'FeatureCollection';
    }

    private function featureToObject(Feature $feature): \stdClass
    {
        $object = new \stdClass();
        $object->type = 'Feature';
        if ($feature->hasId()) {
            $id = $feature->getId();
            if (!is_string($id) && !is_int($id) && !is_float($id)) {
                throw new InvalidArgumentException('A GeoJSON feature id must be a string or number.');
            }
            if (is_float($id) && !is_finite($id)) {
                throw new InvalidArgumentException('A GeoJSON feature id must be finite.');
            }
            $object->id = $id;
        }
        $object->geometry = $feature->getGeometry() !== null
            ? $this->geometryToObject($feature->getGeometry())
            : null;
        $properties = $feature->getProperties();
        if ($properties !== null && !$properties instanceof \stdClass && !is_array($properties)) {
            throw new InvalidArgumentException('Feature properties must be an object, array or null.');
        }
        $object->properties = $this->propertiesToObject($properties);
        $bbox = $feature->getBoundingBox();
        if ($bbox !== null && $feature->getGeometry() !== null) {
            $this->assertBboxDimensions($bbox, $feature->getGeometry());
        }
        $this->applyBbox($object, $bbox);
        $this->applyForeignMembers(
            $object,
            $feature->getForeignMembers(),
            ['type', 'id', 'geometry', 'properties', 'bbox']
        );

        return $object;
    }

    private function propertiesToObject(mixed $properties): mixed
    {
        if ($properties === null) {
            return null;
        }
        if (is_array($properties)) {
            return (object) $properties;
        }
        return $properties;
    }

    private function geometryToObject(Geometry $geometry): \stdClass
    {
        $object = new \stdClass();
        $object->type = $geometry->getType();

        if ($geometry instanceof EmptyPoint) {
            $object->coordinates = [];
        } elseif ($geometry instanceof Point) {
            $object->coordinates = $geometry->getPosition()->toArray();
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
        $this->applyForeignMembers(
            $object,
            $geometry->getForeignMembers(),
            ['type', 'bbox', $geometry instanceof GeometryCollection ? 'geometries' : 'coordinates']
        );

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
        if ($geometry instanceof EmptyPoint) {
            return 0;
        }
        if ($geometry instanceof Point) {
            return count($geometry->getPosition()->toArray());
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
