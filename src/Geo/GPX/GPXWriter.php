<?php

namespace Geo\GPX;

use Geo\Exception\InvalidArgumentException;
use Geo\Exception\LogicException;
use Geo\Exception\RuntimeException;
use Geo\Model\Document;
use Geo\Model\Extension\ExtensionBag;
use Geo\Model\Extension\XmlTreeWriter;
use Geo\Model\FeatureInterface;
use Geo\Model\Geometry\Geometry;
use Geo\Model\Geometry\GeometryCollection;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\MultiLineString;
use Geo\Model\Geometry\MultiPoint;
use Geo\Model\Geometry\MultiPolygon;
use Geo\Model\Geometry\Point as GeometryPoint;
use Geo\Model\Geometry\Polygon;
use Geo\Model\Geometry\Position;
use Geo\Model\GPS\Path;
use Geo\Model\GPS\Point;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\RoutePoint;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\TrackPoint;
use Geo\Model\GPS\TrackSegment;
use Geo\Model\GPS\Waypoint;
use Geo\Model\Metadata;
use Geo\Model\Metadata\Bounds;
use Geo\Model\Metadata\Copyright;
use Geo\Model\Metadata\Link;
use Geo\Model\Metadata\Person;
use Geo\Model\TimeString;
use Geo\WriterInterface;

/**
 * XMLWriter based GPX 1.1 writer in schema order.
 *
 * The writer has two modes. The document methods build a whole document at
 * once. The incremental methods (start(), startString(), writeMetadata(),
 * startRoute(), startSegment(), ...) write element by element so a huge track
 * can be emitted in bounded memory; the same element methods back both modes,
 * so output is identical either way.
 */
final class GPXWriter implements WriterInterface
{
    public const NS = 'http://www.topografix.com/GPX/1/1';

    public const KNOWN_PREFIXES = [
        'http://www.garmin.com/xmlschemas/TrackPointExtension/v1' => 'gpxtpx',
        'http://www.garmin.com/xmlschemas/TrackPointExtension/v2' => 'gpxtpx',
        'http://www.garmin.com/xmlschemas/GpxExtensions/v3' => 'gpxx',
        'http://www.garmin.com/xmlschemas/WaypointExtension/v1' => 'wptx1',
        'http://www.topografix.com/GPX/gpx_style/0/2' => 'gpx_style',
        'http://www.topografix.com/GPX/gpx_overlay/0/4' => 'gpx_overlay',
        'http://www.topografix.com/GPX/gpx_modified/0/1' => 'gpx_modified',
        'http://www.w3.org/2001/XMLSchema-instance' => 'xsi',
    ];

    private const STAGE_START = 0;
    private const STAGE_METADATA = 1;
    private const STAGE_WAYPOINTS = 2;
    private const STAGE_ROUTES = 3;
    private const STAGE_TRACKS = 4;
    private const STAGE_EXTENSIONS = 5;
    private const STAGE_ENDED = 6;

    private ?XmlTreeWriter $tree = null;

    private ?\XMLWriter $writer = null;
    private bool $memory = false;
    private ?string $targetPath = null;
    private ?string $temporaryPath = null;
    private int $stage = self::STAGE_START;
    private int $depth = 0;
    private bool $rootExtensionsWritten = false;

    public function writeFile(Document $document, string $path): void
    {
        $this->openFile($path, $document);
        try {
            $this->writeDocumentBody($document);
            $this->end();
        } catch (\Throwable $exception) {
            $this->abort();
            throw $exception;
        }
    }

    public function writeString(Document $document): string
    {
        $this->openMemory($document);
        try {
            $this->writeDocumentBody($document);

            return (string) $this->end();
        } catch (\Throwable $exception) {
            $this->abort();
            throw $exception;
        }
    }

    /**
     * Starts an incremental document written to a file path.
     */
    public function start(string $path, ?string $creator = null): void
    {
        $this->assertIdle();
        $this->assertValidString($creator, 'creator');
        $this->openFilePath($path, $creator);
    }

    /**
     * Starts an incremental document kept in memory; end() returns it.
     */
    public function startString(?string $creator = null): void
    {
        $this->assertIdle();
        $this->assertValidString($creator, 'creator');
        $writer = new \XMLWriter();
        $writer->openMemory();
        $this->writer = $writer;
        $this->memory = true;
        $this->startGpx($creator);
    }

