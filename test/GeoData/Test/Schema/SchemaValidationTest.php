<?php

namespace Tests\GeoData\Schema;

use GeoData\GPX\GPXReader;
use GeoData\GPX\GPXWriter;
use GeoData\KML\KMLReader;
use GeoData\KML\KMLWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\GeoData\Support\XmlSchemas;

/**
 * Standards compliance gate: every document family the library models is read,
 * written back, and validated against the official GPX 1.1 and KML 2.2/gx
 * schemas in `fixtures/xsd`.
 *
 * Fixtures are valid *input* on purpose: the first assertion proves that, so a
 * failure below always blames the writer, never the fixture.
 *
 * @see temp/Improvements.md for the defects listed in the ledger.
 */
final class SchemaValidationTest extends TestCase
{
    private const KML = 'http://www.opengis.net/kml/2.2';
    private const GX = 'http://www.google.com/kml/ext/2.2';
    private const ATOM = 'http://www.w3.org/2005/Atom';
    private const XAL = 'urn:oasis:names:tc:ciq:xsdschema:xAL:2.0';

    /**
     * The schemas are the oracle of this test, so a silent edit must not pass.
     */
    public function testBundledSchemasMatchThePublishedOnes(): void
    {
        $expected = [
            'gpx.xsd' => '9e4d1988b862edbe556305b130f8f6f1b29864fefd0dc02d5dab04ccdd1f34d6',
            'ogckml22.xsd' => '67bb8fd82e7098245360f2aeb2afb561a8eb868ec3660dc06542475f67a4b665',
            'kml22gx.xsd' => 'd929409bfc6846c8430317c1c31435e65027882dd87610fc99489b71a1ac013e',
            'atom-author-link.xsd' => '62bb577edde174cfcc68c7edfdab04f49c455d194d83e2dfa9649605126fa884',
            'xAL.xsd' => 'cc8353e803f2ccb594cea247b00935477d672f2c5b5affc95a04cb3721a50f0e',
        ];

        foreach ($expected as $name => $sha256) {
            $path = dirname(__DIR__) . '/fixtures/xsd/' . $name;
            $this->assertFileExists($path);
            $this->assertSame($sha256, hash_file('sha256', $path), $name . ' changed: re-download it and update the README');
        }
    }

    #[DataProvider('validGpxProvider')]
    public function testGeneratedGpxIsValid(string $fixture): void
    {
        $this->assertSame([], XmlSchemas::errors($fixture, XmlSchemas::gpx()), 'the fixture itself must be valid GPX 1.1');

        $generated = (new GPXWriter())->writeString((new GPXReader())->readString($fixture));

        $this->assertSame([], XmlSchemas::errors($generated, XmlSchemas::gpx()), $generated);
    }

    /**
     * The incremental writer is a second implementation of the same output, so
     * it gets its own validation run through the reader's event stream.
     */
    public function testStreamedGpxIsValid(): void
    {
        $source = (string) tempnam(sys_get_temp_dir(), 'geodata-gpx-');
        try {
            file_put_contents($source, self::gpx(<<<XML
                <metadata><name>Streamed</name><time>2026-01-01T08:00:00Z</time></metadata>
                <wpt lat="50.0614" lon="19.9372"><ele>219.0</ele><name>Main Square</name></wpt>
                <rte><name>Route</name><rtept lat="50.0614" lon="19.9372"/></rte>
                <trk>
                  <name>Track</name>
                  <trkseg>
                    <trkpt lat="50.0614" lon="19.9372"><ele>219.0</ele><time>2026-01-01T08:00:00Z</time></trkpt>
                    <trkpt lat="50.0620" lon="19.9400"><ele>221.0</ele><time>2026-01-01T08:05:00Z</time></trkpt>
                  </trkseg>
                </trk>
                <extensions><v:colour xmlns:v="urn:vendor">red</v:colour></extensions>
                XML));

            $writer = new GPXWriter();
            $writer->startString('hellworx/geodata tests');
            foreach ((new GPXReader())->stream($source) as $event) {
                $writer->apply($event);
            }
            $generated = (string) $writer->end();
        } finally {
            @unlink($source);
        }

        $this->assertSame([], XmlSchemas::errors($generated, XmlSchemas::gpx()), $generated);
    }

