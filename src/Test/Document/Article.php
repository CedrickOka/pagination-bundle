<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Test\Document;

use Doctrine\ODM\MongoDB\Mapping\Annotations as MongoDB;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 */
#[MongoDB\Document(collection: 'article')]
class Article
{
    #[MongoDB\Id]
    protected ?string $id = null;

    #[MongoDB\Field(name: 'owner_id', type: 'string')]
    protected string $ownerId;

    #[MongoDB\Field(type: 'int')]
    protected int $rank;

    #[MongoDB\Field(name: 'created_at', type: 'date_immutable')]
    protected \DateTimeImmutable $createdAt;

    #[MongoDB\Field(name: 'archived_at', type: 'date_immutable')]
    protected ?\DateTimeImmutable $archivedAt = null;

    public function __construct(string $ownerId, int $rank, \DateTimeImmutable $createdAt)
    {
        $this->ownerId = $ownerId;
        $this->rank = $rank;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getOwnerId(): string
    {
        return $this->ownerId;
    }

    public function getRank(): int
    {
        return $this->rank;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getArchivedAt(): ?\DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function setArchivedAt(?\DateTimeImmutable $archivedAt): static
    {
        $this->archivedAt = $archivedAt;

        return $this;
    }
}
