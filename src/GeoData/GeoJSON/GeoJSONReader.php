<?php

namespace GeoData\GeoJSON;

use GeoData\Exception\ParseException;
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
use GeoData\ReaderInterface;

/**
 * RFC 7946 GeoJSON reader.
 *
 * The whole JSON document is decoded; use the GPX streaming API for
 * constant-memory processing of large files.
 */
final class GeoJSONReader implements ReaderInterface
{
    private const GEOMETRY_TYPES = [
        'Point',
        'MultiPoint',
        'LineString',
        'MultiLineString',
        'Polygon',
        'MultiPolygon',
        'GeometryCollection',
    ];

    public function readFile(string $path): Document
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new ParseException(sprintf('Unable to read GeoJSON file "%s".', $path));
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new ParseException(sprintf('Unable to read GeoJSON file "%s".', $path));
        }
        return $this->readString($contents);
    }

    public function readString(string $contents): Document
    {
        try {
            $decoded = json_decode($contents, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new ParseException('Invalid GeoJSON: ' . $exception->getMessage(), 0, $exception);
        }

        if (!$decoded instanceof \stdClass) {
            throw new ParseException('GeoJSON root must be a JSON object.');
        }

        return $this->parseRoot($decoded);
    }

    private function parseRoot(\stdClass $object): Document
    {
        $type = $this->requireString($object, 'type');
        $document = new Document();
        $document->setRootType($type);

        if ($type === 'FeatureCollection') {
            $this->rejectMembers($object, ['coordinates', 'geometries', 'geometry', 'properties'], 'FeatureCollection');
            if (!isset($object->features) || !is_array($object->features)) {
                throw new ParseException('A FeatureCollection needs a "features" array.');
            }
            foreach ($object->features as $index => $feature) {
                if (!$feature instanceof \stdClass) {
                    throw new ParseException(sprintf('Feature at index %d must be an object.', $index));
                }
                $document->addFeature($this->parseFeature($feature));
            }
            $bbox = $this->optionalBbox($object);
            if ($bbox !== null) {
                $this->assertFeatureCollectionBbox($bbox, $document);
            }
            $document->setBoundingBox($bbox);
            $foreignMembers = $this->foreignMembers($object, ['type', 'features', 'bbox']);
            $this->assertJsonValue($foreignMembers, 'FeatureCollection foreign members');
            $document->setForeignMembers($foreignMembers);
            return $document;
        }

        if ($type === 'Feature') {
            $document->addFeature($this->parseFeature($object));
            return $document;
        }

        if (in_array($type, self::GEOMETRY_TYPES, true)) {
            $document->setGeometry($this->parseGeometry($object));
            return $document;
        }

        throw new ParseException(sprintf('Unsupported GeoJSON type "%s".', $type));
    }

    private function parseFeature(\stdClass $object): Feature
    {
        $type = $this->requireString($object, 'type');
        if ($type !== 'Feature') {
            throw new ParseException(sprintf('Expected a Feature, got "%s".', $type));
        }

        $this->rejectMembers($object, ['coordinates', 'geometries', 'features'], 'Feature');
        if (!property_exists($object, 'geometry') || !property_exists($object, 'properties')) {
            throw new ParseException('A Feature needs both geometry and properties members.');
        }

        $geometry = null;
        if ($object->geometry !== null) {
            if (!$object->geometry instanceof \stdClass) {
                throw new ParseException('Feature geometry must be an object or null.');
            }
            $geometry = $this->parseGeometry($object->geometry);
        }

        $properties = $object->properties;
        if ($properties !== null && !$properties instanceof \stdClass) {
            throw new ParseException('Feature properties must be an object or null.');
        }
        $this->assertJsonValue($properties, 'Feature properties');

        $feature = new Feature($geometry, $properties);
        if (property_exists($object, 'id')) {
            $id = $object->id;
            if (!is_string($id) && !is_int($id) && !is_float($id)) {
                throw new ParseException('Feature id must be a string or number.');
            }
            if (is_float($id) && !is_finite($id)) {
                throw new ParseException('Feature id must be finite.');
            }
            $feature->setId($id);
        }
        $foreignMembers = $this->foreignMembers($object, ['type', 'geometry', 'properties', 'id', 'bbox']);
        $this->assertJsonValue($foreignMembers, 'Feature foreign members');
        $bbox = $this->optionalBbox($object);
        if ($bbox !== null && $geometry !== null) {
            $this->assertBboxDimensions($bbox, $geometry, 'Feature');
        }
        $feature->setBoundingBox($bbox);
        $feature->setForeignMembers($foreignMembers);

        return $feature;
    }

    private function parseGeometry(\stdClass $object): Geometry
    {
        $type = $this->requireString($object, 'type');
        $this->rejectMembers($object, ['features', 'geometry', 'properties'], 'Geometry');

        $geometry = match ($type) {
            'Point' => $this->parsePointGeometry($object),
            'MultiPoint' => new MultiPoint($this->parsePositions($this->requireCoordinates($object))),
            'LineString' => new LineString($this->parseLine($this->requireCoordinates($object), true)),
            'MultiLineString' => new MultiLineString($this->parseLines($this->requireCoordinates($object))),
            'Polygon' => new Polygon($this->parseRings($this->requireCoordinates($object), 'Polygon', true)),
            'MultiPolygon' => new MultiPolygon($this->parsePolygons($this->requireCoordinates($object))),
            'GeometryCollection' => new GeometryCollection($this->parseGeometries($object)),
            default => throw new ParseException(sprintf('Unsupported GeoJSON geometry type "%s".', $type)),
        };

        $bbox = $this->optionalBbox($object);
        if ($bbox !== null) {
            $this->assertBboxDimensions($bbox, $geometry, 'Geometry');
        }
        $geometry->setBoundingBox($bbox);
        $known = ['type', 'bbox', $type === 'GeometryCollection' ? 'geometries' : 'coordinates'];
        $foreignMembers = $this->foreignMembers($object, $known);
        $this->assertJsonValue($foreignMembers, 'Geometry foreign members');
        $geometry->setForeignMembers($foreignMembers);

        return $geometry;
    }

    private function parsePointGeometry(\stdClass $object): Geometry
    {
        $coordinates = $this->requireCoordinates($object);
        if (is_array($coordinates) && $coordinates === []) {
            return new EmptyPoint();
        }
        return new Point($this->parsePosition($coordinates));
    }

    /**
     * @return list<Geometry>
     */
    private function parseGeometries(\stdClass $object): array
    {
        if (!isset($object->geometries) || !is_array($object->geometries)) {
            throw new ParseException('A GeometryCollection needs a "geometries" array.');
        }

        $geometries = [];
        foreach ($object->geometries as $index => $geometry) {
            if (!$geometry instanceof \stdClass) {
                throw new ParseException(sprintf('Geometry at index %d must be an object.', $index));
            }
            $geometries[] = $this->parseGeometry($geometry);
        }
        return $geometries;
    }

    /**
     * @return list<Position>
     */
    private function parsePositions(mixed $coordinates): array
    {
        if (!is_array($coordinates)) {
            throw new ParseException('Coordinates must be an array.');
        }
        return array_map(fn ($position) => $this->parsePosition($position), $coordinates);
    }

    private function parsePosition(mixed $coordinates): Position
    {
        if (!is_array($coordinates)) {
            throw new ParseException('A position must be an array of numbers.');
        }
        try {
            return Position::fromArray($coordinates);
        } catch (\InvalidArgumentException $exception) {
            throw new ParseException('Invalid position: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @return list<Position>
     */
    private function parseLine(mixed $coordinates, bool $allowEmpty): array
    {
        $positions = $this->parsePositions($coordinates);
        if ($positions === []) {
            if ($allowEmpty) {
                return [];
            }
            throw new ParseException('A GeoJSON LineString must not be empty.');
        }
        if (count($positions) < 2) {
            throw new ParseException('A GeoJSON LineString needs at least two positions.');
        }

        return $positions;
    }

    /**
     * @return list<LineString>
     */
    private function parseLines(mixed $coordinates): array
    {
        if (!is_array($coordinates)) {
            throw new ParseException('Coordinates must be an array.');
        }
        return array_map(fn ($line) => new LineString($this->parseLine($line, false)), $coordinates);
    }

    /**
     * @return list<LinearRing>
     */
    private function parseRings(mixed $coordinates, string $context, bool $allowEmptyList): array
    {
        if (!is_array($coordinates)) {
            throw new ParseException('Coordinates must be an array.');
        }
        if ($coordinates === []) {
            if ($allowEmptyList) {
                return [];
            }
            throw new ParseException(sprintf('A GeoJSON %s needs at least one ring.', $context));
        }

        return array_map(fn ($ring) => $this->parseRing($ring), $coordinates);
    }

    private function parseRing(mixed $coordinates): LinearRing
    {
        $positions = $this->parsePositions($coordinates);
        if ($positions === []) {
            throw new ParseException('A GeoJSON linear ring must not be empty.');
        }
        if (count($positions) < 4) {
            throw new ParseException('A GeoJSON linear ring needs at least four positions.');
        }
        $ring = new LinearRing($positions);
        if (!$ring->isClosed()) {
            throw new ParseException('A GeoJSON linear ring must be closed.');
        }

        return $ring;
    }

    /**
     * @return list<Polygon>
     */
    private function parsePolygons(mixed $coordinates): array
    {
        if (!is_array($coordinates)) {
            throw new ParseException('Coordinates must be an array.');
        }
        return array_map(
            fn ($polygon) => new Polygon($this->parseRings($polygon, 'Polygon inside a MultiPolygon', false)),
            $coordinates
        );
    }

    private function requireCoordinates(\stdClass $object): mixed
    {
        if (!property_exists($object, 'coordinates')) {
            throw new ParseException('A geometry needs a "coordinates" member.');
        }
        return $object->coordinates;
    }

    private function requireString(\stdClass $object, string $name): string
    {
        if (!isset($object->{$name}) || !is_string($object->{$name})) {
            throw new ParseException(sprintf('GeoJSON object needs a string "%s" member.', $name));
        }
        return $object->{$name};
    }

    private function optionalBbox(\stdClass $object): ?BoundingBox
    {
        if (!property_exists($object, 'bbox')) {
            return null;
        }
        if (!is_array($object->bbox)) {
            throw new ParseException('A bbox must be an array of numbers.');
        }
        try {
            return new BoundingBox($object->bbox);
        } catch (\InvalidArgumentException $exception) {
            throw new ParseException('Invalid bbox: ' . $exception->getMessage(), 0, $exception);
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
            throw new ParseException(sprintf(
                'FeatureCollection bbox has %d dimensions but its features have %d.',
                $bbox->getDimensions(),
                $dimensions
            ));
        }
    }

    private function assertBboxDimensions(BoundingBox $bbox, Geometry $geometry, string $context): void
    {
        $dimensions = $this->geometryDimensions($geometry);
        if ($dimensions > 0 && $bbox->getDimensions() !== $dimensions) {
            throw new ParseException(sprintf(
                '%s bbox has %d dimensions but its geometry has %d.',
                $context,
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

    /**
     * @param list<string> $members
     */
    private function rejectMembers(\stdClass $object, array $members, string $context): void
    {
        foreach ($members as $member) {
            if (property_exists($object, $member)) {
                throw new ParseException(sprintf('A %s must not contain a "%s" member.', $context, $member));
            }
        }
    }

    private function assertJsonValue(mixed $value, string $context): void
    {
        if (is_float($value) && !is_finite($value)) {
            throw new ParseException($context . ' must not contain non-finite numbers.');
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                $this->assertJsonValue($item, $context);
            }
            return;
        }
        if ($value instanceof \stdClass) {
            foreach (get_object_vars($value) as $item) {
                $this->assertJsonValue($item, $context);
            }
        }
    }

    /**
     * @param list<string> $known
     * @return array<string, mixed>
     */
    private function foreignMembers(\stdClass $object, array $known): array
    {
        $members = [];
        foreach (get_object_vars($object) as $name => $value) {
            if (!in_array($name, $known, true)) {
                $members[$name] = $value;
            }
        }
        return $members;
    }
}
