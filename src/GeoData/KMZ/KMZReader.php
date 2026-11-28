<?php

namespace GeoData\KMZ;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Exception\ParseException;
use GeoData\KML\KMLReader;
use GeoData\Model\Data\ResourceRepository;
use GeoData\Model\Document;
use GeoData\ReaderInterface;

/**
 * Secure KMZ reader.
 *
 * ZIP entries are never extracted to disk. The reader caps entry count,
 * uncompressed sizes and compression ratios, rejects encrypted entries and
 * unsafe paths, and discovers the main KML document deterministically:
 * root `doc.kml` first, then the first root-level KML file in lexical order,
 * then the first nested KML file in lexical order.
 */
final class KMZReader implements ReaderInterface
{
    public const DEFAULT_MAX_ENTRY_BYTES = 134217728;
    public const DEFAULT_MAX_TOTAL_BYTES = 536870912;
    public const DEFAULT_MAX_ENTRIES = 4096;
    public const DEFAULT_MAX_COMPRESSION_RATIO = 200;

    private int $maxEntryBytes;
    private int $maxTotalBytes;
    private int $maxEntries;
    private int $maxCompressionRatio;

    public function __construct(
        int $maxEntryBytes = self::DEFAULT_MAX_ENTRY_BYTES,
        int $maxTotalBytes = self::DEFAULT_MAX_TOTAL_BYTES,
        int $maxEntries = self::DEFAULT_MAX_ENTRIES,
        int $maxCompressionRatio = self::DEFAULT_MAX_COMPRESSION_RATIO
    ) {
        foreach ([
            'maxEntryBytes' => $maxEntryBytes,
            'maxTotalBytes' => $maxTotalBytes,
            'maxEntries' => $maxEntries,
            'maxCompressionRatio' => $maxCompressionRatio,
        ] as $name => $value) {
            if ($value < 1) {
                throw new InvalidArgumentException(sprintf('KMZ %s must be positive.', $name));
            }
        }

        $this->maxEntryBytes = $maxEntryBytes;
        $this->maxTotalBytes = $maxTotalBytes;
        $this->maxEntries = $maxEntries;
        $this->maxCompressionRatio = $maxCompressionRatio;
    }

