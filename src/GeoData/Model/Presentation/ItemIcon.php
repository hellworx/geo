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
    /** @var list<string> */
    private array $states;

    /**
     * @param string|array<int, string>|null $state one state or a KML state list
     */
    public function __construct(Icon $icon, string|array|null $state = null)
    {
        $states = is_array($state) ? array_values($state) : ($state === null || trim($state) === '' ? [] : [$state]);
        foreach ($states as $entry) {
            if (!in_array(
                $entry,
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
                throw new InvalidArgumentException(sprintf('Invalid KML ItemIcon state "%s".', $entry));
            }
        }

        $this->icon = $icon;
        $this->states = $states;
        $this->state = $states[0] ?? null;
    }

    public function getState(): ?string
    {
        return $this->state;
    }

    /**
     * @return list<string>
     */
    public function getStates(): array
    {
        return $this->states;
    }

    public function getIcon(): Icon
    {
        return $this->icon;
    }
}
