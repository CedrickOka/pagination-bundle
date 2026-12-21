<?php

declare(strict_types=1);

namespace Oka\PaginationBundle\Tests\Fixtures;

/**
 * @author Ernest KOUASSI <ernestkouassi02@gmail.com>
 */
enum ArticleStatus: string
{
    case DRAFT = 'draft';
    case PUBLISHED = 'published';
}
