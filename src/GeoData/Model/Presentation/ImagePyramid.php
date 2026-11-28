<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML ImagePyramid: tiled image description of a PhotoOverlay.
 */
final class ImagePyramid
{
    public const GRID_UPPER_LEFT = 'upperLeft';
    public const GRID_LOWER_LEFT = 'lowerLeft';

    private ?int $tileSize;
    private ?int $maxWidth;
    private ?int $maxHeight;
    private string $gridOrigin;

    public function __construct(
        ?int $tileSize = null,
        ?int $maxWidth = null,
        ?int $maxHeight = null,
        string $gridOrigin = self::GRID_LOWER_LEFT
    ) {
        foreach (['tileSize' => $tileSize, 'maxWidth' => $maxWidth, 'maxHeight' => $maxHeight] as $name => $value) {
            if ($value !== null && $value < 0) {
                throw new InvalidArgumentException(sprintf('KML ImagePyramid %s must not be negative.', $name));
            }
        }
        if (!in_array($gridOrigin, [self::GRID_UPPER_LEFT, self::GRID_LOWER_LEFT], true)) {
            throw new InvalidArgumentException('Invalid KML ImagePyramid gridOrigin.');
        }

        $this->tileSize = $tileSize;
        $this->maxWidth = $maxWidth;
        $this->maxHeight = $maxHeight;
        $this->gridOrigin = $gridOrigin;
    }

    public function getTileSize(): ?int
    {
        return $this->tileSize;
    }

    public function getMaxWidth(): ?int
    {
        return $this->maxWidth;
    }

    public function getMaxHeight(): ?int
    {
        return $this->maxHeight;
    }

    public function getGridOrigin(): string
    {
        return $this->gridOrigin;
    }
}
