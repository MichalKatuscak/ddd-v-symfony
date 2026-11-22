---
route: sagas
path: /en/sagas
title: Sagas and Process Managers
page_title: "Sagas and Process Managers | DDD Symfony"
meta_description: "Sagas and Process Managers in DDD and Symfony Messenger: compensation, choreography vs. orchestration, timeouts, parallel steps, and idempotence of long-running processes."
meta_keywords: "saga, process manager, compensating transaction, choreography, orchestration, CQRS, DDD, Symfony 8, Messenger, distributed transactions"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-09-29
breadcrumb_name: Sagas and Process Managers
schema_type: TechArticle
schema_headline: "Sagas and Process Managers"
chapter_number: "14"
category: Patterns
deck: "Sagas and Process Managers in Symfony 8: compensating transactions, choreography, and orchestration of long-running processes through Messenger. Including timeouts, parallel steps, and monitoring."
reading_time: 48
difficulty: 4
github_examples: Chapter07_Sagas
---

[Event Sourcing](/event-sourcing) from the previous chapter handles persistence inside
a single aggregate. Sagas coordinate processes across **several aggregates and Bounded Contexts**
that communicate through domain events.

## 14.01 Why do we need sagas? {#proc-sagy}

The illustrative example is a typical online store: a customer submits an order, and the system has to carry out
four steps in four different [Bounded Contexts](/zakladni-koncepty#bounded-contexts):

1. **Ordering** – creating the order (the `Order` aggregate),
2. **Payment** – charging the customer (the `Payment` aggregate),
3. **Warehouse** – reserving the goods in stock (the `StockReservation` aggregate),
4. **Shipping** – creating the shipment (the `Shipment` aggregate).

Each of these contexts has its own aggregate, its own database (or at least its own tables
with strictly separated responsibility), and its own invariants to protect. Aggregates
from different Bounded Contexts are not changed in one database transaction, because that would violate
the autonomy of the contexts. One context does not reach into another's database; it communicates only
through messages (events and commands).

On top of that, the contexts may run on different servers and use different database systems
(PostgreSQL for orders, Redis for stock reservations, an external payment gateway for payments).
They communicate asynchronously through a message queue. No atomic transaction spans them.

:::callout{type="note"}
### Why not Two-Phase Commit (2PC)? {#2pc-heading}

The **Two-Phase Commit** (2PC) protocol coordinates a commit across several databases,
but at the cost of locks held through both phases and a coordinator that is a single point of failure.
It does not suit autonomous Bounded Contexts: all participants must be available
at the same time and share a transactional protocol. A detailed analysis is in the
[Outbox Pattern](/outbox-pattern#2pc-heading) chapter.
:::

An example of failure: the system successfully charges the customer
(step 2), but when reserving stock it finds that the goods are not available (step 3 fails).
The customer has lost money, has no goods, and the system is in an **inconsistent state**.
Without a mechanism that detects and repairs the state, the situation will not resolve itself.

The basic shape of the solution was described back in 1987 by Hector Garcia-Molina and Kenneth Salem
in the paper *Sagas*. They call a saga a long-running transaction broken down into a series of
sub-transactions, each with a defined **compensating action**. If one of the steps fails,
the system runs the compensations of all previous successful steps – in reverse order.

### What a saga meant in 1987 {#saga-1987}

The original motivation differed from today's. The authors were not dealing with distribution but with locks:
a long transaction holds resources, and short transactions queue up behind it. The environment is
a single centralized database, and the sub-transactions are ordinary ACID transactions on
the same system. Coordination is handled by a component called the Saga Execution Component, which reads
the transaction log and, after a crash, finds the last uncompensated transaction. It is, in other words,
an orchestrator. Choreography, where the flow emerges from the reactions of the participants, does not appear in the paper
at all.

One observation from the paper has survived unchanged: other transactions can see the effects
of a partially executed saga. While compensation runs, nobody notifies or aborts the transactions
that have meanwhile read the result of the compensated step. This is the origin of today's
claim that a saga lacks isolation (see [Saga isolation](#izolace-sag)).

Today's distributed saga thus carries the name of an older pattern but solves a different problem:
the autonomy of services with separate databases. The second root lies in Enterprise Integration
Patterns, where a *Process Manager* holds the state of a sequence and decides the next step
based on intermediate results. The third was added by Udi Dahan, who in 2007 dropped
the term *workflow* in NServiceBus in favor of the saga as a stateful message handler with correlation
and timeouts. Compensations barely figure in his version; they belong to Richardson's line.

### Which convention the book uses {#terminologicka-konvence}

The result is three incompatible definitions that live side by side today. The Microsoft
patterns & practices team deliberately abandoned the term “saga” in its *CQRS Journey* guide and speaks
only of a Process Manager, pointing to the older and different meaning of the word. It also proposes
a dividing line that practice did not adopt: a Process Manager routes messages inside a single Bounded
Context, while a saga drives a process across context boundaries. Richardson, by contrast, calls
both a saga and treats orchestration as an implementation detail. The third line follows the style of
coordination: a saga runs on events and compensations, while a Process Manager translates events
into commands.

The book follows Richardson's view with one refinement. “Saga” is the umbrella term
for a long-running process broken down into local transactions with compensations, whether it is driven by
choreography or orchestration. “Process Manager” is the orchestrating component
with persistent state that drives such a saga; [section 14.05](#orchestrace) shows it.
With an outside source, it pays to check which of the conventions it uses.

*Citations: Garcia-Molina, H. & Salem, K., **Sagas**, ACM SIGMOD (1987);
Hohpe, G. & Woolf, B., **Enterprise Integration Patterns** (2003);
Dahan, U., **No more workflow for nServiceBus – please welcome the Saga** (2007);
Microsoft patterns & practices, **CQRS Journey** (2012), Reference 6: A Saga on Sagas;
Vernon, V., **Implementing Domain-Driven Design** (2013), ch. 4 and 13;
Richardson, C., **Microservices Patterns** (2018), ch. 4.*

A saga can be coordinated in two ways: through [choreography](#choreografie) and
through [orchestration](#orchestrace). The implementation in Symfony 8 builds on
[Symfony Messenger](/cqrs).

## 14.02 Compensating transactions {#kompenzacni-transakce}

A compensating transaction is a **semantic reversal of the effect of a previous step**.
Unlike a technical rollback of a database transaction (which “erases” the changes as if
they had never happened), a compensation is a full-fledged domain operation. It has its own side
effects: notifications, audit records, status updates. The system does not return to
its original state bit by bit, but to a state that, from the domain's point of view,
corresponds to the state before the compensated step.

Online store actions and their compensations:

| Action | Compensation | Note |
|---|---|---|
| `ChargeCustomer` | `RefundCustomer` | Includes notifying the customer |
| `ReserveStock` | `ReleaseStock` | Releases the reservation, does not delete it |
| `CreateShipment` | `CancelShipment` | Only until the moment of dispatch |

A compensation **is not an exact inverse command**. While
`ChargeCustomer` takes the money, the compensating `RefundCustomer` returns
it and, on top of that, sends the customer a notification, writes a record
to the audit log, and may update internal metrics. Every compensation is a separate
command with its own logic, validation, and side effects.

:::callout{type="pattern"}
### PHP: the CompensatableCommand interface {#compensatable-command-heading}

:::code{language="php" filename="src/SharedKernel/Application/Command/CompensatableCommand.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Application\Command;

/**
 * A command that can be compensated – it defines its own “undo” command.
 */
interface CompensatableCommand
{
    /**
     * Returns a command that semantically reverses the effect of this command.
     */
    public function compensation(): object;
}
:::
:::

:::callout{type="pattern"}
### PHP: ChargeCustomer with compensation {#charge-customer-heading}

:::code{language="php" filename="src/Payment/Application/Command/ChargeCustomer.php"}
<?php

declare(strict_types=1);

namespace App\Payment\Application\Command;

use App\SharedKernel\Application\Command\CompensatableCommand;

final readonly class ChargeCustomer implements CompensatableCommand
{
    public function __construct(
        public string $orderId,
        public string $customerId,
        public int $amountCents,
    ) {}

    public function compensation(): RefundCustomer
    {
        // This is where the limit of the pattern shows: the command does not know
        // the transaction identifier, because it only creates it. A self-compensating
        // command is therefore enough only where the compensation does not need the
        // result of the original step. For this reason, the order process in this book
        // drives it from the Process Manager, which stores transactionId in its context.
        return new RefundCustomer(
            orderId: $this->orderId,
            customerId: $this->customerId,
            transactionId: '',
            amountCents: $this->amountCents,
            reason: 'Saga compensation',
        );
    }
}
:::

The compensating command is a plain DTO. Without it, `ChargeCustomer` will not even load. The return
type of `compensation()` is a covariant narrowing of `object` from the interface, so PHP needs to know the class:

:::code{language="php" filename="src/Payment/Application/Command/RefundCustomer.php"}
<?php

declare(strict_types=1);

namespace App\Payment\Application\Command;

final readonly class RefundCustomer
{
    public function __construct(
        public string $orderId,
        public string $customerId,
        // Without the transaction identifier, the gateway has nothing to refund.
        // That is why the saga stores it from PaymentSucceeded in its context – it is
        // the only place that can know it at that moment.
        public string $transactionId,
        public int $amountCents,
        public string $reason,
    ) {}
}
:::
:::

:::callout{type="warn"}
### Compensations must be idempotent {#idempotence-warning-heading}

In a distributed system, a compensating command can arrive more than once, for example because of
the Symfony Messenger retry mechanism, a worker outage, or a duplicated message in the queue.
That is why every compensation must be **idempotent**:
executing the same compensating command again must have no further effect.
A compensation achieves this by checking the current state first
(e.g., `RefundCustomer` checks whether the payment has already been refunded).
:::

### When a process cannot be a saga {#kdy-saga-nestaci}

Not every multi-step process tolerates being split into compensatable steps. Garcia-Molina
and Salem give a counterexample that still works as a test today: a money transfer between
accounts. The first step debits the amount and holds it in a local variable; the last one credits it.
In between, the money is nowhere in the database. Such an intermediate state is not incomplete but
unreadable for the domain: an audit run between the steps will not find all the funds.

The difference between an “incomplete” and an “unreadable” intermediate state is a usable design criterion.
An order with a captured payment and unreserved goods is incomplete: the domain has a name for that
state, and an operator knows how to deal with it. Money that is in no account
and in no record has no name. If no understandable state in the
[Ubiquitous Language](/zakladni-koncepty#ubiquitous-language) can be written for the saga's intermediate state,
the pattern does not fit in this form.

The same paper also offers a way out. If the debited amount is stored in the database as
*funds in transit*, the intermediate state gets a name, and the transfer can be
a saga. Transactions that need to see all the money then have to account for this record,
which is why the authors recommend designing it from the start rather than bolting it on later.
That is how the [Aggregate Design](/navrh-agregatu#transactional-consistency) chapter handles the transfer.
When the domain does not want to name such a state, the steps belong in one transaction on
one aggregate.

:::callout{type="warn"}
### Actions that cannot be undone {#nevratne-akce-heading}

A sent email, data handed over to a third party, a printed and mailed document, a transfer to
someone else's account. Here, compensation does not cancel the original action; it only adds a second one: an apology
email, a corrective document, a cancellation request to the counterparty. The 1987 paper illustrates this
with a letter compensated by a second letter, and with a check compensated by
a stop-payment order. It treats compensating such actions as a last resort,
not as the default design style. You reach for it when the cost of one long transaction
is too high.

The practical consequence: irreversible steps belong as late as possible in the saga, ideally after the pivot
transaction (see [When compensation fails](#selhani-kompenzace)). A step that cannot be taken
back is then never compensated, because past the pivot the saga only runs forward.
:::

## 14.03 Choreography {#choreografie}

In choreography, **there is no central coordinator**. Each Bounded Context
reacts to events published by other contexts and performs
its step of the process based on them. No service knows about the whole flow: each knows only its own part
and the events it should react to.

:::diagram{fig="14.3-A" title="Choreography vs. orchestration – who coordinates the saga" src="images/diagrams/8_sagas/choreography_vs_orchestration.svg"}
:::

In the online store, a choreographed saga runs like this: the Ordering context
publishes the `OrderPlaced` event (across the boundary as `OrderPlacedIntegrationEvent`). The Payment context reacts to it, charges
the payment, and publishes `PaymentSucceeded`. The Warehouse context listens for
the `PaymentSucceeded` event, reserves the goods, and publishes
`StockReserved`. The Shipping context reacts to `StockReserved`
and creates a shipment, publishing `ShipmentCreated`. The whole flow emerges
from the reactions of the individual contexts to the events of the others – without central
control.

:::callout{type="pattern"}
### PHP: choreography – three independent handlers {#choreografie-handlers-heading}

**Handler 1 – InitiatePaymentOnOrderPlaced:**

:::code{language="php" filename="src/Payment/Application/Handler/InitiatePaymentOnOrderPlaced.php"}
<?php

declare(strict_types=1);

namespace App\Payment\Application\Handler;

use App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent;
use App\Payment\Application\Command\ChargeCustomer;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler(bus: 'event.bus')]
final readonly class InitiatePaymentOnOrderPlaced
{
    public function __construct(
        private MessageBusInterface $commandBus,
    ) {}

    public function __invoke(OrderPlacedIntegrationEvent $event): void
    {
        $this->commandBus->dispatch(new ChargeCustomer(
            orderId: $event->orderId,
            customerId: $event->customerId,
            amountCents: $event->totalAmountCents,
        ));
    }
}
:::

**Handler 2 – ReserveStockOnPaymentSucceeded:**

:::code{language="php" filename="src/Warehouse/Application/Handler/ReserveStockOnPaymentSucceeded.php"}
<?php

declare(strict_types=1);

namespace App\Warehouse\Application\Handler;

use App\Payment\Domain\Event\PaymentSucceeded;
use App\Warehouse\Application\Command\ReserveStock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler(bus: 'event.bus')]
final readonly class ReserveStockOnPaymentSucceeded
{
    public function __construct(
        private MessageBusInterface $commandBus,
    ) {}

    public function __invoke(PaymentSucceeded $event): void
    {
        $this->commandBus->dispatch(new ReserveStock(
            orderId: $event->orderId,
        ));
    }
}
:::

**Handler 3 – CreateShipmentOnStockReserved:**

:::code{language="php" filename="src/Shipping/Application/Handler/CreateShipmentOnStockReserved.php"}
<?php

declare(strict_types=1);

namespace App\Shipping\Application\Handler;

use App\Warehouse\Domain\Event\StockReserved;
use App\Shipping\Application\Command\CreateShipment;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler(bus: 'event.bus')]
final readonly class CreateShipmentOnStockReserved
{
    public function __construct(
        private MessageBusInterface $commandBus,
    ) {}

    public function __invoke(StockReserved $event): void
    {
        $this->commandBus->dispatch(new CreateShipment(
            orderId: $event->orderId,
        ));
    }
}
:::
:::

For brevity, handlers 2 and 3, as well as the Process Manager later in the chapter, consume the domain
events of other contexts directly (`PaymentSucceeded`, `StockReserved`). In production, Payment
and Warehouse would publish them as integration events through an outbox, just as Ordering
publishes `OrderPlacedIntegrationEvent` in the
[Outbox Pattern](/outbox-pattern#domain-event-heading) chapter.

:::callout{type="pattern"}
### YAML: Messenger configuration for choreography {#choreografie-messenger-heading}

:::code{language="yaml" filename="config/packages/messenger.yaml (excerpt – full configuration in the CQRS chapter)"}
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            async_events:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                # Without queue_name, it would share a queue with commands on doctrine://.
                options: { queue_name: events }

        routing:
            # The class is introduced only in the Outbox Pattern chapter. Until then,
            # keep this line commented out: Messenger checks while building the container
            # that the routed class exists.
            # 'App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent': async_events
            'App\Payment\Domain\Event\PaymentSucceeded': async_events
            'App\Warehouse\Domain\Event\StockReserved': async_events
:::
:::

The main advantage of choreography is **loose coupling** between
contexts. Each one reacts only to the events that reach it and knows nothing about
the others. Adding a new context (for example Loyalty, which awards points for an order)
requires no change to existing code: a new handler listening for
`OrderPlacedIntegrationEvent` is enough. As long as the sequence of steps is known in advance and runs linearly, choreography
is sufficient.

## 14.04 Limits of choreography {#limity-choreografie}

In processes with five or more contexts, or with conditional branching, choreography runs into
four problems that are invisible at a smaller scale.

### 1. Invisible process flow {#neviditelny-tok-heading}

With choreography, the whole domain process is not described in any single place.
The flow is scattered across dozens of handlers in different contexts. Nobody has an overview of
which steps follow one another, where the process branches, and what the alternative paths are on
failure. The result is called **distributed spaghetti**.

### 2. Violating the Open-Closed Principle {#ocp-heading}

A new process step often requires changing an existing context. Inserting a fraud check
(Fraud Detection) between payment and the warehouse means changing the handler in Warehouse:
instead of `PaymentSucceeded`, it has to listen for the `FraudCheckPassed` event. Existing code
changes because of a new step, and that violates the **Open-Closed Principle**. With orchestration,
adding the step to the central Process Manager would be enough, without touching the existing contexts.

### 3. Hard-to-diagnose failures {#diagnostika-heading}

When the process “gets stuck,” the cause is hard to find. Each context knows only its own step;
nobody knows the overall state of the process. An operator has to go through the logs of all
contexts by hand, correlate events by `orderId`, and reconstruct exactly where
the process failed. There is no central dashboard that would show:
“Order #42 – payment OK, warehouse FAILED, shipment NOT STARTED.”
With thousands of orders a day, that kind of investigation is unsustainable.

### 4. Missing timeout management {#timeout-heading}

The Payment context charges the payment, but Warehouse never reacts: the handler crashed, the message
got lost in the queue. Nobody finds out that the process is stuck. None of the contexts knows
the time limits of the whole process, and choreography has no natural place for a global timeout –
for example, for the rule that the process from `OrderPlaced` to `ShipmentCreated` may take
at most 30 minutes.

A complex process therefore needs a **central place** that knows the whole flow, drives the steps,
detects failures, and triggers compensations. This role is filled by the [orchestrator
– the Process Manager](#orchestrace).

:::callout{type="note"}
### Choreography has its place {#choreografie-stale-validni-heading}

What decides is not the number of steps but the shape of the process. Hohpe and Woolf reach for a Process
Manager when the sequence of steps is not known at design time or when the steps
do not run one after another. The process “create order → charge payment → confirm” meets
neither condition, so choreography saves code compared with a full-fledged
orchestrator. The “two to three steps” threshold that many articles use is
an author's heuristic – a usable shortcut, not a rule.
:::

## 14.05 Orchestration – the Process Manager {#orchestrace}

In orchestration, a single class drives the whole domain process: the **Process Manager**. It works
as a state machine with defined states and transitions. In the online store, this role is filled by
`OrderProcessManager`: it receives events from all contexts (Payment, Warehouse, Shipping)
and uses them to decide which command to issue as the next step. The complete flow from `OrderPlaced`
to `ShipOrder` is visible in one place.

The diagram shows the state machine of the order process. Green arrows mark successful
transitions, red ones mark failures, and the orange path leads through compensation:

:::diagram{fig="14.5-A" title="The OrderProcessManager state machine" src="images/diagrams/8_sagas/saga_state_machine.svg"}
:::

:::callout{type="pattern"}
### PHP: the OrderSagaStatus enum {#saga-status-heading}

:::code{language="php" filename="src/Ordering/Application/Saga/OrderSagaStatus.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Saga;

enum OrderSagaStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case AwaitingStockReservation = 'awaiting_stock_reservation';
    case AwaitingShipment = 'awaiting_shipment';
    case Completed = 'completed';
    case Compensating = 'compensating';
    case Failed = 'failed';

    /**
     * From a terminal state, the saga goes nowhere. A late event must not
     * revive it – that is why every handler asks this question
     * right at the start.
     */
    public function isTerminal(): bool
    {
        return $this === self::Completed || $this === self::Failed;
    }
}
:::
:::

:::callout{type="pattern"}
### PHP: OrderProcessManager – the core of orchestration {#process-manager-heading}

:::code{language="php" filename="src/Ordering/Application/Saga/OrderProcessManager.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Saga;

use App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent;
use App\Payment\Domain\Event\PaymentSucceeded;
use App\Payment\Domain\Event\PaymentFailed;
use App\Payment\Domain\Event\RefundFailed;
use App\Payment\Domain\Event\RefundSucceeded;
use App\Warehouse\Domain\Event\StockReserved;
use App\Warehouse\Domain\Event\StockReservationFailed;
use App\Shipping\Domain\Event\ShipmentCreated;
use App\Payment\Application\Command\ChargeCustomer;
use App\Payment\Application\Command\RefundCustomer;
use App\Warehouse\Application\Command\ReserveStock;
use App\Warehouse\Application\Command\ReleaseStock;
use App\Shipping\Application\Command\CreateShipment;
use App\Shipping\Application\Command\CancelShipment;
use App\Ordering\Application\Command\MarkOrderPaid;
use App\Ordering\Application\Command\ShipOrder;
use App\Ordering\Application\Command\CancelOrder;
use App\Ordering\Application\Command\ReleaseOrderLock;
use App\Ordering\Domain\Event\OrderCancelled;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\SharedKernel\Domain\SystemActor;
use App\Ordering\Domain\ValueObject\OrderId;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Process Manager coordinating the order process across contexts:
 * Ordering → Payment → Warehouse → Shipping → Ordering (confirmation)
 */
#[AsMessageHandler(bus: 'event.bus')]
final class OrderProcessManager
{

    public function __construct(
        private readonly MessageBusInterface $commandBus,
        private readonly OrderSagaRepository $sagaRepository,
        private readonly ManagerRegistry $managerRegistry,
    ) {}

    public function __invoke(
        OrderPlacedIntegrationEvent|PaymentSucceeded|PaymentFailed|StockReserved
        |StockReservationFailed|ShipmentCreated|RefundSucceeded|RefundFailed
        |OrderCancelled $event,
    ): void {
        match (true) {
            $event instanceof OrderPlacedIntegrationEvent => $this->onOrderPlaced($event),
            $event instanceof PaymentSucceeded => $this->onPaymentSucceeded($event),
            $event instanceof PaymentFailed => $this->onPaymentFailed($event),
            $event instanceof StockReserved => $this->onStockReserved($event),
            $event instanceof StockReservationFailed => $this->onStockReservationFailed($event),
            $event instanceof ShipmentCreated => $this->onShipmentCreated($event),
            // Without these two branches, the saga gets stuck in Compensating forever:
            // event.bus has allow_no_handlers, so the event is silently acked
            // and leaves not a single line in the log.
            $event instanceof RefundSucceeded => $this->onRefundSucceeded($event),
            $event instanceof RefundFailed => $this->onRefundFailed($event),
            // An order can also be cancelled by a person, not only by compensation. Without
            // this branch, the saga keeps running, charges the payment, and creates a shipment
            // for an order that no longer exists – and the commands then end up in the DLQ
            // one after another, without anyone noticing.
            $event instanceof OrderCancelled => $this->onOrderCancelled($event),
        };
    }

    private function onOrderPlaced(OrderPlacedIntegrationEvent $event): void
    {
        $state = OrderSaga::start(
            sagaType: 'order_process',
            correlationId: $event->orderId,
            status: OrderSagaStatus::AwaitingPayment,
            context: [
                'customerId' => $event->customerId,
                'amountCents' => $event->totalAmountCents,
                'completedSteps' => [],
            ],
        );

        try {
            $this->sagaRepository->save($state);
        } catch (UniqueConstraintViolationException) {
            // Concurrent delivery of the same event. The unique index
            // (saga_type, correlation_id) rejected the second write – the saga is
            // already running, and a second command would charge the money twice.
            //
            // After a failed flush, Doctrine closes the EntityManager, so
            // swallowing the exception is not enough: without a reset, the next
            // handler of the same message fails with “The EntityManager is closed.”
            // Details in the Outbox Pattern chapter.
            $this->managerRegistry->resetManager();

            return;
        }

        $this->commandBus->dispatch(new ChargeCustomer(
            orderId: $event->orderId,
            customerId: $event->customerId,
            amountCents: $event->totalAmountCents,
        ));
    }

    private function onPaymentSucceeded(PaymentSucceeded $event): void
    {
        $state = $this->sagaRepository->findByCorrelationId($event->orderId);

        // A late event must not revive a finished saga. Without this
        // condition, a PaymentSucceeded delivered after a timeout would send
        // MarkOrderPaid to an already cancelled order. A missing saga
        // means the event belongs to an order outside this process.
        if ($state === null || $state->status()->isTerminal()) {
            return;
        }

        $state->transitionTo(OrderSagaStatus::AwaitingStockReservation);
        $state->updateContext('transactionId', $event->transactionId);
        $state->updateContext('completedSteps', [
            ...$state->context()['completedSteps'],
            'payment_charged',
        ]);
        $this->sagaRepository->save($state);

        // The aggregate's state is changed by a command, not by the saga. Without MarkOrderPaid,
        // the order would stay in Confirmed, and Order::ship() could never be called.
        $this->commandBus->dispatch(new MarkOrderPaid(orderId: $event->orderId));
        $this->commandBus->dispatch(new ReserveStock(orderId: $event->orderId));
    }

    private function onPaymentFailed(PaymentFailed $event): void
    {
        $state = $this->sagaRepository->findByCorrelationId($event->orderId);

        // Without a saga, there is nothing to drive – the event belongs to an order
        // this process did not start.
        if ($state === null || $state->status()->isTerminal()) {
            return;
        }

        $this->finish($state, OrderSagaStatus::Failed);

        $this->commandBus->dispatch(new CancelOrder(
            orderId: OrderId::fromString($event->orderId),
            reason: 'Payment failed: ' . $event->failureReason,
            // A saga is not a person. Following the rule from the authorization chapter,
            // it gets an explicit system identity, not a missing actor.
            actorId: CustomerId::fromString(SystemActor::ID),
        ));
    }

    private function onStockReserved(StockReserved $event): void
    {
        $state = $this->sagaRepository->findByCorrelationId($event->orderId);

        // Without a saga, there is nothing to drive – the event belongs to an order
        // this process did not start.
        if ($state === null || $state->status()->isTerminal()) {
            return;
        }

        // Same as with the shipment: the reservation arrived only after compensation began,
        // so it is released right away instead of the saga moving on.
        if ($state->status() === OrderSagaStatus::Compensating) {
            $this->commandBus->dispatch(new ReleaseStock(orderId: $event->orderId));

            return;
        }

        $state->transitionTo(OrderSagaStatus::AwaitingShipment);
        $state->updateContext('completedSteps', [
            ...$state->context()['completedSteps'],
            'stock_reserved',
        ]);
        $this->sagaRepository->save($state);

        $this->commandBus->dispatch(new CreateShipment(orderId: $event->orderId));
    }

    private function onStockReservationFailed(StockReservationFailed $event): void
    {
        $state = $this->sagaRepository->findByCorrelationId($event->orderId);

        // Without a saga, there is nothing to drive – the event belongs to an order
        // this process did not start.
        if ($state === null || $state->status()->isTerminal()) {
            return;
        }

        $state->transitionTo(OrderSagaStatus::Compensating);
        $this->sagaRepository->save($state);

        // Compensation: refund the payment. RefundCustomer is an asynchronous command –
        // the saga stays in Compensating and moves to Failed only after
        // RefundSucceeded confirms it (see section 14.09, When compensation fails).
        $this->commandBus->dispatch(new RefundCustomer(
            orderId: $event->orderId,
            customerId: $state->context()['customerId'],
            transactionId: $state->context()['transactionId'],
            amountCents: $state->context()['amountCents'],
            reason: 'Goods out of stock',
        ));
    }

    private function onOrderCancelled(OrderCancelled $event): void
    {
        $state = $this->sagaRepository->findByCorrelationId($event->orderId->value);

        // The saga's own compensation does not revive it this way: the saga is already
        // in Compensating or in a terminal state.
        if ($state === null || $state->status()->isTerminal()
            || $state->status() === OrderSagaStatus::Compensating) {
            return;
        }

        $state->transitionTo(OrderSagaStatus::Compensating);
        $this->sagaRepository->save($state);

        // Only what has already happened is reversed. The list of completed steps is exactly
        // the reason the saga keeps state. The shipment_created step cannot be in it:
        // creating the shipment ends the saga in Completed. A shipment that
        // appears only during compensation is cancelled by onShipmentCreated().
        foreach (array_reverse($state->context()['completedSteps']) as $step) {
            match ($step) {
                'stock_reserved' => $this->commandBus->dispatch(
                    new ReleaseStock(orderId: $event->orderId->value),
                ),
                'payment_charged' => $this->commandBus->dispatch(new RefundCustomer(
                    orderId: $event->orderId->value,
                    customerId: $state->context()['customerId'],
                    transactionId: $state->context()['transactionId'],
                    amountCents: $state->context()['amountCents'],
                    reason: 'Order cancelled by the customer',
                )),
                default => null,
            };
        }
    }

    private function onRefundSucceeded(RefundSucceeded $event): void
    {
        $state = $this->sagaRepository->findByCorrelationId($event->orderId);

        if ($state === null || $state->status()->isTerminal()) {
            return;
        }

        $state->transitionTo(OrderSagaStatus::Failed); // only now is the saga closed
        $this->sagaRepository->save($state);

        // The lock is released by CancelOrderHandler: the command arrives under the system
        // identity. Order::cancel() is idempotent, so it does not matter if the customer
        // has already cancelled the order and the refund was only a compensation.
        $this->commandBus->dispatch(new CancelOrder(
            orderId: OrderId::fromString($event->orderId),
            reason: 'Order process failed, payment refunded',
            actorId: CustomerId::fromString(SystemActor::ID),
        ));
    }

    private function onRefundFailed(RefundFailed $event): void
    {
        // Control reaches this point only after Messenger has exhausted
        // the retry strategy with backoff (see section 14.07).
        $state = $this->sagaRepository->findByCorrelationId($event->orderId);

        if ($state === null || $state->status()->isTerminal()) {
            return;
        }

        $state->updateContext('manualInterventionReason', $event->failureReason);
        $this->sagaRepository->save($state);

        // Alert (PagerDuty, Slack) + adding it to the manual intervention queue.
        // The saga stays in Compensating until an operator closes it.
    }

    /** The saga releases the lock on the order, however it ends. */
    private function finish(OrderSaga $state, OrderSagaStatus $status): void
    {
        $state->transitionTo($status);
        $this->sagaRepository->save($state);

        // Without this step, the order stays locked forever, and the customer
        // cannot cancel it even after delivery. In branches that end with a cancellation,
        // CancelOrderHandler releases the lock directly – the command arrives under the system
        // identity, so the order of messages in the queue does not matter.
        $this->commandBus->dispatch(
            new ReleaseOrderLock(orderId: $state->correlationId()),
        );
    }

    private function onShipmentCreated(ShipmentCreated $event): void
    {
        $state = $this->sagaRepository->findByCorrelationId($event->orderId);

        // Without a saga, there is nothing to drive – the event belongs to an order
        // this process did not start.
        if ($state === null || $state->status()->isTerminal()) {
            return;
        }

        // The shipment may have been created before the cancellation arrived. The guard on
        // a terminal state does not catch this case – Compensating is not
        // terminal – and without this branch the saga would skip compensation and move
        // to Completed with an order someone has already cancelled.
        if ($state->status() === OrderSagaStatus::Compensating) {
            $this->commandBus->dispatch(new CancelShipment(
                orderId: $event->orderId,
                shipmentId: $event->shipmentId,
            ));

            return;
        }

        $state->updateContext('shipmentId', $event->shipmentId);
        $state->updateContext('completedSteps', [
            ...$state->context()['completedSteps'],
            'shipment_created',
        ]);
        $this->finish($state, OrderSagaStatus::Completed);

        // The shipment exists, so the order moves to Shipped.
        // Confirmation already happened in the factory when the order was created.
        $this->commandBus->dispatch(new ShipOrder(
            orderId: $event->orderId,
            shipmentId: $event->shipmentId,
        ));
    }
}
:::
:::

The order passes through three states: the factory already puts it into `Confirmed`
(`placeWithItems()` from the [Outbox Pattern](/outbox-pattern#order-aggregate-heading) chapter
receives a complete order, so it leaves `Draft` immediately);
from there, `MarkOrderPaid` moves it to `Paid` and `ShipOrder` to `Shipped`. The saga itself does not change
the aggregate's state; it only sends commands and waits for events.

This is where you find out whether the process has been thought through: if a single command is missing, the saga runs
to `Completed` and the order stays half-finished. Nothing crashes anywhere; the states quietly drift apart.
That is why a process test checks the aggregate's state as well, not only the saga's state.

Unlike choreography, the whole domain process is described in **a single place**, so a developer
can see the complete flow from order to dispatch. When debugging, checking the saga's state
in the database is enough to see which step the process is stuck at. Extending it with a new
step (for example Fraud Detection between payment and the warehouse) means a new state in the enum,
a new method for `FraudCheckPassed`, and a change to `onPaymentSucceeded`, which issues a command
for the fraud check instead of reserving stock. The whole change stays
in the Process Manager and its enum of states. Neither the Warehouse nor the Payment context is modified.

:::callout{type="note"}
### Each method = one step of the state machine {#step-method-heading}

Each private method in `OrderProcessManager` represents one step of
the state machine. A new step in the middle of the process therefore means a new method and a different
command in the method of the previous step. The Bounded Contexts around the saga stay unchanged;
in choreography, the same extension would require changing another team's context.
:::

### Step events {#step-events-heading}

Each step announces its result with an immutable event. Apart from `eventId`, the event carries only primitives,
because it travels between contexts, and the receiver should not need to know another context's value objects.

:::code{language="php" filename="src/Payment/Domain/Event/ + Warehouse/ + Shipping/ (likewise)"}
<?php

declare(strict_types=1);

// --- src/Payment/Domain/Event/ ---
namespace App\Payment\Domain\Event;

use Symfony\Component\Uid\Uuid;

// Every step event carries its own identity. Without it, the saga idempotence
// from section 14.06 cannot be switched on – the guard has nothing to hold on to,
// and a repeated delivery performs the transition a second time.
final readonly class PaymentSucceeded
{
    public function __construct(
        public Uuid $eventId,
        public string $orderId,
        public string $transactionId = '',
    ) {}
}

final readonly class PaymentFailed
{
    public function __construct(
        public Uuid $eventId,
        public string $orderId,
        public string $failureReason,
    ) {}
}

final readonly class RefundSucceeded
{
    public function __construct(
        public Uuid $eventId,
        public string $orderId,
        public string $refundId = '',
    ) {}
}

final readonly class RefundFailed
{
    public function __construct(
        public Uuid $eventId,
        public string $orderId,
        public string $failureReason,
    ) {}
}

// --- src/Warehouse/Domain/Event/ ---
namespace App\Warehouse\Domain\Event;

use Symfony\Component\Uid\Uuid;

final readonly class StockReserved
{
    public function __construct(
        public Uuid $eventId,
        public string $orderId,
        public string $reservationId = '',
    ) {}
}

final readonly class StockReservationFailed
{
    public function __construct(
        public Uuid $eventId,
        public string $orderId,
        public string $failureReason,
    ) {}
}

// --- src/Shipping/Domain/Event/ ---
namespace App\Shipping\Domain\Event;

use Symfony\Component\Uid\Uuid;

final readonly class ShipmentCreated
{
    public function __construct(
        public Uuid $eventId,
        public string $orderId,
        public string $shipmentId = '',
    ) {}
}
:::

All of them carry `orderId`, the correlation key the Process Manager uses to
find its saga. Without it, the event could not be matched to a running process.

### Step handlers live in other contexts {#step-handlers-heading}

The Process Manager only sends out commands. They are always executed by a handler in the context that
owns the step – and that handler knows nothing about the saga's existence. The listing shows one of them; `ReserveStockHandler`
and `CreateShipmentHandler` have the same shape, only with a different aggregate and a different resulting event:

:::code{language="php" filename="src/Payment/Application/Handler/ChargeCustomerHandler.php"}
<?php

declare(strict_types=1);

namespace App\Payment\Application\Handler;

use App\Payment\Application\Command\ChargeCustomer;
use App\Payment\Domain\Event\PaymentFailed;
use App\Payment\Domain\Event\PaymentSucceeded;
use App\Payment\Domain\PaymentGateway;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class ChargeCustomerHandler
{
    public function __construct(
        private PaymentGateway $gateway,
        #[Target('event.bus')]
        private MessageBusInterface $eventBus,
    ) {}

    public function __invoke(ChargeCustomer $command): void
    {
        // The handler does not know about the saga. It only executes the step and reports
        // the result; the Process Manager decides what happens next.
        try {
            $transactionId = $this->gateway->charge(
                $command->customerId,
                $command->amountCents,
            );
        } catch (\RuntimeException $e) {
            $this->eventBus->dispatch(new PaymentFailed(
                eventId: Uuid::v7(),
                orderId: $command->orderId,
                failureReason: $e->getMessage(),
            ));

            return;
        }

        $this->eventBus->dispatch(new PaymentSucceeded(
            eventId: Uuid::v7(),
            orderId: $command->orderId,
            transactionId: $transactionId,
        ));
    }
}
:::

Failure is reported with an event, not an exception. An exception would end up in Messenger's retry loop,
and the saga would never learn about the failure. It would hang in the `AwaitingPayment` state
until a timeout shut it down.

`PaymentGateway` is a port to the payment gateway; the same applies to the other steps with `StockService`
and `ShippingService`. The domain knows only the interface; the concrete adapter comes from infrastructure:

:::code{language="php" filename="src/Payment/Domain/PaymentGateway.php"}
<?php

declare(strict_types=1);

namespace App\Payment\Domain;

interface PaymentGateway
{
    /**
     * @return string transaction identifier
     * @throws \RuntimeException when the payment does not go through
     */
    public function charge(string $customerId, int $amountCents): string;

    public function refund(string $transactionId, int $amountCents): string;
}
:::

The examples do not depend on a concrete adapter: behind the interface there can be an HTTP client for the payment
gateway, or, in tests and while getting the examples running, a few lines in memory. That is exactly why the interface
exists. It is a simplified slice with primitives that is enough for the saga. A port with domain
types (`Money`, `PaymentToken`, `PaymentId`) is shown in the chapter
[DDD in Practice – Where It Hurts](/ddd-v-praxi-kde-to-boli#c3-code-heading). For the compensation branches, an adapter with a switch that makes the step always fail is enough.

:::code{language="php" filename="src/Payment/Infrastructure/InMemoryPaymentGateway.php"}
<?php

declare(strict_types=1);

namespace App\Payment\Infrastructure;

use App\Payment\Domain\PaymentGateway;
use Symfony\Component\Uid\Uuid;

final readonly class InMemoryPaymentGateway implements PaymentGateway
{
    // A switch for trying out the compensation branch by hand; the container supplies
    // the value (wiring a little further down). In a production adapter, the gateway's response replaces it.
    public function __construct(
        private bool $alwaysFails = false,
    ) {}

    public function charge(string $customerId, int $amountCents): string
    {
        if ($this->alwaysFails) {
            throw new \RuntimeException('Payment declined.');
        }

        return (string) Uuid::v7();
    }

    public function refund(string $transactionId, int $amountCents): string
    {
        return (string) Uuid::v7();
    }
}

:::

`StockService` and `ShippingService` have the same structure. The listing is here because without them,
the saga stops after the first payment, and the `STOCK_FAILS=1` compensation branch cannot run at all:

:::code{language="php" filename="src/Warehouse/Domain/StockService.php + src/Shipping/Domain/ShippingService.php + src/Warehouse/Infrastructure/InMemoryStockService.php + src/Shipping/Infrastructure/InMemoryShippingService.php"}
<?php

declare(strict_types=1);

// --- src/Warehouse/Domain/StockService.php ---
namespace App\Warehouse\Domain;

interface StockService
{
    /** @throws \RuntimeException when the goods are out of stock */
    public function reserve(string $orderId): void;

    public function release(string $orderId): void;
}

// --- src/Shipping/Domain/ShippingService.php ---
namespace App\Shipping\Domain;

interface ShippingService
{
    /** @return string shipment identifier */
    public function create(string $orderId): string;

    public function cancel(string $shipmentId): void;
}

// --- src/Warehouse/Infrastructure/InMemoryStockService.php ---
namespace App\Warehouse\Infrastructure;

use App\Warehouse\Domain\StockService;

final readonly class InMemoryStockService implements StockService
{
    public function __construct(private bool $alwaysFails = false) {}

    public function reserve(string $orderId): void
    {
        if ($this->alwaysFails) {
            throw new \RuntimeException('Out of stock.');
        }
    }

    public function release(string $orderId): void
    {
    }
}

// --- src/Shipping/Infrastructure/InMemoryShippingService.php ---
namespace App\Shipping\Infrastructure;

use App\Shipping\Domain\ShippingService;
use Symfony\Component\Uid\Uuid;

final readonly class InMemoryShippingService implements ShippingService
{
    public function create(string $orderId): string
    {
        // The interface returns a string, not a value object: the identifier
        // travels in an event across the context boundary. ShipmentId is built
        // from it only by ShipOrderHandler in Ordering.
        return (string) Uuid::v7();
    }

    public function cancel(string $shipmentId): void
    {
    }
}
:::

The container wiring belongs in `services.yaml`; without it, the switches default to `false`,
and the compensation branch never runs, whatever you put in the environment:

:::code{language="yaml" filename="config/services.yaml (excerpt)"}
parameters:
    # Defaults for when .env does not define the variables – they are written
    # to the file only in the Practical Examples chapter. Without them, the container
    # fails with “Environment variable not found.”
    env(PAYMENT_FAILS): '0'
    env(STOCK_FAILS): '0'

services:
    App\Payment\Infrastructure\InMemoryPaymentGateway:
        arguments: { $alwaysFails: '%env(bool:PAYMENT_FAILS)%' }

    App\Warehouse\Infrastructure\InMemoryStockService:
        arguments: { $alwaysFails: '%env(bool:STOCK_FAILS)%' }

    App\Warehouse\Domain\StockService: '@App\Warehouse\Infrastructure\InMemoryStockService'
    App\Shipping\Domain\ShippingService: '@App\Shipping\Infrastructure\InMemoryShippingService'
:::

The remaining step handlers have the same structure as `ChargeCustomerHandler`: they perform the operation
and issue an event. The ones that only change the aggregate's state are even shorter:

:::code{language="php" filename="src/Ordering/Application/Handler/MarkOrderPaidHandler.php (+ ShipOrderHandler)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Handler;

use App\Ordering\Application\Command\MarkOrderPaid;
use App\Ordering\Domain\Repository\OrderRepository;
use App\Ordering\Domain\ValueObject\OrderId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class MarkOrderPaidHandler
{
    public function __construct(
        private OrderRepository $orders,
        private EntityManagerInterface $em,
        #[Target('event.bus')]
        private MessageBusInterface $eventBus,
    ) {}

    public function __invoke(MarkOrderPaid $command): void
    {
        $order = $this->orders->get(OrderId::fromString($command->orderId));
        $order->markPaid();
        $this->em->flush();

        // markPaid() records OrderPaid. Without this step, the event would
        // stay in the aggregate, and projections would not know about the state change.
        // Dispatching inside the transaction is fine here: event.bus is
        // synchronous, and nothing leaves the process.
        // If the event were headed for a broker, it would belong in the outbox.
        foreach ($order->releaseEvents() as $event) {
            $this->eventBus->dispatch($event);
        }
    }
}

// ShipOrderHandler is identical, it only calls
// $order->ship(ShipmentId::fromString($command->shipmentId));
:::

The commands themselves are plain DTOs. They carry primitives because they travel through an asynchronous
transport: whatever is serialized into the queue must be rebuildable without loss. A value
object can manage that if it has a public constructor and public properties. `CancelOrder`
from the authorization chapter carries `OrderId` for exactly this reason. A string is more resilient
to change, though: a renamed field in the VO breaks every message that was waiting in the queue from the previous
version of the application.

:::code{language="php" filename="src/Ordering/Application/Command/MarkOrderPaid.php + ShipOrder.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Command;

final readonly class MarkOrderPaid
{
    public function __construct(public string $orderId) {}
}

final readonly class ShipOrder
{
    public function __construct(
        public string $orderId,
        public string $shipmentId,
    ) {}
}
:::

Commands for other contexts have the same shape and are complemented by the compensations from section 14.02:

:::code{language="php" filename="src/Warehouse/Application/Command/ReserveStock.php + ReleaseStock.php + src/Shipping/Application/Command/CreateShipment.php + CancelShipment.php"}
<?php

declare(strict_types=1);

// --- src/Warehouse/Application/Command/ReserveStock.php + ReleaseStock.php ---
namespace App\Warehouse\Application\Command;

final readonly class ReserveStock
{
    public function __construct(public string $orderId) {}
}

final readonly class ReleaseStock
{
    public function __construct(public string $orderId) {}
}

// --- src/Shipping/Application/Command/CreateShipment.php + CancelShipment.php ---
namespace App\Shipping\Application\Command;

final readonly class CreateShipment
{
    public function __construct(public string $orderId) {}
}

final readonly class CancelShipment
{
    // A shipment is cancelled by its own identity, not by the order. The saga
    // stores shipmentId from ShipmentCreated – nobody else can know it
    // at that moment.
    public function __construct(
        public string $orderId,
        public string $shipmentId,
    ) {}
}
:::

The remaining five handlers sit in their own contexts and differ from `ChargeCustomerHandler` only in
the service they call and the name of the event. Two are listed, chosen because they show both cases: a step
that reports its result with an event, and a compensation that reports nothing. **None of them can be left out**
– a missing handler shows up only as
`No handler for message` in the dead-letter queue, while the process keeps running. That is the kind of
bug nobody looks for until the states drift apart.

:::code{language="php" filename="src/Warehouse/Application/Handler/ReserveStockHandler.php + ReleaseStockHandler.php"}
<?php

declare(strict_types=1);

namespace App\Warehouse\Application\Handler;

use App\Warehouse\Application\Command\ReleaseStock;
use App\Warehouse\Application\Command\ReserveStock;
use App\Warehouse\Domain\Event\StockReservationFailed;
use App\Warehouse\Domain\Event\StockReserved;
use App\Warehouse\Domain\StockService;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class ReserveStockHandler
{
    public function __construct(
        private StockService $stock,
        #[Target('event.bus')]
        private MessageBusInterface $eventBus,
    ) {}

    public function __invoke(ReserveStock $command): void
    {
        try {
            $this->stock->reserve($command->orderId);
        } catch (\RuntimeException $e) {
            $this->eventBus->dispatch(new StockReservationFailed(
                eventId: Uuid::v7(),
                orderId: $command->orderId,
                failureReason: $e->getMessage(),
            ));

            return;
        }

        $this->eventBus->dispatch(new StockReserved(
            eventId: Uuid::v7(),
            orderId: $command->orderId,
        ));
    }
}

#[AsMessageHandler(bus: 'command.bus')]
final readonly class ReleaseStockHandler
{
    public function __construct(private StockService $stock) {}

    public function __invoke(ReleaseStock $command): void
    {
        // The compensation issues no event: nobody is waiting for the reservation to be released.
        $this->stock->release($command->orderId);
    }
}
:::

`CreateShipmentHandler` in the `Shipping` context calls `ShippingService::create()` and reports
success with a `ShipmentCreated` event carrying the shipment identifier from the service. `CancelShipmentHandler` is
shorter by comparison: it calls `cancel($command->shipmentId)` and **issues nothing**. If it issued
`ShipmentCreated`, the Process Manager in the `Compensating` state would answer it with another
`CancelShipment`, creating an endless loop of command and event.
`RefundCustomerHandler` is the counterpart of `ChargeCustomerHandler`: it calls
`PaymentGateway::refund()` and, depending on the result, issues either `RefundSucceeded` or `RefundFailed`.

`CancelOrderHandler` has its own listing in the [authorization chapter](/autorizace-v-ddd#async-authorization),
and that is exactly the one you need. It has to recognize the system identity and release
the lock – otherwise the compensation hits `OrderLockedBySagaException`, ends up in the dead-letter queue,
and the order stays paid, uncancelled, and locked forever. A version that is “like
`MarkOrderPaidHandler`, only calling `cancel()`” is not enough for the saga.

### How much logic a Process Manager may have {#logika-v-process-manageru}

*CQRS Journey* answers strictly: a Process Manager only routes messages and translates between
types; domain logic belongs in aggregates. The `OrderProcessManager` in the example crosses
this line. It decides when to compensate, with which command, and how long to wait for
a response.

The book follows Richardson's looser interpretation and names the deviation. An orchestrator
may know the order of steps, the transition conditions, and the time limits, because that is the logic
of the *process*. It does not belong to any of the aggregates the process coordinates. The rules of a single
aggregate, on the other hand, do not belong in the orchestrator: calculating a price, checking stock availability, verifying
a credit limit. They stay in the domain, and the Process Manager sends a command for them.
A practical test: if the saga class contains a condition on domain data that
an aggregate could answer, that logic sits in the wrong layer.

## 14.06 Persisting saga state {#perzistence-stavu}

A Process Manager needs **persistent state storage** to survive
a worker restart, a new deployment of the application, and horizontal scaling to several instances.
Without persistence, a worker crash between the `OrderPlaced` and
`PaymentSucceeded` steps would wipe out the information about where the process is.
The saga would “hang” forever, and nobody would finish or compensate it. That is why saga state
is stored in the database as a Doctrine entity.

The entity lives in the Application layer: process state is an application concern, not part of
the domain model. It carries Doctrine attributes directly, just like the domain entities throughout
the book (see [Mapping choice: attributes as the default approach](/implementace-v-symfony#mapping-volba-heading)). Those who insist
on strict layering ([Hexagonal Architecture](/architektonicke-styly#hexagonal))
move the mapping to Infrastructure.

:::callout{type="pattern"}
### PHP: OrderSaga – a Doctrine entity {#saga-state-entity-heading}

:::code{language="php" filename="src/Ordering/Application/Saga/OrderSaga.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Saga;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'order_saga')]
#[ORM\UniqueConstraint(name: 'uniq_saga_correlation', columns: ['saga_type', 'correlation_id'])]
#[ORM\Index(fields: ['status'], name: 'idx_saga_status')]
class OrderSaga
{
    // Auto-increment instead of Uuid::v7() is deliberate: this is an internal key
    // of infrastructure state. The saga's business identity is correlation_id.
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64)]
    private string $sagaType;

    #[ORM\Column(length: 128)]
    private string $correlationId;

    #[ORM\Column(length: 32)]
    private string $status;

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json')]
    private array $context = [];

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $processedEventIds = [];

    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    #[ORM\Column]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    private function __construct() {}

    public static function start(
        string $sagaType,
        string $correlationId,
        OrderSagaStatus $status,
        array $context = [],
    ): self {
        $state = new self();
        $state->sagaType = $sagaType;
        $state->correlationId = $correlationId;
        $state->status = $status->value;
        $state->context = $context;
        $state->startedAt = new \DateTimeImmutable();
        $state->updatedAt = new \DateTimeImmutable();

        return $state;
    }

    public function transitionTo(OrderSagaStatus $newStatus): void
    {
        $this->status = $newStatus->value;
        $this->updatedAt = new \DateTimeImmutable();

        if ($newStatus === OrderSagaStatus::Completed || $newStatus === OrderSagaStatus::Failed) {
            $this->completedAt = new \DateTimeImmutable();
        }
    }

    public function status(): OrderSagaStatus
    {
        return OrderSagaStatus::from($this->status);
    }

    /** @return array<string, mixed> */
    public function context(): array
    {
        return $this->context;
    }

    public function updateContext(string $key, mixed $value): void
    {
        $this->context[$key] = $value;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function hasProcessed(string $eventId): bool
    {
        return in_array($eventId, $this->processedEventIds, true);
    }

    public function markProcessed(string $eventId): void
    {
        $this->processedEventIds[] = $eventId;
    }

    public function correlationId(): string
    {
        return $this->correlationId;
    }

    public function isTerminated(): bool
    {
        return $this->completedAt !== null;
    }

    public function startedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
:::
:::

:::callout{type="pattern"}
### PHP: the OrderSagaRepository interface {#saga-state-repo-interface-heading}

:::code{language="php" filename="src/Ordering/Application/Saga/OrderSagaRepository.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Saga;

/**
 * Saga state repository interface – allows swapping
 * the implementation (Doctrine in production, in-memory in tests).
 */
interface OrderSagaRepository
{
    public function save(OrderSaga $state): void;

    /**
     * Returns null when no saga exists for the given correlation. The order may
     * have been created another way or before the process was deployed – and that is not
     * an error the repository should report.
     */
    public function findByCorrelationId(string $correlationId): ?OrderSaga;

    /** @return list<OrderSaga> */
    public function findStale(\DateTimeImmutable $olderThan): array;
}
:::
:::

:::callout{type="pattern"}
### PHP: a Doctrine implementation of OrderSagaRepository {#saga-state-repository-heading}

:::code{language="php" filename="src/Ordering/Infrastructure/Saga/DoctrineOrderSagaRepository.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Saga;

use App\Ordering\Application\Saga\OrderSaga;
use App\Ordering\Application\Saga\OrderSagaRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineOrderSagaRepository implements OrderSagaRepository
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {}

    public function save(OrderSaga $state): void
    {
        $this->em->persist($state);
        $this->em->flush();
    }

    public function findByCorrelationId(string $correlationId): ?OrderSaga
    {
        return $this->em->getRepository(OrderSaga::class)
            ->findOneBy(['correlationId' => $correlationId]);
    }

    /** @return list<OrderSaga> */
    public function findStale(\DateTimeImmutable $olderThan): array
    {
        return $this->em->createQueryBuilder()
            ->select('s')
            ->from(OrderSaga::class, 's')
            ->where('s.completedAt IS NULL')
            ->andWhere('s.updatedAt < :threshold')
            ->setParameter('threshold', $olderThan)
            ->getQuery()
            ->getResult();
    }
}
:::
:::

Persisting the state is a precondition for recovery after a failure. When a worker crashes in the middle of
processing a `PaymentSucceeded` message and does not manage to acknowledge it, Messenger delivers
the same message again after the restart, and the Process Manager loads the saga's state from the database.
If the worker crashed before the save, the saga is still in `AwaitingPayment`; if it crashed after it,
the saga is already in `AwaitingStockReservation`. Either way, the context is not lost.

That alone is not enough, though. The `onPaymentSucceeded()` method shown above has no guard against
repeated delivery, so after a redelivery it performs the transition and the `ReserveStock` command a second time. Recovery without
duplicates comes only with the idempotent transition from the subsection
[Multi-worker Process Manager – what falls apart](#multi-worker-heading), which records processed
events and discards the second delivery. The `findStale()` method in the repository then makes it possible
to periodically detect stuck sagas that have not moved forward for longer than a set threshold
and to trigger compensation or escalation for them.

:::callout{type="note"}
### Optimistic locking in production {#optimistic-locking-heading}

The `OrderSaga` entity has a `version` column with the `#[ORM\Version]` attribute.
Without it, two workers processing events for the same order could
load the same saga state at the same time and overwrite each other's changes. The optimistic lock
ensures that the second worker gets an `OptimisticLockException`, and Messenger
retries the message automatically.
:::

### Multi-worker Process Manager – what falls apart {#multi-worker-heading}

An optimistic lock resolves a conflict on *one* saga instance. Production brings
more complex situations: the same message (e.g., `PaymentSucceeded` for the same order)
arrives at several worker instances at the same time (supervisor with `numprocs > 1`),
or *different* events of the same saga arrive in the wrong order (Kafka partition
balancing, RabbitMQ multiple consumers). The consequences:

- **A race to create the saga.** The first `OrderPlaced` for the same `orderId`
  reaches two workers at once. Both see that the saga does not exist yet, and both
  call `OrderSaga::start`. A UNIQUE constraint on
  `(saga_type, correlation_id)` rejects one write; the other stays. Without the constraint,
  two parallel sagas for the same order come into existence and compete for the state.
- **Out-of-order events.** `PaymentSucceeded` arrives before
  `OrderPlaced`, while the saga is not yet in the `AwaitingPayment` state. The Process Manager
  either discards it (a domain error) or parks it in a *pending* queue for processing
  later (at the cost of a more complex state machine).
- **Compensation races.** The saga moves to `Compensating` and sends `RefundCustomer`,
  and *at the same time* a late `StockReserved` arrives from another worker. It can switch
  the saga's state from `Compensating` back to `AwaitingShipment`, but `RefundCustomer` is already
  running – the customer gets a refund, and the process still continues toward dispatch.

The defense against all three:

:::callout{type="pattern"}
### Pattern: idempotent state transitions + UNIQUE constraint {#idempotent-saga-transitions-heading}

A method added to the `OrderSaga` entity from the previous example. It uses
the `processedEventIds` column and the state machine guard. The `$eventId` parameter must come from
**the event itself**, meaning an identifier assigned when the event was created, typically `Uuid::v7()`.

Transport identifiers are not suitable for this. According to its own documentation,
`TransportMessageIdStamp` is the *“id of this message in that transport,”* a value tied
to a specific transport and assigned only when the message is sent or received. A retry sends the message
to the transport again, and the Doctrine transport assigns it a new row id. The same applies to
passing through a different transport. The same event would thus be processed twice – exactly what
idempotence is supposed to prevent. A duplicate from the sender, such as an outbox relay that
publishes an event twice, is invisible to the transport id altogether: those are two different messages.

That is why the step events from [14.05](#step-events-heading) carry `eventId`; without it,
the guard has nothing to hold on to. The Process Manager calls the method instead of calling `transitionTo()` directly:

:::code{language="php" filename="src/Ordering/Application/Saga/OrderSaga.php (excerpt)"}
/** @return bool whether the transition actually took place */
public function applyPaymentSucceeded(string $eventId): bool
{
    // 1) Idempotence: has the same event already been processed? Skip it.
    if ($this->hasProcessed($eventId)) {
        return false;
    }

    // 2) State machine guard: may the transition happen?
    if ($this->status() !== OrderSagaStatus::AwaitingPayment) {
        // Out of order: the event arrived in a state where we do not expect it.
        // Either log and discard it (idempotent), or put it in a pending queue.
        return false;
    }

    $this->transitionTo(OrderSagaStatus::AwaitingStockReservation);
    $this->markProcessed($eventId);

    return true;
}
:::

The return value tells the Process Manager whether the transition
actually took place, so the commands are not sent a second time. The listing **replaces the whole method**
from [14.05](#process-manager-heading), including the write to `completedSteps`:

:::code{language="php" filename="src/Ordering/Application/Saga/OrderProcessManager.php (excerpt)"}
private function onPaymentSucceeded(PaymentSucceeded $event): void
{
    $state = $this->sagaRepository->findByCorrelationId($event->orderId);

    if ($state === null || $state->status()->isTerminal()) {
        return;
    }

    // The guard returns false on a repeated delivery. Without it,
    // MarkOrderPaid and ReserveStock would be sent again, and completedSteps
    // would gain a second “payment_charged.”
    if (!$state->applyPaymentSucceeded((string) $event->eventId)) {
        return;
    }

    $state->updateContext('transactionId', $event->transactionId);

    // Without this line, a later compensation has no way to tell that
    // the payment went through, and RefundCustomer is never sent. The order
    // ends up cancelled with the money captured, and the saga gets stuck in Compensating.
    $state->updateContext('completedSteps', [
        ...$state->context()['completedSteps'],
        'payment_charged',
    ]);
    $this->sagaRepository->save($state);

    $this->commandBus->dispatch(new MarkOrderPaid(orderId: $event->orderId));
    $this->commandBus->dispatch(new ReserveStock(orderId: $event->orderId));
}
:::
:::

The guard belongs **in every step**, not only in the payment. `OrderSaga` therefore gets similar
`applyStockReserved()` and `applyShipmentCreated()` methods; they differ only in the expected state and the target
of the transition. Without them, a repeatedly delivered `StockReserved` produces a second and a third shipment.
The saga remembers only the one whose `ShipmentCreated` arrives first and moves to `Completed`.
The other two events end at the terminal-state guard, and nobody cancels their shipments.
Meanwhile, the order ends up `shipped` and the dead-letter queue stays empty – nothing gives it away.

The other half of the defense belongs in the aggregate. `cancel()`, `markPaid()`, and `ship()`
in the canonical version from [Aggregate Design](/navrh-agregatu#references-by-id) end silently on a repeated
delivery. Without that branch, a repeated `MarkOrderPaid` would end up in the DLQ after three
retries with `InvalidOrderStateTransitionException` (a transition from `paid` to `paid`). The data would not
be corrupted, but nobody would find out. An excerpt as a reminder:

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (excerpt)"}
public function markPaid(): void
{
    // A repeated delivery of the command is not the caller's mistake; there is
    // nothing left to do. The transport guarantees at-least-once, not exactly-once.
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

// ship() has the same branch for OrderStatus::Shipped.
:::

Three building blocks work together here:

- **A UNIQUE constraint on `(saga_type, correlation_id)`** prevents the saga from being created
  twice. The second INSERT throws `UniqueConstraintViolationException`; the handler
  catches it, resets the EntityManager, and finishes without sending a second command.
- **`processedEventIds` in the entity** holds the identifiers of events that have already been processed.
  When the same event arrives a second time, the call stops at the guard. This is an “inbox
  per saga,” a counterpart of the [Idempotent Inbox from the Outbox Pattern chapter](/outbox-pattern#inbox).
- The **state machine guard** rejects an event that arrived out of order, and either
  discards it or parks it in a *pending events* column for processing later.

The solution has two limitations. The `in_array` check on a JSON column
is not atomic: two workers can pass the guard at the same time, because each works with
its own copy loaded before the write. The duplicate write is caught only by the optimistic lock,
and one of the workers gets an `OptimisticLockException`. The guard thus filters out ordinary
redeliveries; concurrency is handled only by the row version. The second limitation is growth: `processedEventIds`
never shrinks. For a saga with dozens of steps, that does not matter. In long-running processes
with thousands of events, though, the column bloats. The fix is to empty it once the saga finishes,
or to keep only the last N identifiers.

The guard also opens a window of its own. `save()` writes the state and the processed `eventId` before
the commands go out. If the worker crashes between the write and the dispatch, the redelivery stops
at the guard, and neither `MarkOrderPaid` nor `ReserveStock` goes out anymore. The saga then sits
in `AwaitingStockReservation` until [stuck saga detection](#detekce-zaseklych-heading) catches it.
The only way to close the window is to write the saga state and the outgoing commands in one transaction, for example
through the [Outbox](/outbox-pattern).

### Distributed deadlock between sagas {#distributed-deadlock-heading}

The classic deadlock of two aggregates through a Doctrine pessimistic lock: saga A holds
a lock on `Order#1` and requests `Inventory#42`; saga B holds a lock on `Inventory#42`
and requests `Order#1`. The PostgreSQL deadlock detector aborts one of the transactions after about
1 s (the default `deadlock_timeout`), but until then both workers are stalled.

With **eventual consistency** (Vernon's “eventual consistency outside the aggregate boundary,”
see [Aggregate Design](/navrh-agregatu#transactional-consistency)), a database deadlock
**cannot occur**: each saga step is a separate transaction on one aggregate.
A different kind is possible, though: a **logical cyclic deadlock** within the sagas themselves.

An example: during compensation, the `OrderProcess` saga waits for `RefundSucceeded`. The
`RefundProcess` saga (for cancellations) emits it only after `OrderCancelled`, and `OrderProcess`
sends that only once its compensation finishes. Each saga waits for an event that only the other
one emits, and neither finishes.

:::callout{type="warn"}
### Detecting logical deadlocks {#deadlock-detekce-heading}

An optimistic lock does not catch this, because each saga has its own ID and its own `version`
column. Detection relies on three mechanisms:

- **Timeout management.** Every waiting state of a saga has a time limit. A saga that
  waits longer is escalated for manual intervention or compensated automatically. The implementation
  is in the [Timeouts and deadlines](#timeouty) section.
- **Topological audit.** When designing compensations, a dependency graph of the sagas
  helps. If it contains a cycle, a deadlock is possible, and in production a specific
  sequence of events will trigger it.
- **Distributed tracing** (OpenTelemetry, Jaeger). The saga ID propagates as
  `correlation_id` in all events and HTTP calls. A stuck saga shows up
  as a trace that has not gained a closing span even after N minutes.
:::

### Recovering from an inconsistent saga state {#saga-recovery-heading}

A saga can end up in an inconsistent state even without a bug in its own code: a deployment in the middle
of a transaction, an OOM kill halfway through a compensation step, a schema migration that changed
the shape of the stored JSON. An operator needs three tools.

The first is read-only inspection. The `app:saga:show <id>` command prints the current state,
pending events, processed event IDs, and the number of attempts, plus a link to the saga
in Grafana. The second is a manual transition: `app:saga:force-transition <id> <to>`
with a mandatory `--reason="..."` updates the status, writes an audit log entry, and invalidates pending
events. It belongs exclusively to operators, and every use of it signals a bug in the saga or
an unhandled domain scenario. The third tool is a replay from the starting event: for an idempotent
saga, deleting the state and replaying all of its events from the outbox or the event store is enough.
The precondition is knowing the correct initial event (typically the ID of the `OrderPlaced` event).

### Saga isolation: ACD without the I {#izolace-sag}

A database transaction provides ACID. A saga provides only ACD: atomicity through compensations,
consistency, and durability. Isolation is missing: every committed step is immediately
visible to all concurrent processes, long before the whole saga finishes.
Another process working on the same order or stock can read the half-finished state
and overwrite it. The anomalies known from databases appear: a *lost update* (the cancellation
saga overwrites a change the order saga is in the middle of making) and a *dirty read*
(a process reads a payment that a compensation refunds a moment later).

Richardson describes six countermeasures for these anomalies;
the book examines four. The first two work with the data. A *semantic lock* is an application-level lock: the record
the saga is working on carries an in-progress flag (in Richardson's terms, a `*_PENDING` state), and other processes must
respect it. *Commutative updates* are operations designed so that order does not
matter – crediting and debiting an amount commute, while setting an absolute
balance does not.

The other two work with the course of the saga. A *pessimistic view* reorders the steps:
the change whose dirty read does the most damage (such as crediting an account) is
moved after the pivot transaction (see [When compensation fails](#selhani-kompenzace)).
With *reread value*, a step rereads the value before writing and verifies that it has not
changed since the first read; otherwise it stops or retries the saga. The remaining *version file*
and *by value* are not covered here.

The semantic lock is the most common of them:

:::callout{type="pattern"}
### PHP: semantic lock as a flag instead of a *_PENDING state {#semantic-lock-heading}

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (excerpt)"}
// A flag next to the state, not a new state. Otherwise the order's state graph
// would double, with a “pending” variant for every edge.
private bool $sagaInProgress = false;

public function lockForSaga(): void
{
    $this->sagaInProgress = true;
}

public function releaseSagaLock(): void
{
    $this->sagaInProgress = false;
}

public function cancel(string $reason, \DateTimeImmutable $when): void
{
    // The lock is held by a process, not a user. Rejecting is better here than a silent
    // cancellation: the saga would keep charging the payment and creating a shipment
    // for an order that no longer exists.
    if ($this->sagaInProgress) {
        throw new OrderLockedBySagaException($this->id);
    }

    // ... the rest follows the authorization chapter
}
:::
:::

The missing pieces are two simple types:

:::code{language="php" filename="src/Ordering/Application/Command/ReleaseOrderLock.php + src/Ordering/Domain/Exception/OrderLockedBySagaException.php"}
<?php

declare(strict_types=1);

// --- src/Ordering/Application/Command/ReleaseOrderLock.php ---
namespace App\Ordering\Application\Command;

final readonly class ReleaseOrderLock
{
    public function __construct(public string $orderId) {}
}

// --- src/Ordering/Domain/Exception/OrderLockedBySagaException.php ---
namespace App\Ordering\Domain\Exception;

use App\Ordering\Domain\ValueObject\OrderId;

final class OrderLockedBySagaException extends \DomainException
{
    public function __construct(public readonly OrderId $orderId)
    {
        parent::__construct(sprintf(
            'Order "%s" is locked by a running process.',
            $orderId->value,
        ));
    }
}
:::

The handler is short but load-bearing: without it, the order stays locked even after the process
completes successfully, and the customer can never cancel it.

:::code{language="php" filename="src/Ordering/Application/Handler/ReleaseOrderLockHandler.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Handler;

use App\Ordering\Application\Command\ReleaseOrderLock;
use App\Ordering\Domain\Repository\OrderRepository;
use App\Ordering\Domain\ValueObject\OrderId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class ReleaseOrderLockHandler
{
    public function __construct(
        private OrderRepository $orders,
        private EntityManagerInterface $em,
    ) {}

    public function __invoke(ReleaseOrderLock $command): void
    {
        $order = $this->orders->get(OrderId::fromString($command->orderId));
        $order->releaseSagaLock();

        // No event. Releasing the lock is not a domain change anyone
        // would be waiting for – only the end of the process's exclusive access.
        $this->em->flush();
    }
}
:::

A lock is worth something only if someone releases it on failure as well; otherwise the order stays
blocked forever. That is why the release belongs in every terminal branch of the saga, not only
in the successful one. In the book's examples, the `finish()` method in the Process Manager does this, and in branches
ending with a cancellation, `CancelOrderHandler` does it itself, because the command arrives under the system
identity.

The lock alone is not enough, though. That is why `OrderProcessManager` also subscribes to `OrderCancelled`
and, on a cancellation, triggers compensation of the completed steps. Each of the three mechanisms covers a different part
of the same problem:

- The **lock** prevents cancellation in the window while the process runs. Without it, a user could cancel the order
  in the middle of the saga, the saga would still charge the payment and create a shipment – and the `MarkOrderPaid`
  and `ShipOrder` commands would then end up in the DLQ one after another, without anyone noticing.
- **Reacting to `OrderCancelled`** covers cancellations outside that window and the case where the order
  is cancelled by another process.
- The **guard on `Compensating`** in `onStockReserved()` and `onShipmentCreated()` handles
  a late success: the reservation or the shipment arrives only after compensation began, so it is
  released again right away. A check for a terminal state is not enough on its own, because `Compensating`
  is not terminal.

You only see that all three are needed at runtime. Without them, the saga runs to `Completed`
on top of a cancelled order, and the difference shows up only when someone reads the dead-letter queue.

Choosing between the lock and a full reaction is a domain decision: **may a customer cancel an order whose
payment is already in progress?** The answer “no, try again in a moment” is acceptable and cheaper.

That choice has a consequence, though. When the chapters of this book are put together,
every order is created already locked (`placeWithItems()` calls `lockForSaga()`), and the lock
is released only by the saga, once the order is `shipped` or `cancelled`. The customer thus
**never gets to** cancel their own order: while the process is running, the button is not offered, and once it
finishes, it is too late. In the integrated application, the whole flow from the authorization chapter is then
used only by the system actor.

For an example online store, that is defensible; for a real one, usually not. To let the customer
cancel, you either apply the lock only from the step that is hard to reverse (typically creating
the shipment, not charging the payment), or leave it out and rely on the saga's reaction
to `OrderCancelled`.

Instead of throwing an exception, conflicting requests can also be queued and executed after the lock is released;
for most domains, though, rejection with an exception and a retry on the client side is enough.

*Citation: Richardson, C., **Microservices Patterns** (2018), ch. 4.*

## 14.07 Implementation in Symfony Messenger {#messenger-implementace}

The Process Manager and its state are connected by **Symfony Messenger**, an asynchronous message bus
that delivers events and commands between contexts. The basic bus configuration is described in
the [Symfony Messenger as the foundation of CQRS](/cqrs#symfony-messenger) section of the CQRS chapter. Specific to sagas are
**separate transports** for events and commands and **retry strategies**, without which
long-running processes lose messages during ordinary outages.

:::callout{type="pattern"}
### YAML: Messenger configuration for a saga (excerpt) {#messenger-yaml-heading}

:::code{language="yaml" filename="config/packages/messenger.yaml (excerpt – full configuration in the CQRS chapter)"}
# config/packages/messenger.yaml
framework:
    messenger:
        default_bus: command.bus

        buses:
            command.bus:
                middleware:
                    - validation
                    - doctrine_transaction
            event.bus:
                default_middleware:
                    enabled: true
                    allow_no_handlers: true

        transports:
            # queue_name separates queues on a single doctrine:// DSN;
            # without it, events and commands would end up in one queue.
            async_events:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                options: { queue_name: events }
                retry_strategy:
                    max_retries: 3
                    delay: 1000
                    multiplier: 2
            async_commands:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                options: { queue_name: commands }
                retry_strategy:
                    max_retries: 3
                    delay: 1000
                    multiplier: 2

        routing:
            # Uncomment with the Outbox Pattern chapter, where the class is introduced.
            # Messenger checks while building the container that the routed
            # class exists; until then, the line would break the container.
            # 'App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent': async_events
            'App\Payment\Domain\Event\PaymentSucceeded': async_events
            'App\Payment\Domain\Event\PaymentFailed': async_events
            'App\Warehouse\Domain\Event\StockReserved': async_events
            'App\Warehouse\Domain\Event\StockReservationFailed': async_events
            'App\Shipping\Domain\Event\ShipmentCreated': async_events
            'App\Payment\Domain\Event\RefundSucceeded': async_events
            'App\Payment\Domain\Event\RefundFailed': async_events
            'App\Payment\Application\Command\ChargeCustomer': async_commands
            'App\Payment\Application\Command\RefundCustomer': async_commands
            'App\Warehouse\Application\Command\ReserveStock': async_commands
            'App\Warehouse\Application\Command\ReleaseStock': async_commands
            'App\Shipping\Application\Command\CreateShipment': async_commands
            'App\Shipping\Application\Command\CancelShipment': async_commands
            'App\Ordering\Application\Command\MarkOrderPaid': async_commands
            'App\Ordering\Application\Command\ShipOrder': async_commands
            'App\Ordering\Application\Command\CancelOrder': async_commands
            'App\Ordering\Application\Command\ReleaseOrderLock': async_commands
            # Without this routing, CheckSagaTimeout would be processed synchronously,
            # and DelayStamp would have no effect.
            'App\Ordering\Application\Command\CheckSagaTimeout': async_commands
:::
:::

:::callout{type="pattern"}
### Which event the saga consumes {#order-placed-event-heading}

The saga crosses a context boundary. From Ordering, it calls Payment, Warehouse, and Shipping.
It therefore consumes the **integration** event from the [Outbox](/outbox-pattern#domain-event-heading),
not the domain `OrderPlaced` from [DDD Building Blocks](/zakladni-koncepty#domain-events).
The domain event carries value objects and stays inside the context; primitives cross the boundary:

:::code{language="php" filename="src/Ordering/Application/IntegrationEvent/OrderPlacedIntegrationEvent.php (excerpt – the full file is introduced in the Outbox Pattern chapter)"}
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

The whole flow: the Ordering context publishes the integration event
`OrderPlacedIntegrationEvent` through the outbox. Following the routing, Messenger
sends it to the `async_events` transport. A worker listening on this transport
picks up the message and passes it to `OrderProcessManager`, which handles it in the
`onOrderPlaced()` method. That method saves the saga state and dispatches the
`ChargeCustomer` command to the command bus. Messenger routes this command to the
`async_commands` transport, where a handler in the Payment context picks it up. After successful
processing, Payment publishes `PaymentSucceeded` – and the cycle repeats
for the next step of the process.

:::callout{type="note"}
### Running workers {#worker-command-heading}

In production, workers run permanently under a process manager (supervisor, systemd):
`php bin/console messenger:consume async_events async_commands --time-limit=3600`.
The `--time-limit` parameter stops the worker after an hour, and the process manager starts it again,
which frees memory. For high availability, several worker instances run. Each
message is picked up by only one of them at any given moment. Delivery still remains at-least-once, though:
if a worker crashes in the middle of processing, the message is delivered again.
:::

:::callout{type="warn"}
### Watch out for lost messages: the Outbox Pattern {#outbox-pattern-heading}

The configuration above assumes that the event that starts the saga reliably
reaches the message broker. That is not guaranteed. Under the canonical
`doctrine_transaction` middleware, `flush()` only writes the SQL, and the commit comes only after
the handler returns. A handler that sends the event to the broker directly therefore sends it before
the commit. If the commit then fails, say on an optimistic lock, the saga starts
on an order that does not exist: the result is a phantom event. Without the middleware, the opposite
can happen. The commit goes through, the process crashes before sending, and the saga never starts.
Both scenarios are analyzed in the [Dual-write problem](/outbox-pattern#dual-write) section.

The solution is the **Outbox Pattern**: the integration event is written to the
`outbox` table in the same database transaction as the domain change. A separate
process (relay/poller) then moves the events from the outbox table to the message broker and, after
successful sending, marks them as processed. The event thus leaves only with a committed
change and is not lost even if something crashes between the steps. The pattern is covered in detail in the
[Outbox Pattern](/outbox-pattern) chapter, including the relay worker, the idempotent
inbox, and the connection to Symfony Messenger.
:::

More on asynchronous message processing, transport configuration, and retry
strategies is in the [Asynchronous processing](/cqrs#async) section of the CQRS chapter.

## 14.08 Timeouts and deadlines {#timeouty}

The `PaymentSucceeded` event may never arrive: a network outage, an unavailable payment
gateway, a message lost in the queue. In a distributed system, a missing response is always
expected. Without an explicit timeout, the saga stays in the `AwaitingPayment` state forever,
and the order is never completed or cancelled. The solution is a **timeout check**, a delayed command that, once
the set time has elapsed, checks whether the saga has moved on. If not, it ends the saga
or triggers compensation – depending on whether a step that needs reversing has already happened.

:::callout{type="pattern"}
### PHP: the CheckSagaTimeout command {#check-saga-timeout-heading}

:::code{language="php" filename="src/Ordering/Application/Command/CheckSagaTimeout.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Command;

final readonly class CheckSagaTimeout
{
    public function __construct(
        public string $orderId,
        public string $expectedStatus,
    ) {}
}
:::
:::

:::callout{type="pattern"}
### PHP: CheckSagaTimeoutHandler {#check-saga-timeout-handler-heading}

:::code{language="php" filename="src/Ordering/Application/Handler/CheckSagaTimeoutHandler.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Handler;

use App\Ordering\Application\Command\CheckSagaTimeout;
use App\Ordering\Application\Command\CancelOrder;
use App\Ordering\Application\Saga\OrderSaga;
use App\Ordering\Application\Saga\OrderSagaStatus;
use App\Ordering\Application\Saga\OrderSagaRepository;
use App\Payment\Application\Command\RefundCustomer;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\SharedKernel\Domain\SystemActor;
use App\Ordering\Domain\ValueObject\OrderId;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class CheckSagaTimeoutHandler
{
    public function __construct(
        private OrderSagaRepository $sagaRepository,
        private MessageBusInterface $commandBus,
    ) {}

    public function __invoke(CheckSagaTimeout $command): void
    {
        $state = $this->sagaRepository->findByCorrelationId($command->orderId);

        // The saga has moved on since the last step, or it is not running for this order
        // at all – in both cases, the timeout does not apply.
        if ($state === null || $state->status()->value !== $command->expectedStatus) {
            return;
        }

        match (OrderSagaStatus::from($command->expectedStatus)) {
            OrderSagaStatus::AwaitingPayment => $this->failWithoutCompensation($state),
            OrderSagaStatus::AwaitingStockReservation => $this->compensatePayment($state),
            default => null,
        };
    }

    private function failWithoutCompensation(OrderSaga $state): void
    {
        // The payment never happened – there is nothing to compensate.
        // The saga goes straight to the terminal Failed. The lock on the order
        // is released by CancelOrder below, because it arrives under the system
        // identity.
        $state->transitionTo(OrderSagaStatus::Failed);
        $this->sagaRepository->save($state);

        $this->commandBus->dispatch(new CancelOrder(
            orderId: OrderId::fromString($state->correlationId()),
            reason: 'Payment timeout',
            actorId: CustomerId::fromString(SystemActor::ID),
        ));
    }

    private function compensatePayment(OrderSaga $state): void
    {
        $state->transitionTo(OrderSagaStatus::Compensating);
        $this->sagaRepository->save($state);

        $this->commandBus->dispatch(new RefundCustomer(
            orderId: $state->correlationId(),
            customerId: $state->context()['customerId'],
            transactionId: $state->context()['transactionId'],
            amountCents: $state->context()['amountCents'],
            reason: 'Timeout: stock reservation not received',
        ));

        // CancelOrder is not sent here. The order is cancelled by
        // onRefundSucceeded only after the refund is confirmed (see section 14.09).
    }
}
:::
:::

The timeout is scheduled in the Process Manager on every transition to a state in which the saga
is waiting for something. Not just once at the start of the process: if only the first step were watched,
a saga stuck in the `AwaitingStockReservation` state would never alert anyone.
For this, Messenger offers `DelayStamp`, which holds a message in the transport for the given
time and only then delivers it to a worker:

:::callout{type="pattern"}
### PHP: scheduling the timeout check in OrderProcessManager {#delay-stamp-heading}

:::code{language="php" filename="snippet.php"}
use Symfony\Component\Messenger\Stamp\DelayStamp;

/** Waiting time for each state in which the saga expects a response (in seconds). */
private const TIMEOUTS = [
    'awaiting_payment' => 300,
    'awaiting_stock_reservation' => 30,
];

private function scheduleTimeout(string $orderId, OrderSagaStatus $status): void
{
    $seconds = self::TIMEOUTS[$status->value] ?? null;

    if ($seconds === null) {
        return;
    }

    // DelayStamp works only on an asynchronous transport. If
    // CheckSagaTimeout is missing from the messenger.yaml routing, the watchdog is processed
    // immediately, and the delay is silently dropped – the check then runs before
    // the response could even have arrived.
    $this->commandBus->dispatch(
        new CheckSagaTimeout(
            orderId: $orderId,
            expectedStatus: $status->value,
        ),
        [new DelayStamp($seconds * 1000)],
    );
}

private function onOrderPlaced(OrderPlacedIntegrationEvent $event): void
{
    // ... (creating the OrderSaga and dispatching ChargeCustomer - see section 14.05)

    $this->scheduleTimeout($event->orderId, OrderSagaStatus::AwaitingPayment);
}
:::
:::

The full listing of `OrderProcessManager` in [14.05](#process-manager-heading) does not have this method;
it is an add-on. Without it, the saga runs without watchdogs; with it, it also sends out `CheckSagaTimeout`,
which is why the unit test in 14.12 filters it out with the `steps()` method.

A `scheduleTimeout()` call belongs in every method that moves the saga into a waiting
state. The `onPaymentSucceeded()` method thus schedules a check for
`AwaitingStockReservation`. Checks scheduled for a state the saga has meanwhile
left are discarded by the handler at its very first condition. That is why scheduling is never cancelled anywhere.

The `AwaitingShipment` state is missing from the constant on purpose. Stock reservation is the pivot
transaction in this process (see [When compensation fails](#selhani-kompenzace)), so past it
there is no more compensation, and elapsed time should trigger not a compensation but an escalation
to an operator. That is handled by the stuck saga detection from [section 14.11](#monitoring).

:::callout{type="note"}
### Configurable timeouts {#configurable-timeouts-heading}

Each saga step may need a different timeout. A payment gateway typically needs
**5 minutes** (the customer is entering card details). A stock reservation should
complete within **30 seconds** (an internal synchronous operation). Confirming
a shipment can take as long as **24 hours** (it depends on an external carrier).
Timeouts therefore belong in configuration, typically as parameters in
`services.yaml`, so they can be adjusted without changing code. The constant in the example above is
a shortcut for readability. Changing a value does not affect sagas that are already running:
their scheduled checks carry the original time, and the new configuration does not overwrite them retroactively.
:::

:::callout{type="warn"}
### Transport requirements {#delay-stamp-warning-heading}

`DelayStamp` requires an asynchronous transport that supports delayed
message delivery. The **Doctrine transport** handles the delay with the
`available_at` column. The **AMQP transport** (RabbitMQ) supports it natively:
Symfony creates an auxiliary queue with a message TTL and a dead-letter exchange, through
which the message returns to the target queue once it expires. The
`rabbitmq-delayed-message-exchange` plugin is not needed. The synchronous transport
(`sync://`) ignores `DelayStamp` and delivers the message immediately.
:::

## 14.09 Compensation strategies in practice {#kompenzacni-strategie}

There are two basic strategies for a failed saga step. The choice depends on whether the
error is transient (a network outage, temporary unavailability of a service) or permanent
(insufficient funds in the account, goods sold out).

### Forward recovery (retry) {#forward-recovery}

For **transient errors**, a retry is enough, meaning a new attempt at the same step.
The name has a catch: for Garcia-Molina and Salem, forward recovery means
a restart from a save-point without compensations, which is something else. The book uses the term
in its present-day, narrower sense. Symfony Messenger offers a built-in retry strategy
with exponential backoff, configured in
[section 14.07](#messenger-implementace). The worker automatically retries failed
messages according to the `max_retries`, `delay`, and `multiplier` settings.

### Backward recovery (compensation) {#backward-recovery}

For **permanent errors** (failures with a domain cause), compensation takes over:
returning the system to a consistent state through compensating actions in
the **reverse order** of the completed steps. Compensation is
**semantic**, not technical: instead of `DELETE FROM payments`, a new
domain command, `RefundCustomer`, is sent, which creates a new transaction (a refund). Every compensating
action is a full-fledged domain operation with its own rules and events.

:::diagram{fig="14.9-A" title="Compensation flow – rolling back a saga in reverse order" src="images/diagrams/8_sagas/compensation_flow.svg"}
:::

:::callout{type="pattern"}
### PHP: compensation logic in reverse step order {#compensate-method-heading}

:::code{language="php" filename="snippet.php"}
/**
 * Compensation: reverses the completed steps in reverse order.
 * The full listing in 14.05 contains a similar loop directly in onOrderCancelled().
 * The stock_reserved branch serves only an external cancellation: past the pivot
 * (the stock reservation), a step failure triggers no compensation, only a retry.
 */
private function compensate(OrderSaga $state): void
{
    $completedSteps = $state->context()['completedSteps'] ?? [];

    // shipment_created is not in the list: once the shipment is created, the saga has already ended.
    foreach (array_reverse($completedSteps) as $step) {
        match ($step) {
            'stock_reserved' => $this->commandBus->dispatch(
                new ReleaseStock(orderId: $state->correlationId()),
            ),
            'payment_charged' => $this->commandBus->dispatch(
                new RefundCustomer(
                    orderId: $state->correlationId(),
                    customerId: $state->context()['customerId'],
                    transactionId: $state->context()['transactionId'],
                    amountCents: $state->context()['amountCents'],
                    reason: 'Order saga compensation',
                ),
            ),
            default => null,
        };
    }

    // The saga stays in the Compensating state. It moves to the terminal Failed
    // only after the compensation is confirmed (see the next subsection).
    // Several concurrent compensations require tracking which ones are still pending.
    $state->transitionTo(OrderSagaStatus::Compensating);
    $this->sagaRepository->save($state);
}
:::
:::

:::callout{type="note"}
### Idempotence of compensation handlers {#idempotent-compensation-heading}

The rule from [14.02](#idempotence-warning-heading) applies to every compensation handler:
a message can arrive more than once (at-least-once delivery). That is why `RefundCustomerHandler`
checks, before creating a refund, whether a refund for the given order already exists.
:::

### When compensation fails {#selhani-kompenzace}

The `onStockReservationFailed` method from [section 14.05](#orchestrace) dispatches
`RefundCustomer` and moves the saga to the `Compensating` state. The saga stays there, because
the refund is an asynchronous command: it may move to the terminal `Failed` only after
the `RefundSucceeded` confirmation arrives. Moving to `Failed` right after the dispatch
would close the saga before the refund happened; if the refund failed, nobody would go looking for
the customer's money. The state “compensation sent, waiting for confirmation”
is referred to as *compensation pending*.

:::callout{type="pattern"}
### PHP: confirming compensation in OrderProcessManager {#refund-confirmation-heading}

:::code{language="php" filename="src/Ordering/Application/Saga/OrderProcessManager.php (reminder – both methods are part of the full listing in 14.05)"}
// A reminder, not an add-on: the full OrderProcessManager listing in section 14.05
// already contains both methods, including the branches in __invoke and the event routing.
private function onRefundSucceeded(RefundSucceeded $event): void
{
    $state = $this->sagaRepository->findByCorrelationId($event->orderId);

    if ($state === null || $state->status()->isTerminal()) {
        return;
    }

    $state->transitionTo(OrderSagaStatus::Failed); // only now is the saga closed
    $this->sagaRepository->save($state);

    // The lock is released by CancelOrderHandler: the command arrives under the system
    // identity. Order::cancel() is idempotent, so it does not matter if the customer
    // has already cancelled the order and the refund was only a compensation.
    $this->commandBus->dispatch(new CancelOrder(
        orderId: OrderId::fromString($event->orderId),
        reason: 'Order process failed, payment refunded',
        actorId: CustomerId::fromString(SystemActor::ID),
    ));
}

private function onRefundFailed(RefundFailed $event): void
{
    // Control reaches this point only after Messenger has exhausted
    // the retry strategy with backoff (see section 14.07).
    $state = $this->sagaRepository->findByCorrelationId($event->orderId);

    if ($state === null || $state->status()->isTerminal()) {
        return;
    }

    $state->updateContext('manualInterventionReason', $event->failureReason);
    $this->sagaRepository->save($state);

    // Alert (PagerDuty, Slack) + adding it to the manual intervention queue.
    // The saga stays in Compensating until an operator closes it.
}
:::
:::

Richardson (Microservices Patterns, 2018, ch. 4) divides saga steps into three groups:

- **Compensatable transactions** – steps before the pivot; each has a defined
  compensation (`ChargeCustomer` ↔ `RefundCustomer`).
- **Pivot transaction** – the decision point. Once it commits, the saga no longer backs out
  and runs forward to the end. In this process, the pivot is the stock reservation.
- **Retriable transactions** – steps after the pivot (`CreateShipment`,
  `ShipOrder`). They have no compensation, must not fail for domain reasons,
  and are retried until they succeed.

The classification describes the failure of a step inside the saga. An order cancellation from outside is a different
scenario, which is why `CancelShipment` appears in the table of compensations in [section 14.02](#kompenzacni-transakce).
If the cancellation arrives before Shipping announces the shipment, the saga is already in the
`Compensating` state, and `onShipmentCreated()` cancels the resulting shipment. Once the shipment is created, the saga
ends in `Completed`, and cancelling an order that has already shipped is a return of goods (a withdrawal from the contract), not a compensation.

Compensations themselves belong in the third category. `RefundCustomer` has no
domain reason to fail – money the system has taken, it must be able to give back. A failure
is always technical: an unavailable payment gateway, a timeout, a network error. The strategy
follows from that: a retry with exponential backoff (`retry_strategy` from
[section 14.07](#messenger-implementace)); once the attempts are exhausted, the message ends up in the
failure transport, the system sends an alert, and the order goes to the manual intervention
queue. A saga hanging in `Compensating` is also caught by the stuck saga detection from
[section 14.11](#monitoring).

More on the Dead Letter Queue, retry strategies, and error handling in Messenger
is in the [Error handling and the dead letter queue](/cqrs#error-handling) section of the CQRS chapter.

## 14.10 Parallel steps {#paralelni-kroky}

So far, the steps have run serially, one after another. Some of them, however, do not depend on each other and can
run **at the same time**: after a successful payment, the system can both **reserve the goods in stock**
and **generate an invoice**. The result of one operation does not affect the other, so parallel
processing shortens the total duration of the saga.

The saga sends both commands at once and moves to the `AwaitingStockAndInvoice` state.
In its context, it keeps two flags (`stockReserved` and `invoiceCreated`). Only when
both are set does it continue with the next step, creating the shipment. This pattern is called
a **synchronization barrier**. The `AwaitingStockAndInvoice` state
is not yet in the `OrderSagaStatus` enum from [section 14.05](#orchestrace); the parallel variant
adds it to the enum.

:::callout{type="pattern"}
### PHP: parallel step processing with a synchronization barrier {#parallel-steps-heading}

:::code{language="php" filename="snippet.php"}
private function onPaymentSucceeded(PaymentSucceeded $event): void
{
    $state = $this->sagaRepository->findByCorrelationId($event->orderId);

    if ($state === null || $state->status()->isTerminal()) {
        return;
    }

    $state->transitionTo(OrderSagaStatus::AwaitingStockAndInvoice);
    $state->updateContext('transactionId', $event->transactionId);
    $state->updateContext('completedSteps', [
        ...$state->context()['completedSteps'] ?? [],
        'payment_charged',
    ]);
    $state->updateContext('stockReserved', false);
    $state->updateContext('invoiceCreated', false);
    $this->sagaRepository->save($state);

    $this->commandBus->dispatch(new MarkOrderPaid(orderId: $event->orderId));
    $this->commandBus->dispatch(new ReserveStock(orderId: $event->orderId));
    $this->commandBus->dispatch(new CreateInvoice(orderId: $event->orderId));
}

private function onStockReserved(StockReserved $event): void
{
    $state = $this->sagaRepository->findByCorrelationId($event->orderId);

    if ($state === null || $state->status()->isTerminal()) {
        return;
    }

    $state->updateContext('stockReserved', true);
    $state->updateContext('completedSteps', [
        ...$state->context()['completedSteps'] ?? [],
        'stock_reserved',
    ]);
    $this->sagaRepository->save($state);

    $this->proceedIfParallelStepsCompleted($state);
}

private function onInvoiceCreated(InvoiceCreated $event): void
{
    $state = $this->sagaRepository->findByCorrelationId($event->orderId);

    if ($state === null || $state->status()->isTerminal()) {
        return;
    }

    $state->updateContext('invoiceCreated', true);
    $state->updateContext('completedSteps', [
        ...$state->context()['completedSteps'] ?? [],
        'invoice_created',
    ]);
    $this->sagaRepository->save($state);

    $this->proceedIfParallelStepsCompleted($state);
}

private function proceedIfParallelStepsCompleted(OrderSaga $state): void
{
    if ($state->context()['stockReserved'] && $state->context()['invoiceCreated']) {
        $state->transitionTo(OrderSagaStatus::AwaitingShipment);
        $this->sagaRepository->save($state);

        $this->commandBus->dispatch(new CreateShipment(
            orderId: $state->correlationId(),
        ));
    }
}
:::
:::

:::callout{type="warn"}
### Compensating parallel steps {#parallel-compensation-heading}

Parallel steps make compensation more complex. When the stock reservation succeeds but
invoice generation fails, the stock has to be released, even though the reservation itself went
through correctly. The `completedSteps` array from the [previous section](#kompenzacni-strategie) ensures
that only what actually happened is compensated.

The timing is trickier, though. The other branch may still be running at the moment of compensation,
and compensating the first branch pulls the rug out from under an assumption it relies on. The original
paper on sagas touches on a related phenomenon in parallel sagas with fork and join operations.
The savepoint of a branch that builds on a compensated transaction loses its validity. Citing
older literature, the authors call this cascading rollbacks. Their mechanism, however, does not order
compensations by the data dependencies between the branches.
A safer approach: wait until both branches reach the barrier, and only then decide
on compensation. The saga therefore has to distinguish “the step failed” from “the step has not responded yet.”
Two booleans in the context are not enough for that; each branch needs three states.
:::

:::callout{type="note"}
### Optimistic locking {#optimistic-locking-parallel-heading}

With parallel steps, `StockReserved` and `InvoiceCreated` can arrive almost
simultaneously, and both handlers try to update the same `OrderSaga` record. Data loss
(a lost update) is prevented by **optimistic locking**: the `version` column from
[section 14.06](#perzistence-stavu). If another write has changed the version in the meantime, Doctrine
throws `OptimisticLockException`, and Messenger retries the message automatically.
:::

## 14.11 Monitoring and observability {#monitoring}

Without monitoring, a message gets lost in the queue, the saga's state freezes, and nobody notices
anything until a customer complains. Operations therefore needs to know which
saga instances are running right now, which have got stuck, and which have failed. Two tools provide
this visibility: correlation IDs for tracing and stuck saga detection.

### Correlation ID {#korelacni-id-heading}

Every message in one saga carries the same **business correlation key**, here
`orderId`. It makes it possible to filter all messages for a specific order in the log
and follow the whole course of the process from start to finish.
A technical [correlation ID](/glosar#term-korelacni-id) has a different scope. It is created
with a request or a triggering message and passes into the messages derived from them.
The `orderId` key, by contrast, ties together the whole saga instance, including scheduled
timeouts and manual interventions.

Technically, correlation is handled with a custom stamp (e.g., `CorrelationIdStamp`)
that the saga attaches to the envelope on dispatch; the logging middleware reads it
from the stamp instead of relying on a specific field of the message. The envelope thus carries
the correlation even for messages that have no `orderId`.

### Detecting stuck sagas {#detekce-zaseklych-heading}

Even with the best design, a message occasionally gets lost, a worker crashes, or an external service
stops responding. That is why a **cron/scheduled command** is needed that
regularly checks whether any saga has stayed in an intermediate state for too long:

:::callout{type="pattern"}
### Symfony Console command for detecting stuck sagas {#check-stale-sagas-heading}

:::code{language="php" filename="src/Ordering/Infrastructure/Command/CheckStaleSagasCommand.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Command;

use App\Ordering\Application\Saga\OrderSaga;
use App\Ordering\Application\Saga\OrderSagaRepository;
use App\Ordering\Application\Saga\OrderSagaStatus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:saga:check-stale', description: 'Finds sagas that have stayed in an intermediate state longer than their state allows')]
final class CheckStaleSagasCommand extends Command
{
    public function __construct(
        private readonly OrderSagaRepository $sagaRepository,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $now = new \DateTimeImmutable();

        // The repository returns candidates based on the shortest threshold; the exact
        // threshold is then determined by the saga's state.
        $staleSagas = array_values(array_filter(
            $this->sagaRepository->findStale($now->modify('-5 minutes')),
            fn (OrderSaga $saga): bool => $saga->updatedAt()
                < $now->modify('-' . $this->maxIdle($saga->status())),
        ));

        if (count($staleSagas) === 0) {
            $io->success('No stuck sagas.');
            return Command::SUCCESS;
        }

        $io->warning(sprintf('Found %d stuck sagas:', count($staleSagas)));

        foreach ($staleSagas as $saga) {
            $io->writeln(sprintf(
                '  [%s] %s - state: %s, last activity: %s',
                $saga->correlationId(),
                'order_process',
                $saga->status()->value,
                $saga->updatedAt()->format('Y-m-d H:i:s'),
            ));
        }

        return Command::FAILURE;
    }

    /**
     * Threshold = the step timeout from 14.08 plus a margin. One threshold for all
     * states is not enough: a shipment may wait for the carrier all day, a stock
     * reservation only seconds. A saga still stuck after the threshold means that
     * the scheduled CheckSagaTimeout failed as well.
     */
    private function maxIdle(OrderSagaStatus $status): string
    {
        return match ($status) {
            OrderSagaStatus::AwaitingStockReservation => '5 minutes',
            OrderSagaStatus::AwaitingPayment => '15 minutes',
            OrderSagaStatus::AwaitingShipment => '26 hours',
            default => '30 minutes', // Compensating
        };
    }
}
:::
:::

:::callout{type="note"}
### Integration with alerting {#alerting-heading}

In production, stuck saga detection is connected to alerting. **Prometheus** collects
metrics (the number of active sagas, average completion time), **Grafana** draws
dashboards, and **PagerDuty** or a similar tool escalates critical situations. The `app:saga:check-stale` command can run as
a Kubernetes CronJob or a Symfony Scheduler task.
:::

Details on implementing middleware in Symfony Messenger are in the
[Middleware in CQRS](/cqrs#middleware) section of the CQRS chapter.

## 14.12 Testing sagas {#testovani}

A bug in the transition logic or in the compensations shows up only in production:
a captured payment without delivered goods, duplicated shipments, and the like. Saga tests
center on unit tests of the state machine; integration tests with Doctrine and testing
asynchronous flows through Messenger are covered in the
[Testing DDD](/testovani-ddd) chapter.

### Unit tests of the state machine {#unit-testy-heading}

The most important level: a unit test verifies the Process Manager itself, without infrastructure.
The message bus is replaced by a spy that records the dispatched commands, and the database by an in-memory
repository:

:::callout{type="pattern"}
### PHPUnit saga test {#saga-unit-test-heading}

:::code{language="php" filename="tests/Ordering/Application/Saga/OrderProcessManagerTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Ordering\Application\Saga;

use App\Ordering\Application\Saga\OrderProcessManager;
use App\Ordering\Application\Saga\OrderSagaStatus;
use App\Ordering\Application\Saga\OrderSagaRepository;
use App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent;
use App\Payment\Application\Command\ChargeCustomer;
use App\Payment\Domain\Event\PaymentFailed;
use App\Payment\Domain\Event\PaymentSucceeded;
use App\Warehouse\Application\Command\ReserveStock;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;
use App\Ordering\Application\Command\MarkOrderPaid;
use App\Ordering\Application\Command\CheckSagaTimeout;
use App\Ordering\Application\Command\CancelOrder;
use App\Ordering\Application\Command\ReleaseOrderLock;

final class OrderProcessManagerTest extends TestCase
{
    // The identifiers are UUIDs – OrderId and CustomerId accept no other value.
    private const ORDER_ID    = '01a07424-28ff-7c31-9d40-6f2a1c8e5b03';
    private const CUSTOMER_ID = '01a07424-28ff-7c31-9d40-6f2a1c8e5b04';

    private MessageBusInterface $commandBus;
    private OrderSagaRepository $repository;
    private OrderProcessManager $saga;
    /** @var list<object> */
    private array $dispatchedCommands = [];

    protected function setUp(): void
    {
        $this->dispatchedCommands = [];

        // The spy writes by reference directly into $this->dispatchedCommands,
        // so the test sees the dispatched commands without an extra getter.
        $this->commandBus = new class($this->dispatchedCommands) implements MessageBusInterface {
            /** @var list<object> */
            private array $commands;

            /** @param list<object> $commands */
            public function __construct(array &$commands)
            {
                $this->commands = &$commands;
            }

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $this->commands[] = $message;
                return new Envelope($message);
            }
        };

        $this->repository = new InMemoryOrderSagaRepository();
        $this->saga = new OrderProcessManager(
            $this->commandBus,
            $this->repository,
            $this->createStub(ManagerRegistry::class),
        );
    }

    /**
     * Besides commands, the saga also sends out its own delayed watchdogs. The tests care
     * only about the process steps; otherwise the counts would drift with every added timeout.
     *
     * @return list<object>
     */
    private function steps(): array
    {
        return array_values(array_filter(
            $this->dispatchedCommands,
            static fn (object $c): bool => !$c instanceof CheckSagaTimeout,
        ));
    }

    /** A shortcut – the integration event has six fields; the tests vary three of them. */
    private function orderPlaced(
        string $orderId = self::ORDER_ID,
        string $customerId = self::CUSTOMER_ID,
        int $totalAmountCents = 10000,
    ): OrderPlacedIntegrationEvent {
        return new OrderPlacedIntegrationEvent(
            eventId: Uuid::v7(),
            orderId: $orderId,
            customerId: $customerId,
            items: [],
            totalAmountCents: $totalAmountCents,
            occurredAt: new \DateTimeImmutable(),
        );
    }

    public function testOrderPlacedInitiatesPayment(): void
    {
        ($this->saga)($this->orderPlaced(
            orderId: self::ORDER_ID,
            customerId: self::CUSTOMER_ID,
            totalAmountCents: 10000,
        ));

        self::assertCount(1, $this->steps());
        self::assertInstanceOf(ChargeCustomer::class, $this->steps()[0]);
        self::assertSame(self::ORDER_ID, $this->steps()[0]->orderId);

        $state = $this->repository->findByCorrelationId(self::ORDER_ID);
        self::assertNotNull($state);
        self::assertSame(OrderSagaStatus::AwaitingPayment, $state->status());
    }

    public function testPaymentSucceededReservesStock(): void
    {
        ($this->saga)($this->orderPlaced());
        $this->dispatchedCommands = [];

        ($this->saga)(new PaymentSucceeded(eventId: Uuid::v7(), orderId: self::ORDER_ID));

        // onPaymentSucceeded dispatches two steps: MarkOrderPaid and ReserveStock.
        // The tests do not want to count the timeout the saga adds to them.
        self::assertCount(2, $this->steps());
        self::assertInstanceOf(MarkOrderPaid::class, $this->steps()[0]);
        self::assertInstanceOf(ReserveStock::class, $this->steps()[1]);

        $state = $this->repository->findByCorrelationId(self::ORDER_ID);
        self::assertNotNull($state);
        self::assertSame(OrderSagaStatus::AwaitingStockReservation, $state->status());
    }

    public function testPaymentFailedCancelsOrder(): void
    {
        ($this->saga)($this->orderPlaced());
        $this->dispatchedCommands = [];

        ($this->saga)(new PaymentFailed(
            eventId: Uuid::v7(),
            orderId: self::ORDER_ID,
            failureReason: 'Insufficient funds',
        ));

        // finish() releases the lock first, then the saga sends the cancellation.
        self::assertCount(2, $this->steps());
        self::assertInstanceOf(ReleaseOrderLock::class, $this->steps()[0]);
        self::assertInstanceOf(CancelOrder::class, $this->steps()[1]);

        $state = $this->repository->findByCorrelationId(self::ORDER_ID);
        self::assertNotNull($state);
        self::assertSame(OrderSagaStatus::Failed, $state->status());
    }

    public function testLateEventDoesNotReviveFinishedSaga(): void
    {
        ($this->saga)($this->orderPlaced());
        ($this->saga)(new PaymentFailed(
            eventId: Uuid::v7(),
            orderId: self::ORDER_ID,
            failureReason: 'Insufficient funds',
        ));
        $this->dispatchedCommands = [];

        // The payment arrives only after the saga has ended in Failed. Without the guard,
        // it would switch the saga back and send MarkOrderPaid to a cancelled order.
        ($this->saga)(new PaymentSucceeded(eventId: Uuid::v7(), orderId: self::ORDER_ID));

        self::assertSame([], $this->steps());
        $state = $this->repository->findByCorrelationId(self::ORDER_ID);
        self::assertNotNull($state);
        self::assertSame(OrderSagaStatus::Failed, $state->status());
    }
}
:::
:::

:::callout{type="note"}
### InMemoryOrderSagaRepository {#in-memory-repo-heading}

A test in-memory implementation of the repository that replaces Doctrine in tests:

:::code{language="php" filename="tests/Ordering/Application/Saga/InMemoryOrderSagaRepository.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Ordering\Application\Saga;

use App\Ordering\Application\Saga\OrderSaga;
use App\Ordering\Application\Saga\OrderSagaRepository;

final class InMemoryOrderSagaRepository implements OrderSagaRepository
{
    /** @var array<string, OrderSaga> */
    private array $states = [];

    public function save(OrderSaga $state): void
    {
        $this->states[$state->correlationId()] = $state;
    }

    public function findByCorrelationId(string $correlationId): ?OrderSaga
    {
        return $this->states[$correlationId] ?? null;
    }

    /** @return list<OrderSaga> */
    public function findStale(\DateTimeImmutable $olderThan): array
    {
        return array_values(array_filter(
            $this->states,
            fn (OrderSaga $s): bool => !$s->isTerminated() && $s->updatedAt() < $olderThan,
        ));
    }
}
:::
:::

More patterns for testing domain logic, aggregates, and event handlers are in the
[Testing DDD](/testovani-ddd) chapter.

:::faq{}
- question: What is the difference between a saga and a Process Manager?
  answer: 'In this book, a saga is the general term for a long-running transaction across several services, split into a series of local transactions linked by compensations. A Process Manager is an orchestrating component with its own state that drives such a saga: it sends commands and reacts to incoming events. The two axes (saga/Process Manager vs. choreography/orchestration) are orthogonal – a saga can be choreographed or orchestrated, while a Process Manager is always an orchestrator. This is, however, one of three conventions that coexist in the literature, so with an outside source it pays to check which one it uses. Analysis in the <a href="#terminologicka-konvence">Which convention the book uses section</a>.'
- question: Choreography or orchestration – when to choose which?
  answer: 'Choreography, where services react to events published by others, suits short processes with a known linear sequence of steps, where the coupling between services is loose and global state is not critical. Orchestration through a Process Manager fits better where the sequence is not known in advance, where the process branches, or where time limits and a central overview of the run state are needed. The commonly cited “two to three steps” threshold is a heuristic, not a rule. Decision criteria in the <a href="#limity-choreografie">Limits of choreography section</a>.'
- question: How do I implement compensating transactions in Symfony?
  answer: 'A compensation is a separate operation or command handler that semantically reverses the effect of a previously completed step – for example, <code>RefundCustomer</code> as the counterpart of <code>ChargeCustomer</code>. In a saga built on Messenger, compensation is triggered when an incoming event signals the failure of one of the later steps. Compensating commands must be idempotent and tolerate the situation where the compensated step never happened. Not every operation can be technically reversed, so sometimes the compensation takes a different form. A practical example in the <a href="#kompenzacni-strategie">Compensation strategies in practice section</a>.'
- question: How do I make a saga idempotent when events are delivered more than once?
  answer: 'Messenger can deliver the same message more than once, whether a worker fails or the message is repackaged onto a retry queue. The handler therefore has to ignore repeated processing safely. There are two standard solutions: the event identifier (not the transport ID of the message) stored among the processed IDs, or a saga state machine that checks at every step whether it is already in the “completed” state. Both techniques prevent duplicate publishing of commands as well as duplicate compensations. A detailed analysis in the <a href="#idempotent-saga-transitions-heading">Pattern: idempotent state transitions + UNIQUE constraint section</a>.'
- question: Should a saga be served through the Command Bus or the Event Bus?
  answer: 'Both, with clearly divided roles. Events on the Event Bus trigger the saga''s reactions – they report that something happened, and the saga follows up on them. Commands on the Command Bus are issued by the saga itself to drive the next steps. The typical loop looks like this: incoming event → Process Manager → outgoing command → handler → new event. The roles are not interchangeable: an event commands nothing, and a command announces nothing. See the <a href="#messenger-implementace">Implementation in Symfony Messenger section</a>.'
:::