    /**
     * Applies one event from GPXReader::stream(), so a stream can be copied or
     * converted in bounded memory. The document must already be started with
     * start() or startString(); the document end event carries accumulated
     * root extensions, which are written when it arrives. Call end() to
     * finish.
     *
     * @param array{event: string, value: mixed} $event
     */
    public function apply(array $event): void
    {
        $name = $event['event'];
        switch ($name) {
            case GPXReader::DOCUMENT_START:
                return;
            case GPXReader::METADATA:
                $this->writeMetadata($this->eventModel($event, Metadata::class));
                return;
            case GPXReader::WAYPOINT:
                $this->writeWaypoint($this->eventModel($event, Waypoint::class));
                return;
            case GPXReader::ROUTE_START:
                $this->startRoute($this->eventModel($event, Route::class));
                return;
            case GPXReader::ROUTE_POINT:
                $this->writeRoutePoint($this->eventModel($event, RoutePoint::class));
                return;
            case GPXReader::ROUTE_END:
                $this->endRoute();
                return;
            case GPXReader::TRACK_START:
                $this->startTrack($this->eventModel($event, Track::class));
                return;
            case GPXReader::TRACK_SEGMENT_START:
                $this->startSegment();
                return;
            case GPXReader::TRACK_POINT:
                $this->writeTrackPoint($this->eventModel($event, TrackPoint::class));
                return;
            case GPXReader::TRACK_SEGMENT_END:
                $this->endSegment($this->eventModel($event, TrackSegment::class));
                return;
            case GPXReader::TRACK_END:
                $this->endTrack();
                return;
            case GPXReader::DOCUMENT_END:
                $document = $this->eventModel($event, Document::class);
                if (!$document->getExtensions()->isEmpty()) {
                    $this->writeExtensions($document->getExtensions());
                }
                return;
            default:
                throw new RuntimeException(sprintf('Unknown GPX stream event "%s".', $name));
        }
    }

    /**
     * Closes the gpx element, flushes and releases the writer. Returns the
     * written XML for startString(), or null for start().
     */
    public function end(): ?string
    {
        $writer = $this->requireWriter();
        $output = null;
        if ($this->stage !== self::STAGE_ENDED) {
            if ($this->depth !== 1) {
                throw new LogicException('The GPX document has unclosed elements.');
            }
            $writer->endElement();
            if (!$writer->endDocument()) {
                $this->writer = null;
                throw new RuntimeException('Unable to finish the GPX document.');
            }
            $this->stage = self::STAGE_ENDED;
        }

        if ($this->memory) {
            $output = $writer->outputMemory(true);
            $this->writer = null;
        } else {
            $writer->flush();
            $this->writer = null;
            $this->commitFile();
        }

        return $output;
    }

    public function writeMetadata(Metadata $metadata): void
    {
        $this->enterStage(self::STAGE_METADATA);
        $this->writeMetadataElement($metadata);
    }

    public function writeWaypoint(Waypoint $waypoint): void
    {
        $this->enterStage(self::STAGE_WAYPOINTS);
        $this->writePoint('wpt', $waypoint);
    }

    /**
     * Opens a route element and writes its header fields and extensions; route
     * points follow via writeRoutePoint() and endRoute() closes it.
     */
    public function startRoute(Route $route): void
    {
        $this->enterStage(self::STAGE_ROUTES);
        if ($this->depth !== 1) {
            throw new LogicException('A route cannot start inside another route or track.');
        }
        $writer = $this->requireWriter();
        $writer->startElement('rte');
        $this->depth = 2;
        $this->writePathFields($route);
    }

    public function writeRoutePoint(RoutePoint $point): void
    {
        $this->requireStage(self::STAGE_ROUTES);
        if ($this->depth !== 2) {
            throw new LogicException('A route point requires an open route element.');
        }
        $this->writePoint('rtept', $point);
    }

    public function endRoute(): void
    {
        $this->requireStage(self::STAGE_ROUTES);
        if ($this->depth !== 2) {
            throw new LogicException('There is no open route element to close.');
        }
        $this->requireWriter()->endElement();
        $this->depth = 1;
    }

    /**
     * Opens a track element and writes its header fields and extensions;
     * segments follow via startSegment() and endTrack() closes the track.
     */
    public function startTrack(Track $track): void
    {
        $this->enterStage(self::STAGE_TRACKS);
        if ($this->depth !== 1) {
            throw new LogicException('A track cannot start inside another route or track.');
        }
        $writer = $this->requireWriter();
        $writer->startElement('trk');
        $this->depth = 2;
        $this->writePathFields($track);
    }

    public function startSegment(): void
    {
        $this->requireStage(self::STAGE_TRACKS);
        if ($this->depth !== 2) {
            throw new LogicException('A track segment requires an open track element.');
        }
        $this->requireWriter()->startElement('trkseg');
        $this->depth = 3;
    }

    public function writeTrackPoint(TrackPoint $point): void
    {
        $this->requireStage(self::STAGE_TRACKS);
        if ($this->depth !== 3) {
            throw new LogicException('A track point requires an open track segment.');
        }
        $this->writePoint('trkpt', $point);
    }

    /**
     * Writes the segment extensions, when a segment object is given, and
     * closes the trkseg element.
     */
    public function endSegment(?TrackSegment $segment = null): void
    {
        $this->requireStage(self::STAGE_TRACKS);
        if ($this->depth !== 3) {
            throw new LogicException('There is no open track segment to close.');
        }
        $writer = $this->requireWriter();
        if ($segment !== null) {
            $this->writeExtensionsElement($segment->getExtensions());
        }
        $writer->endElement();
        $this->depth = 2;
    }

    public function endTrack(): void
    {
        $this->requireStage(self::STAGE_TRACKS);
        if ($this->depth !== 2) {
            throw new LogicException('There is no open track element to close.');
        }
        $this->requireWriter()->endElement();
        $this->depth = 1;
    }

