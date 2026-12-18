<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Tests\Pagination\Cursor;

use Oka\PaginationBundle\Exception\InvalidCursorException;
use Oka\PaginationBundle\Exception\PaginationException;
use Oka\PaginationBundle\Pagination\CursorPage;
use Oka\PaginationBundle\Pagination\PaginationManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 */
abstract class CursorPaginationTestCase extends KernelTestCase
{
    /**
     * @var list<array{id: int|string, rank: int, createdAt: \DateTimeImmutable, archivedAt: ?\DateTimeImmutable}>
     */
    protected static array $aliceArticles = [];

    abstract protected static function managerName(): string;

    abstract protected static function otherManagerName(): string;

    abstract protected static function purge(): void;

    /**
     * @param list<array{ownerId: string, rank: int, createdAt: \DateTimeImmutable, archivedAt?: ?\DateTimeImmutable}> $rows
     *
     * @return list<int|string>
     */
    abstract protected static function createArticles(array $rows): array;

    abstract protected static function removeArticle(int|string $id): void;

    /**
     * @param list<object> $items
     *
     * @return list<int|string>
     */
    abstract protected function idsOf(array $items): array;

    public static function setUpBeforeClass(): void
    {
        static::bootKernel();
        static::purge();

        $rows = [];
        $base = new \DateTimeImmutable('2026-01-01 10:00:00');

        for ($i = 0; $i < 20; ++$i) {
            $rows[] = [
                'ownerId' => 'alice',
                'rank' => $i % 3,
                'createdAt' => $base->modify(sprintf('+%d hours', $i % 4)),
                'archivedAt' => 0 === $i % 3 ? $base->modify(sprintf('+%d minutes', $i)) : null,
            ];
        }

        for ($i = 0; $i < 3; ++$i) {
            $rows[] = ['ownerId' => 'bob', 'rank' => $i, 'createdAt' => $base];
        }

        $ids = static::createArticles($rows);
        static::$aliceArticles = [];

        foreach ($rows as $index => $row) {
            if ('alice' === $row['ownerId']) {
                static::$aliceArticles[] = ['id' => $ids[$index], 'rank' => $row['rank'], 'createdAt' => $row['createdAt'], 'archivedAt' => $row['archivedAt'] ?? null];
            }
        }

        static::ensureKernelShutdown();
    }

    public static function tearDownAfterClass(): void
    {
        static::bootKernel();
        static::purge();
        static::ensureKernelShutdown();
    }

    public function testThatWeCanWalkEveryPageWithTheNextCursor(): void
    {
        $ids = $this->walk(['item_per_page' => '3']);

        $this->assertSame($this->expectedIds(['createdAt' => 'DESC', 'id' => 'DESC']), $ids);
    }

    public function testThatWeCanWalkEveryPageInMixedDirections(): void
    {
        $query = ['sort' => 'rank', 'desc' => 'createdAt', 'item_per_page' => '3'];
        $page = $this->execute($query);

        $this->assertSame(['createdAt' => 'DESC', 'rank' => 'ASC', 'id' => 'DESC'], $page->getOrderBy());
        $this->assertSame($this->expectedIds(['createdAt' => 'DESC', 'rank' => 'ASC', 'id' => 'DESC']), $this->walk($query));
    }

    public function testThatWeCanReadTheFirstPage(): void
    {
        $page = $this->execute(['rank' => '1']);

        $this->assertSame(['itemPerPage', 'filters', 'orderBy', 'nextCursor', 'hasNext', 'items', 'metadata'], array_keys($page->toArray()));
        $this->assertSame(5, $page->getItemPerPage());
        $this->assertSame(['rank' => '1'], $page->getFilters());
        $this->assertCount(5, $page->getItems());
        $this->assertTrue($page->hasNext());
        $this->assertNotNull($page->getNextCursor());
    }

    public function testThatTheLastPageHasNoNextCursor(): void
    {
        $page = $this->execute(['item_per_page' => '10', 'rank' => '1']);

        $this->assertCount(7, $page->getItems());
        $this->assertFalse($page->hasNext());
        $this->assertNull($page->getNextCursor());
    }

    public function testThatATamperedCursorIsRejected(): void
    {
        $cursor = $this->execute([])->getNextCursor();
        $tampered = substr_replace($cursor, 'A' === $cursor[0] ? 'B' : 'A', 0, 1);

        $this->expectException(InvalidCursorException::class);

        $this->execute(['cursor' => $tampered]);
    }

