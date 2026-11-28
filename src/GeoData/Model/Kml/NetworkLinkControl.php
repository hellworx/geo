<?php

namespace GeoData\Model\Kml;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Extension\XmlElement;
use GeoData\Model\Presentation\KmlTime;

/**
 * KML NetworkLinkControl: controls the behavior of a loaded NetworkLink.
 */
final class NetworkLinkControl
{
    private ?float $minRefreshPeriod;
    private ?float $maxSessionLength;
    private ?string $cookie;
    private ?string $message;
    private ?string $linkName;
    private ?string $linkDescription;
    private ?XmlElement $linkSnippet;
    private ?int $linkSnippetMaxLines;
    private ?KmlTime $expires;
    private ?Update $update;
    private ExtensionBag $unknown;

    public function __construct(
        ?float $minRefreshPeriod = null,
        ?float $maxSessionLength = null,
        ?string $cookie = null,
        ?string $message = null,
        ?string $linkName = null,
        ?string $linkDescription = null,
        ?XmlElement $linkSnippet = null,
        ?int $linkSnippetMaxLines = null,
        ?KmlTime $expires = null,
        ?Update $update = null,
        ?ExtensionBag $unknown = null
    ) {
        foreach (['minRefreshPeriod' => $minRefreshPeriod, 'maxSessionLength' => $maxSessionLength] as $name => $value) {
            if ($value !== null && !is_finite($value)) {
                throw new InvalidArgumentException(sprintf('KML NetworkLinkControl %s must be finite.', $name));
            }
        }
        if ($linkSnippetMaxLines !== null && $linkSnippetMaxLines < 0) {
            throw new InvalidArgumentException('KML NetworkLinkControl linkSnippet maxLines must not be negative.');
        }

        $this->minRefreshPeriod = $minRefreshPeriod;
        $this->maxSessionLength = $maxSessionLength;
        $this->cookie = $cookie;
        $this->message = $message;
        $this->linkName = $linkName;
        $this->linkDescription = $linkDescription;
        $this->linkSnippet = $linkSnippet;
        $this->linkSnippetMaxLines = $linkSnippetMaxLines;
        $this->expires = $expires;
        $this->update = $update;
        $this->unknown = $unknown ?? new ExtensionBag();
    }

    public function getMinRefreshPeriod(): ?float
    {
        return $this->minRefreshPeriod;
    }

    public function getMaxSessionLength(): ?float
    {
        return $this->maxSessionLength;
    }

    public function getCookie(): ?string
    {
        return $this->cookie;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function getLinkName(): ?string
    {
        return $this->linkName;
    }

    public function getLinkDescription(): ?string
    {
        return $this->linkDescription;
    }

    public function getLinkSnippet(): ?XmlElement
    {
        return $this->linkSnippet;
    }

    public function getLinkSnippetMaxLines(): ?int
    {
        return $this->linkSnippetMaxLines;
    }

    public function getExpires(): ?KmlTime
    {
        return $this->expires;
    }

    public function getUpdate(): ?Update
    {
        return $this->update;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
