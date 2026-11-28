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

Implemented: agnostic model, GeoJSON, GPX 1.1 (with extension preservation and
point-level streaming), distance/coordinate/statistics/simplification
algorithms. Planned: KML and KMZ. See `docs/Plan.md` for status and
`docs/Formats.md` for mapping and loss rules.

- Source: `src/GeoData` (namespace `GeoData\`)
- Tests: `test/GeoData/Test` (namespace `Tests\GeoData\`), PHPUnit
- Examples: `examples/`, sample data in `examples/data/`
- Static analysis: PHPStan level 6 on `src`

## Source layout

```
src/GeoData/
├── Algorithm/   Distance, CoordinateParser/Formatter, Statistics, Simplify
├── GeoJSON/     Reader, Writer
├── GPX/         Reader (full + stream), Writer, StreamEvent, Extension codecs
├── Model/       Document, Feature, Container, Metadata, Geometry, GPS, Extension
├── Exception/   GeoDataException, ParseException, ConvergenceException
├── ReaderInterface.php
└── WriterInterface.php
```

## Conventions and requirements

- PHP 8.0 compatible: no readonly properties, no enums, no 8.1+ syntax.
- No third-party runtime Composer dependencies. `ext-json`, `ext-xmlreader`,
  and `ext-xmlwriter` are required and declared; `ext-zip` is only suggested
  for future KMZ.
- Writers cannot rely on DOM/SimpleXML for whole documents; use
  `XMLReader`/`XMLWriter`.
- XML: `LIBXML_NONET`, reject DTDs, never fetch schema locations. Validate
  XML 1.0 characters on output and reject trailing document content.
- Extensions are matched by namespace URI, not prefix. Preserve unknown data,
  mixed content, and namespace declarations needed by QName attributes.
- Tracks keep segments separate; never bridge GPS gaps implicitly.
- `Position` order is longitude, latitude.

## Makefile targets

```
make test      # PHPUnit
make test-large # same acceptance test raised above 100 MiB via GEODATA_LARGE_BYTES
make coverage  # PHPUnit HTML coverage -> test/results
make lint      # php -l on src, test and examples
make phpstan   # PHPStan
make examples  # run all CLI examples against sample data
make check     # test + lint + phpstan + examples + composer validate --strict
```

CI (`.github/workflows/ci.yml`): `make check` on PHP 8.1-8.5, coverage on
8.1, lint + runtime smoke on PHP 8.0 (ubuntu-22.04 runner), and `make
test-large` on a weekly schedule or manual dispatch.
