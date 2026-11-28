<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML ListStyle: item type, background color, item icons and snippet lines.
 */
final class ListStyle extends StyleOperand
{
    use \GeoData\Model\Extension\UnknownChildren;

    public const ITEM_CHECK = 'check';
    public const ITEM_RADIO_FOLDER = 'radioFolder';
    public const ITEM_CHECK_OFF_ONLY = 'checkOffOnly';
    public const ITEM_CHECK_HIDE_CHILDREN = 'checkHideChildren';

    private ?string $listItemType;
    private ?Color $bgColor;
    /** @var list<ItemIcon> */
    private array $itemIcons;
    private ?int $maxSnippetLines;

    /**
     * @param array<int, ItemIcon> $itemIcons
     */
    public function __construct(
        ?string $listItemType = null,
        ?Color $bgColor = null,
        array $itemIcons = [],
        ?int $maxSnippetLines = null
    ) {
        if ($listItemType !== null && !in_array(
            $listItemType,
            [self::ITEM_CHECK, self::ITEM_RADIO_FOLDER, self::ITEM_CHECK_OFF_ONLY, self::ITEM_CHECK_HIDE_CHILDREN],
            true
        )) {
            throw new InvalidArgumentException('Invalid KML ListStyle listItemType.');
        }
        if ($maxSnippetLines !== null && ($maxSnippetLines < 0 || $maxSnippetLines > 2)) {
            throw new InvalidArgumentException('KML ListStyle maxSnippetLines must be 0, 1 or 2.');
        }

        $this->listItemType = $listItemType;
        $this->bgColor = $bgColor;
        $this->itemIcons = array_values($itemIcons);
        $this->maxSnippetLines = $maxSnippetLines;
    }

    public function getListItemType(): ?string
    {
        return $this->listItemType;
    }

    public function getBgColor(): ?Color
    {
        return $this->bgColor;
    }

    /**
     * @return list<ItemIcon>
     */
    public function getItemIcons(): array
    {
        return $this->itemIcons;
    }

    public function getMaxSnippetLines(): ?int
    {
        return $this->maxSnippetLines;
    }
}
