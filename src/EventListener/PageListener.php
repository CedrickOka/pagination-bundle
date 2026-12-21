<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\EventListener;

use Oka\PaginationBundle\Event\PageEvent;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Environment;

/**
 * @author Cedrick Oka Baidai <okacedrick@gmail.com>
 */
class PageListener implements ResetInterface
{
    public function __construct(private Environment $twig)
    {
    }

    public function onPage(PageEvent $event): void
    {
        $configuration = $event->getConfiguration();

        if (false === $configuration->getTwig()['enabled']) {
            return;
        }

        $globals = $this->twig->getGlobals()['oka_pagination'] ?? ['pages' => []];
        $globals['current_manager_name'] = $event->getManagerName();
        $globals['pages'][$event->getManagerName()] = $event->getPage();

        $this->twig->addGlobal('oka_pagination', $globals);
    }

    public function reset(): void
    {
        $this->twig->addGlobal('oka_pagination', ['pages' => []]);
    }
}