    /**
     * Writes root-level extensions, which must come after all other document
     * content and may appear only once.
     */
    public function writeExtensions(ExtensionBag $extensions): void
    {
        $this->enterStage(self::STAGE_EXTENSIONS);
        if ($this->depth !== 1) {
            throw new LogicException('Root extensions require the document to be at top level.');
        }
        if ($this->rootExtensionsWritten) {
            throw new LogicException('Root extensions have already been written.');
        }
        $this->rootExtensionsWritten = true;
        $this->writeExtensionsElement($extensions);
    }

    private function openFile(string $path, Document $document): void
    {
        $this->assertIdle();
        $this->validateDocument($document);
        $this->openFilePath($path, $document->getCreator());
    }

    /**
     * Opens a sibling temporary file for the destination path. The file is
     * renamed over the destination by end(), so a failed write never
     * truncates an existing GPX file.
     */
    private function openFilePath(string $path, ?string $creator): void
    {
        $temporary = $path . '.tmp.' . uniqid('', true);
        $writer = new \XMLWriter();
        if (!@$writer->openURI($temporary)) {
            throw new RuntimeException(sprintf('Unable to write GPX file "%s".', $path));
        }
        $this->writer = $writer;
        $this->memory = false;
        $this->targetPath = $path;
        $this->temporaryPath = $temporary;
        $this->startGpx($creator);
    }

    private function commitFile(): void
    {
        $temporary = $this->temporaryPath;
        $target = $this->targetPath;
        $this->temporaryPath = null;
        $this->targetPath = null;
        if ($temporary === null || $target === null) {
            return;
        }
        if (!@rename($temporary, $target)) {
            @unlink($temporary);
            throw new RuntimeException(sprintf('Unable to replace GPX file "%s".', $target));
        }
    }

    private function openMemory(Document $document): void
    {
        $this->assertIdle();
        $this->validateDocument($document);
        $writer = new \XMLWriter();
        $writer->openMemory();
        $this->writer = $writer;
        $this->memory = true;
        $this->startGpx($document->getCreator());
    }

    /**
     * Validates everything that can fail before the writer is marked open, so
     * a rejected document leaves the instance reusable.
     */
    private function validateDocument(Document $document): void
    {
        if ($this->defaultString($document->getVersion(), '1.1') !== '1.1') {
            throw new InvalidArgumentException('Only GPX version 1.1 can be written.');
        }
        $this->assertValidString($document->getCreator(), 'creator');
    }

    private function startGpx(?string $creator): void
    {
        $this->tree = new XmlTreeWriter(self::KNOWN_PREFIXES);
        $this->stage = self::STAGE_START;
        $this->depth = 0;
        $this->rootExtensionsWritten = false;

        $writer = $this->requireWriter();
        $this->assertValidString($creator, 'creator');
        $creator = $this->defaultString($creator, 'Geo');

        $writer->setIndent(true);
        $writer->setIndentString('  ');
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('gpx');
        $writer->writeAttribute('version', '1.1');
        $writer->writeAttribute('creator', $creator);
        $writer->writeAttribute('xmlns', self::NS);
        $this->depth = 1;
    }

    private function writeDocumentBody(Document $document): void
    {
        if ($document->getMetadata() !== null) {
            $this->writeMetadata($document->getMetadata());
        }

        $waypoints = [];
        $routes = [];
        $tracks = [];
        /** @var array<string, array{track: Track, segments: array<int, TrackSegment>}> $trackGroups */
        $trackGroups = [];
        /** @var list<string> $groupOrder */
        $groupOrder = [];
        foreach ($document->getFeatures() as $feature) {
            if ($feature instanceof Waypoint) {
                $waypoints[] = $feature;
            } elseif ($feature instanceof Route) {
                $routes[] = $feature;
            } elseif ($feature instanceof Track) {
                $tracks[] = $feature;
            } else {
                $this->mapPlainFeature($feature, $waypoints, $routes, $tracks, $trackGroups, $groupOrder);
            }
        }

        if ($document->getGeometry() !== null) {
            $this->mapPlainGeometry(
                $document->getGeometry(),
                new \stdClass(),
                null,
                0,
                $waypoints,
                $routes,
                $tracks,
                $trackGroups,
                $groupOrder
            );
        }

        foreach ($groupOrder as $key) {
            $segments = $trackGroups[$key]['segments'];
            ksort($segments);
            foreach ($segments as $segment) {
                $trackGroups[$key]['track']->addSegment($segment);
            }
        }

        foreach ($waypoints as $waypoint) {
            $this->writeWaypoint($waypoint);
        }
        foreach ($routes as $route) {
            $this->startRoute($route);
            foreach ($route->getPoints() as $point) {
                $this->writeRoutePoint($point);
            }
            $this->endRoute();
        }
        foreach ($tracks as $track) {
            $this->startTrack($track);
            foreach ($track->getSegments() as $segment) {
                $this->startSegment();
                foreach ($segment->getPoints() as $point) {
                    $this->writeTrackPoint($point);
                }
                $this->endSegment($segment);
            }
            $this->endTrack();
        }
        $this->writeExtensions($document->getExtensions());
    }

