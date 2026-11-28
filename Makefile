.PHONY: test coverage coverage-gate lint phpstan examples check

PHPUNIT_FLAGS = --display-warnings --display-notices --display-errors --fail-on-warning --fail-on-deprecation --fail-on-notice --fail-on-risky --fail-on-incomplete

# Lowest accepted line coverage; raise it when the suite covers more, never lower
# it to make a build pass. CI enforces it with `make coverage-gate`.
COVERAGE_FLOOR = 85

test:
	php vendor/bin/phpunit $(PHPUNIT_FLAGS)

coverage:
	XDEBUG_MODE=coverage php vendor/bin/phpunit $(PHPUNIT_FLAGS) --coverage-html test/results

coverage-gate:
	XDEBUG_MODE=coverage php vendor/bin/phpunit $(PHPUNIT_FLAGS) --coverage-clover test/results/clover.xml
	php test/coverage-gate.php $(COVERAGE_FLOOR) test/results/clover.xml

lint:
	find src test examples -name '*.php' -print0 | xargs -0 -n1 php -l

phpstan:
	php vendor/bin/phpstan analyse --no-progress

examples:
	@set -e; \
	tmp=$$(mktemp -d); \
	trap 'rm -rf "$$tmp"' EXIT; \
	php examples/read-gpx.php > $$tmp/read-gpx.txt; \
	php examples/create-gpx.php > $$tmp/created.gpx; \
	php examples/track-length.php > $$tmp/length.txt; \
	php examples/read-kml.php > $$tmp/read-kml.txt; \
	php examples/read-geojson.php > $$tmp/read-geojson.txt; \
	php examples/gpx-to-geojson.php examples/data/sample.gpx $$tmp/out.geojson; \
	php examples/geojson-to-gpx.php examples/data/sample.geojson $$tmp/out.gpx; \
	php examples/gpx-stats-streaming.php examples/data/sample.gpx > $$tmp/stats.json; \
	php examples/gpx-simplify.php examples/data/sample.gpx $$tmp/simple.gpx 10; \
	php examples/coordinates.php > $$tmp/coordinates.txt; \
	php examples/kml-to-kmz.php examples/data/sample.kml $$tmp/out.kmz; \
	php examples/kmz-to-kml.php $$tmp/out.kmz $$tmp/from-kmz.kml; \
	php -r 'require "vendor/autoload.php"; (new GeoData\GPX\GPXReader())->readFile($$argv[1]);' $$tmp/created.gpx; \
	php -r 'require "vendor/autoload.php"; json_decode(file_get_contents($$argv[1]), true, 512, JSON_THROW_ON_ERROR); (new GeoData\GeoJSON\GeoJSONReader())->readFile($$argv[1]);' $$tmp/out.geojson; \
	php -r 'require "vendor/autoload.php"; (new GeoData\GPX\GPXReader())->readFile($$argv[1]);' $$tmp/out.gpx; \
	php -r 'require "vendor/autoload.php"; json_decode(file_get_contents($$argv[1]), true, 512, JSON_THROW_ON_ERROR);' $$tmp/stats.json; \
	php -r 'require "vendor/autoload.php"; (new GeoData\GPX\GPXReader())->readFile($$argv[1]);' $$tmp/simple.gpx; \
	php -r 'require "vendor/autoload.php"; (new GeoData\KMZ\KMZReader())->readFile($$argv[1]);' $$tmp/out.kmz; \
	php -r 'require "vendor/autoload.php"; (new GeoData\KML\KMLReader())->readFile($$argv[1]);' $$tmp/from-kmz.kml; \
	grep -q '^Track    Morning walk: 2 segments, 6 points$$' $$tmp/read-gpx.txt; \
	grep -q '^Length:        1\.332 km$$' $$tmp/length.txt; \
	grep -q '^  Placemark: Warsaw$$' $$tmp/read-kml.txt; \
	grep -q '^  LineString      Morning walk$$' $$tmp/read-geojson.txt; \
	grep -q '^DD:' $$tmp/coordinates.txt

check: test lint phpstan examples
	composer validate --strict
