<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Extension\ExtensionBag;

/**
 * A KML or gx Link/Icon resource reference, including the refresh fields that
 * KML attaches to Link and Icon elements.
 */
final class ResourceLink
{
    public const REFRESH_ONCHANGE = 'onChange';
    public const REFRESH_ONINTERVAL = 'onInterval';
    public const REFRESH_ONEXPIRE = 'onExpire';
    /** @deprecated Not part of KML; kept for compatibility. */
    public const REFRESH_ALWAYS = 'always';
    /** @deprecated Not part of KML; kept for compatibility. */
    public const REFRESH_ONREQUEST = 'onRequest';
    public const VIEW_REFRESH_NEVER = 'never';
    public const VIEW_REFRESH_ONREQUEST = 'onRequest';
    public const VIEW_REFRESH_ON_STOP = 'onStop';
    public const VIEW_REFRESH_ON_REGION = 'onRegion';
    /** @deprecated Not part of KML; kept for compatibility. */
    public const VIEW_REFRESH_ON_VISIBILITY = 'onVisibility';

    private string $href;
    private ?string $refreshMode;
    private float $refreshInterval;
    private ?string $viewRefreshMode;
    private float $viewRefreshTime;
    private ?float $viewBoundScale;
    private ?string $viewFormat;
    private ?string $httpQuery;
    private ?int $gxX;
    private ?int $gxY;
    private ?int $gxW;
    private ?int $gxH;
    private ?string $id;
    private ?string $targetId;
    private ExtensionBag $unknown;

    public function __construct(
        string $href,
        ?string $refreshMode = null,
        float $refreshInterval = 4.0,
        ?string $viewRefreshMode = null,
        float $viewRefreshTime = 4.0,
        ?float $viewBoundScale = null,
        ?string $viewFormat = null,
        ?string $httpQuery = null,
        ?int $gxX = null,
        ?int $gxY = null,
        ?int $gxW = null,
        ?int $gxH = null,
        ?string $id = null,
        ?string $targetId = null
    ) {
        if ($refreshMode !== null && !in_array(
            $refreshMode,
            [self::REFRESH_ONCHANGE, self::REFRESH_ONINTERVAL, self::REFRESH_ONEXPIRE, self::REFRESH_ALWAYS, self::REFRESH_ONREQUEST],
            true
        )) {
            throw new InvalidArgumentException('Invalid KML refreshMode.');
        }
        if ($viewRefreshMode !== null && !in_array(
            $viewRefreshMode,
            [
                self::VIEW_REFRESH_NEVER,
                self::VIEW_REFRESH_ONREQUEST,
                self::VIEW_REFRESH_ON_STOP,
                self::VIEW_REFRESH_ON_REGION,
                self::VIEW_REFRESH_ON_VISIBILITY,
            ],
            true
        )) {
            throw new InvalidArgumentException('Invalid KML viewRefreshMode.');
        }
        if ($refreshInterval < 0.0) {
            throw new InvalidArgumentException('KML refreshInterval must not be negative.');
        }
        if ($viewRefreshTime < 0.0) {
            throw new InvalidArgumentException('KML viewRefreshTime must not be negative.');
        }
        // gx:w and gx:h may be -1, meaning unspecified.
        foreach (['gxX' => $gxX, 'gxY' => $gxY, 'gxW' => $gxW, 'gxH' => $gxH] as $name => $value) {
            $minimum = ($name === 'gxW' || $name === 'gxH') ? -1 : 0;
            if ($value !== null && $value < $minimum) {
                throw new InvalidArgumentException(sprintf('KML Link %s must not be below %d.', $name, $minimum));
            }
        }

        $this->href = $href;
        $this->refreshMode = $refreshMode;
        $this->refreshInterval = $refreshInterval;
        $this->viewRefreshMode = $viewRefreshMode;
        $this->viewRefreshTime = $viewRefreshTime;
        $this->viewBoundScale = $viewBoundScale;
        $this->viewFormat = $viewFormat;
        $this->httpQuery = $httpQuery;
        $this->gxX = $gxX;
        $this->gxY = $gxY;
        $this->gxW = $gxW;
        $this->gxH = $gxH;
        $this->id = $id;
        $this->targetId = $targetId;
        $this->unknown = new ExtensionBag();
    }

    public function getHref(): string
    {
        return $this->href;
    }

    public function getRefreshMode(): ?string
    {
        return $this->refreshMode;
    }

    public function getRefreshInterval(): float
    {
        return $this->refreshInterval;
    }

    public function getViewRefreshMode(): ?string
    {
        return $this->viewRefreshMode;
    }

    public function getViewRefreshTime(): float
    {
        return $this->viewRefreshTime;
    }

    public function getViewBoundScale(): ?float
    {
        return $this->viewBoundScale;
    }

    public function getViewFormat(): ?string
    {
        return $this->viewFormat;
    }

    public function getHttpQuery(): ?string
    {
        return $this->httpQuery;
    }

    public function getGxX(): ?int
    {
        return $this->gxX;
    }

    public function getGxY(): ?int
    {
        return $this->gxY;
    }

    public function getGxW(): ?int
    {
        return $this->gxW;
    }

    public function getGxH(): ?int
    {
        return $this->gxH;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getTargetId(): ?string
    {
        return $this->targetId;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
