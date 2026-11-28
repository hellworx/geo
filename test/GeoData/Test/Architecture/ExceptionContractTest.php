<?php

namespace Tests\GeoData\Architecture;

use GeoData\Exception\GeoDataException;
use PHPUnit\Framework\TestCase;

/**
 * The library promises that every failure it raises itself is a
 * `GeoDataException`; only the library's own classes may construct exceptions
 * (P0-1.11 in temp/Improvements.md).
 */
final class ExceptionContractTest extends TestCase
{
    public function testSourceNeverThrowsANativeException(): void
    {
        $exceptions = [];
        foreach (self::sourceFiles() as $path) {
            if (str_contains($path, DIRECTORY_SEPARATOR . 'Exception' . DIRECTORY_SEPARATOR)) {
                continue;
            }
            $contents = (string) file_get_contents($path);
            if (preg_match_all('/throw new \\\\[A-Za-z_]/', $contents, $matches) > 0) {
                $exceptions[] = $path . ': ' . implode(', ', $matches[0]);
            }
        }

        $this->assertSame([], $exceptions, 'throw library exceptions, not SPL/native classes');
    }

    public function testEveryLibraryExceptionImplementsTheCommonInterface(): void
    {
        $classes = [];
        foreach (glob(self::root() . '/src/GeoData/Exception/*.php') ?: [] as $path) {
            $class = 'GeoData\\Exception\\' . basename($path, '.php');
            if ($class === GeoDataException::class) {
                continue;
            }
            $this->assertTrue(class_exists($class), $class . ' must exist');
            $this->assertTrue(
                is_subclass_of($class, GeoDataException::class),
                $class . ' must implement GeoDataException'
            );
            $classes[] = $class;
        }

        $this->assertNotEmpty($classes);
    }

    /**
     * @return list<string>
     */
    private static function sourceFiles(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::root() . '/src/GeoData', \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 4);
    }
}