    /**
     * Maps a GeoJSON feature into GPX waypoints, routes and tracks. Polygons
     * and null geometries are skipped because GPX has no equivalent.
     *
     * @param list<Waypoint> $waypoints
     * @param list<Route> $routes
     * @param list<Track> $tracks
     * @param array<string, array{track: Track, segments: array<int, TrackSegment>}> $trackGroups
     * @param list<string> $groupOrder
     */
    private function mapPlainFeature(
        FeatureInterface $feature,
        array &$waypoints,
        array &$routes,
        array &$tracks,
        array &$trackGroups,
        array &$groupOrder
    ): void {
        $geometry = $feature->getGeometry();
        if ($geometry === null) {
            return;
        }
        $properties = $feature->getProperties() ?? new \stdClass();

        $this->mapPlainGeometry(
            $geometry,
            $properties,
            $this->coordTimesForGeometry($properties, $geometry),
            0,
            $waypoints,
            $routes,
            $tracks,
            $trackGroups,
            $groupOrder
        );
    }

    /**
     * @param list<string|null>|null $times flat times for this geometry
     * @param list<Waypoint> $waypoints
     * @param list<Route> $routes
     * @param list<Track> $tracks
     * @param array<string, array{track: Track, segments: array<int, TrackSegment>}> $trackGroups
     * @param list<string> $groupOrder
     */
    private function mapPlainGeometry(
        Geometry $geometry,
        \stdClass $properties,
        ?array $times,
        int $part,
        array &$waypoints,
        array &$routes,
        array &$tracks,
        array &$trackGroups,
        array &$groupOrder
    ): void {
        $type = $this->stringProperty($properties, 'gpxType');

        if ($geometry instanceof GeometryCollection) {
            $offset = 0;
            foreach ($geometry->getGeometries() as $index => $child) {
                $count = $this->geometryPositionCount($child);
                $childTimes = $times === null ? null : array_slice($times, $offset, $count);
                $this->mapPlainGeometry(
                    $child,
                    $properties,
                    $childTimes,
                    $part + $index,
                    $waypoints,
                    $routes,
                    $tracks,
                    $trackGroups,
                    $groupOrder
                );
                $offset += $count;
            }

            return;
        }

        if ($geometry instanceof GeometryPoint) {
            $position = $geometry->getPosition();
            if ($position === null) {
                return;
            }
            $time = $this->mappedTime($properties, $times, 0);
            if ($type === 'route') {
                $route = $this->routeFromPositions([$position], [$time]);
                $this->applyPathProperties($route, $properties);
                $routes[] = $route;

                return;
            }
            if ($type === 'track') {
                $this->appendTrackSegment(
                    $properties,
                    [$position],
                    [$time],
                    null,
                    $tracks,
                    $trackGroups,
                    $groupOrder
                );

                return;
            }

            $waypoints[] = $this->waypointFromPosition($position, $properties, $time);

            return;
        }

        if ($geometry instanceof MultiPoint) {
            foreach ($geometry->getPositions() as $index => $position) {
                $time = $this->mappedTime($properties, $times, $index);
                if ($type === 'route') {
                    $route = $this->routeFromPositions([$position], [$time]);
                    $this->applyPathProperties($route, $properties);
                    $routes[] = $route;
                } else {
                    $waypoints[] = $this->waypointFromPosition($position, $properties, $time);
                }
            }

            return;
        }

        if ($geometry instanceof LineString) {
            $positions = $geometry->getPositions();
            $lineTimes = $times ?? array_fill(0, count($positions), null);
            if ($type === 'route') {
                $route = $this->routeFromPositions($positions, $lineTimes);
                $this->applyPathProperties($route, $properties);
                $routes[] = $route;

                return;
            }

            $this->appendTrackSegment(
                $properties,
                $positions,
                $lineTimes,
                $part,
                $tracks,
                $trackGroups,
                $groupOrder
            );

            return;
        }

        if ($geometry instanceof MultiLineString) {
            $lines = $geometry->getLineStrings();
            $allPositions = [];
            $allTimes = [];
            $offset = 0;
            foreach ($lines as $line) {
                $linePositions = $line->getPositions();
                $lineCount = count($linePositions);
                $allPositions = array_merge($allPositions, $linePositions);
                $allTimes = array_merge(
                    $allTimes,
                    $times === null
                        ? array_fill(0, $lineCount, null)
                        : array_slice($times, $offset, $lineCount)
                );
                $offset += $lineCount;
            }

            if ($type === 'route') {
                $route = $this->routeFromPositions($allPositions, $allTimes);
                $this->applyPathProperties($route, $properties);
                $routes[] = $route;

                return;
            }

            $offset = 0;
            $track = null;
            foreach ($lines as $index => $line) {
                $positions = $line->getPositions();
                $lineCount = count($positions);
                $track = $this->appendTrackSegment(
                    $properties,
                    $positions,
                    $times === null
                        ? array_fill(0, $lineCount, null)
                        : array_slice($times, $offset, $lineCount),
                    $part + $index,
                    $tracks,
                    $trackGroups,
                    $groupOrder,
                    $track
                );
                $offset += $lineCount;
            }

            return;
        }

        // Polygons have no GPX representation.
        if ($geometry instanceof Polygon || $geometry instanceof MultiPolygon) {
            return;
        }
    }

