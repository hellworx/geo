<?php

namespace GeoData\Model\Presentation;

/**
 * A complete KML Style: an optional inherited styleUrl plus style operands kept
 * in source order, because KML allows several operands in one Style.
 */
final class Style extends StyleSelector
{
    private ?string $styleUrl;
    /** @var list<StyleOperand> */
    private array $operands;
    /** @var \GeoData\Model\Extension\ExtensionBag */
    private \GeoData\Model\Extension\ExtensionBag $unknown;

    /**
     * @param array<int, StyleOperand> $operands
     */
    public function __construct(
        ?string $id = null,
        ?string $targetId = null,
        ?string $styleUrl = null,
        array $operands = []
    ) {
        parent::__construct($id, $targetId);
        $this->styleUrl = $styleUrl;
        $this->operands = array_values($operands);
        $this->unknown = new \GeoData\Model\Extension\ExtensionBag();
    }

    public function getStyleUrl(): ?string
    {
        return $this->styleUrl;
    }

    public function setStyleUrl(?string $styleUrl): void
    {
        $this->styleUrl = $styleUrl;
    }

    /**
     * @return list<StyleOperand>
     */
    public function getOperands(): array
    {
        return $this->operands;
    }

    public function addOperand(StyleOperand $operand): void
    {
        $this->operands[] = $operand;
    }

    /**
     * Unknown or foreign child markup preserved from this Style element.
     */
    public function getUnknown(): \GeoData\Model\Extension\ExtensionBag
    {
        return $this->unknown;
    }
}
