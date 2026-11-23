---
route: event_sourcing
path: /en/event-sourcing
title: Event Sourcing
page_title: "Event Sourcing in DDD and Symfony | DDD Symfony"
meta_description: "Event Sourcing in DDD and Symfony 8: Event Store, projections, snapshots, upcasting, the Outbox Pattern, and practical solutions for idempotence and projection rebuilds."
meta_keywords: "Event Sourcing, DDD, Domain-Driven Design, Symfony, Event Store, Aggregate, Projection, Outbox pattern, Snapshot, CQRS, domain events, PHP, immutability, event stream, Symfony Messenger, idempotence, eventual consistency, upcasting, event versioning, projection rebuild, dual-write problem"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-11-22
breadcrumb_name: Event Sourcing
schema_type: TechArticle
schema_headline: "Event Sourcing in DDD and Symfony"
chapter_number: "13"
category: Patterns
deck: "Event Sourcing in Symfony 8: an event store, aggregates rebuilt from events, projections, snapshots, and event versioning. Including the operational problems: projector idempotence, projection rebuilds, and eventual consistency."
reading_time: 49
difficulty: 4
github_examples: Chapter06_EventSourcing
---

## 13.01 What is Event Sourcing? {#co-je-event-sourcing}

Traditional CRUD persistence has a blind spot: every change overwrites the previous state, and the
history is lost for good. Event Sourcing (ES) stores the state of a system as a **sequence
of immutable events** that
led to it [[1]](https://martinfowler.com/eaaDev/EventSourcing.html).
Every change to the domain state is recorded by a separate named event with its own data.
The current state of an aggregate then comes from *replaying* these events from the beginning.

Fowler puts the principle as *“Event Sourcing ensures that all changes to application
state are stored as a sequence of events”* [[1]](https://martinfowler.com/eaaDev/EventSourcing.html).
Instead of one row in a table that keeps being overwritten, you get an append-only log of every event
that has ever happened to the aggregate.

Fowler's 2005 formulation is broad. An audit log fits it, and so does stream processing.
Fourteen years later, Verraes narrowed it down [[3]](https://verraes.net/2019/08/eventsourcing-state-from-events-vs-events-as-state/).
In his view, a system is event-sourced when the stored history of events is its only
source of truth. He adds a condition that Fowler does not have: the same history must be used to enforce
the rules for new events. That is what separates Event Sourcing from mere change logging – a log
that nobody makes decisions from is an archive, not a source of truth.

### Comparison with traditional CRUD persistence

In the CRUD approach, a table holds only the current state of an entity, and a changed value is gone.
Event Sourcing writes every change as a new row in the event log, so nothing
is overwritten or deleted.

:::callout{type="pattern"}
### CRUD vs. Event Sourcing – an overview {#crud-vs-es-heading}

| Property | CRUD (traditional) | Event Sourcing |
|---|---|---|
| What is stored | Current state of the entity | Sequence of events (changes) |
| Audit log | Needs a separate implementation | Built into the structure |
| Restoring state | Direct read from a table | Replay of the event stream |
| Temporal queries | Hard / impossible | Natural (replay up to any point) |
| Implementation complexity | Low to medium | High |
| Read performance | Depends on the schema (fast for simple tables, slow with many JOINs) | Depends on the strategy (fast via denormalized projections, slow without snapshots) |
:::

:::callout{type="note"}
### Event Sourcing terms {#es-pojmy-heading}

- **Event** – An immutable record of something that happened in the domain, expressed in the past tense (e.g., `OrderPlaced`, `PaymentSucceeded`). It contains all the data needed to reconstruct the change of state.
- **Event Store** – A specialized append-only storage for events. Events are only ever added to it. Each event belongs to the event stream of a specific aggregate.
- **[Aggregate](/zakladni-koncepty#aggregates)** – In Event Sourcing, an aggregate comes into being by replaying all the events from its stream. Every state mutation of the aggregate produces a new event instead of modifying attributes directly.
- **Projection** – A read model assembled from events. Projections transform the event stream into a shape suited to specific queries – for example, a denormalized table for an order overview.
- **Snapshot** – A periodically stored copy of the aggregate's current state that serves as a shortcut during replay. It lets you replay only the events newer than the last snapshot instead of the whole event stream from the beginning.
:::

## 13.02 Relationship to CQRS {#vztah-k-cqrs}

Event Sourcing and [CQRS](/cqrs) are two separate
patterns [[2]](https://cqrs.files.wordpress.com/2010/11/cqrs_documents.pdf).
They are not the same thing: CQRS can be used without Event Sourcing, and ES without CQRS. In domain-oriented
applications, though, they usually appear together.

The reason is technical: Event Sourcing produces events as the basic artifact
of persistence, and CQRS needs a way to update read models on every change on the write side.
Events cover this propagation without additional infrastructure: the write side stores an event in the Event Store,
and the read side reads it and updates the projection.

The symmetry between the two patterns does not hold, however. CQRS on top of classic ORM persistence is a common
configuration with no special demands. Event Sourcing without CQRS is possible, but the write model
then cannot be queried by anything other than reading a stream by ID. A query such as “list all
users named Greg” cannot be built on top of an event stream, as Young already points out
[[2]](https://cqrs.files.wordpress.com/2010/11/cqrs_documents.pdf). You end up building the read side
anyway – and that brings you to CQRS by a detour.

:::callout{type="note"}
### Data flow in an ES + CQRS architecture {#es-cqrs-tok-heading}

1. The user sends a **Command** (e.g., `PlaceOrder`).
2. The Command Handler loads the aggregate by replaying its event stream from the Event Store.
3. The aggregate validates the command and produces one or more **Domain Events**.
4. The new events are stored in the **Event Store** (append).
5. The **Event Bus** (Symfony Messenger) distributes the events to subscribers.
6. **Projectors** receive the events and update the **read models**.
7. The user then queries the read model through a **Query** – reading from an optimized projection.
:::

:::callout{type="pattern"}
### The difference between ES and CQRS {#es-cqrs-rozdil-heading}

**CQRS** separates writes from reads; it is an organizational pattern of responsibilities.
**Event Sourcing** solves something else: how state is physically stored.
When the two are combined, ES feeds the CQRS read side with data – every event about a change is also
the input for updating projections.
:::

## 13.03 When to use Event Sourcing {#kdy-pouzit}

Event Sourcing adds an audit log, replay, and temporal queries. You pay for them with
higher complexity in both infrastructure and code, so it pays off only where the benefits
outweigh the cost of implementation and operation.

### Suitable use cases

- **Audit log as a domain requirement** – Financial systems, medical records, or any domain with a legal obligation to keep the complete history of changes. In ES, the audit log follows directly from the storage format and needs no separate implementation.
- **Complex domain logic with rich state transitions** – Aggregates go through many states, each transition has its own semantics and must be reconstructable. Typical examples: order systems, workflow engines, banking transactions.
- **Temporal queries** – The need to “replay” the state of the system to any point in the past (debugging, analysis, “what-if” scenarios). With ES, replaying events up to the given timestamp is enough.
- **Event-driven integration** – The system produces events consumed by other Bounded Contexts or external systems. In ES, an event is also the record of state, so it cannot get lost from the storage. Delivery to consumers, however, is handled only by a relay, see [The Event Store as an outbox](#outbox). In addition, only a selected subset of events is published to the outside, not the internal stream of the aggregate; see [Internal and published events](#interni-a-publikovane-udalosti).
- **CQRS with a heavy read load** – ES lets you build any number of optimized read models from one event stream without having to change the write model.

### Unsuitable use cases

- **Simple CRUD applications** – If the domain logic consists of basic Create/Read/Update/Delete operations without complex state transitions, ES brings only unnecessary complexity.
- **Systems focused mainly on reporting** – If the primary requirement is fast reading and aggregation of data (BI, analytics), classic data warehouse solutions or OLAP databases are a better fit.
- **Prototypes and MVPs** – Quick validation of a product idea does not need complex infrastructure. ES can be added to a mature system incrementally if the need arises; see [Migrating from CRUD to DDD](/migrace-z-crud).
- **Teams without ES experience** – Implementing Event Sourcing without prior experience carries a high risk of errors in critical infrastructure (Event Store, serialization, versioning). The usual start is a smaller Bounded Context as an experiment.

:::callout{type="warn"}
### Warning: Event Sourcing significantly increases system complexity {#es-warning-heading}

Event Sourcing does not replace CRUD. You pay the price at every level:
**infrastructure** (Event Store, event bus, snapshot store),
**domain model** (apply methods, immutable events, schema versioning),
**testing** ([given/when/then scenarios](/testovani-ddd) with event streams), and
**operations** (event schema migrations, projection rebuilds, monitoring the lag of asynchronous
projectors). The performance impact is covered in
[Read Models, Projections, and Performance](/vykonnostni-aspekty).

Event Sourcing is not rolled out across the whole application but **selectively, in the Bounded
Contexts** where the investment pays back – typically in the Core Domain with complex domain logic. Other contexts can keep using classic CRUD persistence.
Common mistakes when introducing ES are summarized in [Anti-Patterns and Common Mistakes](/anti-vzory).
:::

### A broker is not an Event Store {#broker-neni-event-store}

Kafka, RabbitMQ, and Redis Streams cannot take on the role of an Event Store, even though events
appear in them in order as well. Dudycz gives two technical reasons
[[4]](https://event-driven.io/en/event_streaming_is_not_event_sourcing/). Brokers do not support
optimistic concurrency at the stream level, so they have nothing to protect an aggregate's invariant
against a concurrent write with. A stream in them can be subscribed to, not read. Assembling
an aggregate from it is therefore either unreliable or expensive. According to him, brokers are built to transport
events, not to store them durably. Retention shows it too: data disappears after a configured period,
and that is unacceptable for a source of truth.

The division of roles is therefore clear: the Event Store holds the history and enforces rules over it,
and the broker delivers it to consumers. The rest of the chapter uses Symfony Messenger and RabbitMQ
exclusively as transport, never as storage.

### Ready-made libraries or your own store? {#hotove-knihovny-heading}

Once the decision for Event Sourcing is made, the choice of implementation remains. The PHP ecosystem offers
several libraries that differ in weight and philosophy. The following overview describes the state as of September
2026 and ages faster than the rest of the chapter – check the current condition of a package
on Packagist before choosing.

- **EventSauce** – a small core, clear documentation, no coupling to a framework. It ships a Doctrine message repository and an outbox in separate packages, so the code you write yourself is mostly around DI and Messenger.
- **patchlevel/event-sourcing** – the bundle declares support for Symfony 8, as does the Ecotone Symfony bundle. It brings ready-made subscriptions, snapshots, upcasting, and crypto-shredding. If you prefer a ready-made solution for Symfony, this is the first thing to look at today.
- **Ecotone** – not a library but a whole framework with ES, CQRS, and sagas. It has a distinct philosophy built on message-driven architecture; you accept it as a whole, not piece by piece. The stable 1.x line supports Symfony 8; the 2.0 line is still in beta.
- **prooph** – the 7.x line is maintained and in use, but the accompanying Symfony bundle has not moved since 2024 and stops at Symfony 7. You write the Symfony 8 integration yourself.

Broadway no longer belongs on this list. In August 2026, version 3.0.1 was released marked as
`abandoned`, and the repository was archived. It is out for new projects; in existing
codebases it remains a liability to remove.

A minimalist store of your own makes sense in three situations. When learning, if you want to see
the principles without a layer of someone else's abstractions. When you need full control over the schema
and serialization. And in a small domain with a handful of event types, where a library would be bigger than
the problem. This book builds its own store for the first reason: the examples are meant to teach principles,
not to replace a proven library in production.

## 13.04 Domain events as the foundation of Event Sourcing {#domenove-udalosti}

In Event Sourcing, domain events are the source of truth about the state of the system.
In an application built on Doctrine ORM, they are only notifications about side effects. That is why
the requirements on their shape are stricter.

The first two concern the class itself. An event is immutable once created – all properties are read-only and set by the constructor. And it must be serializable to a durable format (JSON, MessagePack…) and deserializable back without losing information.

The remaining three concern content and lifecycle:

- the event's schema evolves over time, so old data in the Event Store must stay readable, typically through upcasting (transforming old versions into the current one),
- the name expresses a fact in the past tense: `UserRegistered`, `OrderPlaced`, `PaymentFailed`,
- the data must be granular enough that the state can be reconstructed from the event without access to external sources.

:::callout{type="pattern"}
### PHP: the DomainEvent base class and the concrete UserRegistered class {#domain-event-php-heading}

:::code{language="php" filename="src/SharedKernel/Domain/Event/DomainEvent.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain\Event;

use DateTimeImmutable;

/**
 * Common base class for domain events. Identity and time are
 * public readonly properties (direct access via `$event->eventId`,
 * `$event->occurredAt`); serialization to the Event Store and back is handled by methods.
 * All descendants are immutable value objects.
 */
abstract class DomainEvent
{
    public function __construct(
        /** Unique identifier of the event (UUID v7). */
        public readonly string $eventId,
        /** Time the event occurred - always UTC. */
        public readonly DateTimeImmutable $occurredAt,
    ) {}

    /**
     * Name of the event used to store and look it up in the Event Store.
     * Convention: FQCN or a short slug such as “identity.user_registered”.
     */
    abstract public function eventType(): string;

    /**
     * Version of the payload schema - essential for upcasting old events.
     * New versions of the event increment this number.
     */
    abstract public function schemaVersion(): int;

    /**
     * Serialization to an array for storage in the Event Store.
     * Must contain all data needed to reconstruct the state,
     * INCLUDING eventId and occurredAt - the event's identity is part of the payload.
     *
     * @return array<string, mixed>
     */
    abstract public function toPayload(): array;

    /**
     * Reconstruction of the event from a payload loaded from the Event Store.
     * Must not generate a new UUID or time - both are taken from the payload.
     *
     * @param array<string, mixed> $payload
     */
    abstract public static function fromPayload(array $payload): static;
}
:::
*src/SharedKernel/Domain/Event/DomainEvent.php*

The following `UserRegistered` belongs to the `Identity` context, not to `UserManagement` from the chapter
[Implementation in Symfony 8](/implementace-v-symfony). It is a separate event-sourced variant,
not the canonical class. The namespaces differ in a similar way: the event sourcing code in this chapter
lives under a shared `App\Infrastructure\…`, including the order repository and projectors. The rest
of the book puts a context's infrastructure under `App\<Context>\Infrastructure`; the move is mechanical
and changes nothing about the principle.

:::code{language="php" filename="src/Identity/Domain/Event/UserRegistered.php"}
<?php

declare(strict_types=1);

namespace App\Identity\Domain\Event;

use App\SharedKernel\Domain\Event\DomainEvent;
use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

/**
 * Event emitted after a user has registered successfully.
 * Immutable - all properties are readonly.
 */
final class UserRegistered extends DomainEvent
{
    private function __construct(
        string $eventId,
        DateTimeImmutable $occurredAt,
        public readonly string $userId,
        public readonly string $email,
        public readonly string $fullName,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    /**
     * Named constructor for the FIRST creation of the event in domain code.
     * Only here are a new UUID and the current time generated.
     */
    public static function create(string $userId, string $email, string $fullName): self
    {
        return new self(
            eventId:    (string) Uuid::v7(),
            occurredAt: new DateTimeImmutable('now', new \DateTimeZone('UTC')),
            userId:     $userId,
            email:      $email,
            fullName:   $fullName,
        );
    }

    /**
     * Reconstruction from the Event Store: identity and time are TAKEN from the payload.
     * Do not generate a new UUID here - it would break idempotence via event_id.
     *
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): static
    {
        return new self(
            eventId:    $payload['eventId'],
            // The payload carries no offset, so UTC is stated explicitly -
            // otherwise the time would take the server's default timezone.
            occurredAt: new DateTimeImmutable($payload['occurredAt'], new \DateTimeZone('UTC')),
            userId:     $payload['userId'],
            email:      $payload['email'],
            fullName:   $payload['fullName'],
        );
    }

    public function eventType(): string
    {
        return 'identity.user_registered';
    }

    public function schemaVersion(): int
    {
        return 1; // on a schema change, increment this and create an upcaster
    }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'eventId'    => $this->eventId,
            'occurredAt' => $this->occurredAt->format('Y-m-d H:i:s.u'), // always UTC (see create())
            'userId'     => $this->userId,
            'email'      => $this->email,
            'fullName'   => $this->fullName,
        ];
    }
}
:::
*src/Identity/Domain/Event/UserRegistered.php*
:::

The idempotence of the whole system rests on the split between `create()` and `fromPayload()`. If the constructor
generated `eventId` and `occurredAt` every time an instance is created, the same stored
event would get a new UUID and a new time after deserialization. The tracking table of processed events
would not recognize a duplicate delivery, and a projection rebuild would work with different times than the ones
valid at the time of writing. The event's identity is therefore created exactly once, in `create()`, and the payload carries it
along; the `event_id` and `occurred_on` columns in the table serve only as indexed metadata.
The event time is stored and parsed in UTC explicitly. The payload format carries no offset,
so otherwise deserialization on a server with a different default timezone would shift the times.

:::callout{type="note"}
### One timestamp is not enough {#cas-udalosti-heading}

`occurredAt` says when the fact happened in the domain. Evans treats the time of entry into the system as
a separate stamp [[12]](https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf),
Fowler calls the two times *actual time* and *record time*
[[5]](https://martinfowler.com/eaaDev/timeNarrative.html), and Verraes develops the same idea under
the name multi-temporal events [[6]](https://verraes.net/2022/03/multi-temporal-events/).
The base class, however, fills `occurredAt` in `create()` with the current time, that is, the moment of writing.
As long as the event comes directly from a user action, the two times coincide and the difference bothers no one.

They diverge when the fact happened elsewhere and reached you later: a nightly import
of bank transactions from the previous day, an accident entered after the fact, an integration with a slow
external system. The domain time then must not come from the server clock. The producer of the event
supplies it, and the time of writing travels separately as `recordedAt`, just as in the chapter
[Anti-Patterns and Common Mistakes](/anti-vzory#mutovatelne-udalosti). Verraes also recommends naming the domain time
after its meaning (`depositedAt`, `crashedAt`).
The projection in the [Projections](#projekce) section fills the `placed_at` and `shipped_at` columns from `occurredAt`.
For orders placed online that is correct; for imported data created through `create()`
it would be a bug.
:::

:::callout{type="warn"}
### GDPR and personal data in the Event Store {#gdpr-es-heading}

The Event Store is append-only, which is why sensitive data (passwords, tokens,
national ID numbers) does not belong in an event payload in plain form. How the reference approach and crypto-shredding
handle the right to erasure is covered in the [GDPR and an immutable Event Store](#gdpr-event-store-heading) section.
The `UserRegistered` example above carries the email and name directly only for simplicity. In production,
following that section, the event would carry only the subject's identifier.
:::

For `eventType()`, the format `<bounded_context>.<noun>_<past_tense_verb>` has proven itself,
for example `ordering.order_placed` or `payment.payment_succeeded`. It makes routing
events in Symfony Messenger easier, as well as filtering them in the Event Store.

### Internal and published events {#interni-a-publikovane-udalosti}

Events in the Event Store serve two different purposes, and mixing them is costly. An internal event
is a unit of the aggregate's state. Its shape changes together with the domain model, and nobody outside
the Bounded Context should know about it. A published (integration) event, on the other hand, is the public
interface of the context – a contract that other teams build on.

Verraes formulates a rule for this: what is public is a small, selected subset of events;
everything else stays private by default
[[7]](https://verraes.net/2019/05/patterns-for-decoupling-distsys-explicit-public-events/).
Without this split, the inner structure of the context becomes its API. Every renamed field
in the aggregate is then a breaking change for consumers, and refactoring the internal model is no longer
possible. Most of the pain addressed in the [Event versioning](#verzovani-udalosti) section has
its origin right here.

In practice this means two sets of classes. Internal events stay in `Domain\Event`, and only
the aggregate and its own projections read them. Published events live in a separate namespace
(typically `Application\IntegrationEvent`), have a stable `eventType` and their own versioning,
and an explicit mapper translates the internal event into the published one. The cost is one extra
layer; in return, you can change the domain model without coordinating with the surroundings.

## 13.05 Implementing the Event Store {#event-store}

Each record in the Event Store carries one event with its context: which aggregate it belongs to,
at which version of the stream, and when it happened. Records are **never overwritten or deleted**.

### Structure of the Event Store table

The SQL in this chapter targets **MySQL 8**: `AUTO_INCREMENT`, `INSERT IGNORE`, `NOW(6)`,
`TRUNCATE TABLE`, and `ENGINE=InnoDB`. The Symfony skeleton, however, defaults to
PostgreSQL, and local experiments often run on SQLite. On both, the examples need
translating: neither of those databases knows `INSERT IGNORE`, and SQLite does not know `TRUNCATE`.

:::callout{type="pattern"}
### SQL: migration of the `event_store` table (MySQL/MariaDB) {#event-store-sql-heading}

:::code{language="sql" filename="migrations/snippet.sql"}
CREATE TABLE event_store (
    id            BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    event_id      CHAR(36)         NOT NULL COMMENT 'UUID v7 of the event - globally unique',
    aggregate_id  CHAR(36)         NOT NULL COMMENT 'UUID of the aggregate (owner of the stream)',
    aggregate_type VARCHAR(255)    NOT NULL COMMENT 'FQCN or slug of the aggregate, e.g. ordering.order',
    event_type    VARCHAR(255)     NOT NULL COMMENT 'Event type, e.g. ordering.order_placed',
    payload       JSON             NOT NULL COMMENT 'Serialized event data',
    -- DEFAULT as an expression in parentheses requires MySQL 8.0.13+.
    -- MariaDB maps JSON to LONGTEXT with a JSON_VALID check; it supports the default since 10.2.
    metadata      JSON             NOT NULL DEFAULT ('{}') COMMENT 'Correlation ID, causation ID, user ID…',
    schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Payload schema version - for upcasting',
    version       INT UNSIGNED     NOT NULL COMMENT 'Sequence number in the aggregate stream (from 1)',
    occurred_on   DATETIME(6)      NOT NULL COMMENT 'UTC time the event occurred',

    PRIMARY KEY (id),
    UNIQUE KEY uq_event_id (event_id),
    -- Optimistic locking: the pair (aggregate_id, version) must be unique
    UNIQUE KEY uq_aggregate_version (aggregate_id, version),
    KEY idx_aggregate_id (aggregate_id),
    KEY idx_aggregate_type (aggregate_type),
    KEY idx_event_type (event_type),
    KEY idx_occurred_on (occurred_on)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Append-only store of all domain events';
:::
*migrations/snippet.sql*
:::

The `version` column carries **optimistic locking**. Before writing a new event, the command handler
reads the latest version of the aggregate's stream. If another process has meanwhile written an event with the same
version, the database raises a unique index violation on `uq_aggregate_version` during the insert.
Concurrent writes are thus detected without pessimistic row locking.

There is a second variant as well. Next to the events table, Young also works with an aggregates table
that carries the current stream version in denormalized form
[[2]](https://cqrs.files.wordpress.com/2010/11/cqrs_documents.pdf). The conflict is then
checked up front, against the stored value, and the error message comes from application code.
The cost is one extra write on every commit and the need to keep both tables in one
transaction. The unique index needs no extra write, but it detects the conflict only
from an exception, which the code translates into a `ConcurrencyException`. That is exactly what
the following implementation does.

:::callout{type="pattern"}
### PHP: the EventStore interface and a Doctrine implementation {#event-store-php-heading}

:::code{language="php" filename="src/Infrastructure/EventSourcing/EventStore.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\EventSourcing;

use App\SharedKernel\Domain\Event\DomainEvent;

interface EventStore
{
    /**
     * Stores new events in the aggregate's event stream.
     *
     * @param DomainEvent[] $events
     * @param int           $expectedVersion Version of the last stored event - used
     *                                        for optimistic locking. Use 0 for a new aggregate.
     *
     * @throws ConcurrencyException If $expectedVersion does not match the actual stream version.
     */
    public function append(
        string $aggregateId,
        string $aggregateType,
        array $events,
        int $expectedVersion,
    ): void;

    /**
     * Loads the aggregate's whole event stream (or from a given version, for snapshot support).
     *
     * @return EventEnvelope[]
     */
    public function loadStream(
        string $aggregateId,
        int $fromVersion = 1,
    ): array;

    /**
     * Loads all events from the whole Event Store (for projection rebuilds).
     * Returns a generator for memory-efficient iteration over millions of records.
     *
     * @return \Generator<EventEnvelope>
     */
    public function loadAll(int $batchSize = 500): \Generator;
}
:::
*src/Infrastructure/EventSourcing/EventStore.php*

The interface works with two helper types. `EventEnvelope`
is a row from the Event Store turned into an object: it carries the payload as an array, not as a finished
event. `EventSerializer` translates it into a domain event only at the moment it is
needed – so code that only needs some of the envelopes can filter them without instantiating all of them.

:::code{language="php" filename="src/Infrastructure/EventSourcing/EventEnvelope.php + EventSerializer.php + EventMetadataProvider.php + RequestEventMetadataProvider.php + ConcurrencyException.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\EventSourcing;

use App\Infrastructure\EventSourcing\Versioning\UpcasterChain;
use App\SharedKernel\Domain\Event\DomainEvent;

/** An Event Store row after loading: the payload still as an array. */
final readonly class EventEnvelope
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $eventType,
        public array $payload,
        public int $schemaVersion,
        public int $version,
        public string $occurredOn,
    ) {}
}

final readonly class EventSerializer
{
    /**
     * @param array<string, class-string<DomainEvent>> $typeMap Map of eventType to class,
     *        e.g., 'ordering.order_placed' => OrderPlaced::class. It is configured
     *        in services.yaml; without it, deserialization would have nothing to instantiate.
     */
    public function __construct(
        private array $typeMap,
        private UpcasterChain $upcasters,
    ) {}

    /** @param array<string, mixed> $row A row from the event_store table. */
    public function deserialize(array $row): EventEnvelope
    {
        return new EventEnvelope(
            eventType:     $row['event_type'],
            payload:       json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR),
            schemaVersion: (int) $row['schema_version'],
            version:       (int) $row['version'],
            occurredOn:    $row['occurred_on'],
        );
    }

    /**
     * Envelope to domain event. The payload goes through the upcasters, so
     * fromPayload() always receives the schema in its current version.
     */
    public function toEvent(EventEnvelope $envelope): DomainEvent
    {
        $class = $this->typeMap[$envelope->eventType]
            ?? throw new \RuntimeException(
                "Unknown event type {$envelope->eventType}. Missing entry in typeMap."
            );

        $payload = $this->upcasters->upcast(
            $envelope->eventType,
            $envelope->schemaVersion,
            $envelope->payload,
        );

        return $class::fromPayload($payload);
    }
}

/**
 * Metadata for an event: who triggered it and in what context. The domain model
 * knows nothing about the request, so infrastructure supplies it only when writing.
 */
interface EventMetadataProvider
{
    /** @return array<string, mixed> */
    public function forEvent(DomainEvent $event): array;
}

/**
 * Default implementation. The correlation ID belongs to the whole request or triggering
 * message and carries over into the messages derived from them. The causation ID points
 * to the immediate cause, that is, the command or event that triggered this one.
 * Without them, the chain of causes in the Event Store cannot be pieced together afterward.
 *
 * bind() is called by a request listener or a Messenger middleware when a message
 * is received; it takes the IDs from a header or from a stamp of the triggering message.
 */
final class RequestEventMetadataProvider implements EventMetadataProvider
{
    private ?string $correlationId = null;
    private ?string $causationId = null;
    private ?string $userId = null;

    public function bind(?string $correlationId, ?string $causationId, ?string $userId): void
    {
        $this->correlationId = $correlationId;
        $this->causationId   = $causationId;
        $this->userId        = $userId;
    }

    /** @return array<string, mixed> */
    public function forEvent(DomainEvent $event): array
    {
        return [
            // No fallback to $event->eventId: every event would get
            // its own correlation and the chain would fall apart. Without a bound
            // context (console command, test), it stays null.
            'correlationId' => $this->correlationId,
            'causationId'   => $this->causationId,
            'userId'        => $this->userId,
        ];
    }
}

/** The write hit a different stream version - the aggregate must be reloaded. */
final class ConcurrencyException extends \RuntimeException
{
}
:::
*src/Infrastructure/EventSourcing/EventEnvelope.php*

The `typeMap` has to be registered, otherwise deserialization ends on an unknown type:

:::code{language="yaml" filename="config/services.yaml (excerpt: event type map)"}
services:
    # Autowiring cannot build an array of upcasters; they have to be listed.
    # The upcaster assumes UserRegistered in version 2 (firstName, lastName)
    # from section 13.11. With the version 1 class above, fromPayload() would
    # fail on the missing fullName – register it together with the move to v2.
    App\Infrastructure\EventSourcing\Versioning\UpcasterChain:
        arguments:
            $upcasters:
                - '@App\Infrastructure\Identity\Versioning\UserRegisteredV1ToV2Upcaster'

    App\Infrastructure\EventSourcing\EventSerializer:
        arguments:
            $typeMap:
                ordering.order_placed:      'App\Ordering\EventSourced\Event\OrderPlaced'
                ordering.order_item_added:  'App\Ordering\EventSourced\Event\OrderItemAdded'
                ordering.order_confirmed:   'App\Ordering\EventSourced\Event\OrderConfirmed'
                ordering.order_shipped:     'App\Ordering\EventSourced\Event\OrderShipped'
                identity.user_registered:   'App\Identity\Domain\Event\UserRegistered'
:::

:::code{language="php" filename="src/Infrastructure/EventSourcing/DoctrineEventStore.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\EventSourcing;

use App\SharedKernel\Domain\Event\DomainEvent;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;

final class DoctrineEventStore implements EventStore
{
    public function __construct(
        private readonly Connection $connection,
        private readonly EventSerializer $serializer,
        private readonly EventMetadataProvider $metadata,
    ) {}

    /**
     * @param DomainEvent[] $events
     */
    public function append(
        string $aggregateId,
        string $aggregateType,
        array $events,
        int $expectedVersion,
    ): void {
        $version = $expectedVersion;

        $this->connection->beginTransaction();

        try {
            foreach ($events as $event) {
                $version++;

                $this->connection->insert('event_store', [
                    'event_id'       => $event->eventId,
                    'aggregate_id'   => $aggregateId,
                    'aggregate_type' => $aggregateType,
                    'event_type'     => $event->eventType(),
                    'payload'        => json_encode($event->toPayload(), JSON_THROW_ON_ERROR),
                    // Correlation and causation IDs come from the request context; without them
                    // the metadata column is nothing but dead space in the table.
                    'metadata'       => json_encode(
                        $this->metadata->forEvent($event),
                        JSON_THROW_ON_ERROR,
                    ),
                    'schema_version' => $event->schemaVersion(),
                    'version'        => $version,
                    'occurred_on'    => $event->occurredAt->format('Y-m-d H:i:s.u'),
                ]);
            }

            $this->connection->commit();
        } catch (UniqueConstraintViolationException $e) {
            $this->connection->rollBack();
            throw new ConcurrencyException(
                "Concurrency conflict for aggregate {$aggregateId} at version {$version}.",
                previous: $e,
            );
        } catch (\Throwable $e) {
            $this->connection->rollBack();
            throw $e;
        }
    }

    /**
     * @return EventEnvelope[]
     */
    public function loadStream(string $aggregateId, int $fromVersion = 1): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT event_type, payload, schema_version, version, occurred_on
               FROM event_store
              WHERE aggregate_id = :aggregateId
                AND version >= :fromVersion
           ORDER BY version ASC',
            ['aggregateId' => $aggregateId, 'fromVersion' => $fromVersion],
        );

        return array_map(
            fn(array $row) => $this->serializer->deserialize($row),
            $rows,
        );
    }

    /**
     * Iterates over the whole Event Store in batches - memory-efficient for projection rebuilds.
     *
     * @return \Generator<EventEnvelope>
     */
    public function loadAll(int $batchSize = 500): \Generator
    {
        $lastId = 0;

        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT id, event_type, payload, schema_version, version, occurred_on
                   FROM event_store
                  WHERE id > :lastId
               ORDER BY id ASC
                  LIMIT :limit',
                ['lastId' => $lastId, 'limit' => $batchSize],
                ['limit' => ParameterType::INTEGER],
            );

            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                yield $this->serializer->deserialize($row);
            }
        } while (count($rows) === $batchSize);
    }
}
:::
*src/Infrastructure/EventSourcing/DoctrineEventStore.php*
:::

The `:limit` parameter in the `loadAll()` method has the explicit type `ParameterType::INTEGER`.
Without it, DBAL binds the value as a string, and MySQL rejects the expression `LIMIT '500'` as a
syntax error.

## 13.06 An aggregate with Event Sourcing {#aggregate-s-es}

An aggregate with state-based persistence changes its attributes directly. In Event Sourcing,
**every change of state goes through a domain event**: the aggregate's method records the event,
and only applying it changes the state.

The aggregate therefore contains two sets of methods:

- **Mutating methods** (the aggregate's public interface) – validate invariants, decide which event happens, and call an internal method that records the event (typically `recordEvent()`). The name deliberately differs from `record()` in the state-based [AggregateRoot](/zakladni-koncepty#aggregate-root-lifecycle); here the method also applies the event to the state and increments the stream version.
- **`apply*()` methods** (protected, see the comment in `applyEvent()`) – take a concrete event type and apply the change to the internal state. They are called both when a new event is recorded and during replay from the Event Store.

For testing, this means the **given/when/then** pattern: given are the historical events, when is
the call of a method on the aggregate, and then are the newly emitted events. Details in the chapter
[Testing DDD](/testovani-ddd).

:::callout{type="pattern"}
### PHP: the EventSourcedAggregate base class {#es-aggregate-base-heading}

:::code{language="php" filename="src/SharedKernel/Domain/EventSourcedAggregate.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain;

use App\SharedKernel\Domain\Event\DomainEvent;

abstract class EventSourcedAggregate
{
    /** @var DomainEvent[] Events recorded in the current transaction - waiting to be stored. */
    private array $recordedEvents = [];

    private int $version = 0;

    /**
     * Records a new event: applies it to the state, remembers it for persistence,
     * and increments the stream version - required for optimistic locking.
     */
    protected function recordEvent(DomainEvent $event): void
    {
        $this->applyEvent($event);
        $this->recordedEvents[] = $event;
        $this->version++;
    }

    /**
     * Replays historical events from the Event Store (without adding them to $recordedEvents).
     *
     * @param DomainEvent[] $events
     */
    public static function reconstituteFromEvents(array $events): static
    {
        $aggregate = new static();

        foreach ($events as $event) {
            $aggregate->applyEvent($event);
            $aggregate->version++;
        }

        return $aggregate;
    }

    /**
     * Replays additional events on an existing instance (for snapshot support).
     *
     * @param DomainEvent[] $events
     */
    public function replayEvents(array $events): void
    {
        foreach ($events as $event) {
            $this->applyEvent($event);
            $this->version++;
        }
    }

    /**
     * Restores the stream version when reconstructing from a snapshot.
     * Without it, the version would start at zero and optimistic locking
     * would fail with a conflict on the first save.
     */
    protected function restoreVersion(int $version): void
    {
        $this->version = $version;
    }

    /**
     * Dynamic dispatch to apply*() methods by event class.
     * Convention: apply + ShortClassName, e.g., applyOrderPlaced().
     * apply*() methods in subclasses MUST be protected (not private),
     * otherwise PHP cannot call them from the context of this parent class.
     */
    private function applyEvent(DomainEvent $event): void
    {
        $method = 'apply' . (new \ReflectionClass($event))->getShortName();

        if (!method_exists($this, $method)) {
            throw new \LogicException(
                sprintf('Aggregate %s must implement %s().', static::class, $method)
            );
        }

        $this->$method($event);
    }

    /**
     * Recorded events without removing them. The repository needs to see them
     * before writing - if it removed them up front and append() failed
     * on a version conflict, they would be gone from the aggregate for good.
     *
     * @return DomainEvent[]
     */
    public function recordedEvents(): array
    {
        return $this->recordedEvents;
    }

    /** @return DomainEvent[] */
    public function releaseEvents(): array
    {
        $events = $this->recordedEvents;
        $this->recordedEvents = [];
        return $events;
    }

    public function version(): int
    {
        return $this->version;
    }
}
:::
*src/SharedKernel/Domain/EventSourcedAggregate.php*
:::

In an event-sourced aggregate, the state is reconstructed by replay, and the inner properties stay
private – the `apply*` methods overwrite them repeatedly. That is why the getters at the end of the `Order` class below
replace `public private(set)` from the chapter [Aggregate Design](/navrh-agregatu); this is
a deliberate deviation from the convention of the rest of the book.

### PHP: events of the event-sourced aggregate {#es-events-heading}

The events extend `DomainEvent`, so they carry `eventId` and `occurredAt` and can be translated
into a payload and back. They hold their own data in primitive fields – precisely because they travel
to the Event Store and back through the serializer. They are created by the named constructor `create()`,
so they get their identity and time exactly once:

:::code{language="php" filename="src/Ordering/EventSourced/Event/OrderPlaced.php + OrderItemAdded.php + OrderConfirmed.php + OrderShipped.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\EventSourced\Event;

use App\Ordering\EventSourced\OrderItem;
use App\SharedKernel\Domain\Event\DomainEvent;
use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

final class OrderPlaced extends DomainEvent
{
    private function __construct(
        string $eventId,
        DateTimeImmutable $occurredAt,
        public readonly string $orderId,
        public readonly string $customerId,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public static function create(string $orderId, string $customerId): self
    {
        return new self(
            eventId:    (string) Uuid::v7(),
            occurredAt: new DateTimeImmutable('now', new \DateTimeZone('UTC')),
            orderId:    $orderId,
            customerId: $customerId,
        );
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): static
    {
        return new self(
            eventId:    $payload['eventId'],
            occurredAt: new DateTimeImmutable($payload['occurredAt'], new \DateTimeZone('UTC')),
            orderId:    $payload['orderId'],
            customerId: $payload['customerId'],
        );
    }

    public function eventType(): string { return 'ordering.order_placed'; }

    public function schemaVersion(): int { return 1; }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'eventId'    => $this->eventId,
            'occurredAt' => $this->occurredAt->format('Y-m-d H:i:s.u'),
            'orderId'    => $this->orderId,
            'customerId' => $this->customerId,
        ];
    }
}

final class OrderItemAdded extends DomainEvent
{
    private function __construct(
        string $eventId,
        DateTimeImmutable $occurredAt,
        public readonly string $orderId,
        public readonly OrderItem $item,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public static function create(string $orderId, OrderItem $item): self
    {
        return new self(
            eventId:    (string) Uuid::v7(),
            occurredAt: new DateTimeImmutable('now', new \DateTimeZone('UTC')),
            orderId:    $orderId,
            item:       $item,
        );
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): static
    {
        return new self(
            eventId:    $payload['eventId'],
            occurredAt: new DateTimeImmutable($payload['occurredAt'], new \DateTimeZone('UTC')),
            orderId:    $payload['orderId'],
            // A value object inside an event is reassembled by hand;
            // the serializer knows only the scalar payload.
            item:       new OrderItem(
                $payload['item']['productId'],
                $payload['item']['quantity'],
                $payload['item']['unitPriceInCents'],
            ),
        );
    }

    public function eventType(): string { return 'ordering.order_item_added'; }

    public function schemaVersion(): int { return 1; }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'eventId'    => $this->eventId,
            'occurredAt' => $this->occurredAt->format('Y-m-d H:i:s.u'),
            'orderId'    => $this->orderId,
            'item'       => [
                'productId'        => $this->item->productId,
                'quantity'         => $this->item->quantity,
                'unitPriceInCents' => $this->item->unitPriceInCents,
            ],
        ];
    }
}

final class OrderConfirmed extends DomainEvent
{
    private function __construct(
        string $eventId,
        DateTimeImmutable $occurredAt,
        public readonly string $orderId,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public static function create(string $orderId): self
    {
        return new self(
            eventId:    (string) Uuid::v7(),
            occurredAt: new DateTimeImmutable('now', new \DateTimeZone('UTC')),
            orderId:    $orderId,
        );
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): static
    {
        return new self(
            eventId:    $payload['eventId'],
            occurredAt: new DateTimeImmutable($payload['occurredAt'], new \DateTimeZone('UTC')),
            orderId:    $payload['orderId'],
        );
    }

    public function eventType(): string { return 'ordering.order_confirmed'; }

    public function schemaVersion(): int { return 1; }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'eventId'    => $this->eventId,
            'occurredAt' => $this->occurredAt->format('Y-m-d H:i:s.u'),
            'orderId'    => $this->orderId,
        ];
    }
}

final class OrderShipped extends DomainEvent
{
    private function __construct(
        string $eventId,
        DateTimeImmutable $occurredAt,
        public readonly string $orderId,
        public readonly string $trackingNumber,
    ) {
        parent::__construct($eventId, $occurredAt);
    }

    public static function create(string $orderId, string $trackingNumber): self
    {
        return new self(
            eventId:        (string) Uuid::v7(),
            occurredAt:     new DateTimeImmutable('now', new \DateTimeZone('UTC')),
            orderId:        $orderId,
            trackingNumber: $trackingNumber,
        );
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): static
    {
        return new self(
            eventId:        $payload['eventId'],
            occurredAt:     new DateTimeImmutable($payload['occurredAt'], new \DateTimeZone('UTC')),
            orderId:        $payload['orderId'],
            trackingNumber: $payload['trackingNumber'],
        );
    }

    public function eventType(): string { return 'ordering.order_shipped'; }

    public function schemaVersion(): int { return 1; }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'eventId'        => $this->eventId,
            'occurredAt'     => $this->occurredAt->format('Y-m-d H:i:s.u'),
            'orderId'        => $this->orderId,
            'trackingNumber' => $this->trackingNumber,
        ];
    }
}
:::

:::callout{type="pattern"}
### PHP: the Order aggregate with Event Sourcing {#es-order-aggregate-heading}

:::code{language="php" filename="src/Ordering/EventSourced/Order.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\EventSourced;

use App\Ordering\EventSourced\Event\OrderConfirmed;
use App\Ordering\EventSourced\Event\OrderPlaced;
use App\Ordering\EventSourced\Event\OrderItemAdded;
use App\Ordering\EventSourced\Event\OrderShipped;
use App\Ordering\Domain\ValueObject\OrderStatus;
use App\Ordering\EventSourced\Exception\EmptyOrderException;
use App\Ordering\EventSourced\Exception\InvalidOrderStateTransitionException;
use App\SharedKernel\Domain\EventSourcedAggregate;

final class Order extends EventSourcedAggregate
{
    private string $orderId;
    private string $customerId;
    private OrderStatus $status;

    /** @var OrderItem[] */
    private array $items = [];

    private ?string $trackingNumber = null;

    // Static factory - creates an order in the Draft state
    public static function place(string $orderId, string $customerId): self
    {
        $order = new self();
        $order->recordEvent(OrderPlaced::create($orderId, $customerId));

        return $order;
    }

    public function addItem(OrderItem $item): void
    {
        if ($this->status !== OrderStatus::Draft) {
            throw new InvalidOrderStateTransitionException('Items can only be added to draft orders.');
        }

        $this->recordEvent(OrderItemAdded::create($this->orderId, $item));
    }

    public function confirm(): void
    {
        if ($this->status !== OrderStatus::Draft) {
            throw new InvalidOrderStateTransitionException('Only draft orders can be confirmed.');
        }
        if (empty($this->items)) {
            throw new EmptyOrderException('Cannot confirm an empty order.');
        }

        $this->recordEvent(OrderConfirmed::create($this->orderId));
    }

    public function ship(string $trackingNumber): void
    {
        if ($this->status !== OrderStatus::Confirmed) {
            throw new InvalidOrderStateTransitionException('Only confirmed orders can be shipped.');
        }

        $this->recordEvent(OrderShipped::create($this->orderId, $trackingNumber));
    }

    // --- apply* methods - MUST be protected (not private) so the base class can call them dynamically ---
    // --- They contain ONLY the change of internal state, no domain logic ---

    protected function applyOrderPlaced(OrderPlaced $event): void
    {
        $this->orderId    = $event->orderId;
        $this->customerId = $event->customerId;
        $this->items      = [];
        $this->status     = OrderStatus::Draft;
    }

    protected function applyOrderItemAdded(OrderItemAdded $event): void
    {
        $this->items[] = $event->item;
    }

    protected function applyOrderConfirmed(OrderConfirmed $event): void
    {
        $this->status = OrderStatus::Confirmed;
    }

    protected function applyOrderShipped(OrderShipped $event): void
    {
        $this->status         = OrderStatus::Shipped;
        $this->trackingNumber = $event->trackingNumber;
    }

    // --- Snapshot: bypasses replaying the whole stream for long-lived aggregates ---

    /**
     * Serializes the state into a snapshot. It must cover everything the
     * apply* methods set - whatever is missing here is silently lost after loading from a snapshot.
     *
     * @return array<string, mixed>
     */
    public function toSnapshot(): array
    {
        return [
            'orderId'        => $this->orderId,
            'customerId'     => $this->customerId,
            'status'         => $this->status->value,
            'trackingNumber' => $this->trackingNumber,
            'items'          => array_map(
                fn(OrderItem $item) => [
                    'productId'        => $item->productId,
                    'quantity'         => $item->quantity,
                    'unitPriceInCents' => $item->unitPriceInCents,
                ],
                $this->items,
            ),
        ];
    }

    /**
     * Reconstruction from a snapshot. It does not call apply*(); it sets the state directly -
     * and through restoreVersion() it restores the stream version, without which
     * optimistic locking would fail on the first save.
     *
     * @param array<string, mixed> $state
     */
    public static function reconstituteFromSnapshot(array $state, int $version): self
    {
        $order = new self();

        $order->orderId        = $state['orderId'];
        $order->customerId     = $state['customerId'];
        $order->status         = OrderStatus::from($state['status']);
        $order->trackingNumber = $state['trackingNumber'];
        $order->items          = array_map(
            fn(array $item) => new OrderItem(
                $item['productId'],
                $item['quantity'],
                $item['unitPriceInCents'],
            ),
            $state['items'],
        );

        $order->restoreVersion($version);

        return $order;
    }

    // Getters for the application layer
    public function orderId(): string         { return $this->orderId; }
    public function status(): OrderStatus     { return $this->status; }
    public function trackingNumber(): ?string { return $this->trackingNumber; }
}
:::
*src/Ordering/EventSourced/Order.php*
:::

The aggregate holds an item as an immutable record. It must be serializable, because it travels
inside an event to the Event Store and back:

:::code{language="php" filename="src/Ordering/EventSourced/OrderItem.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\EventSourced;

final readonly class OrderItem
{
    public function __construct(
        public string $productId,
        public int $quantity,
        public int $unitPriceInCents,
    ) {}
}
:::

The model has its own namespace `App\Ordering\EventSourced`, not `App\Ordering\Domain\Model`.
The reason is practical: the event-sourced `Order` is a different model of the same concept than the state-based
aggregate from the other chapters. Sharing both the name and the namespace would mean two incompatible classes
in one place.

The identifiers here are primitive strings, not value objects as in the rest of the book.
This is the chapter's second deliberate deviation: the event is serialized to the Event Store
and back, so the primitive shape keeps the example readable without a layer of conversion types.
For the same reason, `OrderItem` carries the price as an `int` in cents instead of `Money`,
and `addItem()` takes the whole item, not the trio of `ProductId`, quantity, and `Money`
as the canonical aggregate does.
In production, the value objects stay, and the serializer handles the conversion.

### Loading the aggregate from the event stream (replay)

The repository of an event-sourced aggregate does not read an entity table. It loads the event stream from the Event Store
and passes it to the static factory method `reconstituteFromEvents()`. The resulting state of the aggregate
corresponds exactly to the history of its events.

:::callout{type="warn"}
### Replay must not call out {#replay-gateways-heading}

The `apply*()` methods change internal state only. As soon as any of them sent an email,
charged a payment, or called an external API, every reconstruction of the aggregate would perform that action
again. Fowler already warns about the same risk with gateways to surrounding systems
[[1]](https://martinfowler.com/eaaDev/EventSourcing.html): the gateway must know that a replay
is running, and in that mode it must not reach outside.

Replay happens in three places in this chapter: when reconstituting an aggregate, when rebuilding
a projection, and when loading from a snapshot. The defense is organizational: side effects belong in
handlers of published events, never in `apply*()` methods and never in projectors,
which a rebuild runs again.
:::

:::diagram{fig="13.6-A" title="Replaying an aggregate from the event stream" src="images/diagrams/14_event_sourcing/event_store_replay.svg"}
:::

:::callout{type="pattern"}
### PHP: an event-sourced repository for the Order aggregate {#es-repo-heading}

:::code{language="php" filename="src/Infrastructure/Ordering/EventSourcedOrderRepository.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\Ordering;

use App\Ordering\EventSourced\Order;
use App\Ordering\Domain\Exception\OrderNotFoundException;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Infrastructure\EventSourcing\EventStore;
use App\Infrastructure\EventSourcing\EventSerializer;

final class EventSourcedOrderRepository
{
    private const AGGREGATE_TYPE = 'ordering.order';

    public function __construct(
        private readonly EventStore $eventStore,
        private readonly EventSerializer $serializer,
    ) {}

    public function load(string $orderId): Order
    {
        $envelopes = $this->eventStore->loadStream($orderId);

        if (empty($envelopes)) {
            throw OrderNotFoundException::withId(OrderId::fromString($orderId));
        }

        $events = array_map(
            fn($envelope) => $this->serializer->toEvent($envelope),
            $envelopes,
        );

        return Order::reconstituteFromEvents($events);
    }

    public function save(Order $order): void
    {
        $newEvents = $order->recordedEvents();

        if (empty($newEvents)) {
            return;
        }

        // expectedVersion = the current version BEFORE the new events
        $expectedVersion = $order->version() - count($newEvents);

        $this->eventStore->append(
            $order->orderId(),
            self::AGGREGATE_TYPE,
            $newEvents,
            $expectedVersion,
        );

        // Only now is the write certain. On a ConcurrencyException, the events stay
        // in the aggregate, and the caller can load a fresh state and try again.
        $order->releaseEvents();
    }
}
:::
*src/Infrastructure/Ordering/EventSourcedOrderRepository.php*
:::

## 13.07 Projections {#projekce}

The Event Store is append-only and cannot answer ad hoc queries such as “all orders of customer X
with a total value over CZK 1,000”. For queries like that, **projections** are built next to it:
denormalized read models built from the event stream specifically for the shape of the application's queries.

:::diagram{fig="13.7-A" title="Flow of an event from the aggregate to the read model via a projector" src="images/diagrams/14_event_sourcing/projection_lifecycle.svg"}
:::

### Synchronous vs. asynchronous projections

- **Synchronous projection** – The projection is updated directly in the same transaction as the write of the event. It guarantees consistent data at the moment of the response to the command, but it increases write latency and introduces tight coupling between the write and read sides.
- **Asynchronous projection** – After being stored in the Event Store, events are put into a queue (Symfony Messenger plus a transport such as RabbitMQ or Redis). The projector is a consumer that processes messages independently. The read model is inconsistent for a short time window (eventual consistency), but the write side is faster and decoupled.

### A projection as a position in the stream {#pozice-projekce}

An asynchronous projection is better described by the *catch-up subscription* model than as
“a handler that receives messages”: the projection keeps a **position** (checkpoint) in the stream and reads on
from it. Three operational properties follow. Restarting the projector breaks nothing;
it continues from the stored position. A rebuild means setting the position to zero
and letting the projection catch up with the history. And the difference between the last written event and the projection's position is the *lag*,
the one number that really tells you about the health of the read side; it belongs in monitoring.

The [Practical problems with projections](#prakticke-problemy-projekci) section uses a checkpoint
table for idempotence, that is, to answer the question “have I already processed this event?”.
That is a derived role of the checkpoint. The primary one is the position. The table in the example
holds no position; it serves only for deduplication. Sagas and Process Managers
use the same model of a position in the stream too. On top of the event stream, though, they maintain
a process in progress rather than a read model (chapter [Sagas and Process Managers](/sagy-a-process-managery)).

The read model has its own table. It is created by a migration like any other, except that it can be
dropped at any time and rebuilt from the Event Store:

:::code{language="sql" filename="migrations/snippet.sql"}
CREATE TABLE order_summary (
    order_id     VARCHAR(36)  NOT NULL PRIMARY KEY,
    customer_id  VARCHAR(36)  NOT NULL,
    status       VARCHAR(20)  NOT NULL,
    item_count   INT UNSIGNED NOT NULL DEFAULT 0,
    -- Money in cents; the column holds the total for the whole order.
    total_amount BIGINT       NOT NULL DEFAULT 0,
    placed_at    DATETIME     NOT NULL,
    shipped_at   DATETIME     NULL,
    tracking_no  VARCHAR(100) NULL,

    KEY idx_customer (customer_id, placed_at)
) ENGINE=InnoDB;
:::

:::callout{type="pattern"}
### PHP: OrderSummaryProjection and an asynchronous projector {#projekce-php-heading}

:::code{language="php" filename="src/Infrastructure/Ordering/Projection/OrderSummaryProjector.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\Ordering\Projection;

use App\Ordering\EventSourced\Event\OrderConfirmed;
use App\Ordering\EventSourced\Event\OrderPlaced;
use App\Ordering\EventSourced\Event\OrderItemAdded;
use App\Ordering\EventSourced\Event\OrderShipped;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Projector that builds the order_summary table from domain events.
 *
 * Each handle*() method corresponds to one event type and is registered
 * as a separate Messenger handler by the #[AsMessageHandler] attribute at method level.
 */
final class OrderSummaryProjector
{
    public function __construct(
        private readonly Connection $connection,
    ) {}

    #[AsMessageHandler(bus: 'event.bus')]
    public function handleOrderPlaced(OrderPlaced $event): void
    {
        $this->connection->insert('order_summary', [
            'order_id'      => $event->orderId,
            'customer_id'   => $event->customerId,
            'status'        => 'draft',
            'item_count'    => 0,
            'total_amount'  => 0,
            'placed_at'     => $event->occurredAt->format('Y-m-d H:i:s'),
            'shipped_at'    => null,
            'tracking_no'   => null,
        ]);
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function handleOrderItemAdded(OrderItemAdded $event): void
    {
        // item_count counts order lines, total_amount counts cents.
        // A line's price is quantity times unit price - without multiplying,
        // the read model would show the price of one piece for a “3 pieces” item.
        $lineTotal = $event->item->quantity * $event->item->unitPriceInCents;

        $this->connection->executeStatement(
            'UPDATE order_summary
                SET item_count   = item_count + 1,
                    total_amount = total_amount + :lineTotal
              WHERE order_id = :orderId',
            ['lineTotal' => $lineTotal, 'orderId' => $event->orderId],
        );
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function handleOrderConfirmed(OrderConfirmed $event): void
    {
        $this->connection->executeStatement(
            'UPDATE order_summary SET status = :status WHERE order_id = :orderId',
            ['status' => 'confirmed', 'orderId' => $event->orderId],
        );
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function handleOrderShipped(OrderShipped $event): void
    {
        $this->connection->executeStatement(
            'UPDATE order_summary
                SET status      = :status,
                    shipped_at  = :shippedAt,
                    tracking_no = :trackingNo
              WHERE order_id = :orderId',
            [
                'status'     => 'shipped',
                'shippedAt'  => $event->occurredAt->format('Y-m-d H:i:s'),
                'trackingNo' => $event->trackingNumber,
                'orderId'    => $event->orderId,
            ],
        );
    }
}
:::
*src/Infrastructure/Ordering/Projection/OrderSummaryProjector.php*
:::

Asynchronous delivery of events to projectors through Symfony Messenger requires a configured
transport and routing in `config/packages/messenger.yaml`:

:::callout{type="pattern"}
### YAML: Symfony Messenger configuration for asynchronous projections {#messenger-yaml-heading}

:::code{language="yaml" filename="config/packages/messenger.yaml (excerpt – full configuration in the CQRS chapter)"}
framework:
    messenger:
        transports:
            # Name and queue match the canonical configuration from the CQRS chapter
            async_events:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                options:
                    queue_name: events

        routing:
            # All domain events are routed to the asynchronous transport
            'App\Ordering\EventSourced\Event\OrderPlaced':    async_events
            'App\Ordering\EventSourced\Event\OrderItemAdded': async_events
            'App\Ordering\EventSourced\Event\OrderConfirmed': async_events
            'App\Ordering\EventSourced\Event\OrderShipped':   async_events
:::
*config/packages/messenger.yaml*
:::

The list of classes in `routing` is the item people forget about with Event Sourcing. Event types
multiply quickly, and a missing line shows itself only by the projection going silent. Since Symfony 7.2,
routing can be attached directly to the event with the `#[AsMessage('async_events')]` attribute, and the YAML list dropped.
The configuration then cannot drift apart from the domain model, because it lives in the same class.

Projections can be **rebuilt** by replaying the whole Event Store from the beginning. When the domain
requirements change, it is enough to create a new projection and replay the history. CRUD systems do not have this
option – the historical data is no longer available in them.

Where the event types themselves come from is a question for the domain, not for infrastructure.
The fastest way to uncover them is the workshop described in the chapter [Event Storming and Domain Storytelling](/event-storming):
the orange stickies with domain events are direct candidates for the content of the event stream.

## 13.08 The Event Store as an outbox {#outbox}

The projectors from the previous section receive events from an asynchronous queue. In doing so, they silently
assume that an event reliably reaches the message broker after it is written to the Event Store.
Without additional infrastructure, that does not hold. Writing to the database and publishing to the broker are two independent operations; if
the process crashes between them, the event is stored but never reaches the consumers. This *dual-write
problem*, its variants, and the general solution with complete code are covered in the chapter
[Outbox Pattern](/outbox-pattern). Here, only what is specific to Event Sourcing:
no second table is needed.

### The relay reads directly from event_store {#es-outbox-heading}

The `event_store` table has the properties of an outbox table on its own. It is an append-only
log, and each record is created in the same transaction as the corresponding domain change. What gets
added is a **relay worker** that reads new rows by `id` and sends them to Messenger.
It stores the position of the last published row in a checkpoint table, so after a restart it
continues where it left off. The checkpoint alone is not enough, though. Because of the gap problem
described in the following callout, it has to be complemented by one of the mitigations: overlap
with deduplication, selection via `FOR UPDATE SKIP LOCKED`, or CDC.
The relay implementation is the same as for a regular outbox, whether it is a polling worker
under supervisord or the CDC variant; see
[Relay process – two variants](/outbox-pattern#relay).

:::callout{type="warn"}
### Auto-increment does not guarantee commit order {#auto-increment-gap-heading}

The `id` value is assigned at INSERT, not at commit. A transaction with a lower `id` can therefore
commit later than a concurrent transaction with a higher one. A relay that has meanwhile moved
its checkpoint past the higher `id` will never read the delayed row, and the event is silently lost.
There are three mitigations. Polling with overlap, that is, also reading a piece of history behind the checkpoint,
combined with deduplication at the consumers. Selecting unpublished rows via
`FOR UPDATE SKIP LOCKED` instead of a checkpoint. Or logical decoding over the transaction log
(Debezium), which reads events in commit order.
:::

### Delivery guarantees and their consequences {#outbox-zaruky-heading}

The outbox gives **at-least-once** delivery within one channel. Specifically:

- **At-least-once:** if the relay crashes between the dispatch and the checkpoint update, the same event is published again after the restart. Consumers must be idempotent – exactly as the following section shows for projectors.
- **Ordering:** the relay publishes in ascending order of `id`. Within the stream of one aggregate, this matches the order of versions, so the projector sees `OrderPlaced` before `OrderShipped`. Across aggregates, ordering is not guaranteed, and because of the gap problem described above, it is not a reliable global commit order.
- **Latency:** between the commit of an event and its delivery to the projector there is a window corresponding to the relay's polling interval. In practice, 100 ms to 1 s; lower latency comes from an output transport that can push (e.g., PostgreSQL `LISTEN/NOTIFY` or Debezium).

You do not have to write the push variant on PostgreSQL yourself. The Doctrine transport of Symfony Messenger
has used `LISTEN/NOTIFY` on PostgreSQL since Symfony 5.1; it is controlled by the `use_notify` option
in the transport configuration and is enabled by default. A worker consuming from the transport
then does not wait for the polling tick but is woken up by a notification from the database. That does not make
the relay over `event_store` any faster, though: where it reads the table directly and Messenger plays no part
in that role, you need your own implementation.

## 13.09 Practical problems with projections {#prakticke-problemy-projekci}

Simple projection examples leave out four operational problems: idempotence, error states,
rebuilds, and eventual consistency from the user interface's point of view.

### Projector idempotence

An asynchronous transport (RabbitMQ, Redis Streams, Amazon SQS) guarantees that a message is delivered
**at least once** (at-least-once delivery). A message can therefore be delivered repeatedly – after
a timeout, a worker restart, or a network outage. When a projector is not idempotent, repeated
processing corrupts the data: duplicate rows, doubled amounts, inconsistent counts.

The projector below is a **variant** of `OrderSummaryProjector` from the previous section, not an addition
to it. If you copy both classes, you get two registered handlers for `OrderPlaced`,
and the second one ends with a `UniqueConstraintViolationException`. Only one of them belongs
in the application.

Idempotence can be achieved in two ways: an **upsert** (INSERT … ON DUPLICATE KEY UPDATE)
instead of a plain INSERT, or a **tracking table** of already processed events.
With a tracking table, the checkpoint record and the projection write must happen in one
database transaction – the atomicity of both writes is the essence of idempotence. Otherwise, a worker crash
between them would silently lose the event.

:::callout{type="pattern"}
### PHP: an idempotent projector with a tracking table {#idempotent-projector-heading}

:::code{language="php" filename="src/Infrastructure/Ordering/Projection/IdempotentOrderProjector.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\Ordering\Projection;

use App\Ordering\EventSourced\Event\OrderPlaced;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Idempotent projector: before processing, it checks whether the event
 * has already been processed, using the projection_checkpoint table.
 *
 * Note: the #[AsMessageHandler] attribute on the class registers __invoke() as the handler.
 * For projectors handling several event types, put the attribute
 * on the individual methods - see OrderSummaryProjector above.
 */
#[AsMessageHandler(bus: 'event.bus')]
final class IdempotentOrderProjector
{
    public function __construct(
        private readonly Connection $connection,
    ) {}

    public function __invoke(OrderPlaced $event): void
    {
        // The checkpoint and the projection run in one transaction. Otherwise, a worker crash
        // between the two writes would leave a checkpoint without a projection,
        // and a repeated delivery would silently skip the event.
        $this->connection->transactional(function () use ($event): void {
            // Atomic check + record: INSERT IGNORE returns 0 affected rows
            // if the eventId already exists → the event has already been processed.
            $affected = $this->connection->executeStatement(
                'INSERT IGNORE INTO projection_checkpoint (event_id, projection_name, processed_at)
                 VALUES (:eventId, :projection, NOW(6))',
                ['eventId' => $event->eventId, 'projection' => 'order_summary'],
            );

            if ($affected === 0) {
                return; // Duplicate delivery - skip it
            }

            // The projection logic itself
            $this->connection->insert('order_summary', [
                'order_id'     => $event->orderId,
                'customer_id'  => $event->customerId,
                'status'       => 'draft',
                'item_count'   => 0,
                'total_amount' => 0,
                'placed_at'    => $event->occurredAt->format('Y-m-d H:i:s'),
            ]);
        });
    }
}
:::
*src/Infrastructure/Ordering/Projection/IdempotentOrderProjector.php*
:::

:::callout{type="pattern"}
### SQL: the `projection_checkpoint` table for tracking processed events {#checkpoint-ddl-heading}

:::code{language="sql" filename="migrations/snippet.sql"}
CREATE TABLE projection_checkpoint (
    event_id        CHAR(36)     NOT NULL COMMENT 'UUID of the event - reference to event_store.event_id',
    projection_name VARCHAR(100) NOT NULL COMMENT 'Name of the projection, e.g. order_summary',
    processed_at    DATETIME(6)  NOT NULL COMMENT 'Time of processing',

    PRIMARY KEY (event_id, projection_name)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Tracking table for idempotent projectors - prevents duplicate processing';
:::
*migrations/snippet.sql*
:::

:::callout{type="note"}
### Alternative: an upsert without a tracking table {#idempotence-tip-heading}

For projections whose result is a single row per aggregate (typically summary tables), it is simpler
to use `INSERT … ON DUPLICATE KEY UPDATE`. A tracking table pays off when one
event updates several tables or rows and the whole operation must happen exactly once.
:::

:::callout{type="warn"}
### Out-of-order delivery: an UPDATE without a row is silently lost {#out-of-order-heading}

An at-least-once transport does not guarantee ordering either. If `OrderItemAdded` arrives before
`OrderPlaced`, the projector runs an UPDATE on a row that does not exist yet – the statement succeeds,
affects zero rows, and the event disappears without a single error in the log. The defense is an upsert that creates the missing row, or a version column in the read model.
The projector then applies the event only when its version follows the stored one;
otherwise it returns it to the queue for later processing.
:::

### Error states and retry strategies

A projector can fail for many reasons: temporary unavailability of the database, an invalid payload
in an old event without an upcaster, or a bug in the projection logic. Symfony Messenger
offers two mechanisms for these:

- **Retry transport** – after a failure, the message automatically returns to the queue with exponential backoff (defaults: 3 retries with a multiplier of 2, `max_delay` 0, meaning no cap, and a jitter of 0.1 that spreads the retries out in time).
- **Failed transport (dead letter queue)** – after the retry attempts are exhausted, the message moves to a separate queue, where it waits for manual intervention. The event is not lost, and the rest of the queue is not blocked.

:::callout{type="pattern"}
### YAML: Messenger configuration with retries and a dead letter queue {#messenger-retry-heading}

The following configuration extends the [basic setup](#messenger-yaml-heading) from the previous
section with a retry strategy and a failed transport:

:::code{language="yaml" filename="config/packages/messenger.yaml (excerpt: retry and dead letter)"}
framework:
    messenger:
        # Failed transport - messages land here after the retry attempts are exhausted
        failure_transport: failed

        transports:
            async_events:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                options:
                    queue_name: events
                retry_strategy:
                    max_retries: 3
                    delay: 1000        # 1 second
                    multiplier: 2      # exponential backoff: 1s, 2s, 4s
                    max_delay: 60000   # at most 60 seconds between attempts

            failed:
                # The Doctrine transport is a separate package:
                # composer require symfony/doctrine-messenger
                dsn: 'doctrine://default?queue_name=failed'

        routing:
            'App\Ordering\EventSourced\Event\OrderPlaced':    async_events
            'App\Ordering\EventSourced\Event\OrderItemAdded': async_events
            'App\Ordering\EventSourced\Event\OrderConfirmed': async_events
            'App\Ordering\EventSourced\Event\OrderShipped':   async_events
:::
*config/packages/messenger.yaml*
:::

Symfony Messenger commands serve to diagnose and reprocess failed messages:

- `bin/console messenger:failed:show` – shows the messages in the dead letter queue
- `bin/console messenger:failed:retry` – tries to process the messages again
- `bin/console messenger:failed:remove {id}` – removes an invalid message

In day-to-day operation, a few options turn these commands into a triage tool.
`messenger:failed:show --stats` prints counts by message class, so a single faulty projection
is visible at first glance; `--class-filter` then limits the listing (and, since Symfony 7.3, the removal too)
to a single message type. Bulk cleanup after a fixed bug is handled by `messenger:failed:remove --all`.
For projectors with long-running batches, Symfony 7.2 added `messenger:consume --keepalive`, which
keeps telling the transport that the message is being worked on and prevents a premature redelivery.
At a high event throughput, `--fetch-size` (Symfony 8.1) reduces overhead by taking messages
from the transport in batches instead of one at a time.

### Rebuilding projections

The ability to rebuild a projection from scratch is a practical defense in Event Sourcing against bugs
in projection logic. In production, however, it is not a trivial task. A rebuild must run separately
from the normal operation of the projector, the old data must be removed correctly, and once it finishes, the
projection must match the current state of the Event Store.

:::callout{type="pattern"}
### PHP: a Symfony console command for rebuilding a projection {#rebuild-command-heading}

:::code{language="php" filename="src/Infrastructure/EventSourcing/Console/RebuildProjectionCommand.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\EventSourcing\Console;

use App\Infrastructure\EventSourcing\EventStore;
use App\Infrastructure\EventSourcing\EventSerializer;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

#[AsCommand(
    name: 'app:projection:rebuild',
    description: 'Rebuilds a projection by replaying all events from the Event Store.',
)]
final class RebuildProjectionCommand extends Command
{
    /** @var array<string, array{projector: object, table: string}> Registry of projectors by name */
    private array $projectors = [];

    /**
     * @param iterable<string, object> $projectors Symfony tagged_iterator
     * @param array<string, string>    $projectionTables Map: projection name → table name
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly EventStore $eventStore,
        private readonly EventSerializer $serializer,
        #[AutowireIterator('app.projection', indexAttribute: 'key')]
        iterable $projectors,
        #[Autowire(param: 'app.projection_tables')]
        array $projectionTables,
    ) {
        parent::__construct();
        foreach ($projectors as $name => $projector) {
            $this->projectors[$name] = [
                'projector' => $projector,
                'table'     => $projectionTables[$name] ?? throw new \InvalidArgumentException(
                    "Projection '{$name}' has no table defined in \$projectionTables.",
                ),
            ];
        }
    }

    protected function configure(): void
    {
        $this->addArgument('projection', InputArgument::REQUIRED, 'Name of the projection to rebuild');
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Skips the confirmation (for CI and scripts)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $name = $input->getArgument('projection');

        if (!isset($this->projectors[$name])) {
            $io->error("Projection '{$name}' does not exist. Available: " . implode(', ', array_keys($this->projectors)));
            return Command::FAILURE;
        }

        $config = $this->projectors[$name];
        $table  = $config['table'];

        $io->warning("The rebuild deletes the data of projection '{$name}' (table '{$table}') and replays the whole Event Store.");

        // The command deletes a production read model. Without confirmation, it can be run by mistake,
        // and the error is noticed only by a user whose data disappears from the screen.
        if (!$input->getOption('force') && !$io->confirm('Continue?', false)) {
            $io->text('Cancelled.');
            return Command::SUCCESS;
        }

        // 1. Delete the existing projection data - the table name comes from a whitelist,
        //    not from user input, so there is no risk of SQL injection.
        $this->connection->executeStatement("TRUNCATE TABLE {$table}");

        // 2. Delete the checkpoint records for this projection
        $this->connection->executeStatement(
            'DELETE FROM projection_checkpoint WHERE projection_name = :name',
            ['name' => $name],
        );

        // 3. Replay all events from the Event Store. Dispatch follows the
        //    handle{EventName}() convention - events for which the projector
        //    has no handler are skipped. A projector written as __invoke()
        //    does not follow this convention: the rebuild would delete its checkpoints
        //    and then replay nothing. Either add handle*() methods to it,
        //    or do not put it under the 'app.projection' tag.
        $projector = $config['projector'];
        $count = 0;
        $batchSize = 500;

        foreach ($this->eventStore->loadAll($batchSize) as $envelope) {
            $event  = $this->serializer->toEvent($envelope);
            $method = 'handle' . (new \ReflectionClass($event))->getShortName();

            if (!method_exists($projector, $method)) {
                continue;
            }

            $projector->$method($event);
            $count++;

            if ($count % $batchSize === 0) {
                $io->text("Processed {$count} events…");
            }
        }

        $io->success("Projection '{$name}' rebuilt. {$count} events in total.");
        return Command::SUCCESS;
    }
}
:::
*src/Infrastructure/EventSourcing/Console/RebuildProjectionCommand.php*
:::

The command does not find the projectors on its own. `AutowireIterator` collects services by tag,
and the table map comes from a parameter, so both have to be in the configuration:

:::code{language="yaml" filename="config/services.yaml (excerpt: projection registry)"}
parameters:
    app.projection_tables:
        order_summary: 'order_summary'

services:
    App\Infrastructure\Ordering\Projection\OrderSummaryProjector:
        tags:
            # 'key' becomes the projection name that the command expects as its argument
            - { name: 'app.projection', key: 'order_summary' }
:::

:::callout{type="warn"}
### Caution: rebuilds in production {#rebuild-warning-heading}

Before running a rebuild in production, **stop the asynchronous workers**
(`messenger:consume`); otherwise the worker and the rebuild command write concurrently
to the same projection. Once the rebuild finishes, start the workers again. For projections with millions
of events, consider processing in smaller batches and monitoring memory.

Taking a projection offline is hard to defend for a system with an SLA, though. The operational alternative is
a **blue/green rebuild**: the new projection is built into a shadow table (`order_summary_new`)
while the original keeps serving queries. The rebuild catches up with the history, then only picks up live
events, and once the lag is practically zero, reads switch to the new table:
by renaming it, switching a view, or changing the configuration. The old table stays for a few days
as a safety net for rollback. The cost is twice the space for the duration of the switch.
:::

### Eventual consistency and the user interface

An asynchronous projection creates a time window, typically milliseconds to a few seconds, in which the user
has performed an action but the read model does not show it yet. After clicking “Confirm”, the listing
still shows “Draft”. The architecture counts on this; it is not a bug. UI strategies are covered in the
[Eventual consistency in practice](/cqrs#eventual-consistency) section of the CQRS chapter: optimistic
updates, Post-Redirect-Get, polling, and synchronous projections for critical paths.

:::callout{type="note"}
### Synchronous projections as a pragmatic compromise {#ec-note-heading}

If the application has no heavy load on the write side and the write latency is acceptable,
**synchronous projections** are enough at first. You switch to asynchronous ones only when
updating within the transaction becomes a bottleneck. In the early phases of a project, this removes
the problems with eventual consistency.
:::

## 13.10 Snapshotting {#snapshotting}

Aggregate event streams grow as the system ages. An aggregate with thousands of events has to
load and replay all of those rows on every command. The performance problem shows up in production
sooner than the team expects.

The **snapshotting** pattern keeps the current state of the aggregate at regular intervals – after every
N events or on a schedule. On the next load, the repository looks up the latest snapshot and fetches from the Event
Store only the events newer than that snapshot. Young calls this construct
a *Rolling Snapshot* and stresses its nature
[[2]](https://cqrs.files.wordpress.com/2010/11/cqrs_documents.pdf): it is a denormalization
of the aggregate's state at a given moment, that is, a performance heuristic, not a source of truth.
The event stream remains the source of truth, and a snapshot can be thrown away and rebuilt at any time.

:::diagram{fig="13.10-A" title="Snapshot strategy: condensed state instead of a full replay" src="images/diagrams/14_event_sourcing/snapshot_strategy.svg"}
:::

### When to create snapshots

- After replaying the aggregate starts to slow down measurably – the threshold depends on the domain and typically ranges from hundreds to thousands of events. The interval in the example below (50) is a tunable parameter, not a recommendation.
- Periodically (e.g., once a day) for aggregates with a high event frequency.
- On demand – as an optimization step after a data migration or import.

:::callout{type="pattern"}
### PHP: the Snapshot class and a repository with snapshot support {#snapshot-php-heading}

:::code{language="php" filename="src/Infrastructure/EventSourcing/Snapshot.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\EventSourcing;

use DateTimeImmutable;

/**
 * A snapshot holds the serialized state of an aggregate at a specific version of the event stream.
 */
final class Snapshot
{
    public function __construct(
        public readonly string $aggregateId,
        public readonly string $aggregateType,
        public readonly int $version,
        public readonly array $state,       // serialized state of the aggregate
        public readonly DateTimeImmutable $takenAt,
    ) {}
}
:::
*src/Infrastructure/EventSourcing/Snapshot.php*

Snapshots have their own table. The latest snapshot per aggregate is enough; older ones can be deleted:

:::code{language="sql" filename="migrations/snippet.sql"}
CREATE TABLE aggregate_snapshot (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aggregate_id   VARCHAR(36)  NOT NULL,
    aggregate_type VARCHAR(100) NOT NULL,
    version        INT UNSIGNED NOT NULL,
    state          JSON         NOT NULL,
    taken_at       DATETIME(6)  NOT NULL,

    -- One snapshot per aggregate and version; writing the same version twice is an error.
    UNIQUE KEY uniq_snapshot (aggregate_id, aggregate_type, version),
    -- Loading always goes for the newest version, hence descending.
    KEY idx_latest (aggregate_id, aggregate_type, version DESC)
) ENGINE=InnoDB;
:::

:::code{language="php" filename="src/Infrastructure/EventSourcing/SnapshotStore.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\EventSourcing;

interface SnapshotStore
{
    /** The latest snapshot of the aggregate, or null if none exists. */
    public function findLatest(string $aggregateId, string $aggregateType): ?Snapshot;

    public function save(Snapshot $snapshot): void;
}
:::
*src/Infrastructure/EventSourcing/SnapshotStore.php*

The implementation is short; only one spot in it deserves attention: it looks for the **highest
version**, not the last written row. The order of writes need not match the order of versions:

:::code{language="php" filename="src/Infrastructure/EventSourcing/DoctrineSnapshotStore.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\EventSourcing;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;

final readonly class DoctrineSnapshotStore implements SnapshotStore
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function findLatest(string $aggregateId, string $aggregateType): ?Snapshot
    {
        $row = $this->connection->fetchAssociative(
            'SELECT aggregate_id, aggregate_type, version, state, taken_at
               FROM aggregate_snapshot
              WHERE aggregate_id = :aggregateId
                AND aggregate_type = :aggregateType
           ORDER BY version DESC
              LIMIT 1',
            ['aggregateId' => $aggregateId, 'aggregateType' => $aggregateType],
        );

        if ($row === false) {
            return null;
        }

        return new Snapshot(
            aggregateId:   $row['aggregate_id'],
            aggregateType: $row['aggregate_type'],
            version:       (int) $row['version'],
            state:         json_decode($row['state'], true, 512, JSON_THROW_ON_ERROR),
            takenAt:       new DateTimeImmutable($row['taken_at'], new \DateTimeZone('UTC')),
        );
    }

    public function save(Snapshot $snapshot): void
    {
        $this->connection->insert('aggregate_snapshot', [
            'aggregate_id'   => $snapshot->aggregateId,
            'aggregate_type' => $snapshot->aggregateType,
            'version'        => $snapshot->version,
            'state'          => json_encode($snapshot->state, JSON_THROW_ON_ERROR),
            'taken_at'       => $snapshot->takenAt->format('Y-m-d H:i:s.u'),
        ]);
    }
}
:::
*src/Infrastructure/EventSourcing/DoctrineSnapshotStore.php*

:::code{language="php" filename="src/Infrastructure/Ordering/SnapshottingOrderRepository.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\Ordering;

use App\Ordering\EventSourced\Order;
use App\Ordering\Domain\Exception\OrderNotFoundException;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Infrastructure\EventSourcing\EventStore;
use App\Infrastructure\EventSourcing\Snapshot;
use App\Infrastructure\EventSourcing\SnapshotStore;
use App\Infrastructure\EventSourcing\EventSerializer;

final class SnapshottingOrderRepository
{
    private const AGGREGATE_TYPE    = 'ordering.order';
    private const SNAPSHOT_INTERVAL = 50; // tunable parameter, not a recommendation

    public function __construct(
        private readonly EventStore    $eventStore,
        private readonly SnapshotStore $snapshotStore,
        private readonly EventSerializer $serializer,
    ) {}

    public function load(string $orderId): Order
    {
        // 1. Try to load a snapshot
        $snapshot = $this->snapshotStore->findLatest($orderId, self::AGGREGATE_TYPE);

        if ($snapshot !== null) {
            // 2a. We have a snapshot - replay only the events newer than the snapshot
            $fromVersion = $snapshot->version + 1;
            $aggregate   = Order::reconstituteFromSnapshot($snapshot->state, $snapshot->version);
        } else {
            // 2b. No snapshot - replay the whole event stream from the beginning
            $fromVersion = 1;
            $aggregate   = null;
        }

        $envelopes = $this->eventStore->loadStream($orderId, $fromVersion);

        if (empty($envelopes) && $aggregate === null) {
            throw OrderNotFoundException::withId(OrderId::fromString($orderId));
        }

        if (!empty($envelopes)) {
            $events = array_map(
                fn($e) => $this->serializer->toEvent($e),
                $envelopes,
            );

            if ($aggregate !== null) {
                $aggregate->replayEvents($events);
            } else {
                $aggregate = Order::reconstituteFromEvents($events);
            }
        }

        return $aggregate;
    }

    public function save(Order $order): void
    {
        $newEvents = $order->recordedEvents();

        if (empty($newEvents)) {
            return;
        }

        $expectedVersion = $order->version() - count($newEvents);

        $this->eventStore->append(
            $order->orderId(),
            self::AGGREGATE_TYPE,
            $newEvents,
            $expectedVersion,
        );

        // Only now is the write certain. On a ConcurrencyException, the events stay
        // in the aggregate, and the caller can load a fresh state and try again.
        $order->releaseEvents();

        // Automatic snapshotting. A modulo test would skip the boundary
        // every time one save() stores several events at once - going from version 49
        // to 51 it never hits fifty. That is why crossing a multiple
        // decides, not an exact match.
        if (intdiv($order->version(), self::SNAPSHOT_INTERVAL)
            > intdiv($expectedVersion, self::SNAPSHOT_INTERVAL)) {
            $this->snapshotStore->save(new Snapshot(
                aggregateId:   $order->orderId(),
                aggregateType: self::AGGREGATE_TYPE,
                version:       $order->version(),
                state:         $order->toSnapshot(),
                takenAt:       new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            ));
        }
    }
}
:::
*src/Infrastructure/Ordering/SnapshottingOrderRepository.php*
:::

Snapshotting rests on two aggregate methods shown in the
[PHP: the Order aggregate with Event Sourcing](#es-order-aggregate-heading) section: `toSnapshot(): array`
serializes the current state, and the static `reconstituteFromSnapshot(array $state, int $version)`
loads it back. Unlike `reconstituteFromEvents()`, it does not call `apply*()`: it sets the properties
directly from the snapshot and restores the stream version through `restoreVersion()` from the base class.
Without the restored version, optimistic locking would fail on the first save. Because the snapshot
copies the aggregate's internal state, its format must evolve together with the domain model.

:::callout{type="warn"}
### Invalidating snapshots on a schema change {#snapshot-invalidation-heading}

When the structure of the aggregate changes (new properties, renames, type changes), old snapshots
become invalid – deserialization returns an incomplete or wrong state. Solution:
either add a version number to the snapshot and implement a migration (analogous to upcasters),
or invalidate (delete) the older snapshots and let the repository replay the whole
event stream. For aggregates with short streams (dozens of events), invalidation is sufficient;
for long streams (thousands of events), a migration pays off.
The performance impact is covered in the chapter [Read Models, Projections, and Performance](/vykonnostni-aspekty).
:::

## 13.11 Event versioning {#verzovani-udalosti}

A stored event keeps its shape forever. The domain model, meanwhile, evolves:
attributes are added, the data structure changes, fields are split or merged. The old event
then has to be read by new code.

This backward readability is provided by **event versioning**. The most widespread pattern is **upcasting**: during
deserialization, an older version of the payload is transformed into the current format, so the domain model
works only with the newest version. The most thorough treatment of the topic is Young's book *Versioning
in an Event Sourced System* [[8]](https://leanpub.com/esversioning), which is also the source of most
of the terminology in use today – weak schema, copy and replace, double write.

How much work versioning takes is largely decided by the split described in the
[Internal and published events](#interni-a-publikovane-udalosti) section. For an internal event,
you are the only consumer, and an upcaster is enough. For a published one, you are changing a contract with other teams,
and you cannot do without a transition period.

### Why versioning is necessary

- **The append-only principle** – Events in the Event Store cannot be changed. If you change an event's schema, the old data stays in its original format forever.
- **Replay and projections** – When projections are rebuilt or an aggregate is replayed, *all* historical events are replayed, including those from the first versions of the system.
- **System longevity** – An event-sourced system can run for years. Over that time, the domain requirements change many times, and the event schemas have to evolve with them.

### The Upcaster pattern

An upcaster transforms an event's payload from one version to the next. Upcasters are chained: if there is an event in version 1 and the current version is 3,
the transformation v1 → v2 → v3 takes place. Upcasting happens **on read** (deserialization),
not on write – the original data in the Event Store stays untouched.

:::callout{type="pattern"}
### PHP: the EventUpcaster interface {#upcaster-interface-heading}

:::code{language="php" filename="src/Infrastructure/EventSourcing/Versioning/EventUpcaster.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\EventSourcing\Versioning;

/**
 * An upcaster transforms an event's payload from an older version to a newer one.
 * Each upcaster is responsible for exactly one version transition (e.g., v1 → v2).
 */
interface EventUpcaster
{
    /**
     * The event type this upcaster applies to (e.g., “identity.user_registered”).
     */
    public function eventType(): string;

    /**
     * The source payload version this upcaster transforms.
     */
    public function fromVersion(): int;

    /**
     * The target payload version after the transformation.
     */
    public function toVersion(): int;

    /**
     * Transforms the payload from the source version to the target one.
     *
     * @param array<string, mixed> $payload Event data in the source version.
     * @return array<string, mixed> Event data in the target version.
     */
    public function upcast(array $payload): array;
}
:::
*src/Infrastructure/EventSourcing/Versioning/EventUpcaster.php*
:::

### A concrete example: splitting the `fullName` field

When the system launched, the `UserRegistered` event contained
the `fullName` field (the full name as one string). Later, a requirement arose to distinguish
first name and last name, so version 2 was created with two fields, `firstName`
and `lastName`. The Event Store, however, still contains thousands of v1 events with the `fullName` field.

:::callout{type="pattern"}
### PHP: an upcaster for UserRegistered v1 → v2 {#upcaster-impl-heading}

:::code{language="php" filename="src/Infrastructure/Identity/Versioning/UserRegisteredV1ToV2Upcaster.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\Identity\Versioning;

use App\Infrastructure\EventSourcing\Versioning\EventUpcaster;

/**
 * Transforms UserRegistered v1 (fullName) into v2 (firstName + lastName).
 *
 * Splitting strategy: the first word is firstName, the rest is lastName.
 * If the name contains only one word, lastName is set to an empty string.
 */
final readonly class UserRegisteredV1ToV2Upcaster implements EventUpcaster
{
    public function eventType(): string
    {
        return 'identity.user_registered';
    }

    public function fromVersion(): int
    {
        return 1;
    }

    public function toVersion(): int
    {
        return 2;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function upcast(array $payload): array
    {
        $fullName = $payload['fullName'] ?? '';
        $parts    = explode(' ', trim($fullName), 2);

        $payload['firstName'] = $parts[0];
        $payload['lastName']  = $parts[1] ?? '';

        // Remove the original field - the v2 schema no longer uses it
        unset($payload['fullName']);

        return $payload;
    }
}
:::
*src/Infrastructure/Identity/Versioning/UserRegisteredV1ToV2Upcaster.php*
:::

:::callout{type="pattern"}
### PHP: UpcasterChain – chaining upcasters during deserialization {#upcaster-chain-heading}

:::code{language="php" filename="src/Infrastructure/EventSourcing/Versioning/UpcasterChain.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\EventSourcing\Versioning;

/**
 * Chains upcasters and transforms a payload from any historical version
 * to the current version. Upcasters are applied in sequence: v1 → v2 → v3 → …
 */
final readonly class UpcasterChain
{
    /** @var array<string, array<int, EventUpcaster>> Key = eventType, inner key = fromVersion */
    private array $upcasters;

    /**
     * @param EventUpcaster[] $upcasters
     */
    public function __construct(array $upcasters)
    {
        $map = [];

        foreach ($upcasters as $upcaster) {
            $map[$upcaster->eventType()][$upcaster->fromVersion()] = $upcaster;
        }

        $this->upcasters = $map;
    }

    /**
     * Applies all relevant upcasters to the payload.
     *
     * @param string              $eventType      Event type (e.g., “identity.user_registered”).
     * @param int                 $schemaVersion  Version of the payload stored in the Event Store.
     * @param array<string, mixed> $payload        Original payload from the Event Store.
     * @return array<string, mixed> Transformed payload in the current version.
     */
    public function upcast(string $eventType, int $schemaVersion, array $payload): array
    {
        if (!isset($this->upcasters[$eventType])) {
            return $payload;
        }

        $version = $schemaVersion;

        while (isset($this->upcasters[$eventType][$version])) {
            $upcaster = $this->upcasters[$eventType][$version];
            $payload  = $upcaster->upcast($payload);
            $version  = $upcaster->toVersion();
        }

        return $payload;
    }
}
:::
*src/Infrastructure/EventSourcing/Versioning/UpcasterChain.php*
:::

`UpcasterChain` is integrated into `EventSerializer`. During deserialization,
`event_type` and `schema_version` are read from the stored record, and the payload goes through the chain of
upcasters. The `fromPayload()` method of the current event class then receives only the transformed data.

:::callout{type="note"}
### Weak vs. strong schema strategies {#schema-strategie-heading}

There are two approaches to the shape of the payload, and in practice they get mixed:

- **Weak schema** – The payload is mapped onto the event class tolerantly: matching fields are copied, missing ones stay unset (or get a default value), and extra ones are ignored. Adding or removing an optional field therefore needs no upcaster. The advantage is flexibility and development speed; the disadvantage is that errors in the mapping show up only at runtime, and consistency across versions is hard to verify.
- **Strong schema** – Each version of an event has an explicitly defined schema (e.g., using JSON Schema or a PHP class with validation). The upcaster then transforms between two well-defined structures. The advantage is greater safety and the possibility of automated compatibility testing; the disadvantage is higher overhead with every schema change.

For most projects, a **combination of both approaches** works well. Critical events in the Core Domain
get a strong schema: financial transactions, order states. A weak schema is enough
for notifications, activity logs, and other events in supporting contexts.
:::

### Changes that upcasting does not solve {#breaking-changes-heading}

Upcasting assumes that old data can be translated deterministically into the new format.
Some changes lack this property:

- **A semantic change of a field.** `Order.shippingPrice` originally included VAT;
  from v3 on, it does not. The old data cannot be translated correctly – the VAT rate
  at the time the order was placed is not stored in the event. An upcaster can only
  *assume* (e.g., a constant 21%). That is imprecise, and the reports then carry
  wrong numbers.
- **Event splitting.** The original `OrderPlaced` contained `customerData`
  inline. In the new version, it is split into `OrderPlaced` + `CustomerSnapshotted`
  (a separate event). The upcaster would have to create a *second* event from the first one,
  and that violates the principle “1 physical event in the Event Store = 1 logical fact”.
- **Event merging.** Two events, `ItemAdded` + `ItemQuantityChanged`, are
  merged into one `ItemUpserted` in the new domain. One-way upcasting
  is not enough; a transformation over the whole stream is needed.
- **A semantic bug in the domain logic.** The old data was valid according to
  the old model, but that model was wrong. A replay through the fixed code
  throws exceptions.

Four possible paths, from the most invasive to the least (the last one concerns published events):

:::callout{type="pattern"}
### Strategy 1: Copy-and-replace stream {#copy-replace-heading}

Run a one-off migration that reads the old stream, transforms the events
in PHP code (no upcaster, a full migration), and writes them to a **new** stream
(`order_v2`). The old stream remains as an audit trail, but the domain code
ignores it.

```text
order_v1 (frozen, audit only)
    │
    ▼ migration script
order_v2 (active)
```

Cost: the migration's running time (hours for large streams), and the need for a double write
during the transition period (the application writes to both streams until the migration is finished).
:::

:::callout{type="pattern"}
### Strategy 2: Multi-version event store {#multi-version-heading}

**Both versions** of the schemas physically coexist in the Event Store. When reconstructing an aggregate, the repository
decides by the `schema_version` column how to read each event. Newly created aggregates
write v2. Existing streams keep their v1 events until another domain operation
runs on the aggregate – from then on, its stream continues in the new shape (lazy migration).

Cost: the domain code must be able to handle both versions (branching in factory methods).
It fits when a breaking change affects only a small part of the streams.
:::

:::callout{type="pattern"}
### Strategy 3: Compensating event {#compensating-event-heading}

Instead of rewriting history, insert a **new event** that corrects
the old fact:

```text
v1: OrderPlaced(price=100, includedVAT=true)
v2: PriceCorrectedDueToVATBug(orderId, originalPrice=100, correctedNet=82.64)
v3: ... (further events work with the corrected value)
```

During replay, the domain code applies both events, and the state converges to the correct
value. The audit trail stays explicit: the old data is preserved, and the correction is
a separate fact.

Cost: the domain model accumulates the “noise” of event types that deal with past bugs.
After a few years in operation, historical corrections make up a noticeable share of the event types.

The pattern also has an older name. Young lists it as a *Reversal Transaction*
and derives it from the rule that an event-sourced system has no delete operation
[[2]](https://cqrs.files.wordpress.com/2010/11/cqrs_documents.pdf). A cancellation is modeled
as another transaction that returns the state back but keeps a trace of the original fact.
:::

:::callout{type="pattern"}
### Strategy 4: Double write {#double-write-heading}

The least invasive path for published events. For a transition period, the application writes
both versions of the schema side by side: the old one for existing consumers, the new one for those who have already
migrated. Consumers move at their own pace; no coordinated downtime is needed.
When the last of them has switched to the new version, writing the old one is turned off, and the upcaster for the history
stays.

```text
t0:  OrderPlaced v1  ──▶ consumers A, B, C
t1:  OrderPlaced v1 + v2 (double write)
t2:  consumer C migrated ──▶ v2
t3:  OrderPlaced v2  ──▶ consumers A, B, C
```

Cost: twice the volume of writes for the duration of the transition, and the risk that the two versions drift apart.
Writing both variants therefore belongs in one place – in the mapper from the internal event to the
published one, not in domain code. Young describes the strategy in his book on versioning as part of the chapter
on basic type-based versioning [[8]](https://leanpub.com/esversioning).
:::

:::callout{type="note"}
### Importing legacy data: migration events {#migracni-udalosti-heading}

Anyone introducing Event Sourcing into an existing system faces the same question: what to do with data for which
no history exists? The customer is in the database, but the event that created them never happened.
The temptation is to write the missing history after the fact and pretend it was always there. That, however,
puts invented facts into the stream, and the audit value of the log collapses.

For this situation, Verraes introduces *migration events* in a so-called ghost context
[[9]](https://verraes.net/2019/06/eventsourcing-patterns-migration-events-ghost-context/).
The import is modeled as a separate event named in the terminology of the old system:
`LegacyCustomerWasImported`, not `CustomerRegistered`. The stream then honestly says what
actually happened: as of this day, we took over the state from elsewhere. The procedure for migrating context by context
is covered in the chapter [Migrating from CRUD to DDD](/migrace-z-crud).
:::

### Archiving streams and storage tiering {#archivation-heading}

Aggregates with a long lifecycle (`UserAccount`, `Subscription`, `LedgerAccount`) accumulate
tens to hundreds of thousands of events over years of operation. The active Event Store table
grows, queries slow down, and snapshots have to be created more often.

The standard solution: **storage tiering** by the age of the stream.

- **Hot tier** (the primary database, whether MySQL or PostgreSQL) – events from the last 90 days, queries < 10 ms.
- **Warm tier** (a read replica or the same database on a slower disk) – events from 90 days to 2 years.
  Hydration reaches here only for forensic queries or a full projection replay.
- **Cold tier** (S3, Glacier, on-prem object storage) – events older than 2 years.
  Read-only; only audit reports and compliance need access to it.

Implementation: every night, a job runs that
moves `event_store` rows older than N days into an `event_store_archive` table
(or directly to S3 as Parquet). During hydration, the repository **does not read the cold tier by default**. If an aggregate needs history that reaches into the cold tier, the operator explicitly restores it
from a snapshot newer than the cold-tier boundary. For audit queries, there is a separate query
service that can read from all three tiers.

:::callout{type="warn"}
### GDPR and an immutable Event Store {#gdpr-event-store-heading}

The Event Store is append-only by definition, but the GDPR requires a right to erasure (Art. 17).
For personal data, the safer path is the **reference approach**, which Verraes calls
*forgettable payloads*
[[10]](https://verraes.net/2019/05/eventsourcing-patterns-forgettable-payloads/).
The event carries only the identifier of the data subject. The PII itself sits in a separate store outside the event
stream and is deleted with an ordinary DELETE. Neither the structure nor the audit value of the stream suffers,
and the deleted data is really gone.

The second option is **crypto-shredding**
[[11]](https://verraes.net/2019/05/eventsourcing-patterns-throw-away-the-key/). Each
data subject has a symmetric key in a separate `subject_keys` table, which is used during serialization to
encrypt the PII fields (`email`, `name`, `address`); the rest of the payload stays readable. After an erasure
request, the key is destroyed, and what remains of the audit is “user #42 performed an action at time T”, with no way
to identify the person. Verraes, however, adds a response from Harrison J. Brown, who consulted the matter
with a lawyer. Under the GDPR, encrypted personal data is still personal data, regardless
of whether the key still exists, and destroying the key alone does not satisfy an erasure request. Verraes
himself adds a technical caveat: a cipher that is unbreakable today may be a security
problem tomorrow.

For personal data, the reference approach is therefore the first choice. Crypto-shredding remains
for commercially sensitive data where no legal obligation to erase applies. The chapter describes technical options, not the legal position; the specific processing
is for a lawyer to assess, not an architect.
:::

:::faq{}
- question: What is Event Sourcing?
  answer: 'Event Sourcing is an approach to persisting state in which you do not store a current snapshot of the data but an append-only sequence of immutable events that led to the current state. The current state of an aggregate comes from replaying these events from the beginning. The system thus gains a complete audit trail and can reconstruct any past state after the fact. The principle is that the current state is derived from the history of events: the event log only grows with new records. See the <a href="#co-je-event-sourcing">What is Event Sourcing? section</a>.'
- question: What is the relationship between Event Sourcing and CQRS?
  answer: 'Event Sourcing and CQRS are two separate patterns that are often combined. CQRS works with classic ORM persistence too, and ES can be introduced without a formal split into write and read models. The symmetry does not hold, however: the write model of an event-sourced system cannot be queried other than by ID, so you end up building the read side anyway. In practice, they fit together well. ES naturally leads to separating writes (the event store) from reads (projections into read models), and that is exactly the idea of CQRS. More in the <a href="#vztah-k-cqrs">Relationship to CQRS section</a>.'
- question: What is an Event Store and what is it for?
  answer: 'An Event Store is a specialized append-only storage that persists the domain events of individual aggregates in chronological order. It typically provides queries on the event stream of a specific aggregate for its reconstruction, and a global query through which all projections read the events. The basic methods are <code>append()</code> and loading a stream (<code>loadStream()</code> in this chapter); more advanced solutions include optimistic locking on versions and publishing events to an event bus. Implementation-wise, there are three options. A specialized product (KurrentDB, which was called EventStoreDB until December 2024), a PHP library on top of a relational database (EventSauce, patchlevel/event-sourcing, prooph), or a minimalist layer of your own, like the one this chapter builds. A detailed walkthrough is in the <a href="#event-store">Implementing the Event Store section</a>.'
- question: What are projections in Event Sourcing?
  answer: 'A projection is a process that listens to events from the event store and builds read models from them – denormalized data structures intended for fast queries. A projection tends to be single-purpose: each read model usually has its own projection that keeps it up to date from the beginning or from the last processed offset. Projections can be rebuilt at any time by replaying events from the beginning, which is a safe way to fix errors in read models. A practical example is in the <a href="#projekce">Projections section</a>.'
- question: What is snapshotting for in Event Sourcing?
  answer: 'Snapshotting is a technique that periodically stores the serialized state of an aggregate so that its reconstruction does not have to replay the whole history of events from the beginning. On load, the latest snapshot is taken, and only the events that happened after it are applied. Snapshots solve the performance problem of long streams, typically for aggregates with thousands of events. For short streams, they are unnecessary and add operational complexity. A detailed discussion is in the <a href="#snapshotting">Snapshotting section</a>.'
- question: When does Event Sourcing pay off?
  answer: 'Event Sourcing pays off where the history of changes is valuable to the domain in itself (financial systems, warehouses, audited processes, regulated industries), or where you need to reconstruct the state at any point in the past. It is a poor fit for prototypes, MVPs, and plain CRUD applications. It is usually rolled out selectively in one Bounded Context, not across the whole application. Decision criteria are in the <a href="#kdy-pouzit">When to use Event Sourcing section</a>.'
:::
