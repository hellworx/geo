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

## Coordinates and bbox

`Position` order is longitude, latitude, optional altitude, then extra
ordinates. Bbox longitude axes are range-checked; latitude axes must be within
`[-90, 90]` and ordered south to north. Bbox dimensionality must match the
geometry, including document and incremental output.

## Validation

- `geometry` and `properties` members must be present; either may be `null`.
- Feature properties must be an object or `null`.
- Coordinates and bbox values must be JSON numbers, not numeric strings.
- An explicit `"bbox": null` is rejected.
- Foreign members that are inapplicable to a geometry type are preserved;
  defining members of another GeoJSON type are rejected.
- Foreign names cannot overwrite standard members on output.
- A LineString has zero or at least two positions; one position is rejected.
  A linear ring has at least four positions and is closed.
- Empty rings, holes, lines and ringless polygons nested inside a non-empty
  geometry are rejected on both sides. Only a completely empty top-level
  coordinate array is allowed.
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
