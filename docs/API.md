# Library API

`GeoData\ReaderInterface` and `GeoData\WriterInterface` define the common shape:

```php
interface ReaderInterface {
    public function readFile(string $path): Document;
    public function readString(string $contents): Document;
}

interface WriterInterface {
    public function writeFile(Document $document, string $path): void;
    public function writeString(Document $document): string;
}
```

| Format | Classes | Notes |
|---|---|---|
| GPX 1.1 | `GeoData\GPX\GPXReader`, `GPXWriter` | also `stream()` and incremental writing |
| GeoJSON | `GeoData\GeoJSON\GeoJSONReader`, `GeoJSONWriter` | geometry, Feature and FeatureCollection roots |
| KML 2.2/2.3 | `GeoData\KML\KMLReader`, `KMLWriter` | needs `Document::getKml()` |
| KMZ | `GeoData\KMZ\KMZReader`, `KMZWriter` | needs `ext-zip`, lazy resources |

Every format ships exactly one reader and one writer; there are no other
classes per format and no cross-format conversion.

All errors come from `GeoData\Exception` and implement the `GeoDataException`
interface. `ParseException` (malformed input) and `ConvergenceException` extend
the library `RuntimeException`; `InvalidArgumentException`, `LogicException` and
`RuntimeException` extend their SPL counterparts, so catching either the
library class or the SPL one works. Nothing is fetched from the network and
DTDs are rejected.

```php
use GeoData\GeoJSON\GeoJSONReader;
use GeoData\GeoJSON\GeoJSONWriter;

$document = (new GeoJSONReader())->readFile('cities.geojson');
$json = (new GeoJSONWriter())->writeString($document);
```

## Common tasks

Runnable versions live in `examples/`; the `read-*`, `create-*` and
`track-length` scripts take no arguments and print what they found.

### Read

Only the class changes between formats; the document is the same type:

```php
use GeoData\GeoJSON\GeoJSONReader;
use GeoData\GPX\GPXReader;
use GeoData\KML\KMLReader;
use GeoData\KMZ\KMZReader;

$gpx = (new GPXReader())->readFile('ride.gpx');
$geojson = (new GeoJSONReader())->readFile('cities.geojson');
$kml = (new KMLReader())->readFile('waypoints.kml');
$kmz = (new KMZReader())->readFile('map.kmz');
```

GPS objects are `getWaypoints()`, `getRoutes()` and `getTracks()`; GeoJSON data
is `getFeatures()`; KML features are below `getKml()`.

### Write

```php
use GeoData\GPX\GPXWriter;

(new GPXWriter())->writeFile($gpx, 'copy.gpx');
$xml = (new GPXWriter())->writeString($gpx);
```

### Build from scratch

`Position` is longitude, latitude, optional altitude; every list is added to
one item at a time:

```php
use GeoData\Model\Document;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\GPS\TrackSegment;
use GeoData\Model\Geometry\Position;

$document = new Document();
$document->setCreator('my-app');

$track = new Track();
$track->setName('Morning ride');
$segment = new TrackSegment();
$segment->addPoint(new TrackPoint(new Position(19.9372, 50.0614, 205.0)));
$track->addSegment($segment);
$document->addTrack($track);
```

A GeoJSON document is the same container with typed features:

```php
use GeoData\Model\Feature;
use GeoData\Model\Geometry\Point;

$document->addFeature(new Feature(new Point(new Position(19.9372, 50.0614)), (object) ['name' => 'Start']));
```

### Measure

```php
use GeoData\Algorithm\Distance;
use GeoData\Algorithm\Simplify;
use GeoData\Algorithm\Statistics;

$statistics = Statistics::analyze($document);   // counts, lengths, bounds, times, speeds
$metres = Distance::track($track);              // segments summed, never joined
$kept = Simplify::positions($lineString->getPositions(), 10.0);
```

## GPX streaming

Whole-document `readFile()` materializes every point. `stream()` yields array
events with the event name under `event` (one of the `GPXReader` constants) and
the typed model object under `value`, and keeps only the current element in
memory, which is what makes files over 100 MiB practical.

| Event | Value |
|---|---|
| `documentStart` | `Document` with creator and version |
| `metadata` | `Metadata` |
| `waypoint` | `Waypoint` |
| `routeStart` / `routePoint` / `routeEnd` | `Route`, `RoutePoint`, `Route` |
| `trackStart` / `trackSegmentStart` / `trackPoint` / `trackSegmentEnd` / `trackEnd` | `Track`, `TrackSegment`, `TrackPoint`, `TrackSegment`, `Track` |
| `documentEnd` | `Document` with accumulated root extensions |

