# Geo

Geo is a small, dependency-free PHP library for converting GPS data between
GPX, GeoJSON, KML and KMZ.

- PHP 8.1+, MIT, PSR-4, namespace `Geo\`
- GPX 1.1 is the fidelity baseline, including extensions and vendor quirks
- RFC 7946 GeoJSON is fully supported
- KML and KMZ are exchange formats with a documented subset
- Bounded-memory streaming for large GPX and GeoJSON files
- No runtime Composer dependencies

> **Status: refactor in progress.** The library is being rebuilt from scratch.
> The GPX and GeoJSON engines are implemented; KML and KMZ are next. The public
> API described below is the target of the refactor. See `temp/Refactor.md`
> for the phase plan.

## What it does

GPX is the standard for recorded GPS tracks; GeoJSON is what web maps and APIs
speak; KML and KMZ are what Google Earth and tour tools read. Geo reads any of
them into one small model and writes it back out in any supported format.

```php
use Geo\GPX\GPXReader;
use Geo\GeoJSON\GeoJSONWriter;

$document = (new GPXReader())->readFile('ride.gpx');
(new GeoJSONWriter())->writeFile($document, 'ride.geojson');
```

The same document can be written as KML or KMZ, and any reader output can be
fed to any writer.

## Formats

| Format | Read | Write | Scope |
|---|---|---|---|
| GPX 1.1 | yes | yes | Full core model, metadata, extensions, vendor quirks, streaming |
| GeoJSON | yes | yes | RFC 7946: all geometries, features, collections, bbox, foreign members |
| KML | yes | yes | Placemark geometry, name/description, ExtendedData, time, gx:Track |
| KMZ | yes | yes | Zipped KML with secure archive handling and streaming |

KML/KMZ do not preserve styles, overlays, tours or network links. That is a
deliberate exchange-format subset.

## Requirements

- PHP 8.1 or newer
- `ext-json`, `ext-xmlreader`, `ext-xmlwriter`
- `ext-zip` for KMZ

## Development

```
make test        # PHPUnit, strict flags
make coverage    # coverage text/HTML report in test/results
make lint        # php -l on src, test and examples
make phpstan     # PHPStan level 6
make examples    # run the CLI examples
make check       # all of the above plus composer validate --strict
```

There is no coverage gate; `make coverage` is only a local report.

## Layout

```
src/Geo/
├── Algorithm/   distance, coordinates, statistics, simplification
├── Exception/   GeoException and the concrete library exceptions
├── GeoJSON/     GeoJSONReader, GeoJSONWriter
├── GPX/         GPXReader, GPXWriter
├── KML/         KMLReader, KMLWriter
├── KMZ/         KMZReader, KMZWriter
├── Model/       Document, Feature, Geometry, GPS, Metadata, extensions
├── ReaderInterface.php
└── WriterInterface.php
```

## License

MIT. See `LICENSE`.
