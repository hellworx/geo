# GeoData

GeoData is a small, dependency free PHP library for geodata: GPX, GeoJSON,
KML and KMZ.

- PHP 8.1+, MIT, PSR-4
- No runtime Composer dependencies
- Format agnostic model with lossless extension storage
- Bounded-memory GPX streaming read and write
- KML styles/views/tours/ExtendedData and gx arrays
- Secure KMZ packaging with lazy archive resources

## Install

```
composer require hellworx/geodata
```

Requires the bundled `ext-json`, `ext-xmlreader` and `ext-xmlwriter`.
KMZ additionally needs `ext-zip`.

## Quick start

```php
use GeoData\GPX\Reader;
use GeoData\GPX\Writer;

$document = (new Reader())->readFile('ride.gpx');
foreach ($document->getTracks() as $track) {
    printf("%s: %d segments\n", (string) $track->getName(), count($track->getSegments()));
}

(new Writer())->writeFile($document, 'ride-copy.gpx');
```

Readers and writers are format specific and all offer
`readFile()`/`readString()` and `writeFile()`/`writeString()`. Same-format
round-trips preserve model data, unknown GPX extensions, GeoJSON foreign
members and unmodelled KML; they do not preserve byte formatting. Cross-format
conversion needs an explicit mapping and is lossy, because the formats do not
share semantics.

## Documentation

| Guide | Contents |
|---|---|
| [docs/README.md](docs/README.md) | index, guarantees, limitations |
| [docs/Model.md](docs/Model.md) | document, features, geometry, GPS objects, metadata, extensions |
| [docs/API.md](docs/API.md) | readers, writers, GPX streaming, KMZ, conversion, algorithms, errors |
| [docs/GPX.md](docs/GPX.md) | GPX 1.1 mapping, extension preservation, validation |
| [docs/GeoJSON.md](docs/GeoJSON.md) | RFC 7946 mapping, foreign members, validation |
| [docs/KML.md](docs/KML.md) | KML 2.2/2.3 and gx, KMZ, security limits |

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
```

## License

MIT, see [LICENSE](LICENSE).
