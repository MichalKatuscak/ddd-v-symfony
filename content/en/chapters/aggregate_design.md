---
route: aggregate_design
path: /en/aggregate-design
title: Aggregate Design
page_title: "Aggregate Design in DDD: Boundaries and Transactions | DDD Symfony"
meta_description: "Where to draw an aggregate boundary so the project holds up in production. Rules from Vernon's Effective Aggregate Design, Doctrine ORM mapping, and the hot aggregate problem."
meta_keywords: "aggregate design, aggregate boundary, transactional consistency, eventual consistency, optimistic locking, invariants, Vaughn Vernon, Doctrine, Symfony 8, hot aggregate, large collection, snapshot, Domain-Driven Design"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-09-28
breadcrumb_name: Aggregate Design
schema_type: TechArticle
schema_headline: "Aggregate Design in DDD: Boundaries, Invariants, and Transactions"
chapter_number: "07"
category: Tactics
deck: "The aggregate boundary decides what changes in one transaction, what gets locked, and whether the system survives concurrent use. The chapter builds on Vernon's <em>Effective Aggregate Design</em> trilogy, shows the mapping in Doctrine ORM, and works through the harder cases: large collections, hot aggregates, snapshots in Event Sourcing, partitioning, and references between aggregates."
reading_time: 38
difficulty: 4
github_examples: Chapter02_AggregateDesign
---

