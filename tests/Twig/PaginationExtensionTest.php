<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Tests\Twig;

use Oka\PaginationBundle\DependencyInjection\Compiler\TwigExtensionPass;
use Oka\PaginationBundle\Event\PageEvent;
use Oka\PaginationBundle\EventListener\PageListener;
use Oka\PaginationBundle\OkaPaginationBundle;
use Oka\PaginationBundle\Pagination\Configuration;
use Oka\PaginationBundle\Pagination\ConfigurationBag;
use Oka\PaginationBundle\Pagination\FilterBag;
use Oka\PaginationBundle\Pagination\FilterExpression\FilterExpressionHandler;
use Oka\PaginationBundle\Pagination\Page;
use Oka\PaginationBundle\Pagination\PaginationManager;
use Oka\PaginationBundle\Twig\PaginationExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 *
 * @covers \Oka\PaginationBundle\Twig\PaginationExtension
 * @covers \Oka\PaginationBundle\EventListener\PageListener
 * @covers \Oka\PaginationBundle\DependencyInjection\Compiler\TwigExtensionPass
 */
class PaginationExtensionTest extends TestCase
{
    public function testThatTheCompilerPassRegistersTheTwigServices(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('oka_pagination.twig.enabled', true);
        $container->register('twig', Environment::class);

        (new TwigExtensionPass())->process($container);

        $this->assertEquals([new Reference('twig')], $container->getDefinition('oka_pagination.page.event_listener')->getArguments());
        $this->assertTrue($container->getDefinition('oka_pagination.twig.extension')->hasTag('twig.extension'));
    }

    public function testThatTheTwigExtensionIsTaggedBeforeTheTwigBundleCollectsTheExtensions(): void
    {
        $collector = new class implements CompilerPassInterface {
            public array $extensions = [];

            public function process(ContainerBuilder $container): void
            {
                $this->extensions = array_keys($container->findTaggedServiceIds('twig.extension'));
            }
        };
        $container = new ContainerBuilder();
        $container->setParameter('oka_pagination.twig.enabled', true);
        $container->register('twig', Environment::class);
        $container->addCompilerPass($collector);
        (new OkaPaginationBundle())->build($container);

        foreach ($container->getCompilerPassConfig()->getBeforeOptimizationPasses() as $pass) {
            if ($pass === $collector || $pass instanceof TwigExtensionPass) {
                $pass->process($container);
            }
        }

        $this->assertSame(['oka_pagination.twig.extension'], $collector->extensions);
    }

    public function testThatTheListenerForgetsThePagesOfThePreviousRequest(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension(new PaginationExtension(new PaginationManager(new ServiceLocator([]), new ConfigurationBag(), new FilterExpressionHandler(), new EventDispatcher())));
        $listener = new PageListener($twig);
        $configuration = new Configuration('orm', 10, 400, [], [], new FilterBag(), null, null, null, ['enabled' => true, 'template' => 'widget']);
        $listener->onPage(new PageEvent('article', $configuration, new Page(1, 10, [], [], 0, 30, [])));

        $listener->reset();

        $this->assertSame(['pages' => []], $twig->getGlobals()['oka_pagination']);
    }

    public function testThatWeCanRenderThePaginationOfTheCurrentManager(): void
    {
        $html = $this->render("{{ paginate('app_article_list', {'q': 'x'}) }}", new Page(2, 10, [], [], 10, 30, []));

        $this->assertStringContainsString('<a href="app_article_list?q=x&amp;p=1">&laquo;</a>', $html);
        $this->assertStringContainsString('<a href="#" class="current">2</a>', $html);
        $this->assertStringContainsString('<a href="app_article_list?q=x&amp;p=3" data-page="3">3</a>', $html);
        $this->assertStringContainsString('<a href="app_article_list?q=x&amp;p=3">&raquo;</a>', $html);
    }

    public function testThatWeCanRenderThePaginationOfANamedManager(): void
    {
        $html = $this->render("{{ paginate_article('app_article_list') }}", new Page(1, 10, [], [], 0, 30, []));

        $this->assertStringContainsString('<a href="app_article_list?p=2" data-page="2">2</a>', $html);
    }

    public function testThatOnlyThePagesAroundTheCurrentOneAreLinked(): void
    {
        $html = $this->render("{{ paginate('app_article_list') }}", new Page(200, 10, [], [], 1990, 4000, []));

        foreach ([1, 198, 199, 201, 202, 400] as $page) {
            $this->assertStringContainsString(sprintf('data-page="%d"', $page), $html);
        }

        foreach ([2, 100, 197, 203, 399] as $page) {
            $this->assertStringNotContainsString(sprintf('data-page="%d"', $page), $html);
        }
    }

    private function render(string $template, Page $page): string
    {
        $loader = new FilesystemLoader();
        $loader->addPath(dirname(__DIR__, 2).'/templates', 'OkaPagination');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFunction(new TwigFunction('path', static fn (string $route, array $parameters = []): string => $route.'?'.http_build_query($parameters)));

        $configuration = new Configuration(
            'orm',
            10,
            400,
            ['delimiter' => ',', 'order' => []],
            ['page' => 'p', 'item_per_page' => 'item_per_page', 'sort' => 'sort', 'desc' => 'desc', 'fields' => 'fields', 'distinct' => 'distinct', 'cursor' => 'cursor'],
            new FilterBag(),
            null,
            'App\Entity\Article',
            null,
            ['enabled' => true, 'template' => '@OkaPagination/widget/pagination.html.twig']
        );
        $configurations = new ConfigurationBag();
        $configurations->set('article', $configuration);
        $twig->addExtension(new PaginationExtension(new PaginationManager(new ServiceLocator([]), $configurations, new FilterExpressionHandler(), new EventDispatcher())));

        (new PageListener($twig))->onPage(new PageEvent('article', $configuration, $page));

        return $twig->createTemplate($template)->render();
    }
}
