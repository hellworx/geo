# Algorithms

`Geo\Algorithm` contains dependency-free static helpers. This guide documents
their units, tolerances and edge cases.

Shared conventions:

- Distances and tolerances are in meters.
- `Position` is longitude, latitude, optional altitude, then extra ordinates.
- Altitudes are in meters.
- Track and route gaps are never bridged implicitly.
- All entry points are static and safe to call repeatedly.

See the runnable scripts in [`examples/`](../examples/):

- `coordinates.php`
- `track-length.php`
- `gpx-stats-streaming.php`
- `gpx-simplify.php`

## Distance

`Geo\Algorithm\Distance` measures between `Position` values and over model
objects.

### Single measurements

| Method | Formula |
|---|---|
| `haversine($a, $b, $radius = Distance::EARTH_RADIUS)` | Great-circle distance on a sphere |
| `vincenty($a, $b, $maxIterations = 200, $tolerance = 1e-12)` | Vincenty inverse formula on WGS84 |
| `between($a, $b, $method = 'haversine')` | Dispatches to `haversine` or `vincenty` |

- `Distance::EARTH_RADIUS` is `6371008.8` m, the IUGG mean Earth radius.
- `haversine()` requires a finite radius greater than zero.
- `vincenty()` uses the WGS84 semi-major axis `6378137.0`, flattening
  `1 / 298.257223563`, and throws `Geo\Exception\ConvergenceException` when
  the iteration does not converge. Nearly antipodal points are the usual cause.
- Antimeridian differences are handled by the spherical/ellipsoidal math; a
  longitude jump of 359 degrees is a short distance, not a long one.

### Distance over objects

| Method | What it measures |
|---|---|
| `positions(array $positions, $method)` | Sum over consecutive positions |
| `lineString(LineString $line, $method)` | The line's positions |
| `route(Route $route, $method)` | Typed route points, in order |
| `track(Track $track, $method)` | Sum per segment; gaps between segments are not bridged |
| `geometry(Geometry $geometry, $method)` | Lines, rings, multi-parts and collections |
| `document(Document $document, $method)` | Every route, track and generic geometry |

Notes:

- A `Polygon` or `MultiPolygon` length is its perimeter, not its area.
- `Point`, `MultiPoint` and waypoints contribute no distance.
- `document()` measures a route or track from its typed points, so its derived
  geometry is not counted twice.
- Unknown `$method` values throw `InvalidArgumentException` when a measurement
  is actually attempted. A document or sequence with fewer than two positions
  performs no measurement, so an unknown method may pass unnoticed there.

## Coordinate parsing and formatting

### `CoordinateParser::parse(string $value): Position`

Input is latitude first, longitude second, as people usually write it:

```php
use Geo\Algorithm\CoordinateParser;

$position = CoordinateParser::parse('50.06465, 19.94498');
$position = CoordinateParser::parse("50°3'52.74\"N 19°56'41.93\"E");
$position = CoordinateParser::parse('N 50.06465 E 19.94498');
$position = CoordinateParser::parse('19.94498E, 50.06465N'); // longitude first
```

- Hemispheres may lead or trail each component: `N`, `S`, `E`, `W`.
- Without hemisphere letters the first value is the latitude.
- Hemisphere letters also identify the axes, so a longitude-first pair is
  recognised when the letters or ranges make it unambiguous.
- Both signed values and `S`/`W` negatives are accepted.
- A negative number combined with `N` or `E` is rejected as contradictory.
- A pair with two latitudes or two longitudes is rejected.
- Minutes and seconds must be in `[0, 60)`.
- Latitude must be within `[-90, 90]` and longitude within `[-180, 180]`.
- Conflicting leading and trailing hemispheres for one component are rejected.

### `CoordinateFormatter::format()`

```php
use Geo\Algorithm\CoordinateFormatter;

CoordinateFormatter::format($position);                              // DD
CoordinateFormatter::format($position, CoordinateFormatter::DDM);    // degrees + minutes
CoordinateFormatter::format($position, CoordinateFormatter::DMS);    // degrees + minutes + seconds
CoordinateFormatter::format($position, CoordinateFormatter::DD, 4, false); // signed, no letter
```

- Output is latitude first.
- Precision is the number of decimal places for the selected unit: degrees for
  `DD`, minutes for `DDM`, seconds for `DMS`.
