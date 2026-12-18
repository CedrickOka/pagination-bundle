<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Pagination;

use Oka\PaginationBundle\Event\PageEvent;
use Oka\PaginationBundle\Exception\PaginationException;
use Oka\PaginationBundle\Exception\SortAttributeNotAvailableException;
use Oka\PaginationBundle\OkaPaginationEvents;
use Oka\PaginationBundle\Pagination\FilterExpression\FilterExpressionHandler;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * @author Cedrick Oka Baidai <okacedrick@gmail.com>
 */
class PaginationManager
{
    private $registryLocator;
    private $configurations;
    private $filterHandler;
    private $dispatcher;
    private $cursorEncoder;

    public function __construct(ServiceLocator $registryLocator, ConfigurationBag $configurations, FilterExpressionHandler $filterHandler, EventDispatcherInterface $dispatcher, ?CursorEncoder $cursorEncoder = null)
    {
        $this->registryLocator = $registryLocator;
        $this->configurations = $configurations;
        $this->filterHandler = $filterHandler;
        $this->dispatcher = $dispatcher;
        $this->cursorEncoder = $cursorEncoder;
    }

    public function getConfiguration(string $managerName): Configuration
    {
        if (true === $this->configurations->has($managerName)) {
            return $this->configurations->get($managerName);
        }

        if (true === class_exists($managerName)) {
            return $this->configurations->getDefaults();
        }

        throw new \InvalidArgumentException(sprintf('The "%s" configuration name is not attached to a pagination manager.', $managerName));
    }

    public function paginate(string $managerName, Request $request, array $criteria = [], array $orderBy = [], bool $strictMode = true): Page
    {
        $configuration = $this->getConfiguration($managerName);
        $query = $this->createInternalQuery($managerName, $configuration, $request, $criteria, $orderBy, $strictMode);
        $page = $query->execute();

        $this->dispatcher->dispatch(new PageEvent($managerName, $configuration, $page), OkaPaginationEvents::PAGE);

        return $page;
    }

    public function createQuery(string $managerName, Request $request, array $criteria = [], array $orderBy = [], bool $strictMode = true): Query
    {
        return $this->createInternalQuery($managerName, $this->getConfiguration($managerName), $request, $criteria, $orderBy, $strictMode);
    }

    public function createCursorQuery(string $managerName, Request $request, array $criteria = [], array $orderBy = []): CursorQuery
    {
        $configuration = $this->getConfiguration($managerName);
        $queryMappings = $configuration->getQueryMappings();

        if (null === $this->cursorEncoder || false === $configuration->isCursorEnabled()) {
            throw new \LogicException(sprintf('The cursor pagination is not enabled for the "%s" pagination manager.', $managerName));
        }

        if (true === $request->query->has($queryMappings['page'])) {
            throw new PaginationException(sprintf('The "%s" and "%s" query parameters cannot be combined.', $queryMappings['page'], $queryMappings['cursor']));
        }

        [$criteria, $orderBy] = $this->resolveCriteriaAndOrderBy($configuration, $request, $criteria, $orderBy);
        $cursor = $request->query->get($queryMappings['cursor']);

        $query = new CursorQuery(
            $this->getObjectManager($configuration),
            $this->filterHandler,
            $this->cursorEncoder,
            $managerName,
            $configuration->getClassName() ?? $managerName,
            $this->resolveItemPerPage($configuration, $request),
            $configuration->getFilters(),
            $configuration->getCursorTieBreaker(),
            null === $cursor || '' === $cursor ? null : (string) $cursor,
            $criteria,
            $orderBy
        );

        $query->addQueryPart('distinct', $request->query->has($queryMappings['distinct']));

        return $query;
    }