    /**
     * @param list<string|null>|null $times
     */
    private function mappedTime(\stdClass $properties, ?array $times, int $index): ?string
    {
        if ($times !== null) {
            return $times[$index] ?? null;
        }

        return $this->stringProperty($properties, 'time');
    }

    /**
     * @param list<Position> $positions
     * @param list<string|null> $times
     */
    private function routeFromPositions(array $positions, array $times): Route
    {
        $route = new Route();
        foreach ($positions as $index => $position) {
            $point = new RoutePoint($position);
            $time = $times[$index] ?? null;
            if ($time !== null) {
                $point->setTimeString($time);
            }
            $route->addPoint($point);
        }

        return $route;
    }

    private function waypointFromPosition(Position $position, \stdClass $properties, ?string $time): Waypoint
    {
        $waypoint = new Waypoint($position);
        $this->applyPointProperties($waypoint, $properties);
        if ($time !== null) {
            $waypoint->setTimeString($time);
        }

        return $waypoint;
    }

    /**
     * Adds a line as a track segment. Features that share gpxTrack are merged
     * into one track ordered by gpxSegment.
     *
     * @param list<Position> $positions
     * @param list<string|null> $times
     * @param list<Track> $tracks
     * @param array<string, array{track: Track, segments: array<int, TrackSegment>}> $trackGroups
     * @param list<string> $groupOrder
     */
    private function appendTrackSegment(
        \stdClass $properties,
        array $positions,
        array $times,
        ?int $part,
        array &$tracks,
        array &$trackGroups,
        array &$groupOrder,
        ?Track $track = null
    ): ?Track {
        $segment = new TrackSegment();
        foreach ($positions as $index => $position) {
            $point = new TrackPoint($position);
            $time = $times[$index] ?? null;
            if ($time !== null) {
                $point->setTimeString($time);
            }
            $segment->addPoint($point);
        }

        $groupName = $this->stringProperty($properties, 'gpxTrack');
        if ($groupName === null || $groupName === '') {
            if ($track === null) {
                $track = new Track();
                $this->applyPathProperties($track, $properties);
                $tracks[] = $track;
            }
            $track->addSegment($segment);

            return $track;
        }

        if (!array_key_exists($groupName, $trackGroups)) {
            $track = new Track();
            $this->applyPathProperties($track, $properties);
            if ($track->getName() === null && preg_match('/^track-\d+$/', $groupName) !== 1) {
                $track->setName($groupName);
            }
            $trackGroups[$groupName] = ['track' => $track, 'segments' => []];
            $groupOrder[] = $groupName;
            $tracks[] = $track;
        }

        $index = $this->integerProperty($properties, 'gpxSegment') ?? $part ?? 0;
        $segments = &$trackGroups[$groupName]['segments'];
        while (array_key_exists($index, $segments)) {
            $index++;
        }
        $segments[$index] = $segment;

        return null;
    }

    private function applyPathProperties(Path $path, \stdClass $properties): void
    {
        $name = $this->stringProperty($properties, 'name');
        if ($name !== null) {
            $path->setName($name);
        }
        $comment = $this->stringProperty($properties, 'cmt');
        if ($comment !== null) {
            $path->setComment($comment);
        }
        $description = $this->stringProperty($properties, 'desc')
            ?? $this->stringProperty($properties, 'description');
        if ($description !== null) {
            $path->setDescription($description);
        }
        $source = $this->stringProperty($properties, 'src');
        if ($source !== null) {
            $path->setSource($source);
        }
        $number = $this->integerProperty($properties, 'number');
        if ($number !== null) {
            $path->setNumber($number);
        }
        $type = $this->stringProperty($properties, 'type');
        if ($type !== null) {
            $path->setType($type);
        }
        $this->applyLinks($path, $properties);
    }

    private function applyPointProperties(Point $point, \stdClass $properties): void
    {
        $name = $this->stringProperty($properties, 'name');
        if ($name !== null) {
            $point->setName($name);
        }
        $comment = $this->stringProperty($properties, 'cmt');
        if ($comment !== null) {
            $point->setComment($comment);
        }
        $description = $this->stringProperty($properties, 'desc')
            ?? $this->stringProperty($properties, 'description');
        if ($description !== null) {
            $point->setDescription($description);
        }
        $source = $this->stringProperty($properties, 'src');
        if ($source !== null) {
            $point->setSource($source);
        }
        $symbol = $this->stringProperty($properties, 'sym');
        if ($symbol !== null) {
            $point->setSymbol($symbol);
        }
        $type = $this->stringProperty($properties, 'type');
        if ($type !== null) {
            $point->setType($type);
        }
        $this->applyLinks($point, $properties);
    }

    private function applyLinks(Path|Point $target, \stdClass $properties): void
    {
        if (!property_exists($properties, 'links') || !is_array($properties->links)) {
            return;
        }
        foreach ($properties->links as $link) {
            if (!is_array($link) || !isset($link['href']) || !is_string($link['href'])) {
                continue;
            }
            $text = isset($link['text']) && is_string($link['text']) ? $link['text'] : null;
            $type = isset($link['type']) && is_string($link['type']) ? $link['type'] : null;
            $target->addLink(new Link($link['href'], $text, $type));
        }
    }

