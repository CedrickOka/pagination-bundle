<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Tests\Pagination\Cursor;

use Doctrine\ODM\MongoDB\DocumentManager;
use Oka\PaginationBundle\Test\Document\Article;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 *
 * @covers \Oka\PaginationBundle\Pagination\CursorQuery
 */
class OdmCursorPaginationTest extends CursorPaginationTestCase
{
    protected static function managerName(): string
    {
        return 'article_odm';
    }

    protected static function otherManagerName(): string
    {
        return 'article_orm';
    }

    protected static function purge(): void
    {
        static::documentManager()->createQueryBuilder(Article::class)->remove()->getQuery()->execute();
    }

    protected static function createArticles(array $rows): array
    {
        $documentManager = static::documentManager();
        $articles = [];

        foreach ($rows as $row) {
            $articles[] = $article = (new Article($row['ownerId'], $row['rank'], $row['createdAt']))->setArchivedAt($row['archivedAt'] ?? null);
            $documentManager->persist($article);
        }

        $documentManager->flush();
        $documentManager->clear();

        return array_map(static fn (Article $article): string => $article->getId(), $articles);
    }

    protected static function removeArticle(int|string $id): void
    {
        static::documentManager()->createQueryBuilder(Article::class)->remove()->field('id')->equals($id)->getQuery()->execute();
    }

    protected function idsOf(array $items): array
    {
        return array_map(static fn (Article $article): string => $article->getId(), $items);
    }

    public function testThatWeCanSortDescendingOnAFieldMissingFromSomeDocuments(): void
    {
        $query = ['sort' => 'archivedAt', 'desc' => 'archivedAt', 'item_per_page' => '3'];

        $this->assertSame(['createdAt' => 'DESC', 'archivedAt' => 'DESC', 'id' => 'DESC'], $this->execute($query)->getOrderBy());
        $this->assertSame($this->expectedIds(['createdAt' => 'DESC', 'archivedAt' => 'DESC', 'id' => 'DESC']), $this->walk($query));
    }

    public function testThatWeCanSortAscendingOnAFieldMissingFromSomeDocuments(): void
    {
        $query = ['sort' => 'archivedAt', 'item_per_page' => '3'];

        $this->assertSame(['createdAt' => 'DESC', 'archivedAt' => 'ASC', 'id' => 'DESC'], $this->execute($query)->getOrderBy());
        $this->assertSame($this->expectedIds(['createdAt' => 'DESC', 'archivedAt' => 'ASC', 'id' => 'DESC']), $this->walk($query));
    }

    public function testThatAFieldSetToNullIsNotStoredInTheDocument(): void
    {
        $document = static::documentManager()->getDocumentCollection(Article::class)->findOne(['owner_id' => 'alice', 'rank' => 1]);

        $this->assertArrayNotHasKey('archived_at', (array) $document);
    }

    private static function documentManager(): DocumentManager
    {
        return static::getContainer()->get('doctrine_mongodb.odm.document_manager');
    }
}
