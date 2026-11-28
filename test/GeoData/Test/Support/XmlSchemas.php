<?php

namespace Tests\GeoData\Support;

use DOMDocument;
use RuntimeException;

/**
 * Offline access to the official GPX 1.1 and KML 2.2/gx schemas in `fixtures/xsd`.
 *
 * Validation needs DOM, which the library deliberately avoids: this helper is
 * used by tests only, so `ext-dom` stays a development dependency.
 */
final class XmlSchemas
{
    private const BUNDLED = __DIR__ . '/../fixtures/xsd';
    private const NAMES = [
        'gpx.xsd',
        'ogckml22.xsd',
        'kml22gx.xsd',
        'atom-author-link.xsd',
        'xAL.xsd',
    ];

    /**
     * GPX 1.1.
     */
    public static function gpx(): string
    {
        return self::local()['gpx.xsd'];
    }

    /**
     * KML 2.2 plus the gx extension, which also pulls in the Atom subset and xAL.
     */
    public static function kml(): string
    {
        return self::local()['kml22gx.xsd'];
    }

    /**
     * Schema errors of a document, empty when it is valid.
     *
     * @return list<string>
     */
    public static function errors(string $xml, string $schema): array
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $document = new DOMDocument();
            if (!$document->loadXML($xml, LIBXML_NONET)) {
                return self::collected('The document is not well formed');
            }
            if ($document->schemaValidate($schema)) {
                return [];
            }

            return self::collected('Schema validation failed without a message');
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * The bundled schemas reference each other by URL or relative path, so a
     * copy is used with every schemaLocation aimed at the bundle: validation
     * then never touches the network and never edits the originals.
     *
     * @return array<string, string>
     */
    private static function local(): array
    {
        /** @var array<string, string>|null $paths */
        static $paths = null;
        if ($paths !== null) {
            return $paths;
        }

        $directory = sys_get_temp_dir() . '/geodata-test-xsd';
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Unable to create "%s".', $directory));
        }

        foreach (self::NAMES as $name) {
            $contents = file_get_contents(self::BUNDLED . '/' . $name);
            if (!is_string($contents)) {
                throw new RuntimeException(sprintf('Unable to read the bundled schema "%s".', $name));
            }
            $paths[$name] = $directory . '/' . $name;
            file_put_contents($paths[$name], self::localise($contents, $directory));
        }

        return $paths;
    }

    private static function localise(string $schema, string $directory): string
    {
        return (string) preg_replace_callback(
            '/schemaLocation="([^"]*)"/',
            static function (array $match) use ($directory): string {
                $name = basename($match[1]);
                if (!in_array($name, self::NAMES, true)) {
                    throw new RuntimeException(sprintf(
                        'The bundled schemas import "%s", which is not in "%s".',
                        $match[1],
                        self::BUNDLED
                    ));
                }

                return 'schemaLocation="' . $directory . '/' . $name . '"';
            },
            $schema
        );
    }

    /**
     * @return list<string>
     */
    private static function collected(string $fallback): array
    {
        $messages = [];
        foreach (libxml_get_errors() as $error) {
            if ($error->level === LIBXML_ERR_WARNING) {
                continue;
            }
            $messages[] = sprintf('%s (line %d)', trim($error->message), $error->line);
        }

        return $messages === [] ? [$fallback] : $messages;
    }
}
