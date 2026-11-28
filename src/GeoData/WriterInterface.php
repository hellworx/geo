<?php

namespace GeoData;

use GeoData\Model\Document;

interface WriterInterface
{
    public function writeFile(Document $document, string $path): void;

    public function writeString(Document $document): string;
}
