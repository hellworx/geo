# GPX 1.1

GPX is read into and written from the format-neutral `Model\Document`, which
keeps GPX-specific structure in the `Model\GPS` classes. Output is strict
GPX 1.1.

## Mapping

| GPX | Model |
|---|---|
| `gpx/@version`, `@creator` | `Document::getVersion()`, `getCreator()` |
| `metadata/*` | `Model\Metadata`, `Person`, `Copyright`, `Link`, `Bounds` |
| `wpt` | `Model\GPS\Waypoint` |
| `rte` / `rtept` | `Model\GPS\Route` / `RoutePoint` |
| `trk` / `trkseg` | `Model\GPS\Track` / `TrackSegment` |
| `trkpt` | `Model\GPS\TrackPoint` |
| `extensions` (any level) | `Model\Extension\ExtensionBag` |

All `wptType` fields are modelled: elevation, time, magnetic variation, geoid
height, name, comment, description, source, links, symbol, type, fix,
satellites, HDOP/VDOP/PDOP, DGPS age and station id. Track segments stay
separate; gaps are never bridged.

## Extensions

Unknown extension XML is preserved in document order, including attributes,
mixed text/CDATA and namespace declarations needed by QName attributes.
Matching is by namespace URI, not prefix: `gpxtpx:hr` and `ns3:hr` are the
same extension when the URIs match.

`GeoData\GPX\Extension\TrackPointExtension` provides helpers for the common
Garmin `hr`, `cad` and `atemp` values; the generic extension tree remains the
source of truth.

```php
use GeoData\GPX\Extension\TrackPointExtension;

$point->getExtensions()->add(TrackPointExtension::create(148, 86, 21.5));
$hr = TrackPointExtension::heartRate($extension);
```

## Streaming

`readFile()` / `readString()` build a complete `Document`. Use `stream()` for
bounded-memory processing of large files:

```php
use GeoData\GPX\Reader;
use GeoData\GPX\StreamEvent;

foreach ((new Reader())->stream('huge.gpx') as $event) {
    if ($event->getName() === StreamEvent::TRACK_POINT) {
        $point = $event->getValue();
    }
}
```

Events: `documentStart`, `metadata`, `waypoint`, `routeStart`, `routePoint`,
`routeEnd`, `trackStart`, `trackSegmentStart`, `trackPoint`,
`trackSegmentEnd`, `trackEnd`, `documentEnd`. Points are emitted, never
accumulated.

`Writer` writes incrementally with `start()` (file) or `startString()` (memory),
then `writeMetadata()`, `writeWaypoint()`, `startRoute()`/`writeRoutePoint()`/
`endRoute()`, `startTrack()`/`startSegment()`/`writeTrackPoint()`/
`endSegment()`/`endTrack()`, and `end()`. Calls are validated against GPX
document order and throw `LogicException` out of order.

`Writer::newStream()` returns a `StreamWriter` that applies reader events:

```php
use GeoData\GPX\Reader;
use GeoData\GPX\Writer;

$writer = new Writer();
$writer->start('copy.gpx', 'my-app');
$stream = $writer->newStream();
foreach ((new Reader())->stream('huge.gpx') as $event) {
    $stream->apply($event);
}
$writer->end();
```

## Validation

- Longitudes use the schema range `(-180, 180)`; `fix` and magnetic variation
  are range-checked.
- Timestamps must be valid calendar dates; the original fractional-second
  text is preserved on round-trip.
- Strings are checked for valid XML 1.0 characters.
- Readers never fetch `xsi:schemaLocation` and reject DTDs.
- A foreign element named `wpt` or `metadata` is ignored, not misread as GPX.
