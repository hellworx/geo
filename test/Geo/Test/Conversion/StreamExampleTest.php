<?php

namespace Tests\Geo\Conversion;

use PHPUnit\Framework\TestCase;

/**
 * The streaming conversion example must map every reader event, including
 * route points that are emitted separately from the route object.
 */
final class StreamExampleTest extends TestCase
{
    public function testStreamingExampleKeepsRoutesAndSeparateTracks(): void
    {
        $source = tempnam(sys_get_temp_dir(), 'geo-stream-gpx-');
        $target = tempnam(sys_get_temp_dir(), 'geo-stream-json-');
        $this->assertNotFalse($source);
        $this->assertNotFalse($target);

        try {
            file_put_contents($source, $this->gpx());
            $script = dirname(__DIR__, 4) . '/examples/gpx-to-geojson-stream.php';
            $command = escapeshellarg(PHP_BINARY)
                . ' ' . escapeshellarg($script)
                . ' ' . escapeshellarg($source)
                . ' ' . escapeshellarg($target);
            exec($command . ' 2>&1', $output, $exitCode);

            $this->assertSame(0, $exitCode, implode("\n", $output));
            $document = json_decode((string) file_get_contents($target), true, 512, JSON_THROW_ON_ERROR);
            $this->assertCount(3, $document['features']);

            $route = $document['features'][0];
            $this->assertSame('route', $route['properties']['gpxType']);
            $this->assertSame('LineString', $route['geometry']['type']);
            $this->assertCount(2, $route['geometry']['coordinates']);

            $this->assertSame('Ride', $document['features'][1]['properties']['gpxTrack']);
            $this->assertSame('track-0', $document['features'][2]['properties']['gpxTrack']);
        } finally {
            @unlink($source);
            @unlink($target);
        }
    }

    private function gpx(): string
    {
        return '<gpx version="1.1" creator="stream test" xmlns="http://www.topografix.com/GPX/1/1">'
            . '<rte><name>Road</name>'
            . '<rtept lat="50" lon="19"/><rtept lat="50.1" lon="19.1"/>'
            . '</rte>'
            . '<trk><name>Ride</name><trkseg><trkpt lat="50.2" lon="19.2"/></trkseg></trk>'
            . '<trk><name>Ride</name><trkseg><trkpt lat="50.3" lon="19.3"/></trkseg></trk>'
            . '</gpx>';
    }
}
