# GeoData

GeoData is a small, dependency free PHP library for geodata: GPX, GeoJSON,
KML and KMZ.

- PHP 8.1+, MIT, PSR-4
- No runtime Composer dependencies
- Format agnostic model with lossless extension storage
- Bounded-memory GPX streaming read and write
- KML styles/views/tours/ExtendedData and gx arrays
- Secure KMZ packaging with lazy archive resources

## What is this?

GPX (GPS Exchange Format) is the de facto standard for sharing GPS tracks: you
record a ride or a hike with a GPS device or a phone app and hand the file to
mapping software. GeoJSON is the JSON encoding of geographic features that web
maps and APIs speak, and KML — with its KMZ archive wrapper — is what Google
Earth and most tour tools read.

The formats overlap but none contains the others, so GeoData gives you one
typed model plus one reader and one writer per format instead of four unrelated
APIs. Read a file, work with ordinary PHP objects, write it back.

More information about the formats:

- GPX 1.1: <http://www.topografix.com/GPX/1/1>
- GeoJSON: <https://datatracker.ietf.org/doc/html/rfc7946>
- KML: <https://developers.google.com/kml> and OGC KML 2.3

## Install

GeoData is not on Packagist yet, so Composer pulls it straight from GitHub:

```
composer config repositories.geodata vcs https://github.com/hellworx/geodata
composer require hellworx/geodata:dev-main
```

Or add the repository to your `composer.json` by hand:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/hellworx/geodata" }
    ]
}
```

Requires PHP 8.1+ and the bundled `ext-json`, `ext-xmlreader` and
`ext-xmlwriter`. KMZ additionally needs `ext-zip`.

## Reading a file

Every reader offers `readFile()` and `readString()` and returns the same
`Model\Document`:

```php
use GeoData\GPX\GPXReader;

$document = (new GPXReader())->readFile('ride.gpx');

foreach ($document->getTracks() as $track) {
    foreach ($track->getSegments() as $segment) {
        foreach ($segment->getPoints() as $point) {
            printf(
                "%.5f, %.5f\n",
                $point->getPosition()->getLatitude(),
                $point->getPosition()->getLongitude()
            );
        }
    }
}
```

KML data lives on the same document under `getKml()`, because KML has no GPS
counterpart for styles, views or tours:

```php
use GeoData\KML\KMLReader;

$document = (new KMLReader())->readFile('waypoints.kml');
foreach ($document->getKml()?->getFeatures() ?? [] as $feature) {
    printf("%s: %s\n", $feature::class, (string) $feature->getName());
}
```

## Writing a file

Every writer offers `writeFile()` and `writeString()` and takes the same
document it read:

```php
use GeoData\GPX\GPXWriter;

(new GPXWriter())->writeFile($document, 'ride-copy.gpx');
$xml = (new GPXWriter())->writeString($document);
```

There is no cross-format conversion — data stays in the model of the format it
was read with, because KML styles or GeoJSON foreign members have no GPX
counterpart. See [Guarantees](#guarantees) for what a round-trip does keep.

## Building a document from scratch

`Position` is **longitude, latitude**, then optional altitude in metres. Track
segments are kept apart on purpose, so GPS gaps survive.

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
$point = new TrackPoint(new Position(19.9372, 50.0614, 205.0));
$point->setTime(new DateTimeImmutable('2026-01-01T08:00:00Z'));
$segment->addPoint($point);
$track->addSegment($segment);
$document->addTrack($track);

(new GPXWriter())->writeFile($document, 'ride.gpx');
```

## Measuring

```php
use GeoData\Algorithm\Statistics;

$statistics = Statistics::analyze($document);
printf(
    "%.2f km, %.0f m gain, max %s km/h\n",
    $statistics->getLength() / 1000,
    $statistics->getElevationGain(),
    $statistics->getMaxSpeed() === null ? 'n/a' : sprintf('%.1f', $statistics->getMaxSpeed() * 3.6)
);
```

Lengths and tolerances are metres, speeds metres per second. `Distance`,
`Simplify`, `CoordinateParser` and `CoordinateFormatter` cover the rest; see
[docs/API.md](docs/API.md#algorithms).

## Documentation

| Guide | Contents |
|---|---|
| [docs/Model.md](docs/Model.md) | document, features, geometry, GPS objects, metadata, extensions |
| [docs/API.md](docs/API.md) | common tasks, readers, writers, GPX streaming, KMZ, algorithms, errors |
| [docs/GPX.md](docs/GPX.md) | GPX 1.1 mapping, extension preservation, validation |
| [docs/GeoJSON.md](docs/GeoJSON.md) | RFC 7946 mapping, foreign members, validation |
| [docs/KML.md](docs/KML.md) | KML 2.2/2.3 and gx, KMZ, security limits |

## Examples

The basics read the sample files in `examples/data/` and take no arguments:

```
php examples/read-gpx.php
php examples/create-gpx.php
php examples/track-length.php
php examples/read-kml.php
php examples/read-geojson.php
```

The tools take a file and an output path:

```
php examples/gpx-to-geojson.php examples/data/sample.gpx /tmp/out.geojson
php examples/geojson-to-gpx.php examples/data/sample.geojson /tmp/out.gpx
php examples/kml-to-kmz.php examples/data/sample.kml /tmp/out.kmz
php examples/kmz-to-kml.php /tmp/out.kmz /tmp/from-kml.kml
php examples/gpx-stats-streaming.php examples/data/sample.gpx
php examples/gpx-simplify.php examples/data/sample.gpx /tmp/simple.gpx 10
php examples/coordinates.php
```

`make examples` runs all of them.

## Guarantees

- Same-format round-trips preserve model data, unknown GPX extensions, GeoJSON
  foreign members and unmodelled KML markup. Byte formatting is not preserved.
- Track segments stay separate; gaps are never bridged implicitly.
- Readers never fetch remote resources: `xsi:schemaLocation` is ignored and
  DTDs are rejected.
- KMZ entries are never extracted to disk and are read lazily.

## Limitations

- There is no cross-format conversion; KML styles/views/tours have no GPX or
  GeoJSON counterpart to map to anyway.
- Only GPX streams in both directions; GeoJSON streams on write, KML reads and
  writes whole documents.
- Altitudes are not transformed between ellipsoid and geoid datums.

## Development

```
make check      # tests, lint, phpstan, examples, composer validate
make coverage   # HTML coverage into test/results
```

## Contributing

Contributions are welcome, please submit a pull request.

## License

MIT, see [LICENSE](LICENSE).
