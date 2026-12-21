<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Tests\Routing;

use Oka\PaginationBundle\DependencyInjection\Configuration;
use Oka\PaginationBundle\Pagination\ConfigurationBag;
use Oka\PaginationBundle\Pagination\ConfigurationBagConfigurator;
use Oka\PaginationBundle\Routing\PageRouteLoader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 *
 * @covers \Oka\PaginationBundle\Routing\PageRouteLoader
 */
class PageRouteLoaderTest extends TestCase
{
    public function testThatWeCanLoadTheRoutesOfThePaginationManagers(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [[
            'db_driver' => 'orm',
            'pagination_managers' => [
                'blogPost' => [
                    'db_driver' => 'orm',
                    'route' => ['path' => '/posts', 'host' => 'api.example.com', 'methods' => ['GET'], 'defaults' => ['_controller' => 'App\Controller\PostController::list']],
                ],
                'comment' => ['db_driver' => 'orm'],
            ],
        ]]);
        $configurations = new ConfigurationBag();
        (new ConfigurationBagConfigurator($config['pagination_managers']))($configurations);

        $routes = (new PageRouteLoader($configurations))();

        $this->assertSame(['oka_pagination_blog_post_list'], array_keys($routes->all()));
        $route = $routes->get('oka_pagination_blog_post_list');
        $this->assertSame('/posts', $route->getPath());
        $this->assertSame('api.example.com', $route->getHost());
        $this->assertSame(['GET'], $route->getMethods());
    }
}
