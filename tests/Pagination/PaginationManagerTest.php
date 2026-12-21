<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Tests\Pagination;

use Doctrine\ORM\Tools\SchemaTool;
use Oka\PaginationBundle\Exception\BadFilterExpressionException;
use Oka\PaginationBundle\Exception\PaginationException;
use Oka\PaginationBundle\Pagination\PaginationManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * @author Cedrick Oka Baidai <okacedrick@gmail.com>
 */
class PaginationManagerTest extends KernelTestCase
{
    public function setUp(): void
    {
        $kernel = self::bootKernel();

        if ('test' !== $kernel->getEnvironment()) {
            throw new \LogicException('Execution only in Test environment possible!');
        }

        $this->initDatabase($kernel);
    }

    /**
     * @covers
     */
    public function testThatPaginateEntityPage()
    {
        $filterValue = sprintf('neq(%s)', date('c'));

        /** @var PaginationManager $paginationManager */
        $paginationManager = static::getContainer()->get(PaginationManager::class);
        $request = new Request(['createdAt' => $filterValue, 'sort' => 'createdAt', 'desc' => 'number']);

        $page = $paginationManager->paginate('page_orm', $request);
        $this->assertEquals(1, $page->getPage());
        $this->assertEquals(1, $page->getPageNumber());
        $this->assertEquals(0, $page->getFullyItems());
        $this->assertEquals(['createdAt' => $filterValue], $page->getFilters());
    }

    /**
     * @covers
     */
    public function testThatPaginateDocumentPage()
    {
        $filterValue = sprintf('neq(%s)', date('c'));

        /** @var PaginationManager $paginationManager */
        $paginationManager = static::getContainer()->get(PaginationManager::class);
        $request = new Request(['createdAt' => $filterValue, 'sort' => 'createdAt', 'desc' => 'number']);

        $page = $paginationManager->paginate(\Oka\PaginationBundle\Test\Document\Page::class, $request);
        $this->assertEquals(1, $page->getPage());
        $this->assertEquals(1, $page->getPageNumber());
        $this->assertEquals(0, $page->getFullyItems());
        $this->assertEquals(['createdAt' => $filterValue], $page->getFilters());

        $page = $paginationManager->paginate('page_mongodb', $request);
        $this->assertEquals(1, $page->getPage());
        $this->assertEquals(1, $page->getPageNumber());
        $this->assertEquals(0, $page->getFullyItems());
        $this->assertEquals(['createdAt' => $filterValue], $page->getFilters());
    }

    /**
     * @covers
     */
    public function testThatTheCallerCriteriaTakePrecedenceOverTheRequest()
    {
        $query = $this->paginationManager()->createQuery('article_orm', new Request(['rank' => '2']), ['rank' => 1]);

        $this->assertSame(['rank' => 1], $query->getQueryPart('where'));
    }

    /**
     * @covers
     */
    public function testThatThePageDoesNotExposePrivateCriteria()
    {
        $page = $this->paginationManager()->paginate('article_orm', new Request(['rank' => '1']), ['ownerId' => 'alice']);

        $this->assertSame(['rank' => '1'], $page->getFilters());
        $this->assertSame(['rank' => '1'], $page->toArray()['filters']);
    }

    /**
     * @covers
     */
    public function testThatTheItemPerPageIsCappedByTheManager()
    {
        $query = $this->paginationManager()->createQuery('article_orm', new Request(['item_per_page' => '1000']));

        $this->assertSame(10, $query->getItemPerPage());
    }

    /**
     * @covers
     */
    public function testThatTheItemPerPageIsNotCappedByDefault()
    {
        $query = $this->paginationManager()->createQuery('page_orm', new Request(['item_per_page' => '1000']));

        $this->assertSame(1000, $query->getItemPerPage());
    }

    /**
     * @covers
     */
    public function testThatAZeroItemPerPageIsRejected()
    {
        $this->expectException(PaginationException::class);

        $this->paginationManager()->createQuery('article_orm', new Request(['item_per_page' => '0']));
    }

    /**
     * @covers
     */
    public function testThatAnInvalidFilterValueIsRejected()
    {
        $this->expectException(BadFilterExpressionException::class);

        $this->paginationManager()->paginate('article_orm', new Request(['createdAt' => 'not-a-date']));
    }

    /**
     * @covers
     */
    public function testThatARegexpFilterIsRejectedWhenTheRegexpLikeFunctionIsNotRegistered()
    {
        $this->expectException(BadFilterExpressionException::class);

        $this->paginationManager()->paginate('article_orm', new Request(['rank' => 'rLike(^1,)']));
    }

    /**
     * @covers
     *
     * @dataProvider requestedPageProvider
     */
    public function testThatTheRequestedPageIsKeptWithinTheAllowedPages(string $requestedPage, int $page, int $itemOffset)
    {
        $query = $this->paginationManager()->createQuery('article_orm', new Request(['page' => $requestedPage]));

        $this->assertSame($page, $query->getPage());
        $this->assertSame($itemOffset, $query->getItemOffset());
    }

    public static function requestedPageProvider(): iterable
    {
        yield 'beyond the last allowed page' => ['99999', 400, 1995];
        yield 'zero' => ['0', 1, 0];
        yield 'negative' => ['-3', 1, 0];
        yield 'allowed' => ['3', 3, 10];
    }

    private function paginationManager(): PaginationManager
    {
        return static::getContainer()->get(PaginationManager::class);
    }

    private function initDatabase(KernelInterface $kernel): void
    {
        /** @var \Doctrine\ORM\EntityManagerInterface $em */
        $em = $kernel->getContainer()->get('doctrine.orm.entity_manager');
        $metaData = $em->getMetadataFactory()->getAllMetadata();

        if (true === method_exists($em->getConfiguration(), 'setUseSchemaEditorApi')) {
            $em->getConfiguration()->setUseSchemaEditorApi(true);
        }

        $schemaTool = new SchemaTool($em);
        $schemaTool->updateSchema($metaData);
    }
}
