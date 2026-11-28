<?php

namespace GeoData;

use GeoData\Model\Document;

interface ReaderInterface
{
    public function readFile(string $path): Document;

    public function readString(string $contents): Document;
}
