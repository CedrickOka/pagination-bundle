<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Pagination\FilterExpression\DBAL;

use Oka\PaginationBundle\Exception\BadFilterExpressionException;
use Oka\PaginationBundle\Pagination\Filter;
use Oka\PaginationBundle\Pagination\FilterExpression\AbstractFilterExpression;
use Oka\PaginationBundle\Pagination\FilterExpression\EvaluationResult;

/**
 * @author Cedrick Oka Baidai <okacedrick@gmail.com>
 */
class LikeFilterExpression extends AbstractFilterExpression
{
    public function evaluate(object $queryBuilder, string $field, $value, string $castType, int &$boundCounter = 1): EvaluationResult
    {
        $matches = [];

        if (!preg_match(self::getExpressionPattern(), $value, $matches)) {
            throw new BadFilterExpressionException(sprintf('The like filter expression does not support the following pattern "%s".', $value));
        }

        $value = Filter::castTo($matches[1], $castType);

        switch (true) {
            case $queryBuilder instanceof \Doctrine\ORM\QueryBuilder:
                return new EvaluationResult($queryBuilder->expr()->like($field, '?'.$boundCounter), [$boundCounter => $value]);

            case $queryBuilder instanceof \Doctrine\ODM\MongoDB\Query\Builder:
                return new EvaluationResult($queryBuilder->expr()->field($field)->equals(self::createRegex((string) $value)));
        }
    }

    public static function createRegex(string $pattern): \MongoDB\BSON\Regex
    {
        $parts = array_map(
            static fn (string $part): string => implode('.?', array_map(static fn (string $chunk): string => preg_quote($chunk), explode('_', $part))),
            explode('%', $pattern)
        );

        return new \MongoDB\BSON\Regex(implode('.*', $parts), 'i');
    }

    protected static function getExpressionPattern(): string
    {
        return '#^like\((.+)\)$#i';
    }
}
