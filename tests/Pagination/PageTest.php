<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Tests\Pagination;

use Oka\PaginationBundle\Pagination\Page;
use PHPUnit\Framework\TestCase;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 *
 * @covers \Oka\PaginationBundle\Pagination\Page
 */
class PageTest extends TestCase
{
    /**
     * @dataProvider pageNumberProvider
     */
    public function testThatWeCanCountThePages(int $fullyItems, ?int $maxPageNumber, int $pageNumber): void
    {
        $this->assertSame($pageNumber, (new Page(1, 10, [], [], 0, $fullyItems, [], [], $maxPageNumber))->getPageNumber());
    }

    /**
     * @return iterable<string, array{int, ?int, int}>
     */
    public static function pageNumberProvider(): iterable
    {
        yield 'no item' => [0, null, 1];
        yield 'one full page' => [10, null, 1];
        yield 'one more item' => [11, null, 2];
        yield 'many pages' => [1000000, null, 100000];
        yield 'capped by the maximum' => [1000000, 400, 400];
    }
}
