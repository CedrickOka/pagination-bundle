<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Pagination;

use Symfony\Component\Routing\Route;

/**
 * @author Cedrick Oka Baidai <okacedrick@gmail.com>
 */
final class ConfigurationBagConfigurator
{
    private $paginationManagers;

    public function __construct(array $paginationManagers)
    {
        $this->paginationManagers = $paginationManagers;
    }

    public function __invoke(ConfigurationBag $configurations)
    {
        foreach ($this->paginationManagers as $key => $manager) {
            $configurations->set($key, new Configuration(
                $manager['db_driver'],
                $manager['item_per_page'],
                $manager['max_page_number'],
                $manager['sort'],
                $manager['query_mappings'],
                $this->createFilterBag($manager['filters']),
                $manager['object_manager_name'],
                $manager['class'] ?? null,
                true === isset($manager['route']) && true === $manager['route']['enabled'] ?
                    new Route(
                        $manager['route']['path'],
                        $manager['route']['defaults'],
                        $manager['route']['requirements'],
                        $manager['route']['options'],
                        $manager['route']['host'],
                        $manager['route']['schemes'],
                        $manager['route']['methods'],
                        $manager['route']['condition']
                    ) : null,
                $manager['twig'],
                $manager['max_item_per_page'],
                $manager['cursor'] ?? ['enabled' => false, 'tie_breaker' => 'id']
            ));
        }
    }

    private function createFilterBag(array $filters): FilterBag
    {
        $bag = new FilterBag();

        foreach ($filters as $key => $filter) {
            $castType = 'enum' === $filter['cast_type'] ? $filter['enum_class'] : $filter['cast_type'];
            $bag->set($key, new Filter($filter['location'], $filter['property_name'], $castType, $filter['searchable'], $filter['orderable'], $filter['private']));
        }

        return $bag;
    }
}
