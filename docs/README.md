# GeoData documentation

GeoData is a small, dependency free PHP library for GPX, GeoJSON, KML and KMZ.
A format-neutral model sits between the readers and writers, so application
code uses the same objects whatever the source file was.

```
composer require hellworx/geodata
```

PHP 8.1+. Requires `ext-json`, `ext-xmlreader` and `ext-xmlwriter`; KMZ
additionally needs `ext-zip`.

## Five minute example

```php
use GeoData\GPX\GPXReader;
use GeoData\GPX\GPXWriter;

$document = (new GPXReader())->readFile('ride.gpx');

foreach ($document->getTracks() as $track) {
    printf("%s: %d segments\n", (string) $track->getName(), count($track->getSegments()));
}

(new GPXWriter())->writeFile($document, 'ride-copy.gpx');
```

## Guides

| Guide | Contents |
|---|---|
| [Model](Model.md) | `Document`, features, geometry, GPS objects, metadata, extension storage |
| [API](API.md) | readers, writers, GPX streaming, KMZ resources, algorithms, errors |
| [GPX 1.1](GPX.md) | GPX mapping, extension preservation, validation |
| [GeoJSON](GeoJSON.md) | RFC 7946 mapping, foreign members, validation |
| [KML and KMZ](KML.md) | KML 2.2/2.3 and gx model, preservation rules, archive security |

Runnable examples live in `examples/`, `make examples` runs them all:

```
php examples/gpx-to-geojson.php examples/data/sample.gpx /tmp/out.geojson
php examples/gpx-stats-streaming.php examples/data/sample.gpx
php examples/coordinates.php
```

## Guarantees

- Same-format round-trips preserve model data, unknown GPX extensions, GeoJSON
  foreign members and unmodelled KML markup. Byte formatting is not preserved.
- Track segments stay separate; gaps are never bridged implicitly.
- Readers never fetch remote resources: `xsi:schemaLocation` is ignored and
  DTDs are rejected.
- KMZ entries are never extracted to disk and are read lazily.

## Limitations

- There is no cross-format conversion; data stays in the model of the
  format it was read with.
- Only GPX streams in both directions; GeoJSON streams on write, KML reads and
  writes whole documents.
- Altitudes are not transformed between ellipsoidal and geoid datums.

## Development

```
make check      # tests, lint, phpstan, examples, composer validate
make coverage   # HTML coverage into test/results
```
