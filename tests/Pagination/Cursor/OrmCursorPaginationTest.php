<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Tests\Pagination\Cursor;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Oka\PaginationBundle\Exception\SortAttributeNotAvailableException;
use Oka\PaginationBundle\Test\Entity\Article;
use Symfony\Component\HttpFoundation\Request;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 *
 * @covers \Oka\PaginationBundle\Pagination\CursorQuery
 */
class OrmCursorPaginationTest extends CursorPaginationTestCase
{
    protected static function managerName(): string
    {
        return 'article_orm';
    }

    protected static function otherManagerName(): string
    {
        return 'article_odm';
    }

    protected static function purge(): void
    {
        $entityManager = static::entityManager();

        if (true === method_exists($entityManager->getConfiguration(), 'setUseSchemaEditorApi')) {
            $entityManager->getConfiguration()->setUseSchemaEditorApi(true);
        }

        (new SchemaTool($entityManager))->updateSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $entityManager->createQuery(sprintf('DELETE FROM %s a', Article::class))->execute();
    }

    protected static function createArticles(array $rows): array
    {
        $entityManager = static::entityManager();
        $articles = [];

        foreach ($rows as $row) {
            $articles[] = $article = (new Article($row['ownerId'], $row['rank'], $row['createdAt']))->setArchivedAt($row['archivedAt'] ?? null);
            $entityManager->persist($article);
        }

        $entityManager->flush();
        $entityManager->clear();

        return array_map(static fn (Article $article): int => $article->getId(), $articles);
    }

    protected static function removeArticle(int|string $id): void
    {
        static::entityManager()->createQuery(sprintf('DELETE FROM %s a WHERE a.id = :id', Article::class))->execute(['id' => $id]);
    }

    protected function idsOf(array $items): array
    {
        return array_map(static fn (Article $article): int => $article->getId(), $items);
    }

    public function testThatEachPageRunsASingleQuery(): void
    {
        $cursor = $this->execute([])->getNextCursor();
        $debugDataHolder = static::getContainer()->get('doctrine.debug_data_holder');
        $debugDataHolder->reset();

        $this->execute(['cursor' => $cursor]);

        $queries = array_column($debugDataHolder->getData()['default'] ?? [], 'sql');
        $this->assertCount(1, $queries);
        $this->assertStringNotContainsStringIgnoringCase('count(', $queries[0]);
    }

    public function testThatANullableSortAttributeIsRefused(): void
    {
        $this->expectException(SortAttributeNotAvailableException::class);

        $this->execute(['sort' => 'archivedAt']);
    }

    public function testThatACursorQueryRequiresTheCursorToBeEnabled(): void
    {
        $this->expectException(\LogicException::class);

        $this->paginationManager()->createCursorQuery('page_orm', new Request());
    }

    private static function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine.orm.entity_manager');
    }
}
