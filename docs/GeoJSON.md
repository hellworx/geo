# GeoJSON (RFC 7946)

GeoJSON uses the shared [`Model\Document`, features and geometries](Model.md);
it adds no format-specific tree.

## Mapping

| GeoJSON | Model |
|---|---|
| Geometry | `Model\Geometry\*` |
| Feature | `Model\Feature` |
| FeatureCollection | `Model\Document` with `rootType = "FeatureCollection"` |
| `properties` | `Feature::getProperties()` (`stdClass` or `null`) |
| `bbox` | `BoundingBox` at document, feature or geometry level |
| foreign members | document, feature and geometry foreign-member storage |

Supported roots are bare Geometry, Feature and FeatureCollection. Features may
have a null geometry or null properties, string or numeric ids, nested property
values, extra position ordinates and empty coordinate arrays. An empty GeoJSON
point is `Geometry\Point(null)`.

A document is either feature-based or a bare geometry root. `Document` enforces
this: setting features clears the bare geometry and setting a geometry clears
the feature list.

## Coordinates and bbox

`Position` order is longitude, latitude, optional altitude, then extra
ordinates. Bbox longitude axes are range-checked; latitude axes must be within
`[-90, 90]` and ordered south to north. Bbox dimensionality must match the
geometry, including document and incremental output. A 2D bbox is therefore
rejected over mixed 2D/3D features.

GeoJSON output does not cut geometries at the antimeridian; a ring or line that
crosses ±180 degrees is written as-is. Distances and bbox containment still use
spherical/minimal-interval logic.

## Validation

- `geometry` and `properties` members must be present; either may be `null`.
- Feature properties must be an object or `null`.
- Coordinates and bbox values must be JSON numbers, not numeric strings.
- An explicit `"bbox": null` is rejected.
- Foreign members are preserved, except names that are standard members of the
  object's own kind. Defining members of another GeoJSON type are rejected:
  `coordinates` on a `GeometryCollection` and `geometries` on any other
  geometry are errors.
- Foreign names cannot overwrite standard members on output.
- A LineString has zero or at least two positions; one position is rejected.
  A linear ring has at least four positions and is closed.
- Empty `Point`, `LineString` and `Polygon` geometries are accepted, including
  as `GeometryCollection` children, and round-trip. An empty line inside a
  `MultiLineString` and a ringless polygon inside a `MultiPolygon` are
  rejected.
- Writers correct polygon winding to the RFC 7946 right-hand rule and use
  `JSON_PRESERVE_ZERO_FRACTION` for readable integral coordinates.
- Values JSON cannot encode (non-finite numbers, malformed UTF-8, excessive
  nesting) raise `Geo\Exception\InvalidArgumentException`, not a native
  `JsonException`.

`writeFile()` writes to a sibling temporary file and renames it into place, so
a validation or I/O failure never truncates an existing destination. Short
writes are looped until the complete document is written.

## GPS conversion properties

GPX objects are written as ordinary features with extra properties:

| GPX object | GeoJSON shape |
|---|---|
| waypoint | `Point`, `gpxType = "waypoint"`, optional one-entry `coordTimes` |
| route | `Point`/`LineString`, `gpxType = "route"`, `coordTimes` |
| track | one feature per non-empty segment, `gpxType = "track"`, `gpxTrack`, `gpxSegment` |
| elevation | third coordinate |
| point time | `coordTimes`, one entry per position |

`gpxTrack` is collision-free: the first track may use its name, while duplicate
names use `track-<index>`. Features sharing `gpxTrack` merge back into one GPX
track ordered by `gpxSegment`. A one-point segment is a `Point` because GeoJSON
has no one-position LineString. GPX point extensions are not represented in
GeoJSON.

A track with no non-empty segment produces no GeoJSON feature, and empty track
segments are skipped. An empty route becomes a feature with a null geometry, so
its metadata is kept.

## Intentional data loss

GeoJSON keeps geometry, names, descriptions, elevation and `coordTimes`. These
fields do not survive a GPX → GeoJSON → GPX conversion:

| Lost field | Where it lives |
|---|---|
| `magvar`, `geoidheight`, `fix`, `sat`, `hdop`, `vdop`, `pdop`, `ageofdgpsdata`, `dgpsid` | GPX `wptType`; not mapped to properties |
| point-level `name`, `cmt`, `desc` on route and track points | `RoutePoint` / `TrackPoint`; only path-level metadata is emitted |
| root metadata: name, description, author, copyright, links, time, keywords, bounds | `Document::getMetadata()`; GeoJSON output has no metadata member |
| extensions | GPX `ExtensionBag`; not represented in GeoJSON |

A `Feature`'s own `id` and properties round-trip normally. A GPX-only document
without an explicit `rootType` is written as a `FeatureCollection`.

## Streaming

`streamFeatures()` reads a FeatureCollection one feature at a time without
holding the raw JSON and decoded tree together. Root metadata, bbox and foreign
members are available only through `readFile()` / `readString()`. A root
Feature yields one feature; a bare geometry is validated but yields no
features. Streaming input is validated against the same JSON separator, value,
root-type and feature rules as the full reader.

Writing a FeatureCollection to a file is streamed feature by feature. The
incremental API provides the same bounded-memory path for generated data:

```php
use Geo\GeoJSON\GeoJSONWriter;

$writer = new GeoJSONWriter();
$writer->start('features.geojson');
foreach ($features as $feature) {
    $writer->writeFeature($feature);
}
$writer->end();
```

`startString()` keeps the output in memory and `end()` returns it. Incremental
file output is atomic: a failed write leaves an existing destination untouched.
`writeString()` builds the whole string directly.
