.PHONY: test test-large coverage lint phpstan examples check

PHPUNIT_FLAGS = --display-warnings --display-notices --display-errors --fail-on-warning --fail-on-deprecation --fail-on-notice

test:
	php vendor/bin/phpunit $(PHPUNIT_FLAGS)

test-large:
	GEODATA_LARGE_BYTES=104857600 php vendor/bin/phpunit $(PHPUNIT_FLAGS) --filter StreamingLargeTest

coverage:
	XDEBUG_MODE=coverage php vendor/bin/phpunit $(PHPUNIT_FLAGS) --coverage-html test/results

lint:
	find src test examples -name '*.php' -print0 | xargs -0 -n1 php -l

phpstan:
	php vendor/bin/phpstan analyse --no-progress

examples:
	@set -e; \
	tmp=$$(mktemp -d); \
	trap 'rm -rf "$$tmp"' EXIT; \
	php examples/gpx-to-geojson.php examples/data/sample.gpx $$tmp/out.geojson; \
	php examples/geojson-to-gpx.php examples/data/sample.geojson $$tmp/out.gpx; \
	php examples/gpx-stats-streaming.php examples/data/sample.gpx > $$tmp/stats.json; \
	php examples/gpx-simplify.php examples/data/sample.gpx $$tmp/simple.gpx 10; \
	php examples/coordinates.php > $$tmp/coordinates.txt; \
	php examples/gpx-to-kml.php examples/data/sample.gpx $$tmp/out.kml; \
	php examples/kml-to-gpx.php examples/data/sample.kml $$tmp/from-kml.gpx; \
	php examples/kml-to-kmz.php examples/data/sample.kml $$tmp/out.kmz; \
	php examples/kmz-to-kml.php $$tmp/out.kmz $$tmp/from-kmz.kml; \
	php -r 'require "vendor/autoload.php"; json_decode(file_get_contents($$argv[1]), true, 512, JSON_THROW_ON_ERROR); (new GeoData\GeoJSON\Reader())->readFile($$argv[1]);' $$tmp/out.geojson; \
	php -r 'require "vendor/autoload.php"; (new GeoData\GPX\Reader())->readFile($$argv[1]);' $$tmp/out.gpx; \
	php -r 'require "vendor/autoload.php"; json_decode(file_get_contents($$argv[1]), true, 512, JSON_THROW_ON_ERROR);' $$tmp/stats.json; \
	php -r 'require "vendor/autoload.php"; (new GeoData\GPX\Reader())->readFile($$argv[1]);' $$tmp/simple.gpx; \
	php -r 'require "vendor/autoload.php"; (new GeoData\KML\Reader())->readFile($$argv[1]);' $$tmp/out.kml; \
	php -r 'require "vendor/autoload.php"; (new GeoData\GPX\Reader())->readFile($$argv[1]);' $$tmp/from-kml.gpx; \
	php -r 'require "vendor/autoload.php"; (new GeoData\KMZ\Reader())->readFile($$argv[1]);' $$tmp/out.kmz; \
	php -r 'require "vendor/autoload.php"; (new GeoData\KML\Reader())->readFile($$argv[1]);' $$tmp/from-kmz.kml; \
	grep -q '^DD:' $$tmp/coordinates.txt

check: test lint phpstan examples
	composer validate --strict
