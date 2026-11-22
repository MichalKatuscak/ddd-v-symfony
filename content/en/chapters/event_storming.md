---
route: event_storming
path: /en/event-storming
title: Event Storming and Domain Storytelling
page_title: "Event Storming and Domain Storytelling: Workshop Guide | DDD Symfony"
meta_description: "How to prepare, run, and evaluate an Event Storming or Domain Storytelling workshop. You walk out with Bounded Contexts, events, and the first aggregate candidates."
meta_keywords: "Event Storming, Domain Storytelling, Alberto Brandolini, Stefan Hofer, Henning Schwentner, Domain Discovery, DDD workshop, Big Picture, Process Level, Design Level, Pivotal Event, Hot Spot, Bounded Context"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-09-28
breadcrumb_name: Event Storming
schema_type: TechArticle
schema_headline: "Event Storming and Domain Storytelling – Workshops for Discovering the Domain"
chapter_number: "04"
category: Foundations
deck: "Alberto Brandolini's Event Storming and Stefan Hofer and Henning Schwentner's Domain Storytelling. Two workshop techniques that bring developers and domain experts to a shared model before the first line of code is written."
reading_time: 39
difficulty: 2
github_examples: null
---

DDD does not start with code. It starts in a room where the people who write the code sit across from the people who run the domain. Alberto Brandolini's **Event Storming** (2013) and Stefan Hofer and Henning Schwentner's **Domain Storytelling** (2016) are two techniques for spending a few hours to a full day in such a room and leaving with something you can open in the IDE tomorrow. Both bring unspoken domain knowledge to the surface, each by a different route. They differ in when they fit and how they are run.

## 04.01 Why a workshop, why not reading the documentation {#proc-workshop}

A development team about to start a new project or rewrite an existing one usually responds with *“give us a specification and we'll build it.”* A usable specification, however, typically does not exist. What exists are three-year-old wiki pages, email threads, an issue tracker with 1,800 tickets, and four people who “know how it works.” None of these sources is authoritative. Each captures the domain from a different angle and at a different time, and they often contradict each other.

