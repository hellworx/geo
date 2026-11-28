<?php

namespace GeoData\Model\Kml;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Extension\ExtensionBag;

/**
 * One Change, Create or Delete block of a KML Update.
 */
final class UpdateGroup
{
    public const KIND_CHANGE = 'Change';
    public const KIND_CREATE = 'Create';
    public const KIND_DELETE = 'Delete';

    private string $kind;
    /** @var list<AbstractObject> */
    private array $objects;
    private ExtensionBag $unknown;

    /**
     * @param array<int, AbstractObject> $objects
     */
    public function __construct(string $kind, array $objects = [], ?ExtensionBag $unknown = null)
    {
        if (!in_array($kind, [self::KIND_CHANGE, self::KIND_CREATE, self::KIND_DELETE], true)) {
            throw new InvalidArgumentException('Invalid KML Update group.');
        }

        $this->kind = $kind;
        $this->objects = array_values($objects);
        $this->unknown = $unknown ?? new ExtensionBag();
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    /**
     * @return list<AbstractObject>
     */
    public function getObjects(): array
    {
        return $this->objects;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
