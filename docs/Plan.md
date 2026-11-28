# GeoData PHP Library — Implementation Plan

Status: in progress (phases 0-3 and 5 complete; phase 4 complete except incremental GPX writer; KML/KMZ pending)  
Date: 2026-11-28  
Target project document: `docs/Plan.md`

## 1. Objective

Build `hellworx/geodata` as a dependency-free PHP 8.0+ library with:

- A format-agnostic POPO data model.
- Complete GPX 1.1 core and metadata support, including arbitrary vendor
  extensions and explicit Garmin/Strava interoperability.
- Complete RFC 7946 GeoJSON support.
- Complete OGC KML 2.3 support (whose XML namespace remains KML 2.2), Google
  `gx` extensions, and KMZ archive/resource support.
- A streaming GPX API capable of processing files larger than 100 MiB without
  loading the entire document into memory.
- Coordinate, distance, statistics, and LineString simplification algorithms.
- Comprehensive PHPUnit tests, conversion examples, and user documentation.
- No third-party runtime Composer packages.

The work is intentionally split into small, independently verified milestones.
Do not implement all formats in one large change.

## 2. Research conclusions and design decisions

### 2.1 A single lowest-common-denominator model is insufficient

GPX, GeoJSON, and KML overlap in geometry but not in semantics:

- GPX has waypoints, routes, segmented tracks, per-point GPS fix data, and XML
  extension points at several levels.
- GeoJSON has Feature/FeatureCollection semantics, nullable geometry and
  properties, bounding boxes, foreign members, and nested GeometryCollections.
- KML also describes presentation and browsing behavior: nested containers,
  styles, views, overlays, models, regions, links, updates, extended data,
  tours, and archive resources.

Therefore the model will have four cooperating layers, all below
`GeoData\Model`:

1. **Geospatial core** — positions and standard geometry types.
2. **Feature/document model** — common identity, descriptive metadata,
   properties, hierarchy, and geometry association.
3. **GPS and presentation concepts** — segmented tracks/routes and KML-style
   visualization objects where they have a real domain meaning.
4. **Lossless extension representation** — arbitrary namespaced XML content and
   arbitrary foreign JSON members. Unknown data is preserved rather than
   discarded.

This avoids both extremes: a geometry-only model that loses information, and a
fully generic node tree that makes normal geospatial work inconvenient.

### 2.2 Round-trip guarantee

Define two different guarantees explicitly:

- **Same-format semantic round-trip:** `read -> write -> read` preserves the
  source model, including unknown extensions/foreign members. XML namespace
  prefixes, insignificant whitespace, attribute order, and JSON formatting are
  not guaranteed to be byte-identical.
- **Cross-format conversion:** map all concepts for which the target has an
  equivalent. Never claim that GPX, GeoJSON, and KML are mutually lossless.
  Unsupported target concepts must be omitted deliberately and reported by the
  example/conversion code, not silently represented as something incorrect.

### 2.3 Coordinate conventions

The internal `Position` uses:

- Longitude/easting first, latitude/northing second, in decimal degrees.
- Optional altitude/elevation in meters.
- Optional additional numeric ordinates for tolerant GeoJSON round-trips;
  their meaning is intentionally unspecified.

Adapters convert GPX `lat`/`lon` attributes and KML/GPX coordinate ordering to
this convention. No implicit geoid/ellipsoid vertical-datum transformation is
performed: GeoJSON, KML, and real-world GPX producers do not all use identical
altitude semantics, and a dependency-free library has no geoid grid data.

WGS84 is the only initial CRS. Legacy GeoJSON `crs` is not resurrected as an
active CRS mechanism. Projection and datum transformation are out of scope.

### 2.4 Full-load and streaming APIs are separate

`Reader::readFile()` returns a complete `Model\Document`; its memory use is
necessarily proportional to the model size. Constant-memory processing is
provided by an explicit streaming API, not by a false promise about full model
materialization.

XML readers use `XMLReader`; XML writers use `XMLWriter`. Neither SimpleXML nor
DOM is used to load a whole GPX document. DOM may be used only for a small,
bounded extension subtree if that simplifies implementation.

For the GPX stream API, emit point-level events so even one track containing
millions of points does not need to be materialized. Track/route/segment start
and end events preserve structure. The normal full-load reader can be built on
the same parser.

