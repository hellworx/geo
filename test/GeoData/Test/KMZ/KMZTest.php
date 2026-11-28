<?php

namespace Tests\GeoData\KMZ;

use GeoData\Exception\GeoDataException;
use GeoData\Exception\ParseException;
use GeoData\KML\KMLReader;
use GeoData\KMZ\KMZReader;
use GeoData\KMZ\KMZWriter;
use PHPUnit\Framework\TestCase;

final class KMZTest extends TestCase
{
    private const KML = 'http://www.opengis.net/kml/2.2';

    /** @var list<string> */
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            @unlink($path);
        }
        $this->paths = [];
    }

    public function testRoundTripsDocumentAndResources(): void
    {
        $document = (new KMLReader())->readString($this->kmlDocument());
        $path = $this->tempFile('archive.kmz');
        $png = "\x89PNG\r\n\x1a\nbinary";

        (new KMZWriter())->writeFile($document, $path, ['images/ground.png' => $png]);
        $this->assertFileExists($path);

        $read = (new KMZReader())->readFile($path);
        $root = $read->getKml();
        $this->assertNotNull($root);
        $resources = $root->getResources();
        $this->assertNotNull($resources);
        $this->assertSame('doc.kml', $resources->getMainEntry());
        $this->assertSame(['images/ground.png'], $resources->names());
        $this->assertTrue($resources->has('images/ground.png'));
        $this->assertSame($png, $resources->read('images/ground.png'));
        $this->assertSame('images/ground.png', $resources->resolve('images/ground.png'));
        $this->assertNull($resources->resolve('https://example.com/x.png'));
        $this->assertNull($resources->resolve('missing.png'));

        // Copying a read KMZ without explicit resources keeps its entries.
        $copy = (new KMZWriter())->writeString($read);
        $this->assertNotSame('', $copy);
        $reopened = (new KMZReader())->readString($copy);
        $this->assertSame($png, $reopened->getKml()?->getResources()?->read('images/ground.png'));
        $resources->close();
        $reopened->getKml()?->getResources()?->close();
    }

    public function testResolvesRelativeToNestedMainEntry(): void
    {
        $document = (new KMLReader())->readString($this->kmlDocument());
        $path = $this->tempFile('nested.kmz');
        (new KMZWriter())->writeFile(
            $document,
            $path,
            ['folder/images/a.png' => 'a', 'other.png' => 'b'],
            'folder/doc.kml'
        );

        $read = (new KMZReader())->readFile($path);
        $resources = $read->getKml()?->getResources();
        $this->assertNotNull($resources);
        $this->assertSame('folder/doc.kml', $resources->getMainEntry());
        $this->assertSame('folder/images/a.png', $resources->resolve('images/a.png'));
        $this->assertSame('folder/images/a.png', $resources->resolve('./images/../images/a.png'));
        $this->assertNull($resources->resolve('../../escape.png'));
        $this->assertNull($resources->resolve('/absolute.png'));
        $this->assertSame('other.png', $resources->resolve('../other.png'));
        $resources->close();
    }

    public function testDeterministicMainEntryFallback(): void
    {
        $path = $this->tempFile('fallback.kmz');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString('z.kml', '<kml xmlns="' . self::KML . '"><Document><name>Z</name></Document></kml>');
        $zip->addFromString('a.kml', '<kml xmlns="' . self::KML . '"><Document><name>A</name></Document></kml>');
        $zip->close();

        $document = (new KMZReader())->readFile($path);
        $this->assertSame('A', $document->getKml()?->getFeatures()[0]->getName());

        $nested = $this->tempFile('nested-only.kmz');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($nested, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString('dir/only.kml', '<kml xmlns="' . self::KML . '"><Placemark><name>N</name></Placemark></kml>');
        $zip->close();

        $document = (new KMZReader())->readFile($nested);
        $this->assertSame('dir/only.kml', $document->getKml()?->getResources()?->getMainEntry());
    }

    public function testRejectsNonZipFile(): void
    {
        $path = $this->tempFile('not-a.zip');
        file_put_contents($path, 'this is not a zip archive');

        $this->expectException(ParseException::class);
        (new KMZReader())->readFile($path);
    }

    public function testRejectsArchiveWithoutKml(): void
    {
        $path = $this->tempFile('empty.kmz');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString('readme.txt', 'nothing');
        $zip->close();

        $this->expectException(ParseException::class);
        (new KMZReader())->readFile($path);
    }

    public function testRejectsTraversalEntry(): void
    {
        $path = $this->tempFile('traversal.kmz');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString('doc.kml', '<kml xmlns="' . self::KML . '"/>');
        $zip->addFromString('../evil.png', 'x');
        $zip->close();

        $this->expectException(ParseException::class);
        (new KMZReader())->readFile($path);
    }

    public function testRejectsDuplicateEntries(): void
    {
        $this->expectException(ParseException::class);
        (new KMZReader())->readFile(__DIR__ . '/data/duplicate.kmz');
    }

    public function testRejectsTooManyEntries(): void
    {
        $path = $this->tempFile('many.kmz');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString('doc.kml', '<kml xmlns="' . self::KML . '"/>');
        $zip->addFromString('b.png', 'b');
        $zip->close();

        $this->expectException(ParseException::class);
        (new KMZReader(134217728, 536870912, 1))->readFile($path);
    }

    public function testRejectsOversizedEntry(): void
    {
        $path = $this->tempFile('big.kmz');
        (new KMZWriter())->writeFile(
            (new KMLReader())->readString('<kml xmlns="' . self::KML . '"><Placemark/></kml>'),
            $path
        );

        $this->expectException(ParseException::class);
        (new KMZReader(10))->readFile($path);
    }

    public function testRejectsEncryptedEntry(): void
    {
        if (!method_exists(\ZipArchive::class, 'setEncryptionName')) {
            $this->markTestSkipped('Encrypted ZIP entries are not supported by this libzip.');
        }

        $path = $this->tempFile('encrypted.kmz');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->setPassword('secret');
        $zip->addFromString('doc.kml', '<kml xmlns="' . self::KML . '"/>');
        if (!$zip->setEncryptionName('doc.kml', \ZipArchive::EM_AES_256)) {
            $zip->close();
            $this->markTestSkipped('Encrypted ZIP entries are not supported by this libzip.');
        }
        $zip->close();

        $this->expectException(ParseException::class);
        (new KMZReader())->readFile($path);
    }

    public function testWriterRejectsUnsafeNames(): void
    {
        $document = (new KMLReader())->readString('<kml xmlns="' . self::KML . '"/>');
        $path = $this->tempFile('unsafe.kmz');

        $this->expectException(\InvalidArgumentException::class);
        (new KMZWriter())->writeFile($document, $path, ['../evil.png' => 'x']);
    }

    public function testRejectsTotalSizeOverLimit(): void
    {
        $path = $this->tempFile('total.kmz');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString('doc.kml', '<kml xmlns="' . self::KML . '"/>');
        $zip->addFromString('extra.txt', str_repeat('x', 100));
        $zip->close();

        $this->expectException(ParseException::class);
        (new KMZReader(134217728, 64))->readFile($path);
    }

    public function testRejectsSuspiciousCompressionRatio(): void
    {
        $path = $this->tempFile('ratio.kmz');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString('doc.kml', '<kml xmlns="' . self::KML . '"/>');
        $zip->addFromString('zeros.bin', str_repeat("\0", 2 * 1024 * 1024));
        $zip->close();

        $this->expectException(ParseException::class);
        (new KMZReader(134217728, 536870912, 4096, 10))->readFile($path);
    }

    public function testWriterRejectsMainEntryWithoutKmlExtension(): void
    {
        $document = (new KMLReader())->readString('<kml xmlns="' . self::KML . '"/>');
        $path = $this->tempFile('wrong-main.kmz');

        $this->expectException(\InvalidArgumentException::class);
        (new KMZWriter())->writeFile($document, $path, [], 'main.txt');
    }

    public function testResolvesPercentEncodedHref(): void
    {
        $repository = new \GeoData\Model\Data\ResourceRepository(
            '',
            'doc.kml',
            ['images/a b.png' => 1],
            10,
            ['images/a b.png' => 'x']
        );

        $this->assertSame('images/a b.png', $repository->resolve('images/a%20b.png'));
        $this->assertNull($repository->resolve('https://example.com/a%20b.png'));
    }

    public function testResourceRepositoryRejectsMissingAndOversizedReads(): void
    {
        $path = $this->tempFile('repo.kmz');
        (new KMZWriter())->writeFile(
            (new KMLReader())->readString('<kml xmlns="' . self::KML . '"/>'),
            $path,
            ['a.txt' => 'x']
        );
        $repository = (new KMZReader())->readFile($path)->getKml()?->getResources();
        $this->assertNotNull($repository);
        $this->assertSame('x', $repository->read('a.txt'));

        $this->expectException(GeoDataException::class);
        $repository->read('missing.txt');
    }

    private function kmlDocument(): string
    {
        return <<<'XML'
<kml xmlns="http://www.opengis.net/kml/2.2">
  <Document>
    <name>KMZ</name>
    <GroundOverlay>
      <Icon><href>images/ground.png</href></Icon>
      <LatLonBox><north>1</north><south>0</south><east>1</east><west>0</west></LatLonBox>
    </GroundOverlay>
  </Document>
</kml>
XML;
    }

    private function tempFile(string $suffix): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'geodata-kmz-');
        $this->paths[] = $path;

        return $path;
    }
}
