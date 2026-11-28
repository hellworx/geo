# GeoData

GeoData is a small, dependency free PHP library for processing geodata:
GPX, GeoJSON, and KML/KMZ (in progress).

- PHP 8.0+
- No runtime Composer dependencies
- Format agnostic model with lossless extension storage
- Streamed GPX reading for large files
- MIT licensed

## Install

```
composer require hellworx/geodata
```

The library requires the bundled `ext-json`, `ext-xmlreader`, and
`ext-xmlwriter` extensions. Nothing else is required for GPX and GeoJSON.

## Read and write

```php
use GeoData\GPX\Reader as GpxReader;
use GeoData\GPX\Writer as GpxWriter;
use GeoData\GeoJSON\Reader as GeoJsonReader;
use GeoData\GeoJSON\Writer as GeoJsonWriter;

$document = (new GpxReader())->readFile('ride.gpx');
(new GpxWriter())->writeFile($document, 'ride-copy.gpx');

$document = (new GeoJsonReader())->readFile('ride.geojson');
(new GeoJsonWriter())->writeFile($document, 'ride-copy.geojson');
```

Readers and writers are format specific. Converting between formats needs an
explicit mapping, because GPX and GeoJSON do not share semantics. See
`examples/gpx-to-geojson.php` and `examples/geojson-to-gpx.php`.

`readString()` and `writeString()` are available on all readers and writers.
Readers and writers implement `GeoData\ReaderInterface` and
`GeoData\WriterInterface`.

## Model

```php
use GeoData\Model\Document;
use GeoData\Model\Feature;
use GeoData\Model\Geometry\LineString;
use GeoData\Model\Geometry\Position;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\GPS\TrackSegment;

$document = new Document();
$document->setRootType('FeatureCollection');

$line = new LineString([
    new Position(19.9372, 50.0614),
    new Position(19.9400, 50.0620),
]);
$feature = new Feature($line, (object) ['name' => 'Walk']);
$document->addFeature($feature);

$track = new Track();
$segment = new TrackSegment();
$point = new TrackPoint(new Position(19.9372, 50.0614, 219.0));
$point->setTime(new DateTimeImmutable('2026-01-01T08:00:00Z'));
$segment->addPoint($point);
$track->addSegment($segment);
$document->addTrack($track);
```

Key conventions:

- `Position` is longitude, latitude, optional altitude, optional extra ordinates.
- Tracks keep separate segments; gaps are never joined implicitly.
- Unknown GPX extension XML is preserved in `ExtensionBag` as namespaced
  `XmlElement` trees.
- GeoJSON foreign members and bbox values are preserved.

## GPX extensions

```php
$track = $document->getTracks()[0];
$point = $track->getSegments()[0]->getPoints()[0];

foreach ($point->getExtensions()->findByNamespace(
    'http://www.garmin.com/xmlschemas/TrackPointExtension/v1'
) as $extension) {
    $heartRate = $extension->findChild('hr')?->getText();
}
```

Matching uses namespace URIs, not prefixes, so `gpxtpx:hr` and `ns3:hr` are the
same extension. Unknown vendor data survives a read/write round-trip, including
mixed content and namespace declarations used by QName attributes. Schema
locations are never fetched and DTDs are rejected.

For common Garmin sensor values, `GeoData\GPX\Extension\TrackPointExtension`
offers small helpers:

```php
use GeoData\GPX\Extension\TrackPointExtension;

$point->getExtensions()->add(TrackPointExtension::create(148, 86, 21.5));
$hr = TrackPointExtension::heartRate($extension);
```

## Streaming large GPX files

`readFile()` materializes the whole document. For files larger than memory
budgets, stream:

```php
use GeoData\GPX\Reader;
use GeoData\GPX\StreamEvent;

$distance = 0.0;
$previous = null;

foreach ((new Reader())->stream('huge.gpx') as $event) {
    if ($event->getName() === StreamEvent::TRACK_SEGMENT_START) {
        $previous = null; // never bridge GPS gaps
    } elseif ($event->getName() === StreamEvent::TRACK_POINT) {
        $position = $event->getValue()->getPosition();
        if ($previous !== null) {
            $distance += GeoData\Algorithm\Distance::haversine($previous, $position);
        }
        $previous = $position;
    }
}
```

Events cover document start/end, metadata, waypoints, route start/point/end,
track start, segment start/end, track points, and track end. Track points are
never accumulated by the stream.

## Algorithms

```php
use GeoData\Algorithm\CoordinateFormatter;
use GeoData\Algorithm\CoordinateParser;
use GeoData\Algorithm\Distance;
use GeoData\Algorithm\Simplify;
use GeoData\Algorithm\Statistics;

$meters = Distance::haversine($a, $b);        // sphere
$meters = Distance::vincenty($a, $b);         // WGS84 ellipsoid
$length = Distance::track($track);            // segment aware

$position = CoordinateParser::parse('50°3\'52.74"N 19°56\'41.93"E');
echo CoordinateFormatter::format($position, CoordinateFormatter::DMS);

$simplified = Simplify::lineString($line, 10.0); // tolerance in meters

$stats = Statistics::analyze($document);
echo $stats->getLength(), ' m, gain ', $stats->getElevationGain(), ' m';
```

Statistics include feature/waypoint/route/track/segment/GPS-point counts, total
and per-track/per-segment lengths, antimeridian-aware bounds, start/end/elapsed/
moving/stopped time, elevation min/max/gain/loss, and speed when timestamps
exist. Non-monotonic timestamps are merged so moving time never exceeds
elapsed time. Simplification uses a local tangent plane, so antimeridian and
polar segments are handled correctly.

## Examples

```
php examples/gpx-to-geojson.php examples/data/sample.gpx /tmp/out.geojson
php examples/geojson-to-gpx.php examples/data/sample.geojson /tmp/out.gpx
php examples/gpx-stats-streaming.php examples/data/sample.gpx
php examples/gpx-simplify.php examples/data/sample.gpx /tmp/simple.gpx 10
php examples/coordinates.php
```

`make examples` runs all of them. See [docs/Formats.md](docs/Formats.md) for
exact conversion and loss rules.

## Scope and limitations

- KML and KMZ support is planned; this release implements the model, GeoJSON,
  GPX, streaming, and algorithms. See [docs/Plan.md](docs/Plan.md).
- Same-format round-trips preserve model data, not byte formatting.
- Cross-format conversion is lossy; GPX and GeoJSON have different semantics.
- Altitudes are not transformed between ellipsoid and geoid datums.
- GPX reading and file writing stream; GeoJSON reading is full-document and
  FeatureCollection file writing is streamed.

## Development

```
composer install
make check      # tests, lint, phpstan, examples, composer validate
make coverage   # PHPUnit HTML coverage into test/results
make test-large # same streaming acceptance test raised above 100 MiB
```

CI runs `make check` on PHP 8.1-8.5, coverage on 8.1, and a lint/runtime smoke
job on PHP 8.0.

## License

MIT, see [LICENSE](LICENSE).
