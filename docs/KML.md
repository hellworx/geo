# KML and KMZ

KML 2.2/2.3 (namespace `http://www.opengis.net/kml/2.2`) and the Google `gx`
extension are supported as an exchange format for GPS data. KMZ is the ZIP
packaging of a KML document plus optional resources.

`KMLReader` returns the same `Model\Document` as every other reader, and
`KMLWriter` accepts it. There is no separate KML tree.

## Mapping

| KML | Model |
|---|---|
| `Document` / `Folder` | flattened; nesting is not kept |
| root `Document/name`, `description` | `Metadata` |
| `Placemark` | `Model\Feature` |
| `Placemark @id` | feature id |
| `name`, `description`, `address` | properties |
| `TimeStamp/when` | `properties.time` |
| `TimeSpan/begin`, `end` | `properties.begin`, `properties.end` |
| `ExtendedData/Data`, `SchemaData/SimpleData` | scalar properties |
| `Point`, `LineString`, `LinearRing`, `Polygon`, `MultiGeometry` | GeoJSON geometries |
| `gx:Track` | `LineString` (or `Point`) plus `properties.coordTimes` |
| `gx:MultiTrack` | `MultiLineString` plus nested `properties.coordTimes` |

A `gx:Track` is a line with one timestamp per coordinate, so a GPX track keeps
its time through KML. A one-coordinate track becomes a `Point`, because GeoJSON
has no one-position `LineString`.

When a GPX document is written, each non-empty track segment becomes one
`Placemark` with `gpxType`, `gpxTrack` and `gpxSegment` in `ExtendedData`.
Reading it back and passing it to `GPXWriter` merges those placemarks into the
original track. Route placemarks carry `gpxType = "route"` for the same reason.

## Lossiness

KML round-trips are intentionally lossy. Styles, style maps, overlays, tours,
network links, regions, views, updates, schemas and vendor extensions are not
modelled. `ExtendedData` values are kept as strings; arrays and objects are
not written into KML. Coordinates written as `gx:coord` always carry an
altitude (`0` when the source had none).

## Usage

```php
use Geo\KML\KMLReader;
use Geo\KML\KMLWriter;

$document = (new KMLReader())->readFile('places.kml');
(new KMLWriter())->writeFile($document, 'places-copy.kml');
```

Large KML files can be read one placemark at a time:

```php
foreach ((new KMLReader())->streamFeatures('big.kml') as $feature) {
    // one Feature at a time
}
```

`streamFeatures()` yields features only; document metadata is available through
`readFile()` / `readString()`.

## KMZ

`KMZReader` opens the main KML entry through the `zip://` stream wrapper, so
the archive is never extracted to disk. It picks the first root `doc.kml`,
then the first root-level `.kml` in lexical order, then the first nested `.kml`.
It rejects:

- absolute paths, `..` segments, backslashes and `#` in entry names
- duplicate entries and encrypted entries
- archives above the entry count, per-entry size, total size or compression
  ratio limits (configurable in the `KMZReader` constructor)

`KMZWriter` stores one `doc.kml` plus explicitly supplied resources:

```php
use Geo\KMZ\KMZWriter;

(new KMZWriter())->writeFile($document, 'tour.kmz', [
    'images/icon.png' => '/path/to/icon.png',
]);
```

Entry names must be safe relative paths. Resources are added in sorted order.
A document read from KMZ does not copy its original resources automatically;
pass any files the KML references explicitly.

KMZ requires `ext-zip`; the rest of the library does not.

## Security

Library code uses `XMLReader`/`XMLWriter` with `LIBXML_NONET`, rejects DTDs,
never fetches schema locations and validates XML 1.0 characters on output.
KML parsing rejects a wrong root namespace and trailing document content.
