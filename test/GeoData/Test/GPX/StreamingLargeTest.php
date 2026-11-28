<?php

namespace Tests\GeoData\GPX;

use PHPUnit\Framework\TestCase;

/**
 * Streaming acceptance test: a generated single-track GPX file must stream in a
 * subprocess with a fixed memory limit. The default run uses 2 MiB so it is
 * fast, while proving the same logic as the large acceptance test. The opt-in
 * >100 MiB acceptance run is `make test-large`, which sets
 * GEODATA_LARGE_BYTES=104857600 and runs only this test.
 */
final class StreamingLargeTest extends TestCase
{
    private const DEFAULT_TARGET_BYTES = 2 * 1024 * 1024;
    private const MEMORY_LIMIT = '64M';

    private string $path = '';

    protected function tearDown(): void
    {
        if ($this->path !== '' && is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function testStreamsSingleTrackUnderMemoryLimit(): void
    {
        $targetBytes = self::targetBytes();

        $this->path = (string) tempnam(sys_get_temp_dir(), 'geodata-large-');
        $points = $this->generate($this->path, $targetBytes);

        clearstatcache(true, $this->path);
        $size = filesize($this->path);
        $this->assertNotFalse($size);
        $this->assertGreaterThan($targetBytes, $size);

        $script = __DIR__ . '/stream-counter.php';
        $command = escapeshellarg(PHP_BINARY)
            . ' -d memory_limit=' . self::MEMORY_LIMIT . ' '
            . escapeshellarg($script)
            . ' '
            . escapeshellarg($this->path)
            . ' '
            . $points;
        exec($command . ' 2>&1', $output, $exitCode);

        $result = implode("\n", $output);
        $this->assertSame(0, $exitCode, $result);
        $this->assertStringContainsString('points=' . $points, $result);
        $this->assertStringContainsString('peak_bytes=', $result);
        $this->assertStringContainsString('metadata=Large', $result);
        $this->assertStringContainsString('first_lon=19.000000', $result);
        $this->assertStringContainsString(
            'middle_lon=' . sprintf('%.6F', 19.0 + (intdiv($points, 2) % 100000) / 1000000),
            $result
        );
        $this->assertStringContainsString(
            'last_lon=' . sprintf('%.6F', 19.0 + (($points - 1) % 100000) / 1000000),
            $result
        );

        $statsScript = dirname(__DIR__, 4) . '/examples/gpx-stats-streaming.php';
        $statsCommand = escapeshellarg(PHP_BINARY)
            . ' -d memory_limit=' . self::MEMORY_LIMIT . ' '
            . escapeshellarg($statsScript)
            . ' '
            . escapeshellarg($this->path);
        exec($statsCommand . ' 2>&1', $statsOutput, $statsExitCode);

        $statsJson = implode("\n", $statsOutput);
        $this->assertSame(0, $statsExitCode, $statsJson);
        $stats = json_decode($statsJson, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($points, $stats['points']);
        $this->assertSame(1, $stats['segments']);
        $this->assertGreaterThan(0.0, $stats['length_m']);
    }

    public function testStreamWritesAndReadsBackUnderMemoryLimit(): void
    {
        $targetBytes = self::targetBytes();
        // Each generated <trkpt> line is shorter than 70 bytes.
        $points = intdiv($targetBytes, 70) + 1000;

        $this->path = (string) tempnam(sys_get_temp_dir(), 'geodata-large-');
        $script = __DIR__ . '/stream-roundtrip.php';
        $command = escapeshellarg(PHP_BINARY)
            . ' -d memory_limit=' . self::MEMORY_LIMIT . ' '
            . escapeshellarg($script)
            . ' '
            . escapeshellarg($this->path)
            . ' '
            . $points;
        exec($command . ' 2>&1', $output, $exitCode);

        $result = implode("\n", $output);
        $this->assertSame(0, $exitCode, $result);
        $this->assertStringContainsString('written_points=' . $points, $result);
        $this->assertStringContainsString('points=' . $points, $result);
        $this->assertStringContainsString('tracks=1', $result);
        $this->assertStringContainsString('segments=1', $result);
        $this->assertStringContainsString('peak_bytes=', $result);
        $this->assertStringContainsString('first_lon=19.000000', $result);
        $this->assertStringContainsString(
            'last_lon=' . sprintf('%.6F', 19.0 + (($points - 1) % 100000) / 1000000),
            $result
        );

        clearstatcache(true, $this->path);
        $size = filesize($this->path);
        $this->assertNotFalse($size);
        $this->assertGreaterThan($targetBytes, $size);
    }

    private static function targetBytes(): int
    {
        $bytes = filter_var(
            getenv('GEODATA_LARGE_BYTES'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 64 * 1024]]
        );

        return $bytes === false ? self::DEFAULT_TARGET_BYTES : $bytes;
    }

    private function generate(string $path, int $targetBytes): int
    {
        $handle = fopen($path, 'wb');
        $this->assertNotFalse($handle);

        fwrite($handle, '<?xml version="1.0" encoding="UTF-8"?>' . "\n");
        fwrite($handle, '<gpx version="1.1" creator="large-test" xmlns="http://www.topografix.com/GPX/1/1">' . "\n");
        fwrite($handle, '  <metadata><name>Large</name></metadata>' . "\n");
        fwrite($handle, '  <trk><name>Large</name><trkseg>' . "\n");

        $points = 0;
        $index = 0;
        while (ftell($handle) < $targetBytes + 1024) {
            $latitude = 50.0 + ($index % 100000) / 1000000;
            $longitude = 19.0 + ($index % 100000) / 1000000;
            fwrite($handle, sprintf(
                "    <trkpt lat=\"%.6F\" lon=\"%.6F\"><ele>%d.0</ele></trkpt>\n",
                $latitude,
                $longitude,
                $index % 500
            ));
            $points++;
            $index++;
        }

        fwrite($handle, "  </trkseg></trk>\n</gpx>\n");
        fclose($handle);

        return $points;
    }
}
