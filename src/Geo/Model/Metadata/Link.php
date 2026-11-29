<?php

namespace Geo\Model\Metadata;

final class Link
{
    private string $href;
    private ?string $text;
    private ?string $type;

    public function __construct(string $href, ?string $text = null, ?string $type = null)
    {
        $this->href = $href;
        $this->text = $text;
        $this->type = $type;
    }

    public function getHref(): string
    {
        return $this->href;
    }

    public function getText(): ?string
    {
        return $this->text;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        $data = ['href' => $this->href];
        if ($this->text !== null) {
            $data['text'] = $this->text;
        }
        if ($this->type !== null) {
            $data['type'] = $this->type;
        }

        return $data;
    }
}
