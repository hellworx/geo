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

`gx:Track` cannot express a timestamp gap followed by a later timestamp:
omitting the gap would shift every later `<when>`. The writer therefore uses
`gx:Track` only when null times are trailing, which preserves the common
partially-timed track. An interior gap falls back to a plain `LineString` and
its `coordTimes` are intentionally lost instead of being written incorrectly.
Mixed timed/untimed `MultiLineString` parts use `MultiGeometry`, not an invalid
`gx:MultiTrack`.

When a GPX document is written, each non-empty track segment becomes one
`Placemark` with `gpxType`, `gpxTrack` and `gpxSegment` in `ExtendedData`.
Reading it back and passing it to `GPXWriter` merges those placemarks into the
original track. Route placemarks carry `gpxType = "route"` for the same reason.
`gpxTrack` is collision-free: the first track may use its name, while duplicate
names use `track-<index>` so two same-named tracks do not merge on the way back.

Feature IDs must be XML ID values (an NCName string). The writer's check is an
ASCII-only subset of NCName: numeric IDs and strings containing spaces or
colons are rejected instead of producing invalid KML. The reader keeps a
Placemark `@id` as-is, so an invalid incoming id fails only when the document is
written back as KML. An empty `Point`, `LineString` and `Polygon` shape
round-trips; an empty geometry is written as an empty KML geometry.

KML polygon winding is normalised on output: the exterior ring is written
counterclockwise and holes clockwise, as KML 2.2 expects. Coordinates are
written as longitude, latitude and optional altitude; any additional GeoJSON
ordinates are dropped in KML output. `gx:coord` always contains exactly three
values.

Descriptions are visible, not just `ExtendedData`: KML `<description>` is read
as `properties.description` and written back to KML and to GPX `<desc>`. A GPX
`<desc>` becomes the KML `<description>` instead of a duplicate `Data` entry.

## Lossiness

KML round-trips are intentionally lossy. Styles, style maps, overlays, tours,
network links, regions, views, updates, schemas and vendor extensions are not
modelled. `ExtendedData` values are kept as strings; arrays and objects are
not written into KML. Coordinates written as `gx:coord` always carry an
altitude (`0` when the source had none).

| Lost or degraded | Details |
|---|---|
| `TimeSpan/begin`, `end` | kept in properties but have no GPX equivalent |
| `address` | kept in properties but has no GPX equivalent |
| `gx:SimpleArrayData` | ignored on read; only scalar `Data`/`SimpleData` are mapped |
| root metadata | only `name` and `description` are read or written; author, copyright, links, time, keywords and bounds are lost |
| extension trees | GPX `ExtensionBag` is not written into KML |
| extra position ordinates | KML keeps longitude, latitude and altitude only |
| empty tracks/routes | an empty track produces no Placemark; an empty route produces a null-geometry feature |
| extension arrays | arrays and objects in `ExtendedData` are not emitted |

Flat `coordTimes` on `MultiLineString` and `GeometryCollection` are split per
part on output; reading those shapes back yields nested `coordTimes`.

The visible description mapping is preserved: KML `<description>` to GPX
`<desc>` and GPX `<desc>` to KML `<description>`.

## Input limits

`KMLReader::readFile()` accepts any path that `XMLReader` can open, including
stream wrappers. This is deliberate: `KMZReader` reads the KML entry through
`zip://`. Callers passing untrusted paths should restrict them themselves.

Container nesting is limited to 128 levels and geometry nesting to 64 levels;
both throw `Geo\Exception\ParseException`. A single text field (name,
description, coordinates or extension text) must still fit in memory.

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
- entries reporting negative sizes, or non-empty entries with zero compressed
  bytes
- archives above the entry count, per-entry size, total size or compression
  ratio limits (configurable in the `KMZReader` constructor)

The archive file path itself must not contain `#`, because `zip://` uses that
character to separate the archive from the entry. `KMZWriter` rejects such a
destination before creating any file.

`KMZWriter` builds the archive in a temporary file next to the destination, so
the final rename stays on one filesystem, and applies the normal umask-based
file mode after the rename. A failed write leaves an existing archive
untouched. The intermediate KML is written in the system temporary directory.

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

KMZ requires `ext-zip`; OSF also requires it. The rest of the library does not.

## Security

Library code uses `XMLReader`/`XMLWriter` with `LIBXML_NONET`, rejects DTDs,
never fetches schema locations and validates XML 1.0 characters on output.
KML parsing rejects a wrong root namespace and trailing document content.
