<?php

namespace Geo\OSF;

use Geo\Exception\InvalidArgumentException;
use Geo\Exception\ParseException;
use Geo\Exception\RuntimeException;
use Geo\GPX\GPXReader;
use Geo\Model\Document;
use Geo\Model\Metadata;
use Geo\ReaderInterface;

/**
 * OSF (OsmAnd package) is a renamed ZIP archive whose root `items.json`
 * manifest lists the files it carries. This reader extracts only the GPX
 * entries: every `type === "GPX"` item is parsed with {@see GPXReader} and
 * its features are flattened into one Document, in manifest order.
 *
 * The decoded manifest is kept in the document metadata property `osf`, so
 * display options (`show_arrows`, `total_distance`, ...) survive the read
 * without leaking into any format writer. Non-GPX items, unlisted entries
 * and per-file GPX metadata are not modelled.
 */
final class OSFReader implements ReaderInterface
{
    private const MANIFEST = 'items.json';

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
            throw new InvalidArgumentException('OSF limits must be positive.');
        }
        $this->maxEntries = $maxEntries;
        $this->maxEntryBytes = $maxEntryBytes;
        $this->maxTotalBytes = $maxTotalBytes;
        $this->maxRatio = $maxRatio;
    }

    public function readFile(string $path): Document
    {
        $this->assertZipAvailable();
        if (!is_file($path) || !is_readable($path)) {
            throw new ParseException(sprintf('Unable to read OSF file "%s".', $path));
        }

        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new ParseException(sprintf('Unable to open OSF file "%s".', $path));
        }

        try {
            $this->validateEntries($zip);

            return $this->readArchive($zip);
        } finally {
            $zip->close();
        }
    }

    public function readString(string $contents): Document
    {
        if (strlen($contents) > $this->maxTotalBytes) {
            throw new ParseException('The OSF archive exceeds the configured size limit.');
        }
        $temporary = $this->temporaryFile();
        try {
            if (@file_put_contents($temporary, $contents) === false) {
                throw new RuntimeException('Unable to buffer the OSF archive.');
            }

            return $this->readFile($temporary);
        } finally {
            @unlink($temporary);
        }
    }

    private function readArchive(\ZipArchive $zip): Document
    {
        $manifest = $this->readManifest($zip);

        $document = new Document();
        $metadata = new Metadata();
        $metadata->setProperty('osf', $manifest);
        $document->setMetadata($metadata);

        $seen = [];
        foreach ($manifest['items'] as $index => $item) {
            if (($item['type'] ?? null) !== 'GPX') {
                continue;
            }
            if (!isset($item['file']) || !is_string($item['file']) || $item['file'] === '') {
                throw new ParseException(sprintf('OSF item %d has no GPX file.', $index));
            }
            $name = $this->entryName($item['file']);
            if (isset($seen[$name])) {
                throw new ParseException(sprintf('OSF item %d repeats GPX entry "%s".', $index, $name));
            }
            $seen[$name] = true;

            $contents = $zip->getFromName($name);
            if (!is_string($contents)) {
                throw new ParseException(sprintf('OSF item %d refers to missing entry "%s".', $index, $name));
            }
            try {
                $inner = (new GPXReader())->readString($contents);
            } catch (ParseException $exception) {
                throw new ParseException(
                    sprintf('Unable to parse GPX entry "%s": %s', $name, $exception->getMessage()),
                    0,
                    $exception
                );
            }
            foreach ($inner->getFeatures() as $feature) {
                $document->addFeature($feature);
            }
        }

        return $document;
    }

    /**
     * @return array{version: mixed, items: list<array<string, mixed>>}
     */
    private function readManifest(\ZipArchive $zip): array
    {
        $contents = $zip->getFromName(self::MANIFEST);
        if (!is_string($contents)) {
            throw new ParseException('The OSF archive contains no items.json manifest.');
        }
        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new ParseException('The OSF items.json manifest is not valid JSON.', 0, $exception);
        }
        if (!is_array($decoded)) {
            throw new ParseException('The OSF items.json manifest must be a JSON object.');
        }
        if (!isset($decoded['items']) || !is_array($decoded['items']) || !array_is_list($decoded['items'])) {
            throw new ParseException('The OSF items.json manifest has no items list.');
        }
        foreach ($decoded['items'] as $index => $item) {
            if (!is_array($item)) {
                throw new ParseException(sprintf('OSF item %d is not a JSON object.', $index));
            }
        }

        return [
            'version' => $decoded['version'] ?? null,
            'items' => $decoded['items'],
        ];
    }

    private function entryName(string $file): string
    {
        $name = str_starts_with($file, '/') ? substr($file, 1) : $file;
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\') || str_contains($name, '#')) {
            throw new ParseException(sprintf('OSF item refers to an unsafe file "%s".', $file));
        }
        if (str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name) === 1) {
            throw new ParseException(sprintf('OSF item refers to an absolute file "%s".', $file));
        }
        foreach (explode('/', $name) as $segment) {
            if ($segment === '..' || $segment === '.') {
                throw new ParseException(sprintf('OSF item refers to an escaping file "%s".', $file));
            }
        }

        return $name;
    }

    private function validateEntries(\ZipArchive $zip): void
    {
        $count = $zip->numFiles;
        if ($count < 1 || $count > $this->maxEntries) {
            throw new ParseException(sprintf(
                'The OSF archive has %d entries; the limit is %d.',
                $count,
                $this->maxEntries
            ));
        }

        $names = [];
        $total = 0;
        for ($index = 0; $index < $count; $index++) {
            $stat = $zip->statIndex($index);
            if ($stat === false) {
                throw new ParseException('Unable to read an OSF archive entry.');
            }
            $name = (string) $stat['name'];
            $this->assertSafeName($name);
            if (isset($names[$name])) {
                throw new ParseException(sprintf('The OSF archive has a duplicate entry "%s".', $name));
            }
            $names[$name] = true;

            $size = (int) $stat['size'];
            $compressed = (int) $stat['comp_size'];
            if ($size < 0 || $compressed < 0) {
                throw new ParseException(sprintf('The OSF entry "%s" has a negative size.', $name));
            }
            if ($size > $this->maxEntryBytes) {
                throw new ParseException(sprintf('The OSF entry "%s" is too large.', $name));
            }
            if ($size > 0 && $compressed === 0) {
                throw new ParseException(sprintf(
                    'The OSF entry "%s" has an empty compressed size.',
                    $name
                ));
            }
            $total += $size;
            if ($total > $this->maxTotalBytes) {
                throw new ParseException('The OSF archive expands beyond the configured size limit.');
            }
            if ($compressed > 0 && $size > $compressed * $this->maxRatio) {
                throw new ParseException(sprintf('The OSF entry "%s" has a suspicious compression ratio.', $name));
            }
            if ((int) $stat['encryption_method'] !== 0) {
                throw new ParseException(sprintf('The OSF entry "%s" is encrypted.', $name));
            }
        }
    }

    private function assertSafeName(string $name): void
    {
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\') || str_contains($name, '#')) {
            throw new ParseException('The OSF archive contains an unsafe entry name.');
        }
        if (str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name) === 1) {
            throw new ParseException(sprintf('The OSF entry "%s" uses an absolute path.', $name));
        }
        foreach (explode('/', $name) as $segment) {
            if ($segment === '..' || $segment === '.') {
                throw new ParseException(sprintf('The OSF entry "%s" escapes the archive root.', $name));
            }
        }
    }

    private function temporaryFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-osf-');
        if ($path === false) {
            throw new RuntimeException('Unable to create a temporary OSF file.');
        }

        return $path;
    }

    private function assertZipAvailable(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('OSF support requires the zip extension.');
        }
    }
}
