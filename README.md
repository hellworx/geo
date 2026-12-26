# Geo

Geo is a small, dependency-free PHP library for converting GPS data between
GPX, GeoJSON, KML and KMZ, and for extracting GPX data from OsmAnd `.osf`
packages.

- PHP 8.1+, MIT, PSR-4, namespace `Geo\`
- One shared `Document` model; every reader output can be passed to every writer
- GPX 1.1 is the fidelity baseline, including extensions and vendor quirks
- GeoJSON follows RFC 7946 with documented deviations (no antimeridian cutting)
- KML and KMZ are exchange formats with a documented subset
- Bounded-memory streaming for GPX, GeoJSON, KML and KMZ
- No runtime Composer dependencies

> **Status: stable.** The library is feature complete for the documented
> formats. See `docs/` for format details, limits and intentional data loss.

## Install

```bash
composer require hellworx/geo
```

Requirements: PHP 8.1+, `ext-json`, `ext-xmlreader` and `ext-xmlwriter`.
`ext-zip` is required only for KMZ and OSF.

## Conversion

```php
use Geo\GPX\GPXReader;
use Geo\GeoJSON\GeoJSONWriter;

$document = (new GPXReader())->readFile('ride.gpx');
(new GeoJSONWriter())->writeFile($document, 'ride.geojson');
```

The same document can be written as GPX, GeoJSON, KML or KMZ. Read a document
once with the appropriate reader, then pass it to any writer:

```php
use Geo\KML\KMLWriter;
use Geo\KMZ\KMZWriter;

(new KMLWriter())->writeFile($document, 'ride.kml');
(new KMZWriter())->writeFile($document, 'ride.kmz');
```

## Common API

Every format has exactly one reader. GPX, GeoJSON, KML and KMZ also have
exactly one writer each; OSF is read-only (GPX extraction).

```php
interface ReaderInterface
{
    public function readFile(string $path): Document;
    public function readString(string $contents): Document;
}

interface WriterInterface
{
    public function writeFile(Document $document, string $path): void;
    public function writeString(Document $document): string;
}
```

| Format | Reader / writer | Notes |
|---|---|---|
| GPX 1.1 | `Geo\GPX\GPXReader`, `GPXWriter` | streaming events and incremental writing |
| GeoJSON | `Geo\GeoJSON\GeoJSONReader`, `GeoJSONWriter` | streaming feature I/O |
| KML | `Geo\KML\KMLReader`, `KMLWriter` | streaming placemarks |
| KMZ | `Geo\KMZ\KMZReader`, `KMZWriter` | requires `ext-zip` |
| OSF | `Geo\OSF\OSFReader` (read-only) | OsmAnd package; extracts GPX entries, requires `ext-zip` |

Errors come from `Geo\Exception`; `GeoException` is their common interface.
Malformed input raises `ParseException`, invalid values raise
`InvalidArgumentException`, and API misuse raises `LogicException`.

## Build a document

`Position` is longitude, latitude, optional altitude, then any extra ordinates.
GPX objects implement the same feature contract as GeoJSON `Feature`, so they
can be added to the single `Document::getFeatures()` list.

```php
use Geo\Model\Document;
use Geo\Model\Geometry\Position;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\TrackPoint;
use Geo\Model\GPS\TrackSegment;

$document = new Document();
$document->setCreator('my-app');

$track = new Track();
$track->setName('Morning ride');

$segment = new TrackSegment();
$point = new TrackPoint(new Position(19.9372, 50.0614, 205.0));
$point->setTimeString('2026-01-01T08:00:00Z');
$segment->addPoint($point);
$track->addSegment($segment);

$document->addFeature($track);
```

GeoJSON features use the same container:

```php
use Geo\Model\Feature;
use Geo\Model\Geometry\Point;

$document->addFeature(new Feature(
    new Point(new Position(19.9372, 50.0614)),
    (object) ['name' => 'Start']
));
```

See [Model.md](docs/Model.md) for the full feature, geometry, GPS, metadata and
extension model.

## Streaming

For large files, keep memory bounded with the format streaming APIs:

```php
$reader = new GPXReader();
$writer = new GeoJSONWriter();
$writer->start('big.geojson');
foreach ($reader->stream('big.gpx') as $event) {
    // Rebuild one feature at a time; see the runnable examples.
}
$writer->end();
```

- `GPXReader::stream()` yields typed events; `GPXWriter::start()`,
  `apply()` and `end()` replay them.
- `GeoJSONReader::streamFeatures()` yields one feature at a time;
  `GeoJSONWriter::start()`, `writeFeature()` and `end()` write one at a time.
- `KMLReader::streamFeatures()` yields placemarks; `KMZReader` streams the main
  KML entry through `zip://` without extracting the archive.
