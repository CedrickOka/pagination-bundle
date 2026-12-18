Cursor pagination
=================

Cursor (keyset) pagination reads the page that follows the last item of the previous page, instead of skipping a
number of rows. Its cost does not grow with the depth of the page, it never runs a `COUNT` query, and an item created
or deleted between two requests neither repeats nor skips another item.

It is opt-in, per pagination manager. The page-number pagination (`paginate()`, `createQuery()`) is unchanged.

Configuration
-------------

```yaml
oka_pagination:
    pagination_managers:
        article:
            db_driver: orm
            class: App\Entity\Article
            item_per_page: 10
            max_item_per_page: 100       # A larger `item_per_page` query value is lowered to this one. No limit by default.
            cursor:
                enabled: true
                tie_breaker: id          # Unique, non-nullable field added last to the sort. Defaults to `id`.
            filters:
                ownerId:
                    property_name: owner
                    private: true
                status:
                    cast_type: string
                createdAt:
                    cast_type: datetime
            sort:
                order:
                    createdAt: desc
            query_mappings:
                cursor: cursor           # The cursor query parameter name. Defaults to `cursor`.
```

With MongoDB, the tie-breaker must be the document identifier. With the ORM, it may also be a field mapped with
`unique: true`.

Usage
-----

```php
use Oka\PaginationBundle\Exception\PaginationException;
use Oka\PaginationBundle\Pagination\PaginationManager;

public function list(Request $request, PaginationManager $pm): Response
{
    $query = $pm->createCursorQuery(
        managerName: 'article',
        request: $request,
        criteria: ['ownerId' => $ownerId],
    );

    try {
        $page = $query->execute();
    } catch (PaginationException $exception) {
        throw new BadRequestHttpException($exception->getMessage(), $exception);
    }

    return $this->json($page->toArray(), null === $query->getCursor() ? 200 : 206);
}
```

`CursorPage::toArray()` returns:

| Key | Content |
|---|---|
| `itemPerPage` | Number of items requested, after the `max_item_per_page` limit |
| `filters` | Filters applied, without the private ones |
| `orderBy` | Sort used: property name => `ASC` or `DESC`, ending with the tie-breaker |
| `nextCursor` | Cursor of the next page, `null` on the last page |
| `hasNext` | Whether a next page exists |
| `items` | Items of the page |
| `metadata` | Free data set with `setMetadata()` |

The client sends `nextCursor` back as the `cursor` query parameter, with the same filters and the same sort:

```
GET /articles?status=published&item_per_page=20
GET /articles?status=published&item_per_page=20&cursor=eyJ2IjoxLC...
```

Rules
-----

- The cursor is signed with `kernel.secret`. A cursor that has been altered, or that was issued for another pagination
  manager or another sort, is refused with an `InvalidCursorException`.
- With the ORM, sorting is only allowed on non-nullable fields: a nullable field, an association or an unmapped field is
  refused with a `SortAttributeNotAvailableException`. With MongoDB, a null or missing value is sorted before any other
  value, as MongoDB does.
- The `page` and `cursor` query parameters cannot be combined.
- All these errors extend `PaginationException`: convert it to a `400` response.
- The query is fast only with an index matching the filters and the sort, for example
  `(owner_id, created_at, id)` for the configuration above.
- There is no previous cursor: a client that goes back keeps the cursors it has already received.
