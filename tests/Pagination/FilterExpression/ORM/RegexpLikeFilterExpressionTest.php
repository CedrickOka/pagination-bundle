<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Tests\Pagination\FilterExpression\ORM;

use Oka\PaginationBundle\Doctrine\Query\Functions\MySQL\RegexpLike;
use Oka\PaginationBundle\Exception\BadFilterExpressionException;
use Oka\PaginationBundle\Pagination\FilterExpression\ORM\RegexpLikeFilterExpression;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * @author Cedrick Oka Baidai <okacedrick@gmail.com>
 */
class RegexpLikeFilterExpressionTest extends KernelTestCase
{
    /**
     * @var \Doctrine\ORM\EntityManager
     */
    protected $entityManager;

    /**
     * @var RegexpLikeFilterExpression
     */
    protected $filterExpression;

    public function setUp(): void
    {
        static::bootKernel();

        $this->entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $this->filterExpression = new RegexpLikeFilterExpression();
    }

    /**
     * @covers
     */
    public function testThatFilterCanSupportEvaluation()
    {
        $this->assertEquals(true, $this->filterExpression->supports($this->entityManager->createQueryBuilder(), 'rLike(^text,)'));
        $this->assertEquals(true, $this->filterExpression->supports($this->entityManager->createQueryBuilder(), 'rLike(^text,i)'));
    }

    /**
     * @covers
     */
    public function testThatFilterCanEvaluateExpression()
    {
        $this->entityManager->getConfiguration()->addCustomStringFunction('REGEXP_LIKE', RegexpLike::class);
        $queryBuilder = $this->entityManager->createQueryBuilder();

        $result = $this->filterExpression->evaluate($queryBuilder, 'p.field', 'rLike(^te\'xt,)', 'string');

        $this->assertSame('REGEXP_LIKE(p.field, ?1) = 1', (string) $result->getExpr());
        $this->assertSame([1 => '^te\'xt'], $result->getParameters());

        $boundCounter = 3;
        $result = $this->filterExpression->evaluate($queryBuilder, 'p.field', 'rLike(^text,i)', 'string', $boundCounter);

        $this->assertSame('REGEXP_LIKE(p.field, ?3, ?4) = 1', (string) $result->getExpr());
        $this->assertSame([3 => '^text', 4 => 'i'], $result->getParameters());
    }

    /**
     * @covers
     */
    public function testThatFilterIsRejectedWhenTheRegexpLikeFunctionIsNotRegistered()
    {
        $this->expectException(BadFilterExpressionException::class);

        $this->filterExpression->evaluate($this->entityManager->createQueryBuilder(), 'p.field', 'rLike(^text,)', 'string');
    }
}
