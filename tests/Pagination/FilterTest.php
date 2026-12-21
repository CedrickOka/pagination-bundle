<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Tests\Pagination;

use Oka\PaginationBundle\Exception\BadFilterExpressionException;
use Oka\PaginationBundle\Pagination\Filter;
use Oka\PaginationBundle\Tests\Fixtures\ArticlePriority;
use Oka\PaginationBundle\Tests\Fixtures\ArticleStatus;
use PHPUnit\Framework\TestCase;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 *
 * @covers \Oka\PaginationBundle\Pagination\Filter
 */
class FilterTest extends TestCase
{
    public function testThatWeCanCastAValueToABackedEnum(): void
    {
        $this->assertSame('published', Filter::castTo('published', ArticleStatus::class));
    }

    public function testThatWeCanCastAValueToAnIntBackedEnum(): void
    {
        $this->assertSame(1, Filter::castTo('1', ArticlePriority::class));
        $this->assertSame(0, Filter::castTo('0', ArticlePriority::class));
    }

    /**
     * @dataProvider valueOutsideTheEnumProvider
     */
    public function testThatAValueOutsideTheBackedEnumIsRejected(string $value, string $enumClass): void
    {
        $this->expectException(BadFilterExpressionException::class);

        Filter::castTo($value, $enumClass);
    }

    /**
     * @return iterable<string, array{string, class-string}>
     */
    public static function valueOutsideTheEnumProvider(): iterable
    {
        yield 'unknown string value' => ['deleted', ArticleStatus::class];
        yield 'unknown int value' => ['2', ArticlePriority::class];
        yield 'not an int' => ['abc', ArticlePriority::class];
        yield 'int followed by text' => ['1abc', ArticlePriority::class];
    }
}
