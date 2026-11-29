<?php

namespace Geo\KML;

use Geo\Exception\InvalidArgumentException;
use Geo\Exception\ParseException;
use Geo\Model\Document;
use Geo\Model\Feature;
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
use Geo\Model\Metadata;
use Geo\ReaderInterface;

/**
 * XMLReader based KML 2.2/2.3 reader for the GPS exchange subset.
 *
 * Placemarks become plain features; Document/Folder nesting is flattened.
 * Styles, overlays, tours and network links are not modelled. gx:Track keeps
 * its timestamps in a coordTimes property so a GPX round-trip keeps time.
 */
final class KMLReader implements ReaderInterface
{
    public const NS = 'http://www.opengis.net/kml/2.2';
    public const GX = 'http://www.google.com/kml/ext/2.2';

    private const MAX_CONTAINER_DEPTH = 128;
    private const MAX_GEOMETRY_DEPTH = 64;

    public function readFile(string $path): Document
    {
        $reader = new \XMLReader();
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!@$reader->open($path, null, LIBXML_NONET)) {
                throw new ParseException(sprintf('Unable to read KML file "%s".', $path));
            }
            $document = $this->parse($reader);
            $reader->close();

            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function readString(string $contents): Document
    {
        $reader = new \XMLReader();
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!@$reader->XML($contents, null, LIBXML_NONET)) {
                throw new ParseException('Unable to parse KML document.');
            }
            $document = $this->parse($reader);
            $reader->close();

            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Bounded-memory KML stream: yields placemark features only. Root
     * metadata is available through readFile()/readString().
     *
     * @return \Generator<int, Feature>
     */
    public function streamFeatures(string $path): \Generator
    {
        $reader = new \XMLReader();
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!@$reader->open($path, null, LIBXML_NONET)) {
                throw new ParseException(sprintf('Unable to read KML file "%s".', $path));
            }
            $this->seekRoot($reader);
            $metadataTarget = new Document();
            if (!$reader->isEmptyElement) {
                $rootDepth = $reader->depth;
                $index = 0;
                foreach ($this->walkContainer($reader, $rootDepth, $metadataTarget, true, $rootDepth) as $feature) {
                    yield $index++ => $feature;
                }
            }
            $this->assertDocumentEnd($reader);
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function parse(\XMLReader $reader): Document
    {
        $this->seekRoot($reader);

        $document = new Document();
        $document->setRootType('FeatureCollection');
        if (!$reader->isEmptyElement) {
            $rootDepth = $reader->depth;
            foreach ($this->walkContainer($reader, $rootDepth, $document, true, $rootDepth) as $feature) {
                $document->addFeature($feature);
            }
        }
        $this->assertDocumentEnd($reader);

        return $document;
    }