For PHP versions where `XMLReader`/`XMLWriter` cannot directly consume a PHP
stream, large-file streaming guarantees apply to file paths. String APIs are
convenience APIs and are intentionally memory-bound. A stream convenience API,
if added, may spool to a temporary file with bounded memory and must clean it
up.

### 2.5 Vendor extensions and unknown data

XML processing is namespace-aware. Match namespace URI plus local name, never
an assumed prefix. For example, `gpxtpx`, `ns3`, and another prefix may all
identify Garmin TrackPointExtension v1.

A generic XML extension node stores:

- Namespace URI, local name, and optional preferred prefix.
- Ordered, namespace-aware attributes.
- Ordered children, including text/CDATA/mixed content and nested elements.

The extension representation is the authoritative preservation mechanism.
Helper codecs may expose normalized sensor values (heart rate, cadence,
temperature, power, etc.) without creating a second mutable source of truth.
Factories can generate common Garmin/Strava-compatible extension nodes for new
documents.

### 2.6 Security and robustness

- Disable network access during XML parsing; use `LIBXML_NONET`.
- Do not enable entity substitution. Reject DTD/entity-based input to avoid XXE
  and entity expansion attacks.
- Never fetch `xsi:schemaLocation` URLs while reading.
- Treat XML parse failures and invalid UTF-8 as explicit parse exceptions with
  useful location/context where available.
- KMZ reading must not extract untrusted paths to disk. Read entries through
  `ZipArchive`, cap entry count/uncompressed sizes/compression ratios, reject
  unsupported encrypted entries, and protect against archive bombs.
- Resource URIs are resolved inside the archive without fetching remote URLs.
- JSON decoding uses exceptions and preserves zero fractions when encoding.
  Invalid UTF-8, non-finite floats, duplicate/conflicting model values, and
  unsupported values fail clearly.

## 3. Proposed source layout

```text
src/GeoData/
├── Model/
│   ├── Document.php
│   ├── Feature.php
│   ├── Container.php
│   ├── Metadata.php
│   ├── Geometry/
│   │   ├── Position.php
│   │   ├── Point.php
│   │   ├── MultiPoint.php
│   │   ├── LineString.php
│   │   ├── MultiLineString.php
│   │   ├── LinearRing.php
│   │   ├── Polygon.php
│   │   ├── MultiPolygon.php
│   │   └── GeometryCollection.php
│   ├── GPS/
│   │   ├── Waypoint.php
│   │   ├── WaypointData.php
│   │   ├── Route.php
│   │   ├── Track.php
│   │   ├── TrackSegment.php
│   │   └── TrackPoint.php
│   ├── Presentation/
│   │   ├── Style and StyleMap objects
│   │   ├── Camera, LookAt, TimeSpan, TimeStamp
│   │   ├── Region, Lod, LatLon(Alt)Box
│   │   ├── NetworkLink, Link, Update objects
│   │   ├── GroundOverlay, ScreenOverlay, PhotoOverlay
│   │   ├── PlacedModel and resource location objects
│   │   └── Tour/playlist objects for gx support
│   ├── Data/
│   │   ├── ExtendedData, Schema, fields and values
│   │   └── Resource and ResourceRepository
│   └── Extension/
│       ├── ExtensionBag.php
│       └── XmlElement.php
├── GPX/
│   ├── Reader.php
│   ├── Writer.php
│   ├── StreamEvent.php
│   └── Extension/             # known vendor codecs/factories only
├── GeoJSON/
│   ├── Reader.php
│   └── Writer.php
├── KML/
│   ├── Reader.php
│   └── Writer.php
├── KMZ/
│   ├── Reader.php
│   └── Writer.php
├── Algorithm/
│   ├── Distance.php
│   ├── CoordinateParser.php
│   ├── CoordinateFormatter.php
│   ├── Statistics.php
│   └── Simplify.php
├── Exception/
└── GeoData.php                # optional small facade; no format magic required
```

This is a logical layout, not a requirement to create empty classes up front.
Each phase adds only classes it implements and tests.

### Model rules

- POPOs: typed properties/arguments/returns, no framework base class, no magic
  getters/setters, no runtime package dependencies.
- Stay compatible with PHP 8.0: no readonly properties, enums, or other 8.1+
  syntax. Class constants represent finite format values where useful.
- Validate constructor invariants (finite numeric values, coordinate ranges,
  required geometry nesting) without rejecting tolerated real-world input that
  the relevant specification says parsers should accept.
