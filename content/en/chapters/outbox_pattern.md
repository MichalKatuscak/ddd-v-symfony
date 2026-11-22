---
route: outbox_pattern
path: /en/outbox-pattern
title: Outbox Pattern
page_title: "Outbox Pattern: Reliable Event Delivery | DDD Symfony"
meta_description: "Transactional Outbox and Idempotent Inbox in Symfony 8 and Doctrine: reliable event delivery and the end of the dual-write problem. Following Pat Helland and Chris Richardson."
meta_keywords: "Outbox Pattern, Transactional Outbox, Inbox Pattern, idempotency, dual-write problem, Pat Helland, Chris Richardson, Symfony Messenger, Doctrine, at-least-once, exactly-once, RabbitMQ, events, CDC, Debezium"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-09-29
breadcrumb_name: Outbox Pattern
schema_type: TechArticle
schema_headline: "Outbox Pattern: Reliable Event Publishing"
chapter_number: "15"
category: Patterns
deck: "The order is in the database, but RabbitMQ goes down before the <code>OrderPlaced</code> event leaves. Subscribers never learn about the order. This is the <em>dual-write problem</em>: the Outbox Pattern solves it by writing the event in the same DB transaction, and the Inbox Pattern guards against duplicates on the subscriber side. In Symfony 8 that means one Doctrine entity manager, one Messenger transport, and roughly 80 lines of code."
reading_time: 46
difficulty: 4
github_examples: Chapter11_OutboxPattern
---

The chapters on [CQRS](/cqrs), [Event Sourcing](/event-sourcing),
and [sagas](/sagy-a-process-managery) kept relying on the same assumption:
when an aggregate publishes an event out of its context after the commit, the event **reliably reaches
the message broker** and, from there, the subscribers. That assumption does not hold. Between
the database write and the dispatch to a Messenger transport sit a network hop and two
independent systems, each of which can fail on its own. The result is the *dual-write
problem*, one of the most common sources of silent inconsistencies in event-driven
architectures.

The **Transactional Outbox Pattern** is the standard solution to the dual-write problem.
Chris Richardson wrote the catalog definition of the pattern; Pat Helland supplies
the framework in his paper *Life Beyond Distributed Transactions* (2007): rejecting
distributed transactions and requiring an idempotent receiver. Catalogs call the
subscriber-side counterpart **Idempotent Consumer**, or by its older
name *Idempotent Receiver*; this chapter uses the working name
**Idempotent Inbox** for it, because it stands symmetrically opposite the outbox.

## 15.01 Dual-write problem {#dual-write}

The simplest publishing implementation looks innocent: after the domain operation, the state
is written to the database and the event goes straight onto the message bus. Code like this passes
code review without comment – until lost events start piling up in production, along with subscriber complaints like “*I can see order
12345 in the API, but the `OrderPlaced` event never reached me*.”

:::callout{type="warn"}
### Naive publishing implementation – anti-pattern {#naive-publish-heading}

