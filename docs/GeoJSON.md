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
becomes `Geometry\EmptyPoint` on read.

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

Writers reject one-position LineStrings and nonempty unclosed or too-short
rings, preserve empty coordinate arrays, and correct polygon winding to the
RFC 7946 right-hand rule. `JSON_PRESERVE_ZERO_FRACTION` keeps integral
coordinates readable as floats.

## Streaming

Reading is full-document. Writing a FeatureCollection to a file is streamed
feature by feature; `writeString()` builds the whole string.