- Keep nullable and empty values distinct. Examples: GeoJSON `geometry: null`,
  `properties: null`, empty GeometryCollection, and absent bbox are different.
- Keep track segments separate; never join across GPS gaps implicitly.
- Routes and tracks retain per-point metadata rather than collapsing early to
  coordinate arrays.
- GeoJSON JSON objects are represented distinctly from JSON lists (for example,
  `stdClass` versus list arrays) so `{}` and `[]` survive round-trips.
- Feature identifiers preserve their scalar JSON type rather than coercing all
  IDs to strings.

## 4. Reader/writer API

Start with predictable, non-magical APIs:

```php
interface ReaderInterface
{
    public function readFile(string $path): GeoData\Model\Document;
    public function readString(string $contents): GeoData\Model\Document;
}

interface WriterInterface
{
    public function writeFile(GeoData\Model\Document $document, string $path): void;
    public function writeString(GeoData\Model\Document $document): string;
}
```

Format classes are `GeoData\GPX\Reader`, `GeoData\GPX\Writer`, etc. Automatic
format detection is not needed initially.

GPX adds a streaming entry point conceptually like:

```php
foreach ($reader->stream($path) as $event) {
    // metadata, waypoint, route/track/segment boundaries, point, extensions
}
```

Its writer counterpart incrementally accepts the same structural operations.
Exact method signatures are fixed with tests before implementing the parser.
Events must not expose internal parser state or require callers to retain the
whole document.

All writers emit deterministic, valid output and escape user content. Readers
accept local files only unless the caller explicitly supplies contents; they do
not silently fetch remote resources.

## 5. Format coverage

### 5.1 GPX 1.1

Implement every GPX 1.1 core field, including:

- Root: `version="1.1"`, required `creator`, root extensions.
- Metadata: name, description, author/person, email, copyright/year/license,
  links, time, keywords, bounds, extensions.
- Waypoint/route-point/track-point: latitude, longitude, elevation, time,
  magnetic variation, geoid height, name, comment, description, source, links,
  symbol, type, fix, satellites, HDOP, VDOP, PDOP, DGPS age/station,
  extensions.
- Route: common descriptive fields, number, type, extensions, ordered route
  points.
- Track: common descriptive fields, number, type, extensions, ordered segments;
  segment points and segment extensions.

Vendor interoperability fixtures and helpers cover at least:

- Garmin TrackPointExtension v1 and v2 (`hr`, `cad`, temperatures, depth,
  speed/course/bearing where defined), including arbitrary namespace prefixes.
- Garmin GpxExtensions v3 and common waypoint/route/track extensions.
- Strava exports using Garmin extensions.
- Cluetrust and Strava-recognized general sensor tags (`heartrate`, `cadence`,
  `distance`, `temp`/`atemp`, `power`) as preservation fixtures.
- Nested/unknown vendor XML at every GPX extension point.

Do not hard-code support to only a list of known vendors. Unknown namespaced
XML must survive. Do not require schema URLs to exist or be reachable.

### 5.2 GeoJSON (RFC 7946)

Support all root object forms and all seven geometry types:

- Geometry root, Feature root, and FeatureCollection root.
- Point, MultiPoint, LineString, MultiLineString, Polygon, MultiPolygon,
  GeometryCollection (including empty/nested collections).
- Nullable Feature geometry and properties.
- String/numeric Feature IDs.
- Arbitrary nested JSON property values.
- Bbox on every GeoJSON object type, including 3D and antimeridian-spanning
  boxes.
- Foreign members on every GeoJSON object, preserving arbitrary descendants
  without interpreting foreign objects that happen to look like geometries.
- Empty coordinate arrays tolerated on read as allowed by RFC 7946 processing
  guidance; strict output validation is configurable if needed.
- Additional position ordinates preserved without assigning semantics.
- Polygon ring closure is checked when producing valid output; old/incorrect
  ring winding is tolerated on read, not used as a reason to reject data.
- Longitude/latitude axis order and numeric precision tests, including
  antimeridian and polar coordinates.

### 5.3 KML 2.3 / KML 2.2 namespace and Google gx

Coverage is tracked against OGC clauses and fixtures, not just common examples:

- Object/Feature identity and common fields: name, visibility, open, address,
  phone number, Snippet, description (including HTML/mixed content), styleUrl,
  inline/shared styles, Region, Metadata/ExtendedData, Atom author/link, xAL
  AddressDetails.
