# Format support and conversion rules

This document records what the model can represent, what each adapter maps, and
which conversions are lossy. It is the reference for cross-format examples.

## Model layers

| Layer | Classes | Purpose |
|---|---|---|
| Geometry | `Model\Geometry\*`, `Position`, `BoundingBox` | WGS84 positions and GeoJSON standard geometries. Longitude first. |
| Feature | `Model\Feature`, `Model\Document` | Generic identified feature plus format agnostic container. |
| GPS | `Model\GPS\Waypoint`, `Route`, `Track`, `TrackSegment`, `Point` | GPX semantics with per-point data and separate segments. |
| Extensions | `Model\Extension\XmlElement`, `ExtensionBag` | Namespace aware preservation of unknown XML. |
| Presentation | not implemented yet | KML styles, views, overlays, links, tours. |

Nullable values stay nullable: `Position` altitude, GeoJSON geometry and
properties, feature ids, times, elevations, and optional numeric fields.

## GPX 1.1

| GPX concept | Model |
|---|---|
| `gpx/@version`, `@creator` | `Document::getVersion()`, `getCreator()` |
| `metadata/*` | `Model\Metadata` (`Person`, `Copyright`, `Link`, `Bounds`) |
| `wpt` | `Model\GPS\Waypoint` |
| `rte` / `rtept` | `Model\GPS\Route` / `RoutePoint` |
| `trk` / `trkseg` | `Model\GPS\Track` / `TrackSegment` |
| `trkpt` | `Model\GPS\TrackPoint` |
| `extensions` at any level | `ExtensionBag` of `XmlElement` |

All `wptType` fields are supported: elevation, time, magnetic variation, geoid
height, name, comment, description, source, links, symbol, type, fix,
satellites, HDOP/VDOP/PDOP, DGPS age and station id.

Extensions are matched by namespace URI. `gpxtpx`, `ns3`, `custom`, and any
other prefix referring to the same URI are equivalent. Unknown extension markup
is preserved in document order, including attributes and mixed text content.
Namespace declarations are retained so QName-valued attributes such as
`xsi:type="t:Thing"` keep their binding. Mixed content is written without
injected indentation whitespace. Readers never fetch `xsi:schemaLocation` and
reject DTDs.

Core dispatch is namespace aware: a foreign element named `wpt` or `metadata`
is ignored rather than treated as GPX. Author links are preserved (at most one,
as the schema allows). The `GeoData\GPX\Extension\TrackPointExtension` helper
can create and read the common Garmin `hr`, `cad`, and `atemp` values while the
generic extension tree remains the source of truth.

GPX output is strict 1.1. Longitudes use the schema range `(-180, 180)`, `fix`
and magnetic variation are range-checked, timestamps reject invalid calendar
dates, and original fractional-second precision is preserved on round-trip.
Strings are checked for valid XML 1.0 characters, and impossible QName
bindings inherited from ancestors are captured when extensions are read.

## GeoJSON (RFC 7946)

Supported: geometry root, Feature root, FeatureCollection root; all seven
geometry types; geometry and properties `null`; string/numeric ids; nested
property values; bbox on every object; foreign members on every object; extra
position ordinates; empty coordinate arrays on read (an empty Point becomes
`Geometry\EmptyPoint`).

JSON objects and lists keep their original distinction. Feature properties must
be an object or `null`, both `geometry` and `properties` members must be present
(though either may be null), and coordinate/bbox values must be JSON numbers
rather than numeric strings. Bbox latitude and non-longitude axes are range and
order checked, dimensionality must match the contained geometry, and an
explicit `"bbox": null` is rejected. Number output uses
`JSON_PRESERVE_ZERO_FRACTION`.

Foreign members that are merely inapplicable to a geometry type, such as
`geometries` on a Point, are preserved rather than discarded. Defining members
of other GeoJSON object types are rejected, and foreign names cannot overwrite
standard members on output. Writers reject LineStrings with one position and
nonempty unclosed or too-short rings, preserve empty coordinate arrays, and
correct polygon ring winding to the RFC 7946 right-hand rule.

## Conversion rules

GeoJSON and GPX are not equivalent formats. Conversions are deliberately
lossy in these directions:

| From | To | Rules |
|---|---|---|
| GPX waypoint | GeoJSON Point | Position and name mapped; all other GPX fields become properties or are dropped. |
| GPX route | GeoJSON LineString | Positions mapped; segments do not exist on routes. |
| GPX track | GeoJSON MultiLineString | Each `trkseg` becomes one LineString; timestamps and sensor extensions are dropped unless copied into properties. |
| GeoJSON Point | GPX waypoint | First position used; name from `properties.name`. |
| GeoJSON LineString/MultiLineString | GPX track | Every line becomes a separate track with one segment. Times and point properties are not recreated. |
| GeoJSON Polygon/MultiPolygon | GPX | No equivalent; the example skips these features. |
| GeoJSON GeometryCollection | GPX | Recursively converted only for point/line parts. |
| Any format | KML/KMZ | Not implemented yet. |

Same-format round-trip guarantee: `read -> write -> read` preserves the model,
including unknown GPX extensions and GeoJSON foreign members. Namespace
prefixes, whitespace, attribute order, and JSON formatting may change.

## Coordinate conventions

- Internal order is longitude, latitude (GeoJSON order).
- GPX `lat`/`lon` attributes and human coordinate parsing use latitude first at
  the API boundary where documented.
- KML/GPX coordinate text is longitude first.
- Altitudes are meters and are not vertically transformed between ellipsoid
  and geoid references.

## Large files and memory

`readFile()`/`readString()` return a complete `Document`, so memory grows with
the document. Use `GPX\Reader::stream()` for bounded-memory point processing.
The stream yields point events and never accumulates track points in the
document graph. GPX file writing uses `XMLWriter::openURI()` rather than
building one large string. GeoJSON FeatureCollection file writing is streamed
feature by feature; reading a GeoJSON file is still full-document. The large
acceptance test also runs the streaming statistics consumer under the same
memory limit.

## PHP extensions

| Feature | Extension | Status |
|---|---|---|
| Core library | none beyond PHP | Required |
| GeoJSON | `ext-json` (bundled by default) | Implemented, declared in Composer |
| GPX | `ext-xmlreader`, `ext-xmlwriter` (bundled by default) | Implemented, declared in Composer |
| KMZ | `ext-zip` | Planned, suggested in Composer |

No third-party Composer runtime package is used.

## Security choices

- `LIBXML_NONET` is always enabled.
- DTDs are rejected; entities are never substituted.
- Schema locations are never dereferenced.
- XML and JSON parse errors throw `GeoData\Exception\ParseException`.
- Writers escape text and attributes through `XMLWriter`/`json_encode`.
