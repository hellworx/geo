<?php

namespace Geo\GeoJSON;

use Geo\Exception\ParseException;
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
use Geo\ReaderInterface;

/**
 * RFC 7946 GeoJSON reader.
 *
 * readString() decodes the whole document. streamFeatures() walks a
 * FeatureCollection without keeping the whole file in memory; it is a
 * string-aware JSON value splitter, not a complete JSON parser, so every
 * feature is still decoded by json_decode().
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

    /**
     * Yields the features of a FeatureCollection one at a time.
     *
     * Root metadata, bbox and foreign members are not part of the stream; use
     * readFile() when they are needed. A root Feature is yielded as a single
     * feature; a bare geometry root yields nothing.
     *
     * @return \Generator<int, FeatureInterface>
     */
    public function streamFeatures(string $path): \Generator
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new ParseException(sprintf('Unable to read GeoJSON file "%s".', $path));
        }

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new ParseException(sprintf('Unable to read GeoJSON file "%s".', $path));
        }

        $buffer = '';
        $offset = 0;
        $eof = false;
        $peek = function () use (&$buffer, &$offset, &$eof, $handle): ?string {
            if ($offset >= strlen($buffer)) {
                if ($eof) {
                    return null;
                }
                $chunk = fread($handle, 65536);
                if ($chunk === false) {
                    throw new ParseException('Unable to read the GeoJSON stream.');
                }
                if ($chunk === '') {
                    $eof = true;

                    return null;
                }
                $buffer = $chunk;
                $offset = 0;
            }

            return $buffer[$offset];
        };
        $take = function () use (&$offset, $peek): ?string {
            $character = $peek();
            if ($character !== null) {
                $offset++;
            }

            return $character;
        };
        $skipWhitespace = function () use (&$offset, $peek): void {
            while (($character = $peek()) !== null && str_contains(" \t\r\n", $character)) {
                $offset++;
            }
        };

        try {
            $skipWhitespace();
            if ($take() !== '{') {
                throw new ParseException('GeoJSON root must be a JSON object.');
            }

            $rootType = null;
            $streamed = false;
            $firstMember = true;
            while (true) {
                $skipWhitespace();
                $character = $peek();
                if ($character === null) {
                    throw new ParseException('Unexpected end of GeoJSON document.');
                }
                if (!$firstMember) {
                    if ($character === ',') {
                        $take();
                        $skipWhitespace();
                        $character = $peek();
                        if ($character === null) {
                            throw new ParseException('Unexpected end of GeoJSON document.');
                        }
                        if ($character === '}') {
                            throw new ParseException('Invalid GeoJSON: trailing comma in the root object.');
                        }
                    } elseif ($character !== '}') {
                        throw new ParseException('Invalid GeoJSON: expected "," between object members.');
                    }
                }
                if ($character === '}') {
                    $take();
                    break;
                }
                $firstMember = false;
                if ($character !== '"') {
                    throw new ParseException('Invalid GeoJSON: expected an object member name.');
                }
                $take();
                $key = $this->decodeString($this->readStringBody($take, $peek), 'object member name');
                $skipWhitespace();
                if ($take() !== ':') {
                    throw new ParseException('Invalid GeoJSON: expected ":" after an object member name.');
                }
                $skipWhitespace();
                $character = $peek();

                if ($key === 'type' && $character === '"') {
                    $take();
                    $rootType = $this->decodeString($this->readStringBody($take, $peek), 'type');

                    continue;
                }

                if ($key === 'features' && $character === '[') {
                    $take();
                    if ($rootType !== null && $rootType !== 'FeatureCollection') {
                        throw new ParseException('Only a FeatureCollection can contain a "features" member.');
                    }
                    $streamed = true;
                    $expectValue = true;
                    while (true) {
                        $skipWhitespace();
                        $character = $peek();
                        if ($character === null) {
                            throw new ParseException('Unexpected end of GeoJSON features array.');
                        }
                        if ($character === ']') {
                            $take();
                            break;
                        }
                        if ($expectValue) {
                            if ($character === ',') {
                                throw new ParseException(
                                    'Invalid GeoJSON: unexpected comma in the features array.'
                                );
                            }
                            $take();
                            $raw = $this->captureValue($character, $take, $peek);
                            $feature = $this->decodeCapturedValue($raw, 'feature');
                            if (!$feature instanceof \stdClass) {
                                throw new ParseException('A GeoJSON feature must be an object.');
                            }
                            yield $this->parseFeature($feature);
                            $expectValue = false;

                            continue;
                        }

                        if ($character !== ',') {
                            throw new ParseException(
                                'Invalid GeoJSON: expected "," between features.'
                            );
                        }
                        $take();
                        $skipWhitespace();
                        $character = $peek();
                        if ($character === null) {
                            throw new ParseException('Unexpected end of GeoJSON features array.');
                        }
                        if ($character === ']') {
                            throw new ParseException(
                                'Invalid GeoJSON: trailing comma in the features array.'
                            );
                        }
                        $expectValue = true;
                    }

                    continue;
                }

                if ($character === null) {
                    throw new ParseException('Unexpected end of GeoJSON document.');
                }
                $raw = $this->captureValue((string) $take(), $take, $peek);
                $this->decodeCapturedValue($raw, 'value');
            }

            $skipWhitespace();
            if ($peek() !== null) {
                throw new ParseException('Unexpected content after the GeoJSON root object.');
            }
            if ($rootType === null) {
                throw new ParseException('GeoJSON object needs a string "type" member.');
            }
            if ($streamed && $rootType !== 'FeatureCollection') {
                throw new ParseException('Only a FeatureCollection can contain a "features" member.');
            }
            if ($rootType === 'FeatureCollection' && !$streamed) {
                throw new ParseException('A FeatureCollection needs a "features" array.');
            }
            if (!in_array($rootType, array_merge(['Feature', 'FeatureCollection'], self::GEOMETRY_TYPES), true)) {
                throw new ParseException(sprintf('Unsupported GeoJSON type "%s".', $rootType));
            }

            if ($rootType === 'Feature' && !$streamed) {
                $document = $this->readFile($path);
                $feature = $document->getFeatures()[0] ?? null;
                if ($feature !== null) {
                    yield $feature;
                }
            } elseif (in_array($rootType, self::GEOMETRY_TYPES, true) && !$streamed) {
                // A bare geometry has no features to stream, but readFile()
                // still validates it against the same model rules.
                $this->readFile($path);
            }
        } finally {
            fclose($handle);
        }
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
        if ($type === 'GeometryCollection') {
            $this->rejectMembers($object, ['coordinates'], 'GeometryCollection');
        } else {
            $this->rejectMembers($object, ['geometries'], sprintf('%s geometry', $type));
        }

        try {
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
        } catch (\InvalidArgumentException $exception) {
            throw new ParseException('Invalid GeoJSON geometry: ' . $exception->getMessage(), 0, $exception);
        }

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
            return new Point(null);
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

        return array_values(array_map(fn ($position) => $this->parsePosition($position), $coordinates));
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

        return array_values(array_map(fn ($line) => new LineString($this->parseLine($line, false)), $coordinates));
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

        return array_values(array_map(fn ($ring) => $this->parseRing($ring), $coordinates));
    }

    private function parseRing(mixed $coordinates): LinearRing
    {
        $positions = $this->parsePositions($coordinates);
        try {
            return new LinearRing($positions);
        } catch (\InvalidArgumentException $exception) {
            throw new ParseException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @return list<Polygon>
     */
    private function parsePolygons(mixed $coordinates): array
    {
        if (!is_array($coordinates)) {
            throw new ParseException('Coordinates must be an array.');
        }

        return array_values(array_map(
            fn ($polygon) => new Polygon($this->parseRings($polygon, 'Polygon inside a MultiPolygon', false)),
            $coordinates
        ));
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

    /**
     * Reads the inside of a JSON string, after its opening quote.
     *
     * @param callable(): ?string $take
     * @param callable(): ?string $peek
     */
    private function readStringBody(callable $take, callable $peek): string
    {
        $raw = '';
        while (true) {
            $character = $take();
            if ($character === null) {
                throw new ParseException('Unexpected end of GeoJSON string.');
            }
            if ($character === '"') {
                return $raw;
            }
            if ($character === '\\') {
                $escaped = $take();
                if ($escaped === null) {
                    throw new ParseException('Unexpected end of a GeoJSON escape sequence.');
                }
                $raw .= '\\' . $escaped;

                continue;
            }
            $raw .= $character;
        }
    }

    private function decodeString(string $raw, string $context): string
    {
        $decoded = json_decode('"' . $raw . '"', false, 512);
        if (json_last_error() !== JSON_ERROR_NONE || !is_string($decoded)) {
            throw new ParseException(sprintf('Invalid GeoJSON %s string: %s', $context, json_last_error_msg()));
        }

        return $decoded;
    }

    /**
     * Decodes a captured JSON value, turning the native error into a parse
     * exception. Used for features and for root members that are skipped.
     */
    private function decodeCapturedValue(string $raw, string $context): mixed
    {
        try {
            return json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new ParseException(
                sprintf('Invalid GeoJSON %s: %s', $context, $exception->getMessage()),
                0,
                $exception
            );
        }
    }

    /**
     * Captures one complete JSON value starting at the given first character.
     *
     * @param callable(): ?string $take
     * @param callable(): ?string $peek
     */
    private function captureValue(string $first, callable $take, callable $peek): string
    {
        if ($first === '"') {
            $raw = $this->readStringBody($take, $peek);

            return '"' . $raw . '"';
        }

        if ($first === '{' || $first === '[') {
            $raw = $first;
            $depth = 1;
            $inString = false;
            $escaped = false;
            while ($depth > 0) {
                $character = $take();
                if ($character === null) {
                    throw new ParseException('Unexpected end of GeoJSON value.');
                }
                $raw .= $character;
                if ($inString) {
                    if ($escaped) {
                        $escaped = false;
                    } elseif ($character === '\\') {
                        $escaped = true;
                    } elseif ($character === '"') {
                        $inString = false;
                    }

                    continue;
                }
                if ($character === '"') {
                    $inString = true;
                } elseif ($character === '{' || $character === '[') {
                    $depth++;
                } elseif ($character === '}' || $character === ']') {
                    $depth--;
                }
            }

            return $raw;
        }

        $raw = $first;
        while (true) {
            $character = $peek();
            if ($character === null || str_contains(",]} \t\r\n", $character)) {
                break;
            }
            $raw .= (string) $take();
        }

        return $raw;
    }
}
