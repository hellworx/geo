<?php

namespace Tests\Geo\Architecture;

use Geo\Exception\GeoException;
use PHPUnit\Framework\TestCase;

/**
 * Structural promises of the new library. These tests keep the refactor from
 * drifting back into the old shape: no GeoData names, no camel-cased format
 * acronyms, no helper classes in format directories, and no native throws.
 */
final class LibraryRulesTest extends TestCase
{
    private const FORMATS = ['GPX', 'GeoJSON', 'KML', 'KMZ', 'OSF'];

    public function testEveryLibraryExceptionImplementsTheCommonInterface(): void
    {
        $classes = [];
        foreach (glob(self::root() . '/src/Geo/Exception/*.php') ?: [] as $path) {
            $class = 'Geo\\Exception\\' . basename($path, '.php');
            if ($class === GeoException::class) {
                continue;
            }
            $this->assertTrue(class_exists($class), $class . ' must exist');
            $this->assertTrue(
                is_subclass_of($class, GeoException::class),
                $class . ' must implement GeoException'
            );
            $classes[] = $class;
        }

        $this->assertNotEmpty($classes);
    }

    public function testSourceNeverThrowsANativeException(): void
    {
        $violations = [];
        foreach (self::sourceFiles() as $path) {
            if (str_contains($path, DIRECTORY_SEPARATOR . 'Exception' . DIRECTORY_SEPARATOR)) {
                continue;
            }
            $contents = (string) file_get_contents($path);
            if (preg_match_all('/throw new \\\\[A-Za-z_]/', $contents, $matches) > 0) {
                $violations[] = self::relative($path) . ': ' . implode(', ', $matches[0]);
            }
        }

        $this->assertSame([], $violations, 'throw Geo\Exception classes, not SPL/native classes');
    }

    public function testFormatNamesUseUppercaseAcronyms(): void
    {
        $files = self::sourceFiles();
        $this->assertNotEmpty($files);

        foreach ($files as $path) {
            $relative = self::relative($path);
            $this->assertDoesNotMatchRegularExpression(
                '/(?:Gpx|Kml|Kmz|GeoJson)/',
                $relative,
                'format acronyms must be GPX, GeoJSON, KML and KMZ in ' . $relative
            );

            $contents = (string) file_get_contents($path);
            $this->assertDoesNotMatchRegularExpression(
                '/(?:class|interface|trait|enum)\s+\w*(?:Gpx|Kml|Kmz|GeoJson)\w*/',
                $contents,
                'class and interface names must use the uppercase acronyms in ' . $relative
            );
            $this->assertDoesNotMatchRegularExpression(
                '/namespace\s+[^;]*(?:Gpx|Kml|Kmz|GeoJson)/',
                $contents,
                'namespaces must use the uppercase acronyms in ' . $relative
            );
        }
    }

    public function testFormatDirectoriesContainOnlyReadersAndWriters(): void
    {
        foreach (self::FORMATS as $format) {
            $directory = self::root() . '/src/Geo/' . $format;
            $this->assertDirectoryExists($directory);

            foreach (glob($directory . '/*.php') ?: [] as $path) {
                $this->assertMatchesRegularExpression(
                    '/^' . $format . '(Reader|Writer)\.php$/',
                    basename($path),
                    'only ' . $format . 'Reader and ' . $format . 'Writer belong in ' . $directory
                );
            }
        }
    }

    public function testSourceHasNoGeoDataRemnants(): void
    {
        foreach (self::sourceFiles() as $path) {
            $relative = self::relative($path);
            $this->assertStringNotContainsString('GeoData', $relative);
            $this->assertStringNotContainsString('GeoData', (string) file_get_contents($path));
        }
    }

    public function testSourceDoesNotUseDomOrSimpleXml(): void
    {
        foreach (self::sourceFiles() as $path) {
            $this->assertDoesNotMatchRegularExpression(
                '/(?:DOMDocument|SimpleXMLElement|simplexml_|dom_import_simplexml)/',
                (string) file_get_contents($path),
                'library code must use XMLReader/XMLWriter only: ' . self::relative($path)
            );
        }
    }

    /**
     * @return list<string>
     */
    private static function sourceFiles(): array
    {
        $base = self::root() . '/src/Geo';
        if (!is_dir($base)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    private static function relative(string $path): string
    {
        return str_replace(self::root() . DIRECTORY_SEPARATOR, '', $path);
    }

    private static function root(): string
    {
        return dirname(__DIR__, 4);
    }
}
