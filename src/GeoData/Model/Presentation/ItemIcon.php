<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * A KML ListStyle ItemIcon: an icon shown for a specific list state.
 */
final class ItemIcon
{
    public const STATE_OPEN = 'open';
    public const STATE_CLOSED = 'closed';
    public const STATE_ERROR = 'error';
    public const STATE_FETCHING = 'fetching';
    public const STATE_FETCHING0 = 'fetching0';
    public const STATE_FETCHING1 = 'fetching1';
    public const STATE_FETCHING2 = 'fetching2';

    private ?string $state;
    private Icon $icon;

    public function __construct(Icon $icon, ?string $state = null)
    {
        if ($state !== null && !in_array(
            $state,
            [
                self::STATE_OPEN,
                self::STATE_CLOSED,
                self::STATE_ERROR,
                self::STATE_FETCHING,
                self::STATE_FETCHING0,
                self::STATE_FETCHING1,
                self::STATE_FETCHING2,
            ],
            true
        )) {
            throw new InvalidArgumentException(sprintf('Invalid KML ItemIcon state "%s".', $state));
        }

        $this->icon = $icon;
        $this->state = $state;
    }

    public function getState(): ?string
    {
        return $this->state;
    }

    public function getIcon(): Icon
    {
        return $this->icon;
    }
}