- `KMZWriter` writes the KML to a temporary file and adds resources directly.
- OSF has no streaming API: `OSFReader::readFile()` / `readString()` parse
  each GPX entry one at a time and flatten the features into one `Document`.
  See [OSF.md](docs/OSF.md).

Streaming splits at feature boundaries. A single enormous geometry still needs
to fit in memory.

## GPX ↔ GeoJSON mapping

| GPX | GeoJSON |
|---|---|
| waypoint | `Feature` + `Point`, `properties.gpxType = "waypoint"` |
| route | `Feature` + `Point`/`LineString`, `properties.gpxType = "route"` |
| track | one feature per non-empty segment, `gpxType`, `gpxTrack`, `gpxSegment` |
| elevation | third coordinate |
| point times | `properties.coordTimes`, one entry per position |
| name, comment, description, source, number, type | feature properties |

A one-point track segment becomes a `Point` because GeoJSON has no one-position
`LineString`. Features sharing `gpxTrack` merge back into one track ordered by
`gpxSegment`. Garmin and other point extensions are GPX-only and are documented
as lost in GeoJSON.

## Algorithms

All algorithm methods are static; distances and tolerances are in meters.

```php
use Geo\Algorithm\CoordinateFormatter;
use Geo\Algorithm\CoordinateParser;
use Geo\Algorithm\Distance;
use Geo\Algorithm\Simplify;
use Geo\Algorithm\Statistics;

$length = Distance::track($track);                  // segments never joined
$line = Simplify::lineString($line, 5.0);
$stats = Statistics::analyze($document);
$position = CoordinateParser::parse('50°3\'52.74"N 19°56\'41.93"E');
echo CoordinateFormatter::format($position, CoordinateFormatter::DMS);
```

`StatisticsResult` exposes counts, lengths, bounds, start/end time, moving and
stopped time, elevation gain/loss and speed. See [Algorithms.md](docs/Algorithms.md)
for formulas, units, limits and examples, [Model.md](docs/Model.md) for the
model and the format guides for mapping details.

## Format limits

- **GPX**: strict 1.1 output; arbitrary extension XML is preserved by
  namespace. Track segments stay separate.
- **GeoJSON**: RFC 7946 geometry, Feature and FeatureCollection roots, bbox,
  foreign members, winding correction and strict validation. No antimeridian
  cutting; bbox dimensionality is strict.
- **KML/KMZ**: exchange subset only. Styles, overlays, tours, network links,
  regions, views and updates are not modelled. Feature IDs must be ASCII NCName
  strings. Sparse interior point times cannot be represented by `gx:Track`;
  the writer falls back to plain geometry rather than shifting timestamps.
  Extra position ordinates are dropped beyond altitude.
- **KMZ**: safe relative entry names, archive security limits and optional
  resources. The archive path must not contain `#`.
- **OSF**: GPX entries only, extracted from the `items.json` manifest in
  order; non-GPX items, unlisted entries and per-file metadata are lost.
  The decoded manifest is kept in the `Metadata` property `osf`. Read-only.

## Development

```bash
make test        # PHPUnit with strict flags
make coverage    # local coverage report in test/results
make lint        # php -l on src, test and examples
make phpstan     # PHPStan level 8 on src
make examples    # run every CLI example
make check       # test + lint + phpstan + examples + composer validate
```

There is no coverage gate; `make coverage` is only a local report. The examples
read `examples/data/sample.gpx`, `sample.geojson` and `sample.kml`; conversion
tools accept explicit input and output paths.

## Layout

```
src/Geo/
├── Algorithm/   distance, coordinates, statistics, simplification
├── Exception/   GeoException and concrete exceptions
├── GeoJSON/     GeoJSONReader, GeoJSONWriter
├── GPX/         GPXReader, GPXWriter
├── KML/         KMLReader, KMLWriter
├── KMZ/         KMZReader, KMZWriter
├── OSF/         OSFReader (read-only GPX extraction)
├── Model/       Document, Feature, Geometry, GPS, Metadata, extensions
├── ReaderInterface.php
└── WriterInterface.php
```

## License

MIT. See [LICENSE](LICENSE).
