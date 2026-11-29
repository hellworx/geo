# GPX 1.1

GPX is read into and written from the format-neutral `Model\Document`, which
keeps GPX-specific structure in the [`Model\GPS` classes](Model.md#gps-objects).
Output is strict GPX 1.1.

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

`Geo\Model\Extension\TrackPointExtension` provides helpers for the common
Garmin `hr`, `cad` and `atemp` values; the generic extension tree remains the
source of truth.

```php
use Geo\Model\Extension\TrackPointExtension;

$point->getExtensions()->add(TrackPointExtension::create(148, 86, 21.5));
$hr = TrackPointExtension::heartRate($extension);
```

## Streaming

Both directions stream, which keeps memory bounded for ordinary point streams
(even above 100 MiB): `GPXReader::stream()` emits array events with one point at
a time, and `GPXWriter::apply()` replays them again, so copy and filter passes
never build a full document. Preserved `extensions` subtrees are an exception to
"one point at a time": each subtree is materialised whole before it is handed
over, bounded to a nesting depth of 128 and 8 MiB of markup/content per
`extensions` element. The event list, the incremental writer order and examples
are in [API.md](API.md#gpx-streaming). Full-document `readFile()` / `readString()`
and `writeFile()` / `writeString()` use the same parsing and writing core.

## Validation

- Longitudes use the schema range `[-180, 180)`; `fix` and magnetic variation
  are range-checked.
- Timestamps must be valid calendar dates; a timezone is optional and a value
  without one is interpreted as UTC. The original fractional-second text is
  preserved on round-trip and rejected if it is not an XML `dateTime`.
- Strings are checked for valid XML 1.0 characters.
- Readers never fetch `xsi:schemaLocation` and reject DTDs.
- A foreign element named `wpt` or `metadata` is ignored, not misread as GPX.