- `$hemisphere = true` (default) appends `N`/`S`/`E`/`W`; `false` emits a signed
  value without a letter.
- Rounding carries into the next unit (`59.999999'` becomes the next degree, and
  the same for seconds).
- A value that rounds to zero loses its sign.
- An unknown format name or negative precision throws
  `Geo\Exception\InvalidArgumentException`.

## Simplify

`Geo\Algorithm\Simplify` implements iterative Ramer-Douglas-Peucker
simplification.

| Method | Returns |
|---|---|
| `indices(array $positions, float $tolerance)` | Indexes of retained positions |
| `positions(array $positions, float $tolerance)` | Retained `Position` objects |
| `lineString(LineString $line, float $tolerance)` | A new `LineString` |

- `$tolerance` is the maximum allowed perpendicular distance in meters. It must
  be finite and non-negative.
- With zero tolerance, collinear points are dropped but any point with a
  non-zero deviation is kept.
- Series with zero, one or two positions are returned unchanged.
- The first and last positions are always kept.
- Distances are measured from the point to the great-circle minor arc between
  the current segment endpoints. Antimeridian crossings and polar cases use
  spherical vectors rather than a raw longitude difference.
- Coincident or exactly antipodal endpoints have no unique arc; the nearer
  endpoint distance is used in that case.
- `lineString()` preserves the source bbox and foreign members. It does not
  carry per-point times, elevations or extensions: simplification works on
  `Position` values, so the caller must keep the original point objects when
  those fields matter.
- The algorithm is iterative, not recursive, so deep tracks do not grow the PHP
  call stack. Worst-case running time is quadratic in the number of positions.

## Statistics

`Geo\Algorithm\Statistics::analyze(Document $document, string $method = 'haversine')`
returns a `StatisticsResult`.

| Result | Meaning |
|---|---|
| `getFeatureCount()` | All document features, including generic GeoJSON features |
| `getWaypointCount()`, `getRouteCount()`, `getTrackCount()` | Typed GPS feature counts |
| `getSegmentCount()` | Track segments across all tracks |
| `getPointCount()` | GPS points only: waypoints, route points and track points |
| `getLength()` | Total measured length in meters |
| `getRouteLengths()`, `getTrackLengths()`, `getSegmentLengths()` | Per-feature and per-segment lengths |
| `getBounds()` | `Metadata\Bounds` over all collected positions, or `null` |
| `getStartTime()`, `getEndTime()` | Earliest and latest GPS point time |
| `getElapsedSeconds()` | `end - start`, including fractional seconds |
| `getMovingSeconds()` | Union of timed, positive-distance intervals |
| `getStoppedSeconds()` | `elapsed - moving`, floored at zero |
| `getMinElevation()`, `getMaxElevation()` | Elevation range, or `null` |
| `getElevationGain()`, `getElevationLoss()` | Positive and negative elevation deltas |
| `getMaxSpeed()` | Fastest timed positive-distance step, or `null` |
| `getAverageSpeed()` | Timed distance divided by moving seconds, or `null` |

Details:

- Elevation deltas reset at each waypoint, route, track segment and generic
  geometry boundary, so a gap does not create a huge gain or loss.
- Speed uses only consecutive GPS points that have a `DateTimeImmutable` time.
  A non-positive time step is ignored. A timed step with zero distance reports
  zero speed when no faster step exists.
- No smoothing is applied; GPS jitter is reflected in the raw values.
- Moving time is the union of intervals where distance increased, so overlapping
  or out-of-order sample times are not double-counted.
- Bounds use the smallest longitude interval that contains all positions. On an
  antimeridian-crossing track, `minLongitude` may therefore be greater than
  `maxLongitude`.
- Empty documents return zero counts, zero lengths and `null` times, speeds,
  elevations and bounds.

### Limitation: generic `coordTimes`

Time statistics read only `Model\GPS` objects. A generic GeoJSON/KML `Feature`
with a `coordTimes` property contributes positions, length and bounds, but:

- `getPointCount()` stays `0` for those positions;
- start/end time stays `null`;
- moving time, max speed and average speed stay `null` or zero.

Use `Model\GPS\Waypoint`, `Route` and `Track` (or convert through GPX) when
time and speed statistics are required.

### Method validation

`analyze()` accepts `'haversine'` (default) and `'vincenty'`. As with
`Distance`, an unknown method is only rejected when a measurement is attempted,
so an empty document does not validate it.