    /**
     * @return list<string|null>|null
     */
    private function coordTimesForGeometry(\stdClass $properties, Geometry $geometry): ?array
    {
        if (!property_exists($properties, 'coordTimes')) {
            return null;
        }
        $value = $properties->coordTimes;
        if (!is_array($value)) {
            throw new InvalidArgumentException('GeoJSON coordTimes must be an array.');
        }

        return $this->flattenCoordTimes($value, $geometry);
    }

    /**
     * @param array<int|string, mixed> $value
     * @return list<string|null>
     */
    private function flattenCoordTimes(array $value, Geometry $geometry): array
    {
        $expected = $this->geometryPositionCount($geometry);
        $nested = $this->isNestedCoordTimes($value);

        if ($geometry instanceof GeometryCollection) {
            $children = $geometry->getGeometries();
            if ($nested) {
                if (count($value) !== count($children)) {
                    throw new InvalidArgumentException(sprintf(
                        'GeoJSON coordTimes has %d entries but the geometry has %d parts.',
                        count($value),
                        count($children)
                    ));
                }
                $times = [];
                foreach ($children as $index => $child) {
                    $childValue = $value[$index] ?? null;
                    if ($childValue !== null && !is_array($childValue)) {
                        throw new InvalidArgumentException(
                            'GeoJSON nested coordTimes entries must be arrays or null.'
                        );
                    }
                    $times = array_merge(
                        $times,
                        $childValue === null
                            ? array_fill(0, $this->geometryPositionCount($child), null)
                            : $this->flattenCoordTimes($childValue, $child)
                    );
                }

                return $times;
            }

            $this->assertCoordTimeCount($value, $expected);
            $times = [];
            $offset = 0;
            foreach ($children as $child) {
                $count = $this->geometryPositionCount($child);
                $times = array_merge($times, array_slice($value, $offset, $count));
                $offset += $count;
            }

            return $this->validatedTimes($times);
        }

        if ($geometry instanceof MultiLineString) {
            $lines = $geometry->getLineStrings();
            if ($nested) {
                if (count($value) !== count($lines)) {
                    throw new InvalidArgumentException(sprintf(
                        'GeoJSON coordTimes has %d entries but the geometry has %d lines.',
                        count($value),
                        count($lines)
                    ));
                }
                $times = [];
                foreach ($lines as $index => $line) {
                    $lineValue = $value[$index] ?? null;
                    if ($lineValue !== null && !is_array($lineValue)) {
                        throw new InvalidArgumentException(
                            'GeoJSON nested coordTimes entries must be arrays or null.'
                        );
                    }
                    $times = array_merge(
                        $times,
                        $lineValue === null
                            ? array_fill(0, count($line->getPositions()), null)
                            : $this->flattenCoordTimes($lineValue, $line)
                    );
                }

                return $times;
            }
        } elseif ($nested) {
            throw new InvalidArgumentException('GeoJSON coordTimes is nested for a single-part geometry.');
        }

        $this->assertCoordTimeCount($value, $expected);

        return $this->validatedTimes(array_values($value));
    }

    /**
     * @param array<int|string, mixed> $value
     */
    private function assertCoordTimeCount(array $value, int $expected): void
    {
        if (count($value) !== $expected) {
            throw new InvalidArgumentException(sprintf(
                'GeoJSON coordTimes has %d entries but the geometry has %d positions.',
                count($value),
                $expected
            ));
        }
    }

    /**
     * @param array<int|string, mixed> $value
     */
    private function isNestedCoordTimes(array $value): bool
    {
        foreach ($value as $entry) {
            if (is_array($entry)) {
                return true;
            }
            if ($entry !== null) {
                return false;
            }
        }

        return false;
    }

    /**
     * @param array<int|string, mixed> $value
     * @return list<string|null>
     */
    private function validatedTimes(array $value): array
    {
        $times = [];
        foreach ($value as $time) {
            if ($time !== null && !is_string($time)) {
                throw new InvalidArgumentException('GeoJSON coordTimes entries must be strings or null.');
            }
            $times[] = $time;
        }

        return $times;
    }

