<?php

namespace Tests\GeoData\Support;

use RuntimeException;

/**
 * Write-only stream wrapper that turns into a broken sink, for testing how
 * writers react when the storage fails underneath them.
 *
 * Register it once with `FaultyStream::register()`, arm the next opened stream
 * with `FaultyStream::failAfter()` (and/or `failOnClose()`), write to
 * `FaultyStream::path()` — that works for anything accepting stream paths,
 * including `XMLWriter::openURI()` and `fopen()` — and inspect the counters
 * afterwards. Exactly one armed sink at a time is supported, which is all a
 * sequential test needs.
 *
 * A close callback that *returns* failure is invisible to `fclose()`, so
 * `failOnClose()` throws instead; that exception travels out of `fclose()` and
 * proves the caller does not swallow close failures. `FaultyStream::FULL_DISK`
 * covers paths that must open a real file themselves, such as `ZipArchive`.
 */
final class FaultyStream
{
    public const PROTOCOL = 'geodata-fault';

    /** The real device that opens fine and rejects every byte with ENOSPC. */
    public const FULL_DISK = '/dev/full';

    /** @var int Bytes accepted since arming. */
    public static int $accepted = 0;

    /** @var int Bytes of write attempts the sink refused. */
    public static int $rejected = 0;

    /** Everything the sink accepted, in order. */
    public static string $contents = '';

    private static int $budget = 0;
    private static bool $failClose = false;
    /** @var int|null Largest number of bytes a single write accepts. */
    private static ?int $chunk = null;

    /** @var resource|null */
    private $buffer;

    /**
     * PHP assigns the stream context when a wrapper is opened; the stream
     * wrapper contract requires this to be a public property.
     *
     * @var resource|null
     */
    public $context;

    public static function register(): void
    {
        if (!in_array(self::PROTOCOL, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::PROTOCOL, self::class);
        }
        self::failAfter(0);
    }

    /**
     * Arms the sink for the next opened stream: writes up to `$budget` bytes
     * pass, every later write fails as if the disk filled up.
     */
    public static function failAfter(int $budget): void
    {
        self::$accepted = 0;
        self::$rejected = 0;
        self::$contents = '';
        self::$budget = $budget;
        self::$failClose = false;
        self::$chunk = null;
    }

    /**
     * Arms the sink for the next stream so every write accepts at most
     * `$bytes` bytes, forcing the caller to loop over short writes. Nothing
     * is rejected.
     */
    public static function partialWrites(int $bytes): void
    {
        self::failAfter(PHP_INT_MAX);
        self::$chunk = max(1, $bytes);
    }

    /**
     * Makes the next close throw, standing in for a storage-level close error.
     */
    public static function failOnClose(): void
    {
        self::$failClose = true;
    }

    public static function path(string $name = 'sink'): string
    {
        return self::PROTOCOL . '://' . $name;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
    {
        if (!str_starts_with($mode, 'w')) {
            return false;
        }
        $this->buffer = fopen('php://memory', 'w+');

        return $this->buffer !== false;
    }

    /**
     * @param string $data
     */
    public function stream_write($data): int
    {
        $length = strlen($data);
        if (self::$accepted + $length > self::$budget) {
            self::$rejected += $length;

            return -1;
        }
        $take = self::$chunk === null ? $length : min(self::$chunk, $length);
        self::$accepted += $take;
        $accepted = substr($data, 0, $take);
        self::$contents .= $accepted;

        return (int) fwrite($this->buffer, $accepted);
    }

    public function rename(string $from, string $to): bool
    {
        return true;
    }

    public function unlink(string $path): bool
    {
        return true;
    }

    /**
     * @return array<int|string, int>
     */
    public function url_stat(string $path, int $flags): array
    {
        $mode = 0100644;

        return [2 => $mode, 'mode' => $mode, 7 => self::$accepted, 'size' => self::$accepted];
    }

    /**
     * @return array<int, mixed>
     */
    public function stream_stat(): array
    {
        return is_resource($this->buffer) ? fstat($this->buffer) : [];
    }

    public function stream_close(): void
    {
        if (is_resource($this->buffer)) {
            fclose($this->buffer);
        }
        if (self::$failClose) {
            throw new \RuntimeException('The fault sink refused to close.');
        }
    }

    /**
     * Whether this machine has a working `/dev/full` (opens, rejects writes).
     * Tests that need it skip when it returns false, because the fault cannot
     * be injected on a host without the device.
     */
    public static function fullDiskWorks(): bool
    {
        if (!file_exists(self::FULL_DISK)) {
            return false;
        }
        $handle = @fopen(self::FULL_DISK, 'wb');
        if ($handle === false) {
            return false;
        }

        $written = @fwrite($handle, 'x');
        fclose($handle);

        return $written === false;
    }
}
