<?php

namespace Tests\GeoData;

use PHPUnit\Framework\TestCase;
use GeoData\GeoData;

class GeoDataTest extends TestCase
{
    public function testCanBeInstantiated()
    {
        $this->assertInstanceOf(GeoData::class, new GeoData());
    }
}