- Containers: Document and Folder with arbitrary nesting.
- Placemark and geometries: Point, LineString, LinearRing, Polygon,
  MultiGeometry, Model, altitude modes, extrude/tessellate, coordinates.
- `gx:Track`, `gx:MultiTrack`, `when`, `gx:coord`, `gx:angles`, and
  `gx:SimpleArrayData`/schema-backed sensor arrays.
- Overlays: GroundOverlay, ScreenOverlay, PhotoOverlay, Icon, draw order,
  rotation, view volume, image pyramids, and `gx:LatLonQuad`.
- Views and time: Camera, LookAt, TimeStamp, TimeSpan, gx time primitives,
  viewer options; preserve partial ISO date forms allowed by KML.
- Styles: Style, StyleMap/Pair, IconStyle, LabelStyle, LineStyle, PolyStyle,
  BalloonStyle, ListStyle, ItemIcon, color/colorMode, hotSpot and units.
  Preserve KML `aabbggrr` color ordering.
- Regions: Region, Lod, LatLonBox, LatLonAltBox and altitude bounds/modes.
- Links: NetworkLink, Link/Icon refresh fields, NetworkLinkControl,
  Update/Change/Create/Delete, refresh/view/http query fields.
- Extended data: Data, SchemaData, SimpleData, Schema/SimpleField,
  `gx:SimpleArrayField`, display names, arbitrary foreign XML.
- Tours: `gx:Tour`, Playlist, FlyTo, AnimatedUpdate, TourControl, Wait,
  SoundCue, ViewerOptions and associated values.
- Deprecated but valid components remain readable/writable.
- Unknown extension namespaces survive through the generic XML representation.

Typed POPOs are provided for standard concepts. Rare foreign extensions can
remain generic XML nodes; this still counts as full read/preserve/write support
and avoids hundreds of vendor-specific classes.

### 5.4 KMZ

- ZIP archive containing one main KML document (write `doc.kml` by default) and
  optional images, models, textures, sounds, and other resources.
- Reader locates the main KML deterministically (prefer root `doc.kml`; apply a
  documented fallback compatible with common KMZ files).
- Resolve relative resource links against the main KML entry and expose an
  in-memory/lazy resource repository to the KML model.
- Writer packages the KML plus resources and rewrites only explicitly managed
  archive links. External HTTP(S) links remain external.
- Duplicate names, missing/corrupt main KML, multiple KML candidates, path
  traversal names, absolute paths, encrypted entries, and resource size limits
  have explicit behavior and tests.
- No temporary extraction of the whole archive is required.

## 6. Algorithms

### 6.1 Distance

- `Distance::haversine(Position $a, Position $b): float` using a documented
  mean Earth radius and returning meters.
- `Distance::vincenty(...): float` using WGS84 ellipsoid inverse distance.
- Define coincident points, equatorial cases, antimeridian crossing, poles,
  nearly antipodal non-convergence, and iteration limits. Non-convergence has
  an explicit exception/result; never loop indefinitely.
- `Distance::lineString(LineString $line, string $method = ...): float` sums
  adjacent positions without bridging separate track segments.
- Optional 3D length is a separate, documented choice; default length is over
  the ellipsoid/sphere horizontally.

### 6.2 Coordinate parsing and formatting

- Parse signed decimal degrees (DD), degrees/decimal minutes (DDM), and
  degrees/minutes/seconds (DMS), with hemisphere suffix/prefix and common
  degree/minute/second symbols and ASCII fallbacks.
- Validate latitude [-90, 90], longitude [-180, 180], minute/second ranges,
  finite values, and contradictory sign/hemisphere input.
- Format DD, DDM, and DMS with configurable precision, hemisphere or signed
  output, and locale-independent decimal separators.
- Correct rounding carry (for example, 59.9999 seconds becomes the next minute)
  and normalize negative zero.
- Keep parsing separate from formatting so both are independently testable.

### 6.3 Statistics

Produce a POPO statistics result with:

- Feature/waypoint/route/track/segment/point counts.
- Total and per-segment/per-track lengths.
- Bounds, including an explicit antimeridian policy.
- Start/end time, elapsed time, moving/stopped time when timestamps permit.
- Elevation min/max and cumulative gain/loss when elevation exists.
- Average/max speed only where distance and time are available.
- Missing time/elevation and non-monotonic timestamps handled explicitly.

Provide a streaming GPX statistics consumer so a >100 MiB file can be measured
without creating a `Document`.