    private function seekRoot(\XMLReader $reader): void
    {
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new ParseException('DTDs are not allowed in KML documents.');
            }
            if ($reader->nodeType === \XMLReader::ELEMENT) {
                break;
            }
        }

        if ($reader->nodeType !== \XMLReader::ELEMENT) {
            throw new ParseException('The KML document has no root element.');
        }
        if ($reader->localName !== 'kml' || $reader->namespaceURI !== self::NS) {
            throw new ParseException(sprintf(
                'Expected a KML root in namespace "%s".',
                self::NS
            ));
        }
    }

    /**
     * @return \Generator<int, Feature>
     */
    private function walkContainer(
        \XMLReader $reader,
        int $depth,
        Document $document,
        bool $collectMetadata,
        int $rootDepth
    ): \Generator {
        if ($depth - $rootDepth > self::MAX_CONTAINER_DEPTH) {
            throw new ParseException(sprintf(
                'KML container nesting exceeds %d levels.',
                self::MAX_CONTAINER_DEPTH
            ));
        }
        if ($reader->isEmptyElement) {
            return;
        }

        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new ParseException('DTDs are not allowed in KML documents.');
            }
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                return;
            }
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }

            if ($reader->namespaceURI === self::NS) {
                switch ($reader->localName) {
                    case 'Placemark':
                        yield $this->readPlacemark($reader);
                        break;
                    case 'Document':
                        yield from $this->walkContainer(
                            $reader,
                            $reader->depth,
                            $document,
                            $collectMetadata && $reader->depth === $rootDepth + 1,
                            $rootDepth
                        );
                        break;
                    case 'Folder':
                        yield from $this->walkContainer($reader, $reader->depth, $document, false, $rootDepth);
                        break;
                    case 'name':
                        if ($collectMetadata) {
                            $this->setMetadataName($document, trim($this->text($reader)));
                        } else {
                            $this->skip($reader);
                        }
                        break;
                    case 'description':
                        if ($collectMetadata) {
                            $this->setMetadataDescription($document, trim($this->text($reader)));
                        } else {
                            $this->skip($reader);
                        }
                        break;
                    default:
                        $this->skip($reader);
                        break;
                }
                continue;
            }

            $this->skip($reader);
        }

        throw new ParseException('Unexpected end of KML container.');
    }

    private function setMetadataName(Document $document, string $name): void
    {
        if ($name === '') {
            return;
        }
        $metadata = $document->getMetadata() ?? new Metadata();
        $metadata->setName($name);
        $document->setMetadata($metadata);
    }

    private function setMetadataDescription(Document $document, string $description): void
    {
        if ($description === '') {
            return;
        }
        $metadata = $document->getMetadata() ?? new Metadata();
        $metadata->setDescription($description);
        $document->setMetadata($metadata);
    }

    private function readPlacemark(\XMLReader $reader): Feature
    {
        $id = $reader->getAttribute('id');
        $properties = new \stdClass();
        $hasProperties = false;
        /** @var list<Geometry> $geometries */
        $geometries = [];
        /** @var list<list<string|null>|list<list<string|null>>|null> $geometryTimes */
        $geometryTimes = [];
        $coordTimes = null;
        $depth = $reader->depth;

        if (!$reader->isEmptyElement) {
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                    throw new ParseException('DTDs are not allowed in KML documents.');
                }
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }

                if ($reader->namespaceURI === self::NS) {
                    switch ($reader->localName) {
                        case 'name':
                            $properties->name = trim($this->text($reader));
                            $hasProperties = true;
                            break;
                        case 'description':
                            $properties->description = trim($this->text($reader));
                            $hasProperties = true;
                            break;
                        case 'address':
                            $properties->address = trim($this->text($reader));
                            $hasProperties = true;
                            break;
                        case 'TimeStamp':
                            $when = $this->childText($reader, 'when');
                            $when = $when === null ? null : trim($when);
                            if ($when !== null && $when !== '') {
                                $properties->time = $when;
                                $hasProperties = true;
                            }
                            break;
                        case 'TimeSpan':
                            [$begin, $end] = $this->readTimeSpan($reader);
                            if ($begin !== null) {
                                $properties->begin = $begin;
                                $hasProperties = true;
                            }
                            if ($end !== null) {
                                $properties->end = $end;
                                $hasProperties = true;
                            }
                            break;
                        case 'ExtendedData':
                            $hasProperties = $this->readExtendedData($reader, $properties) || $hasProperties;
                            break;
                        case 'Point':
                        case 'LineString':
                        case 'LinearRing':
                        case 'Polygon':
                        case 'MultiGeometry':
                            $result = $this->readGeometry($reader);
                            if ($result['geometry'] !== null) {
                                $geometries[] = $result['geometry'];
                                $geometryTimes[] = $result['times'];
                            }
                            break;
                        case 'Track':
                        case 'MultiTrack':
                            $result = $this->readGeometry($reader);
                            if ($result['geometry'] !== null) {
                                $geometries[] = $result['geometry'];
                                $geometryTimes[] = $result['times'];
                            }
                            break;
                        default:
                            $this->skip($reader);
                            break;
                    }
                    continue;
                }

                if ($reader->namespaceURI === self::GX) {
                    if ($reader->localName === 'Track' || $reader->localName === 'MultiTrack') {
                        $result = $this->readGeometry($reader);
                        if ($result['geometry'] !== null) {
                            $geometries[] = $result['geometry'];
                            $geometryTimes[] = $result['times'];
                        }
                    } else {
                        $this->skip($reader);
                    }
                    continue;
                }

                $this->skip($reader);
            }
        }

        $geometry = match (count($geometries)) {
            0 => null,
            1 => $geometries[0],
            default => new GeometryCollection($geometries),
        };
        if (count($geometryTimes) === 1) {
            $coordTimes = $geometryTimes[0];
        } elseif (count($geometryTimes) > 1) {
            foreach ($geometryTimes as $times) {
                if ($times !== null) {
                    $coordTimes = $geometryTimes;
                    break;
                }
            }
        }
        if ($coordTimes !== null) {
            $properties->coordTimes = $coordTimes;
            $hasProperties = true;
        }

        return new Feature($geometry, $hasProperties ? $properties : null, $id);
    }

    /**
     * @return array{geometry: Geometry|null, times: array<int, mixed>|null}
     */
    private function readGeometry(\XMLReader $reader, int $level = 0): array
    {
        if ($level > self::MAX_GEOMETRY_DEPTH) {
            throw new ParseException(sprintf(
                'KML geometry nesting exceeds %d levels.',
                self::MAX_GEOMETRY_DEPTH
            ));
        }
        try {
            return $this->readGeometryUnchecked($reader, $level);
        } catch (InvalidArgumentException $exception) {
            throw new ParseException('Invalid KML geometry: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @return array{geometry: Geometry|null, times: array<int, mixed>|null}
     */
    private function readGeometryUnchecked(\XMLReader $reader, int $level): array
    {
        if ($reader->namespaceURI === self::GX) {
            return match ($reader->localName) {
                'Track' => $this->readTrack($reader),
                'MultiTrack' => $this->readMultiTrack($reader),
                default => ['geometry' => null, 'times' => null],
            };
        }

        return match ($reader->localName) {
            'Point' => ['geometry' => $this->readPoint($reader), 'times' => null],
            'LineString' => ['geometry' => $this->readLineString($reader), 'times' => null],
            'LinearRing' => ['geometry' => $this->readLinearRing($reader), 'times' => null],
            'Polygon' => ['geometry' => $this->readPolygon($reader), 'times' => null],
            'MultiGeometry' => $this->readMultiGeometry($reader, $level),
            'Track' => $this->readTrack($reader),
            'MultiTrack' => $this->readMultiTrack($reader),
            default => ['geometry' => null, 'times' => null],
        };
    }

    private function readPoint(\XMLReader $reader): Point
    {
        $positions = $this->readCoordinates($reader);
        if ($positions === []) {
            return new Point(null);
        }
        if (count($positions) !== 1) {
            throw new ParseException('A KML Point needs exactly one coordinate.');
        }

        return new Point($positions[0]);
    }

    private function readLineString(\XMLReader $reader): LineString
    {
        $positions = $this->readCoordinates($reader);
        if (count($positions) === 1) {
            throw new ParseException('A KML LineString needs at least two coordinates.');
        }

        return new LineString($positions);
    }

    private function readLinearRing(\XMLReader $reader): LinearRing
    {
        $positions = $this->readCoordinates($reader);

        return new LinearRing($positions);
    }

    private function readPolygon(\XMLReader $reader): Polygon
    {
        /** @var list<LinearRing> $rings */
        $rings = [];
        $depth = $reader->depth;
        if (!$reader->isEmptyElement) {
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                    throw new ParseException('DTDs are not allowed in KML documents.');
                }
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->namespaceURI !== self::NS) {
                    if ($reader->nodeType === \XMLReader::ELEMENT) {
                        $this->skip($reader);
                    }
                    continue;
                }
                if ($reader->localName === 'outerBoundaryIs' || $reader->localName === 'innerBoundaryIs') {
                    $ring = $this->readBoundaryRing($reader);
                    if ($ring !== null) {
                        $rings[] = $ring;
                    }
                    continue;
                }
                $this->skip($reader);
            }
        }

        if ($rings === []) {
            return new Polygon([]);
        }

        return new Polygon($rings);
    }

    private function readBoundaryRing(\XMLReader $reader): ?LinearRing
    {
        $depth = $reader->depth;
        $ring = null;
        if (!$reader->isEmptyElement) {
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                    throw new ParseException('DTDs are not allowed in KML documents.');
                }
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI === self::NS && $reader->localName === 'LinearRing') {
                    $ring = $this->readLinearRing($reader);
                } else {
                    $this->skip($reader);
                }
            }
        }

        return $ring;
    }

    /**
     * @return array{geometry: GeometryCollection, times: list<array<int, mixed>|null>|null}
     */
    private function readMultiGeometry(\XMLReader $reader, int $level = 0): array
    {
        $geometries = [];
        $times = [];
        $hasTimes = false;
        $depth = $reader->depth;
        if (!$reader->isEmptyElement) {
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                    throw new ParseException('DTDs are not allowed in KML documents.');
                }
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI === self::NS) {
                    $result = $this->readGeometry($reader, $level + 1);
                    if ($result['geometry'] !== null) {
                        $geometries[] = $result['geometry'];
                        $times[] = $result['times'];
                        $hasTimes = $hasTimes || $result['times'] !== null;
                    }
                } elseif (
                    $reader->namespaceURI === self::GX
                    && ($reader->localName === 'Track' || $reader->localName === 'MultiTrack')
                ) {
                    $result = $this->readGeometry($reader, $level + 1);
                    if ($result['geometry'] !== null) {
                        $geometries[] = $result['geometry'];
                        $times[] = $result['times'];
                        $hasTimes = $hasTimes || $result['times'] !== null;
                    }
                } else {
                    $this->skip($reader);
                }
            }
        }

        return [
            'geometry' => new GeometryCollection($geometries),
            'times' => $hasTimes ? $times : null,
        ];
    }

    /**
     * @return array{geometry: Geometry|null, times: list<string|null>|null}
     */
    private function readTrack(\XMLReader $reader): array
    {
        $track = $this->readTrackCoordinates($reader);
        $positions = $track['positions'];
        $times = $track['times'];
        $geometry = match (count($positions)) {
            0 => null,
            1 => new Point($positions[0]),
            default => new LineString($positions),
        };

        return ['geometry' => $geometry, 'times' => $times];
    }

    /**
     * @return array{geometry: Geometry|null, times: list<list<string|null>>|null}
     */
    private function readMultiTrack(\XMLReader $reader): array
    {
        /** @var list<array{positions: list<Position>, times: list<string|null>}> $tracks */
        $tracks = [];
        $depth = $reader->depth;
        if (!$reader->isEmptyElement) {
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                    throw new ParseException('DTDs are not allowed in KML documents.');
                }
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (
                    $reader->localName === 'Track'
                    && ($reader->namespaceURI === self::GX || $reader->namespaceURI === self::NS)
                ) {
                    $tracks[] = $this->readTrackCoordinates($reader);
                } else {
                    $this->skip($reader);
                }
            }
        }

        $tracks = array_values(array_filter(
            $tracks,
            static fn (array $track): bool => $track['positions'] !== []
        ));
        if ($tracks === []) {
            return ['geometry' => null, 'times' => null];
        }

        $lines = [];
        $times = [];
        $allLines = true;
        foreach ($tracks as $track) {
            if (count($track['positions']) < 2) {
                $allLines = false;
            }
            $times[] = $track['times'];
            $lines[] = $track['positions'];
        }

        if ($allLines) {
            $lineStrings = [];
            foreach ($lines as $line) {
                $lineStrings[] = new LineString($line);
            }

            return ['geometry' => new MultiLineString($lineStrings), 'times' => $times];
        }

        $geometries = [];
        foreach ($tracks as $track) {
            $geometries[] = count($track['positions']) === 1
                ? new Point($track['positions'][0])
                : new LineString($track['positions']);
        }

        return ['geometry' => new GeometryCollection($geometries), 'times' => $times];
    }

    /**
     * @return array{positions: list<Position>, times: list<string|null>}
     */
    private function readTrackCoordinates(\XMLReader $reader): array
    {
        $whens = [];
        $coords = [];
        $depth = $reader->depth;
        if (!$reader->isEmptyElement) {
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                    throw new ParseException('DTDs are not allowed in KML documents.');
                }
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (
                    $reader->localName === 'when'
                    && $reader->namespaceURI === self::NS
                ) {
                    $whens[] = trim($this->text($reader));
                } elseif (
                    $reader->localName === 'coord'
                    && ($reader->namespaceURI === self::GX || $reader->namespaceURI === self::NS)
                ) {
                    $coords[] = trim($this->text($reader));
                } else {
                    $this->skip($reader);
                }
            }
        }

        $positions = [];
        foreach ($coords as $coord) {
            $values = preg_split('/\s+/', $coord) ?: [];
            $positions[] = new Position(...$this->positionValues($values, 'gx:coord'));
        }

        if (count($whens) > count($positions)) {
            throw new ParseException('A KML gx:Track has more when entries than coordinates.');
        }

        $times = [];
        foreach ($positions as $index => $unused) {
            $times[] = $whens[$index] ?? null;
        }

        return ['positions' => $positions, 'times' => $times];
    }

    /**
     * @return list<Position>
     */
    private function readCoordinates(\XMLReader $reader): array
    {
        $text = $this->childText($reader, 'coordinates');
        if ($text === null || trim($text) === '') {
            return [];
        }

        $positions = [];
        $tuples = preg_split('/\s+/', trim($text)) ?: [];
        foreach ($tuples as $tuple) {
            if ($tuple === '') {
                continue;
            }
            $values = explode(',', $tuple);
            if (count($values) < 2) {
                throw new ParseException(sprintf('Invalid KML coordinate "%s".', $tuple));
            }
            $positions[] = new Position(...$this->positionValues($values, 'coordinates'));
        }

        return $positions;
    }

    /**
     * @param array<int, string> $values
     * @return array{float, float, float|null, list<float>}
     */
    private function positionValues(array $values, string $context): array
    {
        $numbers = [];
        foreach ($values as $value) {
            $value = trim($value);
            if ($value === '' || !is_numeric($value)) {
                throw new ParseException(sprintf('Invalid number in KML %s.', $context));
            }
            $numbers[] = (float) $value;
        }
        if (count($numbers) < 2) {
            throw new ParseException(sprintf('KML %s needs longitude and latitude.', $context));
        }
        $altitude = $numbers[2] ?? null;
        $additional = array_slice($numbers, 3);

        return [$numbers[0], $numbers[1], $altitude, $additional];
    }

    private function readExtendedData(\XMLReader $reader, \stdClass $properties): bool
    {
        $found = false;
        $depth = $reader->depth;
        if ($reader->isEmptyElement) {
            return false;
        }

        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new ParseException('DTDs are not allowed in KML documents.');
            }
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                break;
            }
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }
            if ($reader->namespaceURI === self::NS && $reader->localName === 'Data') {
                $name = $reader->getAttribute('name');
                $value = $this->childText($reader, 'value');
                if ($name !== null && $value !== null) {
                    $properties->{$name} = $value;
                    $found = true;
                }
                continue;
            }
            if ($reader->namespaceURI === self::NS && $reader->localName === 'SchemaData') {
                $found = $this->readSchemaData($reader, $properties) || $found;
                continue;
            }
            if ($reader->namespaceURI === self::NS && $reader->localName === 'SimpleData') {
                $name = $reader->getAttribute('name');
                $value = $this->text($reader);
                if ($name !== null) {
                    $properties->{$name} = $value;
                    $found = true;
                }
                continue;
            }
            $this->skip($reader);
        }

        return $found;
    }

    private function readSchemaData(\XMLReader $reader, \stdClass $properties): bool
    {
        $found = false;
        $depth = $reader->depth;
        if ($reader->isEmptyElement) {
            return false;
        }
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new ParseException('DTDs are not allowed in KML documents.');
            }
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                break;
            }
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }
            if ($reader->namespaceURI === self::NS && $reader->localName === 'SimpleData') {
                $name = $reader->getAttribute('name');
                $value = $this->text($reader);
                if ($name !== null) {
                    $properties->{$name} = $value;
                    $found = true;
                }
            } else {
                $this->skip($reader);
            }
        }

        return $found;
    }

    /**
     * @return array{string|null, string|null}
     */
    private function readTimeSpan(\XMLReader $reader): array
    {
        $begin = null;
        $end = null;
        $depth = $reader->depth;
        if ($reader->isEmptyElement) {
            return [$begin, $end];
        }
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new ParseException('DTDs are not allowed in KML documents.');
            }
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                break;
            }
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }
            if ($reader->namespaceURI === self::NS && $reader->localName === 'begin') {
                $begin = $this->optionalTimeText($this->text($reader));
            } elseif ($reader->namespaceURI === self::NS && $reader->localName === 'end') {
                $end = $this->optionalTimeText($this->text($reader));
            } else {
                $this->skip($reader);
            }
        }

        return [$begin, $end];
    }

    /**
     * Empty time elements are treated as absent instead of round-tripping as
     * invalid KML output.
     */
    private function optionalTimeText(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function childText(\XMLReader $reader, string $localName): ?string
    {
        $depth = $reader->depth;
        $value = null;
        if ($reader->isEmptyElement) {
            return null;
        }
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new ParseException('DTDs are not allowed in KML documents.');
            }
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                break;
            }
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }
            if ($reader->namespaceURI === self::NS && $reader->localName === $localName) {
                $value = $this->text($reader);
            } else {
                $this->skip($reader);
            }
        }

        return $value;
    }

    private function text(\XMLReader $reader): string
    {
        if ($reader->isEmptyElement) {
            return '';
        }

        $text = '';
        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new ParseException('DTDs are not allowed in KML documents.');
            }
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                break;
            }
            if (
                $reader->nodeType === \XMLReader::TEXT
                || $reader->nodeType === \XMLReader::CDATA
                || $reader->nodeType === \XMLReader::WHITESPACE
                || $reader->nodeType === \XMLReader::SIGNIFICANT_WHITESPACE
            ) {
                $text .= $reader->value;
            } elseif ($reader->nodeType === \XMLReader::ELEMENT) {
                $this->skip($reader);
            }
        }

        return $text;
    }

    private function skip(\XMLReader $reader): void
    {
        if ($reader->isEmptyElement) {
            return;
        }
        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new ParseException('DTDs are not allowed in KML documents.');
            }
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                return;
            }
        }
    }

    private function assertDocumentEnd(\XMLReader $reader): void
    {
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new ParseException('DTDs are not allowed in KML documents.');
            }
            if ($reader->nodeType === \XMLReader::ELEMENT) {
                throw new ParseException('Unexpected content after the KML root element.');
            }
            if (
                ($reader->nodeType === \XMLReader::TEXT || $reader->nodeType === \XMLReader::CDATA)
                && trim($reader->value) !== ''
            ) {
                throw new ParseException('Unexpected text after the KML root element.');
            }
        }

        $error = libxml_get_last_error();
        if ($error !== false && $error->level >= LIBXML_ERR_ERROR) {
            throw new ParseException('Malformed KML document: ' . trim($error->message));
        }
    }
}