That is fine. The domain lives in the heads of domain experts as a *knowledge network*, and it cannot be read like a book. When the sales director and the head of logistics disagree on what a “shipped order” means, that is a signal: there are two perspectives, and therefore probably two [Bounded Contexts](/zakladni-koncepty#bounded-contexts). In a workshop, such contradictions **show up immediately** and get resolved together. A wiki never shows them, because it always captures the view of whoever wrote it.

In *Domain-Driven Design* (2003), Eric Evans builds [Ubiquitous Language](/co-je-ddd#ubiquitous-language-v-praxi) on spoken language: the model is refined by the team talking about it out loud, and documents only supplement speech and code. Brandolini, Hofer, and Schwentner add a practical method on top: a concrete notation, a schedule, and roles in the room.

:::callout{type="note"}
### What a workshop gives you that documentation never will {#why-workshop-heading}

- **Contradictions in real time.** When two experts say the same thing differently, everyone sees it, and it gets resolved on the spot.
- **A vocabulary people created themselves.** The code can then use exactly those terms.
- **Shared memory.** The team remembers “when we were working through Stripe, someone said refunds are asynchronous.” A wiki page gets forgotten.
- **Hot Spots.** Places the domain has not resolved. Documentation does not reveal them, because it is always written as “finished.”
:::

## 04.02 Event Storming – what it is and what it does {#event-storming-co}

**Event Storming** was introduced by the Italian consultant Alberto Brandolini in 2013. Participants stick **orange sticky notes with domain events in the past tense** on a long wall (or a Miro/Mural board). Gradually they form a timeline of what happens in the domain. As the timeline grows, more colors join: blue for Commands, yellow for Actors, pink for Hot Spots.

The technique grew out of a practical need. In 2012, Brandolini presented it at Italian Agile Day as an *event-based modelling workshop*, a shortcut instead of drawing a precise UML diagram. It got the name *EventStorming* only in the summer of 2013, after experiments in Belgium and Poland; the first blog post came out in November of that year. The original purpose was tactical: quickly finding aggregate and context boundaries. Strategic use came later. In the talk *50.000 Orange Stickies Later* (2017), the author sums up that path himself: a substitute for a diagram became a learning tool and eventually a platform for collaborative modeling from business to implementation.

Today the technique exists in three formats. The canonical names come from the eventstorming.com website and from Brandolini's company Avanscoperta; for the second and third, the community has settled on the shorter names *Process Level* and *Design Level*.

1. **Big Picture Event Storming** – the strategic level. The question: *“What actually happens in our domain?”* The goal is to discover Bounded Contexts and the main processes. Brandolini plans it as a **full-day** format for 15–30 people, typically 25–30; 2–4 hours is this book's shortened variant for a smaller domain.
2. **Process Modelling Event Storming** (in the community, *Process Level*) – the operational level. The question: *“How exactly does one chosen process run?”* The goal is to describe one Bounded Context in more detail, including Commands, Actors, Policies, and external systems. It introduces a stricter notation grammar but does not enter software design. Duration 4–8 h.
3. **Software Design Event Storming** (in the community, *Design Level*) – the tactical level. The question: *“How does this part of the model translate into classes?”* The goal is candidates for [aggregates](/zakladni-koncepty#aggregates), invariants, and a first API design. Duration 2–6 h, typically for one BC.

In *Domain-Driven Design Distilled* (Addison-Wesley, 2016, ch. 7), Vaughn Vernon lists Event Storming among the tools that speed up learning and the path to a working domain model. He does not get to it until the last chapter, after aggregates and domain events. It is this book, not Vernon, that puts it at the start of the work.

:::diagram{fig="04.2-A" title="Three levels of Event Storming – from strategic overview to tactical design" src="images/diagrams/17_event_storming/big_picture_levels.svg"}
:::

## 04.03 Notation – colors and shapes {#notace}

Brandolini describes the color palette in his book *Introducing EventStorming*. It has been published on Leanpub incrementally since 2013 and is still not finished: at the time of writing, Leanpub lists 70% of the content and a last update from August 2021. The most complete publicly available legend is therefore maintained by ddd-crew in the *EventStorming Glossary & Cheat Sheet*. Within one workshop, each color has a single meaning. Whoever starts improvising loses the ability to “read” someone else's map quickly.

| Color and shape | Element | Format | Example | Meaning |
|---|---|---|---|---|
| **Orange** sticky | Domain Event | all | `OrderPlaced` | Something that happened in the domain. **Always in the past tense.** |
| **Blue** sticky | Command / Action | Process Modelling and up | `PlaceOrder` | An intent that leads to an event. Imperative. With stakeholders, the word *Action* works better. |
| Small **yellow** sticky | Actor / Agent | all | `Customer`, `Cashier` | Who initiates the command. A person, a role, a team, or a whole department. |
| **Gray** sticky (canonically wide pink) | External System | all | `Stripe`, `SendGrid` | A system outside our domain that we communicate with. A shared Excel file belongs here too. |
| **Pink**, rotated into a diamond | Hot Spot | all | “What if the payment fails?” | A question, a controversy, an unresolved spot. **Not discussed** right away, only recorded. The rotation is part of the notation. |
| **Green** sticky | Opportunity | Big Picture | “Refunds could be self-service” | The positive counterpart of a hot spot: a place where you see an opportunity. |
| Small **red / green** | Value | Big Picture | “−2 days of waiting” | Negative or positive value of a step for the customer. |
| Larger **lilac** sticky | Policy / Reactive logic | Process Modelling | “When OrderPlaced ⇒ send confirmation” | A reactive rule: “whenever X happens, do Y.” |
| **Green** sticky | Query Model / Read Model | Process Modelling | “Order detail page” | The projection on which the actor bases the decision to issue a command. |
| Large **yellow** sticky | Constraint (formerly Aggregate) | Software Design | `Order` | A consistency boundary and the rule that must hold inside it. |
| **Purple** sticky / line | Bounded Context | Big Picture | “Ordering BC” | A boundary between models. Canonically drawn with tape or a line, not stuck on. |

Color conventions differ between facilitators. In his book, Brandolini marks hot spots in purple;
the table above uses pink and reserves purple for context boundaries. The legend therefore goes
on the wall before the workshop, so the group argues about the domain rather than about what a color means.

Two items in the table need a comment. Green has two different meanings in two formats: Opportunity
in Big Picture and Query Model in Process Modelling. The two elements never meet in one workshop, so
there is no risk of confusion. The large yellow sticky is called **Constraint** in the ddd-crew glossary, not Aggregate. The reason
is linguistic: the word *aggregate* means nothing to a domain expert. This book sticks with the term aggregate
because the reader needs it for code; on someone else's map, the same element is called Constraint.

:::callout{type="pattern"}
### The past-tense rule {#past-tense-rule-heading}

The main language rule of Event Storming: **domain events are written in the past tense**. Write `OrderPlaced`, not `PlaceOrder`. `PaymentSucceeded`, not `ChargeCard`. `ShipmentDispatched`, not `DispatchShipment`.

The reason is not cosmetic. The past tense *linguistically forces* people to talk about what has already happened (the domain reality), not about what the team would like (an intent or a feature). The workshop then does not slide into a discussion of what a form will do and stays with how the domain really works. Brandolini devotes a separate section of his book to notation: every color and every verb tense has a fixed meaning.

When you are not sure whether a sticky is an event, a command, or a policy, read it out loud. Past tense means an event, the imperative means a command, and “when X happens, do Y” means a policy.
:::

For online workshops, Brandolini has two templates of his own on Miroverse, [Process Modelling](https://miro.com/templates/eventstorming-process-modelling/) and [Software Design](https://miro.com/miroverse/eventstorming-software-design-template/). Miro has more community templates, but their colors may not match the legend above. For an offline workshop, the same colors correspond to 3M Post-it packs (the orange is called *Vital Orange*, the pink *Power Pink*). A workshop uses up hundreds of sticky notes, so the supply has to be large.

## 04.04 Big Picture workshop – a step-by-step guide {#big-picture}

Big Picture is the first workshop a team runs with a new domain (likewise when migrating from an existing CRUD system, see the [chapter on migration](/migrace-z-crud)). The goal is not a perfect model but a **shared map** of what happens in the domain, plus 3–7 identified Bounded Contexts.

### 04.04.1 Preparation (one week ahead) {#bp-priprava}

Without preparation, the workshop does not work:

- **Room and wall.** A flat wall 6–8 m long, with no doors or furniture in the way. Brandolini requires *Unlimited Modelling Space*, a continuous surface the workshop must not run out of. The room also needs a window that opens; a group of twenty people uses up the air sooner than you expect. The online variant needs a 12,000 × 4,000 px *frame* in Miro or Mural.
- **Participants.** Primary sources give 15–30 people for Big Picture, typically 25–30; ddd-crew speaks of 10 to 30 or more for a single paper roll. A large group is not something to fix by removing people; at the wall, it breaks up on its own into clusters that work in parallel. There must be **at least 2 domain experts** (people who actually run the domain, not PMs). On the development side, 3–5 developers including the tech lead, plus one facilitator (see below). A group of around ten is easier to manage, but it is a conscious compromise: some perspectives on the domain are missing from the room.
- **Materials.** 5–10 pads of orange stickies (3M Post-it, 76×76 mm), 2 pads of pink, 2 of blue, 1 small yellow, 1 large yellow (Constraint), 1 gray, 1 green, 1 lilac (light purple), 1 dark purple. Black Sharpie markers for everyone (no ballpoint pens; their writing is unreadable from 2 m).
- **Catering.** Coffee, water, fruit, lunch. The workshop is tiring, and without food the energy drops after 90 minutes.
- **Invitation.** Participants receive a one-page agenda in advance. From it, the domain experts learn that *they will not present slides* but will “tell a story.”

### 04.04.2 Workshop procedure (shortened variant, 2–4 hours) {#bp-postup}

1. **(10 min) Brief and starting event.** In 5 minutes, the facilitator explains the rules: orange = what happened, past tense, stick it anywhere. Then the facilitator kicks off the workshop by writing the first event they know occurs in the domain, such as `OrderPlaced`, and sticking it in the middle of the wall.
2. **(20–30 min) Chaotic exploration.** Everyone gets about 15 orange stickies and writes the events that come to mind. **Stick them anywhere**, in no order. The chaos is intentional: people should recall everything, not structure it right away. The facilitator collects notes and pushes people: “and what happens next? and before that?”
3. **(30 min) Enforcing the timeline.** The facilitator starts moving events to the left (earlier) and to the right (later). A timeline emerges. Participants chime in: “no, the refund comes after the warranty claim, move it.” Duplicate events are merged, but only with the participants' agreement.
4. **(30–45 min) Pivotal Events.** The facilitator identifies *turning points*, events around which a group of others naturally clusters. In an online store, typically: `CustomerRegistered`, `OrderPlaced`, `PaymentSucceeded`, `ShipmentDispatched`, `OrderClosed`. Each is marked with a vertical line across the full height of the wall; the lines divide the timeline into sections. Typically 3–7 pivotal events.
5. **(30–45 min) Hot Spots.** Whenever a question comes up during the workshop that nobody can answer right away (“What if the customer pays twice?”), **it is not discussed**. Instead, write it on a pink sticky and place it exactly where the question arose. After 45 minutes there are usually 8–15 of them. They are the *most valuable output* of Big Picture.
6. **(20–30 min) Bounded Context boundaries.** The facilitator and the team look for places where the vocabulary changes: where *the same* term means something else, where one story ends and another begins. Mark them with purple stickies or thick purple lines. Typically 3–7 BCs.
7. **(15 min) Photos and transcription.** A wide-angle photo of the whole wall, then detailed photos section by section. Save everything in `docs/discovery/<date>/` in the repo. Online workshop: Miro export as PNG and as a board (link).

### 04.04.3 How to recognize a context boundary {#jak-poznat-hranici}

Step 6 depends on recognizing a boundary when you run into it. On the wall, four heuristics work most reliably:

- **Linguistic seams.** Same word, different meaning. For sales, an “order” is a cart with discounts; for the warehouse, a list of items to pick; for accounting, the basis for an invoice. Three definitions of one word are a strong hint that there are three contexts on the wall, not one.
- **Pivotal events.** A turning-point event changes the meaning of an entity. Before `OrderPlaced`, an order is an editable draft; after it, a commitment to the customer. An entity whose nature an event changes typically crosses a boundary: it leaves one context and enters another.
- **Department boundaries.** A cheap first estimate. Where the company hands work over (sales → warehouse → accounting), the vocabulary and the rules usually change too. They cannot be adopted blindly, though; an org chart tends to be historical rather than based on the domain.
- **Data ownership.** The question “who may change this field?” has a single answer within one context. If two teams change a product price according to two different rules, it is not one field with two editors but two concepts in two contexts.

None of the heuristics decides on its own. What you look for are places where several intersect at once. A linguistic seam at a department boundary, where the data owner also changes, is almost certainly a BC boundary. Brandolini examines the link between pivotal events and context boundaries in the essay *Discovering Bounded Contexts with EventStorming* in the collection *Domain-Driven Design: The First 15 Years* (Leanpub, 2019). The named relationships between the contexts you find are then described in the [Bounded Context and Context Mapping](/context-mapping) chapter.

### 04.04.4 What you have at the end of Big Picture {#bp-vystup}

- A timeline with 30–100 domain events.
- 3–7 identified pivotal events.
- 3–7 marked Bounded Contexts.
- 8–15 hot spots as future tickets.
- Photos / Miro export.

What you **do not** have at the end, and are not supposed to: a complete model, a database schema, a final list of classes. Big Picture is a strategic tool; tactics come later, in Software Design.

### 04.04.5 Online variant – Miro/Mural setup {#bp-online}

How much gets lost online depends on the format. Brandolini laid this out in his text *Remote EventStorming* (March 2020). Software Design tolerates online best: small scope, 90 minutes, a technical audience. Process Modelling works conditionally: half a day, 5–15 people, the team knows the format from the in-person version, and every third session is in person. On Big Picture he has a single sentence: *“Don't even try.”* He called his own attempt dysfunctional even with expert participants, because online you lose the parallel conversations at different parts of the wall, body language, and the all-day immersion. He also advises not calling remote sessions EventStorming at all, so the team does not associate the technique's name with a bad experience.

Online Big Picture is still done where domain experts sit in three cities and the alternative is not an offline workshop but no workshop at all. The following procedure is a conscious compromise with a known price:

1. **A 12,000 × 4,000 px frame.** Teams often underestimate the canvas size. A Big Picture with 50+ events needs a lot of horizontal space; otherwise the stickies of different participants start to overlap. In Miro, create a new board and set these dimensions for the first frame in the *Frame size* parameter.
2. **A prepared palette.** On the left side of the board, place 7–9 source stickies (one of each color) with a frame around them labeled “*Copy from here (Ctrl+D duplicates)*.” Participants copy stickies instead of laboriously opening the sticky picker.
3. **Voice only, cameras off.** Cameras pull attention away from the board; everyone has to look at the same canvas. Exception: the first 5 minutes of introductions and the discussion of hot spots.
4. **Breakout rooms.** In the Pivotal Events phase, split the group into 2–3 breakout rooms of 4 people. Each group works in Miro on one section of the timeline. After 20 minutes, the groups return to the main room and align their results. Without breakouts, an online workshop narrows down to one active participant and five passive observers.
5. **Breaks every 60 minutes.** Online is more tiring than offline. Schedule 10-minute breaks and do not shorten them.
6. **Asynchronous preparation.** Send participants the open Miro board with an introductory text 24 hours in advance and ask them to stick 5–10 events that come to mind *before* the workshop. The workshop then does not start at an empty wall.

### 04.04.6 When *not* to run Big Picture {#bp-when-again}

- **A mature product with a settled model.** When a team has worked in one domain for three years and has an up-to-date Context Map, a new Big Picture typically reveals nothing new. Process Modelling on a specific painful BC brings more.
- **The team is not willing to discuss.** Big Picture rests on open debate. If the team is afraid of confrontation or has a strongly hierarchical culture, that barrier has to fall first. Otherwise the workshop produces a false consensus.
- **Domain experts are in time zones with no overlap.** Big Picture has to happen all at once. When there is no 3–4-hour window in which all the key players are online, the substitute is a series of one-on-one Domain Storytelling sessions with merged outputs.

:::callout{type="warn"}
### The facilitator must be neutral {#facilitator-rule-heading}

The facilitator holds the process, not the content. Once they have a stake in the resulting model, they push it through, consciously or not. The tech lead is the most common case, but an external consultant with strong opinions does the same damage. Whom to give the role to and how to handle the situation is covered by the [anti-pattern in section 04.08](#anti-tech-lead-heading).
:::

## 04.05 Process Modelling – one BC, deeper detail {#process-level}

After Big Picture, you have 3–7 Bounded Contexts. Process Modelling always takes **one BC** and condenses it into a structure that translates in Symfony into `Command` classes, `Handler`s, and `Event`s on the message bus (covered in detail in the [CQRS](/cqrs) chapter).

### 04.05.1 What Process Modelling adds to Big Picture {#pl-co-pridava}

The events gain blue **Commands**, the intents that lead to them, and yellow **Actors**, who trigger them. Lilac stickies carry **Policies**, reactive rules of the “whenever X, do Y” kind. Gray belongs to **External Systems**, the third parties. And green **Read Models** capture the projections the actor uses to make decisions.

### 04.05.2 Procedure (4–8 hours per BC) {#pl-postup}

1. Open **only the events and hot spots** from Big Picture that fall into the target BC. Hide the rest (a different frame in Miro, a separate paper wall for this BC).
2. For each event, work backward: **which command led to it?** and **who issued that command?** The result is an `Actor → Command → Event` sequence.
3. For each event, work forward: **what happens in response?** Lilac (light purple) policy stickies. “Whenever `OrderPlaced`, send a confirmation email.”
4. Identify the commands that call external systems or react to them (gray). “After `PaymentRequested`, the system calls Stripe and waits for `StripePaymentSucceeded`.”
5. For each command, identify which **read model** the actor needs to see in order to issue it. “The cashier confirms the order when they see the payment went through – the `OrderDetail` read model must contain `paymentStatus`.”
6. Update the hot spots. Some from Big Picture get resolved at this level; others break down into more detailed ones (e.g., “What if Stripe returns a 500?”).

### 04.05.3 Example – the Ordering BC of an online store {#pl-priklad}

The sequence for the main scenario:

:::code{language="plaintext" filename="Process Modelling sequence – main scenario"}
Customer (actor)
    → PlaceOrder (command)
        → OrderPlaced (event)
            → "Reserve stock" (policy)
                → ReserveStock (command, another BC: Warehouse)
            → "Send confirmation email" (policy)
                → SendGrid (external system)
            → "Initiate payment" (policy)
                → ChargeCard (command, another BC: Payment)
                    → Stripe (external system)
                    → PaymentSucceeded (event)
:::

The sequence is not code yet; it is a map for the implementation. Even so, it **already shows** what will be needed:

- An Application Service `PlaceOrderHandler` in the Ordering BC.
- A Process Manager that coordinates `OrderPlaced → ReserveStock → ChargeCard` across BC boundaries (covered in detail in the [Sagas and Process Managers](/sagy-a-process-managery) chapter).
- An adapter for Stripe (anti-corruption layer).
- An `OrderDetailView` read model for the UI.

### 04.05.4 What you have at the end of Process Modelling {#pl-vystup}

- For each BC: a detailed map of commands, events, policies, external systems, and read models.
- A list of **Application Service candidates** (1 command typically = 1 service / 1 handler).
- A list of **saga / Process Manager candidates** (every policy that crosses a BC boundary).
- A list of external systems, with a planned ACL for each.
- An updated list of hot spots, both resolved and new.

## 04.06 Software Design – for each BC separately {#design-level}

Software Design is the most tactical Event Storming format and the first one that comes close to code. For each Bounded Context, it looks for **aggregates**, their **invariants**, and the way commands change an aggregate's state.

### 04.06.1 What Software Design adds {#dl-co-pridava}

- **Constraints**, aggregates in this book (large yellow stickies) – consistency boundaries. Each command has one aggregate that handles it.
- **Invariants** – rules the aggregate must uphold. They are written as bullet points on the aggregate's sticky.
- **Pre-conditions** – what must hold for a command to be allowed through.

### 04.06.2 Procedure (2–6 hours per BC) {#dl-postup}

1. Take the map from the previous level and, for each **command**, place a large yellow sticky for the aggregate that handles it. The same aggregate for several commands is fine; it only means the class will have more methods.
2. Under each aggregate, list its **invariants**. “Order: cannot be confirmed without at least one item,” “Order: once cancelled, it can no longer be confirmed,” “Order: sum of item.quantity * item.price = total.”
3. For each command, mark the **pre-conditions**: “`ConfirmOrder` requires the `Order` to be in the `Draft` state and to have at least one item.”
4. Mark the hot spots you are missing for a complete aggregate specification (“What if an item has a zero price? Is it an intentional gift or a mistake?”).

### 04.06.3 From the workshop to Symfony {#dl-mapping}

Workshop: `Customer → PlaceOrder → Order Aggregate → OrderPlaced`

A sketch in Symfony / PHP (a first version, not final code):

:::code{language="php" filename="Symfony / PHP draft of the Ordering BC (three files)"}
<?php

// Application/Command/PlaceOrder.php
namespace App\Ordering\Application\Command;

use App\Ordering\Domain\ValueObject\CustomerId;

final readonly class PlaceOrder
{
    public function __construct(
        public CustomerId $customerId,
        /** @var list<OrderItemDto> */
        public array $items,
    ) {}
}

// Domain/Model/Order.php
namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\Event\OrderCancelled;
use App\Ordering\Domain\Event\OrderConfirmed;
use App\Ordering\Domain\Event\OrderPlaced;
use App\Ordering\Domain\Exception\EmptyOrderException;
use App\Ordering\Domain\Exception\InvalidOrderStateTransitionException;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\OrderStatus;
use App\Ordering\Domain\ValueObject\ProductId;
use App\SharedKernel\Domain\AggregateRoot;
use App\SharedKernel\Domain\Money;

final class Order extends AggregateRoot
{
    /** @var list<OrderItem> */
    private array $items = [];

    private function __construct(
        public readonly OrderId $id,
        public readonly CustomerId $customerId,
        private OrderStatus $status,
    ) {}

    public static function place(OrderId $id, CustomerId $customerId): self
    {
        $order = new self($id, $customerId, OrderStatus::Draft);
        $order->record(new OrderPlaced($id, $customerId));

        return $order;
    }

    public function addItem(ProductId $productId, int $quantity, Money $unitPrice): void
    {
        if ($this->status !== OrderStatus::Draft) {
            throw InvalidOrderStateTransitionException::notAllowedInState(
                'adding an item',
                $this->status->value,
            );
        }

        $this->items[] = new OrderItem($productId, $quantity, $unitPrice);
    }

    public function confirm(?\DateTimeImmutable $at = null): void
    {
        // Invariant from the workshop: confirm only from the Draft state
        if ($this->status !== OrderStatus::Draft) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Confirmed->value,
            );
        }

        // Invariant from the workshop: an order must have at least one item
        if ($this->items === []) {
            throw EmptyOrderException::cannotConfirm();
        }

        $this->status = OrderStatus::Confirmed;
        $this->record(new OrderConfirmed($this->id, $this->customerId, $at ?? new \DateTimeImmutable()));
    }

    // Workshop sketch without the saga lock; for the canonical transition see Aggregate Design.
    public function cancel(string $reason, \DateTimeImmutable $when): void
    {
        // Invariant from the workshop: a shipped or delivered order cannot be cancelled
        if (in_array($this->status, [OrderStatus::Shipped, OrderStatus::Delivered], true)) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Cancelled->value,
            );
        }

        // A repeated cancellation is not the caller's error; there is nothing left to do.
        if ($this->status === OrderStatus::Cancelled) {
            return;
        }

        $this->status = OrderStatus::Cancelled;
        $this->record(new OrderCancelled($this->id, $this->customerId, $reason, $when));
    }

    public function totalAmount(): Money
    {
        if ($this->items === []) {
            throw EmptyOrderException::hasNoItems();
        }

        $total = Money::zero($this->items[0]->unitPrice->currency);

        foreach ($this->items as $item) {
            $total = $total->add($item->unitPrice->multiply($item->quantity));
        }

        return $total;
    }
}

// Application/Handler/PlaceOrderHandler.php
namespace App\Ordering\Application\Handler;

use App\Ordering\Application\Command\PlaceOrder;
use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\Repository\OrderRepository;
use App\Ordering\Domain\ValueObject\OrderId;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class PlaceOrderHandler
{
    public function __construct(
        private OrderRepository $orders,
    ) {}

    public function __invoke(PlaceOrder $cmd): OrderId
    {
        // Identity is assigned by the application, not the database - see DDD Building Blocks.
        $order = Order::place(OrderId::generate(), $cmd->customerId);

        foreach ($cmd->items as $item) {
            $order->addItem($item->productId, $item->quantity, $item->unitPrice);
        }

        $this->orders->save($order);

        return $order->id;
    }
}
:::

**Every element from the workshop has a counterpart in code.** Command sticky → `PlaceOrder`. Constraint (aggregate) → the `Order` class. Invariant from a bullet point → a `throw` in a domain method. Event sticky → `OrderPlaced` recorded via `record()`.

The translation is not mechanical, though. Three decisions are made outside the room, and the wall has no color for them:

- **When events are published.** The example only records them in the aggregate. Synchronous dispatch to `event.bus` inside the command bus transaction is fine; a rollback also reverts the listeners' writes. Whatever leaves the process (a broker, an email, a third-party service) goes through the [Outbox Pattern](/outbox-pattern). Sending directly right after `save()` is a dual write, and it breaks at the first exception between the write and the send.
- **Whether a command returns anything.** Here, `__invoke()` returns an `OrderId`. The caller gets that value only through `HandledStamp` or `HandleTrait`, and only for synchronously handled messages; on an asynchronous transport, the handler runs in a worker process and the return value never reaches the sender.
- **Which bus it goes to.** Symfony has a single `MessageBusInterface`; separate command and event buses are a matter of configuring `framework.messenger.buses` and aliases, covered in detail in the [CQRS](/cqrs) chapter.

:::callout{type="pattern"}
### A code comment as the link to the workshop {#design-level-comment-heading}

Next to an invariant check in a domain class, add a comment referring to the workshop:

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (fragment)"}
// Invariant Inv-1 (workshop 2026-04-29):
// “An order cannot be confirmed without at least one item.”
// Hot spot Order-7 (open): what if an item is out of stock (backorder)?
if ($this->items === []) {
    throw EmptyOrderException::cannotConfirm();
}
:::

Six months later, a new developer knows where the rule comes from and can verify it with a domain expert. They will not delete it in good faith as “weird validation.”
:::

## 04.07 Domain Storytelling – an alternative for small teams {#domain-storytelling}

**Domain Storytelling** was described by Stefan Hofer and Henning Schwentner in a book of the same name (Addison-Wesley, 2021). The technique is older. The authors have used this name since 2016, but its roots go back to the 1990s at the University of Hamburg, where it was called *Kooperationsbild* and later *exemplarische Geschäftsprozessmodellierung*. It gathers domain knowledge by a different route than Event Storming: instead of a timeline of events, you draw a **story** about a domain expert's work in a standardized pictographic notation.

### 04.07.1 Notation {#ds-notace}

- **Actor** – a stick figure. Who does something in the domain. “Customer,” “Cashier,” “Warehouse worker.” It can also be another system or a whole organization. Each actor is drawn **only once** in a story.
- **Work Object** – a pictogram of the thing the actor works with. A document (an order), money, an email, a parcel, goods. It is drawn **again at every activity**, even when it is the same thing, because its state or medium changes during the story.
- **Activity** – an arrow labeled with a verb and a sequence number. The number belongs to the **activity**, not to an individual arrow: a step in which an actor hands a work object to another actor is drawn with two arrows but carries one number.
- **Annotation** – a text bubble with a note: a variant, an optional step, a possible error, a domain term.
- **Group** – a frame around a set of activities. It delimits a repeated section, a location, an organizational boundary, or a subdomain.

A story sentence has a fixed grammar: **who** (actor) does **what** (activity) **with what** (work object) **with whom** (another actor). As a practical guideline, one story stays between five and fifteen steps. A longer one is split in two.

### 04.07.2 Scope – which story are you actually drawing {#ds-scope}

With a domain story whose scope is not defined, half the room thinks it describes today and the other half thinks it is a design. Hofer and Schwentner therefore classify every story along three axes:

1. **Granularity.** A coarse-grained story gives an overview of the whole process. A fine-grained one breaks a single section down to a level of detail you can program against.
2. **Time.** AS-IS captures how work happens today; TO-BE, how it should happen after the change.
3. **Domain purity.** A pure story describes the domain without software; a digitalized one includes the systems that take part in it. One picture is either one or the other; the two cannot be mixed.

A typical project goes through three stories. A coarse-grained AS-IS pure story gives an overview of the whole process. A fine-grained AS-IS pure story details the painful section. A fine-grained TO-BE digitalized story describes the target state, software included. It pays to write the three axes in the corner of the canvas before the first arrow goes down. Otherwise the group will argue about them halfway through the story.

### 04.07.3 A concrete example – the order process in an online store {#ds-priklad}

The story *“Customer places an order”* in Domain Storytelling notation, read in the order of the numbers:

1. **Customer** →(1) *browses* → **Catalog**
2. **Customer** →(2) *adds product to* → **Cart**
3. **Customer** →(3) *submits* → **Order** → **Order System**
4. **Order System** →(4) *requests payment from* → **Payment Gateway** (annotation: “Stripe; async webhook”)
5. **Payment Gateway** →(5) *confirms payment to* → **Order System**
6. **Order System** →(6) *sends* → **Confirmation Email** → **Customer**
7. **Order System** →(7) *creates* → **Shipment Order** → **Warehouse**

Seven sentences, seven numbers. Steps 3, 6, and 7 are drawn with two arrows (from the actor to the work object and from the work object to the second actor), but the number belongs to the whole activity. The drawing is intentionally plain: hand-drawn pictograms or the [egon.io](https://egon.io/) tool (open source, in the browser).

### 04.07.4 Domain Storytelling vs. Event Storming – when to choose which {#ds-vs-es}

| Criterion | Event Storming | Domain Storytelling |
|---|---|---|
| Group size | 15–30 for Big Picture, 5–15 for Process Modelling | Small: storyteller, listeners, moderator with a modeler |
| Duration | 2–8 h | One shorter session per story |
| Breadth | The whole system / a substantial part | One specific process |
| Depth | Shallow but wide | Deep but narrow |
| Main output | Bounded Contexts + events | A sequence of steps with actors and work objects |
| Facilitator skill | Higher (many people, chaos) | Lower (a linear process) |
| Recommended tool | Wall + Post-its or Miro | egon.io, paper, Miro |
| When to choose | New BC, migration, strategic overview | Deep discussion of one process, small team, limited time |

In their book, Hofer and Schwentner stress that the two techniques **complement each other**. Event Storming shows which processes exist in the domain (a wide-angle lens); Domain Storytelling uncovers the detail in each of them (a telephoto lens). The authors recommend a combination: Big Picture for the strategic overview, Domain Storytelling for the individual main processes, and Process Modelling with Software Design for the implementation.

:::callout{type="note"}
### Tools for Domain Storytelling {#ds-tooling-heading}

- **[egon.io](https://egon.io/)** – an open-source tool that runs directly in the browser. Drag-and-drop actor / work object / activity, SVG export. Suitable for online workshops and archiving.
- **Miro / Mural** – with custom shapes. A less specialized tool, but one the team typically already knows.
- **A1 paper + a thick marker** – the fastest option for an offline workshop. After drawing, take a photo and save it in `docs/discovery/`.

The book *Domain Storytelling* is complemented by the freely accessible website [domainstorytelling.org](https://domainstorytelling.org/) with sample stories and templates.
:::

### 04.07.5 egon.io in practice, step by step {#ds-egon-walkthrough}

[egon.io](https://egon.io/) is an open-source web application (Angular on top of diagram-js) that implements the full Domain Storytelling notation. It suits a team that does not want to buy Miro licenses or haul paper around. The procedure for a first session:

1. **Open egon.io in the browser** – no registration required. In the top left there is a toolbar with icons: actor (stick figure), work object (rectangle), activity (arrow).
2. **Start with an actor.** Drag the “person” icon onto the canvas and name it after a role, not a person: `Customer`, not `Jane Smith`. The name appears next to every activity in the export, so the choice matters.
3. **Add a work object.** The second most common shape – the thing the actor works with. In an online store, typically `Cart`, `Order`, `Invoice`, `ShipmentLabel`.
4. **Connect them with an activity.** Click the actor and drag to the work object; egon.io creates a numbered arrow. The verb (*browses*, *submits*, *confirms*) goes in the arrow's label.
5. **Keep it short.** One diagram should carry **one linear story** with 5–15 activities. When you have 30, split it in two.
6. **Export to SVG.** Menu in the top right → Download → SVG. Name the file `<date>-<story-name>.svg` and save it in `docs/discovery/<date>/storytelling/`. SVG is a text format, so git shows the differences and changes are visible in PR review.

Egon.io stores a story in its own text format `.egn` (alongside the `.egn.svg` export). The file belongs in the repo next to the SVG. That way the story can be versioned, reopened in egon.io after a change, and re-exported to SVG.

## 04.08 Workshop anti-patterns {#anti-vzory}

A workshop without preparation and firm facilitation is worse than none. It creates the appearance of an agreement that does not exist, and the team implements a wrong model based on it. On eventstorming.com, Brandolini keeps a catalog of seventeen named patterns and anti-patterns; where the following anti-patterns overlap with it, the canonical name is given.

:::callout{type="warn"}
### “The domain experts don't have time; we'll do it without them.” {#anti-no-experts-heading}

**Without domain experts, it is only a brainstorming session of developers** making up how the domain works. The output looks similar, but it is unusable: it lacks the real contradictions and hot spots.

**Solution:** instead of four hours, *90 minutes of Big Picture* is enough, and that can almost always be defended in a calendar. When truly none of the experts can attend, postpone the workshop. A booked room is no reason to hold it.
:::

:::callout{type="warn"}
### “We'll go straight to Software Design; we don't have time for Big Picture.” {#anti-skip-bp-heading}

Without Big Picture, aggregates get modeled without knowing which Bounded Context they belong to. (Beware of a mix-up: on eventstorming.com, *Rush to the goal* is a **recommended** pattern, meaning reaching the basic skeleton quickly and parking detours as hot spots. It does not justify skipping a whole format.) The result: a *God Aggregate* like `Order` that holds payment status, shipping data, billing address, and coupons, because nobody marked that these concepts belong to different BCs.

**Solution:** run Big Picture, even if it takes only 90 minutes. Without it, Software Design almost always leads to a wrong split of aggregates.
:::

:::callout{type="warn"}
### “A senior dev / tech lead facilitates the workshop.” {#anti-tech-lead-heading}

When facilitating, a senior developer slips in a technical perspective. They order events by what is nice to implement, not by how the domain really works. Domain experts sense it and start suppressing their own language in favor of the “technically clean” one.

**Solution:** what matters is not the role but neutrality. Neutrality comes most naturally to a PM, an agile coach, a designer, or an external consultant. An outsider with strong opinions on architecture, however, does as much damage as a tech lead. When you have no other option, agree in advance that the facilitator does not propose content and speaks only when someone asks them directly. Brandolini adds the *Time-boxed Leadership* pattern: the leadership style changes during the workshop, but the content stays with the group.
:::

:::callout{type="warn"}
### “The write-up = a Word document.” {#anti-word-heading}

Converting a visual workshop into linear text loses most of the information: spatial layout, relationships, the proximity of hot spots to events. Nobody reads an eight-page Word document. Five seconds with a photo or a Miro export is enough for everyone to remember what was where.

**Solution:** a wide-angle photo of the whole wall (4K), detailed photos section by section, and a read-only Miro link for the whole team. Everything goes into `docs/discovery/<date>/` in the repo, next to a clean `events.md` with a plain list of the discovered events (one line per event).
:::

:::callout{type="warn"}
### “After the workshop, nothing makes it into the code.” {#anti-no-followup-heading}

A workshop that ends with a photo of the wall and a Slack post but never shows up in the code is forgotten within three months. The vocabulary from the room does not appear in the code, and the Ubiquitous Language falls apart again.

**Solution:** the first PR after the workshop names the classes exactly as in the workshop (`OrderPlaced`, not `OrderSavedEvent`) and adds comments referring to the hot spots. One hot spot from the workshop = one ticket in the issue tracker.
:::

:::callout{type="warn"}
### “Big Picture has to be brought to perfection.” {#anti-perfectionism-heading}

Big Picture is not supposed to be perfect; it is the first map of unknown territory. Brandolini's *Deliverable Obsession* targets a related problem from the other side: pressure from the sponsor for a discovery workshop to produce a tangible artifact, even though the main output is shared understanding. Eight hours of debate over whether `OrderShipped` should be called `ShipmentDispatched` or `OrderDispatched` is wasted time. The decision comes later, in Process Modelling, where the context will be visible.

**Solution:** keep the timebox, whether it is Brandolini's full day or the four hours of the shortened variant above. Then the workshop ends, even if half the hot spots remain unresolved. Hot spots *are supposed* to stay open.
:::

## 04.09 What Event Storming cannot do {#co-neumi}

The anti-patterns above are caused by people. The following limits belong to the technique itself, even when it is run correctly.

**The happy path crowds out the rest.** The timeline is built as a story, and stories are told from the beginning to a successful end. Cancellations, partial refunds, manual interventions by support, and timeouts of external systems make it onto the wall only when someone asks about them deliberately. The defense costs one question, asked at each pivotal event once the timeline is done: “what happens if this fails?”

**Non-functional requirements have nowhere to go.** Latency, availability, retention periods, GDPR, data volume, operating cost. The notation has no color for them, and the workshop systematically overlooks them. If the architecture depends on them, they belong in a separate session; Event Storming does not replace it.

**The map lives only as long as someone maintains it.** The wall is a one-day artifact. Without being carried over into the repo and the code, within three months it shrinks to a photo nobody looks at. Section 04.10 is therefore not an administrative appendix to the workshop but the condition for anything to remain after it.

**The result depends on the facilitator more than is healthy.** The same group working on the same domain produces two different maps with two different facilitators. The technique itself has no correction for this. It is therefore a good idea to reopen the map after a few weeks, ideally with someone who was not at the first workshop.

The last limit is the least visible. A consensus of twenty people, fifteen of whom sit in one department, describes that department's view, not the domain. Hot spots expose this gap only partially: they ask about what the group *knows* it does not know.

None of this is a reason to skip the workshop. It only means not expecting a finished specification from it.

## 04.10 After the workshop – what to do with the output {#po-workshopu}

A workshop without follow-up is a wasted investment. Within 24 hours of its end, **four concrete artifacts** must go into the repo.

### 04.10.1 Photos / Miro link {#post-1-foto}

A wide-angle photo of the whole wall, detailed photos section by section, and the Miro PNG export plus the link. Save them in:

:::code{language="plaintext" filename="docs/discovery/<date>/"}
docs/discovery/2026-04-29-big-picture/
├── 00-wide-angle.jpg
├── 01-customer-area.jpg
├── 02-payment-area.jpg
├── 03-shipping-area.jpg
├── 99-miro-export.png
└── README.md
:::

`README.md` contains the date, the participants, the BCs, and a link to the live Miro board.

### 04.10.2 Updated Context Map {#post-2-bc}

From the purple BC stickies, update the [Context Map](/context-mapping) in `docs/context-map.png`. If you do not have one yet, create it now. For each BC, check which team owns it and which category ([core / supporting / generic](/subdomeny)) it falls into.

### 04.10.3 List of domain events {#post-3-events}

A text file with one event per line serves as a reference for future PRs. A developer adding a new event checks in it whether a similar one already exists.

:::code{language="plaintext" filename="docs/discovery/2026-04-29-big-picture/events.md"}
# docs/discovery/2026-04-29-big-picture/events.md

## Ordering BC
- OrderPlaced
- OrderConfirmed
- OrderCancelled
- OrderItemAdded
- OrderItemRemoved

## Payment BC
- PaymentRequested
- PaymentSucceeded
- PaymentFailed
- PaymentRefunded

## Shipping BC
- ShipmentCreated
- ShipmentDispatched
- ShipmentDelivered
- ShipmentReturned
:::

### 04.10.4 Hot Spots → tickets {#post-4-hotspots}

Each hot spot from the workshop = one ticket in the issue tracker, in the “*Discovery question*” or “*Domain question*” format, with a link to the photo/Miro. The ticket goes to a domain expert, not a developer – the answer lies in the domain, not in the code.

:::code{language="plaintext" filename="Ticket template for a hot spot"}
Title: [Discovery] What if the payment fails after the shipment is created?
Labels: discovery, ordering-bc
Assignee: @business-expert-name
Description:
Hot spot from the Big Picture workshop 2026-04-29 (photo: docs/discovery/2026-04-29-big-picture/02-payment-area.jpg).
The team is not sure whether the shipment is returned or the customer's account is only marked as unpaid.
We need a clear decision before implementing the Process Manager in the Ordering BC.
:::

### 04.10.5 Recommended repo structure after the first workshop {#post-5-repo}

So that the workshop output does not get buried in Slack, set up this directory structure in the Symfony project right away. Every file has a clear purpose, and nobody has to guess where things belong:

:::code{language="plaintext" filename="Recommended repo structure"}
my-symfony-app/
├── docs/
│   ├── discovery/
│   │   └── 2026-04-29-big-picture/
│   │       ├── 00-wide-angle.jpg
│   │       ├── 01-customer-area.jpg
│   │       ├── 02-payment-area.jpg
│   │       ├── 03-shipping-area.jpg
│   │       ├── 99-miro-export.png
│   │       ├── events.md           ← list of domain events (text)
│   │       ├── hot-spots.md        ← questions to resolve
│   │       └── README.md           ← participants, date, Miro link
│   ├── context-map.png             ← updated from the workshop
│   ├── context-map.md              ← text description of relationships between BCs
│   └── ubiquitous-language.md      ← growing glossary of terms
├── src/
│   ├── Ordering/                   ← one BC from the workshop = one namespace
│   ├── Payment/
│   └── Shipping/
└── ...
:::

The `docs/discovery/` directory is **append-only**: old workshops are not deleted; only new ones with a new date are added. The team thus keeps a history of how the domain map evolved. A re-storming, a repeated workshop on the same domain (section 04.11), then compares `docs/discovery/2026-04-29-big-picture/events.md` with `docs/discovery/2026-10-15-re-storming/events.md`.

The `src/Ordering`, `src/Payment`, and `src/Shipping` directories mirror three of the five purple stickies from the workshop, the Bounded Contexts that got their own code; their internal layering is described in the [structure by subdomain](/subdomeny#symfony-implications). A new developer opening the project sees a structure that matches the photo from the workshop. The link between the *artifact in the repo* and the *artifact from the wall* keeps the workshop's language from fading out of the code after six months.

### 04.10.6 The first PR after the workshop {#post-6-prvni-pr}

The first pull request after the workshop should be **small and explicitly labeled** as a follow-up, not a large commit implementing the first feature. It contains:

- Creation of `docs/discovery/<date>/` with all the workshop outputs.
- Updates to `docs/context-map.md` and `docs/ubiquitous-language.md`.
- Empty namespace directories (`src/<BC>/Domain/`), each with a short `README.md`: when it was created, from which workshop, and what it contains.
- Tickets for the hot spots (possibly via a script that creates them in bulk).

No domain logic code. The PR has a single job: **store the workshop's shared memory in the repo before everyone forgets it.** The first aggregate comes in the next PR, which already builds on Software Design.

:::callout{type="pattern"}
### A commit message convention for workshops {#commit-disclaimer-heading}

For PRs that follow a workshop, use a consistent commit message so they can be found in git:

:::code{language="plaintext" filename="git commit message convention"}
docs(discovery): big picture workshop 2026-04-29

Participants: 4 domain experts, 5 developers, 1 PM, 1 facilitator.
Identified: 5 BCs (Ordering, Payment, Shipping, Catalog, Identity),
            12 hot spots, 47 domain events.
Miro: https://miro.com/board/xyz123 (read-only)
Photos: docs/discovery/2026-04-29-big-picture/
:::

A year from now, when you need to find out “when we decided that refunds belong in the Payment BC, not in Ordering,” `git log --grep="discovery"` gets you to the answer in 5 seconds.
:::

## 04.11 Regular re-storming {#re-storming}

The domain evolves. A pivotal event that holds today (`OrderPlaced`) can lose its meaning within a year if the company moves to subscriptions and `SubscriptionRenewed` becomes the central event. Without a new workshop, the code and the domain drift apart, and nobody notices right away, because the individual PRs look reasonable.

### 04.11.1 Recommended frequency {#re-cadence}

- **Regularly**: a large Big Picture re-storming for the whole system once every 6 months or once a year. The product's age decides: a startup can re-storm quarterly, a mature product once a year.
- **After a major product decision**: a new market segment, a new business model, an acquisition. The re-storming takes place *before* the implementation, not after it.
- **When acute problems appear**: the team feels the code “doesn't make sense,” or requirements for new features keep getting modeled wrong. Then it is time to bring out the stickies again.

### 04.11.2 The diff as a refactoring priority {#re-diff}

After a re-storming, compare the new map with the old one stored in `docs/discovery/<old-date>/`. The places where the map changed **the most** are **refactoring candidates**: that is where the domain has actually “run ahead” of the code. Where the map changed little, the domain is stable and the code is probably fine.

A re-storming is typically done by a smaller group (3–5 people from the original workshop) and takes less time, because a large part of the map stays the same.

## 04.12 The bridge from workshop to tests {#workshop-to-tdd}

Software Design Event Storming leads naturally into test-driven development. Each invariant on an aggregate's sticky is **one test case**, and so is each hot spot resolved during the workshop. A team that does not start writing tests from the invariants after the workshop loses a large part of the workshop's value.

### 04.12.1 Turning invariants into PHPUnit tests {#tdd-mapping}

The aggregate sticky from the workshop:

:::code{language="plaintext" filename="Order aggregate sticky"}
Order Aggregate
- Inv-1: cannot be confirmed without at least one item
- Inv-2: once cancelled, can no longer be confirmed
- Inv-3: sum of item.quantity * item.price = total
- Inv-4: confirm requires the payment to have gone through (hot spot Order-9)
:::

A direct translation into tests:

:::code{language="php" filename="tests/Ordering/OrderTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Ordering;

use App\Ordering\Domain\Exception\EmptyOrderException;
use App\Ordering\Domain\Exception\InvalidOrderStateTransitionException;
use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\ProductId;
use App\SharedKernel\Domain\Currency;
use App\SharedKernel\Domain\Money;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OrderTest extends TestCase
{
    // Inv-1 (workshop 2026-04-29)
    #[Test]
    public function confirm_throws_when_order_has_no_items(): void
    {
        $order = Order::place(OrderId::generate(), CustomerId::generate());

        $this->expectException(EmptyOrderException::class);
        $order->confirm();
    }

    // Inv-2 (workshop 2026-04-29)
    #[Test]
    public function cannot_confirm_after_cancellation(): void
    {
        $order = $this->orderWithOneItem();
        $order->cancel('customer request', new \DateTimeImmutable());

        $this->expectException(InvalidOrderStateTransitionException::class);
        $order->confirm();
    }

    // Inv-3 (workshop 2026-04-29)
    #[Test]
    public function total_equals_sum_of_line_subtotals(): void
    {
        $order = Order::place(OrderId::generate(), CustomerId::generate());
        $order->addItem(ProductId::generate(), 2, new Money(100, Currency::CZK));
        $order->addItem(ProductId::generate(), 1, new Money(50, Currency::CZK));

        self::assertSame(250, $order->totalAmount()->amountInCents);
    }

    private function orderWithOneItem(): Order
    {
        $order = Order::place(OrderId::generate(), CustomerId::generate());
        $order->addItem(ProductId::generate(), 1, new Money(100, Currency::CZK));

        return $order;
    }
}
:::

The `Inv-1 (workshop 2026-04-29)` comments are not cosmetic – they point to where the rule came from. When a test fails six months later, a new developer traces the reason for the rule through git blame or by the workshop date.

### 04.12.2 Domain events as tests {#tdd-events}

The `Command → Event → Policy → Command` sequence from Process Modelling translates directly into an acceptance test:

:::code{language="php" filename="tests/Ordering/PlaceOrderHandlerTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Ordering;

use App\Ordering\Application\Command\OrderItemDto;
use App\Ordering\Application\Command\PlaceOrder;
use App\Ordering\Domain\Event\OrderPlaced;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\ProductId;
use App\Payment\Application\Command\ChargeCard;
use App\SharedKernel\Domain\Currency;
use App\SharedKernel\Domain\Money;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;

final class PlaceOrderHandlerTest extends KernelTestCase
{
    // Workshop scenario "Customer places an order" (2026-04-29)
    #[Test]
    public function place_order_emits_OrderPlaced_and_triggers_payment(): void
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        // collectEvents(): a test spy on the bus that records dispatched
        // events and commands; its implementation is omitted here.
        $events = $this->collectEvents();

        $bus->dispatch(new PlaceOrder(
            CustomerId::generate(),
            [new OrderItemDto(ProductId::generate(), 1, new Money(100, Currency::CZK))],
        ));

        self::assertCount(1, $events->ofType(OrderPlaced::class));
        // Policy from the workshop: OrderPlaced ⇒ ChargeCard
        self::assertCount(1, $events->commands(ChargeCard::class));
    }
}
:::

There are two benefits. The tests are *readable for domain experts*: the naming matches the workshop, so even a non-developer can read a test and confirm it expresses what they meant. And the tests **guard against regressions**. Whoever accidentally breaks an invariant from the workshop during a refactoring a year from now runs into the test.

The test strategy, domain tests, and integration tests with Symfony Messenger are covered in the [Testing DDD](/testovani-ddd) chapter.

## 04.13 Summary {#summary}

Event Storming and Domain Storytelling are two proven techniques for getting the domain onto a shared sheet of paper before the first line of code. Both start from the same premise: domain knowledge cannot be read; it has to be discovered in dialogue.

- **Event Storming**, in three formats (Big Picture / Process Modelling / Software Design), maps the domain *in breadth*. Big Picture discovers Bounded Contexts and pivotal events. Process Modelling condenses one BC into Command-Event-Policy sequences. Software Design derives aggregates with invariants from them.
- **Domain Storytelling** goes *in depth* into one process with a small group. The actor-work object-activity notation can be read without training and fits where Event Storming is “too big.”
- **A workshop starts with the domain expert, not with the data model.** Events are written in the past tense; aggregates appear only at the end.
- **A workshop without follow-up is wasted.** Photos, events, hot spots, and the Context Map must go into the repo within 24 hours and into the code within 1–2 sprints.
- **Re-storming is a regular activity.** The domain evolves, and the map goes stale. Once every 6–12 months, or after every major product decision.

The first Event Storming is typically followed by implementing the first Bounded Context; see the chapters on [DDD building blocks](/zakladni-koncepty), [CQRS](/cqrs), [Event Sourcing](/event-sourcing), and [sagas](/sagy-a-process-managery). If you are migrating from a legacy CRUD system, continue with the [Migrating from CRUD to DDD](/migrace-z-crud) chapter.

:::faq{}
- question: How many people should attend an Event Storming workshop?
  answer: 'Primary sources give 15–30 people for Big Picture, typically 25–30. A large group is not a mistake: at a long enough wall, it breaks up on its own into clusters that work in parallel, and the facilitator keeps pulling them back to the whole. A smaller group of around ten (2–4 domain experts, 3–5 developers, a PM, and a facilitator) is easier to manage, but it is a compromise: some perspectives on the domain are missing from the room. For Process Modelling, Brandolini gives 5–15 people depending on the complexity of the process, and for Software Design 4–8 are enough; both focus on the detail of one BC. A detailed breakdown is in the <a href="#big-picture">Big Picture workshop – a step-by-step guide section</a>.'
- question: Can Event Storming be done online?
  answer: 'It depends on the format, and the author of the technique has firm views on it. In his text <em>Remote EventStorming</em> (2020), Brandolini considers Software Design online quite feasible, Process Modelling conditionally feasible (half a day, 5–15 people, every third session in person), and about Big Picture he writes, verbatim, “Don&#39;t even try.” Online, you lose the parallel conversations at different parts of the wall, body language, and the all-day immersion. When you have no other option, run an online Big Picture as a conscious compromise: breakout rooms for parallel discussions, shorter blocks, and breaks every hour. The procedure is in the <a href="#bp-online">Online variant – Miro/Mural setup section</a>.'
- question: How should hot spots be handled during the workshop?
  answer: 'The rule is: <strong>do not discuss, only record</strong>. When a question comes up during the workshop that nobody can answer right away, the facilitator immediately writes it on a pink sticky, places it exactly where the question arose, and the workshop continues. Trying to resolve a hot spot on the spot typically takes 15–30 minutes and usually ends without a result, because the answer lies outside the room. After the workshop, each hot spot becomes a ticket assigned to a domain expert, not a developer.'
- question: 'Who pays for the workshop: product or development?'
  answer: 'Ideally both together. The workshop is an investment in a shared Ubiquitous Language that both sides use. When only one side pays, the other does not take it seriously. If only one side can pay, it should be development: without a workshop, it builds a wrong model and spends three sprints refactoring it. That costs many times more than 4 hours of the domain experts'' time.'
- question: What if the domain experts use colloquial language and slang (“the chronic late payer stiffed us again”)?
  answer: 'Run the workshop in the language the experts use in their real work, slang included. Slang is not corrected; it <em>is</em> the Ubiquitous Language. When an expert says “chronic late payer,” write it on the sticky exactly as they said it. Then model a concept with that name in the code (e.g., <code>ChronicLatePayer</code>); add any synonym used in the team as a PHPDoc comment. Once the language is “tidied up” into formal terms, its meaning gets lost, and a year later nobody knows what the conversation was about again.'
- question: If we only have a solo developer and a PM, can Event Storming be done with two people?
  answer: 'No, Event Storming with two people loses its point; it rests on confronting multiple perspectives. Use <a href="#domain-storytelling">Domain Storytelling</a> instead, which works with a small group. The PM plays the domain expert, the developer draws the story, and you discuss it step by step. One session gives you usable output for one specific process. Agree on the scope of the story in advance, as described in the <a href="#ds-scope">Scope – which story are you actually drawing section</a>. When a third team member joins or more domain experts become available, move on to Big Picture Event Storming.'
:::

## 04.14 Further reading {#further-reading}

- [Alberto Brandolini – *Introducing EventStorming* (Leanpub)](https://leanpub.com/introducing_eventstorming). A book by the author of the technique himself, describing all three formats, with examples and anti-patterns. It has been published incrementally since 2013 and is not finished: at the time of writing, Leanpub lists 70% of the content, a last update from August 2021, and a glossary about two-fifths complete.
- [eventstorming.com](https://www.eventstorming.com/) – the official website of the technique, where Brandolini publishes templates, photos from workshops, and current practices.
- [Stefan Hofer & Henning Schwentner – *Domain Storytelling: A Collaborative, Visual, and Agile Way to Build Domain-Driven Software* (Addison-Wesley, 2021)](https://domainstorytelling.org/). A comprehensive book on Domain Storytelling with the notation, examples, and integration with DDD.
- [egon.io](https://egon.io/) – an open-source web tool for Domain Storytelling. A drag-and-drop editor with SVG export.
- [Vaughn Vernon – *Domain-Driven Design Distilled* (Addison-Wesley, 2016)](https://www.amazon.com/Domain-Driven-Design-Distilled-Vaughn-Vernon/dp/0134434420); chapter 7 contains a brief introduction to Event Storming as part of a DDD strategy.
- [Eric Evans – *Domain-Driven Design: Tackling Complexity in the Heart of Software* (Addison-Wesley, 2003)](https://www.domainlanguage.com/ddd/). The book DDD is based on; Ubiquitous Language and Bounded Context are the foundation of all the workshop techniques.
- [ddd-crew – *EventStorming Glossary & Cheat Sheet*](https://github.com/ddd-crew/eventstorming-glossary-cheat-sheet) – the most complete public legend of the notation, formats included, from ddd-crew, licensed under CC BY-SA 4.0.
- [Alberto Brandolini – *Remote EventStorming*](https://blog.avanscoperta.it/2020/03/26/remote-eventstorming/) – the author's position on online workshops, graded by format.
- [Vlad Khononov – *Learning Domain-Driven Design* (O'Reilly, 2021)](https://www.oreilly.com/library/view/learning-domain-driven-design/9781098100124/); chapter 12 summarizes Event Storming in ten steps from the perspective of a practitioner who runs the technique with clients.
- [Evelyn van Kelle, Gien Verschatse, Kenny Baas-Schwegler – *Collaborative Software Design* (Manning, 2024)](https://www.manning.com/books/collaborative-software-design). On the facilitation layer that Event Storming assumes but does not teach: rank in the room, cognitive biases, and dealing with resistance.
- [Nick Tune, Jean-Georges Perrin – *Architecture Modernization* (Manning, 2024)](https://www.manning.com/books/architecture-modernization) – Big Picture Event Storming as one of four modernization tools, alongside Wardley Mapping and Team Topologies.
- [Event Modeling](https://eventmodeling.org/) – a sister technique by Adam Dymitruk (2018) with a forward-only timeline and a UI layer. For designing an event-sourced system, it is a closer tool than Software Design Event Storming; see the [Event Sourcing](/event-sourcing) chapter.
- Brandolini's official Miro templates on Miroverse: [Process Modelling](https://miro.com/templates/eventstorming-process-modelling/) and [Software Design](https://miro.com/miroverse/eventstorming-software-design-template/).
