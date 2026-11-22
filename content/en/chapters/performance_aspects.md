---
route: performance_aspects
path: /en/read-models-and-performance
title: Read Models, Projections, and Performance
page_title: "Read Models, Projections, and Performance | DDD Symfony"
meta_description: "Read models, projections, and performance in DDD with Symfony and Doctrine: the N+1 problem, aggregate boundaries, projections via CQRS, snapshots, and read model caching."
meta_keywords: "DDD performance, Doctrine ORM optimization, N+1 problem, lazy loading, JOIN FETCH, DQL, CQRS read model, UUID ULID, Doctrine Identity Map, Unit of Work, batch processing, Symfony Cache, Blackfire profiling, aggregate boundaries"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-09-29
breadcrumb_name: Read Models and Performance
schema_type: TechArticle
schema_headline: "Read Models, Projections, and Performance"
chapter_number: "16"
category: Patterns
deck: "Read models, projections, and performance of a DDD application on Symfony and Doctrine ORM: N+1 queries, the impact of aggregate boundaries, building projections, snapshots, and read model caching."
reading_time: 38
difficulty: 4
github_examples: null
---

## 16.01 Performance in the context of DDD {#uvodem}

The reputation of DDD as slow rests on anecdotes rather than measurements. Performance problems
come from poor implementation: aggregates that are too large, ill-suited lazy loading,
a missing read model. A domain model does not rule out a fast application.

:::callout{type="note"}
### DDD vs. performance: myths and reality

- **Myth:** DDD is always slower than an anemic domain model. **Reality:** Domain classes are plain PHP objects and add no extra runtime overhead. The overhead comes from persistence: how much data gets loaded and in how many queries. That can be tuned independently of the shape of the model.
- **Myth:** Aggregates cause needless JOIN operations. **Reality:** Superfluous JOINs come from a badly drawn boundary, not from the aggregate as a pattern. A root that is too wide pulls data from the database that the caller will not use.
- **Myth:** Doctrine ORM is slow for DDD. **Reality:** Doctrine offers DQL, native queries, extra lazy loading, query cache, and result cache. The bottleneck usually lies not in the ORM but in the way the application uses it.
:::

Performance becomes critical in three scenarios: in applications with **dozens of interconnected
aggregates**, in **large aggregates** with collections of thousands of items, and in systems with a high
read frequency. The last group also needs response times in the tens of milliseconds.

:::callout{type="warn"}
### The golden rule of optimization

**Never optimize blindly.** Premature optimization leads to needlessly complex
code that solves nonexistent problems. Profile first, find the real bottleneck, and only then optimize.
Donald Knuth put it this way: *“We should forget about small efficiencies, say about 97% of
the time: premature optimization is the root of all evil. Yet we should not pass up our
opportunities in that critical 3%.”* It usually gets shortened to the middle sentence, which loses
both the condition and the point. Knuth does not forbid optimization; he marks out where it makes sense.
[[1]](https://dl.acm.org/doi/10.1145/356635.356640)
:::

The chapter has two halves that must not be confused. Sections 16.02 (except keyset paging), 16.03, 16.06, and 16.08 deal
with the **write side**: the aggregate, the Unit of Work, and batch writes. The limit there is consistency,
so no optimization may break an invariant. Sections 16.04, 16.07, and part of 16.09 belong to the
**read side**: the query, the projection, the cache, and the replica. Nobody holds an invariant there, so the data
may be denormalized, duplicated, and even returned stale. Sections 16.05 and 16.10 concern both sides. Advice that holds on one side often does harm on the other.

## 16.02 The N+1 problem and lazy loading in Doctrine {#n-plus-1-problem}

N+1 is the typical anti-pattern of any ORM without an explicitly chosen fetch strategy. The application runs
one query for a list of entities and then loads the associated data for each of them separately –
N+1 SQL statements in total instead of one or two.

:::callout{type="note"}
### Exact definition of the N+1 problem

When the application loads N `Order` aggregates and each one contains an `OrderItem` collection
mapped as a lazy association, Doctrine defers loading the items until the first access.
Iterating over all orders and accessing their items causes N separate SELECT queries
against the `order_items` table, one for each order.
:::

:::callout{type="pattern"}
### Example: code that causes the N+1 problem

:::code{language="php" filename="snippet.php"}
<?php
// This code causes the N+1 problem!
// 1 query: SELECT * FROM orders
$orders = $this->orderRepository->findAll();

foreach ($orders as $order) {
    // Each iteration causes 1 SELECT from order_items - N more queries in total.
    // The items() getter is added by the Outbox Pattern chapter
    // (/outbox-pattern#order-aggregate-heading); the canonical Order from
    // Aggregate Design does not have it.
    foreach ($order->items() as $item) {
        echo $item->productId->value . ': ' . $item->quantity;
    }
}
:::
:::

For collections (OneToMany, ManyToMany), Doctrine uses **lazy loading** by default:
the collection stays uninitialized until code accesses it for the first time.
When the code never uses the collection, that is an advantage. When iterating over many aggregates,
however, it produces the N+1 problem described above.

### Solution 1: EXTRA_LAZY collections

Doctrine offers the `EXTRA_LAZY` strategy for collections. Standard lazy loading loads the whole
collection on first access. EXTRA_LAZY instead handles `count()`, `contains()`,
or `slice()` with direct SQL queries and never loads the collection into memory.

:::callout{type="pattern"}
### EXTRA_LAZY configuration in PHP attributes (Doctrine)

*`#[ORM\Entity]` attributes directly on the aggregate are the default choice in this book (see [the mapping choice](/implementace-v-symfony#mapping-volba-heading)). For a pure DDD variant there is the [Persisted Object Pattern](/implementace-v-symfony#persisted-object-pattern), that is, a separate persistence model and a mapper.*

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (excerpt: collection mapping)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\SharedKernel\Domain\AggregateRoot;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

// Excerpt of the canonical Order from the Aggregate Design chapter (07.08); only
// fetch: 'EXTRA_LAZY' and the countItems() method are new. State, version, and factories stay.
#[ORM\Entity]
#[ORM\Table(name: 'orders')]
final class Order extends AggregateRoot
{
    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(
        mappedBy: 'order',
        targetEntity: OrderItem::class,
        fetch: 'EXTRA_LAZY',
        cascade: ['persist', 'remove'],
        orphanRemoval: true,
    )]
    private Collection $items;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'order_id')]
        public readonly OrderId $id,

        #[ORM\Column(type: 'customer_id')]
        public readonly CustomerId $customerId,
    ) {
        $this->items = new ArrayCollection();
    }

    public function countItems(): int
    {
        // With EXTRA_LAZY this runs SELECT COUNT(*) - without loading all the items
        return $this->items->count();
    }
}
:::
:::

### Solution 2: Fetch join in DQL for eager loading

When it is clear up front that the code will iterate over collections, a fetch join in DQL is more efficient:
the alias of the joined association is added to the SELECT clause (`SELECT o, i`). Doctrine then loads
the aggregate including the associated objects in a single SQL query with a LEFT JOIN or INNER JOIN.

:::callout{type="pattern"}
### Example: fetch join in DQL and the Query Builder

