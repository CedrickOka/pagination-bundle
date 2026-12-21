<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\DependencyInjection;

use Oka\PaginationBundle\Pagination\Filter;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\IntegerNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeDefinition;
use Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * @author Cedrick Oka Baidai <okacedrick@gmail.com>
 */
class Configuration implements ConfigurationInterface
{
    protected static $supportedDrivers = ['orm', 'mongodb'];

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('oka_pagination');
        /** @var ArrayNodeDefinition $rootNode */
        $rootNode = $treeBuilder->getRootNode();

        $rootNode
            ->beforeNormalization()
                ->always(static function ($v) {
                    if (false === isset($v['pagination_managers']) || true === empty($v['pagination_managers'])) {
                        return $v;
                    }

                    foreach ($v['pagination_managers'] as $key => $config) {
                        if (false === isset($config['class'])) {
                            $v['pagination_managers'][$key]['class'] = $key;
                        }

                        if (true === isset($v['filters'])) {
                            $v['pagination_managers'][$key]['filters'] = array_merge($v['filters'], $config['filters'] ?? []);
                        }

                        if (true === isset($v['sort'])) {
                            $v['pagination_managers'][$key]['sort'] = array_replace_recursive($v['sort'], $config['sort'] ?? []);
                        }

                        if (true === isset($v['max_item_per_page']) && false === isset($config['max_item_per_page'])) {
                            $v['pagination_managers'][$key]['max_item_per_page'] = $v['max_item_per_page'];
                        }

                        if (true === isset($v['query_mappings'])) {
                            $v['pagination_managers'][$key]['query_mappings'] = array_merge($v['query_mappings'], $config['query_mappings'] ?? []);
                        }
                    }

                    return $v;
                })
            ->end()
            ->addDefaultsIfNotSet()
            ->validate()
                ->ifTrue(static function ($v) {
                    foreach ($v['sort']['order'] as $filterName => $direction) {
                        if (false === array_key_exists($filterName, $v['filters'])) {
                            return true;
                        }
                    }

                    return false;
                })
                ->thenInvalid('The configuration value "oka_pagination.sort.order" must only contains keys that matches to filter names.')
            ->end()
            ->validate()
                ->ifTrue(static function ($v) {
                    return array_key_exists('_defaults', $v['pagination_managers'] ?? []);
                })
                ->thenInvalid('Invalid pagination manager name, the word "_defaults" is a reserved, it cannot be used for path "oka_pagination.pagination_managers._defaults".')
            ->end()
            ->validate()
                ->ifTrue(static fn (array $v): bool => null !== $v['max_item_per_page'] && $v['item_per_page'] > $v['max_item_per_page'])
                ->thenInvalid('The configuration value "oka_pagination.item_per_page" must not exceed "oka_pagination.max_item_per_page".')
            ->end()
            ->children()
                ->append($this->getDBDriverNodeDefinition())
                ->append($this->getObjectManageNameNodeDefinition())
                ->append($this->getMaxPageNumberNodeDefinition())
                ->append($this->getItemPerPageNodeDefinition())
                ->append($this->getMaxItemPerPageNodeDefinition())
                ->append($this->getFiltersNodeDefinition())
                ->append($this->getSortNodeDefinition())
                ->append($this->getQueryMappingsNodeDefinition())
                ->append($this->getTwigNodeDefinition())