    #[DataProvider('validKmlProvider')]
    public function testGeneratedKmlIsValid(string $fixture): void
    {
        $this->assertSame([], XmlSchemas::errors($fixture, XmlSchemas::kml()), 'the fixture itself must be valid KML 2.2');

        $generated = (new KMLWriter())->writeString((new KMLReader())->readString($fixture));

        $this->assertSame([], XmlSchemas::errors($generated, XmlSchemas::kml()), $generated);
    }

    /**
     * Writers with known ordering defects: each entry states the libxml message
     * its output produces today. Fix a defect and this test fails with the hint,
     * so the ledger cannot silently rot. See temp/Improvements.md.
     */
    public function testKnownKmlWriterDefectsStayDocumented(): void
    {
        $ledger = self::invalidKmlOutput();
        $this->assertNotEmpty(
            $ledger,
            'Every known KML writer defect is fixed: delete this test and its ledger.'
        );

        foreach ($ledger as $name => [$fixture, $expectedMessage, $improvementId]) {
            $hint = sprintf(
                '"%s" is fixed: its output is valid KML now, so move the fixture to validKmlProvider() and delete the %s entry from INVALID_KML_OUTPUT.',
                $name,
                $improvementId
            );
            $this->assertSame([], XmlSchemas::errors($fixture, XmlSchemas::kml()), 'the fixture itself must be valid KML 2.2');

            $generated = (new KMLWriter())->writeString((new KMLReader())->readString($fixture));
            $errors = implode("\n", XmlSchemas::errors($generated, XmlSchemas::kml()));

            $this->assertNotSame('', $errors, $hint . "\n" . $generated);
            $this->assertStringContainsString($expectedMessage, $errors, $hint . "\n" . $generated);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validGpxProvider(): array
    {
        return [
            'track with segments' => [self::gpx(<<<XML
                <metadata>
                  <name>Krakow loop</name>
                  <desc>A sample</desc>
                  <time>2026-01-01T08:00:00Z</time>
                  <keywords>gpx, sample</keywords>
                  <bounds minlat="50.05" minlon="19.93" maxlat="50.07" maxlon="19.96"/>
                </metadata>
                <trk>
                  <name>Morning walk</name>
                  <type>walking</type>
                  <trkseg>
                    <trkpt lat="50.0614" lon="19.9372"><ele>219.0</ele><time>2026-01-01T08:00:00Z</time></trkpt>
                    <trkpt lat="50.0620" lon="19.9400"><ele>221.0</ele><time>2026-01-01T08:05:00Z</time></trkpt>
                  </trkseg>
                  <trkseg>
                    <trkpt lat="50.0650" lon="19.9550"><ele>228.0</ele><time>2026-01-01T08:20:00Z</time></trkpt>
                  </trkseg>
                </trk>
                XML)],
            'metadata links and waypoint' => [self::gpx(<<<XML
                <metadata>
                  <name>Meta</name>
                  <desc>Full metadata</desc>
                  <author>
                    <name>Jane Doe</name>
                    <email id="jane" domain="example.com"/>
                    <link href="https://example.com"><text>Jane</text><type>text/html</type></link>
                  </author>
                  <copyright author="Jane Doe"><year>2026</year><license>https://example.com/lic</license></copyright>
                  <link href="https://example.com"><text>Home</text></link>
                  <time>2026-01-01T08:00:00Z</time>
                  <bounds minlat="1" minlon="2" maxlat="3" maxlon="4"/>
                </metadata>
                <wpt lat="50.0614" lon="19.9372">
                  <ele>219.0</ele>
                  <time>2026-01-01T08:00:00Z</time>
                  <magvar>12.5</magvar>
                  <geoidheight>-34.0</geoidheight>
                  <name>Main Square</name>
                  <cmt>comment</cmt>
                  <desc>description</desc>
                  <src>device</src>
                  <link href="https://example.com/wpt"/>
                  <sym>Marker</sym>
                  <type>poi</type>
                  <fix>3d</fix>
                  <sat>9</sat>
                  <hdop>0.9</hdop>
                  <vdop>1.1</vdop>
                  <pdop>1.4</pdop>
                  <ageofdgpsdata>2.5</ageofdgpsdata>
                  <dgpsid>7</dgpsid>
                </wpt>
                XML)],
            'route and extensions' => [self::gpx(<<<XML
                <rte>
                  <name>Route</name>
                  <number>3</number>
                  <type>route</type>
                  <extensions><v:colour xmlns:v="urn:vendor">red</v:colour></extensions>
                  <rtept lat="50.0614" lon="19.9372"><ele>219.0</ele><name>Start</name></rtept>
                  <rtept lat="50.0620" lon="19.9400"><ele>221.0</ele><name>End</name></rtept>
                </rte>
                <trk>
                  <name>Track</name>
                  <extensions>
                    <gpxtpx:TrackPointExtension xmlns:gpxtpx="http://www.garmin.com/xmlschemas/TrackPointExtension/v1">
                      <gpxtpx:hr>120</gpxtpx:hr>
                    </gpxtpx:TrackPointExtension>
                  </extensions>
                  <trkseg>
                    <trkpt lat="50.0614" lon="19.9372">
                      <extensions>
                        <gpxtpx:TrackPointExtension xmlns:gpxtpx="http://www.garmin.com/xmlschemas/TrackPointExtension/v1">
                          <gpxtpx:hr>132</gpxtpx:hr>
                          <gpxtpx:cad>70</gpxtpx:cad>
                        </gpxtpx:TrackPointExtension>
                      </extensions>
                    </trkpt>
                  </trkseg>
                </trk>
                XML)],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validKmlProvider(): array
    {
        return [
            'container fields' => [self::kml(<<<XML
                <Document id="doc" targetId="old">
                  <name>Doc</name>
                  <visibility>1</visibility>
                  <open>1</open>
                  <atom:author><atom:name>Jane</atom:name><atom:email>jane@example.com</atom:email></atom:author>
                  <atom:link href="https://example.com/atom" rel="related"/>
                  <address>Street 1</address>
                  <xal:AddressDetails><xal:Country><xal:CountryName>PL</xal:CountryName></xal:Country></xal:AddressDetails>
                  <phoneNumber>123</phoneNumber>
                  <Snippet maxLines="1">short</Snippet>
                  <description><![CDATA[<b>Bold</b> tail]]></description>
                  <Placemark id="pm"><name>Placemark</name><Point><coordinates>1,2,3</coordinates></Point></Placemark>
                </Document>
                XML)],
            'gx multitrack' => [self::kml(<<<XML
                <Placemark>
                  <gx:MultiTrack>
                    <altitudeMode>clampToGround</altitudeMode>
                    <gx:interpolate>1</gx:interpolate>
                    <gx:Track><when>2026-01-02T03:04:05Z</when><gx:coord>2 3 4</gx:coord></gx:Track>
                    <gx:Track><when>2026-01-02T03:04:06Z</when><gx:coord>3 4 5</gx:coord></gx:Track>
                  </gx:MultiTrack>
                </Placemark>
                XML)],
            'styles' => [self::kml(<<<XML
                <Document>
                  <Style id="s">
                    <IconStyle>
                      <color>7f0000ff</color>
                      <scale>1.5</scale><heading>90</heading>
                      <Icon><href>icon.png</href></Icon>
                      <hotSpot x="0.5" y="0.5" xunits="fraction" yunits="fraction"/>
                    </IconStyle>
                    <LabelStyle><color>ff00ff00</color><scale>0.8</scale></LabelStyle>
                    <LineStyle><color>ffff0000</color><width>2</width></LineStyle>
                    <PolyStyle><color>7f0000ff</color><fill>1</fill><outline>0</outline></PolyStyle>
                    <BalloonStyle>
                      <bgColor>ffffffff</bgColor><textColor>ff000000</textColor>
                      <text>Hello</text><displayMode>default</displayMode>
                    </BalloonStyle>
                    <ListStyle>
                      <listItemType>check</listItemType><bgColor>ffffffff</bgColor>
                      <ItemIcon><state>open</state><href>open.png</href></ItemIcon>
                      <maxSnippetLines>2</maxSnippetLines>
                    </ListStyle>
                  </Style>
                  <StyleMap id="map">
                    <Pair><key>normal</key><styleUrl>#s</styleUrl></Pair>
                    <Pair><key>highlight</key><styleUrl>#s</styleUrl></Pair>
                  </StyleMap>
                </Document>
                XML)],
            'schema and extended data' => [self::kml(<<<XML
                <Document>
                  <Schema id="schema" name="S">
                    <SimpleField type="string" name="s"><displayName>S</displayName></SimpleField>
                    <gx:SimpleArrayField type="int" name="hr"><displayName>HR</displayName></gx:SimpleArrayField>
                  </Schema>
                  <Placemark>
                    <ExtendedData>
                      <Data name="a"><displayName>A</displayName><value>1</value></Data>
                      <SchemaData schemaUrl="#schema">
                        <SimpleData name="s">v</SimpleData>
                        <gx:SimpleArrayData name="hr"><gx:value>120</gx:value><gx:value>121</gx:value></gx:SimpleArrayData>
                      </SchemaData>
                      <x:extra xmlns:x="urn:extra">x</x:extra>
                    </ExtendedData>
                  </Placemark>
                </Document>
                XML)],
            'region' => [self::kml(<<<XML
                <Placemark>
                  <Region>
                    <LatLonAltBox>
                      <north>10</north><south>-10</south><east>20</east><west>-20</west>
                      <minAltitude>0</minAltitude><maxAltitude>100</maxAltitude>
                      <altitudeMode>clampToGround</altitudeMode>
                    </LatLonAltBox>
                    <Lod>
                      <minLodPixels>128</minLodPixels><maxLodPixels>2048</maxLodPixels>
                      <minFadeExtent>0</minFadeExtent><maxFadeExtent>64</maxFadeExtent>
                    </Lod>
                  </Region>
                  <Point><coordinates>1,2,3</coordinates></Point>
                </Placemark>
                XML)],
            'views and time primitives' => [self::kml(<<<XML
                <Document>
                  <Placemark>
                    <Camera>
                      <longitude>1</longitude><latitude>2</latitude><altitude>3</altitude>
                      <heading>4</heading><tilt>5</tilt><roll>6</roll>
                      <altitudeMode>absolute</altitudeMode>
                    </Camera>
                    <TimeSpan><begin>2026-01-02T03:04:05Z</begin><end>2026-01-02T04:05:06Z</end></TimeSpan>
                    <Point><coordinates>1,2,3</coordinates></Point>
                  </Placemark>
                  <Placemark>
                    <LookAt>
                      <longitude>1</longitude><latitude>2</latitude><altitude>3</altitude>
                      <heading>4</heading><tilt>5</tilt><range>100</range>
                      <altitudeMode>relativeToGround</altitudeMode>
                    </LookAt>
                    <TimeStamp><when>2026-01-02T03:04:05Z</when></TimeStamp>
                    <Point><coordinates>1,2,3</coordinates></Point>
                  </Placemark>
                </Document>
                XML)],
            'geometries' => [self::kml(<<<XML
                <Placemark>
                  <MultiGeometry>
                    <Point><extrude>0</extrude><altitudeMode>clampToGround</altitudeMode><coordinates>1,2,3</coordinates></Point>
                    <LineString>
                      <extrude>1</extrude><tessellate>1</tessellate>
                      <altitudeMode>relativeToGround</altitudeMode>
                      <coordinates>1,2,3 4,5,6</coordinates>
                    </LineString>
                    <Polygon>
                      <extrude>0</extrude><tessellate>1</tessellate><altitudeMode>clampToGround</altitudeMode>
                      <outerBoundaryIs><LinearRing><coordinates>0,0 1,0 1,1 0,0</coordinates></LinearRing></outerBoundaryIs>
                      <innerBoundaryIs><LinearRing><coordinates>0.2,0.2 0.4,0.2 0.4,0.4 0.2,0.2</coordinates></LinearRing></innerBoundaryIs>
                    </Polygon>
                  </MultiGeometry>
                </Placemark>
                XML)],
            'overlays' => [self::kml(<<<XML
                <Document>
                  <GroundOverlay id="go">
                    <name>Ground</name>
                    <color>7f0000ff</color><drawOrder>1</drawOrder>
                    <Icon><href>ground.png</href></Icon>
                    <altitude>10</altitude>
                    <altitudeMode>absolute</altitudeMode>
                    <LatLonBox><north>1</north><south>0</south><east>1</east><west>0</west><rotation>45</rotation></LatLonBox>
                  </GroundOverlay>
                  <ScreenOverlay id="so">
                    <name>Screen</name>
                    <color>ffffffff</color><drawOrder>2</drawOrder>
                    <Icon><href>screen.png</href></Icon>
                    <overlayXY x="0" y="0" xunits="fraction" yunits="fraction"/>
                    <screenXY x="10" y="10" xunits="pixels" yunits="pixels"/>
                    <rotationXY x="0.5" y="0.5" xunits="fraction" yunits="fraction"/>
                    <size x="0" y="0" xunits="fraction" yunits="fraction"/>
                    <rotation>90</rotation>
                  </ScreenOverlay>
                  <PhotoOverlay id="po">
                    <name>Photo</name>
                    <Icon><href>photo.jpg</href></Icon>
                    <rotation>10</rotation>
                    <ViewVolume><leftFov>-30</leftFov><rightFov>30</rightFov><bottomFov>-20</bottomFov><topFov>20</topFov><near>10</near></ViewVolume>
                    <ImagePyramid><tileSize>256</tileSize><maxWidth>1024</maxWidth><maxHeight>512</maxHeight><gridOrigin>upperLeft</gridOrigin></ImagePyramid>
                    <Point><coordinates>1,2,3</coordinates></Point>
                    <shape>rectangle</shape>
                  </PhotoOverlay>
                </Document>
                XML)],
            'network link' => [self::kml(<<<XML
                <NetworkLink id="nl">
                  <name>Link</name>
                  <refreshVisibility>1</refreshVisibility>
                  <flyToView>0</flyToView>
                  <Link>
                    <href>https://example.com/x.kml</href>
                    <refreshMode>onInterval</refreshMode>
                    <refreshInterval>60</refreshInterval>
                    <viewRefreshMode>onStop</viewRefreshMode>
                    <viewRefreshTime>4</viewRefreshTime>
                    <viewBoundScale>1</viewBoundScale>
                    <viewFormat>BBOX</viewFormat>
                    <httpQuery>a=1</httpQuery>
                  </Link>
                </NetworkLink>
                XML)],
            'tour playlist' => [self::kml(<<<XML
                <Document>
                  <gx:Tour id="tour">
                    <name>Tour</name>
                    <gx:Playlist>
                      <gx:FlyTo>
                        <gx:duration>5</gx:duration>
                        <gx:flyToMode>smooth</gx:flyToMode>
                        <Camera><longitude>1</longitude><latitude>2</latitude></Camera>
                      </gx:FlyTo>
                      <gx:AnimatedUpdate>
                        <gx:duration>2</gx:duration>
                        <Update>
                          <targetHref>https://example.com/x.kml</targetHref>
                          <Change><Placemark targetId="pm"><visibility>0</visibility></Placemark></Change>
                        </Update>
                        <gx:delayedStart>1</gx:delayedStart>
                      </gx:AnimatedUpdate>
                      <gx:TourControl><gx:playMode>pause</gx:playMode></gx:TourControl>
                      <gx:Wait><gx:duration>3</gx:duration></gx:Wait>
                      <gx:SoundCue><href>sound.mp3</href></gx:SoundCue>
                    </gx:Playlist>
                  </gx:Tour>
                </Document>
                XML)],
            'network link control and update' => [self::kml(<<<XML
                <NetworkLinkControl>
                  <minRefreshPeriod>10</minRefreshPeriod>
                  <maxSessionLength>60</maxSessionLength>
                  <cookie>cookie-value</cookie>
                  <message>hello</message>
                  <linkName>Link</linkName>
                  <linkDescription>desc</linkDescription>
                  <linkSnippet maxLines="2">snippet</linkSnippet>
                  <expires>2026-01-02T03:04:05Z</expires>
                  <Update>
                    <targetHref>https://example.com/x.kml</targetHref>
                    <Change><Placemark targetId="p1"><name>Changed</name></Placemark></Change>
                    <Create><Document id="new"><name>New</name></Document></Create>
                    <Delete><Placemark targetId="gone"/></Delete>
                  </Update>
                </NetworkLinkControl>
                <Document id="doc"><name>Doc</name></Document>
                XML)],
        ];
    }

    /**
     * Fixtures whose writer output is known to be invalid, each with the libxml
     * message it produces today and the id of its entry in temp/Improvements.md.
     *
     * @return array<string, array{string, string, string}> fixture, message, plan id
     */
    private static function invalidKmlOutput(): array
    {
        return [
            'colour style order' => [self::kml(<<<XML
                <Placemark>
                  <Style id="s">
                    <IconStyle><color>7f0000ff</color><colorMode>random</colorMode></IconStyle>
                  </Style>
                </Placemark>
                XML),
                "Element '{http://www.opengis.net/kml/2.2}color': This element is not expected",
                'P0-2.5',
            ],
            'container style and schema order' => [self::kml(<<<XML
                <Document id="doc">
                  <name>Doc</name>
                  <styleUrl>#shared</styleUrl>
                  <Style id="shared"><IconStyle><color>7f0000ff</color></IconStyle></Style>
                  <Region>
                    <LatLonAltBox><north>10</north><south>-10</south><east>20</east><west>-20</west></LatLonAltBox>
                    <Lod><minLodPixels>128</minLodPixels></Lod>
                  </Region>
                  <ExtendedData><Data name="a"><value>1</value></Data></ExtendedData>
                  <Schema id="schema" name="S"><SimpleField type="string" name="s"/></Schema>
                  <Folder id="folder"><name>Folder</name></Folder>
                  <NetworkLink><name>Link</name><Link><href>https://example.com/x.kml</href></Link></NetworkLink>
                </Document>
                XML),
                "Element '{http://www.opengis.net/kml/2.2}Style': This element is not expected",
                'P0-2.7',
            ],
            'model children order' => [self::kml(<<<XML
                <Placemark>
                  <Model>
                    <altitudeMode>absolute</altitudeMode>
                    <Location><longitude>1</longitude><latitude>2</latitude><altitude>3</altitude></Location>
                    <Orientation><heading>1</heading><tilt>2</tilt><roll>3</roll></Orientation>
                    <Scale><x>1</x><y>2</y><z>3</z></Scale>
                    <Link><href>model.dae</href></Link>
                    <ResourceMap>
                      <Alias><targetHref>day.png</targetHref><sourceHref>day-night/day.png</sourceHref></Alias>
                    </ResourceMap>
                  </Model>
                </Placemark>
                XML),
                "Element '{http://www.opengis.net/kml/2.2}Location': This element is not expected",
                'P0-2.6',
            ],
            'gx track leading fields' => [self::kml(<<<XML
                <Placemark>
                  <gx:Track>
                    <extrude>0</extrude>
                    <tessellate>1</tessellate>
                    <gx:altitudeMode>relativeToSeaFloor</gx:altitudeMode>
                    <when>2026-01-02T03:04:05Z</when>
                    <when>2026-01-02T03:04:06Z</when>
                    <gx:coord>1 2 3</gx:coord>
                    <gx:coord>1.5 2.5 3.5</gx:coord>
                    <gx:angles>10 20 30</gx:angles>
                    <gx:angles>11 21 31</gx:angles>
                  </gx:Track>
                </Placemark>
                XML),
                "Element '{http://www.opengis.net/kml/2.2}extrude': This element is not expected",
                'P0-2.8',
            ],
            'sound cue delayed start' => [self::kml(<<<XML
                <Document>
                  <gx:Tour>
                    <gx:Playlist>
                      <gx:SoundCue><href>sound.mp3</href><gx:delayedStart>2</gx:delayedStart></gx:SoundCue>
                    </gx:Playlist>
                  </gx:Tour>
                </Document>
                XML),
                "Element '{http://www.google.com/kml/ext/2.2}duration': This element is not expected",
                'P0-2.3',
            ],
            'tour feature fields after playlist' => [self::kml(<<<XML
                <Document>
                  <gx:Tour>
                    <name>Tour</name>
                    <visibility>1</visibility>
                    <gx:Playlist><gx:Wait><gx:duration>3</gx:duration></gx:Wait></gx:Playlist>
                  </gx:Tour>
                </Document>
                XML),
                "Element '{http://www.opengis.net/kml/2.2}visibility': This element is not expected",
                'P1-2.14',
            ],
            'viewer options inside a view' => [self::kml(<<<XML
                <Placemark>
                  <Camera>
                    <gx:ViewerOptions><gx:option name="historicalImagery" enabled="1"/></gx:ViewerOptions>
                    <longitude>1</longitude>
                    <latitude>2</latitude>
                    <altitudeMode>absolute</altitudeMode>
                  </Camera>
                  <Point><coordinates>1,2,3</coordinates></Point>
                </Placemark>
                XML),
                "Element '{http://www.google.com/kml/ext/2.2}ViewerOptions': This element is not expected",
                'P1-2.13',
            ],
        ];
    }

    private static function gpx(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<gpx version="1.1" creator="hellworx/geodata tests"'
            . ' xmlns="http://www.topografix.com/GPX/1/1"'
            . ' xmlns:v="urn:vendor">' . "\n" . $body . "\n</gpx>\n";
    }

    private static function kml(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<kml xmlns="' . self::KML . '" xmlns:gx="' . self::GX . '"'
            . ' xmlns:atom="' . self::ATOM . '" xmlns:xal="' . self::XAL . '">' . "\n"
            . $body . "\n</kml>\n";
    }
}
