<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Tests\DependencyInjection;

use Oka\PaginationBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 *
 * @covers \Oka\PaginationBundle\DependencyInjection\Configuration
 */
class ConfigurationTest extends TestCase
{
    public function testThatTheItemPerPageIsNotCappedByDefault(): void
    {
        $config = $this->process(['db_driver' => 'orm', 'pagination_managers' => ['article' => ['db_driver' => 'orm', 'item_per_page' => 500]]]);

        $this->assertNull($config['max_item_per_page']);
        $this->assertNull($config['pagination_managers']['article']['max_item_per_page']);
    }

    public function testThatAManagerInheritsTheGlobalMaxItemPerPage(): void
    {
        $config = $this->process(['db_driver' => 'orm', 'max_item_per_page' => 500, 'pagination_managers' => ['article' => ['db_driver' => 'orm', 'item_per_page' => 200]]]);

        $this->assertSame(500, $config['pagination_managers']['article']['max_item_per_page']);
    }

    public function testThatAManagerCanOverrideTheGlobalMaxItemPerPage(): void
    {
        $config = $this->process(['db_driver' => 'orm', 'max_item_per_page' => 500, 'pagination_managers' => ['article' => ['db_driver' => 'orm', 'max_item_per_page' => 50]]]);

        $this->assertSame(50, $config['pagination_managers']['article']['max_item_per_page']);
    }

    public function testThatTheItemPerPageCannotExceedTheMaxItemPerPage(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['db_driver' => 'orm', 'pagination_managers' => ['article' => ['db_driver' => 'orm', 'item_per_page' => 200, 'max_item_per_page' => 100]]]);
    }

    public function testThatTheCursorIsDisabledByDefault(): void
    {
        $config = $this->process(['db_driver' => 'orm', 'pagination_managers' => ['article' => ['db_driver' => 'orm']]]);

        $this->assertSame(['enabled' => false, 'tie_breaker' => 'id'], $config['pagination_managers']['article']['cursor']);
    }

    private function process(array $config): array
    {
        return (new Processor())->processConfiguration(new Configuration(), [$config]);
    }
}
