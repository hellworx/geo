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
| GPX 1.1 | `GeoData\GPX\Reader`, `Writer` | also `stream()` and incremental writing |
| GeoJSON | `GeoData\GeoJSON\Reader`, `Writer` | geometry, Feature and FeatureCollection roots |
| KML 2.2/2.3 | `GeoData\KML\Reader`, `Writer` | needs `Document::getKml()` |
| KMZ | `GeoData\KMZ\Reader`, `Writer` | needs `ext-zip`, lazy resources |

Readers throw `Exception\ParseException` (a `GeoDataException`, which extends
`RuntimeException`) for malformed input. Writers throw `InvalidArgumentException`
for invalid model values and `RuntimeException` for I/O problems. Nothing is
fetched from the network and DTDs are rejected.

```php
use GeoData\GeoJSON\Reader;
use GeoData\GeoJSON\Writer;

$document = (new Reader())->readFile('cities.geojson');
$json = (new Writer())->writeString($document);
```

## GPX streaming

Whole-document `readFile()` materializes every point. `stream()` yields
`StreamEvent`s and keeps only the current element in memory, which is what makes
files over 100 MiB practical.

| Event | Value |
|---|---|
| `documentStart` | `Document` with creator and version |
| `metadata` | `Metadata` |
| `waypoint` | `Waypoint` |
| `routeStart` / `routePoint` / `routeEnd` | `Route`, `RoutePoint`, `Route` |
| `trackStart` / `trackSegmentStart` / `trackPoint` / `trackSegmentEnd` / `trackEnd` | `Track`, `TrackSegment`, `TrackPoint`, `TrackSegment`, `Track` |
| `documentEnd` | `Document` with accumulated root extensions |

```php
use GeoData\GPX\Reader;
use GeoData\GPX\StreamEvent;

foreach ((new Reader())->stream('huge.gpx') as $event) {
    if ($event->getName() === StreamEvent::TRACK_POINT) {
        $point = $event->getValue();   // GeoData\Model\GPS\TrackPoint
    }
}
```

Writing is incremental too: `start()` (file) or `startString()` (memory), then
the elements in GPX order, then `end()`, which returns the XML for
`startString()` and `null` for `start()`. Calls out of order raise
`LogicException`.

```php
use GeoData\GPX\Writer;

$writer = new Writer();
$writer->start('out.gpx', 'my-app');
$writer->writeWaypoint($waypoint);
$writer->startTrack($track);
$writer->startSegment();
$writer->writeTrackPoint($point);
$writer->endSegment();
$writer->endTrack();
$writer->end();
```

`newStream()` returns a `StreamWriter` that applies reader events directly, so
copying or filtering a stream needs no intermediate document:

```php
$writer->start('copy.gpx', 'my-app');
$stream = $writer->newStream();
foreach ((new Reader())->stream('huge.gpx') as $event) {
    if ($event->getName() !== StreamEvent::WAYPOINT) {
        $stream->apply($event);
    }
}
$writer->end();
```

Full-document `GPX\Writer::writeFile()` uses the same incremental core, so
output order is identical either way.

## KMZ resources

`KMZ\Reader::readFile()` picks the main KML entry (`doc.kml`, else the first
root-level `.kml`, else the first nested `.kml`), parses it and attaches a
`ResourceRepository` to `KmlRoot::getResources()`. Entries stay in the archive:

```php
use GeoData\KMZ\Reader;

$document = (new Reader())->readFile('map.kmz');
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

`KMZ\Writer::writeFile(Document $document, string $path, array $resources = [],
string $mainEntry = 'doc.kml')` stores the KML plus explicit resources, keyed by
the entry names the KML links to. Links are never rewritten. With no explicit
resources, a document read from KMZ copies its original ones. The main entry
name must end in `.kml`.

The reader constructor caps are 128 MiB per entry, 512 MiB total, 4096 entries
and a 200-fold compression ratio.

## Converting formats

Conversion is explicit and lossy; the library does not guess a mapping during
read or write.

```php
use GeoData\KML\Converter;

$kml = Converter::fromGps($gpx);   // waypoints, routes and tracks -> placemarks
$gpx = Converter::toGps($kml);
```

`fromGps()` drops GPX point metadata and extensions; `toGps()` drops styles,
views, regions, overlays, folders, tours and ExtendedData. Report the losses, as
the examples do. `GxTrack::toTrack()` and `GxTrack::fromTrack()` move a single
gx track to and from `Model\GPS\Track`; `fromTrack()` requires a timestamp on
every point.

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