    private function geometryPositionCount(Geometry $geometry): int
    {
        if ($geometry instanceof GeometryPoint) {
            return $geometry->getPosition() === null ? 0 : 1;
        }
        if ($geometry instanceof MultiPoint || $geometry instanceof LineString) {
            return count($geometry->getPositions());
        }
        if ($geometry instanceof MultiLineString) {
            $count = 0;
            foreach ($geometry->getLineStrings() as $line) {
                $count += count($line->getPositions());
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

    private function stringProperty(\stdClass $properties, string $name): ?string
    {
        if (!property_exists($properties, $name)) {
            return null;
        }

        return is_string($properties->{$name}) ? $properties->{$name} : null;
    }

    private function integerProperty(\stdClass $properties, string $name): ?int
    {
        if (!property_exists($properties, $name)) {
            return null;
        }
        $value = $properties->{$name};
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }
        if (is_float($value) && is_finite($value) && floor($value) === $value) {
            return (int) $value;
        }

        return null;
    }

    private function writeMetadataElement(Metadata $metadata): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('metadata');
        $this->writeText('name', $metadata->getName());
        $this->writeText('desc', $metadata->getDescription());
        if ($metadata->getAuthor() !== null) {
            $this->writePerson($metadata->getAuthor());
        }
        if ($metadata->getCopyright() !== null) {
            $this->writeCopyright($metadata->getCopyright());
        }
        foreach ($metadata->getLinks() as $link) {
            $this->writeLink($link);
        }
        $this->writeTime('time', $metadata->getTime(), $metadata->getTimeString());
        $this->writeText('keywords', $metadata->getKeywords());
        if ($metadata->getBounds() !== null) {
            $this->writeBounds($metadata->getBounds());
        }
        $this->writeExtensionsElement($metadata->getExtensions());
        $writer->endElement();
    }

    private function writePerson(Person $person): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('author');
        $this->writeText('name', $person->getName());
        if (($person->getEmailId() === null) !== ($person->getEmailDomain() === null)) {
            throw new InvalidArgumentException('A GPX email requires both id and domain.');
        }
        if ($person->getEmailId() !== null && $person->getEmailDomain() !== null) {
            $this->assertValidString($person->getEmailId(), 'author email id');
            $this->assertValidString($person->getEmailDomain(), 'author email domain');
            $writer->startElement('email');
            $writer->writeAttribute('id', $person->getEmailId());
            $writer->writeAttribute('domain', $person->getEmailDomain());
            $writer->endElement();
        }
        if (count($person->getLinks()) > 1) {
            throw new InvalidArgumentException('A GPX author may have only one link.');
        }
        foreach ($person->getLinks() as $link) {
            $this->writeLink($link);
        }
        $writer->endElement();
    }

