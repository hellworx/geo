<?php

namespace Tests\Geo\KML;

use PHPUnit\Framework\TestCase;

/**
 * Fast regression guard: a generated KML file with many placemarks must stream
 * in a subprocess with a fixed low memory limit.
 */
final class KMLStreamMemoryTest extends TestCase
{
    public function testStreamsGeneratedPlacemarksUnderMemoryGuard(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-kml-stream-');
        $this->assertNotFalse($path);

        try {
            $features = $this->generate($path);
            $script = __DIR__ . '/stream-memory.php';
            $command = escapeshellarg(PHP_BINARY)
                . ' -d memory_limit=16M '
                . escapeshellarg($script)
                . ' '
                . escapeshellarg($path);
            exec($command . ' 2>&1', $output, $exitCode);

            $result = implode("\n", $output);
            $this->assertSame(0, $exitCode, $result);
            $this->assertStringContainsString('features=' . $features, $result);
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
        fwrite(
            $handle,
            '<kml xmlns="http://www.opengis.net/kml/2.2"><Document>' . "\n"
        );

        $features = 30000;
        for ($index = 0; $index < $features; $index++) {
            fwrite($handle, sprintf(
                '<Placemark><name>P%d</name><Point><coordinates>%.7F,%.7F</coordinates></Point></Placemark>'
                . "\n",
                $index,
                19.0 + ($index % 1000) / 1000000,
                50.0 + ($index % 1000) / 1000000
            ));
        }

        fwrite($handle, "</Document></kml>\n");
        fclose($handle);

        return $features;
    }
}
