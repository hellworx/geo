.PHONY: test coverage lint phpstan examples check

PHPUNIT_FLAGS = --display-warnings --display-notices --display-errors --fail-on-warning --fail-on-deprecation --fail-on-notice --fail-on-risky --fail-on-incomplete
COVERAGE_DIR = test/results

test:
	php vendor/bin/phpunit $(PHPUNIT_FLAGS)

# Coverage report only; it is deliberately not part of `check`.
coverage:
	XDEBUG_MODE=coverage php vendor/bin/phpunit $(PHPUNIT_FLAGS) \
		--coverage-text --coverage-html $(COVERAGE_DIR)

lint:
	find src test examples -name '*.php' -exec php -l {} \;

phpstan:
	php vendor/bin/phpstan analyse --no-progress

# Every example is exercised. Generated files stay in a temporary directory.
examples:
	@tmp=$$(mktemp -d); \
	trap 'rm -rf "$$tmp"' EXIT; \
	set -e; \
	php examples/read-gpx.php; \
	php examples/read-geojson.php; \
	php examples/read-kml.php; \
	php examples/track-length.php; \
	php examples/coordinates.php; \
	php examples/create-gpx.php > "$$tmp/created.gpx"; \
	php examples/gpx-to-geojson.php examples/data/sample.gpx "$$tmp/from-gpx.geojson"; \
	php examples/geojson-to-gpx.php examples/data/sample.geojson "$$tmp/from-geojson.gpx"; \
	php examples/gpx-to-geojson-stream.php examples/data/sample.gpx "$$tmp/stream.geojson"; \
	php examples/gpx-simplify.php examples/data/sample.gpx "$$tmp/simplified.gpx" 1; \
	php examples/gpx-stats-streaming.php examples/data/sample.gpx; \
	if php -r 'exit(class_exists("ZipArchive") ? 0 : 1);'; then \
		php examples/kml-to-kmz.php examples/data/sample.kml "$$tmp/sample.kmz"; \
		php examples/kmz-to-kml.php "$$tmp/sample.kmz" "$$tmp/sample.kml"; \
		php examples/read-osf.php; \
	else \
		echo "KMZ/OSF examples skipped: ext-zip is not available"; \
	fi

check: test lint phpstan examples
	composer validate --strict