    protected function createInternalQuery(string $managerName, Configuration $configuration, Request $request, array $criteria = [], array $orderBy = [], bool $strictMode = true): Query
    {
        $queryMappings = $configuration->getQueryMappings();
        [$criteria, $orderBy] = $this->resolveCriteriaAndOrderBy($configuration, $request, $criteria, $orderBy);

        $query = new Query(
            $this->getObjectManager($configuration),
            $this->filterHandler,
            $configuration->getClassName() ?? $managerName,
            $this->resolveItemPerPage($configuration, $request),
            $configuration->getMaxPageNumber(),
            $configuration->getFilters(),
            (int) $request->query->get($queryMappings['page'], '1'),
            $criteria,
            $orderBy
        );

        $query->addQueryPart('select', $this->parseQueryToArray($request, $queryMappings['fields'], ','));
        $query->addQueryPart('distinct', $request->query->has($queryMappings['distinct']));

        return $query;
    }

    /**
     * @return array{0: array, 1: array}
     */
    protected function resolveCriteriaAndOrderBy(Configuration $configuration, Request $request, array $criteria, array $orderBy): array
    {
        $queryMappings = $configuration->getQueryMappings();
        $sort = $configuration->getSort();
        $sortAttributes = $this->parseQueryToArray($request, $queryMappings['sort'], $sort['delimiter']);
        $descAttributes = $this->parseQueryToArray($request, $queryMappings['desc'], $sort['delimiter']);

        /** @var Filter $filter */
        foreach ($configuration->getFilters() as $key => $filter) {
            if (true === $filter->isPrivate()) {
                continue;
            }

            if (true === $filter->isSearchable() && false === array_key_exists($key, $criteria)) {
                if (null !== ($value = $request->{$filter->getLocation()}->get($key))) {
                    $criteria[$key] = $value;
                }
            }

            if (false === $filter->isOrderable()) {
                continue;
            }

            $sortAssert = in_array($key, $sortAttributes);

            if (false === $sortAssert && false === isset($sort['order'][$key])) {
                continue;
            }

            if (true === $sortAssert) {
                $orderBy[$key] = true === in_array($key, $descAttributes) ? 'DESC' : 'ASC';
            } else {
                $orderBy[$key] = true === in_array($key, $descAttributes) ? 'DESC' : $sort['order'][$key];
            }

            if (false !== ($sortKey = array_search($key, $sortAttributes))) {
                unset($sortAttributes[$sortKey]);
            }
        }

        if (false === empty($sortAttributes)) {
            throw new SortAttributeNotAvailableException($sortAttributes, sprintf('Invalid request sort attributes "%s" not available.', implode(',', $sortAttributes)));
        }

        return [$criteria, $orderBy];
    }

    protected function resolveItemPerPage(Configuration $configuration, Request $request): int
    {
        $itemPerPage = (int) $request->query->get($configuration->getQueryMappings()['item_per_page'], (string) $configuration->getItemPerPage());

        if (1 > $itemPerPage) {
            throw new PaginationException(sprintf('The number of items per page must be greater than 0, "%s" given.', $itemPerPage));
        }

        $maxItemPerPage = $configuration->getMaxItemPerPage();

        return null === $maxItemPerPage ? $itemPerPage : min($itemPerPage, $maxItemPerPage);
    }

    protected function getObjectManager(Configuration $configuration): \Doctrine\Persistence\ObjectManager
    {
        /** @var \Doctrine\Persistence\ManagerRegistry $registry */
        $registry = $this->registryLocator->get($configuration->getDBDriver());

        return $registry->getManager($configuration->getObjectManagerName());
    }

    protected function parseQueryToArray(Request $request, string $key, ?string $delimiter = null, $defaultValue = null): array
    {
        $value = $request->query->get($key, $defaultValue);

        if ($value && null !== $delimiter) {
            $value = array_map(function ($value) {
                return $this->sanitizeQuery($value);
            }, explode($delimiter, $value));
        }

        return $value ?: [];
    }

    protected function sanitizeQuery(string $query): string
    {
        return trim(rawurldecode($query));
    }
}