:::code{language="php" filename="src/Ordering/Application/Handler/PlaceOrderHandlerNaive.php" highlights="31,35"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Handler;

use App\Ordering\Application\Command\PlaceOrder;
use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\Repository\OrderRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use App\Ordering\Domain\ValueObject\CustomerId;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class PlaceOrderHandlerNaive
{
    public function __construct(
        private OrderRepository $orders,
        private MessageBusInterface $eventBus,
    ) {}

    public function __invoke(PlaceOrder $command): void
    {
        $order = Order::placeWithItems(
            CustomerId::fromString($command->customerId),
            $command->items,
        );

        // 1) DB write – under doctrine_transaction it is committed
        //    only after the handler returns, i.e. after step 2.
        $this->orders->save($order);

        // 2) Publish to the broker (a separate system, a separate failure).
        foreach ($order->releaseEvents() as $event) {
            $this->eventBus->dispatch($event);
        }
    }
}
:::
:::

**Step 1 and step 2 are two independent transactions in two different systems.**
Any failure between them is enough: a network timeout, a crashed worker, an application restart,
a broker outage, an OOM kill of the PHP process. The system then ends up in one of two
asymmetric inconsistent states:

- **The DB write succeeded, the dispatch to the broker did not.** This happens wherever the commit runs
  before the dispatch – typically without the `doctrine_transaction` middleware, when `flush()`
  commits its own transaction. The order exists in the database,
  but the `OrderPlaced` event was never sent. The subscriber contexts (Payment,
  Warehouse, Notifications) *don't know* about the order. The customer sees it in the API,
  but the payment is not charged, the warehouse reserves nothing, and no email arrives. This is the worst
  scenario: the domain event is lost and leaves no trace in the log.
- **The dispatch to the broker succeeded, the DB write did not.** Under the
  `doctrine_transaction` middleware, publishing before the commit is the default order, not the mistake
  of someone who rearranged the code: the middleware commits only after the handler returns. The commit
  can then fail *after* the dispatch, for example because of an optimistic lock. Subscribers
  receive an event about an order that does not actually exist. The read model adds
  a row, Payment tries to charge money for a nonexistent order, and Notifications
  sends an email with a link to a 404. The result is a “phantom
  event” – an event that *did not happen* in the source DB.

Both scenarios break the atomicity of writing to two systems, and in event-driven architectures
they are not rare. Pat Helland described the problem in his paper
*Life Beyond Distributed Transactions: An Apostate's Opinion* (2007), although he does not use the term
*dual-write*. In his account, a message sent from a transaction that then aborts
causes an effect the system has no memory of; transactional enqueuing of messages
is therefore a necessity. Once a transaction crosses the boundary of a single store,
the database cannot guarantee atomicity, and application logic has to restore it. The word *outbox*
does not appear in the paper either. The table and the relay process were described later by Chris Richardson in
*Microservices Patterns* (2018, chapter 3) and in the microservices.io catalog.
His formulation of the solution: the sender first stores the message in the database in the same
transaction that changes the domain entities, and only then does a separate process send it
to the broker. The catalog lists Event Sourcing as an alternative.

:::callout{type="note"}
### Why not Two-Phase Commit (2PC / XA)? {#2pc-heading}

Distributed databases and some brokers offer the
**Two-Phase Commit** (2PC) protocol, typically implemented through XA. In the first phase
(*prepare*), the coordinator asks all participants whether they can commit; in the second phase
(*commit*), the coordinator decides on a global commit or rollback. In theory,
RabbitMQ and PostgreSQL could be enlisted in one XA transaction and the problem would disappear.
Practice is different:

- **Common brokers do not support XA.** RabbitMQ does not implement distributed XA
  transactions. Kafka has had its own transactions since version 0.11, but they apply only inside
  Kafka; it does not act as an XA resource manager for an external coordinator. Redis Streams
  offer nothing of the kind. With cloud services (AWS SNS/SQS, Google Pub/Sub),
  XA is out of the question. Tying yourself to infrastructure with XA support seriously limits
  the choice of technologies.
- **XA is expensive.** Participants hold locks for the whole duration of both phases, and throughput
  drops significantly. In the cited paper, Helland rejects 2PC mainly because of
  availability: the protocol blocks as soon as any node fails, and this
  fragility endangers the whole system.
- **Single point of failure.** The 2PC coordinator is a critical point;
  its failure between the prepare and commit phases leaves the participants in an *in-doubt*
  state, where they can neither roll back nor commit. Until the coordinator recovers,
  only manual intervention helps.
- **Tight coupling breaks the autonomy of Bounded Contexts.** XA requires
  all participants to share a coordinator. That contradicts the autonomy of
  [contexts](/zakladni-koncepty#bounded-contexts) and their independent
  deployability, which the [DDD and Microservices](/ddd-a-microservices) chapter discusses.

The Outbox Pattern sidesteps these limitations: **it needs neither a global coordinator nor
an XA transport**. One ACID transaction in the DB is enough, and the application already has it
for persisting the aggregate.
:::

*Sources:
Helland, P. **Life Beyond Distributed Transactions: An Apostate's Opinion**,
CIDR (2007); Richardson, C. **Microservices Patterns**, Manning (2018),
chapter 3 – Transactional messaging; Microservices.io –
[Pattern: Transactional Outbox](https://microservices.io/patterns/data/transactional-outbox.html).*

## 15.02 Transactional Outbox – the principle {#princip}

Instead of a dispatch to the broker, **the event is written to an `outbox` table** in the same database
where the domain state lives, *inside the same DB transaction* as the aggregate change.
Either both are written (the order and its event), or nothing is (rollback of the whole transaction).
Atomicity is back: both writes sit in a single ACID transaction of one database,
not in two different systems.

A separate process (the **relay worker**, sometimes called the *publisher*
or *dispatcher*) polls the table asynchronously. It selects rows with the status
`pending`, publishes them to the real message broker, and after a successful publish
marks them as `sent`. The flow has four phases:

:::diagram{fig="15.2-A" title="Transactional Outbox – four phases of publishing" src="images/diagrams/14_outbox/outbox_flow.svg"}
:::

1. **Phase 1 – the domain transaction.** The application handler stores the aggregate and the corresponding
   outbox rows in one Doctrine transaction.
2. **Phase 2 – polling the outbox.** The relay worker periodically (for example, every
   100 ms) selects pending rows from the outbox, ordered by `occurred_at`.
   The result is best-effort FIFO, not guaranteed ordering. The reason is covered in
   [section 15.05](#relay-ordering-heading).
3. **Phase 3 – publishing to the broker.** For each row, the relay publishes the event
   to the broker and, after receiving the ACK, marks the row as `sent`. The two operations do not run
   in one transaction. If the relay crashes between them, the row stays `pending`
   and the publish is repeated after the restart. This yields the at-least-once
   delivery guarantee discussed below.
4. **Phase 4 – consumption by the subscriber.** The subscriber receives the message,
   processes it idempotently (typically through the [Inbox Pattern](#inbox)), and
   acknowledges receipt to the broker (ACK).

:::callout{type="note"}
### The Outbox Pattern guarantee: at-least-once delivery {#at-least-once-heading}

The outbox on its own guarantees **at-least-once delivery**: every integration
event reaches the subscribers *at least once*, possibly more than once.
A concrete duplication scenario: the relay successfully publishes the event to the broker
(the broker sent an ACK, the event is durably stored), but crashes before
it manages to write `UPDATE outbox SET status='sent'`. After the restart, it still sees
the row as `pending` and publishes it again. The subscriber thus receives
the same event twice.

This is a *deliberate* choice: possible duplication is the price for never losing
an event. **Exactly-once delivery does not exist in distributed systems
in general**: over a lossy channel, the receiver and the sender can never
agree that a message arrived exactly once.
What is achievable is an *exactly-once effect* on the subscriber side,
which the [Idempotent Inbox](#inbox) takes care of.
:::

## 15.03 The `outbox` table schema and Doctrine mapping {#schema}

The outbox table has eleven columns. Each solves a specific operational problem that,
without the column, surfaces only under production load.

The entity below carries Doctrine attributes and sits in the `App\Outbox\Domain` namespace. This
is a pragmatic shortcut. The outbox is an infrastructure pattern; teams that keep strict layering
as described in the [Architectural Styles](/architektonicke-styly#hexagonal) chapter
put the table entity in `Infrastructure`.

:::callout{type="pattern"}
### PHP: the OutboxMessage Doctrine entity {#outbox-message-entity-heading}

:::code{language="php" filename="src/Outbox/Domain/OutboxMessage.php" highlights="11,12"}
<?php

declare(strict_types=1);

namespace App\Outbox\Domain;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'outbox')]
#[ORM\Index(columns: ['status', 'occurred_at'], name: 'idx_outbox_status_time')]
class OutboxMessage
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'uuid', unique: true)]
        public Uuid $id,

        /** Fully qualified class name of the integration event. */
        #[ORM\Column(type: 'string', length: 255)]
        public string $messageType,

        /** Type of the aggregate that emitted the event – routing key for CDC. */
        #[ORM\Column(type: 'string', length: 255)]
        public string $aggregateType,

        /** Aggregate ID – the partition key, keeps per-aggregate ordering. */
        #[ORM\Column(type: 'string', length: 64)]
        public string $aggregateId,

        /** Serialized event payload (JSON_UNESCAPED_UNICODE). */
        #[ORM\Column(type: 'json')]
        public array $payload,

        /** pending | sent | failed */
        #[ORM\Column(type: 'string', length: 16)]
        public string $status = 'pending',

        #[ORM\Column(type: 'datetime_immutable')]
        public \DateTimeImmutable $occurredAt = new \DateTimeImmutable(),

        #[ORM\Column(type: 'integer')]
        public int $attempts = 0,

        // Earliest time of the next attempt. Without it, the relay retries immediately.
        #[ORM\Column(type: 'datetime_immutable')]
        public \DateTimeImmutable $availableAt = new \DateTimeImmutable(),

        #[ORM\Column(type: 'datetime_immutable', nullable: true)]
        public ?\DateTimeImmutable $sentAt = null,

        #[ORM\Column(type: 'text', nullable: true)]
        public ?string $lastError = null,
    ) {}

    public function markSent(\DateTimeImmutable $now): void
    {
        $this->status = 'sent';
        $this->sentAt = $now;
        $this->lastError = null;
    }

    public function markFailed(string $error): void
    {
        $this->attempts += 1;
        $this->status = $this->attempts >= 5 ? 'failed' : 'pending';
        // Without a delay, the next relay iteration picks the row up again at once
        // and all five attempts are used up within a single second.
        $this->availableAt = new \DateTimeImmutable(
            sprintf('+%d seconds', 2 ** $this->attempts),
        );
        $this->lastError = $error;
    }

    public static function fromIntegrationEvent(
        object $event,
        string $aggregateType,
        string $aggregateId,
        callable $serializer,
    ): self {
        return new self(
            id: Uuid::v7(),
            messageType: $event::class,
            aggregateType: $aggregateType,
            aggregateId: $aggregateId,
            payload: $serializer($event),
        );
    }
}
:::
:::

### What each column is for {#vyznam-sloupcu-heading}

| Column | Type | Purpose |
|---|---|---|
| `id` | UUID v7 (16 B) | Primary key; UUID v7 grows with creation time, but the relay orders by `occurred_at`. It does not carry deduplication – that is the job of the `eventId` in the event payload (see Inbox). |
| `message_type` | VARCHAR(255) | FQCN of the integration event (for example, `App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent`). The relay uses it to map the payload back to a PHP class. |
| `aggregate_type` | VARCHAR(255) | Type of the aggregate that emitted the event (`Order`, `Invoice`). Debezium routes to Kafka topics by this column, see [15.05](#relay-cdc-heading). |
| `aggregate_id` | VARCHAR(64) | ID of the specific aggregate instance. It serves as the message key: events of one aggregate end up in the same partition, and therefore in the right order. |
| `payload` | JSON / JSONB | Serialized event state. JSONB in Postgres is preferred – it allows indexing individual fields for debugging. |
| `status` | VARCHAR(16) | Status enum: `pending` (waiting for publish), `sent` (published successfully), `failed` (given up after N attempts, requires manual handling). |
| `occurred_at` | DATETIME | Time the event occurred in the domain transaction. Used for ordering in the relay (best-effort FIFO) and for calculating outbox lag. |
| `attempts` | INT | Number of failed publish attempts. After reaching the threshold (typically 5), the row moves to `failed` and leaves the hot path. |
| `sent_at` | DATETIME NULL | Filled in on the transition to `sent`. Used for compaction (deleting older `sent` rows). |
| `last_error` | TEXT NULL | The last publish error – essential for incident analysis. |
| `available_at` | DATETIME | The time from which the relay may pick the row up again. `markFailed()` pushes it forward exponentially, so a permanently failing message does not burn attempts in every cycle. |

:::callout{type="warn"}
### Mandatory `(status, occurred_at)` index {#index-status-time-heading}

Real implementations often forget it. Without the composite
`(status, occurred_at)` index, the relay does a **full table scan**
on every polling cycle. With an outbox of a million historical `sent`
rows and 100 `pending` ones, a million rows are scanned every 100 ms.
Database CPU jumps toward 100% and polling lag grows steeply.

The index is **composite** in exactly this order: first
`status` (high selectivity: `pending` rows are typically
less than 0.1% of the table), then `occurred_at` (allows `ORDER BY`
without a sort). The Postgres query planner then serves the relay query as an
*Index Scan using idx_outbox_status_time*, on the order of single-digit milliseconds.
:::

:::callout{type="pattern"}
### SQL: Doctrine migration for the outbox table {#migration-heading}

:::code{language="php" filename="migrations/Version20260429120000.php" highlights="52,53"}
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260429120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Outbox table for Transactional Outbox Pattern';
    }

    // The DDL below is for MySQL/MariaDB. It cannot be written portably:
    // #[ORM\Column(type: 'uuid')] maps to BINARY(16) in MySQL,
    // BLOB in SQLite, and a native UUID in PostgreSQL. A hand-written migration
    // must therefore target one platform – or, more reliably, be generated
    // with `doctrine:migrations:diff` from the mapped entity.
    // Default values (status, attempts) live in the entity, not in DEFAULT clauses;
    // otherwise the schema and the mapping drift apart and schema:validate reports it.
    //
    // Watch the precision of time columns: the datetime_immutable type in DBAL 4
    // creates DATETIME without (6) and writes the time without microseconds. A hand-written
    // DATETIME(6) would not help, fractions of a second would never reach it.
    // The relay therefore orders with one-second precision. Sub-second ordering needs
    // a custom DBAL type with the 'Y-m-d H:i:s.u' format and a DATETIME(6) column.
    // The comment sits here, not inside CREATE TABLE – SQL comments in DDL
    // confuse schema introspection.
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE outbox (
                id                BINARY(16)    NOT NULL,
                message_type      VARCHAR(255)  NOT NULL,
                aggregate_type    VARCHAR(255)  NOT NULL,
                aggregate_id      VARCHAR(64)   NOT NULL,
                payload           JSON          NOT NULL,
                status            VARCHAR(16)   NOT NULL,
                occurred_at       DATETIME      NOT NULL,
                attempts          INT           NOT NULL,
                available_at      DATETIME      NOT NULL,
                sent_at           DATETIME      DEFAULT NULL,
                last_error        TEXT          DEFAULT NULL,
                PRIMARY KEY (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->addSql(<<<'SQL'
            CREATE INDEX idx_outbox_status_time
                ON outbox (status, occurred_at)
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE outbox');
    }
}
:::
:::

The migration targets MySQL/MariaDB. A PostgreSQL variant replaces `BINARY(16)`
with `UUID` and `DATETIME` with `TIMESTAMP(0) WITHOUT TIME ZONE`; the `ENGINE`
and `CHARSET` clauses go away. `TIMESTAMPTZ` and `JSONB` would require different types in the mapping
(`datetimetz_immutable`, `jsonb`), otherwise `schema:validate` reports a mismatch. On SQLite, `BINARY(16)` maps to `BLOB`
and `JSON` to `CLOB`. `doctrine:migrations:diff` does this kind of manual rewriting
more reliably. The example is there to explain the structure, not to be copied across
platforms. Also watch out for SQL comments inside `CREATE TABLE`: they confuse SQLite
introspection, and the schema then reports as out of sync.

After the migration, run `php bin/console doctrine:migrations:migrate` and verify
that the index exists:
`SHOW INDEXES FROM outbox WHERE Key_name = 'idx_outbox_status_time'`
(MySQL) or
`SELECT * FROM pg_indexes WHERE indexname = 'idx_outbox_status_time'`
(PostgreSQL). The index often gets lost during schema refactoring, so a regression
test in CI that checks for its existence pays off.

## 15.04 The aggregate publishes, the handler stores to the outbox {#aggregate-publishes}

The aggregate **knows nothing about infrastructure**: it is unaware of RabbitMQ and of the outbox table.
It only emits the list of domain events that follow from the operation
it has just performed. The application handler takes that list and enqueues it in the outbox table *in the same
transaction* in which it stores the aggregate itself.

:::callout{type="pattern"}
### PHP: the Order aggregate produces domain events {#order-aggregate-heading}

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (excerpt – factory for the outbox)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\OrderStatus;
use App\Ordering\Domain\ValueObject\ProductId;
use App\SharedKernel\Domain\AggregateRoot;
use App\SharedKernel\Domain\Currency;
use App\SharedKernel\Domain\Money;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Uid\Uuid;

// An excerpt, not the whole class: only the placeWithItems() factory and the items()
// getter are new. The $items and $status properties and the constructor are here for context, to
// show where the items come from; they are not copied into the class from the chapter
// on aggregate design, or you end up with “Cannot redeclare Order::__construct()”.
//
// placeWithItems() is the book's second canonical factory next to Order::place().
// The Supporting Tactical Patterns chapter shows its own variant for Factory,
// placePhysical(); that one does not belong to the canonical model.
final class Order extends AggregateRoot
{
    /** @var Collection<int, OrderItem> */
    private Collection $items;

    public private(set) OrderStatus $status;

    // The same constructor as in the rest of the book; items are added by a method.
    private function __construct(
        public readonly OrderId $id,
        public readonly CustomerId $customerId,
    ) {
        $this->status = OrderStatus::Draft;
        $this->items = new ArrayCollection();
    }

    /**
     * A second factory next to the canonical Order::place(OrderId, CustomerId);
     * the integration event needs the list of items.
     *
     * It takes primitive rows from the command, not finished OrderItems: those cannot
     * be created from outside, because their constructor requires an existing Order.
     *
     * @param list<array{productId: string, quantity: int, unitPriceInCents: int}> $items
     */
    public static function placeWithItems(CustomerId $customerId, array $items): self
    {
        // place() records OrderPlaced as the first event, just like
        // placeWithFirstItem() in the chapter on aggregate design.
        $order = self::place(OrderId::generate(), $customerId);

        foreach ($items as $item) {
            $order->addItem(
                ProductId::fromString($item['productId']),
                $item['quantity'],
                new Money($item['unitPriceInCents'], Currency::CZK),
            );
        }

        // The order arrived complete – it leaves Draft right away, otherwise
        // the saga could not call markPaid() on it and would get stuck in the first step.
        $order->confirm();

        // From this moment, a process runs over the order. Only the saga
        // releases the lock, whether it ends in success or in compensation.
        $order->lockForSaga();

        return $order;
    }

    // addItem(), totalAmount(), and items(): see the chapter
    // [Aggregate Design](/navrh-agregatu); the handler needs them to build
    // the payload of the integration event.
    /** @return list<OrderItem> */
    public function items(): array
    {
        return $this->items->toArray();
    }
}
:::
:::

:::callout{type="pattern"}
### PHP: the OrderPlacedIntegrationEvent integration event {#domain-event-heading}

This is not the same class as the domain `OrderPlaced` from [DDD Building Blocks](/zakladni-koncepty#domain-events).
That one carries value objects and stays inside the context. What goes into the outbox is an **integration** event:
nothing but primitives, so that it survives serialization, plus an `eventId` for deduplication on the receiver side.
One class for both is not enough. The domain shape cannot be serialized without conversion types,
and the integration shape would drag `array` into the domain in place of `OrderItem`.

:::code{language="php" filename="src/Ordering/Application/IntegrationEvent/OrderPlacedIntegrationEvent.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\IntegrationEvent;

use Symfony\Component\Uid\Uuid;

/**
 * Integration event – immutable, serializable, carries only
 * the data subscribers need. Including its own event_id for
 * deduplication in the Inbox.
 */
final readonly class OrderPlacedIntegrationEvent
{
    public function __construct(
        public Uuid $eventId,
        public string $orderId,
        public string $customerId,
        /** @var list<array{productId: string, quantity: int, unitPriceInCents: int}> */
        public array $items,
        public int $totalAmountCents,
        public \DateTimeImmutable $occurredAt,
    ) {}
}
:::
:::

:::callout{type="pattern"}
### PHP: PlaceOrderHandler – atomic write of the order and the outbox {#place-order-handler-heading}

The command is a plain DTO with primitives. It comes from the HTTP layer, where value objects
do not exist yet:

:::code{language="php" filename="src/Ordering/Application/Command/PlaceOrder.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Command;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PlaceOrder
{
    /**
     * @param list<array{productId: string, quantity: int, unitPriceInCents: int}> $items
     */
    public function __construct(
        #[Assert\Uuid]
        public string $customerId,

        // Without these rules, the check happens only in a value object
        // inside the aggregate. The attributes alone do not determine the HTTP status, though:
        // Messenger's ValidationFailedException carries none, so the controller
        // has to catch it (see CQRS, section 12.12) and translate it to 422. Otherwise
        // it bubbles up as a 500, just from a different place.
        #[Assert\Count(min: 1)]
        #[Assert\All([
            new Assert\Collection([
                // NotBlank is not redundant here: Assert\Uuid lets an empty string
                // pass without a violation, so a missing productId would
                // fail only in the value object, as a 500.
                'productId' => [new Assert\NotBlank(), new Assert\Uuid()],
                'quantity' => [new Assert\Positive()],
                'unitPriceInCents' => [new Assert\PositiveOrZero()],
            ]),
        ])]
        public array $items,
    ) {}
}
:::


:::code{language="php" filename="src/Ordering/Application/Handler/PlaceOrderHandler.php" highlights="31,32,40,41,42,48,57,65,92,93,94,95,96,97,98,99"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Handler;

use App\Ordering\Application\Command\PlaceOrder;
use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\Repository\OrderRepository;
use App\Outbox\Application\IntegrationEventSerializer;
use App\Outbox\Application\OutboxRepository;
use App\Outbox\Domain\OutboxMessage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use App\Ordering\Domain\Model\OrderItem;
use App\Ordering\Domain\Event\OrderConfirmed;
use App\Ordering\Domain\Event\OrderItemAdded;
use App\Ordering\Domain\Event\OrderPlaced;
use App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent;
use App\Ordering\Domain\ValueObject\CustomerId;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class PlaceOrderHandler
{
    public function __construct(
        private OrderRepository $orders,
        private OutboxRepository $outbox,
        private EntityManagerInterface $em,
        private IntegrationEventSerializer $serializer,
        #[Target('event.bus')]
        private MessageBusInterface $eventBus,
    ) {}

    public function __invoke(PlaceOrder $command): OrderId
    {
        // wrapInTransaction guarantees atomicity:
        // either the order and all outbox rows are written, or nothing is.
        return $this->em->wrapInTransaction(function () use ($command): OrderId {
            $order = Order::placeWithItems(
                CustomerId::fromString($command->customerId),
                $command->items,
            );

            $this->orders->save($order);

            // The domain event does not go into the outbox directly: it carries value
            // objects that would serialize as {"value":"01a0…"}.
            // At the context boundary, it is translated into the integration shape.
            foreach ($order->releaseEvents() as $event) {
                // Listeners inside the Ordering context receive every domain
                // event synchronously, still in the same transaction (see the
                // DDD Building Blocks chapter). The outbox handles only what leaves the process.
                $this->eventBus->dispatch($event);

                // placeWithItems() records several events: place() OrderPlaced,
                // addItem() OrderItemAdded, and confirm() OrderConfirmed. Only OrderPlaced
                // has an integration shape – it carries the whole order including
                // the items, so on its own it is enough for subscribers in other contexts.
                // The partial events stay inside the Ordering context; an unknown
                // event is a translation bug, not something to skip silently.
                $integrationEvent = match (true) {
                    $event instanceof OrderItemAdded,
                    $event instanceof OrderConfirmed => null,
                    $event instanceof OrderPlaced => new OrderPlacedIntegrationEvent(
                        eventId: Uuid::v7(),
                        orderId: $event->orderId->value,
                        customerId: $event->customerId->value,
                        items: array_map(
                            static fn (OrderItem $i): array => [
                                'productId' => $i->productId->value,
                                'quantity' => $i->quantity,
                                'unitPriceInCents' => $i->unitPrice->amountInCents,
                            ],
                            $order->items(),
                        ),
                        totalAmountCents: $order->totalAmount()->amountInCents,
                        occurredAt: $event->occurredAt,
                    ),
                    default => throw new \LogicException(
                        'Missing integration translation for ' . $event::class,
                    ),
                };

                if ($integrationEvent === null) {
                    continue;
                }

                $this->outbox->store(
                    OutboxMessage::fromIntegrationEvent(
                        $integrationEvent,
                        aggregateType: 'Order',
                        aggregateId: $order->id->value,
                        serializer: $this->serializer->serialize(...),
                    ),
                );
            }

            return $order->id;
        });
    }
}
:::
:::

`$this->em->wrapInTransaction(...)` opens a transaction, runs the callback, and at the end
flushes and commits. When an exception escapes the callback, it rolls the transaction back. The Messenger
`doctrine_transaction` middleware works the same way: it wraps
the whole handler in one transaction. The canonical `messenger.yaml` from the [CQRS chapter](/cqrs#messenger-config-heading)
has it on `command.bus`, so `wrapInTransaction` in the handler is redundant there. What remains
of it is a nested savepoint and uncertainty about where the commit actually happens.
The example keeps it so that the pattern reads clearly even without knowing the bus
configuration; in your own project, the transaction belongs in one place.

:::callout{type="pattern"}
### PHP: IntegrationEventSerializer – neutral conversion to JSON {#serializer-heading}

:::code{language="php" filename="src/Outbox/Application/IntegrationEventSerializer.php"}
<?php

declare(strict_types=1);

namespace App\Outbox\Application;

use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final readonly class IntegrationEventSerializer
{
    public function __construct(
        private NormalizerInterface $normalizer,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function serialize(object $event): array
    {
        $payload = $this->normalizer->normalize($event, 'json');

        if (!is_array($payload)) {
            throw new \RuntimeException(
                sprintf('Integration event %s did not normalize to array.', $event::class),
            );
        }

        return $payload;
    }
}
:::
:::

:::callout{type="pattern"}
### PHP: the OutboxRepository interface {#repo-interface-heading}

:::code{language="php" filename="src/Outbox/Application/OutboxRepository.php"}
<?php

declare(strict_types=1);

namespace App\Outbox\Application;

use App\Outbox\Domain\OutboxMessage;
use Symfony\Component\Uid\Uuid;

interface OutboxRepository
{
    public function store(OutboxMessage $message): void;

    /** @return list<OutboxMessage> */
    public function fetchPending(int $limit = 100): array;

    public function markSent(Uuid $id): void;

    public function markFailed(Uuid $id, string $error): void;
}
:::
:::

The Doctrine adapter is short, but it has two spots that are often overlooked. `store()`
must not flush, because the application wrapper holds the transaction. `fetchPending()`
must also filter by `availableAt`, otherwise the backoff from `markFailed()` means nothing.

:::code{language="php" filename="src/Outbox/Infrastructure/DoctrineOutboxRepository.php"}
<?php

declare(strict_types=1);

namespace App\Outbox\Infrastructure;

use App\Outbox\Application\OutboxRepository;
use App\Outbox\Domain\OutboxMessage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineOutboxRepository implements OutboxRepository
{
    public function __construct(private EntityManagerInterface $em) {}

    public function store(OutboxMessage $message): void
    {
        // No flush. The message must reach the DB in the same transaction
        // as the aggregate change – the caller takes care of the commit.
        $this->em->persist($message);
    }

    public function fetchPending(int $limit = 100): array
    {
        return $this->em->createQuery(
            "SELECT m FROM " . OutboxMessage::class . " m
              WHERE m.status = 'pending' AND m.availableAt <= :now
           ORDER BY m.occurredAt ASC"
        )
            ->setParameter('now', new \DateTimeImmutable())
            ->setMaxResults($limit)
            ->getResult();
    }

    public function markSent(Uuid $id): void
    {
        $this->em->find(OutboxMessage::class, $id)?->markSent(new \DateTimeImmutable());
        $this->em->flush();
    }

    public function markFailed(Uuid $id, string $error): void
    {
        // Here, by contrast, the flush belongs: the relay runs outside the domain transaction,
        // and the result of the attempt must be visible even if the next message fails.
        $this->em->find(OutboxMessage::class, $id)?->markFailed($error);
        $this->em->flush();
    }
}
:::

## 15.05 Relay process – two variants {#relay}

The outbox table publishes nothing by itself. It needs a relay process that, at some
cadence, selects pending rows and sends them to the broker. The microservices.io catalog
knows two named patterns for this. **Polling Publisher** reads the outbox table with a query,
and its single but substantial advantage is that it works on top of any SQL database.
**Transaction Log Tailing** reads the database's transaction log instead of querying, that is, the Postgres WAL
or the MySQL binlog. The first pattern is implemented as a Symfony Console command, the second as
a Debezium connector on top of Kafka.

### Variant A: Polling Publisher (Symfony Console command) {#relay-polling-heading}

The polling worker is an ordinary Symfony Console command that, in an inner loop, calls
`fetchPending()`, publishes the rows, and marks them as `sent`.
It is started from `supervisord`, `systemd`, or a Kubernetes
Deployment as a permanently running process. The loop has a time limit; when it
expires, the process exits cleanly and the process manager starts it again.
`messenger:consume --time-limit` uses the same pattern; a periodic restart
keeps the memory of a long-running PHP process under control.

:::callout{type="pattern"}
### PHP: OutboxDispatchCommand {#dispatch-command-heading}

:::code{language="php" filename="src/Outbox/Infrastructure/Console/OutboxDispatchCommand.php"}
<?php

declare(strict_types=1);

namespace App\Outbox\Infrastructure\Console;

use App\Outbox\Application\OutboxRepository;
use App\Outbox\Application\OutboxMessageFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

#[AsCommand(
    name: 'app:outbox:dispatch',
    description: 'Polls the outbox table and publishes pending events to the broker.',
)]
final class OutboxDispatchCommand extends Command
{
    public function __construct(
        private readonly OutboxRepository $outbox,
        // #[Target] selects a specific bus. Without it, you get default_bus,
        // i.e. command.bus – the integration event has no handler there, Messenger
        // drops it after the retries run out, and the outbox loses its purpose.
        #[Target('event.bus')]
        private readonly MessageBusInterface $bus,
        private readonly OutboxMessageFactory $factory,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'time-limit',
            null,
            InputOption::VALUE_REQUIRED,
            'After how many seconds the process exits (the process manager starts it again).',
            3600,
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $deadline = time() + (int) $input->getOption('time-limit');
        $backoff = 1; // seconds to wait during a broker outage

        while (time() < $deadline) {
            $batch = $this->outbox->fetchPending(limit: 100);

            if ($batch === []) {
                usleep(100_000); // 100 ms polling interval

                continue;
            }

            foreach ($batch as $row) {
                try {
                    $message = $this->factory->reconstitute($row);

                    // The eventId for deduplication in the Inbox travels in the payload
                    // (OrderPlacedIntegrationEvent::$eventId) – no stamp is needed.
                    $this->bus->dispatch(
                        $message,
                        // The transport name must exist in messenger.yaml;
                        // an invalid one ends with “sender is not in the senders
                        // locator,” and the row is marked failed only after the attempts run out.
                        [new TransportNamesStamp(['async_events'])],
                    );

                    $this->outbox->markSent($row->id);
                } catch (TransportException $e) {
                    // The broker is unavailable; the message is not at fault. The row stays
                    // pending without a counted attempt; the worker abandons the batch
                    // and waits with a growing backoff (see Backpressure in 15.07).
                    $output->writeln(sprintf(
                        '<error>[outbox] broker unavailable, retrying in %d s – %s</error>',
                        $backoff,
                        $e->getMessage(),
                    ));
                    sleep($backoff);
                    $backoff = min($backoff * 2, 30);

                    continue 2;
                } catch (\Throwable $e) {
                    // An error of the specific message (unknown type, denormalization):
                    // markFailed() counts this one in attempts and delays it with backoff.
                    $this->outbox->markFailed($row->id, $e->getMessage());

                    $output->writeln(sprintf(
                        '<error>[outbox] %s – %s</error>',
                        $row->id,
                        $e->getMessage(),
                    ));
                }
            }

            // Otherwise, processed rows would stay in the Identity Map until the process
            // ends: memory grows, and every flush() walks through all entities.
            $this->em->clear();

            $backoff = 1;
            $output->writeln(sprintf('[outbox] dispatched %d messages', count($batch)));
        }

        return Command::SUCCESS; // clean exit – supervisord starts it again
    }
}
:::
:::

`OutboxMessageFactory` handles the conversion back. It is not a purely mechanical inverse
of the serializer: denormalization needs to know the target class, so it relies on a whitelist.
The whitelist also serves as a security measure. Without it, the `message_type` from the database
would decide which class the application instantiates:

:::code{language="php" filename="src/Outbox/Application/OutboxMessageFactory.php"}
<?php

declare(strict_types=1);

namespace App\Outbox\Application;

use App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent;
use App\Outbox\Domain\OutboxMessage;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

final readonly class OutboxMessageFactory
{
    /**
     * Whitelist of types the relay may instantiate. A new integration event
     * means a new row here – otherwise it ends up in the dead-letter queue, not in the application.
     *
     * @var array<string, class-string>
     */
    private const ALLOWED = [
        OrderPlacedIntegrationEvent::class => OrderPlacedIntegrationEvent::class,
    ];

    public function __construct(
        private DenormalizerInterface $denormalizer,
    ) {}

    public function reconstitute(OutboxMessage $message): object
    {
        $class = self::ALLOWED[$message->messageType] ?? null;

        if ($class === null) {
            throw new \RuntimeException(
                sprintf('Unknown message_type "%s" in outbox.', $message->messageType),
            );
        }

        return $this->denormalizer->denormalize($message->payload, $class, 'json');
    }
}
:::

The integration event denormalizes without trouble precisely because it carries nothing but primitives.
A domain event with value objects would end here with the message
*“Cannot create an instance of `OrderId` from serialized data because its constructor
requires the following parameters to be present: `$value`”*. That is another reason the integration shape
is what crosses the boundary.

:::callout{type="warn"}
### After a Doctrine exception, the EntityManager is closed {#closed-em-heading}

The listing above has one trap that only production reveals. `catch (\Throwable $e)`
calls `markFailed()` on the same EntityManager. If Doctrine threw the exception,
the EM is closed after the rollback, and `markFailed()` ends with
`EntityManagerClosed`. The worker crashes in the first cycle in which
the database fails, even though the code looks as if it handles errors.

The ORM documentation is unambiguous here: the next unit of work after an exception belongs to a new
EntityManager. In the `catch` block, you therefore first call
`resetManager()` on `ManagerRegistry`, which the listing does not inject yet, and only
then write the row state, or you keep
a separate DBAL connection outside the ORM for status updates.
:::

:::callout{type="pattern"}
### supervisord configuration for the outbox dispatch {#supervisor-heading}

:::code{language="bash" filename="/etc/supervisor/conf.d/outbox-dispatch.conf"}
; /etc/supervisor/conf.d/outbox-dispatch.conf
[program:outbox-dispatch]
command=php /var/www/app/bin/console app:outbox:dispatch --time-limit=3600
autostart=true
autorestart=true
startsecs=2                 ; the process runs for an hour, so the start is always “successful”
stopwaitsecs=10
stdout_logfile=/var/log/outbox-dispatch.log
stderr_logfile=/var/log/outbox-dispatch.err
user=www-data
numprocs=1                  ; a single worker – no duplicate polling
process_name=%(program_name)s

; The command polls in an inner loop (100 ms interval) and after an hour
; (--time-limit=3600) exits cleanly on its own. autorestart=true then
; starts it again – the same pattern as messenger:consume --time-limit.
:::
:::

:::callout{type="warn"}
### Watch out: the relay must be a **single worker** {#single-worker-heading}

Always run the polling worker as a **singleton** (`numprocs=1`
in supervisor, `replicas: 1` in a Kubernetes Deployment, or leader
election through a Redis lock). Two parallel workers reading the same outbox table
cause a **double publish**. Every event is sent twice at the same moment,
the broker load grows linearly with the number of replicas, and the Inbox has to filter out more duplicates.

Once one worker is no longer enough, reach for
`SELECT ... FOR UPDATE SKIP LOCKED` in Postgres or MySQL 8. Each
worker then reserves its own batch of rows. One PHP process handles on the order of hundreds to low thousands of messages per second.
For each one, it does deserialization, a publish with a wait for the ACK, and a row UPDATE,
so the result is determined by the latency of the broker and the database, not by PHP.
There is no universal value; measure the concrete number on your own
configuration.
:::

### Variant B: CDC / Debezium {#relay-cdc-heading}

**Change Data Capture** (CDC) is canonically *Transaction Log Tailing*: instead of
an application poller, it reads the Postgres WAL (*Write-Ahead Log*) or the MySQL binlog
and streams every `INSERT` into the outbox table straight to Kafka. The standard tool
is [Debezium](https://debezium.io), a plugin for Kafka Connect that
acts as a logical replication subscriber of the database.

The application writes a row to `outbox`, Debezium sees that `INSERT`
in the transaction log, creates a Kafka record, and sends it to the corresponding topic.
After that, the row no longer changes; the table works as an append-only log.

| Aspect | Polling Publisher (A) | Transaction Log Tailing / Debezium (B) |
|---|---|---|
| Latency | 50–500 ms (polling interval) | single to tens of ms (push from the WAL) |
| Operational complexity | 1× console command + supervisor | Kafka + Kafka Connect + Debezium connector + monitoring of 4 processes |
| Choice of broker | Any (RabbitMQ, SQS, Redis, Doctrine async) | Kafka only (or Pulsar, Kinesis through an adapter) |
| Scale-out | hundreds to low thousands of messages/s per worker, linear with replicas via SKIP LOCKED | set by Kafka, two orders of magnitude higher |
| Ordering guarantee | Best-effort by `occurred_at` | Per partition by `aggregate_id` |
| Operational risk | A stuck worker = growing lag | A stuck connector holds the replication slot, and the WAL piles up on the primary database's disk |
| Recommended for | A typical Symfony project | Multi-tenant SaaS, financial systems, IoT |

The rest of the book works with variant A. It gives a typical Symfony project sufficient
reliability without a Kafka stack that would otherwise be added only for the outbox.
Debezium pays off only once roughly five Kafka
consumers already run in production and outbox lag starts to become a bottleneck.

In terms of configuration, it is a Kafka Connect connector (REST API, or declaratively through
the Strimzi operator). Its core is the **Outbox Event Router** transformation
(`io.debezium.transforms.outbox.EventRouter`). It has its own idea
of the table schema, which is worth knowing before the connector is deployed:

- It routes by the `aggregatetype` column, not by event type. The default topic
  is `outbox.event.<aggregatetype value>`, so for the value `Order` it is
  `outbox.event.Order`, not a topic named after the `OrderPlaced` class.
- The Kafka message key is `aggregateid`. That is exactly where ordering within a partition comes from.
- The `id` column travels as a message header, and the documentation offers it directly
  for deduplication on the consumer side.
- The SMT (single message transform) automatically filters out `DELETE` operations on the outbox table. The canonical
  Debezium model therefore inserts the row and deletes it right away; the `status` column
  plays no part in it at all.

So the application side does not stay unchanged. The schema from [15.03](#schema)
has the columns `aggregate_type` and `aggregate_id` with an underscore, plus a status model.
Moving to variant B therefore means either renaming the columns to match the SMT's default
expectations or remapping the `route.by.field` and `table.field.event.*` options.
The status column also needs a decision: either `status` stays for the audit trail
and the connector ignores it, or the table moves to the insert-and-delete
model, which needs no compaction.

For Postgres, logical replication comes on top of that. The connector's default `plugin.name`
is `decoderbufs`, which requires a server extension; `pgoutput` has been native in Postgres
since version 10, and is therefore more common in practice. Logical replication requires `wal_level = logical`
and, for the connector user, the `CREATE` privilege to create the publication.

*Source: Debezium documentation –
[Outbox Event Router](https://debezium.io/documentation/reference/stable/transformations/outbox-event-router.html)
(Red Hat, 2019+).*

### Doctrine transport as an outbox without a custom table {#doctrine-transport-outbox-heading}

Symfony Messenger offers a third path, with neither a custom outbox table
nor a relay command. The `doctrine://default` transport stores messages in the
`messenger_messages` table in the **same database** where the domain state lives. Atomicity
is provided by the `doctrine_transaction` middleware on the **command bus**: the transaction
the middleware opens around the command handler wraps both the aggregate save
and the event dispatch to the doctrine transport. The precondition is that the transport uses
the same DB connection as the domain state, i.e. the `default` entity manager. The dual-write
problem disappears: either the order and the message are committed, or nothing is. The
`messenger:consume async_events` worker then picks the message up and processes it. It does not forward it
to an external broker by itself; that takes a custom handler or the relay from the previous sections.

:::callout{type="pattern"}
### YAML: routing the event to the Doctrine transport {#doctrine-transport-routing-heading}

:::code{language="yaml" filename="config/packages/messenger.yaml (excerpt – full configuration in the CQRS chapter)" highlights="6,10,13"}
framework:
    messenger:
        buses:
            command.bus:
                middleware:
                    - doctrine_transaction   # the handler's transaction wraps the aggregate and the event dispatch

        transports:
            async_events:
                dsn: 'doctrine://default'    # the same connection as the domain state (default EM)

        routing:
            # The handler dispatches the integration shape, not the domain event.
            App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent: async_events
:::
:::

In this variant, `PlaceOrderHandler` does not store the integration event in the outbox. It dispatches it
directly, and routing sends it to the doctrine transport:

:::code{language="php" filename="src/Ordering/Application/Handler/PlaceOrderHandler.php (excerpt – variant with the doctrine transport)"}
// Instead of $this->outbox->store(OutboxMessage::fromIntegrationEvent(...)):
$this->eventBus->dispatch($integrationEvent);
:::

The Symfony documentation never calls this configuration an outbox; the word does not appear in it.
The atomicity is real, though. `DoctrineTransactionMiddleware` opens a transaction on
the entity manager's connection, runs the handler, then flushes and commits. The doctrine transport's
`Connection::send()` is a plain `INSERT` on the same connection and does not open its own isolated
transaction. The message write and the aggregate flush therefore commit together.

:::callout{type="warn"}
### Two configuration traps of the doctrine transport as an outbox {#doctrine-transport-traps-heading}

**`DispatchAfterCurrentBusStamp`.** According to the docblock of `DispatchAfterCurrentBusMiddleware`,
if the middleware is registered before `doctrine_transaction`, messages
sub-dispatched with this stamp are handled only after the Doctrine transaction commits.
At the same time, the documentation recommends registering `dispatch_after_current_bus` precisely
before `doctrine_transaction`. Whoever combines this advice with the doctrine transport
as an outbox gets the dual write back: the message leaves outside the transaction that
stored the aggregate.

**`auto_setup`.** The transport creates the `messenger_messages` table by itself only when
no transaction is running on the connection. Inside a transaction, `TableNotFoundException`
falls through and the handler crashes. So create the table with a migration and turn `auto_setup`
off. The documentation independently recommends this for regular production operation as well.
:::

The convenience comes at a threefold cost. The format of the stored message is tied to Messenger: the payload
serializes the envelope including stamps, so nobody outside Symfony can reasonably read it.
Auditability and retention are worse than with a custom outbox table: the worker deletes processed
rows, so there is no `sent` status, no `last_error`, and no history for
incident analysis. And Messenger determines the table schema; the migration only
adopts it.

For smaller systems, this is still the simplest correct choice: dual write is
solved, and the code shrinks to configuration and one worker. A custom outbox table
pays off only where you need an audit trail, controlled retention, or publishing
to a broker outside Messenger.

### Message ordering: best-effort, not a guarantee {#relay-ordering-heading}

`ORDER BY occurred_at` suggests more than it can deliver. For the Polling Publisher, the microservices.io catalog
lists the drawback “tricky to publish events in order,” and in this
implementation three reasons come together at once. The `occurred_at` value is created in the PHP process,
so across instances it is subject to clock skew. With equal values, the order is not
defined at all. And with the column's one-second precision (see the comment
in the [migration](#migration-heading)), ties are no exception. Finally, the relay publishes
row by row, so a failure in the middle of a batch lets a later event through before an earlier one.

Reliable ordering can be kept only per aggregate, and only when the message key carries it.
That is why the schema has `aggregate_id`. In Kafka, it determines the partition, within which
ordering is guaranteed. Global ordering across aggregates does not exist, and domain
logic must not rely on it.

The `status = 'pending'` filter, on the other hand, is not affected by the *gap problem* described in the
[Event Sourcing](/event-sourcing#auto-increment-gap-heading) chapter. That problem afflicts a relay
that keeps a checkpoint on an auto-increment ID: a transaction with a lower ID can commit
later, and the relay, past its advanced checkpoint, never reads it. An outbox table with a status
column has no checkpoint. A row becomes visible only after the commit and stays `pending`
until the relay publishes it. A delayed commit shows up in one of the next cycles.

## 15.06 Idempotent Inbox – the subscriber side {#inbox}

The outbox provides at-least-once delivery, so the subscriber **must** expect
to receive the same event more than once. When the handler's side effect is not idempotent (typically
`UPDATE counter SET value = value + 1`), a duplicate immediately shows up as
a wrong read model state. The customer sees CZK 200 in the account instead of CZK 100, the number
of orders doubles, and the email arrives twice.

The solution has two names in the catalogs. microservices.io lists the pattern as **Idempotent
Consumer** and recommends a table of processed messages with a composite key
`(subscriberId, messageID)`. Older is the **Idempotent Receiver** from *Enterprise
Integration Patterns* (Hohpe & Woolf, 2003): a receiver designed to tolerate the same
message more than once. This chapter sticks with the working name **Idempotent Inbox**.

The implementation mirrors the outbox: an `inbox` table in the subscriber's database
with a composite UNIQUE constraint on the pair `(event_id, consumer)`. Before
processing an event, the handler checks whether the pair is already in the inbox. If it is,
the handler acks to the broker and stops. If not, it runs its logic and, in the *same transaction*,
inserts a new row into the inbox. The UNIQUE constraint serves as a safeguard against
race conditions.

:::diagram{fig="15.6-A" title="Idempotent Inbox – deduplication on the subscriber side" src="images/diagrams/14_outbox/inbox_idempotency.svg"}
:::

:::callout{type="pattern"}
### PHP: the InboxMessage Doctrine entity {#inbox-message-entity-heading}

:::code{language="php" filename="src/Inbox/Domain/InboxMessage.php" highlights="11,12"}
<?php

declare(strict_types=1);

namespace App\Inbox\Domain;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'inbox')]
#[ORM\UniqueConstraint(name: 'uniq_inbox_event_consumer', columns: ['event_id', 'consumer'])]
class InboxMessage
{
    public function __construct(
        /** Surrogate PK – deduplication is carried by the composite UNIQUE above. */
        #[ORM\Id]
        #[ORM\Column(type: 'uuid', unique: true)]
        public Uuid $id,

        #[ORM\Column(type: 'uuid')]
        public Uuid $eventId,

        #[ORM\Column(type: 'string', length: 64)]
        public string $consumer,

        #[ORM\Column(type: 'datetime_immutable')]
        public \DateTimeImmutable $processedAt = new \DateTimeImmutable(),
    ) {}

    public static function record(Uuid $eventId, string $consumer): self
    {
        return new self(id: Uuid::v7(), eventId: $eventId, consumer: $consumer);
    }
}
:::
:::

:::callout{type="pattern"}
### PHP: the InboxRepository interface {#inbox-repository-heading}

:::code{language="php" filename="src/Inbox/Application/InboxRepository.php"}
<?php

declare(strict_types=1);

namespace App\Inbox\Application;

use Symfony\Component\Uid\Uuid;

interface InboxRepository
{
    public function isProcessed(Uuid $eventId, string $consumer): bool;

    public function markProcessed(Uuid $eventId, string $consumer): void;
}
:::

The `InboxMessage` entity serves to map the schema, but the write deliberately goes through DBAL,
not through the ORM. The inbox's only job is to write the `(eventId, consumer)` pair
under a unique index, and that does not need a Unit of Work:

:::code{language="php" filename="src/Inbox/Infrastructure/DbalInboxRepository.php"}
<?php

declare(strict_types=1);

namespace App\Inbox\Infrastructure;

use App\Inbox\Application\InboxRepository;
use Doctrine\DBAL\Connection;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

final readonly class DbalInboxRepository implements InboxRepository
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function isProcessed(Uuid $eventId, string $consumer): bool
    {
        // The 'uuid' type converts the value to the platform's form: BINARY(16) in MySQL,
        // a native UUID in PostgreSQL. In MySQL, a bare string would never match the stored
        // value, and every message would pass as new.
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM inbox WHERE event_id = :id AND consumer = :consumer',
            ['id' => $eventId, 'consumer' => $consumer],
            ['id' => UuidType::NAME],
        );
    }

    public function markProcessed(Uuid $eventId, string $consumer): void
    {
        // UniqueConstraintViolationException is deliberately not caught here.
        // Under concurrency, it must bring down the subscriber's whole transaction, side
        // effect included; Messenger retries the message, and the second time
        // isProcessed() stops it. A swallowed exception would, on MySQL, let
        // the duplicate effect commit too, and UNIQUE would stop being a safeguard.
        $this->connection->insert('inbox', [
            // InboxMessage has its own PK without #[ORM\GeneratedValue],
            // so the writing side must supply it.
            'id'           => Uuid::v7(),
            'event_id'     => $eventId,
            'consumer'     => $consumer,
            'processed_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ], [
            'id'       => UuidType::NAME,
            'event_id' => UuidType::NAME,
        ]);
    }
}
:::
:::

:::callout{type="pattern"}
### PHP: OrderPlacedReadModelUpdater with an inbox check {#read-model-updater-heading}

The read model port is narrow. The subscriber only writes through it, never reads:

:::code{language="php" filename="src/Reporting/Application/ReadModelStore.php"}
<?php

declare(strict_types=1);

namespace App\Reporting\Application;

interface ReadModelStore
{
    /**
     * Upsert – processing the same event a second time must not break anything.
     *
     * @param list<array{productId: string, quantity: int, unitPriceInCents: int}> $items
     */
    public function upsertOrderRow(
        string $orderId,
        string $customerId,
        array $items,
        \DateTimeImmutable $placedAt,
    ): void;
}
:::

The port's implementation is a single DBAL statement. This read model belongs to `Reporting`
and differs from `order_dashboard` in the CQRS chapter: the dashboard tracks
the order's status, while reporting keeps its items. Both subscribe to `OrderPlacedIntegrationEvent`,
and that is fine. One event commonly feeds several projections, each in its own context.

:::code{language="php" filename="src/Reporting/Infrastructure/DbalReadModelStore.php"}
<?php

declare(strict_types=1);

namespace App\Reporting\Infrastructure;

use App\Reporting\Application\ReadModelStore;
use Doctrine\DBAL\Connection;

final readonly class DbalReadModelStore implements ReadModelStore
{
    public function __construct(private Connection $connection) {}

    public function upsertOrderRow(
        string $orderId,
        string $customerId,
        array $items,
        \DateTimeImmutable $placedAt,
    ): void {
        $this->connection->executeStatement(
            'INSERT INTO reporting_orders (order_id, customer_id, items, placed_at)
             VALUES (:orderId, :customerId, :items, :placedAt)
             ON CONFLICT (order_id) DO UPDATE SET
                items = excluded.items, customer_id = excluded.customer_id',
            [
                'orderId'    => $orderId,
                'customerId' => $customerId,
                'items'      => json_encode($items, JSON_THROW_ON_ERROR),
                'placedAt'   => $placedAt->format('Y-m-d H:i:s'),
            ],
        );
    }
}
:::

This upsert does not need a condition on `updated_at`: a single event fills the row, so
there is nothing it could race against. The table is created by a migration and belongs in `schema_filter` for the same
reason as `order_dashboard`:

:::code{language="sql" filename="migrations/Version20260906120000.php (excerpt)"}
-- PostgreSQL. The primary key is also the ON CONFLICT (order_id) target in the upsert above.
CREATE TABLE reporting_orders (
    order_id    UUID         NOT NULL,
    customer_id UUID         NOT NULL,
    items       JSONB        NOT NULL,
    placed_at   TIMESTAMP(0) NOT NULL,
    PRIMARY KEY (order_id)
);

-- Reporting queries a customer's orders, not a single order.
CREATE INDEX idx_reporting_customer ON reporting_orders (customer_id, placed_at);
:::

:::code{language="php" filename="src/Reporting/Application/Subscriber/OrderPlacedReadModelUpdater.php" highlights="28,29,30,31,48"}
<?php

declare(strict_types=1);

namespace App\Reporting\Application\Subscriber;

use App\Inbox\Application\InboxRepository;
use App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent;
use App\Reporting\Application\ReadModelStore;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

// The projection runs before the saga for the same reason as the dashboard in the chapter
// on CQRS – on a synchronous bus, the order matters.
#[AsMessageHandler(bus: 'event.bus', priority: 10)]
final readonly class OrderPlacedReadModelUpdater
{
    private const string CONSUMER = 'reporting.order_placed';

    public function __construct(
        private InboxRepository $inbox,
        private ReadModelStore $readModel,
        private EntityManagerInterface $em,
    ) {}

    public function __invoke(OrderPlacedIntegrationEvent $event): void
    {
        $this->em->wrapInTransaction(function () use ($event): void {
            // 1) Idempotency check – a duplicate is acked without a side effect.
            if ($this->inbox->isProcessed($event->eventId, self::CONSUMER)) {
                return;
            }

            // 2) The subscriber's own logic – typically a read model upsert.
            $this->readModel->upsertOrderRow(
                orderId: $event->orderId,
                customerId: $event->customerId,
                items: $event->items,
                placedAt: $event->occurredAt,
            );

            // 3) Inbox record in the same transaction.
            // The UNIQUE constraint is a safeguard against a race condition:
            // when two workers receive the same event in parallel,
            // the second gets UniqueConstraintViolationException, the transaction
            // rolls back, and Messenger retries the message – the second time,
            // isProcessed() in step 1 stops it.
            $this->inbox->markProcessed($event->eventId, self::CONSUMER);
        });
    }
}
:::
:::

The `consumer` column is in the inbox table for a reason. The same `event_id`
is processed by several subscribers (Reporting, Notifications, Search index), and each
needs to keep *its own* “already processed” state. Without the
`consumer` column, the second subscriber would hit the first one's UNIQUE constraint and would
never process the event. The UNIQUE is therefore the composite `(event_id, consumer)`,
not `event_id` alone.

:::callout{type="note"}
### Exactly-once effect vs. exactly-once delivery {#exactly-once-effect-heading}

Broker marketing materials sometimes promise “exactly-once delivery.” Such a
guarantee **does not exist in a distributed system**. Delivery over an unreliable
channel is confirmed by the receiver with a message that can itself be lost, so the sender
never knows whether to send again. The outbox together with the inbox provides
an *exactly-once effect on the subscriber side*. A message can reach the
broker and leave it more than once, but a side effect in the same database (a read
model update) happens *exactly once*, because the inbox record and the effect commit in one
transaction. For external effects (an email, a payment), the inbox only reduces duplication. When the process
crashes after sending and before the commit, the effect repeats. Only the receiver's
idempotency makes it happen exactly once, typically an `Idempotency-Key` at the payment gateway
(see [Idempotency at the HTTP API boundary](#idempotency-api)).

Helland's 2007 paper sums up the same idea briefly: the world delivers
at-least-once, and only the application creates the appearance of exactly-once.
:::

:::callout{type="note"}
### Idempotency at the HTTP API boundary {#idempotency-api}

Duplicate writes also arise one layer up, outside the broker: on a timeout, the client
repeats `POST /orders` and the server creates two orders. That is no longer a job
for the outbox or the inbox, but for the HTTP layer. The standard solution is the
`Idempotency-Key` header following the [Stripe specification](https://docs.stripe.com/api/idempotent_requests),
which the IETF draft
[draft-ietf-httpapi-idempotency-key-header](https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/) also adopts.
Deduplication at the level of Messenger handlers is covered in the
[DDD in Practice – Where It Hurts](/ddd-v-praxi-kde-to-boli#b3-idempotence) chapter.
:::

### Inbox table retention {#inbox-retention-heading}

The inbox grows just like the outbox; it is only forgotten more often. Every processed message
leaves a row in it, and nothing deletes it. After a year in operation, the safeguard against duplicates
can become the largest table in the subscriber's database.

The minimum retention is set by how long the broker can still deliver a message:
the maximum message TTL plus the longest retry window of the relay process. A row older than
that sum has nothing left to deduplicate. The usual choice is 30 days – safely above the common setting of both limits.
Deletion uses the same batch cron as the outbox.
Choosing a retention shorter than the real retry window opens a hole: a delayed message
passes as new.

## 15.07 Operational aspects {#provoz}

In a development environment, the outbox works without maintenance. Production brings four
operational questions: how to measure lag, how to keep the table small, what to do with permanently failing
rows, and how to monitor that nothing has been forgotten.

### Outbox lag {#outbox-lag-heading}

**Outbox lag** is the time an event spends in the `pending` state before the relay
sends it to the broker. The age of the oldest pending row serves as the alerting metric.

:::callout{type="pattern"}
### SQL: measuring outbox lag {#lag-query-heading}

:::code{language="sql" filename="snippet.sql"}
-- Current lag: the oldest pending event in seconds.
SELECT
    EXTRACT(EPOCH FROM (NOW() - MIN(occurred_at))) AS oldest_pending_seconds,
    COUNT(*) AS pending_count
FROM outbox
WHERE status = 'pending';

-- Lag histogram for the last 24 h (Postgres).
SELECT
    width_bucket(
        EXTRACT(EPOCH FROM (sent_at - occurred_at)),
        0, 60, 12
    ) AS bucket,
    COUNT(*) AS events
FROM outbox
WHERE sent_at > NOW() - INTERVAL '24 hours'
  AND status = 'sent'
GROUP BY bucket
ORDER BY bucket;
:::
:::

Export these metrics to Prometheus (`outbox_pending_seconds`,
`outbox_pending_count`) and build an alert on them in Grafana. **The critical
threshold is usually 30 seconds.** When lag exceeds it, something is stuck:
the relay worker crashed, the broker is unavailable, or the DB is at 100% CPU. In normal operation,
the median lag is under 1 second.

### Outbox table compaction {#kompakce-heading}

The outbox table grows linearly with the number of published events. Without compaction, after a year
of operation it contains millions of historical rows. They slow down even indexed queries
and take up disk space for nothing. The standard strategy **deletes rows in the `sent` state
older than N days**, where N is usually 7 to 30, depending on compliance requirements.

:::callout{type="pattern"}
### PHP: outbox table compaction (Symfony command) {#cleanup-command-heading}

:::code{language="php" filename="src/Outbox/Infrastructure/Console/OutboxCleanupCommand.php"}
<?php

declare(strict_types=1);

namespace App\Outbox\Infrastructure\Console;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:outbox:cleanup',
    description: 'Deletes sent outbox rows older than 30 days.',
)]
final class OutboxCleanupCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // A maintenance command runs silently from cron, so an error does not announce itself
        // with a message, only with a bloated table. Hence a form that works
        // on MySQL, PostgreSQL, and SQLite. The derived table t works around two
        // MySQL limitations: it rejects LIMIT directly in IN (SELECT …), and it does not
        // allow reading the table being deleted from in a subquery.
        $threshold = new \DateTimeImmutable('-30 days');

        $deleted = $this->connection->executeStatement(
            'DELETE FROM outbox WHERE id IN (
                 SELECT id FROM (
                     SELECT id FROM outbox
                      WHERE status = \'sent\' AND sent_at < :threshold
                      LIMIT 10000
                 ) t
             )',
            ['threshold' => $threshold->format('Y-m-d H:i:s')],
        );

        $output->writeln(sprintf('[outbox-cleanup] deleted %d rows', $deleted));

        return Command::SUCCESS;
    }
}
:::
:::

`LIMIT 10000` is deliberate here: deletion goes in batches, not as a single `DELETE FROM
outbox`. A large delete runs as one long transaction, holds locks on a huge
number of rows, and can block production INSERTs from handlers. Cron runs it every
5 minutes, and 10,000 rows per run is enough for a typical load (roughly 3 million events per day).

The tempting form `DELETE … WHERE sent_at < NOW() - INTERVAL 30 DAY LIMIT 10000`
is shorter, but it works only in MySQL and MariaDB. Postgres and SQLite reject it,
and because cron runs silently, the error shows up only as a growing table. The threshold
is therefore computed in PHP, and the batch is bounded by a subquery on `id`.

### Dead-letter queue for permanent failures {#dlq-heading}

Some events never get published. The integration event class changed and the old
payload can no longer be denormalized, the `message_type` is missing from the
`OutboxMessageFactory` whitelist, or the payload is corrupted. After N attempts (typically 5),
`OutboxMessage::markFailed()` switches them to the `failed` state. Such rows are
handled as follows:

- **Move them off the hot path** – the relay no longer tries to publish them.
- **Alert loudly** – the alert `outbox_failed_total > 0`.
- **Have a CLI tool for them** – `app:outbox:retry-failed`, or
  a manual SQL update of the status back to `pending` after fixing the cause.
- **Never delete them automatically.** A row in the `failed` state documents an undelivered
  event and should stay on record even after weeks.

:::callout{type="note"}
### Monitoring checklist (Prometheus + Grafana) {#monitoring-heading}

- `outbox_pending_seconds` – gauge, alert > 30 s.
- `outbox_pending_count` – gauge, alert > 10,000.
- `outbox_failed_total` – counter, alert > 0.
- `outbox_dispatched_total` – counter (rate per second).
- `inbox_duplicate_total` – counter; high values signal
  that the relay crashes between the publish and the UPDATE.
- `inbox_processed_total` – counter, comparable with
  `outbox_dispatched_total`.
:::

### Vacuum and index bloat (PostgreSQL) {#vacuum-heading}

The outbox has a specific I/O profile: a high INSERT rate, a short lifecycle (a row is created →
within seconds an UPDATE to `sent` → after N days a DELETE), and the history is never read.
The default autovacuum settings in PostgreSQL **are not sized** for such a profile,
and after a few days of operation, index bloat appears:

- The status UPDATE creates a new row version, and the old one remains as a dead tuple (MVCC).
  The indexed `status` column changes, so a HOT update is out of the question,
  and the new version also gets new entries in the indexes.
- DELETE during compaction adds more dead tuples.
- The default autovacuum threshold (`autovacuum_vacuum_scale_factor = 0.2`)
  waits until 20% dead tuples accumulate. At thousands of writes per second,
  that takes minutes.
- Meanwhile, the `(status, occurred_at)` index swells to multiples of its original size,
  selects slow down, and lag rises.

The standard measure: **per-table vacuum tuning**.

:::callout{type="pattern"}
### SQL: per-table autovacuum for the outbox {#vacuum-tuning-heading}

:::code{language="sql" filename="snippet.sql"}
ALTER TABLE outbox SET (
    autovacuum_vacuum_scale_factor = 0.05,    -- vacuum already at 5% dead tuples
    autovacuum_vacuum_threshold = 1000,       -- minimum of 1000 dead tuples
    autovacuum_analyze_scale_factor = 0.02,
    autovacuum_vacuum_cost_limit = 2000       -- higher budget → finishes faster
);

-- Monitor index bloat regularly. pg_stat_user_indexes has the columns
-- relname and indexrelname (tablename/indexname belong to the pg_indexes view).
SELECT
    schemaname,
    relname      AS tablename,
    indexrelname AS indexname,
    pg_size_pretty(pg_relation_size(indexrelid)) AS index_size,
    idx_scan, idx_tup_read, idx_tup_fetch
FROM pg_stat_user_indexes
WHERE schemaname = 'public' AND relname = 'outbox';

-- REINDEX CONCURRENTLY when the index grows past 2× its expected size:
REINDEX INDEX CONCURRENTLY idx_outbox_status_time;
:::
:::

### Partitioning at high volume (PostgreSQL) {#partitioning-heading}

At a sustained high volume, on the order of thousands of events per second, a single-table
outbox becomes an operational bottleneck. PostgreSQL declarative partitioning by
`occurred_at` brings:

- **Fast deletion of old data** through `DETACH PARTITION` and `DROP TABLE` instead of
  `DELETE`. The long delete transaction goes away, and the duration does not depend on the number of rows
  (O(1) instead of O(n)). A regular `DETACH` needs an exclusive lock on the parent
  table; `DETACH PARTITION … CONCURRENTLY` (since PostgreSQL 14) makes do with a weaker one.
- **Targeted vacuum** – autovacuum works per partition, so old partitions
  that are no longer written to hardly keep it busy.
- **Index locality** – the active partition contains only events from the last few hours,
  so the index is small and fits in RAM.

:::callout{type="pattern"}
### SQL: the outbox as a daily-partitioned table {#partitioning-sql-heading}

:::code{language="sql" filename="snippet.sql"}
-- The main table as a partitioned parent.
CREATE TABLE outbox (
    id             UUID NOT NULL,
    message_type   VARCHAR(255) NOT NULL,
    aggregate_type VARCHAR(255) NOT NULL,
    aggregate_id   VARCHAR(64) NOT NULL,
    payload        JSONB NOT NULL,
    status         VARCHAR(16) NOT NULL,
    occurred_at    TIMESTAMPTZ NOT NULL,
    attempts       INT NOT NULL,
    available_at   TIMESTAMPTZ NOT NULL,
    sent_at        TIMESTAMPTZ,
    last_error     TEXT,
    PRIMARY KEY (id, occurred_at)
) PARTITION BY RANGE (occurred_at);

-- One partition per day (created by pg_partman or cron).
CREATE TABLE outbox_2026_05_03 PARTITION OF outbox
    FOR VALUES FROM ('2026-05-03') TO ('2026-05-04');

-- Index on pending rows – only in active partitions.
CREATE INDEX outbox_2026_05_03_pending_idx
    ON outbox_2026_05_03 (occurred_at)
    WHERE status = 'pending';

-- Cleanup = atomically detach and drop an old partition.
ALTER TABLE outbox DETACH PARTITION outbox_2026_04_01;
DROP TABLE outbox_2026_04_01;
:::

The columns match the schema from [15.03](#schema), including the missing DEFAULT clauses.
Only the primary key differs: for a partitioned table, PostgreSQL requires it to contain
the partitioning column.
:::

Operational automation: the [pg_partman](https://github.com/pgpartman/pg_partman) extension
manages both the creation of new partitions and the removal of old ones via cron. MySQL has
native `PARTITION BY RANGE` with the same effect, but with no counterpart to pg_partman –
management is manual.

### Distributed relay – multi-instance {#distributed-relay-heading}

A singleton polling worker (`replicas: 1` in Kubernetes) is the simplest
configuration. It has two weaknesses, though. The first is a **single point of failure**: the worker
crashes or freezes, and lag grows until Kubernetes restarts it. The second is
**limited throughput**, because one PHP process handles on the order of hundreds to low
thousands of messages per second.

At higher volume or with a stricter availability requirement, two paths are available:

**Path 1 – leader election through Redis/etcd.** Several workers run, but only
one, the “leader,” publishes. When the leader crashes, another takes over its role at the latest
when the lease expires (10 s in the example). The result is HA without a double publish,
but throughput does not increase – still only one worker dispatches.

:::callout{type="pattern"}
### PHP: leader election through Redis SET NX EX {#leader-election-heading}

:::code{language="php" filename="src/Outbox/Infrastructure/Worker/LeaderElection.php"}
<?php

declare(strict_types=1);

namespace App\Outbox\Infrastructure\Worker;

use Predis\ClientInterface;

final class LeaderElection
{
    private const LEASE_KEY = 'outbox:relay:leader';
    private const LEASE_TTL_SECONDS = 10;

    public function __construct(
        private readonly ClientInterface $redis,
        private readonly string $instanceId, // e.g. POD_NAME from Kubernetes
    ) {}

    public function acquireOrRenew(): bool
    {
        // SET key value NX EX ttl – an atomic “acquire if not exists, with TTL.”
        $result = $this->redis->set(
            self::LEASE_KEY,
            $this->instanceId,
            'EX',
            self::LEASE_TTL_SECONDS,
            'NX',
        );
        // Predis returns a Response\Status object, not a string – compare via a cast.
        if ((string) $result === 'OK') {
            return true; // a new lease acquired
        }

        // Someone already holds the lease. If this instance holds it, the TTL is extended.
        $current = $this->redis->get(self::LEASE_KEY);
        if ($current === $this->instanceId) {
            $this->redis->expire(self::LEASE_KEY, self::LEASE_TTL_SECONDS);
            return true;
        }

        return false;
    }
}
:::
:::

The worker calls `acquireOrRenew()` every 3 seconds (a 10 s TTL leaves headroom for network
delay). As long as the method returns `false`, the worker stands still. As soon as it
returns `true` on some tick, the worker has become the leader and starts dispatching. Watch out: processing a batch must
**finish before the lease expires**, or the worker must keep renewing the lease during
the batch. Otherwise a new leader takes over the lease, starts dispatching rows the old
worker is still publishing, and a double publish occurs.

**Path 2 – `SELECT … FOR UPDATE SKIP LOCKED`.** Several workers run in parallel, and each
reserves its own batch of rows. There is no leader here and no single point of failure.

:::diagram{fig="15.7-A" title="Distributed relay – 4 workers in parallel via SKIP LOCKED" src="images/diagrams/14_outbox/distributed_relay.svg"}
:::

:::callout{type="pattern"}
### SQL: concurrent dispatch via SKIP LOCKED {#skip-locked-heading}

:::code{language="sql" filename="snippet.sql"}
BEGIN;

-- The worker reserves 100 pending rows. Other workers see only those
-- this worker has not locked.
SELECT id, message_type, payload, occurred_at
FROM outbox
WHERE status = 'pending'
ORDER BY occurred_at
LIMIT 100
FOR UPDATE SKIP LOCKED;

-- The worker publishes the rows to the broker, then:
UPDATE outbox
SET status = 'sent', sent_at = NOW()
WHERE id = ANY($1);  -- array of IDs just published

COMMIT;
:::
:::

Throughput then grows roughly linearly with the number of workers, and the **at-least-once** guarantee
is preserved. `SKIP LOCKED` is supported by PostgreSQL since version 9.5 and by MySQL 8.
The price is ordering: events of the same aggregate can come out of order when
different workers process them in different batches. If ordering matters to a subscriber,
the outbox is split by `aggregate_id` (for example, hash modulo the number of workers),
and each worker processes only its own share.

### Backpressure – what if the broker cannot keep up {#backpressure-heading}

When Kafka or RabbitMQ cannot keep up with incoming messages (a network error, a full broker disk, a partition
leader election), the relay gets a timeout or an error on publish. Outbox rows
stay `pending` and pile up. Production INSERTs are not throttled in the meantime: whoever starts
blocking the application layer spreads the broker outage into the core domain.

A broker outage is a different kind of failure than an unpublishable message from the section
on the [dead-letter queue](#dlq-heading). During a half-hour outage, `markFailed()` from [15.03](#schema) would
use up five attempts in roughly half a minute and move even healthy rows to `failed`.
The [relay](#dispatch-command-heading) therefore does not count a broker connection error (`TransportException`)
toward `attempts`: it abandons the
cycle and waits with a backoff at the level of the whole worker.

The standard pattern has four components. After a failed publish, the worker switches to
exponential backoff and waits 1 s, 2 s, 4 s, up to a maximum of 30 s. Meanwhile, it logs
`outbox_publish_errors_total`. An alert watches the growth rate of pending rows:
`delta(outbox_pending_count[5m]) > 10000` signals that writes exceed
consumption and the broker cannot keep up. In terms of capacity, the database must absorb 30 minutes
of broker outage; at 1,000 events per second, that is 1.8 million extra rows,
which means a budget for disk and vacuum. For low-priority events (audit, metrics)
that can tolerate loss, controlled sampling can be considered under prolonged backpressure.
Integration events carrying a business fact (`OrderPlacedIntegrationEvent`), however, cannot be dropped.

## 15.08 Anti-patterns {#antivzory}

The outbox has a simple schema, yet the same mistakes keep recurring in code review.
They cancel its guarantees and return the system to the dual-write problem.

:::callout{type="warn"}
### Publishing directly from an aggregate method {#anti-direct-publish-heading}

Some framework wrappers (Laravel events, Symfony EventDispatcher over DB
entities) tempt you toward a “*fire-and-forget*” style straight from an aggregate method.
As soon as an event flies to the broker before the domain transaction commits,
dual write is back. The cause is usually a sync transport, middleware order, or an explicit
`$bus->dispatch()`. The point of the outbox is that the event goes
**into the same DB transaction** as the domain state.
:::

:::callout{type="warn"}
### Outbox without a UNIQUE constraint on `id` / inbox without UNIQUE on `(event_id, consumer)` {#anti-no-unique-heading}

In the outbox, the primary key enforces the uniqueness of `id`. It does not, however, catch a duplicate from a retried handler,
because every attempt generates a new UUID; only the `eventId`
in the inbox filters that out. There, uniqueness must be enforced by the composite UNIQUE `(event_id, consumer)`.
Without it, two concurrent workers pass the `isProcessed()` check at the same time, both write
a row, and the side effect happens twice. A check in the application does not catch concurrency;
only a constraint in the database does. UNIQUE is a technical invariant, not decoration.
:::

:::callout{type="warn"}
### Inbox check and side effect not in one transaction {#anti-inbox-no-tx-heading}

A classic mistake: `if ($inbox->isProcessed($id)) return;` runs in autocommit
mode, so does the side effect on the read model, and only *afterward* is a row inserted into the inbox.
Between the check and the insert, though, a second parallel worker can slip through, one for which
the message is still “new,” and the update is duplicated. The solution is to **wrap the whole handler
in `wrapInTransaction`** and keep the UNIQUE constraint on the inbox as a safeguard.
:::

:::callout{type="warn"}
### Read model without idempotent logic {#anti-no-idempotent-side-effect-heading}

Even with a correct inbox, the side effect inside the transaction need not be idempotent
on its own. A classic example: `UPDATE counter SET value = value + 1`
for every `OrderPlaced`. If the inbox check is ever switched off
(for example, during reinitialization), the counter jumps by more. The safer option is
`UPSERT` / `INSERT ... ON CONFLICT DO UPDATE` instead of incrementing,
with the counter computed by aggregation in reporting queries rather than kept as
materialized state.
:::

:::callout{type="warn"}
### Several parallel relay workers without coordination {#anti-multiple-relays-heading}

Running `app:outbox:dispatch` in two containers at once without
`SELECT ... FOR UPDATE SKIP LOCKED` or without leader election means
that both replicas see the same `pending` rows and publish them twice.
The inbox catches the duplicates, but the broker and the database carry needless load.
The rule: *one relay singleton, or SKIP LOCKED.*
:::

:::callout{type="warn"}
### Publishing before the commit, not in the doctrine_transaction middleware {#anti-publish-before-commit-heading}

Calling `$bus->dispatch()` before `EntityManager::flush()` actually writes
to the DB is a textbook dual write. Without the `doctrine_transaction` middleware,
no transaction is created around the handler: the regular autocommit mode
of the DBAL connection applies, in which each `flush()` wraps only its own writes. So
wrap the handler explicitly in `wrapInTransaction` wherever you do not have the middleware
active in `messenger.yaml`. The two are not combined: two layers of transactions
stacked on each other hold a savepoint and obscure where the commit really happens.

The rule applies only to writes that leave the process. A domain event sent
to the synchronous `event.bus` inside the same transaction is not a dual write. The listener runs on
the same connection, and if the transaction fails, its write disappears too. What decides is the destination, not
the moment: whatever goes to a broker or an external service must pass through the outbox; whatever stays
in the process is fine on the bus.
:::

## 15.09 Migrating an existing project – step by step {#migrace}

An eighteen-month-old Symfony project with a hundred handlers and publishing after flush
is not moved to the outbox with a big-bang refactoring. The outbox arrives handler by handler,
next to the existing behavior, and the old code disappears only once the new one demonstrably
works.

### Step 1: Add the outbox table and entity {#migrace-krok-1-heading}

Create a migration following section [15.03](#schema), run
`doctrine:migrations:migrate`, and deploy to production. **Nobody uses the table
yet**, so the regression risk is zero. Verify that the migration really
created the composite index `idx_outbox_status_time`, not just a single-column one.

### Step 2: Refactor one handler {#migrace-krok-2-heading}

Choose one main handler – typically `PlaceOrderHandler`, or whatever handler
hurts most from dual write. Add `wrapInTransaction` to it, and next to
`$bus->dispatch()` call `$outbox->store(OutboxMessage::fromIntegrationEvent(...))`
with the integration shape of the event (see [15.04](#aggregate-publishes)).
Do *not delete* the old `$bus->dispatch()` *yet* – legacy subscribers would stop working.
Send the same integration event instance through it, though, that the handler stores in the
outbox. The Inbox in step 4 needs both copies to have the same `eventId`. Subscribers that
have so far listened to the domain event therefore have to be switched
to the integration shape in the same step.

### Step 3: Add an inbox to subscribers one at a time {#migrace-krok-3-heading}

For each subscriber context, create an `inbox` table and refactor the handler
following section [15.06](#inbox). This is the longest step of the migration (typically weeks),
but it can be parallelized across teams – each context adds its Inbox independently.
The Inbox must be in place before the relay. Otherwise, between the deployment of the relay
and of their own Inbox, subscribers would receive every event twice and process it twice.

### Step 4: Deploy the relay command {#migrace-krok-4-heading}

Once all subscribers of events from the refactored handler have an Inbox,
implement `OutboxDispatchCommand` from section [15.05](#relay) and deploy it
under supervisor. While the legacy publish is also active, subscribers receive *both* versions
of every event, and the Inbox discards the second copy. The precondition is that the legacy dispatch
from step 2 sends the integration event with the same `eventId` as the row in the outbox.
The domain event has no `eventId`, and the Inbox would not pair the two copies.

### Step 5: Turn off the legacy publish {#migrace-krok-5-heading}

Once the relay runs stably, delete the original `$bus->dispatch()` in the handler;
event delivery then rests on the outbox alone. **This is a risky step** – during
the first days, watch the outbox lag and the number of duplicates caught by the inbox. If something fails,
reverting the pull request undoes the change within five minutes.

### Step 6: Measure and tune {#migrace-krok-6-heading}

After a month of operation, go through the metrics: the median lag, how fast the table grows,
how many rows ended up in `failed`, and how many duplicates the Inbox caught. These
numbers guide the tuning of the relay process's polling interval, the batch limit, the cleanup retention,
and the alert thresholds. The outbox is not “set-and-forget” – it needs occasional operational maintenance.

:::callout{type="warn"}
### Before deploying to production {#migrace-warning-heading}

Migrating to the Outbox is a **data-changing** operation. Before production,
test it in a *staging* environment with a realistic data size (a copy
of the production DB) and verify that:

- the relay worker lasts 24 h without a restart;
- the lag shows no “spikes” that would signal DB contention;
- the cleanup command does not take longer than the polling interval (otherwise it blocks the DB);
- turning off the legacy publish does not break subscriber consistency
  (compare the read model before and after on staging).
:::

## 15.10 Summary {#summary}

The Outbox Pattern costs one extra table, one Symfony command, and a change to one
application handler. In exchange, it eliminates a whole class of bugs (lost events, phantom events)
that would otherwise be traced through logs only after an incident. The resulting guarantee
is at-least-once delivery of events through any message broker,
without XA/2PC and without a special cloud service.

The Idempotent Inbox is the necessary counterpart on the subscriber side. Without it, duplication
from the outbox leaks into read models and side effects, and the gain from the outbox is lost.
The outbox together with the inbox gives an *exactly-once effect*: every event shows up in the read model
exactly once, even when the broker delivers the message several times.

### Comparison with alternatives {#alternativy-heading}

The outbox is not the only answer to dual write. The other paths have a narrower scope or a higher cost.

| Solution | How it handles dual write | When it fits |
|---|---|---|
| Transactional Outbox | The event is written in the same DB transaction, a relay publishes it | The default choice wherever the aggregate lives in an ACID database |
| Event Sourcing | The event *is* the state, there is no second write | When the rest of the model pays off for the domain too, not just for delivery |
| Listen-to-yourself | The application publishes first, and the DB is written only by the consumer of its own message | When the broker is more reliable than your own DB and reads may lag |
| Synchronous calls | No dual write arises, the contexts call each other directly | A small system without asynchronous integration; the price is the autonomy of contexts |
| 2PC / XA | A distributed transaction over the DB and the broker | Practically never – see [15.01](#dual-write) |

The options are not mutually exclusive. An event-sourced context does not need an outbox table,
because the event store does its job, but it still needs an Inbox on the consumer side.

The main points for practice:

- The outbox is **a table in the same DB as the domain state** – otherwise it loses its purpose.
- The Doctrine entity needs `#[ORM\Index(columns: ['status', 'occurred_at'])]`;
  without it, the relay does a full table scan on every poll.
- The atomicity of the order and the outbox rows is guaranteed by one transaction: the
  `doctrine_transaction` middleware, or `$em->wrapInTransaction(...)` in the handler.
- A Polling Publisher under supervisor is enough for almost every Symfony project;
  Transaction Log Tailing through Debezium only for Kafka-native systems
  with high volume, and even there at the cost of a different table schema.
- The inbox table has UNIQUE `(event_id, consumer)` – the consumer column is
  the key to multi-subscriber scenarios.
- Monitoring outbox lag, the number of sent and failed messages, and inbox duplicates is essential.
- Migrating an existing project is incremental – handler by handler, context
  by context, never big-bang.

The Outbox Pattern builds on the patterns from the previous chapters. In
[CQRS](/cqrs), it ensures reliable delivery of events from the command
side to the read side. In [Event Sourcing](/event-sourcing), the event store takes over the role of the outbox,
and the projections that read it replace the relay.
In [sagas](/sagy-a-process-managery), it guarantees delivery of events
and commands between contexts, so a saga never gets “stuck” because of a lost message.

*Recommended further reading:
Helland, P. – **Life Beyond Distributed Transactions**, CIDR (2007);
Richardson, C. – **Microservices Patterns**, Manning (2018), chapters 3 and 4;
Kleppmann, M. – **Designing Data-Intensive Applications**, O'Reilly (2017),
chapter 11 (Stream Processing);
[microservices.io](https://microservices.io/patterns/data/transactional-outbox.html)
– Pattern: Transactional Outbox.*

:::faq{}
- question: 'Outbox vs. CDC / Debezium – which one when?'
  answer: 'For a typical Symfony project, a Polling Publisher (variant A) is enough. The operational overhead is minimal (one Symfony command under supervisor), and latency under 1 second is enough for typical business scenarios (orders, payments, notifications). Debezium / CDC pays off only where (a) Kafka infrastructure is already deployed, (b) the latency requirement is under 50 ms, (c) the volume exceeds 10,000 events/s, and (d) the team has experience with Kafka Connect. Otherwise you pay for several times the operational complexity with little benefit. Details in the <a href="#relay">Relay process – two variants section</a>.'
- question: 'What if we use a NoSQL database (MongoDB, Cassandra, DynamoDB)?'
  answer: 'If the aggregate lives in a NoSQL store without multi-document ACID transactions (Cassandra, early versions of MongoDB), the classic Outbox Pattern does not work: the atomicity of writing the order and the event to two collections is not guaranteed. Options: (1) MongoDB has had multi-document transactions since version 4.0, so an outbox is possible; (2) DynamoDB offers TransactWriteItems – the same; (3) Cassandra has no ACID transactions (a logged batch only guarantees that all writes are eventually applied, without isolation) – Change Data Capture is used instead, or Event Sourcing with the events stored directly in the aggregate document. The choice of store for the domain state decides whether an outbox can be implemented at all.'
- question: 'How large should a relay batch be?'
  answer: 'By default, 100 rows per polling cycle. The 100 ms interval applies only to an empty outbox: as long as there are pending rows, the relay runs without pausing, and throughput is set by the latency of the broker and the database. If lag rises above 5 seconds and the broker CPU has headroom, raise the limit to 500. Above a batch of 1,000, you run into DB serialization of the updates – instead of one large batch, split the work across several workers with SELECT ... FOR UPDATE SKIP LOCKED. The main rule: measure first, then tune, not “by feel.”'
- question: 'Is an outbox worth it in a monolith?'
  answer: 'Yes. The dual-write problem does not arise only between microservices, but between <em>any two transactional systems</em>. A monolith publishing events to RabbitMQ or Redis Streams has exactly the same problem as a microservice: the database transaction is separate from the broker acknowledgment. If the monolith has event-driven contexts (Symfony Messenger with an async transport, Spatie Laravel events, and the like), an outbox pays off in it just as in microservices. Only a <em>strictly synchronous</em> monolith, where publishing does not exist and everything flows in one HTTP transaction, does not need one.'
- question: 'What to do during a prolonged broker outage?'
  answer: 'The outbox as a whole is <strong>self-healing</strong>: when the broker is down for 30 minutes, the relay worker gets timeouts or connection refused errors, the rows stay pending, and their number and the lag grow – but the application handlers keep writing events (only to the DB). Once the broker recovers, the relay sends the backlog within a few minutes, the lag returns to normal, and the subscribers catch up. What you need: (a) an alert on lag &gt; 30 s, so the team knows about the outage; (b) enough space in the DB for the accumulated pending rows (typically not a problem, the rows are small); (c) compaction that never deletes <code>pending</code> rows, only <code>sent</code> rows older than N days; (d) a relay that does not count a broker connection error toward the row attempts – otherwise the outage would move healthy messages to <code>failed</code> (see <a href="#backpressure-heading">Backpressure – what if the broker cannot keep up</a>).'
- question: 'Do I have to use UUID/ULID, or is AUTO_INCREMENT enough?'
  answer: 'The default choice is UUID v7 (or, as an alternative, ULID), not AUTO_INCREMENT. Reasons: (1) UUID v7 is globally unique across DB instances – there is no risk of collisions during replication, restore from backup, or migration. (2) It carries a time component, so the ID correlates with creation order – useful for debugging and for index scans. (3) The client can generate it in advance and send it, for example, as the value of the Idempotency-Key header. (4) AUTO_INCREMENT complicates sharding and multi-region setups. The Symfony Uid component is enough for this: <code>Uuid::v7()</code> in the entity.'
:::
