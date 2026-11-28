<?php

namespace GeoData\Model\Kml;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Data\ExtendedData;
use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Extension\XmlElement;
use GeoData\Model\Presentation\AbstractView;
use GeoData\Model\Presentation\Region;
use GeoData\Model\Presentation\StyleSelector;
use GeoData\Model\Presentation\TimePrimitive;

/**
 * Base for the KML Feature group: the identity and common descriptive fields
 * shared by Placemark, containers, overlays and NetworkLink.
 *
 * Description and the Atom/xAL subtrees are kept as mixed XML so HTML and
 * foreign markup survive a round-trip. Anything this library does not model is
 * captured in the unknown bag rather than dropped.
 */
abstract class AbstractFeature extends AbstractObject
{
    private ?string $name = null;
    private ?bool $visibility = null;
    private ?bool $open = null;
    private ?string $address = null;
    private ?string $phoneNumber = null;
    private ?string $snippet = null;
    private ?int $snippetMaxLines = null;
    private ?XmlElement $description = null;
    private ?string $styleUrl = null;
    private ?StyleSelector $style = null;
    /** @var list<StyleSelector> */
    private array $styles = [];
    private ?TimePrimitive $timePrimitive = null;
    private ?AbstractView $view = null;
    private ?Region $region = null;
    private ?ExtendedData $extendedData = null;
    private ?XmlElement $atomAuthor = null;
    private ?XmlElement $atomLink = null;
    private ?XmlElement $addressDetails = null;
    private ExtensionBag $unknown;

    public function __construct(?string $id = null, ?string $targetId = null)
    {
        parent::__construct($id, $targetId);
        $this->unknown = new ExtensionBag();
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): void
    {
        $this->name = $name;
    }

    public function getVisibility(): ?bool
    {
        return $this->visibility;
    }

    public function setVisibility(?bool $visibility): void
    {
        $this->visibility = $visibility;
    }

    public function getOpen(): ?bool
    {
        return $this->open;
    }

    public function setOpen(?bool $open): void
    {
        $this->open = $open;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): void
    {
        $this->address = $address;
    }

    public function getPhoneNumber(): ?string
    {
        return $this->phoneNumber;
    }

    public function setPhoneNumber(?string $phoneNumber): void
    {
        $this->phoneNumber = $phoneNumber;
    }

    public function getSnippet(): ?string
    {
        return $this->snippet;
    }

    public function setSnippet(?string $snippet, ?int $maxLines = null): void
    {
        if ($maxLines !== null && $maxLines < 0) {
            throw new InvalidArgumentException('KML Snippet maxLines must not be negative.');
        }
        $this->snippet = $snippet;
        $this->snippetMaxLines = $maxLines;
    }

    public function getSnippetMaxLines(): ?int
    {
        return $this->snippetMaxLines;
    }

    /**
     * The description element with its mixed text and child markup.
     */
    public function getDescription(): ?XmlElement
    {
        return $this->description;
    }

    public function setDescription(?XmlElement $description): void
    {
        $this->description = $description;
    }

    public function getStyleUrl(): ?string
    {
        return $this->styleUrl;
    }

    public function setStyleUrl(?string $styleUrl): void
    {
        $this->styleUrl = $styleUrl;
    }

    public function getStyle(): ?StyleSelector
    {
        return $this->style;
    }

    public function setStyle(?StyleSelector $style): void
    {
        $this->style = $style;
    }

    public function addStyle(StyleSelector $style): void
    {
        $this->styles[] = $style;
        if ($this->style === null) {
            $this->style = $style;
        }
    }

    /**
     * All inline style selectors in document order.
     *
     * @return list<StyleSelector>
     */
    public function getStyles(): array
    {
        return $this->styles;
    }

    public function getTimePrimitive(): ?TimePrimitive
    {
        return $this->timePrimitive;
    }

    public function setTimePrimitive(?TimePrimitive $timePrimitive): void
    {
        $this->timePrimitive = $timePrimitive;
    }

    public function getView(): ?AbstractView
    {
        return $this->view;
    }

    public function setView(?AbstractView $view): void
    {
        $this->view = $view;
    }

    public function getRegion(): ?Region
    {
        return $this->region;
    }

    public function setRegion(?Region $region): void
    {
        $this->region = $region;
    }

    public function getExtendedData(): ?ExtendedData
    {
        return $this->extendedData;
    }

    public function setExtendedData(?ExtendedData $extendedData): void
    {
        $this->extendedData = $extendedData;
    }

    /**
     * The raw Atom author element, preserved without interpretation.
     */
    public function getAtomAuthor(): ?XmlElement
    {
        return $this->atomAuthor;
    }

    public function setAtomAuthor(?XmlElement $atomAuthor): void
    {
        $this->atomAuthor = $atomAuthor;
    }

    /**
     * The raw Atom link element, preserved without interpretation.
     */
    public function getAtomLink(): ?XmlElement
    {
        return $this->atomLink;
    }

    public function setAtomLink(?XmlElement $atomLink): void
    {
        $this->atomLink = $atomLink;
    }

    /**
     * The raw xAL AddressDetails element, preserved without interpretation.
     */
    public function getAddressDetails(): ?XmlElement
    {
        return $this->addressDetails;
    }

    public function setAddressDetails(?XmlElement $addressDetails): void
    {
        $this->addressDetails = $addressDetails;
    }

    /**
     * Child markup that has no typed representation.
     */
    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