                ->arrayNode('pagination_managers')
                    ->requiresAtLeastOneElement()
                    ->validate()
                        ->ifTrue(static function ($v) {
                            foreach ($v as $key => $config) {
                                foreach ($config['sort']['order'] as $filterName => $direction) {
                                    if (false === array_key_exists($filterName, $config['filters'])) {
                                        return true;
                                    }
                                }
                            }

                            return false;
                        })
                        ->thenInvalid('The configuration value "oka_pagination.pagination_managers.*.sort.order" must only contains keys that matches to filter names %s.')
                    ->end()
                    ->validate()
                        ->ifTrue(static function (array $v): bool {
                            foreach ($v as $config) {
                                if (null !== $config['max_item_per_page'] && $config['item_per_page'] > $config['max_item_per_page']) {
                                    return true;
                                }
                            }

                            return false;
                        })
                        ->thenInvalid('The configuration value "oka_pagination.pagination_managers.*.item_per_page" must not exceed "max_item_per_page" %s.')
                    ->end()
                    ->arrayPrototype()
                        ->children()
                            ->append($this->getDBDriverNodeDefinition())
                            ->append($this->getObjectManageNameNodeDefinition())
                            ->scalarNode('class')->isRequired()->cannotBeEmpty()->end()
                            ->append($this->getMaxPageNumberNodeDefinition())
                            ->append($this->getItemPerPageNodeDefinition())
                            ->append($this->getMaxItemPerPageNodeDefinition())
                            ->append($this->getCursorNodeDefinition())
                            ->append($this->getFiltersNodeDefinition())
                            ->append($this->getRouteNodeDefinition())
                            ->append($this->getSortNodeDefinition())
                            ->append($this->getQueryMappingsNodeDefinition())
                            ->append($this->getTwigNodeDefinition())
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }

    protected function getDBDriverNodeDefinition(): NodeDefinition
    {
        $node = new ScalarNodeDefinition('db_driver');
        $node
            ->validate()
                ->ifNotInArray(self::$supportedDrivers)
                ->thenInvalid('The driver %s is not supported. Please choose one of '.json_encode(self::$supportedDrivers))
            ->end()
            ->isRequired()
            ->cannotBeEmpty()
            ->cannotBeOverwritten()
        ->end();

        return $node;
    }

    protected function getObjectManageNameNodeDefinition(): NodeDefinition
    {
        $node = new ScalarNodeDefinition('object_manager_name');
        $node
          ->defaultNull()
        ->end();

        return $node;
    }

    protected function getItemPerPageNodeDefinition(): NodeDefinition
    {
        $node = new IntegerNodeDefinition('item_per_page');
        $node
          ->min(1)
          ->defaultValue(10)
       ->end();

        return $node;
    }

    protected function getMaxItemPerPageNodeDefinition(): NodeDefinition
    {
        $node = new IntegerNodeDefinition('max_item_per_page');
        $node
          ->min(1)
          ->defaultNull()
       ->end();

        return $node;
    }

    protected function getCursorNodeDefinition(): NodeDefinition
    {
        $node = new ArrayNodeDefinition('cursor');
        $node
            ->canBeEnabled()
            ->children()
                ->scalarNode('tie_breaker')->cannotBeEmpty()->defaultValue('id')->end()
            ->end();

        return $node;
    }

    protected function getMaxPageNumberNodeDefinition(): NodeDefinition
    {
        $node = new IntegerNodeDefinition('max_page_number');
        $node
          ->min(1)
          ->defaultValue(400)
       ->end();

        return $node;
    }

    protected function getFiltersNodeDefinition(): NodeDefinition
    {
        $supportedTypes = ['array', 'boolean', 'bool', 'datetime', 'double', 'enum', 'float', 'int', 'integer', 'object', 'real', 'string'];

        $node = new ArrayNodeDefinition('filters');
        $node
            ->beforeNormalization()
                ->always(static function ($v) {
                    if (true === empty($v)) {
                        return $v;
                    }

                    foreach ($v as $key => $config) {
                        if (false === isset($config['property_name'])) {
                            $v[$key]['property_name'] = $key;
                        }
                    }

                    return $v;
                })
            ->end()
            ->treatNullLike([])
            ->useAttributeAsKey('name')
            ->arrayPrototype()
                ->validate()
                    ->ifTrue(static fn (array $v): bool => 'enum' === $v['cast_type'] && (null === $v['enum_class'] || false === is_subclass_of($v['enum_class'], \BackedEnum::class)))
                    ->thenInvalid('A filter with the "enum" cast type requires an "enum_class" option naming a backed enum %s.')
                ->end()
                ->children()
                    ->enumNode('location')
                        ->cannotBeEmpty()
                        ->values(Filter::LOCATIONS)
                        ->defaultValue('query')
                    ->end()

                    ->scalarNode('property_name')->isRequired()->cannotBeEmpty()->end()

                    ->scalarNode('cast_type')
                        ->defaultValue('string')
                        ->validate()
                            ->ifNotInArray($supportedTypes)
                            ->thenInvalid('The type %s is not supported. Please choose one of '.json_encode($supportedTypes))
                        ->end()
                    ->end()

                    ->scalarNode('enum_class')->defaultNull()->end()

                    ->booleanNode('searchable')->defaultTrue()->end()
                    ->booleanNode('orderable')->defaultTrue()->end()
                    ->booleanNode('private')->defaultFalse()->end()
                ->end()
            ->end();

        return $node;
    }

    protected function getSortNodeDefinition(): NodeDefinition
    {
        $node = new ArrayNodeDefinition('sort');
        $node
            ->addDefaultsIfNotSet()
            ->treatNullLike([])
            ->children()
                ->scalarNode('delimiter')->defaultValue(',')->end()

                ->arrayNode('order')
                    ->treatNullLike([])
                    ->enumPrototype()
                        ->values(['asc', 'desc', 'ASC', 'DESC'])
                        ->defaultValue('asc')
                    ->end()
                ->end()
            ->end();

        return $node;
    }

    protected function getRouteNodeDefinition(): NodeDefinition
    {
        $node = new ArrayNodeDefinition('route');
        $node
            ->addDefaultsIfNotSet()
            ->canBeEnabled()
            ->fixXmlConfig('default')
            ->fixXmlConfig('requirement')
            ->fixXmlConfig('option')
            ->fixXmlConfig('scheme')
            ->fixXmlConfig('method')
            ->children()
                ->scalarNode('path')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('host')->defaultValue('')->end()

                ->arrayNode('defaults')
                    ->treatNullLike([])
                    ->scalarPrototype()
                        ->cannotBeEmpty()
                    ->end()
                ->end()

                ->arrayNode('requirements')
                    ->treatNullLike([])
                    ->scalarPrototype()
                        ->cannotBeEmpty()
                    ->end()
                ->end()

                ->arrayNode('options')
                    ->treatNullLike([])
                    ->scalarPrototype()
                        ->cannotBeEmpty()
                    ->end()
                ->end()

                ->arrayNode('schemes')
                    ->treatNullLike([])
                    ->scalarPrototype()
                        ->cannotBeEmpty()
                    ->end()
                ->end()

                ->arrayNode('methods')
                    ->treatNullLike([])
                    ->scalarPrototype()
                        ->cannotBeEmpty()
                    ->end()
                ->end()

                ->scalarNode('condition')->defaultValue('')->end()
            ->end();

        return $node;
    }

    protected function getQueryMappingsNodeDefinition(): NodeDefinition
    {
        $node = new ArrayNodeDefinition('query_mappings');
        $node
            ->addDefaultsIfNotSet()
            ->children()
                ->scalarNode('page')->cannotBeEmpty()->defaultValue('page')->end()
                ->scalarNode('item_per_page')->cannotBeEmpty()->defaultValue('item_per_page')->end()
                ->scalarNode('sort')->cannotBeEmpty()->defaultValue('sort')->end()
                ->scalarNode('desc')->cannotBeEmpty()->defaultValue('desc')->end()
                ->scalarNode('fields')->cannotBeEmpty()->defaultValue('fields')->end()
                ->scalarNode('distinct')->cannotBeEmpty()->defaultValue('distinct')->end()
                ->scalarNode('cursor')->cannotBeEmpty()->defaultValue('cursor')->end()
            ->end();

        return $node;
    }

    protected function getTwigNodeDefinition(): NodeDefinition
    {
        $node = new ArrayNodeDefinition('twig');
        $node
            ->addDefaultsIfNotSet()
            ->canBeEnabled()
            ->children()
                ->scalarNode('template')
                    ->cannotBeEmpty()
                    ->defaultValue('@OkaPagination/widget/pagination.html.twig')
                ->end()
            ->end();

        return $node;
    }
}
