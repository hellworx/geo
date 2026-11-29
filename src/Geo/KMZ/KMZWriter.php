<?php

namespace Geo\KMZ;

use Geo\Exception\InvalidArgumentException;
use Geo\Exception\RuntimeException;
use Geo\KML\KMLWriter;
use Geo\Model\Document;
use Geo\WriterInterface;

/**
 * Writes a KML document as doc.kml plus optional resources.
 *
 * Entry names are restricted to relative, non-traversing paths. Resources are
 * added in sorted order so two runs produce the same archive layout.
 */
final class KMZWriter implements WriterInterface
{
    /**
     * @param array<string, string> $resources archive entry name => local file
     */
    public function writeFile(Document $document, string $path, array $resources = []): void
    {
        if (str_contains($path, '#')) {
            throw new InvalidArgumentException(sprintf('A KMZ destination must not contain "#": "%s".', $path));
        }
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('KMZ support requires the zip extension.');
        }

        // Keep the archive temp file next to the destination so the final
        // rename stays on one filesystem; the intermediate KML can live in
        // the system temp directory.
        $temporary = $this->temporaryFile($path);
        $kml = $this->temporaryFile();
        try {
            (new KMLWriter())->writeFile($document, $kml);
            $this->writeArchive($temporary, $kml, $resources);
            if (!@rename($temporary, $path)) {
                throw new RuntimeException(sprintf('Unable to replace KMZ file "%s".', $path));
            }
            @chmod($path, 0666 & ~umask());
        } finally {
            @unlink($kml);
            if (@is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /**
     * @param array<string, string> $resources archive entry name => local file
     */
    public function writeString(Document $document, array $resources = []): string
    {
        $path = $this->temporaryFile();
        try {
            $this->writeFile($document, $path, $resources);
            $contents = @file_get_contents($path);
            if (!is_string($contents)) {
                throw new RuntimeException('Unable to read the generated KMZ archive.');
            }

            return $contents;
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param array<string, string> $resources
     */
    private function writeArchive(string $path, string $kml, array $resources): void
    {
        $zip = new \ZipArchive();
        $opened = $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        if ($opened !== true) {
            throw new RuntimeException(sprintf('Unable to write KMZ file "%s".', $path));
        }

        try {
            $this->assertSafeName('doc.kml');
            if (!$zip->addFile($kml, 'doc.kml')) {
                throw new RuntimeException('Unable to add doc.kml to the KMZ archive.');
            }

            ksort($resources, SORT_STRING);
            foreach ($resources as $name => $source) {
                $name = (string) $name;
                $this->assertSafeName($name);
                if (strtolower($name) === 'doc.kml') {
                    throw new InvalidArgumentException('The KMZ resource name "doc.kml" is reserved.');
                }
                if (!is_file($source) || !is_readable($source)) {
                    throw new InvalidArgumentException(sprintf('Unable to read KMZ resource "%s".', $source));
                }
                if (!$zip->addFile($source, $name)) {
                    throw new RuntimeException(sprintf('Unable to add KMZ resource "%s".', $name));
                }
            }
        } finally {
            if ($zip->close() !== true) {
                throw new RuntimeException(sprintf('Unable to finish KMZ file "%s".', $path));
            }
        }
    }

    private function assertSafeName(string $name): void
    {
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\') || str_contains($name, '#')) {
            throw new InvalidArgumentException('A KMZ entry name must be a safe relative path.');
        }
        if (str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name) === 1) {
            throw new InvalidArgumentException(sprintf('The KMZ entry "%s" must be relative.', $name));
        }
        foreach (explode('/', $name) as $segment) {
            if ($segment === '' || $segment === '..' || $segment === '.') {
                throw new InvalidArgumentException(sprintf('The KMZ entry "%s" escapes the archive root.', $name));
            }
        }
    }

    private function temporaryFile(?string $near = null): string
    {
        $directory = $near === null ? sys_get_temp_dir() : dirname($near);
        $path = tempnam($directory, 'geo-kmz-');
        if ($path === false) {
            throw new RuntimeException('Unable to create a temporary KMZ file.');
        }

        return $path;
    }
}
