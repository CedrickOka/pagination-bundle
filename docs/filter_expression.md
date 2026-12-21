# **Filter Expression**

A filter value sent in the request is compared for equality, unless it matches one of the expressions below.

| Expression | Example | ORM | MongoDB |
|---|---|---|---|
| `eq(value)` | `?status=eq(draft)` | `= value` | equals |
| `neq(value)` | `?status=neq(draft)` | `<> value` | not equals |
| `like(pattern)` | `?name=like(acme%)` | `LIKE pattern` | case-insensitive regular expression |
| `notLike(pattern)` | `?name=notLike(%test%)` | `NOT LIKE pattern` | negated case-insensitive regular expression |
| `isNull()` | `?archivedAt=isNull()` | `IS NULL` | null or missing |
| `isNotNull()` | `?archivedAt=isNotNull()` | `IS NOT NULL` | not null |
| `in(a,b,c)` | `?status=in(draft,sent)` | `IN (a, b, c)` | `$in` |
| `range[a,b]` | `?amount=range[100,500[` | `[` and `]` give an inclusive or exclusive bound, an empty bound is open | same |
| `rLike(pattern,flags)` | `?name=rLike(^acme,i)` | MySQL `REGEXP_LIKE`, see below | not available |

On MongoDB, `like()` and `notLike()` translate `%` and `_` to a regular expression; every other character of the
pattern is matched literally.

`rLike()`
---------

`rLike()` runs the MySQL `REGEXP_LIKE` function. The flags (`c`, `i`, `m`, `n`, `u`) are optional, but the comma is
required: `rLike(^acme,)`. The pattern and the flags are passed as query parameters.

The DQL function must be registered by the application, otherwise `rLike()` is refused with a
`BadFilterExpressionException`:

```yaml
# config/packages/doctrine.yaml
doctrine:
    orm:
        dql:
            string_functions:
                REGEXP_LIKE: Oka\PaginationBundle\Doctrine\Query\Functions\MySQL\RegexpLike
```
