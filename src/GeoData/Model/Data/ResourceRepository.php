<?php

namespace GeoData\Model\Data;

use GeoData\Exception\GeoDataException;

/**
 * Lazy view of the resources stored inside a KMZ archive.
 *
 * Entries are read on demand from the archive; nothing is extracted to disk.
 * Relative KML links are resolved against the directory of the main KML entry
 * and may never escape the archive root.
 */
final class ResourceRepository
{
    private string $path;
    private string $mainEntry;
    /** @var array<string, int> entry name to uncompressed byte size */
    private array $entries;
    private int $maxEntryBytes;
    private ?\ZipArchive $archive = null;
    /** @var array<string, string>|null */
    private ?array $contents;

    /**
     * @param array<string, int> $entries
     * @param array<string, string>|null $contents in-memory contents when the archive is not kept
     */
    public function __construct(
        string $path,
        string $mainEntry,
        array $entries,
        int $maxEntryBytes,
        ?array $contents = null
    ) {
        $this->path = $path;
        $this->mainEntry = $mainEntry;
        $this->entries = $entries;
        $this->maxEntryBytes = $maxEntryBytes;
        $this->contents = $contents;
    }

    /**
     * The archive entry name of the main KML document.
     */
    public function getMainEntry(): string
    {
        return $this->mainEntry;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $names = [];
        foreach (array_keys($this->entries) as $name) {
            if ($name !== $this->mainEntry) {
                $names[] = $name;
            }
        }
        sort($names, SORT_STRING);

        return $names;
    }

    public function has(string $name): bool
    {
        return isset($this->entries[$name]);
    }

    /**
     * Reads one entry into memory. The caller is responsible for knowing the
     * size limit; entries above it are rejected.
     */
    public function read(string $name): string
    {
        if (!isset($this->entries[$name])) {
            throw new GeoDataException(sprintf('KMZ resource "%s" does not exist.', $name));
        }
        if ($this->entries[$name] > $this->maxEntryBytes) {
            throw new GeoDataException(sprintf('KMZ resource "%s" exceeds the size limit.', $name));
        }
        if ($this->contents !== null) {
            return $this->contents[$name] ?? '';
        }

        $archive = $this->archive();
        $contents = $archive->getFromName($name);
        if (!is_string($contents)) {
            throw new GeoDataException(sprintf('Unable to read KMZ resource "%s".', $name));
        }
        if (strlen($contents) > $this->maxEntryBytes) {
            throw new GeoDataException(sprintf('KMZ resource "%s" exceeds the size limit.', $name));
        }

        return $contents;
    }

    /**
     * Resolves a KML href relative to the main entry to an archive entry name,
     * or returns null for external URLs, absolute paths and missing entries.
     */
    public function resolve(string $href): ?string
    {
        $href = trim($href);
        if ($href === '') {
            return null;
        }

        // Strip query string and fragment; they are not archive entry names.
        $href = preg_split('/[?#]/', $href)[0] ?? '';
        if ($href === '') {
            return null;
        }

        // Hrefs are URI references: percent escapes decode to entry names.
        $href = rawurldecode($href);
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $href) === 1) {
            return null;
        }
        if (str_starts_with($href, '/') || str_contains($href, '\\')) {
            return null;
        }

        $base = '';
        $slash = strrpos($this->mainEntry, '/');
        if ($slash !== false) {
            $base = substr($this->mainEntry, 0, $slash + 1);
        }

        $resolved = $this->normalize($base . $href);
        if ($resolved === null || !isset($this->entries[$resolved])) {
            return null;
        }

        return $resolved;
    }

    public function close(): void
    {
        if ($this->archive !== null) {
            $this->archive->close();
            $this->archive = null;
        }
    }

    private function archive(): \ZipArchive
    {
        if ($this->archive !== null) {
            return $this->archive;
        }
        if (!class_exists(\ZipArchive::class)) {
            throw new GeoDataException('Reading KMZ resources requires the zip extension.');
        }

        $archive = new \ZipArchive();
        if ($archive->open($this->path, \ZipArchive::RDONLY) !== true) {
            throw new GeoDataException(sprintf('Unable to open KMZ archive "%s".', $this->path));
        }
        $this->archive = $archive;

        return $archive;
    }

    private function normalize(string $name): ?string
    {
        $parts = [];
        foreach (explode('/', $name) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if ($parts === []) {
                    return null;
                }
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }
        if ($parts === []) {
            return null;
        }

        return implode('/', $parts);
    }
}
