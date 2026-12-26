# AGENTS.md

## General rules
- Don't overengineer
- KISS - Keep It Simple Stupid
- YAGNI - You Ain't Gonna Need It
- Update AGENTS.md with relevant development information
- Update README.md and other docs when necessary
- Don't commit anything without human permission
- Ask human before any significant architectural question

## Project

Geo (`hellworx/geo`) is a small, dependency-free PHP library for converting
GPS data between GPX, GeoJSON, KML and KMZ. The namespace is `Geo\`.

The project is a deliberate rewrite of the former `GeoData` library:

- The new library lives in `src/` and `test/`.
- Work is tracked in `temp/Review.md`; keep it and the docs updated as code
  changes land.

Current state: feature complete for the documented formats, with the review
remediation phases applied. The code and docs are kept in sync; tests,
PHPStan level 8 and the examples gate every change.

## Target layout

```
src/Geo/
├── Algorithm/   CoordinateParser/Formatter, Distance, Simplify, Statistics
│                and StatisticsResult
├── Exception/   GeoException interface + concrete library exceptions
├── GeoJSON/     GeoJSONReader, GeoJSONWriter
├── GPX/         GPXReader, GPXWriter
├── KML/         KMLReader, KMLWriter
├── KMZ/         KMZReader, KMZWriter
├── OSF/         OSFReader (read-only GPX extraction)
├── Model/
│   ├── Document.php, Feature.php, FeatureInterface.php, Metadata.php,
│   │   TimeString.php
│   ├── Metadata/   Bounds, Copyright, Link, Person
│   ├── Extension/  ExtensionBag, TrackPointExtension, XmlAttribute,
│   │                XmlElement, XmlTreeReader/Writer
│   ├── Geometry/   GeoJSON geometry types, BoundingBox and Position
│   └── GPS/        Point, Waypoint, Route, RoutePoint, Track, TrackSegment,
│                   TrackPoint
├── ReaderInterface.php
└── WriterInterface.php
```

Tests live in `test/Geo/Test/` (namespace `Tests\Geo\`) and mirror the source
layout. Shared helpers and fixtures live under `test/Geo/Test/Support/` and
`test/Geo/Test/fixtures/`.

User documentation is `README.md` plus `docs/Model.md`, `docs/GPX.md`,
`docs/GeoJSON.md`, `docs/KML.md`, `docs/OSF.md` and `docs/Algorithms.md`. Keep API recipes in
the README, algorithm semantics in `docs/Algorithms.md`, and format
mapping/limits in the format guides; there is no separate general API guide.

## Conventions

- PHP 8.1 is the floor.
- Namespace `Geo\`; PSR-4 `"Geo\\": "src/Geo"`.
- Format acronyms are always upper case in namespaces, classes and files:
  `Geo\GPX\GPXReader`, `Geo\GeoJSON\GeoJSONWriter`, `Geo\KML\KMLReader`,
  `Geo\KMZ\KMZReader`. Never `Gpx`, `Kml`, `Kmz` or `GeoJson`.
- Exactly one reader and one writer class per format directory, except OSF
  which is reader-only (`OSFReader`). No converters, helpers or extra
  classes in `Geo/GPX`, `Geo/GeoJSON`, `Geo/KML`, `Geo/KMZ` or `Geo/OSF`.
- Conversion happens through the shared model: every reader returns the same
  `Document`, and every writer accepts it. There is no cross-format converter
  class.
- Throw only library exceptions from `Geo\Exception`. `GeoException` is the
  common interface; concrete classes extend their SPL counterparts
  (`InvalidArgumentException`, `LogicException`, `RuntimeException`, plus
  `ParseException` and `ConvergenceException` extending the library
  `RuntimeException`).
- No third-party runtime Composer dependencies. `ext-json`, `ext-xmlreader`
  and `ext-xmlwriter` are required; `ext-zip` is suggested and required only
  for KMZ.
- Library code must use `XMLReader`/`XMLWriter`, never DOM or SimpleXML.
- XML: `LIBXML_NONET`, reject DTDs, never fetch schema locations, validate
  XML 1.0 characters on output, reject trailing document content.
- Extensions are matched by namespace URI, not prefix. Preserve unknown data,
  mixed content and namespace declarations needed by QName attributes.
- `Position` order is longitude, latitude.
- Tracks keep segments separate; never bridge GPS gaps implicitly.
- Large files: keep bounded-memory paths for GPX (`stream()` /
  `start()/apply()/end()`), GeoJSON (`streamFeatures()` /
  `start()/writeFeature()/end()`), KML and KMZ. A single enormous geometry is
  still one in-memory feature; that limitation is documented. OSF has no
  streaming API: `OSFReader` reads each inner GPX entry one at a time with
  `ZipArchive::getFromName()` and `GPXReader::readString()`, flattening
  features into one `Document`; the decoded manifest is stored in the
  `Metadata` property `osf`. OSF ZIP validation mirrors `KMZReader` but is
  duplicated privately (no shared helper in a format directory).

## Model rules

- `Document` is the single root: metadata, one `list<FeatureInterface>`,
  optional bare geometry (GeoJSON root), root type, bbox, foreign members,
  creator/version and root extensions.
- `FeatureInterface` exposes id, geometry, properties and bbox.
  `GeoJSON` features and `Model\GPS\Waypoint/Route/Track` all implement it, so
  every writer can consume every reader output.
- Geometry follows GeoJSON: Point, MultiPoint, LineString, LinearRing,
  MultiLineString, Polygon, MultiPolygon, GeometryCollection.
- GPX fidelity lives in `Model\GPS`: every `wptType` field is typed, plus
  extensions at point, path, segment and root level.
- KML keeps no typed tree. KML/KMZ are exchange formats; styles, overlays,
  tours and network links are not modelled.

## Commands

```
make test        # PHPUnit with strict flags
make coverage    # PHPUnit coverage report in test/results (not a gate)
make lint        # php -l on src, test and examples
make phpstan     # PHPStan level 8 on src
make examples    # run CLI examples
make check       # test + lint + phpstan + examples + composer validate --strict
```

There is no coverage gate: `coverage-gate`, `COVERAGE_FLOOR` and the CI
coverage step were removed in Phase 0.

CI (`.github/workflows/ci.yml`) runs `make check` on PHP 8.1-8.5.
`composer.lock` is not committed; CI resolves dev dependencies per PHP
version. If a local lock goes stale after a `composer.json` change, remove it
or run `composer update` before `composer validate --strict`.

## Testing conventions

- The suite runs strict: `--fail-on-warning`, `--fail-on-notice`,
  `--fail-on-deprecation`, `--fail-on-risky` and `--fail-on-incomplete`.
  Tests must assert something and must not emit PHP diagnostics.
- Standards compliance is checked against the official schemas bundled in
  `test/Geo/Test/fixtures/xsd/`. Validation uses
  `DOMDocument::schemaValidate()` in tests only; library code stays stream
  based.
- Port the old GPX quirk regressions before changing GPX code: Garmin, Strava
  and Cluetrust extensions, arbitrary prefixes, QName attributes, mixed
  content, whitespace, sub-second times, `-180`/`+180`, writer reuse.
- Cross-format tests assert geometry, names, elevation and `coordTimes`, and
  document the fields that are intentionally lost.
- Large-file tests run a subprocess with a fixed `memory_limit`; keep one fast
  guard in the default suite and one >100 MB acceptance run.
- `LibraryRulesTest` enforces the naming, directory, exception and
  no-DOM/SimpleXML rules above.