    public function testThatACursorIssuedForAnotherSortIsRejected(): void
    {
        $cursor = $this->execute([])->getNextCursor();

        $this->expectException(InvalidCursorException::class);

        $this->execute(['cursor' => $cursor, 'sort' => 'rank']);
    }

    public function testThatACursorIssuedForAnotherManagerIsRejected(): void
    {
        $cursor = $this->execute([])->getNextCursor();

        $this->expectException(InvalidCursorException::class);

        $this->paginationManager()
            ->createCursorQuery(static::otherManagerName(), new Request(['cursor' => $cursor]), ['ownerId' => 'alice'])
            ->execute();
    }

    public function testThatAnInvalidCursorIsAPaginationException(): void
    {
        $this->expectException(PaginationException::class);

        $this->execute(['cursor' => 'not-a-cursor']);
    }

    public function testThatAnItemCreatedBetweenTwoPagesIsNotDuplicated(): void
    {
        $firstPage = $this->execute([]);
        $newId = static::createArticles([['ownerId' => 'alice', 'rank' => 0, 'createdAt' => new \DateTimeImmutable('2030-01-01 00:00:00')]])[0];

        try {
            $ids = array_merge($this->idsOf($firstPage->getItems()), $this->walk(['cursor' => $firstPage->getNextCursor()]));
        } finally {
            static::removeArticle($newId);
        }

        $this->assertSame($this->expectedIds(['createdAt' => 'DESC', 'id' => 'DESC']), $ids);
    }

    public function testThatTheItemPerPageIsCappedByTheManager(): void
    {
        $query = $this->paginationManager()->createCursorQuery(static::managerName(), new Request(['item_per_page' => '1000']));

        $this->assertSame(10, $query->getItemPerPage());
    }

    public function testThatAZeroItemPerPageIsRejected(): void
    {
        $this->expectException(PaginationException::class);

        $this->paginationManager()->createCursorQuery(static::managerName(), new Request(['item_per_page' => '0']));
    }

    public function testThatTheCursorAndThePageCannotBeCombined(): void
    {
        $this->expectException(PaginationException::class);

        $this->paginationManager()->createCursorQuery(static::managerName(), new Request(['page' => '2']));
    }

    public function testThatTheRequestCannotOverrideTheCallerCriteria(): void
    {
        $page = $this->paginationManager()
            ->createCursorQuery(static::managerName(), new Request(['rank' => '2', 'ownerId' => 'bob', 'item_per_page' => '10']), ['ownerId' => 'alice', 'rank' => 1])
            ->execute();

        $this->assertSame(['rank' => 1], $page->getFilters());
        $this->assertCount(7, $page->getItems());

        foreach ($page->getItems() as $article) {
            $this->assertSame('alice', $article->getOwnerId());
            $this->assertSame(1, $article->getRank());
        }
    }

    protected function paginationManager(): PaginationManager
    {
        return static::getContainer()->get(PaginationManager::class);
    }

    /**
     * @param array<string, string> $query
     */
    protected function execute(array $query): CursorPage
    {
        return $this->paginationManager()
            ->createCursorQuery(static::managerName(), new Request($query), ['ownerId' => 'alice'])
            ->execute();
    }

    /**
     * @param array<string, string> $query
     *
     * @return list<int|string>
     */
    protected function walk(array $query): array
    {
        $ids = [];

        for ($iteration = 0; $iteration < 50; ++$iteration) {
            $page = $this->execute($query);
            $ids = array_merge($ids, $this->idsOf($page->getItems()));

            if (null === $page->getNextCursor()) {
                return $ids;
            }

            $query['cursor'] = $page->getNextCursor();
        }

        $this->fail('The cursor pagination never reached the last page.');
    }

    /**
     * @param array<string, string> $sorting
     *
     * @return list<int|string>
     */
    protected function expectedIds(array $sorting): array
    {
        $articles = static::$aliceArticles;

        usort($articles, static function (array $left, array $right) use ($sorting): int {
            foreach ($sorting as $property => $direction) {
                $comparison = $left[$property] <=> $right[$property];

                if (0 !== $comparison) {
                    return 'DESC' === $direction ? -$comparison : $comparison;
                }
            }

            return 0;
        });

        return array_column($articles, 'id');
    }
}
