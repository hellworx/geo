<?php

namespace Tests\Geo\Support;

/**
 * Builds ZIP archives for tests. OSF and KMZ both read ZIP archives, so
 * both test classes use this instead of duplicating the archive builders.
 */
final class ZipArchiveFactory
{
    /**
     * @param array<string, string> $entries
     */
    public static function create(array $entries): string
    {
        $path = self::temporaryPath();
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Unable to create a test archive.');
        }
        try {
            foreach ($entries as $name => $contents) {
                if (!$zip->addFromString($name, $contents)) {
                    throw new \RuntimeException(sprintf('Unable to add "%s" to a test archive.', $name));
                }
            }
        } finally {
            $zip->close();
        }

        return $path;
    }

    /**
     * Builds a stored ZIP file directly so tests can create entries that
     * ZipArchive itself would normalise (duplicates, bogus sizes).
     *
     * @param list<array{name: string, data: string, size?: int, compressed?: int}> $entries
     */
    public static function createRaw(array $entries): string
    {
        $local = '';
        $central = '';
        foreach ($entries as $entry) {
            $name = $entry['name'];
            $data = $entry['data'];
            $size = $entry['size'] ?? strlen($data);
            $compressed = $entry['compressed'] ?? strlen($data);
            $crc = crc32($data);
            $offset = strlen($local);

            $local .= pack(
                'VvvvvvVVVvv',
                0x04034b50,
                20,
                0,
                0,
                0,
                0,
                $crc,
                $compressed,
                $size,
                strlen($name),
                0
            ) . $name . $data;
            $central .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20,
                20,
                0,
                0,
                0,
                0,
                $crc,
                $compressed,
                $size,
                strlen($name),
                0,
                0,
                0,
                0,
                0,
                $offset
            ) . $name;
        }

        $eocd = pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            count($entries),
            count($entries),
            strlen($central),
            strlen($local),
            0
        );
        $path = self::temporaryPath();
        file_put_contents($path, $local . $central . $eocd);

        return $path;
    }

    private static function temporaryPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-zip-');
        if ($path === false) {
            throw new \RuntimeException('Unable to create a temporary archive path.');
        }
        @unlink($path);

        return $path;
    }
}
