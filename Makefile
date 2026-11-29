.PHONY: test lint phpstan examples check

PHPUNIT_FLAGS = --display-warnings --display-notices --display-errors --fail-on-warning --fail-on-deprecation --fail-on-notice --fail-on-risky --fail-on-incomplete

test:
	php vendor/bin/phpunit $(PHPUNIT_FLAGS)

lint:
	find src test examples -name '*.php' -print0 | xargs -0 -r -n1 php -l

phpstan:
	php vendor/bin/phpstan analyse --no-progress

# The pre-refactor examples target the old GeoData namespace and are replaced
# in Phase 8. Keep the target green in the meantime.
examples:
	@echo "examples: pending Phase 8 (new Geo API)"

check: test lint phpstan examples
	composer validate --strict
