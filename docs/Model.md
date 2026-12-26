# Model

`Geo\Model\Document` is the single container every reader returns and every
writer accepts. There is one feature list; GeoJSON features and GPX waypoints,
routes and tracks all implement `FeatureInterface`.

Format-specific mapping is documented in [GPX.md](GPX.md),
[GeoJSON.md](GeoJSON.md) and [KML.md](KML.md). Distance, coordinate, simplify and
statistics helpers are documented in [Algorithms.md](Algorithms.md).

## Document

| Member | Contents |
|---|---|
| `getMetadata()` | optional `Metadata` |
| `getFeatures()` | `list<FeatureInterface>`; the only feature collection |
| `getGeometry()` | bare GeoJSON geometry root, or `null` |
| `getRootType()` | `FeatureCollection`, `Feature`, a geometry type, or `null` |
| `getBoundingBox()` | optional GeoJSON document bbox |
| `getForeignMembers()` | decoded GeoJSON top-level foreign members |
| `getCreator()`, `getVersion()` | GPX root attributes |
| `getExtensions()` | root-level GPX `ExtensionBag` |

Add data with `addFeature()`; replace the list with `setFeatures()`. A document
is either feature-based or a bare GeoJSON geometry, never both: adding a
feature clears the bare geometry, and setting a geometry clears the feature
list. Writers default a document without `rootType` and without geometry to
`FeatureCollection`.

## Feature contract

```php
interface FeatureInterface
{
    public function getId(): mixed;
    public function hasId(): bool;
    public function getGeometry(): ?Geometry;
    public function getProperties(): ?\stdClass;
    public function getBoundingBox(): ?BoundingBox;
}
```

`Model\Feature` is the concrete GeoJSON feature. Its constructor takes geometry,
properties and an optional id. It adds `setId()`, `getProperty()`,
`setProperties()`, bbox accessors and `getForeignMembers()` /
`setForeignMember()`.

`getProperties()` returns `null` when properties are absent, and an `stdClass`
(possibly empty) when present. `getProperty()` returns `null` for both a missing
property and an explicit JSON `null`; use `property_exists()` on the properties
object to distinguish them.

`GPS\Waypoint`, `GPS\Route` and `GPS\Track` implement the same contract and
derive geometry and properties from their typed GPX fields.

## Geometry

| Type | Contents |
|---|---|
| `Point` | one `Position`, or `null` for GeoJSON's empty point |
| `MultiPoint` | list of positions |
| `LineString` | list of positions; may be empty |
| `LinearRing` | at least four positions, closed |
| `MultiLineString` | list of `LineString` |
| `Polygon` | list of `LinearRing`; the first ring is the exterior |
| `MultiPolygon` | list of `Polygon` |
| `GeometryCollection` | ordered list of geometries |

`Position` is **longitude, latitude**, optional altitude, then extra ordinates.
`toArray()` and `fromArray()` map it to and from GeoJSON arrays.

`Geometry\BoundingBox` is `[west, south, east, north]`, or
`[west, south, minAlt, east, north, maxAlt]` in 3D. It validates ranges and axis
ordering. `Metadata\Bounds` is the GPX bounds value object and is latitude-first.

Geometries carry an optional bbox and decoded foreign members. The model
validates local structure: finite ordinates, ranges, closed rings, minimum
positions and non-empty nested components where required. Format readers and
writers validate bbox dimensions against their geometry.

## GPS objects

```
Waypoint                 wpt
Route                    rte
└── RoutePoint           rtept
Track                    trk
└── TrackSegment         trkseg
    └── TrackPoint       trkpt
```

`Waypoint`, `RoutePoint` and `TrackPoint` extend the abstract `GPS\Point`
(base, not a geometry). It carries position, time as `DateTimeImmutable`, the
original raw time string, magnetic variation, geoid height, name, comment,
description, source, links, symbol, type, fix, satellite count, HDOP/VDOP/PDOP,
DGPS age, DGPS station id and an `ExtensionBag`.

`Route` and `Track` extend `GPS\Path`: name, comment, description, source,
links, number, type and extensions.

`Track::addSegment()` keeps GPS gaps separate. Derived geometry becomes a
`LineString`, `MultiLineString`, or a `GeometryCollection` when a one-point
segment is present. Distance operations never bridge segments.

`setTimeString()` validates XML dateTime text, preserves the original string and
also parses it into `DateTimeImmutable`. `setTime()` does the reverse and clears
the raw string. Setting a raw string again replaces the parsed value.

## Metadata

`Metadata` holds GPX metadata plus a small format-neutral property bag:

- name and description;
- author (`Metadata\Person`);
- copyright (`Metadata\Copyright`, including an xsd:gYear value);
- links (`Metadata\Link`);
- time as `DateTimeImmutable` and raw string;
- keywords;
- bounds (`Metadata\Bounds`);
- extensions and arbitrary properties via `getProperty()` / `setProperty()`.

The property bag is caller-owned and no writer emits it. The one exception
on read is `OSFReader`, which populates the `osf` property with the decoded
package manifest; use format extensions or feature properties when a value
must survive a conversion.

## Extensions

Unknown GPX XML is preserved in document order:

- `XmlElement` is a namespace-aware element with attributes, namespace
  declarations, text, CDATA, child elements and mixed content.
- `XmlAttribute` represents an attribute with an optional namespace.
- `ExtensionBag` is an ordered list: use `add()`, `all()`, `findByNamespace()`,
  `first()`, `count()` and `isEmpty()`.
- `XmlTreeReader` and `XmlTreeWriter` convert streamed XML to and from these
  trees, matching by namespace URI rather than prefix.
- `TrackPointExtension` is a convenience codec for Garmin heart rate, cadence
  and air temperature.

Bags live on the document, metadata, paths, points and track segments.
GeoJSON foreign members are decoded JSON values instead; KML ExtendedData is
kept as scalar feature properties.

## Conventions

- No KML tree is stored on the document. KML and KMZ read into the shared
  feature/geometry model.
- Writers validate XML 1.0 strings and finite numbers, so invalid values fail
  before producing unreadable output.
- Setters reject invalid ranges and enum-like values with
  `Geo\Exception\InvalidArgumentException`.
- Library code uses `XMLReader`/`XMLWriter`, never DOM or SimpleXML.