### 6.4 LineString simplification

- Iterative Ramer–Douglas–Peucker (RDP), tolerance in meters.
- Use geodesic/cross-track distance appropriate for longitude/latitude rather
  than naive Euclidean degrees.
- Preserve first/last points and their associated timestamps/metadata.
- Never bridge separate track segments; simplify each independently.
- Handle 0/1/2 points, zero/negative tolerance, repeated coordinates,
  antimeridian, poles, and high point counts without recursive stack growth.
- Document that RDP materializes one LineString and has worst-case O(n²) time;
  constant-memory whole-file simplification is not promised.

## 7. Testing strategy

Tests mirror source namespaces below `test/GeoData/Test`; reusable small input
files live below `test/fixtures`. Generated large files and output remain in a
temporary directory and are never committed.

### 7.1 General tests

- Constructor/invariant tests for every model class.
- Reader success and malformed-input tests; writer output parsed back and
  compared semantically.
- Every public algorithm method has normal, boundary, and failure tests.
- All formats test empty/minimal documents and Unicode/HTML/special characters.
- No test depends on network access, current locale, current timezone, or the
  host's current time.
- PHPUnit tests run on all CI-supported PHP versions. PHP 8.0 retains its
  runtime/lint/smoke job because PHPUnit 10+ requires newer PHP.

### 7.2 GPX tests

- One exhaustive core fixture with every metadata/waypoint/route/track field.
- One fixture per vendor family plus alternate namespace prefixes.
- Unknown nested extensions at root, metadata, waypoint, route, track, segment,
  and track point.
- Semantic `read -> write -> read` comparisons, including extension XML.
- Invalid coordinates, timestamps, XML, DOCTYPE/XXE, missing required creator,
  truncated input, and real-world recoverable quirks.
- Verify no HTTP schema fetch occurs.
- Stream event ordering and equivalence with full-load parsing.

### 7.3 GeoJSON tests

- Data-provider coverage for every geometry and root type.
- Nulls, IDs, properties, bbox, foreign members, nested collections, additional
  ordinates, empty coordinates, ring tolerance, numeric precision.
- Malformed JSON and invalid coordinates/type/member combinations.
- Foreign objects named like GeoJSON geometries are not accidentally converted.
- Round-trip tests distinguish absent members, null, empty object, empty list,
  and zero/fractional numeric values.

### 7.4 KML/KMZ tests

- Fixture groups corresponding to every bullet in section 5.3.
- Official OGC examples/abstract test cases where licensing and size permit;
  otherwise small hand-written equivalents.
- Namespace-prefix independence, mixed HTML content, Atom/xAL, and unknown XML.
- Round-trip semantic model comparisons and XML well-formedness.
- KMZ fixtures generated during tests using `ZipArchive`; resource link and
  archive security cases included.

### 7.5 Large-file acceptance test

The acceptance test runs in the normal suite at a small size (2 MiB by default)
to prove the streaming logic quickly, and `make test-large` reruns the same
test with `GEODATA_LARGE_BYTES=104857600` in a dedicated CI job on scheduled or
manual runs:

1. Generate a GPX larger than 100 MiB in a temporary directory, including a
   single track with enough points to prove no whole-track materialization.
2. Run the streaming reader in a subprocess with a conservative fixed
   `memory_limit` (initial target 64 MiB; adjust only from measured baseline).
3. Count points and verify selected first/middle/last values and metadata.
4. Stream-write a similarly large output and stream-read it back.
5. Verify output correctness without loading the output as one PHP string.
6. Keep a much smaller generated streaming regression test in normal CI.

The large test is a release requirement. The 100+ MiB fixture itself is not
stored in git.

## 8. Conversion examples and documentation

Add small CLI examples under `examples/`:

- `gpx-to-geojson.php`
- `geojson-to-gpx.php`
- `gpx-to-kml.php`
- `kml-to-gpx.php`
- `kml-to-kmz.php` and `kmz-to-kml.php`
- `gpx-stats-streaming.php`
- `gpx-simplify.php`
- `coordinates.php`

Use small committed sample inputs and argument validation. Examples should
print/report concepts that cannot be represented in the selected target.

README documentation includes:

1. Installation and extension requirements.
2. Coordinate/order/altitude conventions.
3. Reading/writing each format with the common model.
4. Constructing a Feature/LineString/Track programmatically.
5. Preserving/accessing GPX extensions and GeoJSON foreign members.
6. KML styles/resources and KMZ packaging.
7. Streaming large GPX files, with the full-load memory caveat.
8. Distance, coordinate parsing/formatting, statistics, simplification.
9. Conversion limitations and round-trip guarantees.
10. Development/test commands.

