<?php

namespace Geo;

use Geo\Model\Document;

interface WriterInterface
{
    public function writeFile(Document $document, string $path): void;

    public function writeString(Document $document): string;
}
