<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Pagination;

use Doctrine\ODM\MongoDB\Query\Builder;
use Doctrine\ODM\MongoDB\Query\Expr;
use Doctrine\ORM\Mapping\ClassMetadata as OrmClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\Mapping\ClassMetadata;
use Doctrine\Persistence\ObjectManager;
use Oka\PaginationBundle\Exception\SortAttributeNotAvailableException;
use Oka\PaginationBundle\Pagination\FilterExpression\FilterExpressionHandler;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 */
class CursorQuery extends AbstractQuery
{
    public function __construct(
        ObjectManager $objectManager,
        FilterExpressionHandler $filterHandler,
        private readonly CursorEncoder $cursorEncoder,
        private readonly string $managerName,
        string $className,
        int $itemPerPage,
        FilterBag $filters,
        private readonly string $tieBreaker,
        private readonly ?string $cursor = null,
        array $criteria = [],
        array $orderBy = [],
    ) {
        parent::__construct($objectManager, $filterHandler, $className, $itemPerPage, $filters, $criteria, $orderBy);
    }

    public function getCursor(): ?string
    {
        return $this->cursor;
    }

    public function execute(): CursorPage
    {
        $classMetadata = $this->objectManager->getClassMetadata($this->className);
        $sorting = $this->resolveSorting($classMetadata);

        $this->applyCriteria($classMetadata);

        if (null !== $this->cursor) {
            $this->applySeek($classMetadata, $sorting, $this->cursorEncoder->decode($this->cursor, $this->managerName, $sorting));
        }

        $items = $this->fetch($sorting);
        $nextCursor = null;

        if (count($items) > $this->itemPerPage) {
            $items = array_slice($items, 0, $this->itemPerPage);
            $nextCursor = $this->cursorEncoder->encode($this->managerName, $sorting, $this->extractValues($classMetadata, $sorting, end($items)));
        }

        return new CursorPage($this->itemPerPage, $this->getPublicCriteria(), $sorting, $items, $nextCursor);
    }

    /**
     * @return array<string, string> property name => ASC|DESC, ending with the tie-breaker
     */
    private function resolveSorting(ClassMetadata $classMetadata): array
    {
        if (false === $this->isUniqueField($classMetadata, $this->tieBreaker)) {
            throw new \LogicException(sprintf('The cursor tie-breaker "%s" of the "%s" pagination manager must be a unique, non-nullable field.', $this->tieBreaker, $this->managerName));
        }

        $sorting = [];

        foreach ($this->queryParts['orderBy'] as $sort => $direction) {
            $sorting[$this->getSortPropertyName($sort)] = strtoupper($direction);
        }

        if (false === isset($sorting[$this->tieBreaker])) {
            $sorting[$this->tieBreaker] = [] === $sorting ? 'ASC' : reset($sorting);
        }

        foreach (array_keys($sorting) as $propertyName) {
            if (false === $classMetadata->hasField($propertyName) || ($classMetadata instanceof OrmClassMetadata && true === $this->isNullableField($classMetadata, $propertyName))) {
                throw new SortAttributeNotAvailableException([$propertyName], sprintf('The sort attribute "%s" cannot be used with cursor pagination: only non-nullable fields can be sorted.', $propertyName));
            }
        }

        return $sorting;
    }

