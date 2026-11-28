<?php

namespace GeoData\Model\Extension;

/**
 * Adds a lazily created bag for child markup an object does not model.
 *
 * @internal
 */
trait UnknownChildren
{
    private ?ExtensionBag $unknownChildren = null;

    public function getUnknown(): ExtensionBag
    {
        if ($this->unknownChildren === null) {
            $this->unknownChildren = new ExtensionBag();
        }

        return $this->unknownChildren;
    }
}
