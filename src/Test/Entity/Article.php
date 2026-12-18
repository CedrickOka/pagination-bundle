<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Test\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'article')]
class Article
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    protected ?int $id = null;

    #[ORM\Column(name: 'owner_id', type: 'string', length: 64)]
    protected string $ownerId;

    #[ORM\Column(name: 'article_rank', type: 'integer')]
    protected int $rank;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    protected \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'archived_at', type: 'datetime_immutable', nullable: true)]
    protected ?\DateTimeImmutable $archivedAt = null;

    public function __construct(string $ownerId, int $rank, \DateTimeImmutable $createdAt)
    {
        $this->ownerId = $ownerId;
        $this->rank = $rank;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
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
