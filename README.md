# GeoData

GeoData is a small, dependency free PHP library for processing geodata:
GPX, KML, KMZ and GeoJSON.

- PHP 8.0+
- No runtime dependencies
- MIT licensed

## Install

```
composer require hellworx/geodata
```

## Usage

```php
require 'vendor/autoload.php';

$geodata = new GeoData\GeoData();
```

API is under development. Planned readers and writers:

| Format  | Read | Write |
|---------|------|-------|
| GeoJSON | soon | soon  |
| GPX     | soon | soon  |
| KML     | soon | soon  |
| KMZ     | soon | soon  |

## Development

```
composer install
make check    # tests, lint, phpstan, composer validate
make coverage # PHPUnit HTML coverage into test/results
```

## License

MIT, see [LICENSE](LICENSE).
