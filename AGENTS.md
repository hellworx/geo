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

GeoData (`hellworx/geodata`) is a small, dependency free PHP library for
geodata. PHP 8.1+, MIT, PSR-4. Spelling is `GeoData` everywhere.

Implemented: agnostic model, GeoJSON, GPX 1.1 (extension preservation and
bounded-memory streaming read/write), KML 2.2/2.3 with gx, KMZ (secure archive
handling and lazy resources), and distance/coordinate/statistics/
simplification algorithms.

The root `README.md` is the only readme and the entry point: it answers
"what is this?", gives one short recipe per task, maps the guides and lists the
guarantees, limitations and examples. `docs/` is deliberately short and holds
the guides: `Model.md` the shared model, `API.md` common tasks plus
readers/writers/streaming/algorithms, and `GPX.md`, `GeoJSON.md`, `KML.md` the
format semantics (mapping, preservation, validation). Keep docs in sync with
the code, document the public API only, and let PHPDoc stay the per-method
reference; doc snippets must match real signatures.

Examples are small and self-contained: the basics (`read-*`, `create-*`,
`track-length`) read `examples/data/` and take no arguments and print
human-readable text; tools take explicit input and output paths. Every example
runs in `make examples`.

- Source: `src/GeoData` (namespace `GeoData\`)
- Tests: `test/GeoData/Test` (namespace `Tests\GeoData\`), PHPUnit
- Examples: `examples/`, sample data in `examples/data/`
- Static analysis: PHPStan level 6 on `src`

## Source layout

```
src/GeoData/
├── Algorithm/   Distance, CoordinateParser/Formatter, Statistics, Simplify
├── GeoJSON/     GeoJSONReader, GeoJSONWriter
├── GPX/         GPXReader (full + stream), GPXWriter (full + incremental + apply)
├── KML/         KMLReader, KMLWriter
├── KMZ/         KMZReader, KMZWriter
├── Model/
│   ├── Kml/             AbstractObject/Feature/Container, features, geometries,
│   │                    tours, updates, KmlRoot
│   ├── Presentation/    styles, colors, views, time, regions, overlays, links
│   ├── Data/            ExtendedData/Schema, ResourceRepository
│   ├── Geometry/ GPS/   format-neutral geometry and GPX points
│   └── Extension/       ExtensionBag, XmlElement, XmlTreeReader/Writer,
│                        TrackPointExtension
├── Exception/   GeoDataException (interface), RuntimeException, ParseException,
│                ConvergenceException, InvalidArgumentException, LogicException
├── ReaderInterface.php
└── WriterInterface.php
```

## Conventions and requirements

- PHP 8.1 is the floor: `readonly`, enums and other 8.1 syntax are allowed.
- Exactly one reader and one writer class per format directory, named after
  the format (`GPXReader`, `GPXWriter`, ...); no other classes and no
  cross-format conversion. Readers implement `ReaderInterface`, writers
  implement `WriterInterface`.
- Throw only library exceptions from `GeoData\Exception`; never throw bare SPL
  classes. `GeoDataException` is the common interface; concrete classes extend
  their SPL counterparts (`InvalidArgumentException`, `LogicException`,
  `RuntimeException`, plus `ParseException` and `ConvergenceException`
  extending the library `RuntimeException`).
- No third-party runtime Composer dependencies. `ext-json`, `ext-xmlreader`,
  and `ext-xmlwriter` are required and declared; `ext-zip` is suggested and
  required only for KMZ (`GeoData\KMZ\*` fails clearly without it).
- Writers cannot rely on DOM/SimpleXML for whole documents; use
  `XMLReader`/`XMLWriter`.
- XML: `LIBXML_NONET`, reject DTDs, never fetch schema locations. Validate
  XML 1.0 characters on output and reject trailing document content.
- Extensions are matched by namespace URI, not prefix. Preserve unknown data,
  mixed content, and namespace declarations needed by QName attributes.
- Tracks keep segments separate; never bridge GPS gaps implicitly.
- `Position` order is longitude, latitude. KML `Color` keeps `aabbggrr` order.
- KML format-specific data lives on `Document::getKml()` (`Model\Kml\KmlRoot`).
  Preserve unmodelled KML/gx children in `getUnknown()` bags; Atom/xAL subtrees
  stay generic XML. KMZ resources are lazy and never extracted to disk.
- GPX streaming yields `array{event: string, value: mixed}` events named by
  `GPXReader` constants; `GPXWriter::apply()` replays them.

## Makefile targets

```
make test            # PHPUnit (the full suite)
make coverage        # PHPUnit HTML coverage -> test/results
make coverage-gate   # PHPUnit with Clover coverage, then fail below COVERAGE_FLOOR
make lint            # php -l on src, test and examples
make phpstan         # PHPStan
make examples        # run all CLI examples against sample data
make check           # test + lint + phpstan + examples + composer validate --strict
```

CI (`.github/workflows/ci.yml`): a single job that runs `make check` and
`make coverage-gate` on PHP 8.1-8.5 with Xdebug coverage. `make coverage` is
local only. `composer.lock` is not committed, so CI installs with
`composer update` to resolve dev dependencies per PHP version.

## Testing conventions

- The suite runs strict: `--fail-on-warning`, `--fail-on-notice`,
  `--fail-on-deprecation`, `--fail-on-risky` and `--fail-on-incomplete`, so new
  tests must assert something and must not emit PHP diagnostics. The only
  accepted skips are environment-dependent ones (encrypted ZIP entries, a host
  without a usable `/dev/full`).
- `COVERAGE_FLOOR` in the Makefile is the line-coverage floor. Raise it when the
  suite covers more; never lower it to make a build pass.
- Standards compliance is checked against the official schemas bundled verbatim
  in `test/GeoData/Test/fixtures/xsd/` (see `README.md` there). Validation uses
  `DOMDocument::schemaValidate()` in tests only: library code stays stream based
  and never depends on `ext-dom` or on the schema files.
- Cross-format tests share the valid documents in
  `test/GeoData/Test/fixtures/documents/` (one file per format). Keep them
  schema-valid and canonical, because the round-trip tests and the reader/writer
  symmetry ledger both start from them.
- Known defects that the suite must keep visible are pinned as a **ledger**: a
  test asserts the current wrong behaviour with the id of its plan item, so the
  test fails as soon as the defect is fixed and the entry must be promoted or
  deleted. `RoundTripTest` and `WriterFaultTest` each have one; the KML writer
  ordering ledger is gone now that its entries moved into the valid fixtures.
  Test helpers live in `test/GeoData/Test/Support/` (non-`Test.php` suffix so
  PHPUnit does not collect them).
