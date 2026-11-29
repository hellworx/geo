<?php

namespace Geo;

use Geo\Model\Document;

interface ReaderInterface
{
    public function readFile(string $path): Document;

    public function readString(string $contents): Document;
}
