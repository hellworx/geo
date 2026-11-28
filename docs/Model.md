# Model

`GeoData\Model\Document` is the single container every reader returns and every
writer accepts. It mixes three groups of data:

- generic features and geometry, used by GeoJSON and built by hand;
- GPS objects (`Model\GPS\*`), used by GPX;
- a typed KML tree (`Model\Kml\*`), hung off `Document::getKml()`.

Readers only fill the parts their format has. Format specifics are in
[GPX.md](GPX.md), [GeoJSON.md](GeoJSON.md) and [KML.md](KML.md); recipes for
building and measuring documents are in [API.md](API.md#common-tasks).

## Document

| Slot | Contents |
|---|---|
| `getCreator()`, `getVersion()` | GPX attributes |
| `getMetadata()` | `Metadata`: name, description, author, copyright, links, time, keywords, bounds, extensions |
| `getFeatures()` | `list<Feature>` |
| `getContainers()` | `list<Container>`: named groups of features and nested containers |
| `getWaypoints()`, `getRoutes()`, `getTracks()` | GPS objects |
| `getGeometry()` | geometry root, for a GeoJSON document whose root is a bare geometry |
| `getBoundingBox()` | `BoundingBox` |
| `getForeignMembers()` | GeoJSON foreign members, `array<string, mixed>` |
| `getExtensions()` | `ExtensionBag` for root-level GPX extensions |
| `getRootType()` | `Feature`, `FeatureCollection`, `KML`, or a geometry type name |
| `getKml()` | `KmlRoot` for documents read from KML or KMZ |

Everything is added, never bulk replaced: `addFeature()`, `addContainer()`,
`addWaypoint()`, `addRoute()`, `addTrack()`.

## Features, containers and geometry

`Feature` carries an optional geometry, arbitrary `properties` (`stdClass` or
`null`), an optional id and bbox, plus foreign members. `getProperty(name)`
reads one property.

```php
use GeoData\Model\Feature;
use GeoData\Model\Geometry\Point;
use GeoData\Model\Geometry\Position;

$feature = new Feature(new Point(new Position(19.9372, 50.0614, 205.0)));
$feature->setProperties((object) ['name' => 'Summit', 'elevation' => 205]);
$feature->setId('summit-1');
```

| Geometry | Holds |
|---|---|
| `Point` | one `Position` |
| `MultiPoint` | list of positions |
| `LineString` | list of positions (`Countable`) |
| `LinearRing` | ring positions, `isClosed()` compares first and last |
| `MultiLineString` | list of `LineString` |
| `Polygon` | list of rings (`LinearRing` first is the outer one) |
| `MultiPolygon` | list of `Polygon` |
| `GeometryCollection` | list of `Geometry` |
| `EmptyPoint` | GeoJSON's empty point, `[]` coordinates |

`Position` is **longitude, latitude**, then optional altitude and extra
ordinates. `Position::fromArray()` and `toArray()` map to GeoJSON arrays,
`equals()` compares with an epsilon. Every geometry exposes `getBoundingBox()`,
`getForeignMembers()` and `getType()`. `BoundingBox` holds the south-west corner
followed by the north-east corner: `[west, south, east, north]`, or
`[west, south, minAlt, east, north, maxAlt]` in 3D.

## GPS objects

```
Document
├── Waypoint                  wpt
├── Route                     rte
│   └── RoutePoint            rtept
└── Track                     trk
    └── TrackSegment          trkseg
        └── TrackPoint        trkpt
```

`Waypoint`, `RoutePoint` and `TrackPoint` extend `GPS\Point`, which carries the
full `wptType`: position, time, magnetic variation, geoid height, name,
comment, description, source, links, symbol, type, fix, satellite count,
HDOP/VDOP/PDOP, DGPS age and station id, and an `ExtensionBag`. `Route` and
`Track` extend `GPS\Path` (name, comment, description, source, links, number,
type, extensions). `Track::addSegment()` keeps segments apart, which is how GPS
gaps survive round-trips and distance calculations.

```php
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\GPS\TrackSegment;

$track = new Track();
$track->setName('Morning ride');
$segment = new TrackSegment();
$segment->addPoint(new TrackPoint(new Position(19.9372, 50.0614, 205.0)));
$track->addSegment($segment);
```

Times are exposed twice: `getTime()` as `DateTimeImmutable` and `getTimeString()`
as the original text, so unusual formatting survives a round-trip.

## Extensions and unknown data

Unparsed XML is kept, not dropped. `XmlElement` is a namespace-aware node with
attributes, namespace declarations, element or text children and `getText()`,
`findChild()`, `getAttribute()`. `ExtensionBag` is an ordered list of them:
`add()`, `all()`, `count()`, `isEmpty()`, `first()` and `findByNamespace()`.
Bags live on the document, metadata, paths, points and track segments, and in
KML as `getUnknown()` on objects that use `UnknownChildren`.

Matching is by namespace URI, never by prefix: `gpxtpx:hr` and `ns3:hr` are the
same extension when the URIs match. GeoJSON instead keeps unknown JSON members
in `getForeignMembers()` as decoded values.

## KML tree

`Document::getKml()` returns `KmlRoot`: the root element's namespace
declarations and extra attributes, an optional `NetworkLinkControl`, the
features below `kml`, and, for KMZ, a `ResourceRepository`. Containers
(`Kml\Document`, `Kml\Folder`) nest features, styles, tours and schemas. The
KML class map and preservation rules are in [KML.md](KML.md).

KML keeps its own geometry and point classes (`Kml\Geometry\Point`,
`Kml\Geometry\LineString`, …) because KML adds `extrude`, `tessellate` and
`altitudeMode`. They share `Model\Geometry\Position`. The library does not
convert between the two trees; any mapping belongs to the application. KML and
GPS data can coexist in the same document; each writer only reads its own part.

## Conventions

- Positions are longitude first, `Model\Bounds` is latitude first, KML `Color`
  keeps the source `aabbggrr` digit order.
- Writers validate strings for XML 1.0 characters and numbers for finiteness,
  so invalid values fail at write time rather than producing unreadable output.
- Model setters validate ranges and reject invalid enum-like values with
  `Exception\InvalidArgumentException`.