    public function readFile(string $path): Document
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new ParseException('Reading KMZ files requires the zip extension.');
        }
        if (!is_file($path) || !is_readable($path)) {
            throw new ParseException(sprintf('Unable to read KMZ file "%s".', $path));
        }

        $archive = new \ZipArchive();
        if (@$archive->open($path, \ZipArchive::RDONLY) !== true) {
            throw new ParseException(sprintf('Unable to open KMZ archive "%s".', $path));
        }

        try {
            $entries = $this->inspect($archive);
            $mainEntry = $this->mainEntry($entries);
            $kml = $this->readEntry($archive, $mainEntry, $entries[$mainEntry]);

            try {
                $document = (new KMLReader())->readString($kml);
            } catch (ParseException $exception) {
                throw new ParseException(
                    sprintf('Invalid KML in KMZ entry "%s": %s', $mainEntry, $exception->getMessage()),
                    0,
                    $exception
                );
            }

            $root = $document->getKml();
            if ($root !== null) {
                $root->setResources(new ResourceRepository($path, $mainEntry, $entries, $this->maxEntryBytes));
            }

            return $document;
        } finally {
            $archive->close();
        }
    }

    /**
     * KMZ is binary; this writes the bytes to a temporary file and reads it.
     */
    public function readString(string $contents): Document
    {
        $path = tempnam(sys_get_temp_dir(), 'geodata-kmz-');
        if ($path === false) {
            throw new ParseException('Unable to create a temporary KMZ file.');
        }

        try {
            if (file_put_contents($path, $contents) === false) {
                throw new ParseException('Unable to write a temporary KMZ file.');
            }

            $document = $this->readFile($path);
            $root = $document->getKml();
            $repository = $root?->getResources();
            if ($root === null || $repository === null) {
                return $document;
            }

            // The temporary file cannot outlive this call, so materialize the
            // archive resources into a bounded in-memory repository.
            $entries = [];
            $contentsByName = [];
            $names = $repository->names();
            $names[] = $repository->getMainEntry();
            foreach ($names as $name) {
                $contentsByName[$name] = $repository->read($name);
                $entries[$name] = strlen($contentsByName[$name]);
            }
            $repository->close();
            $root->setResources(new ResourceRepository(
                '',
                $repository->getMainEntry(),
                $entries,
                $this->maxEntryBytes,
                $contentsByName
            ));

            return $document;
        } finally {
            @unlink($path);
        }
    }

    /**
     * @return array<string, int> entry name to uncompressed size
     */
    private function inspect(\ZipArchive $archive): array
    {
        $count = $archive->numFiles;
        if ($count > $this->maxEntries) {
            throw new ParseException(sprintf('KMZ archive has too many entries (%d).', $count));
        }

        $entries = [];
        $total = 0;
        for ($index = 0; $index < $count; $index++) {
            $stat = $archive->statIndex($index);
            if ($stat === false) {
                throw new ParseException('Unable to inspect a KMZ archive entry.');
            }

            $name = (string) $stat['name'];
            $this->assertSafeName($name);
            if (str_ends_with($name, '/')) {
                continue;
            }
            if (isset($entries[$name])) {
                throw new ParseException(sprintf('KMZ archive contains duplicate entry "%s".', $name));
            }

            if ($stat['encryption_method'] !== 0) {
                throw new ParseException(sprintf('KMZ entry "%s" is encrypted.', $name));
            }

            $size = (int) $stat['size'];
            if ($size < 0 || $size > $this->maxEntryBytes) {
                throw new ParseException(sprintf('KMZ entry "%s" exceeds the size limit.', $name));
            }
            $compressed = (int) $stat['comp_size'];
            if ($size > 1048576 && $compressed > 0 && $size / $compressed > $this->maxCompressionRatio) {
                throw new ParseException(sprintf('KMZ entry "%s" has an unsafe compression ratio.', $name));
            }
            if ($size > 0 && $compressed === 0) {
                throw new ParseException(sprintf('KMZ entry "%s" has an unsafe compression ratio.', $name));
            }

            $total += $size;
            if ($total > $this->maxTotalBytes) {
                throw new ParseException('KMZ archive exceeds the total uncompressed size limit.');
            }

            $entries[$name] = $size;
        }

        return $entries;
    }

    /**
     * @param array<string, int> $entries
     */
    private function mainEntry(array $entries): string
    {
        if (isset($entries['doc.kml'])) {
            return 'doc.kml';
        }

        $root = [];
        $nested = [];
        foreach (array_keys($entries) as $name) {
            if (preg_match('/\.kml$/i', $name) !== 1) {
                continue;
            }
            if (str_contains($name, '/')) {
                $nested[] = $name;
            } else {
                $root[] = $name;
            }
        }

        $candidates = $root !== [] ? $root : $nested;
        if ($candidates === []) {
            throw new ParseException('KMZ archive does not contain a KML document.');
        }
        sort($candidates, SORT_STRING);

        return $candidates[0];
    }

    private function readEntry(\ZipArchive $archive, string $name, int $size): string
    {
        if ($size > $this->maxEntryBytes) {
            throw new ParseException(sprintf('KMZ entry "%s" exceeds the size limit.', $name));
        }
        $contents = $archive->getFromName($name);
        if (!is_string($contents)) {
            throw new ParseException(sprintf('Unable to read KMZ entry "%s".', $name));
        }

        return $contents;
    }

    private function assertSafeName(string $name): void
    {
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\')) {
            throw new ParseException('KMZ archive contains an unsafe entry name.');
        }
        if (str_starts_with($name, '/') || preg_match('#^[A-Za-z]:#', $name) === 1) {
            throw new ParseException(sprintf('KMZ entry "%s" has an absolute path.', $name));
        }
        foreach (explode('/', $name) as $segment) {
            if ($segment === '..') {
                throw new ParseException(sprintf('KMZ entry "%s" escapes the archive root.', $name));
            }
        }
    }
}