The aggregate is the most demanding tactical pattern in DDD, because its boundary is a compromise between
consistency, performance, and scalability. Eric Evans described it in the sixth chapter of his 2003
book [[1]](https://www.dddcommunity.org/book/evans_2003/).
Vaughn Vernon devoted a three-part essay to it (2011) [[2]](https://www.dddcommunity.org/library/vernon_2011/)
and the whole tenth chapter of *Implementing Domain-Driven Design* (2013)
[[3]](https://www.informit.com/store/implementing-domain-driven-design-9780321834577).
In *Learning Domain-Driven Design* (2021), Vlad Khononov sums up the practical guidance
from another decade of production experience [[4]](https://www.oreilly.com/library/view/learning-domain-driven-design/9781098100124/).
The chapter builds on [DDD Building Blocks](/zakladni-koncepty) and prepares the ground for
[CQRS](/cqrs), [Event Sourcing](/event-sourcing),
and [Sagas and Process Managers](/sagy-a-process-managery).

## 07.01 Why aggregates exist {#why-aggregates}

An aggregate is a group of domain objects that the outside world treats as one indivisible unit
of consistency. Eric Evans introduced it as an answer to two questions that an object-oriented
model does not answer on its own. First: *who is responsible for enforcing invariants*.
Second: *what gets saved in one transaction*. The entry point into an aggregate is the **aggregate root**;
the other objects inside the boundary must not be directly accessible to the rest of the application.

Without an explicit boundary, a domain model degrades in one of two directions. Either the object graph grows
into a single transactional context spanning the whole domain (typically through bidirectional OneToMany
relations in Doctrine) and brings locks and deadlocks with it. Or the model falls apart into anemic,
thin objects where nobody enforces invariants, and the logic ends up in services. The aggregate
picks a compromise between the two extremes: a small consistent unit plus a clear rule for how it changes.

The boundary does more than define a transaction, though. In the *DDD Reference* (2015)
[[8]](https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf),
Evans also ties it to distribution: an aggregate stays together on one server, while different
aggregates may be spread across nodes. The aggregate boundary therefore also predetermines a later
shard or service boundary.

:::callout{type="note"}
An aggregate defines the boundary of one transaction. Whatever is inside changes together and is immediately
consistent. Whatever is outside changes with eventual consistency through domain events.
The boundary therefore also decides performance, availability, and user experience. In his essay *Life Beyond Distributed Transactions* (2007)
[[5]](https://queue.acm.org/detail.cfm?id=3025012),
Pat Helland showed that this compromise is unavoidable in distributed systems. DDD only gives it
a domain interpretation.
:::

:::diagram{fig="07.1-A" title="Order vs. Customer aggregate boundary" src="images/diagrams/21_aggregate_design/aggregate_boundary.svg"}
:::

## 07.02 Vaughn Vernon's four rules of thumb {#vernon-rules}

Vaughn Vernon summarized the most common traps of aggregate design in a series of three essays,
*Effective Aggregate Design*, in 2011 [[2]](https://www.dddcommunity.org/library/vernon_2011/).
The recommendations come from real projects where aggregates that were too large slowed performance
and aggregates that were too small violated invariants. Vernon calls them rules in the text, but he also
describes them as *rules of thumb*. The difference matters: in the second part he lists situations
in which they are broken deliberately. In the third part he condenses them into four points:

1. **Model true invariants in consistency boundaries.** If a rule
   must hold at every moment (for example, “the sum of the invoice lines equals the total price”),
   it belongs inside one aggregate. If a rule may be violated for a few seconds
   (for example, “a user who signs the contract receives a welcome email”), eventual consistency is enough.
2. **Design small aggregates.** The default choice is an aggregate with a single root
   object and a few value objects. A larger aggregate needs a concrete justification
   by an invariant, not ORM convenience or the mental inertia of layered CRUD. Vernon
   backs this up in the very first part with Niclas Hedhman's experience on a project for financial
   derivatives: roughly 70% of the aggregates consisted of the root alone with a few value objects,
   and the remaining 30% had two to three entities in total. Vernon explicitly does not treat this as a universal ratio.
3. **Reference other aggregates by identity.** Instead of an object reference,
   the aggregate holds an `OrderId` or a `CustomerId`. A Doctrine association between aggregates
   is a signal that a boundary is missing somewhere or that eventual consistency is waiting to be introduced.
4. **Use eventual consistency outside the boundary, after asking whose job it is.** A change in several
   aggregates is handled by a domain event and a separate transaction. “When X happens in aggregate A,
   a saga updates aggregate B.” Vernon discusses the question “whose job is it” already in the second part,
   and added it to the wording of the rule only in the third. The section
   [Invariants as the starting point of design](#invariants) covers it in more detail.

Vernon states a fifth principle directly in the first part, though without a number: a well-designed
Bounded Context modifies only one aggregate instance per transaction in all cases. In
*Learning DDD* (2021), Khononov makes it a rule of its own – **one database transaction
modifies exactly one aggregate** – and reads the need to commit changes in several aggregates as a
signal of a badly drawn boundary. If one command handler contains two `save()` calls
on different repositories, review the boundary. Either there should
be two commands, or this is a saga – a multi-step process with its own transaction for
each step.

## 07.03 Invariants as the starting point of design {#invariants}

An aggregate boundary cannot be derived from the database schema, an ER diagram, or existing code.
It starts from invariants, that is, from rules whose violation would put the model into an
inconsistent state. The notion of an invariant as a predicate comes from Design by
Contract: in *Object-Oriented Software Construction* (1997)
[[9]](https://www.informit.com/store/object-oriented-software-construction-9780136291558),
Bertrand Meyer defines it as a condition that holds before and after every public operation of an object.
Vernon reads it more narrowly, in domain terms: an invariant is a business rule that always holds, and for an
aggregate the consistency in question is transactional. Typical sources:

- **Summation rules.** The sum of the lines matches the total price. The number of
  reserved seats does not exceed capacity. The balance of debits and credits is zero.
- **State transitions.** An invoice in the `PAID` state cannot go back
  to `DRAFT`. An order past `SHIPPED` cannot be cancelled
  without a compensating operation.
- **Existence rules.** An invoice must have at least one line. A team
  must have at least one administrator.
- **Quantitative limits.** The maximum number of members in a team. A discount limit
  as a percentage of the order price. The maximum loan amount for a given credit rating.
- **Field interdependencies.** If `type = SUBSCRIPTION`,
  `renewalDate` must not be null. If `shippingMethod = PICKUP`,
  `address` may be null.

For each invariant, one question decides: *must a violation be impossible at every moment,
or is it enough to reconcile it with a delay?* The first category defines the aggregate
boundary. The second belongs outside it and is handled by a saga or a Process Manager (see the chapter
[Sagas and Process Managers](/sagy-a-process-managery)).

As long as the question is asked in technical terms, the answer is hard to find. Vernon therefore borrows from Evans
a rule of thumb aimed at the user: *whose job is it to keep this data consistent?*
If the job falls to the user who runs the use case, the rule belongs in one transaction
and therefore in one aggregate. If it falls to another user or to the system itself, eventual
consistency is enough. The question uncovers the real invariants of the domain and separates them from rules
that look like invariants only because of the shape of the database schema. Every
rule from the list above goes through it before the first sketch of the boundaries exists.

:::callout{type="pattern"}
**Discovering invariants**

1. From [Event Storming](/event-storming), pick all
   Hot Spot stickies (pink, rotated) and policy stickies (lilac).
2. For each rule, write the sentence “at every moment, it must hold that …”.
   If the sentence makes no sense without the word “eventually,” it is a candidate for a saga.
3. Draw a preliminary graph of entities. Connect the invariants to the entities they concern.
4. Draw an aggregate boundary around each cluster of entities that share one invariant.
   Clusters without a shared invariant are separate aggregates.
5. Test the boundary with the question “how many rows get loaded in the worst case?”.
   Calculate the estimate with the method from step 4 in the section [Step-by-step design workflow](#workflow);
   a collection whose growth nothing limits is a sign of an aggregate that is too large.
:::

## 07.04 Aggregate size and its consequences {#aggregate-size}

A large aggregate looks safe: “better more in one transaction than the risk of inconsistency.”
In practice the opposite holds, for three reasons:

- **Concurrency.** An optimistic lock guards the version of the root. Doctrine does not bump it
  on its own when a child changes (see [What Doctrine does not enforce](#doctrine-limits)), so the domain method
  has to touch a field on the root with every change to a child as well. With the version maintained this way, a larger
  aggregate means more conflicts. If `Project` holds all its `Task`s, two parallel edits
  of unrelated tasks bump the same version, and one of them ends with an `OptimisticLockException`.
  Without deliberately bumping the version, no conflict arises at all – the invariant is then violated silently
  (see [Anti-Patterns and Common Mistakes](/anti-vzory#agregat-problemy-heading)). In an online store context,
  a customer typically has one order in progress, so `Order` as an aggregate
  with dozens of `OrderItem`s is fine. A `Project` with a thousand `Task`s, by contrast, gives
  every team member a chance of conflicting with every other one.
- **Memory and IO.** Loading an aggregate hydrates the whole boundary.
  A `Project` with a thousand tasks means a thousand rows in every operation, even when
  only a single task changes. In Doctrine, lazy-loaded associations make it worse
  by generating N+1 queries.
- **Composite invariants.** A large aggregate contains rules that have nothing to do with
  each other. Every change has to pass validation of all of them at once, and the overhead grows
  with the number of protected invariants.

A practical heuristic: without a concrete invariant that *forces* two entities
to be present together in one transaction, there are two aggregates. The “convenience” of a Doctrine association
is not a domain reason.

:::callout{type="anti"}
**Anti-pattern: God Aggregate**

A **God Aggregate** is an aggregate that has gradually absorbed every
entity *somehow* related to the root. Symptom: the root has 10+ associations, loading
one aggregate generates dozens of JOINs, and any operation causes a large commit.

Remedy: for each column in an entity inside the aggregate, answer “does its value change
only in the same transaction as the root, or also on its own?”. Columns with an independent
lifecycle belong in a separate aggregate and are referenced by ID.
:::

## 07.05 Transactional consistency: one aggregate per transaction {#transactional-consistency}

The rule of thumb “one aggregate per transaction” is among the strictest in DDD, and Symfony projects
often break it. It rests on these reasons:

- The transaction boundary is a contract. If two aggregates change state together in one transaction,
  they effectively become one aggregate that happens to be split into two classes.
- Atomically modifying several aggregates makes a later split into microservices or
  into another Bounded Context harder. The aggregate boundary is the scaling boundary.
- An optimistic lock (`#[ORM\Version]` in Doctrine) guards one aggregate instance, and only
  for changes that touch a field on the root (see the section
  [Mapping in Symfony 8 and Doctrine ORM 3](#symfony-doctrine)). An attempt to cover two aggregates with it at once ends
  with a pessimistic lock, which lowers throughput and raises the risk of deadlock.
- In *Life Beyond Distributed Transactions*
  [[5]](https://queue.acm.org/detail.cfm?id=3025012),
  Helland shows that distributed transactions (XA, two-phase commit) do not work sustainably in practice.
  His *entity* is a collection of data that can be changed atomically inside, but never across
  boundaries. He described the same boundary four years before Vernon's essay, independently of DDD.

In Symfony 8 this means: `EntityManager::flush()` inside a command handler should
save the changes of *one* aggregate. A change in another aggregate belongs in a separate
handler, triggered through Messenger after the domain event is published.

:::code{language="php" filename="src/Banking/Application/TransferMoneyHandler.php (ANTI-PATTERN)" highlights="20,21,22,24,25"}
<?php

declare(strict_types=1);

namespace App\Banking\Application;

use App\Banking\Domain\Account\AccountRepository;
use Doctrine\ORM\EntityManagerInterface;

// ANTI-PATTERN: a transaction across two aggregates
final class TransferMoneyHandler
{
    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly EntityManagerInterface $em,
    ) {}

    public function __invoke(TransferMoney $cmd): void
    {
        $this->em->wrapInTransaction(function () use ($cmd): void {
            $source = $this->accounts->get($cmd->sourceId);
            $target = $this->accounts->get($cmd->targetId);

            $source->withdraw($cmd->amount);  // change to aggregate A
            $target->deposit($cmd->amount);   // change to aggregate B

            // wrapInTransaction() flushes and commits both atomically.
            // It looks safe, but in reality:
            //   1) a lock across two aggregates limits scaling,
            //   2) deadlock on concurrent transfers (A→B vs. B→A),
            //   3) this class cannot be split into microservices,
            //   4) there is no audit trail of the transfer attempt (failure = nothing happened).
        });
    }
}
:::

:::code{language="php" filename="src/Banking/Application/InitiateTransferHandler.php" highlights="21,22,23,24,26"}
<?php

declare(strict_types=1);

namespace App\Banking\Application;

use App\Banking\Domain\Account\AccountRepository;
use App\Banking\Domain\Transfer\TransferId;

// CORRECT: one aggregate per transaction, a saga via a domain event
final class InitiateTransferHandler
{
    public function __construct(
        private readonly AccountRepository $accounts,
    ) {}

    public function __invoke(InitiateTransfer $cmd): void
    {
        $source = $this->accounts->get($cmd->sourceId);

        // withdraw() records the event MoneyWithdrawn(transferId, sourceId, targetId, amount).
        // A second handler (TransferSaga) reacts and performs the deposit on the target
        // account in a separate transaction, or a compensation (refund) on failure.
        $source->withdraw($cmd->amount, $cmd->targetId, $cmd->transferId);

        $this->accounts->save($source);
        // The optimistic lock on $source prevents concurrent withdrawals.
        // If another InitiateTransfer arrived in parallel, the second one gets
        // an OptimisticLockException and the whole operation can be retried.
    }
}
:::

:::diagram{fig="07.5-A" title="Transaction flow: one aggregate per transaction + saga" src="images/diagrams/21_aggregate_design/transaction_flow.svg"}
:::

### When to break the rule {#breaking-the-rule}

Vernon added a section, *Reasons to Break the Rules*, with four situations
in which an experienced team breaks a rule of thumb deliberately – always aware of the price. The first three
concern committing several aggregates at once, the fourth concerns reference by identity.

1. **User interface convenience.** A form creates a batch of instances at once.
   If creating the batch is semantically the same as creating them one at a time,
   the violation has no consequences.
2. **Lack of technical mechanisms.** The project has no messaging, scheduler, or threads,
   so eventual consistency has nothing to deliver it.
3. **Global transactions.** The enterprise environment mandates 2PC, and the decision
   lies outside the team.
4. **Query performance.** Sometimes it pays to hold a direct reference to another aggregate, because
   looking it up through a repository would make the query more expensive.

Vernon introduces the term **user-aggregate affinity** for this: what counts is how many users touch
the same set of instances at the same moment. If a single user works on them, the risk
of conflict is low and the violation is cheap. If a whole team shares them, the price of every such
concession grows.

Khononov's diagnosis from [07.02](#vernon-rules) still applies: the boundary is reviewed
before anyone decides that the case really is one of the exceptions. Vernon closes the second part of the series
with a remark that you should not go looking for excuses to break the rules.

## 07.06 Eventual consistency between aggregates {#eventual-consistency}

Eventual consistency worries teams coming from a monolithic CRUD application.
Four steps replace a transaction across several aggregates:

1. The root of aggregate A performs an operation and publishes a domain event (e.g., `OrderPlaced`).
2. The Outbox Pattern (see the chapter [Outbox Pattern](/outbox-pattern)) ensures that
   the event reliably reaches the message broker, even when another component fails.
3. A handler or a saga receives the event and modifies aggregate B in a *separate* transaction.
4. When step 3 fails, the saga performs a compensation or a retry; the domain expects temporary
   inconsistency.

What decides is *how long the inconsistency may last*. The answer belongs not to the developer
but to the domain expert, and it tends to be more generous than expected. Vernon notes that experts
routinely accept a generous number of seconds, minutes, or hours, sometimes even days. Issuing an invoice after an order
is completed can tolerate minutes; so can propagating an address change to secondary contexts. Only processes
for which the expert accepts no delay at all are candidates for *one* aggregate rather than a saga.

:::callout{type="warn"}
**Watch the user experience**

Eventual consistency has clear back-end solutions (outbox, saga), but in the UI it requires
attention. A user who submits an order expects an “Order received” page. That page
must not be rendered from a read model the order has not reached yet.

Three proven approaches:

- **Wait-and-poll:** the command returns an ID, and the UI queries the read model
  with a short retry (max. 2–3 s), with a fallback to “processing.”
- **Optimistic update:** the UI immediately shows the expected state with a
  “pending” indicator. After confirmation (an event from the back end over WebSocket), the indicator is removed.
- **Read your writes:** the command returns the resulting read model directly
  in the response (it looks up the projection synchronously during the request lifecycle). This works
  for systems that are barely distributed, where the projection runs alongside the write model.
:::

E-commerce checkout is a typical example. Instead of “save the order, decrease stock,
and send an email in one transaction,” the process splits into three steps. The handler saves
the order and publishes `OrderPlaced`, which the `Order` aggregate recorded. The `InventoryReservationSaga` decreases
the stock in the `InventoryItem` aggregate in its own transaction. The confirmation email is then sent by
`OrderConfirmationEmailSaga`, again in a separate transaction. If the stock reservation fails
(the goods sold out in the meantime), the `OrderCancelledDueToOutOfStock` event triggers a compensation,
and the order is cancelled.

## 07.07 References by identity, not by object {#references-by-id}

Under Vernon's third rule of thumb, aggregates refer to each other by identifier (a value object
such as `OrderId` or `CustomerId`), not by object reference. The reasons:

- An object reference invites chained modification such as “`$order->getCustomer()->changeAddress(...)`”.
  Two aggregates then change in a single transaction, and the developer often does not even know it.
- In theory, Doctrine lazy loading separates the loading; in practice, it hides that the
  second aggregate is being loaded into memory. A hidden coupling arises: whatever changes through the proxy is saved by
  the next `flush()` together with the aggregate itself.
- An identifier reference works the same way in a monolith, a modular monolith, and microservices.
  Migrating between these deployment shapes requires no refactoring of the domain model, only replacing
  `CustomerRepository::get()` with an HTTP call.
- An identifier is serializable. A domain event that carries it travels through a message
  broker without loss of information.

Vernon himself allows an exception. In the second part of the series, he lists a direct reference to another
aggregate among the reasons to break the rules when it makes queries cheaper. In the third part, the team
then considers moving the bulky story text into a separate aggregate and referring to it through a direct,
lazily loaded reference, so it does not get loaded every time someone works with a backlog item. A single condition separates an exception from a mistake:
such a reference is used for reading. As soon as a domain method of the other aggregate is called through it,
the transaction has spread across the boundary and the benefit is gone. In the same spirit, Evans allows
passing a reference to an inner member of an aggregate to the outside, but only transiently, for a single operation;
the caller must not hold on to it.

:::code{language="php" filename="src/Ordering/Domain/ValueObject/OrderId.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\ValueObject;

use Symfony\Component\Uid\Uuid;

final readonly class OrderId
{
    public function __construct(
        public string $value,
    ) {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('OrderId must be a valid UUID');
        }
    }

    public static function generate(): self
    {
        return new self((string) Uuid::v7());
    }

    public static function fromString(string $value): self
    {
        return new self($value);
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
:::

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php" highlights="30,32,33,37,48,50,58,59,60,61,62,63,64,69"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\Event\OrderPlaced;
use App\Ordering\Domain\Event\OrderShipped;
use App\Ordering\Domain\Event\OrderCancelled;
use App\Ordering\Domain\Event\OrderConfirmed;
use App\Ordering\Domain\Event\OrderItemAdded;
use App\Ordering\Domain\Event\OrderPaid;
// Later chapters list the exceptions: the first two Implementation in Symfony 8
// (10.12), OrderLockedBySagaException the chapter on sagas (14.06).
use App\Ordering\Domain\Exception\EmptyOrderException;
use App\Ordering\Domain\Exception\OrderLockedBySagaException;
use App\Ordering\Domain\Exception\InvalidOrderStateTransitionException;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\OrderStatus;
use App\Ordering\Domain\ValueObject\ProductId;
// ShipmentId belongs to another context – only identity crosses the boundary,
// the same shape as OrderId (a final readonly class with a validated UUID).
use App\Shipping\Domain\ValueObject\ShipmentId;
use App\SharedKernel\Domain\AggregateRoot;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use App\SharedKernel\Domain\Money;

final class Order extends AggregateRoot
{
    /** @var Collection<int, OrderItem> */
    private Collection $items;

    // Asymmetric visibility: anyone can read, only code inside the class can write.
    // No getter is needed, and state transitions stay the only code that writes it.
    public private(set) OrderStatus $status;

    // The aggregate holds the confirmation time because a domain rule depends on it:
    // the cancellation window in the chapter on authorization. A value readable only from the event
    // would force the aggregate to dig into its own history.
    public private(set) ?\DateTimeImmutable $placedAt = null;

    // Semantic lock: while a process runs on the order, the user must not
    // touch it. More in the chapter on sagas, section on saga isolation.
    private bool $sagaInProgress = false;

    private function __construct(
        public readonly OrderId $id,
        public readonly CustomerId $customerId, // NOTE: an ID, not a Customer object
    ) {
        $this->status = OrderStatus::Draft;
        $this->items = new ArrayCollection();
    }

    // The book's canonical factory: identity and owner, nothing more. Ten
    // other chapters call it, so it must not disappear from here.
    public static function place(OrderId $id, CustomerId $customerId): self
    {
        $order = new self($id, $customerId);
        $order->record(new OrderPlaced($id, $customerId));

        return $order;
    }

    // The invariant “an order has at least one item” is enforced by the signature:
    // without a first item, the order does not come into existence. Next to place(), this is a second
    // factory, not its replacement.
    public static function placeWithFirstItem(
        CustomerId $customerId,
        ProductId $productId,
        int $quantity,
        Money $unitPrice,
        ?\DateTimeImmutable $at = null,
    ): self {
        $order = self::place(OrderId::generate(), $customerId);
        $order->addItem($productId, $quantity, $unitPrice);
        // The order arrived complete, so it leaves Draft right away.
        // Draft is the state of a cart in progress, not of a submitted order.
        $order->confirm($at);

        return $order;
    }

    public function addItem(ProductId $productId, int $quantity, Money $unitPrice): void
    {
        if ($this->status !== OrderStatus::Draft) {
            throw InvalidOrderStateTransitionException::notAllowedInState(
                'addItem',
                $this->status->value,
            );
        }

        // INVARIANT: one item per product – we add up the quantity, we do not duplicate
        foreach ($this->items as $existing) {
            if ($existing->productId->equals($productId)) {
                $existing->increaseQuantity($quantity);
                $this->record(new OrderItemAdded($this->id, $productId, $quantity));

                return;
            }
        }

        // The item gets a reference to the root – it holds the ManyToOne side
        // of the collection. It has no domain ID of its own, see the mapping below.
        $this->items->add(new OrderItem($this, $productId, $quantity, $unitPrice));
        $this->record(new OrderItemAdded($this->id, $productId, $quantity));
    }

    // The time can be passed in from outside for the same reason as in cancel(): the scenario
    // “confirmed at 10:00, cancelled at 12:00” could otherwise
    // be tested only through reflection.
    public function confirm(?\DateTimeImmutable $at = null): void
    {
        if ($this->status !== OrderStatus::Draft) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Confirmed->value,
            );
        }

        if ($this->items->isEmpty()) {
            throw EmptyOrderException::cannotConfirm();
        }

        $this->status = OrderStatus::Confirmed;
        $this->placedAt = $at ?? new \DateTimeImmutable();
        $this->record(new OrderConfirmed($this->id, $this->customerId, $this->placedAt));
    }

    // Without this transition, ship() is unreachable: the order has no other way
    // to get into the Paid state.
    public function markPaid(): void
    {
        // The command travels over an asynchronous transport with an at-least-once guarantee,
        // so a repeated delivery is not the caller's error.
        if ($this->status === OrderStatus::Paid) {
            return;
        }

        if ($this->status !== OrderStatus::Confirmed) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Paid->value,
            );
        }

        $this->status = OrderStatus::Paid;
        $this->record(new OrderPaid($this->id, new \DateTimeImmutable()));
    }

    public function ship(ShipmentId $shipmentId): void
    {
        if ($this->status === OrderStatus::Shipped) {
            return;
        }

        if ($this->status !== OrderStatus::Paid) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Shipped->value,
            );
        }

        $this->status = OrderStatus::Shipped;
        $this->record(new OrderShipped($this->id, $shipmentId, new \DateTimeImmutable()));
    }

    public function lockForSaga(): void
    {
        $this->sagaInProgress = true;
    }

    public function releaseSagaLock(): void
    {
        $this->sagaInProgress = false;
    }

    // The time comes in as a parameter, not as new \DateTimeImmutable() inside: the chapter
    // on authorization builds the cancellation window on it, and tests need to supply their own.
    public function cancel(string $reason, \DateTimeImmutable $when): void
    {
        // The lock is held by a process, not by a user. Without this condition, a cancellation
        // would go through in the middle of a saga, which would then still capture the payment and create
        // a shipment for an order that no longer exists.
        if ($this->sagaInProgress) {
            throw new OrderLockedBySagaException($this->id);
        }

        // Cancellation is an edge of the graph like any other: it cannot bring back a shipped
        // or delivered parcel; that is where compensation in the saga takes over.
        // The list matches the OrderStatus transition table from the chapter Implementation in Symfony 8.
        if (in_array($this->status, [OrderStatus::Shipped, OrderStatus::Delivered], true)) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Cancelled->value,
            );
        }

        // A repeated cancellation is not the caller's error; there is nothing left to do.
        // Without this branch, a saga retry would crash the handler.
        if ($this->status === OrderStatus::Cancelled) {
            return;
        }

        $this->status = OrderStatus::Cancelled;
        $this->record(new OrderCancelled(
            $this->id,
            $this->customerId,
            $reason,
            $when,
        ));
    }

    // Ownership belongs to the aggregate, not to a Voter. The chapter on authorization
    // builds its entire access decision on it.
    public function isOwnedBy(CustomerId $customerId): bool
    {
        return $this->customerId->equals($customerId);
    }

    public function totalAmount(): Money
    {
        // The guard is necessary: the canonical place() lets an empty order through.
        // Without it, the sum would silently return zero in a hard-coded currency.
        if ($this->items->isEmpty()) {
            throw EmptyOrderException::cannotBePlaced();
        }

        $items = $this->items->toArray();
        $total = $items[0]->subtotal(); // the first item determines the currency

        foreach (array_slice($items, 1) as $item) {
            $total = $total->add($item->subtotal());
        }

        return $total;
    }
}
:::

The constructor is `private`: static factories control how the aggregate comes into existence. With
`placeWithFirstItem()`, the signature itself enforces the invariant “an order must have at least one item.”
Without a first item, the order does not come into existence. The canonical
`place(OrderId, CustomerId)` from [DDD Building Blocks](/zakladni-koncepty#aggregates)
does not give this guarantee, so `totalAmount()` and `confirm()` check it at runtime.
`customerId` is a value object, not a reference to an entity.
The state transitions `confirm()`, `markPaid()`, `ship()`, and `cancel()` are the only way to
change `status`; there is no setter from the outside. The example deliberately relaxes the rule about the root version from section
[07.04](#aggregate-size): `addItem()` does not change any field on the root, so
it does not bump the version. The justification is user-aggregate affinity – items change only in the
Draft state, when a single customer works with the order. Where several people edit items
at the same time, the domain method has to touch the root as well (see [What Doctrine does not enforce](#doctrine-limits)). The `record()` call stores
the event in the internal queue of the `AggregateRoot` base class; collecting it through
`releaseEvents()` after the flush is described in the
[lifecycle section in DDD Building Blocks](/zakladni-koncepty#aggregate-root-lifecycle).

Since PHP 8.4, the language itself supports encapsulating state through asymmetric visibility:

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (excerpt)"}
final class Order extends AggregateRoot
{
    public private(set) OrderStatus $status;

    public function ship(ShipmentId $shipmentId): void
    {
        // ... state check ...
        $this->status = OrderStatus::Shipped; // writing only inside the class
    }
}
:::

Anyone can read a `public private(set)` property without a getter (`$order->status`),
but only code inside the class may write it.

The state transitions form a closed graph that has to be modeled in full. Each transition
corresponds to an edge of the graph. Paths missing from the graph are not “not implemented yet”
but forbidden. The diagram shows the lifecycle of the `Order` aggregate:

:::diagram{fig="07.7-A" title="State diagram of the Order aggregate" src="images/diagrams/21_aggregate_design/order_states.svg"}
:::

The events recorded by the transitions share one shape: the aggregate identity as a value
object and the time of occurrence. Projections and the outbox both rely on `occurredAt`, so every event carries the field,
and it has the same name everywhere.

:::code{language="php" filename="src/Ordering/Domain/Event/OrderItemAdded.php + OrderConfirmed.php + OrderPaid.php + OrderShipped.php + OrderCancelled.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Event;

use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\ProductId;
use App\Shipping\Domain\ValueObject\ShipmentId;

final readonly class OrderItemAdded
{
    public \DateTimeImmutable $occurredAt;

    public function __construct(
        public OrderId $orderId,
        public ProductId $productId,
        public int $quantity,
    ) {
        $this->occurredAt = new \DateTimeImmutable();
    }
}

final readonly class OrderConfirmed
{
    public function __construct(
        public OrderId $orderId,
        public CustomerId $customerId,
        public \DateTimeImmutable $occurredAt,
    ) {}
}

final readonly class OrderPaid
{
    public function __construct(
        public OrderId $orderId,
        public \DateTimeImmutable $occurredAt,
    ) {}
}

final readonly class OrderShipped
{
    public function __construct(
        public OrderId $orderId,
        public ShipmentId $shipmentId,
        public \DateTimeImmutable $occurredAt,
    ) {}
}

final readonly class OrderCancelled
{
    public function __construct(
        public OrderId $orderId,
        public CustomerId $customerId,
        public string $reason,
        public \DateTimeImmutable $occurredAt,
    ) {}
}
:::

Every domain operation records an event: `addItem()` as well as all the transitions `confirm()`,
`markPaid()`, `ship()`, and `cancel()`. If any of them stayed silent, projections and sagas would not
know about the change – and the tests in the chapter [Testing DDD](/testovani-ddd#unit-testy-domeny)
expect the events.
`OrderPaid` carries only the identity and the time. The saga learns who paid and how from the payment context's event; the `Order`
aggregate does not care.

Later chapters list the three exceptions the aggregate throws. `InvalidOrderStateTransitionException`
and `EmptyOrderException` are defined in the chapter
[Implementation in Symfony 8](/implementace-v-symfony#custom-exception-heading),
`OrderLockedBySagaException` in the chapter
[Sagas and Process Managers](/sagy-a-process-managery#semantic-lock-heading). All of them extend
`\DomainException`. The first two have named factories that the listing above calls;
`OrderLockedBySagaException` is created through its constructor with an `OrderId`.

`ShipmentId` lives in the `Shipping` context and has the same structure as `OrderId`:

:::code{language="php" filename="src/Shipping/Domain/ValueObject/ShipmentId.php"}
<?php

declare(strict_types=1);

namespace App\Shipping\Domain\ValueObject;

use Symfony\Component\Uid\Uuid;

final readonly class ShipmentId
{
    // The constructor is public, just like in OrderId. Otherwise the Messenger serializer
    // cannot build the value object, and the event cannot be restored from the queue.
    public function __construct(
        public string $value,
    ) {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('ShipmentId must be a valid UUID');
        }
    }

    public static function generate(): self
    {
        return new self((string) Uuid::v7());
    }

    public static function fromString(string $value): self
    {
        return new self($value);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
:::

## 07.08 Mapping in Symfony 8 and Doctrine ORM 3 {#symfony-doctrine}

Doctrine ORM is the default choice in Symfony projects, and its configuration often
decides whether the aggregate model stays clean or adapts to the database. Vernon
covers the aggregate in ch. 10 of IDDD and its persistence in ch. 12, “Repositories.” Six rules apply to Doctrine
ORM 3; a list of what Doctrine does not enforce for you follows them:

- **Associations only inside the aggregate.** `OneToMany` and `ManyToOne` connect only
  entities within the boundary of the same aggregate. A reference to another aggregate
  is a property of type `CustomerId`, mapped as a custom Doctrine type.
- **One repository per aggregate.** The repository returns only the root, never the inner entities. `get()`, `save()`, perhaps
  a few specialized methods, not the generic `findBy` from `EntityRepository`.
- **Optimistic lock on the root.** A `#[ORM\Version]` column on the root of the
  aggregate. A concurrent change to the root ends with an `OptimisticLockException`, which
  the application layer translates into a retry or a user-facing error. On its own, though, it does not cover changes to inner
  entities (see the paragraph on versioning below).
- **Events go out through the outbox.** Whatever is meant to leave the context is saved in the same transaction
  into an outbox table as an integration event. A separate worker then sends it to a Messenger
  transport (see the chapter [Outbox Pattern](/outbox-pattern)).
- **No cascading across the boundary.** `cascade: ['persist', 'remove']`
  between aggregates is a hidden transaction. Cascading is fine only inside an aggregate, for its own entities.
- **Embedded value objects.** Value objects with several fields (Money, Address)
  are mapped through `#[ORM\Embedded]`, not into separate tables.

:::code{language="php" filename="src/Ordering/Infrastructure/Doctrine/Type/OrderIdType.php"}
<?php

declare(strict_types=1);

// The type belongs to the context whose identity it converts. In the SharedKernel it
// would make the shared kernel depend on a Bounded Context.
namespace App\Ordering\Infrastructure\Doctrine\Type;

use App\Ordering\Domain\ValueObject\OrderId;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Type;

// CustomerIdType and ProductIdType look the same, only with a different VO and type name.
final class OrderIdType extends Type
{
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        // 36 characters = the RFC 4122 UUID notation returned by OrderId::generate()
        return $platform->getStringTypeDeclarationSQL(['length' => 36, 'fixed' => true]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?OrderId
    {
        return $value === null ? null : OrderId::fromString((string) $value);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value === null || $value instanceof OrderId) {
            return $value?->value;
        }

        // Without this branch, a string would end up as NULL and the query would silently
        // find nothing – the worst kind of bug, because nothing ever fails.
        throw InvalidType::new($value, self::class, ['null', OrderId::class]);
    }
}
:::

The class deliberately has no `getName()` method, because DBAL 4 removed it. The type name
(`order_id`) is determined solely by the key in the `doctrine.dbal.types` configuration below,
and the `#[ORM\Column(type: 'order_id')]` attribute refers to the type under the same name.
Along with `getName()`, the `requiresSQLCommentHint()` method disappeared too, so DBAL no longer
leaves a comment in the schema for a custom type. This does not affect schema comparison:
`AbstractPlatform::columnsEqual()` compares the generated SQL declaration, not the
PHP type, and the `CHAR(36)` from `OrderIdType` matches the introspected column. No empty
migrations result from it. You pay for the missing comment elsewhere: the schema diff can no longer tell apart two custom
types over the same SQL declaration, so a migration will not reveal that `order_id` was swapped
for `customer_id` in the mapping.

`CustomerIdType` and `ProductIdType`, which `doctrine.yaml` registers below, have
the same structure. They differ only in the type name and the value object they convert;
the book therefore does not list them.

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (mapping)" highlights="31,32,33,34,35,36,37,39,40,42,43,44,51,52"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\OrderStatus;
use App\SharedKernel\Domain\AggregateRoot;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'orders')]
final class Order extends AggregateRoot
{
    #[ORM\Column(enumType: OrderStatus::class)]
    public private(set) OrderStatus $status;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $placedAt = null;

    #[ORM\Column(type: 'boolean')]
    private bool $sagaInProgress = false;

    // The mapping changes the collection type: instead of the list<OrderItem> array
    // from the pure domain variant, Doctrine requires a Collection.
    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(
        mappedBy: 'order',
        targetEntity: OrderItem::class,
        cascade: ['persist', 'remove'], // OK: cascading inside the aggregate
        orphanRemoval: true,
    )]
    private Collection $items;

    // NOTE: no ManyToOne to Customer – only CustomerId.
    // No ManyToOne to Product – only ProductId in OrderItem.

    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'order_id')]
        public readonly OrderId $id,

        #[ORM\Column(type: 'customer_id')]
        public readonly CustomerId $customerId, // an ID, not a ManyToOne to Customer
    ) {
        $this->status = OrderStatus::Draft;
        $this->items = new ArrayCollection();
    }

    // ... factory methods, domain operations ...
}
:::

This listing **replaces** the property declarations from 07.07; it is not added to them. Anyone who
pastes both blocks one after the other gets `Cannot redeclare Order::$status`, and the same for `$placedAt`
and `$items`. The identity and the owner stay promoted in the constructor; the Doctrine attributes
sit directly on the parameters, so they too have one declaration, not two. The methods
and factories, on the other hand, come from 07.07; the listing leaves them out only for length.

:::callout{type="note"}
**An entity mapped by Doctrine can be `final`**

On older stacks this did not hold: Doctrine generated a proxy class that extended
the entity, so `final` ended in an error when the proxy was created. Since PHP 8.4 and Doctrine
ORM 3.4, lazy loading uses native lazy objects, and those create no
subclass. A ghost is an instance of the same class. In DoctrineBundle 3, which ships with
Symfony 8, native lazy objects are always enabled and cannot be turned off.

The restriction is therefore gone, and `final` on an entity works. Anyone maintaining a project on an older
Symfony still has to account for it.
:::

The mapping above refers to two classes that do not work without attributes of their own.
`Money` is an embeddable value object; `OrderItem` is a full entity inside the
aggregate boundary and needs its own identity and a back reference, otherwise
`mappedBy: 'order'` has no counterpart and the mapping fails. The third class in the listing,
`ShippingAddress`, shows an embeddable with several fields and its own validation. The canonical `Order`
does not carry it as a property – just like the version from
[DDD Building Blocks](/zakladni-koncepty#aggregates) and the rest of the book with the two-parameter
`place()`. An order extended with `shippingAddress` appears only in the specifications
in the chapter [Supporting Tactical Patterns](/mene-zname-vzory#spec-domain):

:::code{language="php" filename="src/SharedKernel/Domain/Money.php + Ordering/Domain/ValueObject/ShippingAddress.php + Model/OrderItem.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain;

use Doctrine\ORM\Mapping as ORM;

// Money is embeddable, otherwise #[ORM\Embedded] in OrderItem fails.
// The domain definition from DDD Building Blocks stays; only the attributes are added.
#[ORM\Embeddable]
final readonly class Money
{
    public function __construct(
        #[ORM\Column]
        public int $amountInCents,
        #[ORM\Column(enumType: Currency::class)]
        public Currency $currency,
    ) {
        if ($amountInCents < 0) {
            throw new \InvalidArgumentException('Money cannot be negative');
        }
    }

    // add(), subtract(), multiply(), percentage(), equals() – see 06.04
}

// --- src/Ordering/Domain/ValueObject/ShippingAddress.php ---
namespace App\Ordering\Domain\ValueObject;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class ShippingAddress
{
    public function __construct(
        #[ORM\Column]
        public string $street,
        #[ORM\Column]
        public string $city,
        #[ORM\Column(length: 16)]
        public string $postalCode,
        #[ORM\Column(length: 2)]
        public string $countryCode,
    ) {
        if (strlen($countryCode) !== 2) {
            throw new \InvalidArgumentException('Country code must be ISO 3166-1 alpha-2');
        }
    }
}

// --- src/Ordering/Domain/Model/OrderItem.php ---
namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\ValueObject\ProductId;
use App\SharedKernel\Domain\Money;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'order_items')]
final class OrderItem
{
    // A surrogate identity. The item has no domain ID – nothing outside
    // refers to it, and it is accessed exclusively through the root.
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'items')]
        #[ORM\JoinColumn(nullable: false)]
        private Order $order,
        #[ORM\Column(type: 'product_id')]
        public readonly ProductId $productId,
        // private(set): readable from outside, only the item itself may change it.
        // readonly would not work – increaseQuantity() changes the value.
        #[ORM\Column]
        public private(set) int $quantity,
        #[ORM\Embedded(class: Money::class)]
        public readonly Money $unitPrice,
    ) {}

    public function increaseQuantity(int $by): void
    {
        if ($by < 1) {
            throw new \InvalidArgumentException('Quantity increment must be positive');
        }

        $this->quantity += $by;
    }

    public function subtotal(): Money
    {
        return $this->unitPrice->multiply($this->quantity);
    }
}
:::

**An embeddable must not be nullable.** `#[ORM\Embedded]` over `?ShippingAddress` looks
innocent, but Doctrine never returns `null` when loading. It returns a half-built instance
on which `$address->street` ends with `Error: Typed property must not be accessed before
initialization`. The check `if ($address !== null)` is always true, so it does not catch the error.
A value that may not exist therefore belongs either in a separate entity or in scalar
nullable columns, not in an embeddable. That is exactly why `Order` above does not hold the address: delivery
details come into being only at checkout and belong to it, not to the creation of the order.

The surrogate `int` identity is a deliberate decision, not negligence. `OrderItem` has no domain
identity, because nobody outside the aggregate refers to the item. A UUID would only take up
space here. If something did refer to it, that would be a signal that the item belongs in an aggregate of its own.

:::code{language="php" filename="src/Ordering/Infrastructure/Repository/DoctrineOrderRepository.php" highlights="33,34,35,36,37,40,41"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Repository;

use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\ValueObject\OrderId;
// Implementation in Symfony 8 (10.12) lists the exception's definition.
use App\Ordering\Domain\Exception\OrderNotFoundException;
use App\Ordering\Domain\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineOrderRepository implements OrderRepository
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {}

    public function get(OrderId $id): Order
    {
        $order = $this->em->find(Order::class, $id);

        if ($order === null) {
            throw OrderNotFoundException::withId($id);
        }

        return $order;
    }

    public function save(Order $order): void
    {
        $this->em->persist($order);
        // Flush and commit are handled by the command bus doctrine_transaction middleware.
        // On flush, the root + inner entities (OrderItem) are saved thanks to
        // cascade: ['persist']; Doctrine throws an OptimisticLockException
        // if #[ORM\Version] has changed in the meantime.
    }

    // NO findAll(), findBy(), no methods for reading inner entities.
    // Read models are separate (see the CQRS chapter).
}
:::

:::code{language="yaml" filename="config/packages/doctrine.yaml (target state after chapter 15)"}
# config/packages/doctrine.yaml
doctrine:
    dbal:
        url: '%env(resolve:DATABASE_URL)%'
        types:
            order_id:    App\Ordering\Infrastructure\Doctrine\Type\OrderIdType
            customer_id: App\Ordering\Infrastructure\Doctrine\Type\CustomerIdType
            product_id:  App\Ordering\Infrastructure\Doctrine\Type\ProductIdType
            # The types for User (UserId, Email) are added in the chapter Implementation
            # in Symfony 8; without them, its mapping fails.
            email_vo:    App\UserManagement\Infrastructure\Doctrine\Type\EmailType
            user_id:     App\UserManagement\Infrastructure\Doctrine\Type\UserIdType
            # Money is not added here – it is mapped through #[ORM\Embedded] according to
            # the rule above. A single-column custom type would rule out SUM() and ORDER BY.

    orm:
        # Without the underscore strategy, you get columns like occurredAt, createdAt…
        # and they diverge from the indexes and raw SQL the book writes in snake_case.
        naming_strategy: doctrine.orm.naming_strategy.underscore_number_aware
        identity_generation_preferences:
            Doctrine\DBAL\Platforms\PostgreSQLPlatform: identity
        mappings:
            Ordering:
                type: attribute
                dir: '%kernel.project_dir%/src/Ordering/Domain'
                prefix: 'App\Ordering\Domain'
                is_bundle: false
            # Embeddable value objects of the shared kernel (Money) must be
            # in the mapping chain too, otherwise Doctrine reports
            # “class … was not found in the chain configured namespaces”.
            SharedKernel:
                type: attribute
                dir: '%kernel.project_dir%/src/SharedKernel/Domain'
                prefix: 'App\SharedKernel\Domain'
                is_bundle: false
            # Entities outside the domain folders need a block of their own. Without it,
            # Doctrine stays silent on schema:update (“Nothing to update”) and the table
            # is never created – which is why we list them here instead of only mentioning them.
            #
            # NOTE: the following blocks map directories that come into being only
            # in later chapters (sagas 14, outbox and inbox 15, identity 11).
            # If you read in order, add them along with the corresponding chapter; otherwise
            # the container fails with “Specified non-existing directory … as
            # Doctrine mapping source”.
            OrderingSaga:
                type: attribute
                dir: '%kernel.project_dir%/src/Ordering/Application/Saga'
                prefix: 'App\Ordering\Application\Saga'
                is_bundle: false
            Outbox:
                type: attribute
                dir: '%kernel.project_dir%/src/Outbox/Domain'
                prefix: 'App\Outbox\Domain'
                is_bundle: false
            Inbox:
                type: attribute
                dir: '%kernel.project_dir%/src/Inbox/Domain'
                prefix: 'App\Inbox\Domain'
                is_bundle: false
            UserManagement:
                type: attribute
                dir: '%kernel.project_dir%/src/UserManagement/Domain'
                prefix: 'App\UserManagement\Domain'
                is_bundle: false
            # SecurityUser from the chapter on authorization sits in the infrastructure,
            # not in the domain – without its own block, the table would not be created
            # and the firewall would have nowhere to load users from.
            Identity:
                type: attribute
                dir: '%kernel.project_dir%/src/Identity/Infrastructure'
                prefix: 'App\Identity\Infrastructure'
                is_bundle: false
:::

### What Doctrine does not enforce {#doctrine-limits}

The six rules above look like configuration, but in reality they are conventions nobody
checks. Matthias Noback wrote up a detailed list of the friction points between Doctrine
and the aggregate [[12]](https://matthiasnoback.nl/2018/06/doctrine-orm-and-ddd-aggregates/).
Two of the rules break silently in production.

The first is versioning. `#[ORM\Version]` increments the version only when a field on the root has changed.
A change to an inner entity, typically an `OrderItem`, is not reflected in the version of the `Order`. Evans's example
from *DDD* (2003), which Vernon quotes in the first part of the essay, shows this: an order has an
approved limit, and the sum of its items must not exceed it. Two requests each increase the quantity
of a different item in the same order. Each checks the limit only against its own snapshot, and both succeed.
The sum then exceeds the cap without anyone getting an `OptimisticLockException`.
Doctrine has no equivalent of the JPA constant `OPTIMISTIC_FORCE_INCREMENT`; the request for it
has been open since 2013 [[10]](https://github.com/doctrine/orm/issues/3620). There are two
ways around it. The root's domain method touches one of its own fields with every change to a child
(a stored recalculated total price or `updatedAt`); such a change often has domain meaning too, and it bumps
the version. The second way is a pessimistic lock, `LockMode::PESSIMISTIC_WRITE`, at the cost of
throughput. Calling `$em->lock($order, LockMode::OPTIMISTIC, $expectedVersion)` with the version
the client holds is not enough on its own: it detects a stale form, but it does not bump the version, so two
concurrent requests on the same version both go through.

The second gap is the transaction boundary. `EntityManager::flush()` writes **all** changed
entities in its Unit of Work, not only the aggregate the handler loaded. The repository from the example above
therefore does not enforce the rule “one aggregate per transaction.” If a handler touches another
aggregate along the way and merely changes one of its properties, Doctrine saves it at the same time – without warning. Only
discipline, code review, and an architecture test enforce it (see the chapter
[Testing DDD](/testovani-ddd#architektonicke-testy)). If you want to separate the domain model
from the persistence model completely, reach for the Persisted Object Pattern
([Implementation in Symfony 8](/implementace-v-symfony#persisted-object-pattern)). The domain
class stays free of ORM attributes, and a separate persistence class with a mapper handles the mapping.
The cost is an extra layer; the benefit is that Doctrine stops shaping the aggregate.

## 07.09 Advanced topics: large collections, hot aggregates, and snapshots {#advanced}

### The large-collection problem {#large-collection}

A typical anti-pattern: a `Project` aggregate holds a `OneToMany` collection of tasks.
With dozens of tasks it works; with thousands it does not. Every load of the aggregate hydrates
the whole collection, and every flush then goes through the changes of all loaded tasks. Three
ways out are available, ordered from the cleanest to the one with the most compromises:

- **Split the aggregate.** `Project` and `Task` become separate aggregates,
  and `Task` carries only a `ProjectId` as a reference. The invariant “a task belongs
  to an existing project” is then enforced not by a Doctrine association but by the command handler through
  a `ProjectExistsSpecification`, which verifies that the project exists before the task is created.
- **Doctrine extra-lazy collection.** `fetch: 'EXTRA_LAZY'` allows
  `$project->getTasks()->count()` without loading the collection, or
  `$project->getTasks()->matching($criteria)`. Usable when the aggregate
  really needs the collection for its invariants (e.g., a limit on the number of tasks per project).
  One trap: an uninitialized collection translates the criteria into SQL, while a loaded one
  evaluates them in memory over already hydrated objects. With a backed enum in the criteria,
  both paths give the same result; with a raw database value (`'open'` instead of
  `TaskStatus::Open`), they do not. Over a loaded collection, the comparison with the enum fails,
  and the result is empty. The criteria take the enum, not the string.
- **The aggregate as a service boundary.** A service working with the aggregate replaces the collection
  and verifies the invariant with a repository query. It works, but it signals a wrong boundary.

### Hot aggregate {#hot-aggregate}

A hot aggregate is an aggregate that many users touch concurrently (a shopping cart during
Black Friday, a sports score, a real-time game). Optimistic locking fails here:
most transactions end with an `OptimisticLockException`, retries take time, and users wait.

There is no absolute threshold in transactions per second. The probability of a conflict is determined by
the product of the write frequency per instance and the time a transaction holds the state. An aggregate
with ten writes per second and a one-millisecond transaction is calm; the same aggregate
with a transaction lasting two hundred milliseconds produces conflicts. So you measure both,
and only then make the decision. Approaches:

- **Split the aggregate into smaller ones.** Instead of a `Stadium` with a thousand seats,
  there is a `Section` with dozens. Concurrent transactions spread out.
- **Switch to Event Sourcing.** Writes are append-only, and concurrency is guarded by the expected version
  of the stream (see the chapter [Event Sourcing](/event-sourcing)). A conflict can then be judged by
  which events were added in the meantime, instead of discarding the whole transaction.
- **Single-writer pattern.** The aggregate lives in the memory of a single process (actor
  model, Akka, Orleans). Symfony does not support this natively; the alternative is Messenger with routing
  by consistent hash and a single consumer per aggregate ID.
- **Accept eventual consistency inside.** For counters, for example
  (*like count*), the exact state does not matter; delayed replication with an inaccuracy
  on the order of seconds is enough.

### Snapshots in Event Sourcing {#es-snapshots}

For event-sourced aggregates, rebuilding the state from events has O(N) complexity. A snapshot stores
the serialized state of the aggregate after N events; on load, the state is reconstructed from the latest
snapshot, and the remaining tail of the stream is applied on top. The threshold N is measured, not guessed: it depends
on the size of the events and on what a replay really costs. A long stream is also more often
a symptom of a badly drawn boundary than a real need for a snapshot.

Three things matter for aggregate design. A snapshot is not the authoritative state, only an
optimization. When a snapshot cannot be loaded, the state is rebuilt from the beginning of the stream.
Its versioning must be compatible with event versioning, so a change to the state schema
means invalidating old snapshots. And the snapshot store stays separate from the event store,
filled by a background process. A snapshot written directly into the event log always has to be at
the latest version, which, for busy aggregates, creates its own loop of conflicts.
The chapter [Event Sourcing](/event-sourcing) covers the implementation.

### Partitioning and multi-tenancy {#partitioning}

For aggregate design, multi-tenancy has a single but hard consequence: `tenantId` is part of the
aggregate's identity, not a filter tacked onto a query. The repository takes the pair
`(tenantId, aggregateId)`, and an operation of one tenant never touches an instance of another.

The choice of database topology does not change this conclusion. A Doctrine `SQLFilter`
with `tenant_id = :current_tenant` is the cheapest and can be bypassed with native SQL; a schema per
tenant isolates more at the cost of cross-schema reports; a database per tenant isolates the most
and costs the most to operate. The decision belongs to the infrastructure; the aggregate boundary stays
the same in all three cases.

## 07.10 Strategies for referencing across aggregates {#reference-strategies}

Reference by ID is a clear rule, but there are several kinds of IDs, and each affects the schema and performance.

- **UUID v4 (random).** Random, generatable in a distributed way, unguessable.
  Drawback: the insertion order is not sorted, and with clustered indexes (MySQL/InnoDB)
  this worsens the I/O pattern.
- **UUID v7.** Sorted by creation time and generated in a distributed way
  without coordination. **The recommended choice** for most new projects.
  ULID has similar properties and remains an alternative; the `symfony/uid` package provides
  both `Uuid::v7()` and ULID (`Symfony\Component\Uid\Ulid`).
- **Sequential integer.** Short, human-readable, fast. Drawbacks: it requires
  a central generator (a DB sequence), reveals the order and count of entities, and is hard to merge
  from multiple DBs (microservices).
- **Composite ID.** `(tenantId, naturalId)`. Suitable for multi-tenancy.
  Drawback: every table has a two-column PK, and JOIN conditions get more complex.
- **Natural key.** A value from the domain (ISBN, company registration number, email). It works until the domain
  changes the value – and domains change their “natural keys” more often than it seems.
  **The book does not recommend it.**

:::callout{type="pattern"}
**Recommendation**

For new Symfony projects, the default choice is UUID v7. It is time-ordered, standardized
(RFC 9562), compatible with MySQL and PostgreSQL primary keys, and Symfony
supports it out of the box in the `symfony/uid` package (`Uuid::v7()`). ULID remains an alternative
when a shorter Crockford base32 notation is desirable (26 characters vs. 36); measurements of how both
formats affect the index are covered in the chapter
[Read Models, Projections, and Performance](/vykonnostni-aspekty#uuid-vs-integer).
Introduce a complicated reference scheme such as “tenantId + naturalId” only
when you have a concrete multi-tenancy requirement.
:::

## 07.11 Step-by-step design workflow {#workflow}

Aggregate design is a disciplined process, not drawing classes in an IDE. The book put together
the seven-step workflow below; steps 4 and 5 adopt Vernon's estimation method, and the rest comes
from practice on Symfony projects:

1. **Write down the invariants.** Pull all the rules out of Event Storming, domain workshops, or
   conversations with experts. Phrase each one as the sentence “at every
   moment, it must hold that …”. Set aside the rules that do not pass (“eventually it must hold”).
   They will be sagas.
2. **Group the invariants.** Rules that share the same entities are
   candidates for a common aggregate. Whatever is unrelated belongs elsewhere.
3. **Identify the root.** For each group of invariants, choose one entity
   that serves as the “entry point.” Typically, it is the one with the highest domain authority (“Order” vs. “OrderItem”).
4. **Estimate the size with pencil and paper.** Vernon demonstrates this on a backlog item:
   a twelve-day sprint, twelve tasks per backlog item, and for each task twelve
   re-estimation entries, which makes 144 nested objects. With lazy loading, one
   request holds at most twenty-five objects in memory: the backlog item, twelve tasks, and the entries
   of only one of them. Vernon considers such an aggregate small. The same calculation
   for your own domain takes half an hour, an hour at worst, and replaces an impression
   with an upper estimate of growth.
5. **Estimate the concurrency.** How many writes per second hit *one* instance of the aggregate
   at peak, and how long does a transaction hold the state? The product of the two numbers decides whether you have
   a hot aggregate and whether you reach for one of the techniques from 07.09.
6. **Define commands and events.** For each use case, write a command (input),
   a domain method on the aggregate (behavior), and an event (output). Record events explicitly
   with the `record()` method; the whole record/release cycle is described in the
   [lifecycle section in DDD Building Blocks](/zakladni-koncepty#aggregate-root-lifecycle).
7. **Code review against the checklist.** [Section 07.13](#checklist) has a 12-point checklist.
   As long as the answer to any point is “no,” the design is not finished.

The [Case Study](/pripadova-studie) shows the same workflow on the `Project` and `Task` aggregates
from a nontrivial project management domain.

### Aggregate Design Canvas {#design-canvas}

There is a ready-made template for workshops. The **Aggregate Design Canvas** from the
ddd-crew group [[11]](https://github.com/ddd-crew/aggregate-design-canvas) has nine fields: name,
description, state transitions, enforced invariants, corrective policies, handled commands,
created events, throughput, and size. It is distributed under the CC BY 4.0 license, so it can be
adapted for your own team.

Two parts of the template have no field of their own in the classic books. **Corrective Policies**
describe what happens when the boundary is *deliberately* relaxed; compensation thus stops being
a consequence of failure and becomes part of the design. **Throughput** and **Size** force you to estimate
the frequency of commands, the number of concurrent clients, the growth rate, and the lifetime of an instance. This is
Vernon's method from steps 4 and 5, promoted to a standard field.

The canvas is filled in directly over the output of [Event Storming](/event-storming): commands, events,
and policy stickies carry over from it, and hot spots become candidates for invariants.

## 07.12 Common mistakes {#anti-patterns}

- A large aggregate for ORM convenience: “Since we already have a `OneToMany`,
  let's put the order in there too.” Associations are a mapping tool, not a guide to the boundary.
- A saga where an aggregate should be. A saga cannot maintain an invariant that must hold
  immediately. The rule “an insurance policy must never be paid without a signed contract”
  cannot tolerate a few seconds of waiting, and that is why it belongs in an aggregate.
- Domain logic in the read model. Invariants belong in the write model; the projection only reacts.
- A Domain Event as a notification between layers, that is, a mechanism for “when the aggregate
  changes, clear the cache.” Events are domain facts, not infrastructure signals.
  Cache invalidation belongs in a projection that consumes the event.

Several other mistakes share a common denominator: bypassing the root.
`$order->getItems()->add(...)` changes the collection outside the aggregate. From the outside, the collection should remain
immutable, and an item is added exclusively through a method on the root. `OrderItemRepository::get(itemId)`
demonstrates the same boundary violation: an inner entity is not handed out to be kept
or modified (the exception for a single operation is described in [07.07](#references-by-id)),
and its “independent” identity belongs in the read model, not in the write model. A related
pattern is the anemic aggregate with public setters. An aggregate with `get/set` for every property
is a data structure. State transitions should be methods that express domain intent
(`confirm()`, `ship()`, `cancel()`).

A variant of the same thing at a higher level is state shared through a service. A helper “`OrderService`”
that reaches into two aggregates is a hidden transaction. As soon as the service itself calls
`$em->flush()`, it is an anti-pattern.

## 07.13 Aggregate design checklist {#checklist}

1. I have written down the invariants in the Ubiquitous Language (words from the domain, not from the code).
2. For each invariant, I know whether it must hold immediately or eventually.
3. The aggregate boundary encloses the invariants in the “immediately” category.
4. The root has an optimistic lock (`#[ORM\Version]` or an equivalent), and every
   domain method that changes an inner entity also touches a field on the root.
5. References to other aggregates are by identifier (value object), not by object.
6. No Doctrine association crosses the aggregate boundary.
7. The repository returns only the root; an inner entity is not handed out to be kept or
   modified.
8. Changes across aggregates are handled by a saga or a Process Manager, not by a shared transaction –
   and if a shared transaction remains anyway, there is a named reason why.
9. The UI accounts for eventual consistency wherever the domain uses it.
10. Cascading operations exist only inside the aggregate.
11. State transitions are methods that express domain intent, not setters.
12. The root identifier is a value object with validation (not a bare `string`/`int`).

## 07.14 Further reading {#further-reading}

- Eric Evans, *Domain-Driven Design: Tackling Complexity in the Heart of Software*, ch. 6, “The Life Cycle of a Domain Object” (Aggregates section) (Addison-Wesley, 2003) [[1]](https://www.dddcommunity.org/book/evans_2003/).
- Vaughn Vernon, *Effective Aggregate Design*, Parts I–III (2011) [[2]](https://www.dddcommunity.org/library/vernon_2011/) – the canonical text on the rules of aggregate design, cited by nearly every later DDD book.
- Vaughn Vernon, *Implementing Domain-Driven Design*, ch. 10, “Aggregates,” and ch. 12, “Repositories” (Addison-Wesley, 2013) [[3]](https://www.informit.com/store/implementing-domain-driven-design-9780321834577).
- Vlad Khononov, *Learning Domain-Driven Design*, ch. 6, “Tackling Complex Business Logic,” and ch. 7, “Modeling the Dimension of Time” (O'Reilly, 2021) [[4]](https://www.oreilly.com/library/view/learning-domain-driven-design/9781098100124/).
- Pat Helland, *Life Beyond Distributed Transactions: an Apostate's Opinion*, ACM Queue (2007, reprinted 2016) [[5]](https://queue.acm.org/detail.cfm?id=3025012).
- Martin Fowler, *DDD_Aggregate* (bliki) [[6]](https://martinfowler.com/bliki/DDD_Aggregate.html).
- Greg Young, *CQRS Documents* (2010) [[7]](https://cqrs.files.wordpress.com/2010/11/cqrs_documents.pdf) – relevant mainly for the chapters on Event Sourcing and snapshots.
- Eric Evans, *Domain-Driven Design Reference: Definitions and Pattern Summaries* (2015) [[8]](https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf) – a freely available PDF with a condensed definition of the aggregate, including the link between the boundary and distribution.
- Bertrand Meyer, *Object-Oriented Software Construction*, 2nd edition (Prentice Hall, 1997) [[9]](https://www.informit.com/store/object-oriented-software-construction-9780136291558) – the original formulation of the invariant in Design by Contract.
- doctrine/orm, issue #3620, “OPTIMISTIC_FORCE_INCREMENT” (opened 2013) [[10]](https://github.com/doctrine/orm/issues/3620) – evidence that Doctrine does not increment the root version when a child changes.
- ddd-crew, *Aggregate Design Canvas* (CC BY 4.0) [[11]](https://github.com/ddd-crew/aggregate-design-canvas) – a nine-field template for modeling workshops.
- Matthias Noback, *Doctrine ORM and DDD aggregates* (2018) [[12]](https://matthiasnoback.nl/2018/06/doctrine-orm-and-ddd-aggregates/) – the most detailed list of friction points between Doctrine and the aggregate boundary in PHP.
- The book continues with [CQRS](/cqrs), [Event Sourcing](/event-sourcing), [Sagas and Process Managers](/sagy-a-process-managery), [Outbox Pattern](/outbox-pattern), and [Case Study](/pripadova-studie), where you will see the workflow applied to a concrete domain.

:::faq{}
- question: How large should an aggregate be?
  answer: 'Large enough to contain all the invariants that must hold immediately, and no larger. The default choice is an aggregate with one root object and a few value objects, plus optionally a few inner entities. A larger aggregate needs a concrete justification by an invariant, not ORM convenience. Vernon cites a project by Niclas Hedhman where roughly 70% of the aggregates were only a root with value objects and 30% had two to three entities. Size is estimated with pencil and paper: how many children an instance accumulates over its lifetime. A collection whose growth nothing limits belongs outside the aggregate, or at least on <code>EXTRA_LAZY</code> with filtering in the repository. Details in the <a href="#aggregate-size">Aggregate size and its consequences section</a>.'
- question: Why can''t two aggregates be changed in one transaction?
  answer: 'Technically they can, and the default answer is “don''t.” The aggregate boundary is both the consistency boundary and the scaling boundary: a lock across aggregates lowers throughput, concurrent transactions breed deadlocks, and the code cannot be split later. The need to commit two aggregates at once is above all a diagnosis. Most likely the boundary is drawn wrong. Vernon does, however, name three situations in which such a violation is defensible (batch creation from the UI, missing messaging, and mandated global transactions), plus a fourth, query performance, for references by identity; the <a href="#breaking-the-rule">When to break the rule section</a> covers them. Details in the <a href="#transactional-consistency">Transactional consistency: one aggregate per transaction section</a>, alternative solutions in the <a href="#eventual-consistency">Eventual consistency between aggregates section</a>.'
- question: What is eventual consistency and when should it be used?
  answer: 'Eventual consistency means that the state of two aggregates becomes consistent with a delay, not immediately. The domain expert decides how long a delay is acceptable. Vernon points out that experts routinely accept seconds, minutes, hours, and even days. It fits wherever an invariant does not have to hold at every moment, for example “after an order is placed, the customer receives an email” or “when the address changes in the Customer aggregate, the delivery address in orders in progress is updated.” Implementation: aggregate A publishes a domain event, and a saga receives it and changes aggregate B in a separate transaction. Rules that must hold immediately (for example, “the balance of debits and credits is zero”) belong in one aggregate. Details in the <a href="#eventual-consistency">Eventual consistency between aggregates section</a>.'
- question: How do I map a reference to another aggregate in Doctrine ORM 3?
  answer: 'As a simple column with a custom Doctrine type (<code>order_id</code>, <code>customer_id</code>) that converts between the database value and a value object (<code>OrderId</code>, <code>CustomerId</code>). No <code>ManyToOne</code> association between aggregates. Doctrine associations belong only between entities inside the same aggregate (typically <code>OneToMany</code> from the root to inner entities with <code>cascade: ["persist", "remove"]</code> and <code>orphanRemoval: true</code>). Value objects with several fields (Money, Address) are mapped through <code>#[ORM\\Embedded]</code>. Details in the <a href="#symfony-doctrine">Mapping in Symfony 8 and Doctrine ORM 3 section</a>.'
- question: What is a hot aggregate and how do I tell that I have one?
  answer: 'A hot aggregate is an aggregate that many transactions touch concurrently (a shopping cart during Black Friday, a sports score, a real-time game, a like counter on a viral post). The symptom in production: most commands fail with <code>OptimisticLockException</code>, retries take seconds, and latency rises. There is no absolute threshold in transactions per second: the risk of conflict is determined by the product of the write frequency per instance and the time a transaction holds the state. That is why both are measured. Details on the symptoms and the decision logic in the <a href="#hot-aggregate">Hot aggregate section</a>.'
- question: How do I fix a hot aggregate?
  answer: 'Four strategies, depending on the nature of the domain. <strong>Splitting into smaller ones</strong> – instead of a <code>Stadium</code> with a thousand seats, there is a <code>Section</code> with dozens; concurrent transactions spread out. <strong>Event Sourcing</strong> – writes are append-only, and concurrency is guarded by the stream version (see the chapter <a href="/event-sourcing">Event Sourcing</a>). <strong>Single-writer pattern</strong> – the aggregate lives in the memory of a single process; in Symfony, through Messenger with consistent-hash routing. <strong>Eventual consistency inside</strong> – for non-critical values (<em>like count</em>), periodic replication is enough. The choice depends on the nature of the invariant; guidance in the <a href="#hot-aggregate">Hot aggregate section</a>.'
- question: Which identifier should I choose for a new aggregate?
  answer: 'For new Symfony projects, the book recommends UUID v7 (<code>Uuid::v7()</code>, the <code>symfony/uid</code> package). Time-ordered generation improves the I/O pattern in MySQL/InnoDB compared with UUID v4, distributed creation removes the need for a central generator, and the format is standardized in RFC 9562. ULID (<code>Symfony\\Component\\Uid\\Ulid</code>) is an alternative with comparable properties and a shorter notation (26 characters vs. 36). A sequential integer makes sense only with a specific reason (a human-readable order number). The book <strong>does not recommend</strong> natural keys (email, company registration number). Domains change their “natural keys” more often than it seems. A comparison of all five strategies is in the <a href="#reference-strategies">Strategies for referencing across aggregates section</a>.'
- question: How do I quickly check that the aggregate boundary is right?
  answer: 'Three quick checks. (1) <strong>Invariant test</strong>: is there a rule that would be violated if you split the aggregate in two? (2) <strong>Size test</strong>: can you calculate an upper bound on the number of children an instance accumulates over its lifetime? (3) <strong>Reference test</strong>: do you refer outside the aggregate only by ID, not by object reference? If you answer “yes” to all three, the boundary is most likely right. The full 12-point checklist is in the <a href="#checklist">Aggregate design checklist section</a>, and the seven-step design workflow in the <a href="#workflow">Step-by-step design workflow section</a>.'
:::
