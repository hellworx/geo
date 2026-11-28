<?php

namespace GeoData\Model\Kml;

use GeoData\Model\Extension\ExtensionBag;

/**
 * KML Update: instructions for changing a remote KML document.
 */
final class Update
{
    private ?string $targetHref;
    /** @var list<UpdateGroup> */
    private array $groups;
    private ExtensionBag $unknown;

    /**
     * @param array<int, UpdateGroup> $groups
     */
    public function __construct(?string $targetHref = null, array $groups = [], ?ExtensionBag $unknown = null)
    {
        $this->targetHref = $targetHref;
        $this->groups = array_values($groups);
        $this->unknown = $unknown ?? new ExtensionBag();
    }

    public function getTargetHref(): ?string
    {
        return $this->targetHref;
    }

    /**
     * @return list<UpdateGroup>
     */
    public function getGroups(): array
    {
        return $this->groups;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
