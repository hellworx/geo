<?php

namespace GeoData\KMZ;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Exception\RuntimeException;
use GeoData\KML\KMLWriter;
use GeoData\Model\Document;
use GeoData\WriterInterface;

/**
 * KMZ writer.
 *
 * The KML document is written in memory, then stored as `doc.kml` (or a safe
 * caller-supplied entry name) together with explicitly managed resources.
 * Resource keys are the archive entry names used by KML links, so links are
 * never rewritten implicitly. When the document came from a KMZ and no explicit
 * resources are passed, the original archive resources are copied.
 */
final class KMZWriter implements WriterInterface
{
    /**
     * @param array<string, mixed> $resources archive entry name to contents
     */
    public function writeFile(
        Document $document,
        string $path,
        array $resources = [],
        string $mainEntry = 'doc.kml'
    ): void {
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('Writing KMZ files requires the zip extension.');
        }
        if (is_dir($path)) {
            throw new InvalidArgumentException(sprintf('Cannot write KMZ to the directory "%s".', $path));
        }
        $this->assertSafeName($mainEntry);
        if (preg_match('/\.kml$/i', $mainEntry) !== 1) {
            throw new InvalidArgumentException('The KMZ main entry name must end in .kml.');
        }

        $kml = (new KMLWriter())->writeString($document);
        $resources = $this->prepareResources($document, $resources, $mainEntry);

        $archive = new \ZipArchive();
        if (@$archive->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException(sprintf('Unable to create KMZ archive "%s".', $path));
        }

        $failure = null;
        try {
            if (!$archive->addFromString($mainEntry, $kml)) {
                throw new RuntimeException(sprintf('Unable to add "%s" to the KMZ archive.', $mainEntry));
            }
            ksort($resources, SORT_STRING);
            foreach ($resources as $name => $contents) {
                if (!$archive->addFromString($name, $contents)) {
                    throw new RuntimeException(sprintf('Unable to add "%s" to the KMZ archive.', $name));
                }
            }
        } catch (\Throwable $exception) {
            $failure = $exception;
        }

        if (!$archive->close() && $failure === null) {
            $failure = new \RuntimeException(sprintf('Unable to finalize KMZ archive "%s".', $path));
        }
        if ($failure !== null) {
            throw $failure;
        }
    }

    /**
     * Returns the binary KMZ contents.
     *
     * @param array<string, mixed> $resources archive entry name to contents
     */
    public function writeString(Document $document, array $resources = [], string $mainEntry = 'doc.kml'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'geodata-kmz-');
        if ($path === false) {
            throw new RuntimeException('Unable to create a temporary KMZ file.');
        }

        try {
            $this->writeFile($document, $path, $resources, $mainEntry);
            $contents = file_get_contents($path);
            if (!is_string($contents)) {
                throw new RuntimeException('Unable to read the generated KMZ file.');
            }

            return $contents;
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param array<string, mixed> $resources
     * @return array<string, string>
     */
    private function prepareResources(Document $document, array $resources, string $mainEntry): array
    {
        if ($resources === []) {
            $repository = $document->getKml()?->getResources();
            if ($repository !== null) {
                foreach ($repository->names() as $name) {
                    if ($name === $repository->getMainEntry() || $name === $mainEntry) {
                        continue;
                    }
                    $resources[$name] = $repository->read($name);
                }
            }
        }

        $prepared = [];
        foreach ($resources as $name => $contents) {
            if (!is_string($contents)) {
                throw new InvalidArgumentException(sprintf('KMZ resource "%s" must be a string.', $name));
            }
            $this->assertSafeName($name);
            if ($name === $mainEntry) {
                throw new InvalidArgumentException('The KMZ resource name duplicates the main KML entry.');
            }
            if (isset($prepared[$name])) {
                throw new InvalidArgumentException(sprintf('Duplicate KMZ resource "%s".', $name));
            }
            $prepared[$name] = $contents;
        }

        return $prepared;
    }

    private function assertSafeName(string $name): void
    {
        if ($name === '' || str_ends_with($name, '/') || str_contains($name, "\0") || str_contains($name, '\\')) {
            throw new InvalidArgumentException('KMZ entry names must be file names, not empty or directory names.');
        }
        if (str_starts_with($name, '/') || preg_match('#^[A-Za-z]:#', $name) === 1) {
            throw new InvalidArgumentException(sprintf('KMZ entry "%s" must be a relative path.', $name));
        }
        foreach (explode('/', $name) as $segment) {
            if ($segment === '..') {
                throw new InvalidArgumentException(sprintf('KMZ entry "%s" escapes the archive root.', $name));
            }
        }
    }
}
