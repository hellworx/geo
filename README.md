# GeoData

GeoData is a small, dependency free PHP library for geodata: GPX, GeoJSON,
KML and KMZ.

- PHP 8.0+, MIT, PSR-4
- No runtime Composer dependencies
- Format agnostic model with lossless extension storage
- Bounded-memory GPX streaming read and write
- KML styles/views/tours/ExtendedData and gx arrays
- Secure KMZ packaging with lazy archive resources

Format details: [GPX](docs/GPX.md) · [GeoJSON](docs/GeoJSON.md) ·
[KML/KMZ](docs/KML.md).

## Install

```
composer require hellworx/geodata
```

Requires the bundled `ext-json`, `ext-xmlreader` and `ext-xmlwriter`.
KMZ additionally needs `ext-zip`.

## Read and write

Readers and writers are format specific and all offer
`readFile()`/`readString()` and `writeFile()`/`writeString()`:

```php
use GeoData\GPX\Reader as GpxReader;
use GeoData\GPX\Writer as GpxWriter;
use GeoData\GeoJSON\Reader as GeoJsonReader;
use GeoData\GeoJSON\Writer as GeoJsonWriter;
use GeoData\KML\Reader as KmlReader;
use GeoData\KML\Writer as KmlWriter;

$document = (new GpxReader())->readFile('ride.gpx');
(new GpxWriter())->writeFile($document, 'ride-copy.gpx');

$document = (new GeoJsonReader())->readFile('ride.geojson');
(new GeoJsonWriter())->writeFile($document, 'ride-copy.geojson');

$kml = (new KmlReader())->readFile('map.kml');
(new KmlWriter())->writeFile($kml, 'map-copy.kml');
```

Same-format round-trips preserve model data, unknown GPX extensions and
GeoJSON foreign members; they do not preserve byte formatting. Cross-format
conversion needs an explicit mapping and is lossy, because the formats do not
share semantics. See the examples.

## Model

```php
use GeoData\Model\Document;
use GeoData\Model\Feature;
use GeoData\Model\Geometry\LineString;
use GeoData\Model\Geometry\Position;

$document = new Document();
$document->setRootType('FeatureCollection');

$line = new LineString([
    new Position(19.9372, 50.0614),
    new Position(19.9400, 50.0620),
]);
$document->addFeature(new Feature($line, (object) ['name' => 'Walk']));
```

`Document` holds generic `Feature`s, GPS waypoints/routes/tracks and, for KML,
a typed tree in `getKml()`. Conventions:

- `Position` is longitude, latitude, then optional altitude/ordinates.
- Tracks keep separate segments; gaps are never joined implicitly.
- Unknown XML is preserved as namespace-aware `XmlElement` trees.

## KML and KMZ

```php
use GeoData\KMZ\Reader as KmzReader;
use GeoData\KMZ\Writer as KmzWriter;

$kmz = (new KmzReader())->readFile('map.kmz');
$root = $kmz->getKml();
$png = $root?->getResources()?->read('images/ground.png');

(new KmzWriter())->writeFile($kmz, 'map-copy.kmz');
// or package explicit resources (keys must match the KML hrefs):
(new KmzWriter())->writeFile($kmz, 'other.kmz', ['images/ground.png' => $png]);
```

KMZ resources are read lazily and never extracted to disk. See
[docs/KML.md](docs/KML.md) for the model, preservation rules and security
limits.

## Streaming GPX

`readFile()` materializes the document. For large files use `stream()`, which
emits `StreamEvent`s one point at a time without accumulating track points:

```php
use GeoData\GPX\Reader;
use GeoData\GPX\StreamEvent;

foreach ((new Reader())->stream('huge.gpx') as $event) {
    if ($event->getName() === StreamEvent::TRACK_POINT) {
        $point = $event->getValue();
    }
}
```

Writing is incremental too. `Writer::start()` / `startString()` open a
document that is filled element by element; `Writer::newStream()` returns a
`StreamWriter` that accepts reader events, so streams can be copied directly.
See [docs/GPX.md](docs/GPX.md).

## Algorithms

```php
use GeoData\Algorithm\CoordinateFormatter;
use GeoData\Algorithm\CoordinateParser;
use GeoData\Algorithm\Distance;
use GeoData\Algorithm\Simplify;
use GeoData\Algorithm\Statistics;

$meters = Distance::haversine($a, $b);   // sphere
$meters = Distance::vincenty($a, $b);    // WGS84 ellipsoid
$length = Distance::track($track);       // segment aware

$position = CoordinateParser::parse('50°3\'52.74"N 19°56\'41.93"E');
echo CoordinateFormatter::format($position, CoordinateFormatter::DMS);

$simplified = Simplify::lineString($line, 10.0); // tolerance in meters
$stats = Statistics::analyze($document);
```

Statistics cover counts, total/per-track/per-segment lengths,
antimeridian-aware bounds, start/end/elapsed/moving/stopped time, elevation
gain/loss and speed. Simplification works on a local tangent plane.

## Examples

```
php examples/gpx-to-geojson.php examples/data/sample.gpx /tmp/out.geojson
php examples/geojson-to-gpx.php examples/data/sample.geojson /tmp/out.gpx
php examples/gpx-to-kml.php examples/data/sample.gpx /tmp/out.kml
php examples/kml-to-gpx.php examples/data/sample.kml /tmp/from-kml.gpx
php examples/kml-to-kmz.php examples/data/sample.kml /tmp/out.kmz
php examples/kmz-to-kml.php /tmp/out.kmz /tmp/from-kmz.kml
php examples/gpx-stats-streaming.php examples/data/sample.gpx
php examples/gpx-simplify.php examples/data/sample.gpx /tmp/simple.gpx 10
php examples/coordinates.php
```

`make examples` runs all of them.

## Limitations

- Cross-format conversion is lossy; KML styles/views/tours have no GPX or
  GeoJSON counterpart.
- KML and GeoJSON reading are full-document; GPX reads and writes stream.
- Altitudes are not transformed between ellipsoid and geoid datums.

## Development

```
make check      # tests, lint, phpstan, examples, composer validate
make coverage   # HTML coverage into test/results
make test-large # streaming acceptance raised above 100 MiB
```

## License

MIT, see [LICENSE](LICENSE).
