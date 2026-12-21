<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Pagination;

/**
 * @author Cedrick Oka Baidai <okacedrick@gmail.com>
 */
class Page
{
    private $page;
    private $itemPerPage;
    private $filters;
    private $orderBy;
    private $itemOffset;
    private $fullyItems;
    private $items;
    private $pageNumber;
    private $metadata;

    public function __construct(int $page, int $itemPerPage, array $filters, array $orderBy, int $itemOffset, int $fullyItems, array $items, array $metadata = [], ?int $maxPageNumber = null)
    {
        $this->page = $page;
        $this->itemPerPage = $itemPerPage;
        $this->filters = $filters;
        $this->orderBy = $orderBy;
        $this->itemOffset = $itemOffset;
        $this->fullyItems = $fullyItems;
        $this->items = $items;
        $this->metadata = $metadata;

        $this->pageNumber = max(1, (int) ceil($this->fullyItems / $this->itemPerPage));

        if (null !== $maxPageNumber) {
            $this->pageNumber = min($this->pageNumber, $maxPageNumber);
        }
    }

    public function getPage(): int
    {
        return $this->page;
    }

    public function getItemPerPage(): int
    {
        return $this->itemPerPage;
    }

    public function getFilters(): array
    {
        return $this->filters;
    }

    public function getOrderBy(): array
    {
        return $this->orderBy;
    }

    public function getItemOffset(): int
    {
        return $this->itemOffset;
    }

    public function getFullyItems(): int
    {
        return $this->fullyItems;
    }

    public function getPageNumber(): int
    {
        return $this->pageNumber;
    }

    public function getItems(): array
    {
        return $this->items;
    }

    public function getMetadata(): array
    {
        return $this->metadata;
    }

    public function setMetadata(array $metadata): self
    {
        $this->metadata = $metadata;

        return $this;
    }

    public function toArray(array $exludedFields = []): array
    {
        $data = [
            'page' => $this->page,
            'itemPerPage' => $this->itemPerPage,
            'filters' => $this->filters,
            'orderBy' => $this->orderBy,
            'itemOffset' => $this->itemOffset,
            'fullyItems' => $this->fullyItems,
            'pageNumber' => $this->pageNumber,
            'items' => $this->items,
            'metadata' => $this->metadata,
        ];

        if (!empty($exludedFields)) {
            foreach ($exludedFields as $exludedField) {
                if (true === isset($data[$exludedField])) {
                    unset($data[$exludedField]);
                }
            }
        }

        return $data;
    }

    public static function fromQuery(Query $query, int $fullyItems = 0, array $items = [], array $metadata = []): self
    {
        return new Page(
            $query->getPage(),
            $query->getItemPerPage(),
            $query->getPublicCriteria(),
            $query->getQueryPart('orderBy'),
            $query->getItemOffset(),
            $fullyItems,
            $items,
            $metadata,
            $query->getMaxPageNumber()
        );
    }
}
