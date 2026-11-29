# GPX 1.1

GPX is read into and written from the shared [`Model\Document`](Model.md).
GPX-specific structure stays in the `Model\GPS` classes. Output is strict
GPX 1.1 and validates against the bundled schema.

## Mapping

| GPX | Model |
|---|---|
| `gpx/@version`, `@creator` | `Document::getVersion()`, `getCreator()` |
| `metadata/*` | `Model\Metadata`, `Person`, `Copyright`, `Link`, `Bounds` |
| `wpt` | `Model\GPS\Waypoint` (a feature) |
| `rte` / `rtept` | `Model\GPS\Route` / `RoutePoint` (a feature) |
| `trk` / `trkseg` | `Model\GPS\Track` / `TrackSegment` (a feature) |
| `trkpt` | `Model\GPS\TrackPoint` |
| `extensions` at any level | `Model\Extension\ExtensionBag` |

All `wptType` fields are modelled: elevation, time, magnetic variation, geoid
height, name, comment, description, source, links, symbol, type, fix,
satellites, HDOP/VDOP/PDOP, DGPS age and station id. Track segments stay
separate; gaps are never bridged.

Every waypoint, route and track is stored in the one `Document::getFeatures()`
list. Use `instanceof` to select GPS types; there are no parallel waypoint,
route or track collections.

## Extensions

Unknown extension XML is preserved in document order, including attributes,
mixed text and CDATA, and namespace declarations needed by QName attributes.
Matching is by namespace URI, not prefix, so `gpxtpx:hr` and `ns3:hr` are the
same extension when their URIs match.

`Geo\Model\Extension\TrackPointExtension` provides helpers for the common
Garmin `hr`, `cad` and `atemp` values; the generic extension tree remains the
source of truth.

```php
use Geo\Model\Extension\TrackPointExtension;

$point->getExtensions()->add(TrackPointExtension::create(148, 86, 21.5));
$hr = TrackPointExtension::heartRate($extension);
```

## Streaming

`GPXReader::stream()` yields array events with the event name under `event` and
the typed object under `value`. It keeps only the current element in memory.

| Event | Value |
|---|---|
| `GPXReader::DOCUMENT_START` | `Document` with creator and version |
| `GPXReader::METADATA` | `Metadata` |
| `GPXReader::WAYPOINT` | `Waypoint` |
| `GPXReader::ROUTE_START` / `ROUTE_POINT` / `ROUTE_END` | `Route`, `RoutePoint`, `Route` |
| `GPXReader::TRACK_START` / `TRACK_SEGMENT_START` / `TRACK_POINT` / `TRACK_SEGMENT_END` / `TRACK_END` | `Track`, `TrackSegment`, `TrackPoint`, `TrackSegment`, `Track` |
| `GPXReader::DOCUMENT_END` | `Document` with accumulated root extensions |

The `ROUTE_END`, `TRACK_SEGMENT_END` and `TRACK_END` values are lightweight
markers: they carry the object's own metadata but not the points already
yielded as separate events. Consumers that need the points must accumulate the
intermediate events.

```php
use Geo\GPX\GPXReader;

foreach ((new GPXReader())->stream('huge.gpx') as $event) {
    if ($event['event'] === GPXReader::TRACK_POINT) {
        $point = $event['value']; // Model\GPS\TrackPoint
    }
}
```

Use `GPXWriter::apply()` to replay reader events without building a full
document:

```php
use Geo\GPX\GPXWriter;

$writer = new GPXWriter();
$writer->start('copy.gpx', 'my-app');
foreach ((new GPXReader())->stream('huge.gpx') as $event) {
    if ($event['event'] !== GPXReader::WAYPOINT) {
        $writer->apply($event);
    }
}
$writer->end();
```

For generated data, call `start()` (file) or `startString()` (memory), then the
GPX element methods in schema order, then `end()`. `end()` returns the XML for
`startString()` and `null` for `start()`. Out-of-order calls raise
`Geo\Exception\LogicException`.

Both `writeFile()` and `start()` write to a sibling temporary file and rename
it over the destination in `end()`, so a validation or I/O failure never
truncates an existing GPX file.

Preserved `extensions` subtrees are an exception to point-level memory: each
subtree is materialised whole, bounded to 128 nesting levels and 8 MiB of
markup/content per `extensions` element. Full-document and streaming modes
share the XML helper layer and field parsers, but use separate route/track
parsing loops.

## GeoJSON conversion properties

The GeoJSON writer marks GPS features with properties that make a round-trip
possible:

| GPX | GeoJSON properties |
|---|---|
| waypoint | `gpxType = "waypoint"`, one-element `coordTimes` when timed |
| route | `gpxType = "route"`, `coordTimes` |
| track segment | `gpxType = "track"`, `gpxTrack`, `gpxSegment`, `coordTimes` |

`gpxTrack` is collision-free: the first track may use its name, while duplicate
names use `track-<index>`. Features sharing `gpxTrack` merge back into one track
ordered by `gpxSegment`. A one-point segment becomes a GeoJSON `Point`.

## Intentional data loss

GPX fields survive only when the target model has a matching field:

| Target | Lost or degraded |
|---|---|
| GeoJSON | `magvar`, `geoidheight`, `fix`, `sat`, `hdop`, `vdop`, `pdop`, `ageofdgpsdata`, `dgpsid`; root metadata; point-level route/track metadata; extensions |
| KML | point scalar fields that are not strings; extension trees; root metadata other than name and description; point-level route/track metadata |
| Both | links on features that the target format cannot express; empty tracks and segments produce no feature |

KML keeps the visible description: KML `<description>` is read as
`properties.description` and written to GPX `<desc>`, while GPX `<desc>` is
written as KML `<description>` rather than duplicated in `ExtendedData`.

## Validation

- Longitudes use the schema range `[-180, 180)`; `fix` and magnetic variation
  are range-checked.
- Timestamps must be valid XML dateTime values with uppercase `T`/`Z` when
  present. A timezone is optional and is interpreted as UTC when omitted.
  Timezone offsets are limited to XML Schema's `±14:00`.
- Fractional-second text is preserved on round-trip.
- Strings are checked for valid XML 1.0 characters.
- Readers never fetch `xsi:schemaLocation` and reject DTDs.
- A foreign element named `wpt` or `metadata` is ignored, not misread as GPX.
- Generated output is validated against `gpx.xsd` in the test suite.
