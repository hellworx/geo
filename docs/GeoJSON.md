# GeoJSON (RFC 7946)

## Mapping

Objects are the shared [model classes](Model.md); GeoJSON adds no geometry types
of its own.

| GeoJSON | Model |
|---|---|
| Geometry | `Model\Geometry\*` (Point, MultiPoint, LineString, MultiLineString, Polygon, MultiPolygon, GeometryCollection) |
| Feature | `Model\Feature` |
| FeatureCollection | `Model\Document` (`rootType = "FeatureCollection"`) |
| `properties` | `Feature::getProperties()` (`stdClass` or `null`) |
| `bbox` | `BoundingBox` on every object |
| foreign members | extension bags on every object |

Support includes geometry, Feature and FeatureCollection roots; nullable
geometry and properties; string and numeric ids; nested property values;
extra position ordinates; empty coordinate arrays; and an empty `Point`, which
is modelled as `Geometry\Point(null)`.

## Coordinates

`Position` order is longitude, latitude, optional altitude, then extra
ordinates. Bbox longitude axes are range checked; latitude axes must be in
`[-90, 90]` order. Bbox dimensionality must match the contained geometry.

## Validation

- `geometry` and `properties` members must be present; either may be `null`.
- Feature properties must be an object or `null`.
- Coordinates and bbox values must be JSON numbers, not numeric strings.
- An explicit `"bbox": null` is rejected.
- Foreign members inapplicable to a geometry type (e.g. `geometries` on a
  Point) are preserved; defining members of another GeoJSON type are rejected.
- Foreign names cannot overwrite standard members on output.

Readers and writers apply the same structural rules: a LineString has two or
more positions (an empty top-level LineString is allowed), and a linear ring
has at least four positions and is closed. Empty rings, holes, lines and
ringless polygons nested inside a non-empty geometry are rejected on both
sides; only a completely empty top-level coordinate array is allowed. Writers
correct polygon winding to the RFC 7946 right-hand rule, and
`JSON_PRESERVE_ZERO_FRACTION` keeps integral coordinates readable as floats.
Values that JSON cannot encode (non-finite numbers, malformed UTF-8, excessive
nesting) are reported as `Geo\Exception\InvalidArgumentException`, not as
a native `JsonException`.

`writeFile()` writes to a sibling temporary file and renames it into place, so
a validation or I/O failure never truncates an existing destination; short
writes are looped until the whole document is written.

## Streaming

`streamFeatures()` reads a FeatureCollection one feature at a time without
holding the raw JSON and the decoded tree together; root metadata, bbox and
foreign members are only available through `readFile()` / `readString()`. A
root Feature yields one feature; a bare geometry yields none.

Writing a FeatureCollection to a file is streamed feature by feature. The
incremental API (`start()` / `writeFeature()` / `end()`, or `startString()`)
offers the same bounded-memory path for generated data; `writeString()` builds
the whole string.
