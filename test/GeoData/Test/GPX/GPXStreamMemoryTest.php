<?php

namespace Tests\GeoData\GPX;

use PHPUnit\Framework\TestCase;

/**
 * Normal-CI regression guard: a generated multi-megabyte track must stream in a
 * subprocess with a fixed low memory limit. The size-parametrized acceptance
 * test is StreamingLargeTest; make test-large raises it above 100 MiB.
 */
final class GPXStreamMemoryTest extends TestCase
{
    public function testStreamsGeneratedTrackUnderMemoryGuard(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'geodata-stream-');
        $this->assertNotFalse($path);

        try {
            $points = $this->generate($path);
            $script = __DIR__ . '/stream-memory.php';
            $command = escapeshellarg(PHP_BINARY)
                . ' -d memory_limit=16M '
                . escapeshellarg($script)
                . ' '
                . escapeshellarg($path);
            exec($command . ' 2>&1', $output, $exitCode);

            $result = implode("\n", $output);
            $this->assertSame(0, $exitCode, $result);
            $this->assertStringContainsString('points=' . $points, $result);
            $this->assertStringContainsString('peak_bytes=', $result);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function generate(string $path): int
    {
        $handle = fopen($path, 'wb');
        $this->assertNotFalse($handle);

        fwrite($handle, '<?xml version="1.0" encoding="UTF-8"?>' . "\n");
        fwrite($handle, '<gpx version="1.1" creator="memory-test" xmlns="http://www.topografix.com/GPX/1/1">' . "\n");
        fwrite($handle, '<trk><trkseg>' . "\n");

        $points = 20000;
        for ($index = 0; $index < $points; $index++) {
            fwrite($handle, sprintf(
                "<trkpt lat=\"%.6F\" lon=\"%.6F\"/>\n",
                50.0 + ($index % 1000) / 1000000,
                19.0 + ($index % 1000) / 1000000
            ));
        }

        fwrite($handle, "</trkseg></trk>\n</gpx>\n");
        fclose($handle);

        return $points;
    }
}