    private function writeCopyright(Copyright $copyright): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('copyright');
        $this->assertValidString($copyright->getAuthor(), 'copyright author');
        $writer->writeAttribute('author', $copyright->getAuthor());
        $this->writeText('year', $copyright->getYear());
        $this->writeText('license', $copyright->getLicense());
        $writer->endElement();
    }

    private function writeLink(Link $link): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('link');
        $this->assertValidString($link->getHref(), 'link href');
        $writer->writeAttribute('href', $link->getHref());
        $this->writeText('text', $link->getText());
        $this->writeText('type', $link->getType());
        $writer->endElement();
    }

    private function writeBounds(Bounds $bounds): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('bounds');
        $this->assertGpxLongitude($bounds->getMinLongitude());
        $this->assertGpxLongitude($bounds->getMaxLongitude());
        $writer->writeAttribute('minlat', $this->number($bounds->getMinLatitude()));
        $writer->writeAttribute('minlon', $this->number($bounds->getMinLongitude()));
        $writer->writeAttribute('maxlat', $this->number($bounds->getMaxLatitude()));
        $writer->writeAttribute('maxlon', $this->number($bounds->getMaxLongitude()));
        $writer->endElement();
    }

    private function writePoint(string $element, Point $point): void
    {
        $position = $point->getPosition();
        $this->assertGpxLongitude($position->getLongitude());

        $writer = $this->requireWriter();
        $writer->startElement($element);
        $writer->writeAttribute('lat', $this->number($position->getLatitude()));
        $writer->writeAttribute('lon', $this->number($position->getLongitude()));

        $altitude = $position->getAltitude();
        if ($altitude !== null) {
            $writer->writeElement('ele', $this->number($altitude));
        }
        $this->writeTime('time', $point->getTime(), $point->getTimeString());
        $this->writeNumberElement('magvar', $point->getMagneticVariation());
        $this->writeNumberElement('geoidheight', $point->getGeoidHeight());
        $this->writeText('name', $point->getName());
        $this->writeText('cmt', $point->getComment());
        $this->writeText('desc', $point->getDescription());
        $this->writeText('src', $point->getSource());
        foreach ($point->getLinks() as $link) {
            $this->writeLink($link);
        }
        $this->writeText('sym', $point->getSymbol());
        $this->writeText('type', $point->getType());
        $this->writeText('fix', $point->getFix());
        if ($point->getSatellites() !== null) {
            $writer->writeElement('sat', (string) $point->getSatellites());
        }
        $this->writeNumberElement('hdop', $point->getHdop());
        $this->writeNumberElement('vdop', $point->getVdop());
        $this->writeNumberElement('pdop', $point->getPdop());
        $this->writeNumberElement('ageofdgpsdata', $point->getAgeOfDgpsData());
        if ($point->getDgpsStationId() !== null) {
            $writer->writeElement('dgpsid', (string) $point->getDgpsStationId());
        }
        $this->writeExtensionsElement($point->getExtensions());

        $writer->endElement();
    }

    private function writePathFields(Path $path): void
    {
        $this->writeText('name', $path->getName());
        $this->writeText('cmt', $path->getComment());
        $this->writeText('desc', $path->getDescription());
        $this->writeText('src', $path->getSource());
        foreach ($path->getLinks() as $link) {
            $this->writeLink($link);
        }
        if ($path->getNumber() !== null) {
            $this->requireWriter()->writeElement('number', (string) $path->getNumber());
        }
        $this->writeText('type', $path->getType());
        $this->writeExtensionsElement($path->getExtensions());
    }

    private function writeExtensionsElement(ExtensionBag $extensions): void
    {
        $this->requireTree()->writeBag(
            $this->requireWriter(),
            $extensions,
            'extensions',
            ['' => self::NS],
            'GPX extension'
        );
    }

    private function requireTree(): XmlTreeWriter
    {
        if ($this->tree === null) {
            $this->tree = new XmlTreeWriter(self::KNOWN_PREFIXES);
        }

        return $this->tree;
    }

    private function writeText(string $element, ?string $value): void
    {
        if ($value === null) {
            return;
        }
        $this->assertValidString($value, $element);
        $this->requireWriter()->writeElement($element, $value);
    }

    private function assertValidString(?string $value, string $field): void
    {
        if ($value === null) {
            return;
        }
        if (preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('GPX field "%s" must be valid UTF-8.', $field));
        }
        if (preg_match('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', $value) === 1) {
            throw new InvalidArgumentException(sprintf('GPX field "%s" contains invalid XML characters.', $field));
        }
    }

    private function assertGpxLongitude(float $longitude): void
    {
        if ($longitude < -180.0 || $longitude >= 180.0) {
            throw new InvalidArgumentException('GPX longitudes must be in the range [-180, 180) degrees.');
        }
    }

    private function writeTime(
        string $element,
        ?\DateTimeImmutable $time,
        ?string $original = null
    ): void {
        if ($original !== null) {
            TimeString::assert($original);
            $this->assertValidString($original, $element);
            $this->requireWriter()->writeElement($element, $original);

            return;
        }
        if ($time === null) {
            return;
        }
        $value = $this->formatTime($time);
        $this->assertValidString($value, $element);
        $this->requireWriter()->writeElement($element, $value);
    }

    private function writeNumberElement(string $element, ?float $value): void
    {
        if ($value === null) {
            return;
        }
        $this->requireWriter()->writeElement($element, $this->number($value));
    }

    private function formatTime(\DateTimeImmutable $time): string
    {
        $utc = $time->setTimezone(new \DateTimeZone('UTC'));
        $microseconds = (int) $utc->format('u');
        if ($microseconds === 0) {
            return $utc->format('Y-m-d\TH:i:s\Z');
        }

        $fraction = rtrim($utc->format('u'), '0');

        return $utc->format('Y-m-d\TH:i:s') . '.' . $fraction . 'Z';
    }

    private function number(float $value): string
    {
        if (!is_finite($value)) {
            throw new InvalidArgumentException('GPX numeric values must be finite.');
        }
        if ($value === 0.0) {
            return '0';
        }

        // json_encode emits the shortest decimal that round-trips to the same
        // float, without the binary artefacts of a fixed precision sprintf.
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
        if ($formatted === '-0' || $formatted === '') {
            return '0';
        }

        return $formatted;
    }

    private function defaultString(?string $value, string $default): string
    {
        $value = trim((string) $value);

        return $value === '' ? $default : $value;
    }

    private function assertIdle(): void
    {
        if ($this->writer !== null) {
            throw new LogicException('The GPX writer already has an open document.');
        }
    }

    private function enterStage(int $stage): void
    {
        $this->requireWriter();
        if ($stage === self::STAGE_METADATA && $this->stage !== self::STAGE_START) {
            throw new LogicException('GPX metadata must be written before other content.');
        }
        if ($this->stage > $stage) {
            throw new LogicException('The GPX content is written out of schema order.');
        }
        $this->stage = $stage;
    }

    private function requireStage(int $stage): void
    {
        $this->requireWriter();
        if ($this->stage !== $stage) {
            throw new LogicException('This operation is not valid at the current document position.');
        }
    }

    private function requireWriter(): \XMLWriter
    {
        if ($this->writer === null) {
            throw new LogicException('The GPX writer has no open document; call start() first.');
        }
        if ($this->stage === self::STAGE_ENDED) {
            throw new LogicException('The GPX document is already closed.');
        }

        return $this->writer;
    }

    /**
     * @template TModel of object
     * @param array{event: string, value: mixed} $event
     * @param class-string<TModel> $class
     * @return TModel
     */
    private function eventModel(array $event, string $class): object
    {
        $value = $event['value'];
        if (!$value instanceof $class) {
            throw new RuntimeException(sprintf(
                'GPX stream event "%s" must carry a %s value.',
                $event['event'],
                $class
            ));
        }

        return $value;
    }

    /**
     * Releases a partially written document so the instance can be reused
     * after a validation or write failure.
     */
    private function abort(): void
    {
        if ($this->writer !== null) {
            if ($this->memory) {
                $this->writer->outputMemory(true);
            } else {
                $this->writer->flush();
            }
            $this->writer = null;
        }
        if ($this->temporaryPath !== null && @is_file($this->temporaryPath)) {
            @unlink($this->temporaryPath);
        }
        $this->temporaryPath = null;
        $this->targetPath = null;
        $this->tree = null;
        $this->stage = self::STAGE_START;
        $this->depth = 0;
        $this->rootExtensionsWritten = false;
    }
}