    /**
     * @param array<string, string> $sorting
     * @param list<mixed>           $values
     */
    private function applySeek(ClassMetadata $classMetadata, array $sorting, array $values): void
    {
        $properties = array_keys($sorting);

        if ($this->dbalQueryBuilder instanceof QueryBuilder) {
            $expr = $this->dbalQueryBuilder->expr();
            $placeholders = [];

            foreach ($properties as $index => $propertyName) {
                $placeholders[$index] = '?'.$this->boundCounter;
                $this->dbalQueryBuilder->setParameter($this->boundCounter, $values[$index], $classMetadata->getTypeOfField($propertyName));
                ++$this->boundCounter;
            }

            $seek = $expr->orX();

            foreach ($properties as $index => $propertyName) {
                $branch = $expr->andX();

                for ($previous = 0; $previous < $index; ++$previous) {
                    $branch->add($expr->eq($this->qualify($properties[$previous]), $placeholders[$previous]));
                }

                $branch->add('DESC' === $sorting[$propertyName] ?
                    $expr->lt($this->qualify($propertyName), $placeholders[$index]) :
                    $expr->gt($this->qualify($propertyName), $placeholders[$index]));
                $seek->add($branch);
            }

            $this->dbalQueryBuilder->andWhere($seek);

            return;
        }

        $seek = $this->dbalQueryBuilder->expr();

        foreach ($properties as $index => $propertyName) {
            $after = $this->createDocumentAfterExpr($propertyName, $sorting[$propertyName], $values[$index]);

            if (null === $after) {
                continue;
            }

            $branch = $this->dbalQueryBuilder->expr();

            for ($previous = 0; $previous < $index; ++$previous) {
                $branch->field($properties[$previous])->equals($values[$previous]);
            }

            $seek->addOr($branch->addAnd($after));
        }

        $this->dbalQueryBuilder->addAnd($seek);
    }

    /**
     * MongoDB sorts a null or missing value before any other value.
     */
    private function createDocumentAfterExpr(string $propertyName, string $direction, mixed $value): ?Expr
    {
        $expr = $this->dbalQueryBuilder->expr();

        if ('ASC' === $direction) {
            return null === $value ?
                $expr->field($propertyName)->notEqual(null) :
                $expr->field($propertyName)->gt($value);
        }

        if (null === $value) {
            return null;
        }

        return $expr
            ->addOr($this->dbalQueryBuilder->expr()->field($propertyName)->lt($value))
            ->addOr($this->dbalQueryBuilder->expr()->field($propertyName)->equals(null));
    }

    /**
     * @param array<string, string> $sorting
     */
    private function fetch(array $sorting): array
    {
        if ($this->dbalQueryBuilder instanceof QueryBuilder) {
            foreach ($sorting as $propertyName => $direction) {
                $this->dbalQueryBuilder->addOrderBy($this->qualify($propertyName), $this->createOrderByDirection($direction));
            }

            if (true === $this->queryParts['distinct']) {
                $this->dbalQueryBuilder->distinct();
            }

            return $this->dbalQueryBuilder->addSelect($this->dqlAlias)
                ->setMaxResults($this->itemPerPage + 1)
                ->getQuery()
                ->getResult();
        }

        /** @var Builder $builder */
        $builder = $this->dbalQueryBuilder->find();

        foreach ($sorting as $propertyName => $direction) {
            $builder->sort($propertyName, $direction);
        }

        return $builder->limit($this->itemPerPage + 1)->getQuery()->execute()->toArray();
    }

    /**
     * @param array<string, string> $sorting
     *
     * @return list<mixed>
     */
    private function extractValues(ClassMetadata $classMetadata, array $sorting, object $item): array
    {
        return array_map(
            static fn (string $propertyName): mixed => $classMetadata->getFieldValue($item, $propertyName),
            array_keys($sorting)
        );
    }

    private function qualify(string $propertyName): string
    {
        return sprintf('%s.%s', $this->dqlAlias, $propertyName);
    }

    private function isUniqueField(ClassMetadata $classMetadata, string $fieldName): bool
    {
        if (false === $classMetadata->hasField($fieldName) || true === $this->isNullableField($classMetadata, $fieldName)) {
            return false;
        }

        if (true === $classMetadata->isIdentifier($fieldName)) {
            return 1 === count($classMetadata->getIdentifierFieldNames());
        }

        return $classMetadata instanceof OrmClassMetadata && true === $classMetadata->isUniqueField($fieldName);
    }

    private function isNullableField(ClassMetadata $classMetadata, string $fieldName): bool
    {
        if (true === $classMetadata->isIdentifier($fieldName)) {
            return false;
        }

        return true === $classMetadata->isNullable($fieldName);
    }
}
