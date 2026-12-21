<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Pagination;

use Doctrine\ODM\MongoDB\Query\Builder;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ObjectManager;
use Oka\PaginationBundle\Pagination\FilterExpression\FilterExpressionHandler;

/**
 * @author Cedrick Oka Baidai <okacedrick@gmail.com>
 */
class Query extends AbstractQuery
{
    private int $maxPageNumber;
    private int $page;

    public function __construct(ObjectManager $objectManager, FilterExpressionHandler $filterHandler, string $className, int $itemPerPage, int $maxPageNumber, FilterBag $filters, int $page, array $criteria = [], array $orderBy = [])
    {
        $this->maxPageNumber = $maxPageNumber;
        $this->page = $page;

        parent::__construct($objectManager, $filterHandler, $className, $itemPerPage, $filters, $criteria, $orderBy);
    }

    public function getMaxPageNumber(): int
    {
        return $this->maxPageNumber;
    }

    public function getPage(): int
    {
        return $this->page;
    }

    public function getItemOffset(): int
    {
        return $this->page < 2 ? 0 : $this->itemPerPage * ($this->maxPageNumber < $this->page ? $this->maxPageNumber - 1 : $this->page - 1);
    }

    public function execute(): Page
    {
        $items = [];
        $fullyItems = 0;
        $itemOffset = $this->getItemOffset();
        $classMetadata = $this->objectManager->getClassMetadata($this->className);

        $this->applyCriteria($classMetadata);

        if ($this->dbalQueryBuilder instanceof QueryBuilder) {
            $identifier = sprintf('%s.%s', $this->dqlAlias, $classMetadata->getIdentifierFieldNames()[0]);
            $builder = clone $this->dbalQueryBuilder;
            $fullyItems = (int) $builder->select(
                true === $this->queryParts['distinct'] ?
                                            $builder->expr()->countDistinct($identifier) :
                                            $builder->expr()->count($identifier)
            )
                                        ->getQuery()
                                        ->getSingleScalarResult();

            if ($fullyItems > 0) {
                foreach ($this->queryParts['orderBy'] as $sort => $order) {
                    $this->dbalQueryBuilder->addOrderBy(sprintf('%s.%s', $this->dqlAlias, $this->getSortPropertyName($sort)), $this->createOrderByDirection($order));
                }

                if (true === $this->queryParts['distinct']) {
                    $this->dbalQueryBuilder->distinct();
                }

                $items = $this->dbalQueryBuilder->addSelect($this->dqlAlias)
                                                ->setFirstResult($itemOffset)
                                                ->setMaxResults($this->itemPerPage)
                                                ->getQuery()
                                                ->getResult();
            }
        } elseif ($this->dbalQueryBuilder instanceof Builder) {
            $builder = clone $this->dbalQueryBuilder;
            $fullyItems = (int) $builder->count()
                                        ->getQuery()
                                        ->execute();

            if ($fullyItems > 0) {
                foreach ($this->queryParts['orderBy'] as $sort => $order) {
                    $this->dbalQueryBuilder->sort($this->getSortPropertyName($sort), $order);
                }

                $items = $this->dbalQueryBuilder->find()
                                                ->skip($itemOffset)
                                                ->limit($this->itemPerPage)
                                                ->getQuery()
                                                ->execute()
                                                ->toArray(false);
            }
        }

        return Page::fromQuery($this, $fullyItems, $items);
    }
}
