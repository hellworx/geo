# AGENTS.md

## General rules
- Don't overengineer
- KISS - Keep It Simple Stupid
- YAGNI - You Ain't Gonna Need It
- Update AGENTS.md with relevant development information
- Update README.md and other docs when necessary

## Project

GeoData (`hellworx/geodata`) is a small, dependency free PHP library for
GPX, KML, KMZ and GeoJSON data. PHP 8.0+, MIT, PSR-4.

- Source: `src/GeoData` (namespace `GeoData\`)
- Tests: `test/Tests/GeoData` (namespace `Tests\GeoData\`), PHPUnit
- Static analysis: PHPStan level 6 on `src`
- Spelling is `GeoData` everywhere (package, docs, code)

## Makefile targets

```
make test      # PHPUnit
make coverage  # PHPUnit HTML coverage -> test/results
make lint      # php -l on src and test
make phpstan   # PHPStan
make check     # test + lint + phpstan + composer validate --strict
```

CI (`.github/workflows/ci.yml`): `make check` on PHP 8.1-8.5, coverage on
8.1, lint + runtime smoke on PHP 8.0 (ubuntu-22.04 runner).
