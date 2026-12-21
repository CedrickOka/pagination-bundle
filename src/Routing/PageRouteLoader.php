<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Routing;

use Oka\PaginationBundle\Pagination\Configuration;
use Oka\PaginationBundle\Pagination\ConfigurationBag;
use Symfony\Bundle\FrameworkBundle\Routing\RouteLoaderInterface;
use Symfony\Component\Routing\RouteCollection;

/**
 * @author Cedrick Oka Baidai <okacedrick@gmail.com>
 */
class PageRouteLoader implements RouteLoaderInterface
{
    private $configurations;

    public function __construct(ConfigurationBag $configurations)
    {
        $this->configurations = $configurations;
    }

    public function __invoke(): RouteCollection
    {
        $routes = new RouteCollection();

        /** @var Configuration $configuration */
        foreach ($this->configurations->all() as $key => $configuration) {
            if (null === ($route = $configuration->getRoute())) {
                continue;
            }

            $routes->add(sprintf('oka_pagination_%s_list', $this->underscore($key)), $route);
        }

        return $routes;
    }

    private function underscore(string $string): string
    {
        $string = preg_replace('/(?<=[a-z])([A-Z])/', '_$1', $string);

        return strtolower($string);
    }
}
