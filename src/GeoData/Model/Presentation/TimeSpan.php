<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML TimeSpan (or gx:TimeSpan). Either bound may be absent, as KML allows.
 */
final class TimeSpan extends TimePrimitive
{
    public const NS_KML = 'http://www.opengis.net/kml/2.2';
    public const NS_GX = 'http://www.google.com/kml/ext/2.2';

    private ?KmlTime $begin;
    private ?KmlTime $end;

    public function __construct(?KmlTime $begin = null, ?KmlTime $end = null, string $namespace = self::NS_KML)
    {
        parent::__construct($namespace);
        if (!in_array($namespace, [self::NS_KML, self::NS_GX], true)) {
            throw new InvalidArgumentException('A KML TimeSpan namespace must be the KML or gx namespace.');
        }

        $this->begin = $begin;
        $this->end = $end;
    }

    public function getBegin(): ?KmlTime
    {
        return $this->begin;
    }

    public function getEnd(): ?KmlTime
    {
        return $this->end;
    }

    public function getElementName(): string
    {
        return self::ELEMENT_TIMESPAN;
    }
}
