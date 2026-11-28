<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Extension\XmlElement;

/**
 * KML BalloonStyle. The text may contain entity placeholders and HTML, so it is
 * kept as a mixed-content XML subtree.
 */
final class BalloonStyle extends StyleOperand
{
    use \GeoData\Model\Extension\UnknownChildren;

    public const DISPLAY_DEFAULT = 'default';
    public const DISPLAY_HIDE = 'hide';

    private ?Color $bgColor;
    private ?Color $textColor;
    private ?XmlElement $text;
    private ?string $displayMode;

    public function __construct(
        ?Color $bgColor = null,
        ?Color $textColor = null,
        ?XmlElement $text = null,
        ?string $displayMode = null
    ) {
        if ($displayMode !== null && !in_array($displayMode, [self::DISPLAY_DEFAULT, self::DISPLAY_HIDE], true)) {
            throw new InvalidArgumentException('Invalid KML BalloonStyle displayMode.');
        }

        $this->bgColor = $bgColor;
        $this->textColor = $textColor;
        $this->text = $text;
        $this->displayMode = $displayMode;
    }

    public function getBgColor(): ?Color
    {
        return $this->bgColor;
    }

    public function getTextColor(): ?Color
    {
        return $this->textColor;
    }

    public function getText(): ?XmlElement
    {
        return $this->text;
    }

    public function getDisplayMode(): ?string
    {
        return $this->displayMode;
    }
}
