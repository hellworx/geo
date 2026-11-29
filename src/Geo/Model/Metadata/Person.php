<?php

namespace Geo\Model\Metadata;

final class Person
{
    private ?string $name;
    private ?string $emailId;
    private ?string $emailDomain;
    /** @var list<Link> */
    private array $links = [];

    public function __construct(?string $name = null, ?string $emailId = null, ?string $emailDomain = null)
    {
        $this->name = $name;
        $this->emailId = $emailId;
        $this->emailDomain = $emailDomain;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getEmailId(): ?string
    {
        return $this->emailId;
    }

    public function getEmailDomain(): ?string
    {
        return $this->emailDomain;
    }

    public function getEmail(): ?string
    {
        if ($this->emailId === null || $this->emailDomain === null) {
            return null;
        }
        return $this->emailId . '@' . $this->emailDomain;
    }

    /**
     * @return list<Link>
     */
    public function getLinks(): array
    {
        return $this->links;
    }

    public function addLink(Link $link): void
    {
        $this->links[] = $link;
    }
}
