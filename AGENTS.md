# AGENTS.md

## General rules
- Don't overengineer
- KISS - Keep It Simple Stupid
- YAGNI - You Ain't Gonna Need It
- Update AGENTS.md with relevant development information
- Update README.md and other docs when necessary

## Project

GeoData (`hellworx/geodata`) is a small, dependency free PHP library for
geodata. PHP 8.0+, MIT, PSR-4. Spelling is `GeoData` everywhere.

Implemented: agnostic model, GeoJSON, GPX 1.1 (extension preservation and
bounded-memory streaming read/write), KML 2.2/2.3 with gx, KMZ (secure archive
handling and lazy resources), and distance/coordinate/statistics/
simplification algorithms. Format documentation lives in `docs/GPX.md`,
`docs/GeoJSON.md` and `docs/KML.md`; keep it short and update it with the code.

- Source: `src/GeoData` (namespace `GeoData\`)
- Tests: `test/GeoData/Test` (namespace `Tests\GeoData\`), PHPUnit
- Examples: `examples/`, sample data in `examples/data/`
- Static analysis: PHPStan level 6 on `src`

## Source layout

```
src/GeoData/
├── Algorithm/   Distance, CoordinateParser/Formatter, Statistics, Simplify
├── GeoJSON/     Reader, Writer
├── GPX/         Reader (full + stream), Writer, StreamWriter, StreamEvent
├── KML/         Reader, Writer, Converter
├── KMZ/         Reader, Writer
├── Model/
│   ├── Kml/             AbstractObject/Feature/Container, features, geometries,
│   │                    tours, updates, KmlRoot
│   ├── Presentation/    styles, colors, views, time, regions, overlays, links
│   ├── Data/            ExtendedData/Schema, ResourceRepository
│   ├── Geometry/ GPS/   format-neutral geometry and GPX points
│   └── Extension/       ExtensionBag, XmlElement, XmlTreeReader/Writer
├── Exception/   GeoDataException, ParseException, ConvergenceException
├── ReaderInterface.php
└── WriterInterface.php
```

## Conventions and requirements

- PHP 8.0 compatible: no readonly properties, no enums, no 8.1+ syntax.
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
- KML conversion is explicit and lossy: use `KML\Converter` or
  `GxTrack::toTrack()`, then report losses.

## Makefile targets

```
make test      # PHPUnit (the full suite)
make coverage  # PHPUnit HTML coverage -> test/results
make lint      # php -l on src, test and examples
make phpstan   # PHPStan
make examples  # run all CLI examples against sample data
make check     # test + lint + phpstan + examples + composer validate --strict
```

CI (`.github/workflows/ci.yml`): `make check` on PHP 8.1-8.5, coverage on 8.1,
and the same suite plus lint/phpstan/examples on PHP 8.0 (ubuntu-22.04 runner).
PHPUnit 10+ needs PHP 8.1, so the 8.0 job resolves PHPUnit 9.6 and runs the
suite with `phpunit-php80.xml.dist`; keep that file in sync with
`phpunit.xml.dist`. `composer.lock` is not committed, so CI installs with
`composer update` to resolve dev dependencies per PHP version.