```php
use GeoData\GPX\GPXReader;

foreach ((new GPXReader())->stream('huge.gpx') as $event) {
    if ($event['event'] === GPXReader::TRACK_POINT) {
        $point = $event['value'];   // GeoData\Model\GPS\TrackPoint
    }
}
```

Writing is incremental too: `start()` (file) or `startString()` (memory), then
the elements in GPX order, then `end()`, which returns the XML for
`startString()` and `null` for `start()`. Calls out of order raise
`Exception\LogicException`.

```php
use GeoData\GPX\GPXWriter;

$writer = new GPXWriter();
$writer->start('out.gpx', 'my-app');
$writer->writeWaypoint($waypoint);
$writer->startTrack($track);
$writer->startSegment();
$writer->writeTrackPoint($point);
$writer->endSegment();
$writer->endTrack();
$writer->end();
```

`apply()` takes one reader event, so copying or filtering a stream needs no
intermediate document:

```php
$writer->start('copy.gpx', 'my-app');
foreach ((new GPXReader())->stream('huge.gpx') as $event) {
    if ($event['event'] !== GPXReader::WAYPOINT) {
        $writer->apply($event);
    }
}
$writer->end();
```

Full-document `GPXWriter::writeFile()` uses the same incremental core, so
output order is identical either way.

## KMZ resources

`KMZReader::readFile()` picks the main KML entry (`doc.kml`, else the first
root-level `.kml`, else the first nested `.kml`), parses it and attaches a
`ResourceRepository` to `KmlRoot::getResources()`. Entries stay in the archive:

```php
use GeoData\KMZ\KMZReader;

$document = (new KMZReader())->readFile('map.kmz');
$resources = $document->getKml()?->getResources();

$name = $resources?->resolve('images/ground.png');  // entry name or null
$image = $name === null ? null : $resources->read($name);
$resources?->close();
```

`names()` lists resources, `has()` checks one, `read()` returns bytes and
`resolve()` maps a relative KML href to an entry name, returning `null` for
external URLs and paths that escape the archive. Call `close()` when finished
with a document read from a file. `readString()` must keep contents in memory,
because its temporary archive cannot outlive the call.

`KMZWriter::writeFile(Document $document, string $path, array $resources = [],
string $mainEntry = 'doc.kml')` stores the KML plus explicit resources, keyed by
the entry names the KML links to. Links are never rewritten. With no explicit
resources, a document read from KMZ copies its original ones. The main entry
name must end in `.kml`.

The reader constructor caps are 128 MiB per entry, 512 MiB total, 4096 entries
and a 200-fold compression ratio.

## Algorithms

All `Algorithm\*` classes are static; distances and tolerances are meters.

| Call | Result |
|---|---|
| `Distance::haversine($a, $b)` | great-circle distance, mean earth radius |
| `Distance::vincenty($a, $b)` | WGS84 ellipsoidal distance, `ConvergenceException` when nearly antipodal |
| `Distance::positions()` / `lineString()` / `route()` / `track()` | path length; `track()` sums segments without joining them |
| `Distance::between($a, $b, 'haversine' \| 'vincenty')` | dispatch by name |
| `Simplify::lineString($line, 10.0)` | Ramer-Douglas-Peucker on a local tangent plane |
| `Simplify::positions()` / `indices()` | kept positions or their indexes |
| `Statistics::analyze($document)` | `StatisticsResult` |
| `CoordinateParser::parse('50°3\'52.74"N 19°56\'41.93"E')` | `Position`, latitude first in the input |
| `CoordinateFormatter::format($position, CoordinateFormatter::DMS)` | `DMS`, `DDM` or `DD` text |

`StatisticsResult` exposes counts, total and per-track/per-segment/per-route
lengths, antimeridian-aware `getBounds()`, start/end/elapsed/moving/stopped
time, minimum/maximum elevation, gain, loss, maximum and average speed.
Simplification works on a local tangent plane, so antimeridian and polar lines
behave.

## Extending the model

Unknown data does not need a model class. Build an `XmlElement` and add it to
the relevant bag; writers emit it with its namespaces:

```php
use GeoData\Model\Extension\XmlElement;

$element = new XmlElement('https://example.com/ext', 'speed', 'ex');
$element->addChild('18.4');
$trackPoint->getExtensions()->add($element);
```

Garmin's common point extension has helpers, so the frequent case needs no
manual XML — see [GPX.md](GPX.md#extensions). Anything the model does cover is
typed: add a property and teach the format reader and writer about it.