Update `docs/Plan.md` checkboxes as phases complete. Update AGENTS.md with new
make targets, extension requirements, test groups, and source layout. Update
Makefile linting to include `examples`. Keep README examples executable and
test their CLI scripts in CI with fixture inputs.

## 9. Implementation milestones and ToDo list

Each milestone ends with `make check` green and focused tests for the new code.
Commit only when explicitly requested by the user.

### Phase 0 — Plan and support matrix

- [x] Add this plan as `docs/Plan.md`.
- [x] Add `docs/Formats.md` mapping every model concept to GPX/GeoJSON/KML/KMZ
      behavior, including lossy conversion rules.
- [ ] Record exact supported KML/gx elements in a coverage checklist derived
      from OGC KML 2.3 and the Google gx reference.
- [x] Decide/document PHP extension declarations: JSON and XMLReader/XMLWriter
      for their formats; `ext-zip` required only for KMZ. Prefer Composer
      `suggest` for optional format extensions while keeping core install free
      of third-party packages.
- [x] Add small legally redistributable fixtures; no downloaded test corpus at
      test runtime.

### Phase 1 — Core model and shared infrastructure

- [x] Implement Position and all standard geometry POPOs.
- [x] Implement Document, Feature, Container, Metadata, links, bounds, and
      common exceptions.
- [x] Implement GPS Waypoint/WaypointData, Route, Track, TrackSegment,
      TrackPoint without collapsing segments.
- [x] Implement ExtensionBag and namespace-aware mixed-content XmlElement.
- [x] Implement JSON-value conventions and foreign-member storage.
- [x] Add ReaderInterface/WriterInterface and deterministic input/output error
      handling.
- [x] Unit-test model invariants, extension mixed content, geometry traversal,
      nullable/empty distinctions, and PHP 8.0 syntax compatibility.

### Phase 2 — GeoJSON reader/writer

- [x] Implement all geometry/root types and FeatureCollection parsing.
- [x] Implement IDs, nullable geometry/properties, bbox, arbitrary properties,
      and foreign-member preservation.
- [x] Implement streaming-to-file writer for FeatureCollection features rather
      than building one huge JSON string.
- [x] Implement strict, informative JSON/model errors.
- [x] Add exhaustive geometry/foreign-member/bbox/round-trip/failure tests.
- [x] Add GeoJSON basic usage documentation.

### Phase 3 — GPX 1.1 core and vendor extensions

- [x] Implement XMLReader-based full-load parser using the same internal event
      machinery as streaming.
- [x] Implement all GPX metadata and waypoint fields.
- [x] Implement routes, tracks, segments, per-point data, and all extension
      locations.
- [x] Implement XMLWriter-based deterministic GPX writer in schema order.
- [x] Add Garmin/Strava/Cluetrust extension preservation fixtures and sensor
      helper codecs/factories.
- [x] Add namespace-prefix, unknown-extension, malformed XML, XXE, and semantic
      round-trip tests.
- [x] Add GPX basic usage and vendor-extension documentation.

### Phase 4 — Large GPX streaming

- [x] Define and test point-level StreamEvent ordering and ownership/lifetime.
- [x] Implement bounded-memory streaming reader with point and structural
      events.
- [ ] Implement incremental writer operations for metadata, waypoints, routes,
      tracks, segments, and points.
- [x] Add normal-CI generated stream regression test and subprocess memory
      guard.
- [x] Add a generated streaming acceptance test that runs at 2 MiB in normal CI
      and above 100 MiB through `make test-large` and its dedicated CI job.
- [x] Document full-load versus streaming memory behavior and temp-file
      behavior for non-file streams.

### Phase 5 — Algorithms

- [x] Implement/test Haversine and Vincenty distances and segment-aware length.
- [x] Implement/test DD/DDM/DMS parser and formatter, including rounding and
      invalid ranges.
- [x] Implement/test model statistics and streaming GPX statistics.
- [x] Implement/test iterative geodesic RDP LineString simplification.
- [x] Add algorithm examples and README formulas/units/tolerance documentation.

### Phase 6 — KML common model, reader, and writer