:::code{language="php" filename="src/Ordering/Infrastructure/Repository/OrderQueryRepository.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Repository;

use App\Ordering\Domain\Model\Order;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Batch reading of whole aggregates: export, bulk recalculation, data migration.
 * This class deliberately does not implement the `OrderRepository` interface from
 * [DDD Building Blocks](/zakladni-koncepty#repositories): the domain
 * repository loads an aggregate by identity, and batch selections do not belong
 * in it. Screens do not hydrate entities at all; lists
 * and detail pages read DTOs from the read model (16.04).
 */
final class OrderQueryRepository
{
    public function __construct(
        private EntityManagerInterface $em
    ) {}

    /**
     * Loads orders including their items in a single SQL query (fetch join).
     * Suitable for iteration and export - eliminates the N+1 problem.
     *
     * @return Order[]
     */
    public function findAllWithItems(): array
    {
        // Fetch join: alias i is in SELECT, Doctrine hydrates the collection in one query.
        // LEFT, not INNER: an inner join would drop orders without items from the list.
        return $this->em->createQuery(
            'SELECT o, i
             FROM App\Ordering\Domain\Model\Order o
             LEFT JOIN o.items i
             WHERE o.status = :status'
        )
            ->setParameter('status', 'confirmed')
            ->getResult();
    }

    /**
     * Alternative via the Query Builder with addSelect().
     *
     * The fetch join cannot go further than the items: OrderItem carries only a ProductId
     * (a value object via the custom product_id type), not an association
     * to Product. Aggregates reference each other by ID, so DQL cannot pull in
     * the product name; that belongs in the read model (see 16.04).
     *
     * @return Order[]
     */
    public function findRecentWithItems(): array
    {
        return $this->em->createQueryBuilder()
            ->select('o')
            ->addSelect('i')          // eager load of the items
            ->from(Order::class, 'o')
            ->leftJoin('o.items', 'i')
            // placedAt is set only by confirm(); a Draft has NULL and drops out of the selection.
            ->where('o.placedAt > :since')
            ->setParameter('since', new \DateTimeImmutable('-30 days'))
            ->orderBy('o.placedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
:::
:::

When a fetch join is combined with pagination (`setMaxResults()`, `setFirstResult()`),
Doctrine prints no warning. LIMIT applies to the rows of the SQL result, in which
the root entity repeats because of the join. Hydration then silently returns fewer entities or truncated collections.
The solution is `Doctrine\ORM\Tools\Pagination\Paginator`, which first selects the identifiers
of the root entities for the given page and only then loads the data for them, or native SQL
with custom result mapping.

`Paginator` has its price, though. By default it issues three queries: a `COUNT` with `DISTINCT`,
a subquery with the root entity identifiers for the given page, and a final `WHERE IN`.
The constructor parameter `$fetchJoinCollection: false` cuts that to two and is appropriate where
the query joins only to-one associations. The `DISTINCT` in the count query can be suppressed with the
`Paginator::HINT_ENABLE_DISTINCT` hint. The constant belongs to the `Paginator` class, not to `Query`.
Aggregate functions in SELECT behave unpredictably with `fetchJoinCollection: true`;
for a query with `SUM()` or `COUNT()`, writing a custom count query is the better option.

### Solution 3: batched eager fetch {#eager-fetch-batch-heading}

For a collection mapped as `fetch: 'EAGER'`, Doctrine does not issue a JOIN. It loads a OneToMany collection
with a second query that serves several root entities at once. The batch size defaults to 100
and is set by `Configuration::setEagerFetchBatchSize(int $batchSize = 100)`. N+1 queries
thus become `N/100 + 1`, and the mechanism works even without explicit configuration.
Batching does not apply to ManyToMany: an eager ManyToMany collection costs one query per parent,
so N+1 remains. The same holds for OneToMany with `indexBy` or with a composite foreign key.

The catch: `EAGER` in the mapping applies globally, even to queries that do not
need the association at all. The ORM documentation therefore recommends solving N+1 primarily with a fetch join in DQL.
Eager mapping remains the last resort for associations that are loaded practically always.

### Deep pagination and keyset paging {#keyset-paging-heading}

The database does not skip the rows before `OFFSET`; it has to walk through them and discard them. On the first
page this is unmeasurable; on page five thousand the same query is an order of magnitude slower. The second
problem is drift: a record is added between two requests, the list shifts, and the reader sees
an item on the next page that they have already read.

Keyset paging (the seek method) uses the values of the last item of the previous page as a predicate
instead of an offset. The condition must contain the entire `ORDER BY` including a unique column; otherwise
records with an identical timestamp get lost at the page boundary.

:::callout{type="pattern"}
### Example: keyset paging over a read model table

:::code{language="sql" filename="doc/keyset-paging.sql"}
-- The order_dashboard table from the CQRS chapter
-- First page
SELECT order_id, placed_at, total_amount
FROM order_dashboard
ORDER BY placed_at DESC, order_id DESC
LIMIT 20;

-- Next page: the key of the last item of the previous page
SELECT order_id, placed_at, total_amount
FROM order_dashboard
WHERE (placed_at, order_id) < (:lastPlacedAt, :lastOrderId)
ORDER BY placed_at DESC, order_id DESC
LIMIT 20;

-- The index must cover the entire ORDER BY, otherwise the database sorts in memory
CREATE INDEX idx_dashboard_feed
    ON order_dashboard (placed_at DESC, order_id DESC);
:::
:::

The read model has its own table, so the index is designed directly for the query that reads it, not for
the domain schema. On the write side, by contrast, indexes mainly serve to look up an aggregate
by identity. The price of keyset paging is losing the jump to an arbitrary page:
the seek method can do “next” and “previous,” not “page 137.”

:::callout{type="note"}
### Lazy loading in PHP 8.4 and Doctrine ORM 3 {#lazy-objects-heading}

Lazy initialization is no longer a matter of generated proxy classes. PHP 8.4 added lazy
objects directly to the language (`ReflectionClass::newLazyGhost()`, `newLazyProxy()`,
`ReflectionProperty::skipLazyInitialization()`), and DoctrineBundle 3 has them permanently enabled.
For domain code this has one visible consequence: a native lazy object does not extend the entity,
so a mapped entity may be `final`. The behavior of `EXTRA_LAZY` and of the fetch join does not change –
this is about how the instance comes into being, not about the collection loading strategy.
:::

## 16.03 Aggregates and performance: getting the boundaries right {#agregat-hranice}

An aggregate holds a consistency boundary: invariants apply within a single aggregate.
A boundary drawn too wide means the aggregate pulls an extensive object graph
from the database, even when the operation needs only a small part of the data.

:::callout{type="note"}
### Symptoms of an oversized aggregate

- Loading the aggregate takes disproportionately long, even when the operation needs only its root.
- Collections of associated entities contain hundreds or thousands of records.
- ORM lazy loading causes N+1 in other parts of the system.
- Different use cases need different subsets of the aggregate's data.
:::

:::callout{type="pattern"}
### Example: when a large aggregate really hurts

:::code{language="php" filename="snippet.php"}
<?php
// get() calls Doctrine find(), which by itself does not load the items - the collection is lazy and stays
// uninitialized. The cost arrives only when anyone touches it:
// one SELECT with 1000 rows and a sudden jump in memory. For an order
// header that is needless work, and even a template can trigger it.

$order = $this->orders->get($orderId);

echo $order->id->value;
echo $order->placedAt?->format('d.m.Y'); // a Draft has no placedAt yet
echo $order->customerId->value; // aggregates reference each other by ID, not by object

// This is the expensive line, not get() above: totalAmount() sums
// the items, so Doctrine loads the collection right now.
echo $order->totalAmount()->amountInCents;
:::
:::

### Solution: splitting the aggregate and specialized repository methods

The first step is to review whether `OrderItem` really has to be part of
the `Order` aggregate, or whether it is a separate aggregate with a reference to `OrderId`.
The invariant decides. If the order holds no rule across the whole collection
(a limit on the number of items, a minimum cart value), the collection has no business being in the aggregate.
Moving it out is then a design fix, not a performance trick.

Performance can enter the decision in two ways. As a **signal** of a badly drawn boundary, it is
a legitimate prompt: slow loading points to a collection that was never part of an invariant.
As a **reason** to break an invariant, however, it does not hold up. The answer there remains a read model,
not moving the rule outside the aggregate. Aggregate size is analyzed in detail in the
[Aggregate size and its consequences](/navrh-agregatu#aggregate-size) section.

:::callout{type="pattern"}
### Example: specialized repository methods for different contexts

:::code{language="php" filename="src/Ordering/Infrastructure/Repository/DoctrineOrderRepository.php (excerpt: get() and getWithItems())"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Repository;

use App\Ordering\Domain\Exception\OrderNotFoundException;
use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\ValueObject\OrderId;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineOrderRepository
{
    public function __construct(
        private EntityManagerInterface $em
    ) {}

    /**
     * Canonical get(): does not load the items, the items collection stays lazy.
     * Enough for commands that do not touch the items. An order list
     * for a screen does not belong here; that reads the read model (16.04).
     */
    public function get(OrderId $id): Order
    {
        // find() receives an OrderId, not a string: the custom order_id type
        // converts only the value object to SQL and rejects a string.
        return $this->em->find(Order::class, $id)
            ?? throw OrderNotFoundException::withId($id);
    }

    /**
     * The order including its items in one query (fetch join) - for commands
     * that work with the whole collection, such as adding an item.
     */
    public function getWithItems(OrderId $id): Order
    {
        return $this->em->createQuery(
            'SELECT o, i FROM App\Ordering\Domain\Model\Order o
             LEFT JOIN o.items i
             WHERE o.id = :id'
        )
            ->setParameter('id', $id, 'order_id')
            ->getOneOrNullResult()
            ?? throw OrderNotFoundException::withId($id);
    }
}
:::
:::

**The aggregate boundary follows domain invariants**; performance requirements are handled
elsewhere. Evans and Vernon both draw it the same way, through the rule that must hold
in one transaction. When performance pushes against the domain model, the answer is a read model
(see the next section), not a violation of domain integrity.

## 16.04 Read model optimization (CQRS) {#read-model-optimalizace}

Separating the write side (operations through aggregates) from the read side (queries for presentation) is the strongest
lever against performance problems in DDD. The read side needs no domain objects and returns
the data structure for the UI or API client directly.

It is also the lever with the highest cost. Martin Fowler writes about CQRS that *“for most systems CQRS
adds risky complexity.”* He describes the cases he has seen as a source of trouble rather than
a rescue. He recommends applying it to an individual Bounded Context, never across the board
[[2]](https://martinfowler.com/bliki/CQRS.html). The complete list of trade-offs is in the
[Challenges and limitations of CQRS](/cqrs#challenges) section. Before a query ends up in a separate read model,
it pays to go through the cheaper steps.

:::callout{type="note"}
### Escalation ladder before reaching for a projection {#eskalace-heading}

1. **An index for the query.** The cheapest intervention, no code change. `EXPLAIN ANALYZE` tells you whether one is missing.
2. **A query outside the ORM.** DBAL returns arrays instead of hydrated entities; the Identity Map and dirty checking drop away.
3. **Read replica.** Reads go to a replica, writes stay on the primary. The model does not change; replication lag is added.
4. **Reporting database.** Fowler's older pattern [[3]](https://martinfowler.com/bliki/ReportingDatabase.html): a copy of operational data rearranged for queries. It does not need to be normalized, because it is only read.
5. **Materialized view.** In PostgreSQL, a stored query result refreshed with the `REFRESH MATERIALIZED VIEW` command. The `CONCURRENTLY` variant does not block reads but requires a unique index on the view.
6. **Asynchronous projection.** A dedicated table filled by events. The greatest freedom in the shape of the data, the highest operational cost: rebuilds, idempotence, lag measurement.
:::

:::callout{type="note"}
### Read model principles in CQRS

- Query handlers **do not use domain repositories**. They access the database directly via DQL or native SQL.
- The result is a **DTO (Data Transfer Object)** or a plain PHP array, never a domain object.
- The read model can be **denormalized**, with data already prepared for a specific view.
- The read side can be **cached independently** without endangering domain consistency.
:::

:::callout{type="pattern"}
### Example: QueryHandler returning a DTO via DQL

:::code{language="php" filename="src/Ordering/Application/Query/OrderSummaryDTO.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Query;

use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\OrderStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

// DTO and handler in one file are a condensation for the example - PSR-4 requires separate files.

final class OrderSummaryDTO
{
    public function __construct(
        // DQL NEW passes what is mapped: id and customerId arrive via the custom
        // order_id and customer_id types as value objects, status
        // as an enum. `string` would end in a TypeError here - and whoever
        // maps them as a plain string splits the read side apart
        // from the value objects of DDD Building Blocks.
        public readonly OrderId $id,
        public readonly CustomerId $customerId,
        public readonly OrderStatus $status,
        public readonly int $itemCount,
        // Sum of the items from the query. The aggregate has no mapped totalAmount field;
        // totalAmount() is a method - and it would load the collection for every row.
        // The DTO carries no currency: Money lives on the items, and from an aggregate function
        // it would arrive as a string that the Currency enum rejects. The store
        // in this book bills in a single currency; the presentation layer adds it.
        public readonly int $totalAmountInCents,
        // placedAt is set only by confirm(); for a Draft it arrives as NULL.
        public readonly ?\DateTimeImmutable $placedAt,
    ) {}
}

#[AsMessageHandler(bus: 'query.bus')]
final class GetOrderSummaryListHandler
{
    public function __construct(
        private EntityManagerInterface $em
    ) {}

    /**
     * @return OrderSummaryDTO[]
     */
    public function __invoke(GetOrderSummaryList $query): array
    {
        // DQL NEW expression - Doctrine hydrates directly into the DTO
        // without creating managed domain entities
        $dtos = $this->em->createQuery(
            'SELECT NEW App\Ordering\Application\Query\OrderSummaryDTO(
                o.id,
                o.customerId,
                o.status,
                COUNT(i.id),
                COALESCE(SUM(i.unitPrice.amountInCents * i.quantity), 0),
                o.placedAt
             )
             FROM App\Ordering\Domain\Model\Order o
             LEFT JOIN o.items i
             WHERE o.status IN (:statuses)
             GROUP BY o.id, o.customerId, o.status, o.placedAt
             ORDER BY o.placedAt DESC'
        )
            ->setParameter('statuses', $query->statuses)
            ->setMaxResults($query->limit)
            ->setFirstResult($query->offset)
            ->getResult();

        return $dtos;
    }
}
:::
:::

The query stays within one aggregate and carries the customer only as `customerId`. The customer's name lives
in a different aggregate, and DQL would need a mapped `Order` → `Customer` association for it, which
the book forbids on the write side (see [References by identity, not by object](/navrh-agregatu#references-by-id)).
On the read side, joining the two tables is fine. It happens one level lower, though, in SQL over
the tables, not through a mapped object graph, as the following example shows.

### Doctrine NativeQuery for complex reporting queries

DQL covers most queries, but it is not enough for complex reporting queries (aggregations, window functions, CTEs).
For those, Doctrine runs native SQL with custom result
mapping via `ResultSetMapping`.

:::callout{type="pattern"}
### Example: NativeQuery with ResultSetMapping for a reporting query

:::code{language="php" filename="src/Reporting/Infrastructure/Query/SalesReportQueryService.php"}
<?php

declare(strict_types=1);

namespace App\Reporting\Infrastructure\Query;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\ResultSetMappingBuilder;

final class SalesReportQueryService
{
    public function __construct(
        private EntityManagerInterface $em
    ) {}

    /**
     * Returns monthly revenue per customer - a complex aggregation via native SQL.
     * Syntax: PostgreSQL (TO_CHAR, ::text cast). For MySQL, use DATE_FORMAT() and CAST().
     *
     * @return array<int, array{customer_id: string, customer_name: string, month: string, revenue: string}>
     */
    public function getMonthlySalesByCustomer(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $rsm = new ResultSetMappingBuilder($this->em);
        // Scalar results, not entities – without the overhead of domain objects
        $rsm->addScalarResult('customer_id',   'customer_id',   'string');
        $rsm->addScalarResult('customer_name', 'customer_name', 'string');
        $rsm->addScalarResult('month',         'month',         'string');
        $rsm->addScalarResult('revenue',       'revenue',       'string');

        $sql = "
            SELECT
                c.id                                          AS customer_id,
                CONCAT(c.first_name, ' ', c.last_name)        AS customer_name,
                TO_CHAR(o.placed_at, 'YYYY-MM')              AS month,
                SUM(oi.unit_price_amount_in_cents * oi.quantity)::text AS revenue
            FROM orders o
            JOIN customer c  ON c.id = o.customer_id
            JOIN order_items oi ON oi.order_id = o.id
            WHERE o.status = 'delivered'
              -- Half-open interval. BETWEEN on a timestamp column with a date
              -- without a time would cut off the whole last day.
              AND o.placed_at >= :from
              AND o.placed_at <  :to
            GROUP BY c.id, c.first_name, c.last_name, TO_CHAR(o.placed_at, 'YYYY-MM')
            -- Sort by the expression, not by the alias: the alias is ::text,
            -- so in descending order '999' would sort before '10000'.
            ORDER BY month DESC, SUM(oi.unit_price_amount_in_cents * oi.quantity) DESC
        ";

        return $this->em
            ->createNativeQuery($sql, $rsm)
            ->setParameter('from', $from->format('Y-m-d H:i:s'))
            ->setParameter('to',   $to->format('Y-m-d H:i:s'))
            ->getScalarResult();
    }
}
:::
:::

## 16.05 UUID vs. integer primary keys {#uuid-vs-integer}

An aggregate must know its identity before it is saved to the database. The identifier is generated
in domain code without a database sequence or auto-increment value. For distributed
systems, event sourcing, and parallel creation of aggregates, this is not an option but a requirement.

:::callout{type="note"}
### Advantages of UUIDs for DDD

- The domain generates the identity, so the aggregate is complete before persistence.
- They suit distributed systems precisely because no central ID generator is needed.
- UUIDs can be exposed in an API without the risk of enumeration attacks (unlike sequential integers). A UUID v7 does, however, reveal its creation time; where that matters, a UUID v4 belongs in the API.
- Event sourcing: an event carries the ID of an aggregate that does not exist in the database yet.

### Performance impact of UUIDs

- **Index fragmentation:** UUID v4 values are random, so new records land at random positions in the B-tree index. The index fragments and INSERTs slow down.
- **Larger size:** A UUID takes 16 bytes (binary) or 36 characters (text) compared to 4–8 bytes for an integer. The index is wider and I/O operations increase.
- **Foreign key cost:** Every FK pointing to a UUID aggregate carries 16 bytes instead of 4.
:::

### Time-ordered identifiers: UUID v7 and ULID

ULID (Universally Unique Lexicographically Sortable Identifier) and UUID versions 6/7 (ordered UUID)
solve index fragmentation by being **time-ordered**. Apart from minor
deviations between generators, new values are greater than previous ones and are inserted at the end of the B-tree index.
The behavior comes close to an auto-increment integer, but global uniqueness remains and no central
generator is needed.
This book uses UUID v7; ULID is an alternative with a shorter Crockford base32 representation
(26 characters vs. 36).

:::callout{type="pattern"}
### Example: using symfony/uid (UUID v7)

:::code{language="php" filename="src/Ordering/Domain/ValueObject/OrderId.php (the same class as in DDD Building Blocks)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\ValueObject;

use Symfony\Component\Uid\Uuid;

// The canonical OrderId from DDD Building Blocks, shown here because of generate(): UUID v7
// is time-ordered and monotonically increasing, so it is inserted into the B-tree index
// at the end. CustomerId, ProductId, ShipmentId, and UserId use the same
// strategy - each in its own context, none in the shared kernel.
final readonly class OrderId
{
    public function __construct(public string $value)
    {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('OrderId must be a valid UUID');
        }
    }

    public static function generate(): self
    {
        // UUID v7 - time-based, RFC 9562
        return new self((string) Uuid::v7());
    }

    public static function fromString(string $value): self { return new self($value); }

    public function equals(self $other): bool { return $this->value === $other->value; }

    public function __toString(): string { return $this->value; }
}
:::
:::

:::callout{type="pattern"}
### Doctrine mapping for UUIDs

*`#[ORM\Entity]` attributes directly on the aggregate are the default choice in this book (see [the mapping choice](/implementace-v-symfony#mapping-volba-heading)). For a pure DDD variant there is the [Persisted Object Pattern](/implementace-v-symfony#persisted-object-pattern), that is, a separate persistence model and a mapper. The `Order` aggregate maps `OrderId` through the custom Doctrine type `order_id` (see [aggregate mapping](/navrh-agregatu#symfony-doctrine)). The example below is a read model, not an aggregate: the ID has the native `Uuid` type from the Symfony bridge, and the order number is a field of the projection.*

:::code{language="php" filename="src/Ordering/Infrastructure/ReadModel/OrderSummaryRow.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\ReadModel;

use App\Ordering\Domain\ValueObject\OrderId;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

// A projection row with order numbers. A projector fills it from events
// in the spirit of the CQRS chapter; a query handler reads it. The ReadModel directory is mapped by
// the second entity manager in the section on read replicas (#replicy-pooling-heading).
#[ORM\Entity]
#[ORM\Table(name: 'order_feed')]
final class OrderSummaryRow
{
    #[ORM\Id]
    // Symfony Bridge registers the 'uuid' type - stores it as BINARY(16) or as native uuid in PostgreSQL.
    // When loading from the DB, the type hydrates a Uuid object, so the property must have the Uuid type.
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private readonly Uuid $id;

    // The human-readable order number belongs to the projection. The aggregate does not have it:
    // OrderId gives it its identity; the number for the customer comes into being only on the read side.
    #[ORM\Column(type: 'string', length: 50)]
    private readonly string $orderNumber;

    public function __construct(OrderId $id, string $orderNumber)
    {
        $this->id          = Uuid::fromString($id->value);
        $this->orderNumber = $orderNumber;
    }

    public function id(): OrderId
    {
        return OrderId::fromString((string) $this->id);
    }

    public function orderNumber(): string
    {
        return $this->orderNumber;
    }
}
:::
:::

## 16.06 Doctrine Identity Map and Unit of Work {#doctrine-identity-map}

Doctrine ORM implements the Identity Map pattern (Martin Fowler, *Patterns of Enterprise Application
Architecture*, Addison-Wesley, 2003).
Each managed entity is stored in memory under its identifier within one `EntityManager`.
If you load the same aggregate twice via `find()` by ID, Doctrine returns
the object from memory the second time without an SQL query. A repeated DQL query does run SQL, but during hydration
it returns the existing instance from the Identity Map, not a new copy.

:::callout{type="note"}
### Identity Map and Unit of Work – what it means for DDD

- **Consistency within a request:** All parts of the code see the same state of the aggregate, so no inconsistent copies arise.
- **One place for changes:** The Unit of Work tracks changes to the aggregate and synchronizes them to the database on `flush()`. There is no need to call `save()` explicitly for each change.
- **Automatic change detection (dirty checking):** Doctrine compares the current state of entities with their original state (snapshot) and generates an UPDATE only for attributes that actually changed.
:::

### The problem with batch processing

The Identity Map assumes a typical web request: a handful to a few dozen aggregates.
Bulk processing (imports, migrations, reports) pours thousands of objects into the Identity Map,
and they stay there for the entire run. Memory consumption grows as if the application
had a *memory leak*, and dirty checking slows down because Doctrine has to walk an ever larger set
of managed objects.

:::callout{type="pattern"}
### Example: clearing the Entity Manager correctly in batch operations

:::code{language="php" filename="src/Import/Application/Command/ImportProductsHandler.php"}
<?php

declare(strict_types=1);

namespace App\Import\Application\Command;

use App\Catalog\Domain\Model\Product;
use App\Catalog\Domain\ValueObject\ProductId;
use App\SharedKernel\Domain\Currency;
use App\SharedKernel\Domain\Money;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final class ImportProductsHandler
{
    private const BATCH_SIZE = 100;

    public function __construct(
        private EntityManagerInterface $em
    ) {}

    public function __invoke(ImportProducts $command): void
    {
        $i = 0;

        foreach ($command->productRows as $row) {
            $product = Product::create(
                ProductId::generate(),
                $row['name'],
                $row['sku'],
                new Money((int) $row['price_in_cents'], Currency::from($row['currency'])),
            );

            // persist adds the object to the Identity Map but issues no SQL yet
            $this->em->persist($product);

            if (++$i % self::BATCH_SIZE === 0) {
                // flush() issues the accumulated INSERTs. Doctrine does not merge them
                // into one multi-row statement - a hundred entities mean a hundred
                // INSERTs. The savings are in memory and in dirty checking, not in the number
                // of queries.
                $this->em->flush();
                // clear() releases the Identity Map - PHP GC can free the objects from memory
                // CAUTION: after clear(), previously managed objects are detached
                $this->em->clear();
            }
        }

        // Process the remaining records after the last batch
        $this->em->flush();
        $this->em->clear();
    }
}
:::
:::

The batch size is an empirical value, not a constant from the documentation. The Doctrine documentation advises
experimenting with it: a larger batch saves overhead but makes a single `flush()` longer. Its own
examples work with a batch of 20. The optimum depends on the row width, the number of indexes,
and the database settings. The hundred rows in the example are a starting point, not a target.

:::callout{type="warn"}
### Watch out for clear() and detached entities

After calling `$this->em->clear()`, **all** managed entities are detached
(the *detached* state). Doctrine throws no exception when you access them. A lazy proxy
initializes itself on demand with another database query. The danger is quieter:
`flush()` silently ignores changes to detached objects, and a detached entity found
in an association of a newly persisted object makes the flush fail with `ORMInvalidArgumentException`.
Make sure you do not work with references to previously managed objects after `clear()`.

ORM 3 narrowed the options: `clear()` no longer accepts an argument, so selective clearing of a single
class is gone and the call always detaches the whole Identity Map. `EntityManager::merge()`
and `UnitOfWork::merge()`, which used to bring a detached entity back under management, are gone too. A detached object
is therefore loaded again via `find()`, not merged.
:::

### Read-only entities and the scope of dirty checking {#read-only-entity-heading}

On every `flush()`, dirty checking compares the current state of managed objects with their
snapshot from the moment they were loaded. For reference data this is pure waste: lookup tables, the catalog, and
the price list do not change during a single run. The first lever is read-only entities.
`#[ORM\Entity(readOnly: true)]` marks a whole class, `UnitOfWork::markReadOnly()` a single
instance for the given run. `flush()` does not write changes to such an object to the database.

The second lever is the change tracking policy. The default `DEFERRED_IMPLICIT` walks through
all managed objects on `flush()`. The alternative `DEFERRED_EXPLICIT` checks only objects that the code
explicitly passes to `persist()`; it saves work, but a forgotten `persist()` means a silently unsaved
change. For a regular web request the default setting is fine; in a batch run it is worth considering.

## 16.07 Caching in a DDD architecture {#cachovani}

A cache belongs on results that are expensive in computation or I/O and do not change over time
(or change predictably). It serves the infrastructure, not domain decisions.

:::callout{type="note"}
### What to cache and what not to

The cache is the place for read model results (DTOs), reporting queries, responses from external APIs, and computationally expensive projections. It is not the place for the current state of aggregates that are changing right now (a stale state would be read), nor for results whose staleness would cause domain inconsistencies. The result of domain logic does not even belong in a cache key. A discount, for example, is not calculated while the key is being built.
:::

### Query cache and result cache in Doctrine

Doctrine offers two levels of caching for SQL queries:

- **Query cache:** caches the DQL → SQL translation. Parsing DQL is relatively expensive, and the query cache saves it for repeated queries. The translation of DQL to SQL does not change over time, so this cache does not need to be invalidated.
- **Result cache:** caches the results of an SQL query. It is enabled on a specific query with the `enableResultCache(?int $lifetime, ?string $resultCacheId)` method. Suitable for read-heavy queries with a controlled lifetime.

The result cache is not invalidated by a domain event but by its key. Either you pass the query your own
`$resultCacheId` and delete it after the data changes via `$em->getConfiguration()->getResultCache()`,
or you derive the key from the data (for example, from the time of the last change) and let the old entry expire.
Without a named key, Doctrine generates a hash from the SQL and the parameters, which you have no way
of reproducing in application code. Such a query can be invalidated only by the TTL expiring.

Besides that there is the Second Level Cache, which caches the entities and collections themselves in the
`READ_ONLY`, `NONSTRICT_READ_WRITE`, and `READ_WRITE` modes. The documentation still labels it
experimental, and this book does not use it: a cache at the read model level solves the same thing
more clearly and without ties to the entity lifecycle.

:::callout{type="pattern"}
### Example: read model cache in a query handler

:::code{language="php" filename="src/UserManagement/Profile/Query/GetUserProfileHandler.php (cached version)"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Profile\Query;

use App\UserManagement\Profile\ReadModel\UserProfileReadRepository;
use App\UserManagement\Profile\ViewModel\UserProfileViewModel;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

// The same handler as in the CQRS chapter (12.08), only with a cache in front of the read
// repository. The query and the ViewModel stay unchanged.
#[AsMessageHandler(bus: 'query.bus')]
final class GetUserProfileHandler
{
    private const TTL = 300; // 5 minutes

    public function __construct(
        private UserProfileReadRepository $readRepository,
        private TagAwareCacheInterface    $cache,
    ) {}

    public function __invoke(GetUserProfile $query): ?UserProfileViewModel
    {
        // Cache Contracts: one call instead of isHit()/set()/save(),
        // the callback runs only on a cache miss
        return $this->cache->get(
            'user_profile_' . $query->userId,
            function (ItemInterface $item) use ($query): ?UserProfileViewModel {
                $item->expiresAfter(self::TTL);
                // The tag covers all views derived from one user
                $item->tag(['user_' . $query->userId]);

                return $this->readRepository->findById($query->userId);
            },
            // 1.0 is the default value, given only for illustration;
            // 0 disables early recomputation, a higher value brings it forward
            beta: 1.0,
        );
    }
}
:::
:::

The cache holds a finished ViewModel, not a domain aggregate. Serializing an aggregate is fragile:
after deserialization you get an object detached from the Unit of Work, lazy association proxies
stop working, and the Identity Map is bypassed. A ViewModel made of plain values has none of these problems.
This matches the principle from the callout above: the cache holds read model results, not aggregate state.

The example uses Cache Contracts (`Symfony\Contracts\Cache\CacheInterface`), not bare PSR-6.
Besides shorter code, Contracts hold a lock for the duration of the computation, so when an entry expires,
only one process recomputes the value and the others on the same server wait. On top of that, by default
(`$beta = 1.0`) Contracts use probabilistic early expiration: the closer an entry is to the end of its lifetime, the greater the chance
that one randomly chosen request recomputes it before it expires. Both prevent a cache stampede,
when hundreds of concurrent requests run the same query at once after a hot key expires.
Bare PSR-6 via `CacheItemPoolInterface` remains for interoperability with third-party libraries.

### Cache invalidation on domain events

In DDD, the cache is best invalidated by listening to domain events. When an aggregate
changes state and records a domain event, a listener invalidates the corresponding entries.
Invalidation then follows the domain flow instead of ad hoc calls scattered through the code.

The example assumes a `UserEmailChanged` event. The canonical `User` from the
[Implementation in Symfony 8](/implementace-v-symfony#entity-example-heading) chapter does not have it;
its `changeEmail()` records no event. This is an extension: after changing the
address, the method would call `$this->record(new UserEmailChanged($this->id, $newEmail))`.

:::callout{type="pattern"}
### Cache invalidation via the event bus

:::code{language="php" filename="src/UserManagement/Infrastructure/EventListener/InvalidateUserCacheOnEmailChanged.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Infrastructure\EventListener;

use App\UserManagement\Domain\Event\UserEmailChanged;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

// In the book, domain events go through Messenger, not through the EventDispatcher.
// A listener with #[AsEventListener] would never receive the event from event.bus.
#[AsMessageHandler(bus: 'event.bus')]
final class InvalidateUserCacheOnEmailChanged
{
    public function __construct(
        private TagAwareCacheInterface $cache
    ) {}

    public function __invoke(UserEmailChanged $event): void
    {
        // One call invalidates all views marked with this tag:
        // the profile, the list entry, and the order detail of the given user
        $this->cache->invalidateTags(['user_' . $event->userId->value]);
    }
}
:::
:::

One domain event typically invalidates several derived views, not one key. That is exactly why
the listener deletes a tag rather than an item: the list, the detail page, and the dashboard tile carry the same tag
and disappear with one call. Tags require a pool with tagging support: in the `framework.cache` configuration,
either `tags: true` or the `cache.adapter.redis_tag_aware` adapter. A group can then also be
invalidated manually from the console with the `cache:pool:invalidate-tags` command.

## 16.08 Bulk operations and batch processing {#bulk-operace}

The standard DDD procedure works with individual aggregates: load the aggregate, apply the domain
logic, call `flush()`. For bulk operations (importing thousands of records,
bulk status updates, data migrations), it is inefficient. Each cycle adds
an aggregate to the Identity Map, and dirty checking on `flush()` walks all managed objects.
Without a periodic `clear()`, memory consumption and the duration of a single `flush()` therefore both grow: each further
write compares a larger set of objects than the one before.

### DQL bulk UPDATE and DELETE – bypassing the Identity Map

Bulk updates that do not have to go through domain logic can be handled by Doctrine
directly as a DQL `UPDATE` or `DELETE`. These bypass the Identity Map and the Unit of Work,
because they are direct SQL statements translated from DQL. **The drawback:**
after a DQL bulk operation, the managed entities in the Identity Map are inconsistent with the state in the database.
A DQL `UPDATE` also changes only the listed columns, so it does not increment the version from `#[ORM\Version]`.
A concurrent write through an aggregate that loaded the row earlier then does not detect the conflict and overwrites
the bulk change. For a versioned entity, `o.version = o.version + 1` therefore belongs in the `SET` as well.

The usual advice is to call `clear()`. In ORM 3, however, `clear()` accepts no argument, so it detaches
everything, including the caller's work in progress. A safer order is to run the bulk operation
before anything is loaded into the entity manager, or to run it on a separate entity manager
reserved for maintenance tasks. A `clear()` at the end of the handler is then a safeguard, not a fix.

:::callout{type="pattern"}
### Example: bulk status change via DQL UPDATE

:::code{language="php" filename="src/Ordering/Infrastructure/Command/BulkUpdateOrderStatusHandler.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Command;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final class BulkUpdateOrderStatusHandler
{
    public function __construct(
        private EntityManagerInterface $em
    ) {}

    /**
     * Bulk change of order status via DQL UPDATE - one SQL statement.
     * Does not use the aggregate's domain logic - suitable only for migration/admin operations.
     */
    public function __invoke(BulkUpdateOrderStatus $command): int
    {
        $affectedRows = $this->em->createQuery(
            'UPDATE App\Ordering\Domain\Model\Order o
             SET o.status = :newStatus, o.version = o.version + 1
             WHERE o.status = :oldStatus
               AND o.placedAt < :before'
        )
            ->setParameter('newStatus', $command->newStatus)
            ->setParameter('oldStatus', $command->oldStatus)
            ->setParameter('before', $command->before)
            ->execute();

        // The handler loads nothing else, so clear() at the end is safe
        $this->em->clear();

        return $affectedRows;
    }
}
:::
:::

Batch writing via `persist()`/`flush()`/`clear()` is shown by the handler in the
[Doctrine Identity Map and Unit of Work](#doctrine-identity-map) section; the same procedure applies to imports.
One more note on debugging: `setSQLLogger()` has been deprecated since DBAL 3.2,
and DBAL 4 removed it. Logging is turned off through configuration (`doctrine.dbal.logging: false`)
or by removing the logging middleware, not programmatically in the middle of a batch.

### Reading large results one row at a time {#streamovane-cteni-heading}

Writing is only half of a batch job. The other half is reading: `getResult()` materializes the whole result
into an array, so a million rows end up in PHP memory at once. `AbstractQuery::toIterable()` returns
a `Traversable` and hydrates one row at a time; the `iterate()` method that ORM 2 users know
is gone in ORM 3. Two limitations apply to it:

- `toIterable()` **cannot be combined with a fetch join of a collection**. One aggregate spreads across several rows in the SQL result, and row-by-row hydration cannot put them back together. This runs against the recommendation from the [section on N+1](#n-plus-1-problem): in a batch, collection fetch joins are not used.
- Objects yielded by the iteration remain managed. Without a periodic `clear()`, you save only the memory for the result array, not for the Identity Map.

When data is enough and aggregates are not needed, DBAL is more straightforward: `Connection::iterateAssociative()`
(and its siblings `iterateNumeric()`, `iterateKeyValue()`, `iterateAssociativeIndexed()`,
`iterateColumn()`) returns a `Traversable` of arrays, and the ORM stays out of the way entirely. The database client
library may buffer the result outside PHP memory, so `memory_get_usage()` may not show
the savings; monitoring the memory of the whole process is more reliable.

### Symfony Messenger for asynchronous batch processing

A large import does not have to run in a single synchronous process where one error ends the whole
batch. The work can be split into smaller tasks sent through Symfony Messenger to an asynchronous
transport (RabbitMQ, Redis Streams, Amazon SQS). Each message processes one aggregate or
a small batch, and the memory requirements and processing time of a single message become predictable.

:::callout{type="pattern"}
### Splitting a bulk import with Symfony Messenger

:::code{language="php" filename="src/Import/Application/Command/StartProductImportHandler.php"}
<?php

declare(strict_types=1);

namespace App\Import\Application\Command;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

// The entry handler only splits the data into chunks; the ImportProductChunk handler does the import
#[AsMessageHandler(bus: 'command.bus')]
final class StartProductImportHandler
{
    private const CHUNK_SIZE = 100;

    public function __construct(
        private MessageBusInterface $commandBus
    ) {}

    public function __invoke(StartProductImport $command): void
    {
        // Send every 100 rows as a separate message
        foreach (array_chunk($command->rows, self::CHUNK_SIZE) as $chunk) {
            $this->commandBus->dispatch(new ImportProductChunk($chunk));
        }
        // The worker processes each message separately: the chunk size bounds
        // the memory of one message, and the messages can be spread across several workers
    }
}
:::
:::

Sending the messages does not end the work; it only moves it to the workers. A PHP process that runs for hours
gradually accumulates memory, so the worker is started with limits and allowed to restart:
`messenger:consume async_commands --memory-limit=128M --time-limit=3600 --limit=1000`.
The `async_commands` transport is the same one as in the [Messenger configuration](/cqrs#messenger-config-heading),
and `ImportProductChunk` has to be routed to it under `routing:`. Without that, Messenger handles it
synchronously and splitting into chunks brings nothing. Restarts are managed by
supervisor or systemd, not by the application. The number of concurrent workers has a ceiling in the database.
Each one holds its own connection, so ten workers on the primary mean ten more
connections. How this ties into pooling is covered in the [Read replicas and connection pooling](#replicy-pooling-heading) section.

## 16.09 Operational performance patterns {#provozni-vzory}

The previous sections deal with performance at the level of a single query or a single aggregate. An application
running around the clock under real load runs into problems that local profiling
does not reveal: concurrency of many clients, the database as a shared resource, and the operational
limits of Doctrine across multiple processes.

### Hot aggregates and optimistic lock thrash {#hot-aggregates-heading}

A **hot aggregate** is an aggregate that many clients modify at the same time. Classic
examples: the global `Inventory` of one product when a campaign launches, a `Tournament`
aggregate with 1000 participants who all confirm their attendance in parallel, or a company's `BankAccount`
with thousands of transactions a day.

:::diagram{fig="16.9-A" title="Optimistic lock thrash: 3 concurrent modifications, 2 retries" src="images/diagrams/17_performance/hot_aggregate_thrash.svg"}
:::

With `#[ORM\Version]` (optimistic locking), concurrent modification leads to
`OptimisticLockException` exceptions. As long as conflicts are rare, a retry is cheap: the second attempt
goes through. Once conflicts multiply, the share of work that ends up discarded grows. The system
**degrades to serial operation**, and the load → modify → save → conflict → retry loop consumes
more capacity than the processing itself. Throughput drops, latency rises.

No universal number says when the tipping point comes. It depends on the length of the transaction, the number of clients,
and how often they target the same aggregate. It can be measured, though: the share of `OptimisticLockException`
among write attempts on a given aggregate is a metric worth tracking permanently.

Solution strategies are discussed in the [Hot aggregate](/navrh-agregatu#hot-aggregate) section;
from an operational point of view, three matter, in this order:

- **Redesigning the aggregate boundaries.** A hot `Inventory` is often not really
  one aggregate but **N separate aggregates**, for example one per warehouse,
  region, or SKU. Conflicts then arise not among all clients but only among
  clients of the same location.
- **Eventual consistency instead of strong consistency.** Instead of “deduct 1 unit from `Inventory` synchronously,”
  an `ItemReserved(productId, qty)` event is published, and the aggregate processes it
  asynchronously through a saga. The saga resolves conflicts through compensation, not the optimistic lock.
- **CRDTs / pure counter aggregates.** When the domain operation is a pure increment
  (`view_count`, `like_count`), the whole aggregate is not needed; a
  Postgres `UPDATE counters SET n = n + 1 WHERE id = ?` is enough. This is not typical DDD,
  but for truly commutative operations it is a legitimate solution.

:::callout{type="warn"}
### Anti-pattern: pessimistic lock instead of a redesign {#anti-pessimistic-lock-heading}

When the optimistic lock generates conflicts, a runtime lock is tempting:
`$em->find(Order::class, $id, LockMode::PESSIMISTIC_WRITE)`. The database holds a
`SELECT FOR UPDATE` lock and the next client waits. The conflicts disappear, but the outcome is worse: clients are
serialized at the database level instead of the application level, the locks are held for the whole transaction
(including network communication with the app server), and the probability of deadlock rises.
A pessimistic lock masks the symptom, not the cause. If the aggregate is hot,
**the boundary is wrong**.
:::

### Partitioning large tables {#partitioning-heading}

PostgreSQL declarative partitioning is the standard solution for tables that have outgrown
the server's memory and where only the most recent part actively changes (typically by `created_at`):

- **`orders` partitioned by month** – the active partition holds only the last month,
  so it fits into the cache together with its indexes. Old partitions (read-only) can
  live on a slower disk or in an archive.
- **`audit_log` partitioned by day** – once the retention period passes, the old partition
  is detached (`DETACH PARTITION`, since PostgreSQL 14 also `CONCURRENTLY`) and dropped.
  A long `DELETE` over active data is no longer needed.
- **`projection_*` tables** with a high write rate.

For DDD, partitioning has one more consequence. When the table is partitioned by
`created_at` and the domain knows only `OrderId`, a query by ID has to go through all
partitions. There are two solutions. The repository gets the partition key: `created_at`
(or the derived month) is added to the `OrderId` value object and used for
partition pruning. The other route is to partition the table by ID directly: UUID v7 carries
a time component in its most significant bits, so ID ranges correspond to time periods.

:::callout{type="note"}
### When to use partitioning {#partitioning-kdy-heading}

- The table grows linearly with time (audit, outbox, orders, events).
- The vast majority of queries concern the last few days or months.
- Deleting old data is required by compliance, GDPR, or a retention policy.
- The active part of the table no longer fits into the database cache, and an index over the whole table already slows down writes.

It **does not suit** tables that fit into memory in their entirety. There, partitioning adds operational
complexity without measurable benefit. Giving a specific threshold in rows or gigabytes makes no
sense: what decides is the ratio of the active part's size to the available memory, not an absolute number.
:::

### Read replicas and connection pooling {#replicy-pooling-heading}

In a CQRS architecture, read models are a good candidate for **read replicas**:
a separate database (or a Postgres streaming replica) that receives all
queries. The write model stays on the primary. Consequences for DDD code:

:::diagram{fig="16.9-B" title="Routing: writes to the primary, reads to the replica, replication lag" src="images/diagrams/17_performance/read_replica_routing.svg"}
:::

- **The write-side repository** holds an `EntityManagerInterface` mapped to the primary.
- **The read-side query handler** holds a separate `Connection` or
  `EntityManager` mapped to the replica (`doctrine.orm.read_entity_manager`).
- **Replication lag** means that a query to the replica may not see a change right after `save()` on the primary.
  It is the same “read your writes” problem as with eventual consistency. For the solution pattern, see
  [CQRS – Eventual consistency in practice](/cqrs#eventual-consistency). The size of the lag is a property
  of the specific deployment, not a constant. On a Postgres replica it is given by the difference
  `now() - pg_last_xact_replay_timestamp()`, and it belongs in monitoring next to query latency.

The cheapest defense against “read your writes” is routing, not domain code: after a write, the session
sticks to the primary for a short time and reads from there. Sticky routing handles exactly the moment when
the user submits a form and immediately afterward sees a listing. An alternative using the write position in an HTTP header
is described in the [Read-your-writes at the HTTP level](/cqrs#read-your-writes-http) section.

The identifier `doctrine.orm.read_entity_manager` is valid only when an entity manager
of that name is configured. Symfony generates a
`doctrine.orm.<name>_entity_manager` service for each manager, and autowiring follows the parameter name:

:::callout{type="pattern"}
### Configuring a second entity manager for the read side

:::code{language="yaml" filename="config/packages/doctrine.yaml (excerpt: second entity manager)"}
doctrine:
    dbal:
        default_connection: default
        connections:
            default:
                url: '%env(resolve:DATABASE_URL)%'
            read:
                url: '%env(resolve:DATABASE_READ_URL)%'   # replica
    orm:
        default_entity_manager: default
        entity_managers:
            default:
                connection: default
                # Without is_bundle: false, Doctrine looks for a bundle named Order
                # and ends with “Bundle "Order" does not exist”.
                #
                # The excerpt shows only two mapping blocks for readability.
                # The project needs the whole mapping chain from the chapter
                # on aggregate design next to them; replacing it with this means losing
                # Ordering, SharedKernel, UserManagement, and the custom types.
                mappings:
                    Ordering:
                        type: attribute
                        dir: '%kernel.project_dir%/src/Ordering/Domain'
                        prefix: 'App\Ordering\Domain'
                        is_bundle: false
            read:
                connection: read
                mappings:
                    # The directory comes into being with the OrderSummaryRow read model from the section
                    # on UUIDs (#uuid-vs-integer). Without it, Doctrine reports
                    # a nonexistent mapping source and the container does not build.
                    ReadModel:
                        type: attribute
                        dir: '%kernel.project_dir%/src/Ordering/Infrastructure/ReadModel'
                        prefix: 'App\Ordering\Infrastructure\ReadModel'
                        is_bundle: false

# The query handler then takes the replica by parameter name:
# public function __construct(private EntityManagerInterface $readEntityManager) {}
:::
:::

Doctrine does not support associations between entities of different managers. For a read model this is more of an
advantage: it forces you to write queries over tables, not over an object graph across aggregate boundaries.

Connection pooling is a separate problem. The PHP-FPM model “1 worker = 1 PHP process
= 1 DB connection” adds up: 4 application pods × 100 PHP-FPM workers
= 400 connections to the primary, four times the default `max_connections = 100`
in Postgres.
The standard solution is **PgBouncer / RDS Proxy** between the application and the DB in transaction
pooling mode. Caution: transaction pooling by itself does not support prepared statements,
and Doctrine uses them. The solution is either session pooling (less efficient) or PgBouncer
1.21 or later with `max_prepared_statements` > 0. PgBouncer then intercepts the client's prepare,
assigns it an internal name, and prepares it again on the backend when needed. The option
was introduced precisely in version 1.21 with a default of 0, that is, disabled; it is enabled by default
(200) only from 1.24, so on an older version it has to be set explicitly. The condition: these must be
prepared statements at the database protocol level, that is, `PQprepare`/`PQexecPrepared`
in libpq. PgBouncer does not track the SQL statements `PREPARE`/`EXECUTE`. A
`prepared_statements = true` configuration option does not exist.

### Projections in production: lag and rebuild {#projekce-provoz-heading}

How to write a projection is shown in the [CQRS](/cqrs#read-model-optimalizace) and
[Event Sourcing](/event-sourcing#projekce) chapters. The operational half begins where they end:
with an asynchronous projection, there is always some lag between a write and its display. A synchronous
projection under `doctrine_transaction` has no lag; it pays for that with a longer write transaction.

It can be measured directly. The projector keeps a checkpoint, that is, the position of the last processed event.
Against it stands the head of the stream. The difference between the two values is the **projection lag**, and it can be expressed
in two ways: by the number of unprocessed events and by the age of the oldest of them. The first number
says how much work remains, the second what the user will see. Both belong in monitoring, because
a projection stuck on one faulty event has a small lag in events and a growing one in seconds.

A rebuild is the second operational situation, and it is better planned in advance. Replaying
the whole stream into an empty table takes longer the longer the stream is, and the projection is unusable
for the entire time. A proven procedure:

1. A new table or schema next to the existing projection, filled from the beginning of the stream (blue/green).
2. Meanwhile, the old table serves reads until the new one catches up with the head of the stream.
3. The switch is a table rename or a change in the read-side configuration, an operation on the order of milliseconds.
4. The old table stays for one more operational day as a fallback.

A rebuild reads and writes at full speed, so without limits it can swamp the same database that
users read from. There are two solutions: run the rebuild against a replica and write to a separate
instance, or throttle the batches. A fixed batch size and a short pause between batches keep the load
under control at the cost of a longer run.

The last question is usually when to drop a projection instead. If a query over the write model completes
in single-digit milliseconds and the data is read once a day, the projection adds operational cost
without benefit. A table that nobody reads but that a projector maintains is pure waste.

### Snapshotting in Event Sourcing (overview) {#snapshotting-prehled-heading}

With Event Sourcing (the [Event Sourcing](/event-sourcing) chapter), the time to reconstruct
an aggregate's state grows linearly with the number of events. For an aggregate with 100 events it is instant; at
1000 events it starts to show, and at 100k+ events (a long-lived aggregate such as
`UserAccount` after years in production) hydration is unusable.

A **snapshot** is a condensed state of the aggregate stored periodically:

- After every N events, a `Snapshot{aggregateId, version, state}` is saved. Snapshots are introduced only once replay measurably slows down; that tends to happen at hundreds to thousands of events. The interval (50 in the example in the Event Sourcing chapter) is a tunable parameter, not a recommendation. It depends on the size of the state and the ratio of reads to writes.
- During hydration, the latest snapshot is loaded, plus only the events *newer* than its version.
- The cost: faster reads, but the snapshot table grows and its structure is tied
  to a specific version of the aggregate (the schema evolution problem, see
  [Event Sourcing – event versioning](/event-sourcing#verzovani-udalosti)).

The detailed implementation including Symfony code is in the
[Event Sourcing – Snapshotting](/event-sourcing#snapshotting) section. From a performance point of view,
**a snapshot is not the default choice but an escape hatch for long-lived
aggregates**. Most DDD aggregates have dozens of events over their entire lifecycle and do not need
snapshotting.

## 16.10 Profiling DDD applications {#profiling}

You cannot find a bottleneck without measuring. For PHP/Symfony there are three layers of tools at hand:
a development profiler, production profiling, and a middleware that counts SQL queries.
The Stopwatch component complements them and is the cheapest of all: it runs without an extension even in production and measures things the Profiler does not see –
such as the duration of one projector run or of processing one Messenger message.

### Symfony Profiler (Web Debug Toolbar)

In the development environment, the Symfony Profiler is the first to reveal N+1 and slow queries
(active with `APP_ENV=dev`). The **Doctrine** panel shows:

- The total number of SQL queries per request. An excessive number signals the N+1 problem.
- The duration of each query; slow queries need an index or a rewrite.
- The complete SQL with parameters, so the query can be tried directly in a database client.
- A stack trace for each query, showing which part of the code issued it. It is collected only
  after the `profiling_collect_backtrace` option is enabled on the DBAL connection.

### Doctrine query logging

In the dev environment, counting queries is covered by the Doctrine panel in the Profiler. It is enabled by the
`doctrine.dbal.profiling` option, active by default in debug mode; `logging` controls
only writing queries to the logger. A custom middleware makes sense elsewhere: in an integration test
where an assertion targets the number of queries (“loading the order list must not issue more than two
queries”), or when debugging a batch that never ends up in the Profiler at all.

:::callout{type="pattern"}
### Skeleton of a query-counting middleware

:::code{language="php" filename="src/SharedKernel/Infrastructure/Doctrine/QueryCountingMiddleware.php + CountingConnection.php + CountingStatement.php"}
<?php

declare(strict_types=1);

// Since DBAL 3.2, logging goes through Middleware; SQLLogger is deprecated and DBAL 4 removed it.

namespace App\SharedKernel\Infrastructure\Doctrine;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

final class QueryCountingMiddleware implements Middleware
{
    private int $queryCount = 0;

    public function wrap(Driver $driver): Driver
    {
        return new class ($driver, $this) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly QueryCountingMiddleware $counter)
            {
                parent::__construct($driver);
            }

            /** @param array<string, mixed> $params */
            public function connect(array $params): DriverConnection
            {
                return new CountingConnection(parent::connect($params), $this->counter);
            }
        };
    }

    public function increment(): void
    {
        $this->queryCount++;
    }

    public function reset(): void
    {
        $this->queryCount = 0;
    }

    public function getQueryCount(): int
    {
        return $this->queryCount;
    }
}

/**
 * The wrapper classes are mechanical delegation; they count at the only place
 * every query passes through. Without them the middleware counts nothing, and an assertion on the number
 * of queries always passes - even after the fetch join is removed.
 */
final class CountingConnection extends AbstractConnectionMiddleware
{
    public function __construct(
        DriverConnection $connection,
        private readonly QueryCountingMiddleware $counter,
    ) {
        parent::__construct($connection);
    }

    public function prepare(string $sql): Statement
    {
        return new CountingStatement(parent::prepare($sql), $this->counter);
    }

    public function query(string $sql): Result
    {
        $this->counter->increment();

        return parent::query($sql);
    }

    public function exec(string $sql): int|string
    {
        $this->counter->increment();

        return parent::exec($sql);
    }
}

final class CountingStatement extends AbstractStatementMiddleware
{
    public function __construct(
        Statement $statement,
        private readonly QueryCountingMiddleware $counter,
    ) {
        parent::__construct($statement);
    }

    public function execute(): Result
    {
        $this->counter->increment();

        return parent::execute();
    }
}
:::
:::

The middleware is registered as a service with the `doctrine.middleware` tag. In a test, all it takes is
calling `reset()` before the scenario and `getQueryCount()` after it. An assertion on the number of queries catches
a regression of the “someone removed the fetch join” kind before production monitoring does.

### Blackfire.io for production profiling

For profiling PHP in a production or staging environment, Blackfire.io is the common choice.
It captures the complete call graph of the profiled request or CLI command, including the duration,
number of calls, and memory footprint of each function. On top of the profiles you can write *performance tests*
(Blackfire Builds) that catch performance regressions in the CI/CD pipeline.

:::callout{type="pattern"}
### Interpreting SQL queries in the Symfony Profiler – a practical procedure

1. Open the **Doctrine** panel of the Symfony Profiler and sort the queries by duration.
2. Take two numbers, not one: the slowest query and the total time spent in the database for the whole request. A hundred fast queries of two milliseconds each hurt as much as one two-hundred-millisecond query, but they are solved differently – the first is N+1, the second a missing index.
3. For a suspicious query (the working convention is over 100 ms, not a threshold established by measurement), copy the SQL and run `EXPLAIN ANALYZE` in the database.
4. Look for `Seq Scan` (PostgreSQL), or `Table scan` or `type: ALL` in `EXPLAIN` (MySQL/MariaDB). A full table scan usually means a missing index.
5. Check whether structurally identical queries repeat, differing only in a parameter – the typical symptom of the N+1 problem.
6. For N+1, add a fetch join (the association alias in SELECT) to the relevant repository or rewrite the query against the read model (DTO).
:::

### Symfony runtime optimization {#runtime-optimalizace-heading}

One group of interventions does not touch the domain model at all and still speeds up every request:
the runtime environment settings. For production, Symfony recommends OPcache with preloading
(`opcache.preload` pointing to `config/preload.php`), disabled timestamp validation
(`opcache.validate_timestamps=0`), sufficient `opcache.memory_consumption`,
and `opcache.max_accelerated_files` above the number of files in the project. Add to that an enlarged realpath
cache (`realpath_cache_size`, `realpath_cache_ttl`), an autoloader generated via
`composer dump-autoload --no-dev --classmap-authoritative`, and, in the container configuration,
`.container.dumper.inline_factories: true`.

None of these options changes a single line of domain code. Before deciding to split an aggregate
for performance reasons, it pays to verify that the application runs in production with preloaded OPcache at all.
Otherwise the measurement reflects anything but the domain model.

:::callout{type="warn"}
### What to measure before you start optimizing

Four numbers that the chapter works with and that are worth tracking permanently:

- **Number of SQL queries per request** – a sudden increase means N+1, not a slow database.
- **Total time spent in the database per request** – complements the previous number and separates “many queries” from “one slow one.”
- **Projection lag** – the number of unprocessed events and the age of the oldest one.
- **Worker memory consumption between restarts** – if it grows linearly with the number of messages, a `clear()` is missing.

Every optimization increases code complexity. If the profiler shows that a given piece of code does not cause
the problem, leave it in a readable form that is clear in domain terms.
:::

The three levers of performance in DDD are aggregate boundaries, the read model, and profiling. The work always starts
with measurement. Cheap interventions follow (N+1, indexes, a query outside the ORM), and only then a read model
according to the [escalation ladder](#eskalace-heading). The aggregate boundary moves only when
measurement reveals a collection that does not belong to the invariant. The next chapter is
[Testing DDD](/testovani-ddd).

:::faq{}
- question: Does DDD slow an application down compared to CRUD?
  answer: 'DDD by itself does not reduce performance. Domain classes are plain PHP without runtime overhead. Slowdowns occur when an aggregate is poorly designed (it loads more data than necessary). Other causes are a missing read model in CQRS or incorrect use of Doctrine lazy loading, which leads to N+1 queries. Explicit boundaries actually make optimization easier: it is clear what is loaded because of an invariant and what only for display. See the <a href="#uvodem">Performance in the context of DDD section</a>.'
- question: How do you solve the N+1 problem with aggregates in DDD?
  answer: 'N+1 arises when the application fetches the inner elements of each loaded object with a separate query. The first choice is a fetch join in DQL (<code>SELECT o, i FROM Order o LEFT JOIN o.items i</code>) in a repository method. For reading data into the UI, a denormalized read model that skips ORM lazy loading entirely is often even more straightforward. Only the last choice is <code>fetch: ''EAGER''</code> in the mapping: for OneToMany collections it issues not a JOIN but a second, batched query (default size 100; ManyToMany has no batching), and it applies globally, even to queries that do not need the association. The solutions are analyzed in <a href="#n-plus-1-problem">The N+1 problem and lazy loading in Doctrine</a>.'
- question: Does aggregate size affect performance?
  answer: 'Yes. An aggregate that is too large pulls more data from the database than the operation needs. If every change bumps the root''s version, it also leads to frequent optimistic locking conflicts. Doctrine, however, does not bump the version on its own when a child changes, so without bumping it manually, the invariant is silently broken instead of a conflict being raised (see <a href="/anti-vzory#agregat-problemy-heading">Anti-Patterns and Common Mistakes</a>). A well-chosen aggregate holds only what must be consistent in one transaction. When two parts of an aggregate do not share an invariant, they are usually two separate aggregates. Splitting them increases both parallelism and the speed of operations. A detailed analysis is in the <a href="#agregat-hranice">Aggregates and performance: getting the boundaries right section</a>.'
- question: How do you optimize a read model in CQRS?
  answer: 'A read model is designed directly for the given query. Denormalized tables match the shape of the UI, not the domain model. Typical optimizations are indexes designed for specific filters, materialized projections instead of JOIN queries over the write model, or replicating the read model to a different data store (Elasticsearch, Redis). When the events are stored, the read model can be rebuilt from them, and a change to its schema does not require a classic migration. A detailed analysis is in the <a href="#read-model-optimalizace">Read model optimization (CQRS) section</a>.'
- question: Which is better for performance, a UUID or an integer primary key?
  answer: 'An integer key is faster in indexes and takes up less space, but it requires an auto-increment generated by the database. A UUID lets the domain generate the identity without a round trip to the DB, and that is exactly what DDD requires: the aggregate gets its ID before persistence. The performance difference depends on the database engine, index width, and the ratio of writes to reads, so there is no general number. With UUID v7, however, the main drawback of random UUIDs, B-tree index fragmentation, goes away. For DDD, UUIDs are the recommendation. Both variants are compared in the <a href="#uuid-vs-integer">UUID vs. integer primary keys section</a>.'
:::
