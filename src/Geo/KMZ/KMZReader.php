<?php

namespace Geo\KMZ;

use Geo\Exception\InvalidArgumentException;
use Geo\Exception\ParseException;
use Geo\Exception\RuntimeException;
use Geo\KML\KMLReader;
use Geo\Model\Document;
use Geo\ReaderInterface;

/**
 * KMZ is a ZIP archive with one KML document and optional resources.
 *
 * The KML entry is opened through the zip:// stream wrapper, so it is never
 * extracted to disk and KML streaming stays bounded. Entry names, duplicates,
 * encryption, sizes and compression ratios are checked before parsing.
 */
final class KMZReader implements ReaderInterface
{
    private int $maxEntries;
    private int $maxEntryBytes;
    private int $maxTotalBytes;
    private int $maxRatio;

    public function __construct(
        int $maxEntries = 10000,
        int $maxEntryBytes = 134217728,
        int $maxTotalBytes = 536870912,
        int $maxRatio = 200
    ) {
        if ($maxEntries < 1 || $maxEntryBytes < 1 || $maxTotalBytes < 1 || $maxRatio < 1) {
            throw new InvalidArgumentException('KMZ limits must be positive.');
        }
        $this->maxEntries = $maxEntries;
        $this->maxEntryBytes = $maxEntryBytes;
        $this->maxTotalBytes = $maxTotalBytes;
        $this->maxRatio = $maxRatio;
    }

    public function readFile(string $path): Document
    {
        $entry = $this->mainEntry($path);

        return (new KMLReader())->readFile($this->archiveUri($path, $entry));
    }

    public function readString(string $contents): Document
    {
        if (strlen($contents) > $this->maxTotalBytes) {
            throw new ParseException('The KMZ archive exceeds the configured size limit.');
        }
        $temporary = $this->temporaryFile();
        try {
            if (@file_put_contents($temporary, $contents) === false) {
                throw new RuntimeException('Unable to buffer the KMZ archive.');
            }

            return $this->readFile($temporary);
        } finally {
            @unlink($temporary);
        }
    }

    /**
     * Streams the placemarks of the main KML entry.
     *
     * @return \Generator<int, \Geo\Model\Feature>
     */
    public function streamFeatures(string $path): \Generator
    {
        $entry = $this->mainEntry($path);

        yield from (new KMLReader())->streamFeatures($this->archiveUri($path, $entry));
    }

    private function mainEntry(string $path): string
    {
        $this->assertZipAvailable();
        if (!is_file($path) || !is_readable($path)) {
            throw new ParseException(sprintf('Unable to read KMZ file "%s".', $path));
        }

        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new ParseException(sprintf('Unable to open KMZ file "%s".', $path));
        }

        try {
            $this->validateEntries($zip);
            $entry = $this->findMainEntry($zip);
            if ($entry === null) {
                throw new ParseException('The KMZ archive contains no KML document.');
            }

            return $entry;
        } finally {
            $zip->close();
        }
    }

    private function validateEntries(\ZipArchive $zip): void
    {
        $count = $zip->numFiles;
        if ($count < 1 || $count > $this->maxEntries) {
            throw new ParseException(sprintf(
                'The KMZ archive has %d entries; the limit is %d.',
                $count,
                $this->maxEntries
            ));
        }

        $names = [];
        $total = 0;
        for ($index = 0; $index < $count; $index++) {
            $stat = $zip->statIndex($index);
            if ($stat === false) {
                throw new ParseException('Unable to read a KMZ archive entry.');
            }
            $name = (string) $stat['name'];
            $this->assertSafeName($name);
            if (isset($names[$name])) {
                throw new ParseException(sprintf('The KMZ archive has a duplicate entry "%s".', $name));
            }
            $names[$name] = true;

            $size = (int) $stat['size'];
            $compressed = (int) $stat['comp_size'];
            if ($size < 0 || $compressed < 0) {
                throw new ParseException(sprintf('The KMZ entry "%s" has a negative size.', $name));
            }
            if ($size > $this->maxEntryBytes) {
                throw new ParseException(sprintf('The KMZ entry "%s" is too large.', $name));
            }
            if ($size > 0 && $compressed === 0) {
                throw new ParseException(sprintf(
                    'The KMZ entry "%s" has an empty compressed size.',
                    $name
                ));
            }
            $total += $size;
            if ($total > $this->maxTotalBytes) {
                throw new ParseException('The KMZ archive expands beyond the configured size limit.');
            }
            if ($compressed > 0 && $size > $compressed * $this->maxRatio) {
                throw new ParseException(sprintf('The KMZ entry "%s" has a suspicious compression ratio.', $name));
            }
            if ((int) $stat['encryption_method'] !== 0) {
                throw new ParseException(sprintf('The KMZ entry "%s" is encrypted.', $name));
            }
        }
    }

    private function assertSafeName(string $name): void
    {
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\') || str_contains($name, '#')) {
            throw new ParseException('The KMZ archive contains an unsafe entry name.');
        }
        if (str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name) === 1) {
            throw new ParseException(sprintf('The KMZ entry "%s" uses an absolute path.', $name));
        }
        foreach (explode('/', $name) as $segment) {
            if ($segment === '..' || $segment === '.') {
                throw new ParseException(sprintf('The KMZ entry "%s" escapes the archive root.', $name));
            }
        }
    }

    private function findMainEntry(\ZipArchive $zip): ?string
    {
        $root = [];
        $nested = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);
            if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'kml') {
                continue;
            }
            if (str_contains($name, '/')) {
                $nested[] = $name;
            } else {
                $root[] = $name;
            }
        }

        foreach ($root as $name) {
            if (strtolower($name) === 'doc.kml') {
                return $name;
            }
        }
        sort($root, SORT_STRING);
        if ($root !== []) {
            return $root[0];
        }
        sort($nested, SORT_STRING);

        return $nested[0] ?? null;
    }

    private function archiveUri(string $path, string $entry): string
    {
        $absolute = realpath($path);
        if ($absolute === false) {
            throw new ParseException(sprintf('Unable to resolve KMZ file "%s".', $path));
        }
        if (str_contains($absolute, '#')) {
            throw new ParseException(sprintf(
                'KMZ file path "%s" contains "#", which the zip:// wrapper cannot address.',
                $path
            ));
        }

        return 'zip://' . $absolute . '#' . $entry;
    }

    private function temporaryFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-kmz-');
        if ($path === false) {
            throw new RuntimeException('Unable to create a temporary KMZ file.');
        }

        return $path;
    }

    private function assertZipAvailable(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('KMZ support requires the zip extension.');
        }
    }
}