- [ ] Implement feature/container/placemark common fields and core geometries.
- [ ] Implement Camera/LookAt, time primitives, Region, and altitude modes.
- [ ] Implement complete style/style-map/list/balloon model and KML color rules.
- [ ] Implement links, overlays, placed models, and resource references.
- [ ] Implement ExtendedData/Schema and Atom/xAL/unknown XML preservation.
- [ ] Implement NetworkLinkControl and Update object graphs.
- [ ] Implement gx Track/MultiTrack/angles/SimpleArrayData and map them to the
      common GPS model without losing arrays or timestamps.
- [ ] Implement gx tours/playlists and all listed tour primitives.
- [ ] Verify the OGC/gx support matrix item by item; no silent drop of an
      unhandled element.
- [ ] Add exhaustive KML semantic round-trip, malformed-input, security, and
      namespace tests.

### Phase 7 — KMZ

- [ ] Implement secure ZipArchive reader and deterministic main-KML discovery.
- [ ] Implement lazy archive ResourceRepository and relative URI resolution.
- [ ] Implement KMZ writer with `doc.kml`, resources, safe archive paths, and
      deterministic link rewriting.
- [ ] Add resource round-trip, corrupt archive, missing document, duplicate,
      traversal, encryption, and size-limit tests.
- [ ] Document the `ext-zip` requirement and resource behavior.

### Phase 8 — Conversion examples and final hardening

- [ ] Add all CLI conversion examples with small sample data.
- [x] Test every example in CI and include examples in `make lint`.
- [x] Finish README task-oriented documentation and conversion limitations.
- [x] Review all readers for entity/network safety and all writers for escaping.
- [ ] Run full matrix, PHPStan, composer validation, normal coverage, and the
      >100 MiB acceptance test.
- [x] Verify no runtime Composer dependencies and no accidental downloaded
      runtime/test dependencies.
- [x] Update AGENTS.md, docs/Formats.md, and this plan's completion checkboxes.

## 10. Definition of done

The requested library is complete only when:

- GPX 1.1 core coverage includes every schema field and arbitrary extension
  preservation, verified by round-trip tests.
- GeoJSON coverage includes every RFC 7946 object/geometry capability listed
  above, including foreign members and bbox.
- The KML support matrix has no unimplemented core/gx category; KMZ includes
  resources and archive-security handling.
- A generated >100 MiB single-track GPX passes streaming read/write/statistics
  acceptance tests under the documented memory limit.
- Algorithms have known-answer and edge-case tests.
- Examples execute successfully in CI and README matches actual APIs.
- `make check`, `make test-large`, coverage, and all CI PHP jobs pass.
- No third-party runtime package is required.

## 11. Explicit non-goals for this iteration

- FIT, TCX, Shapefile, WKT, GML, CSV, database drivers, and network services.
- General CRS/database support or projection transformations.
- Geoid-grid altitude transformations.
- Byte-for-byte XML/JSON round-trips.
- A universal lossless cross-format conversion promise.
- Remote NetworkLink fetching or executing KML updates against remote servers.
- Constant-memory full-model materialization or constant-memory RDP.

These can be considered later without changing the core geometry contracts.

## 12. References

Primary references consulted on 2026-11-28:

- GPX 1.1 schema documentation: https://www.topografix.com/GPX/1/1/
- GPX application/extension guidance:
  https://www.topografix.com/gpx_for_developers.asp
- GPX validation guidance: https://www.topografix.com/gpx_validation.asp
- Garmin extension schema background (TrackPointExtension):
  https://www.garmin.com/xmlschemas/TrackPointExtensionv2.xsd
- Strava supported GPX upload extensions:
  https://developers.strava.com/docs/uploads/
- RFC 7946 GeoJSON: https://www.rfc-editor.org/rfc/rfc7946.html
- OGC KML 2.3 standard: https://docs.ogc.org/is/12-007r2/12-007r2.html
- OGC KML 2.3 abstract test suite:
  https://docs.ogc.org/ts/14-068r2/14-068r2.html
- Google KML/gx reference:
  https://developers.google.com/kml/documentation/kmlreference
- Google KMZ archive guidance:
  https://developers.google.com/kml/documentation/kmzarchives
- PHP XMLReader: https://www.php.net/manual/en/book.xmlreader.php
- PHP XMLWriter: https://www.php.net/manual/en/book.xmlwriter.php
- Vincenty inverse formula background:
  https://www.movable-type.co.uk/scripts/latlong-vincenty.html
