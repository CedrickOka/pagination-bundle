<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Pagination;

use Doctrine\ODM\MongoDB\Query\Builder;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Utility\PersisterHelper;
use Doctrine\Persistence\Mapping\ClassMetadata;
use Doctrine\Persistence\ObjectManager;
use Oka\PaginationBundle\Exception\FilterNotAvailableException;
use Oka\PaginationBundle\Exception\ObjectManagerNotSupportedException;
use Oka\PaginationBundle\Exception\SortAttributeNotAvailableException;
use Oka\PaginationBundle\Pagination\FilterExpression\FilterExpressionHandler;

/**
 * @author Cedrick Oka Baidai <okacedrick@gmail.com>
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 */
abstract class AbstractQuery
{
    protected ObjectManager $objectManager;
    protected FilterExpressionHandler $filterHandler;
    protected string $className;
    protected int $itemPerPage;
    protected FilterBag $filters;
    protected array $queryParts;
    protected string $dqlAlias;
    protected object $dbalQueryBuilder;
    protected int $boundCounter;

    public function __construct(ObjectManager $objectManager, FilterExpressionHandler $filterHandler, string $className, int $itemPerPage, FilterBag $filters, array $criteria = [], array $orderBy = [])
    {
        if (1 > $itemPerPage) {
            throw new \LogicException(sprintf('The number of items per page must be greater than 0, "%s" given.', $itemPerPage));
        }

        $this->objectManager = $objectManager;
        $this->filterHandler = $filterHandler;
        $this->className = $className;
        $this->itemPerPage = $itemPerPage;
        $this->filters = $filters;
        $this->queryParts = [
            'distinct' => false,
            'select' => [],
            'where' => [],
            'orderBy' => [],
        ];
        $this->dqlAlias = 'p';
        $this->boundCounter = 1;

        foreach ($criteria as $key => $value) {
            $this->addQueryPart('where', [$key => $value], true);
        }

        foreach ($orderBy as $key => $value) {
            $this->addQueryPart('orderBy', [$key => $value], true);
        }

        $this->dbalQueryBuilder = $this->createDBALQueryBuilder();
    }

    public function getClassName(): string
    {
        return $this->className;
    }

    public function getItemPerPage(): int
    {
        return $this->itemPerPage;
    }

    public function getFilterBag(): FilterBag
    {
        return $this->filters;
    }

    public function getDqlAlias(): string
    {
        return $this->dqlAlias;
    }

    public function setDqlAlias(string $dqlAlias): self
    {
        $this->dqlAlias = $dqlAlias;

        return $this;
    }

    public function getDBALQueryBuilder(): object
    {
        return $this->dbalQueryBuilder;
    }

    public function setDBALQueryBuilder(object $dbalQueryBuilder): self
    {
        if (!$dbalQueryBuilder instanceof QueryBuilder && !$dbalQueryBuilder instanceof Builder) {
            throw new ObjectManagerNotSupportedException(sprintf('Doctrine DBAL query builder class "%s" is not supported.', get_class($dbalQueryBuilder)));
        }

        $this->dbalQueryBuilder = $dbalQueryBuilder;

        return $this;
    }

    public function getBoundCounter(): int
    {
        return $this->boundCounter;
    }

    public function setBoundCounter(int $boundCounter): self
    {
        $this->boundCounter = $boundCounter;

        return $this;
    }

    public function useBoundCounter(): int
    {
        return $this->boundCounter++;
    }

    public function getQueryParts(): array
    {
        return $this->queryParts;
    }

    public function getQueryPart(string $queryPartName)
    {
        return $this->queryParts[$queryPartName] ?? null;
    }

    /**
     * The available parts are: 'select', 'distinct', 'where' and 'orderBy'.
     */
    public function addQueryPart(string $queryPartName, $queryPart, bool $append = false): self
    {
        if (true === $append && 'distinct' === $queryPartName) {
            throw new \InvalidArgumentException('Using \$append = true does not have an effect with "distinct" parts');
        }

        $isMultiple = is_array($this->queryParts[$queryPartName]);

        if (true === $append && true === $isMultiple) {
            if (true === is_array($queryPart)) {
                foreach ($queryPart as $key => $part) {
                    if (true === is_numeric($key)) {
                        $this->queryParts[$queryPartName][] = $part;
                    } else {
                        $this->queryParts[$queryPartName][$key] = $part;
                    }
                }
            } else {
                $this->queryParts[$queryPartName][] = $queryPart;
            }
        } else {
            $this->queryParts[$queryPartName] = (true === $isMultiple && false === is_array($queryPart)) ? [$queryPart] : $queryPart;
        }

        return $this;
    }

    public function getPublicCriteria(): array
    {
        return array_filter(
            $this->queryParts['where'],
            fn (string $key): bool => true === $this->filters->has($key) && false === $this->filters->get($key)->isPrivate(),
            \ARRAY_FILTER_USE_KEY
        );
    }

    public function getSortPropertyName(string $sort): string
    {
        if (false === $this->filters->has($sort)) {
            throw new SortAttributeNotAvailableException([$sort], sprintf('Invalid request sort attributes "%s" not available.', $sort));
        }

        /** @var Filter $filter */
        $filter = $this->filters->get($sort);

        return $filter->getPropertyName();
    }

    protected function createOrderByDirection(string $direction): mixed
    {
        static $supportsSortDirection = null;

        $supportsSortDirection ??= true === enum_exists(\SortDirection::class)
            && true === str_contains((string) (new \ReflectionParameter([QueryBuilder::class, 'addOrderBy'], 'order'))->getType(), 'SortDirection');

        if (false === $supportsSortDirection) {
            return $direction;
        }

        return 'DESC' === strtoupper($direction) ? \SortDirection::Descending : \SortDirection::Ascending;
    }

    protected function applyCriteria(ClassMetadata $classMetadata): void
    {
        foreach ($this->queryParts['where'] as $key => $value) {
            if (false === $this->filters->has($key)) {
                throw new FilterNotAvailableException(sprintf('Pagination filter "%s" is not available for criteria.', $key));
            }

            /** @var Filter $filter */
            $filter = $this->filters->get($key);
            $propertyName = $filter->getPropertyName();
            $propertyType = null;

            if ($this->dbalQueryBuilder instanceof QueryBuilder) {
                $propertyType = PersisterHelper::getTypeOfField($propertyName, $classMetadata, $this->objectManager)[0] ?? null;
                $propertyName = sprintf('%s.%s', $this->dqlAlias, $propertyName);
            }

            $this->filterHandler->evaluate($this->dbalQueryBuilder, $propertyName, $value, $filter->getCastType(), $propertyType, $this->boundCounter);
        }
    }

    protected function createDBALQueryBuilder(): object
    {
        switch (true) {
            case $this->objectManager instanceof \Doctrine\ORM\EntityManagerInterface:
                return $this->objectManager->createQueryBuilder()->from($this->className, $this->dqlAlias);

            case $this->objectManager instanceof \Doctrine\ODM\MongoDB\DocumentManager:
                return $this->objectManager->createQueryBuilder($this->className);

            default:
                throw new ObjectManagerNotSupportedException(sprintf('Doctrine object manager class "%s" is not supported.', get_class($this->objectManager)));
        }
    }
}
