<?php

namespace Geo\Model\Metadata;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\TimeString;

final class Copyright
{
    private string $author;
    private ?string $year;
    private ?string $license;

    public function __construct(string $author, ?string $year = null, ?string $license = null)
    {
        if ($year !== null) {
            $valid = preg_match('/^\d{4}(Z|[+-]\d{2}:\d{2})?$/', $year, $matches) === 1
                && (!isset($matches[1]) || TimeString::isValidTimezone($matches[1]));
            if (!$valid) {
                throw new InvalidArgumentException('Copyright year must be an xsd:gYear value.');
            }
        }
        $this->author = $author;
        $this->year = $year;
        $this->license = $license;
    }

    public function getAuthor(): string
    {
        return $this->author;
    }

    public function getYear(): ?string
    {
        return $this->year;
    }

    public function getLicense(): ?string
    {
        return $this->license;
    }
}
