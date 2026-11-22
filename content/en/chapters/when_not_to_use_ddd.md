---
route: when_not_to_use_ddd
path: /en/when-not-to-use-ddd
title: When Not to Use DDD
page_title: "When Not to Use DDD – an Honest Take | DDD Symfony"
meta_description: "Seven situations where DDD is the wrong choice, with alternatives, code samples, and a decision tree for PHP developers who want to avoid needless complexity."
meta_keywords: "when not to use DDD, projects unsuitable for DDD, DDD alternatives, DDD limits, DDD CRUD, DDD startup, DDD small team, DDD decision tree"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-09-29
breadcrumb_name: When Not to Use DDD
schema_type: TechArticle
schema_headline: "When Not to Use DDD – an Honest Take"
chapter_number: "22"
category: Practice
deck: "Seven situations where DDD does not belong, with alternatives, code samples, and a decision tree. For developers who do not want to load a project with needless complexity."
reading_time: 19
difficulty: 2
github_examples: null
---

This chapter is a decision framework: when to adopt DDD and when not to. Mistakes in code once DDD
is already in place are cataloged in [Anti-Patterns and Common Mistakes](/anti-vzory). The operational friction with Doctrine,
Messenger, and Symfony, where DDD is applied correctly but the infrastructure hurts, is the subject of
[DDD in Practice – Where It Hurts](/ddd-v-praxi-kde-to-boli).

DDD is not an architecture for every project. Applied in the wrong place, it adds layers of abstraction,
slows development down, and frustrates the team without delivering anything in return.
This chapter says plainly when to leave DDD out and what to use instead.

## 22.01 Decision tree: how much DDD for which part of the system? {#rozhodovaci-strom}

The question “should I use DDD?” is badly framed. A single system usually contains a part that decides
its competitiveness, a part that nothing works without but nobody cares about, and a part you can buy.
Each deserves a different answer. The tree below therefore asks about **one subdomain**, not the project,
and you walk through it once for each.

It proceeds in three steps:

1. **Can the subdomain be bought off the shelf?** Accounting, email delivery, a payment gateway. If so,
   it is Generic. Buy it. DDD handles only the integration, typically with an Anti-Corruption Layer at the boundary.
2. **Does it set you apart from the competition?** If not, it is Supporting. A full tactical design pays off only
   when three conditions hold (this book's own test): the team can handle it, the model is innovative,
   and it has to last for years. Otherwise a lightweight model or plain CRUD is enough. The team has to
   say so out loud, though, and not pass off a `Domain/` directory as a domain model.
3. **Is it the Core Domain?** Then two gates remain, and they decide timing, not suitability:
   access to domain experts and the stability of the domain.

:::diagram{fig="22.1-A" title="Decision tree: how much DDD to give this subdomain" src="images/diagrams/9_when_not_to_use_ddd/diagram.svg"}
:::

The classification of subdomains is covered in the [chapter on subdomains](/subdomeny#tri-kategorie), and the hybrid approach
within a single system in the section [Hybrid by subdomain type – DDD where it makes sense](#hybrid-subdomain).

One more distinction applies throughout the chapter. In practice, “not using DDD” almost always means
“not reaching for the tactical patterns”: aggregates, domain events, repositories.
Ubiquitous Language, context boundaries, and domain mapping pay off even where a full
domain model does not. The seven situations below concern the tactical layer unless stated otherwise.

## 22.02 1. CRUD admin and a simple back office {#crud-admin}

An application where the user creates a record, edits it, and deletes it. The form maps 1:1 to a table.
No domain logic, only persistence.

DDD would add aggregates, repositories, domain events, and value objects here for things
that are naturally just rows in a database. The sample below puts a number on it: six classes instead
of one, and no added value.

Eric Evans says it bluntly in the Core Domain pattern:
*The harsh reality is that not all parts of the design are going to be equally refined.
Priorities must be set.*
A carefully refined model belongs where there is complex domain logic. CRUD operations
have none. They read and write data without domain rules.

:::callout{type="pattern"}
#### Comparison: DDD vs. a simple approach for a CRUD admin {#crud-compare-heading}

:::code{language="php" filename="src/ArticleTitle.php"}
<?php
// ❌ Over-engineered DDD approach for plain CRUD
// -- 6 classes for one operation --

final class ArticleTitle {                          // Value Object
    public function __construct(public readonly string $value) {
        if (strlen($value) === 0) throw new \InvalidArgumentException('...');
    }
}

final class Article {                               // Aggregate Root
    private string $id;
    private ArticleTitle $title;
    private array $domainEvents = [];

    public static function create(ArticleTitle $title): self { /* ... */ }
    public function rename(ArticleTitle $newTitle): void {
        $this->title = $newTitle;
        $this->domainEvents[] = new ArticleRenamed($this->id, $newTitle);
    }
}

interface ArticleRepository { /* ... */ }           // Repository interface
final class DoctrineArticleRepository { /* ... */ } // Repository implementation
final class RenameArticle { /* ... */ }             // Command
final class RenameArticleHandler {                  // Command Handler
    public function __invoke(RenameArticle $cmd): void { /* ... */ }
}
:::

:::code{language="php" filename="src/Controller/Admin/ArticleCrudController.php"}
<?php
// ✅ Simple approach - an EasyAdmin CRUD controller
// -- 1 class, done --

namespace App\Controller\Admin;

use App\Entity\Article;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class ArticleCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Article::class;
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id')->hideOnForm(),
            TextField::new('title', 'Article title'),
        ];
    }
}
:::
:::

:::callout{type="note"}
**Recommended alternatives:**

- **EasyAdmin 5** – for back offices and CMS admins. Configuration rather than code; it runs on Symfony 8 and works on top of Doctrine ORM entities.
- **API Platform** – when the CRUD is supposed to become an API. Attributes on a Doctrine entity, and the bundle takes care of the rest.
- **Symfony Forms + a Doctrine entity directly in the controller** – for simple CRUD without domain logic.

A domain model is worth introducing when you have a domain. A CRUD admin has none.
Do not confuse this with Martin Fowler's
<a href="https://martinfowler.com/bliki/AnemicDomainModel.html" target="_blank" rel="noopener">Anemic Domain Model</a>:
that term describes domain logic moved into a service layer
instead of the model. Over-engineering a CRUD is a different problem. It is DDD ceremony on top of
a domain that has no logic at all.
:::

## 22.03 2. Startup – the domain changes every sprint {#startup}

You are looking for product-market fit. What is an order today is a subscription tomorrow. A customer
turns into a partner overnight. The concepts are still being found, and a settled model that tactical
patterns could capture does not exist yet.

DDD assumes you understand the domain well enough to model it. During the search phase
that does not hold. Every refactoring of aggregates and [Bounded Contexts](/zakladni-koncepty)
slows you down, and development iterations focus on architecture instead of value for the customer.

The strategic tools of DDD, on the other hand, help in the search phase, especially
[Event Storming](/event-storming) and [Context Mapping](/context-mapping).
They give names to what you do not understand yet.
What does not pay off is tactical DDD (aggregates, domain events, repositories) for a model
that will change from the ground up next week.

:::callout{type="pattern"}
#### Startup reality: a pivot in 2 weeks {#startup-compare-heading}

:::code{language="php" filename="src/Order.php"}
<?php
// ❌ Tactical DDD for an unstable domain - in 2 weeks you rewrite everything
// Bounded Context “Orders” with aggregates, events, repositories...

final class Order {                                 // Aggregate Root
    private OrderId $id;
    private CustomerId $customerId;                 // ← in 2 weeks: PartnerId
    private OrderStatus $status;                    // ← in 2 weeks: SubscriptionStatus
    /** @var OrderLine[] */
    private array $lines;                           // ← in 2 weeks: does not exist

    public static function place(OrderId $id, CustomerId $customerId): self { /* domain events, invariants... */ }
}

// + OrderPlaced event, OrderRepository interface, PlaceOrderHandler...
// All of this code will be in the trash in 2 weeks.
:::

:::code{language="php" filename="src/Order.php"}
<?php
// ✅ Flat MVC - a pivot is cheap
// The entity changes, the controller gets adjusted, done.

#[ORM\Entity]
class Order {
    #[ORM\Id, ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $customerName;   // next sprint: partnerName - 1 rename

    #[ORM\Column(length: 50)]
    private string $status = 'new'; // next sprint: subscriptionStatus - 1 rename
}
:::
:::

:::callout{type="note"}
**Recommended alternatives:**

- **Flat MVC with Doctrine entities** – fast iterations, cheap changes.
- Once the domain stabilizes (3–6 months in production), it is time for a selective introduction of DDD patterns – see [Migrating from CRUD to DDD](/migrace-z-crud).
- The strategic tools of DDD (Event Storming, Context Mapping) pay off from the start, because they speed up understanding of the domain.
:::

## 22.04 3. A small team without domain experts {#small-team}

DDD rests on collaboration between developers and customers, product managers, and analysts,
that is, the people who understand the domain. Without them, you model the domain on your own, from your head, with no feedback.

The result is a model of how a developer imagines the business, not of how it actually runs.
That is the opposite of what DDD is for. Vaughn Vernon stresses in *Implementing Domain-Driven Design*
that without collaboration with domain experts, the Ubiquitous Language turns into mere technical jargon.

**The key difference from situation 7:** here you do not have domain experts on the team (a small team means developers
do everything). In situation 7 the missing experts are not the only problem: the domain itself is unclear, and nobody knows what to model.
The remedy differs too: here you need people, there you need knowledge.

:::callout{type="note"}
**Recommended alternatives:**

A layered architecture (Controller → Service → Repository) keeps the code structured without excessive abstraction. DDD comes in only once there is access to domain experts and time for [Event Storming](/event-storming).
:::

## 22.05 4. Data pipelines, ETL, and reporting systems {#data-pipeline}

The system loads data from external sources, transforms it, and stores it or builds reports from it.
It has no domain rules and no invariants. It moves data; it does not model a domain.

Aggregates protect invariants. If you have none, an aggregate is reduced to an empty wrapper with extra
overhead. Evans defines an aggregate as a *cluster of associated objects that we treat as a unit
for the purpose of data changes*. In the *DDD Reference* he adds that properties
and invariants are defined for the whole and that enforcing them is the root's job. A pipeline has nothing
to enforce: its rules live in the transformation step, not in the state of an object.

:::callout{type="note"}
**Recommended alternatives:**

- **A service layer with plain PHP objects** – simple classes for transformation, no aggregates.
- **Symfony Messenger** for asynchronous processing of pipeline steps – without the DDD overhead. How to use Messenger in practice is shown in the [chapter on CQRS](/cqrs).
- For larger pipelines, PHP has a ready-made tool: `flow-php/etl` offers a DataFrame API over CSV, JSON, XML, Parquet, and relational databases. That often saves you from writing your own transformation layer.
:::

## 22.06 5. A project with a lifespan under a year {#short-lived}

An internal tool, a landing page, a one-off migration, a prototype for a customer demo.
You write the code, use it, and throw it away.

The investment in DDD pays back on projects that live for years and grow. On short-lived projects
the team pays the price of DDD (time, complexity, the learning curve) without ever reaping
the benefits (maintainability, the ability to evolve).

**Why a year?** DDD requires an upfront investment: modeling the domain, building
the Ubiquitous Language, designing aggregates and Bounded Contexts. That investment typically starts
to pay back once the project grows and the team begins to benefit from clean domain boundaries.
Projects that end within a year never get there.

The one-year figure is this book's estimate, not a measured quantity. In the
<a href="https://martinfowler.com/bliki/DesignStaminaHypothesis.html" target="_blank" rel="noopener">Design Stamina Hypothesis</a>,
Fowler puts the payback line for design considerably lower, weeks rather than months. He adds himself
that it is a hypothesis: we cannot measure either productivity or design quality. The difference lies in the subject.
Fowler talks about design in general; this chapter is about the full tactical apparatus of DDD, which has a steeper learning
curve and a higher entry overhead.

In *Domain-Driven Design Distilled*, Vernon turns this into a choice of where to direct effort: no
organization can excel at everything, so it has to choose carefully what it wants to excel at.
If your project is not where that choice falls, a full tactical design does not pay off there.

:::callout{type="note"}
**Recommended alternatives:**

- **A plain Symfony controller + Doctrine** – the shortest path from a requirement to working code.
- If the project unexpectedly grows, refactoring plain code into DDD costs less than explaining why a short-lived project has 40 classes. The procedure is described in [Migrating from CRUD to DDD](/migrace-z-crud).
:::

## 22.07 6. The team does not know DDD and there is no time to learn {#no-knowledge}

DDD requires the team to understand concepts such as
[aggregates, Bounded Contexts, domain events, and repositories](/zakladni-koncepty).
Misunderstood DDD is worse than no DDD: it produces pseudo-DDD code
that carries added complexity without the architectural benefits. What such code
looks like in detail is shown in the anti-pattern catalog, in
[Anti-pattern: anemic domain model](/anti-vzory#anemicky-domenovy-model).

“We'll learn as we go” on a production project with a deadline is a recipe for technical debt
that will hurt for years.

:::callout{type="pattern"}
#### Pseudo-DDD: looks like DDD, but is not {#pseudo-ddd-heading}

:::code{language="php" filename="src/OrderAggregate.php"}
<?php
// ❌ Pseudo-DDD - the team “introduced DDD” without understanding it
// Result: a Doctrine entity renamed to “Aggregate”, the setter stayed

final class OrderAggregate  // ← just a renamed Entity, not a real aggregate
{
    private int $id;
    private string $status;

    // Setter – the aggregate protects no invariants, it only overwrites data
    public function setStatus(string $status): void
    {
        $this->status = $status;  // no validation, no domain rules
    }

    // The “Repository” is just a renamed EntityRepository
    // The “Command” is just a renamed DTO without a handler
    // The “Domain Event” gets dispatched, but nobody listens to it
}
:::

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (excerpt)"}
<?php
// ✅ Proper DDD - the aggregate protects invariants
// A shortened version of the canonical Order from the Aggregate Design chapter:
// constructor and cancellation.

final class Order extends AggregateRoot
{
    public private(set) OrderStatus $status;

    private function __construct(
        public readonly OrderId $id,
        public readonly CustomerId $customerId,
    ) {
        $this->status = OrderStatus::Draft;
    }

    public function cancel(string $reason, \DateTimeImmutable $when): void
    {
        // … saga lock and idempotency: see Aggregate Design

        // A cancellation cannot bring back a shipment that has been sent or delivered.
        if (in_array($this->status, [OrderStatus::Shipped, OrderStatus::Delivered], true)) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Cancelled->value,
            );
        }

        $this->status = OrderStatus::Cancelled;
        $this->record(new OrderCancelled($this->id, $this->customerId, $reason, $when));
    }
    // No setters - state changes only through explicit domain operations
}
:::
:::

:::callout{type="note"}
**Recommended alternatives:**

- A conventional architecture the team knows well – understandable code always beats a “correct” architecture that nobody understands.
- DDD can be tried out as an experiment on a side project or in a bounded part of the system, from which the experience spreads gradually. Evans has a name for this, the **Bubble Context**: a small context separated by an Anti-Corruption Layer that does not require a large commitment to DDD (*Getting Started with DDD When Surrounded by Legacy Systems*, 2013).
- Vernon's *Domain-Driven Design Distilled* has proven itself as a stepping stone – the most concise introduction to DDD concepts.
:::

## 22.08 7. The domain is unclear and experts are not available {#unclear-domain}

The customer does not know what they want. The requirements are vague. A domain expert either does not exist or
has no time to collaborate. You end up modeling without solid ground.

**The key difference from situation 3:** in situation 3, people are missing. You have a small team without access
to experts, but the domain itself may be clear (insurance, e-commerce…). Here **nobody
understands** the domain, not even the would-be experts. Requirements are still taking shape,
the concepts are not settled, and the domain rules change with every meeting.

DDD without knowledge of the domain is just renaming classes. “Order,” “Customer,” “Product” –
it looks like DDD, but the model does not reflect the real domain. A year from now, once you understand the domain,
you will rewrite everything anyway.

:::callout{type="note"}
**Recommended alternatives:**

- **Event Storming first** – before you write the first line of code, map the domain with the stakeholders. Without that, DDD has nothing to model. The procedure is described in the chapter [Event Storming and Domain Storytelling](/event-storming).
- When Event Storming is not possible, simple code takes over and DDD gets added later, once the domain is understood – see [Migrating from CRUD to DDD](/migrace-z-crud).
:::

## 22.09 Hybrid by subdomain type – DDD where it makes sense {#hybrid-subdomain}

The choice “all DDD or none” rarely matches the reality of a project. In *Learning Domain-Driven Design* (2021), Khononov
chooses the pattern for business logic by its complexity, with the subdomain type as a guide.
The simple logic of supporting and generic subdomains leads to Transaction Script, or to Active
Record when the data structures are complex. Complex logic, typically in the Core Domain, gets a Domain
Model, and when money or an audit trail is involved, its event-sourced form.

The table carries this heuristic over to Symfony: each Bounded Context gets as much DDD as
its [subdomain category](/subdomeny#tri-kategorie) calls for. “Lightweight DDD” in it is a simplification
made by this book, not Khononov's term:

| Subdomain type | Architectural style | Reason |
|---|---|---|
| **Core Domain** | Full DDD (tactical + strategic patterns, aggregates, events) | Competitive advantage, complex rules, high ROI on the investment in the model |
| **Supporting Subdomain** | Transaction Script or Active Record; in Doctrine, lightweight DDD (entity + repository, no aggregate boundaries) | Rules exist, but they do not differentiate. Full DDD is over-engineering. |
| **Generic Subdomain** | CRUD or SaaS (auth, notifications) | It brings no competitive advantage; it gets bought, or an off-the-shelf solution is used. |

Active Record in the table comes from environments where the framework provides it. Doctrine ORM 3 is
a Data Mapper and has no Active Record. The practical equivalent is a Doctrine entity with public
setters, operated by a thin service class. This is not an anemic model in Fowler's sense,
because no domain model is being built here at all: the logic deliberately lives in the service class as
a Transaction Script. Choosing a style per context is covered in the chapter
[Architectural Styles](/architektonicke-styly).

A concrete case: an insurer has **Core** Underwriting (DDD yes), **Supporting** Customer
Management (lightweight DDD), and **Generic** Notifications (CRUD or a SaaS such as Twilio).
Full DDD in all three contexts means triple the overhead. In two of the three,
that investment never pays back.

In a Symfony project, this shows in the structure of the monolith. `src/Underwriting/` has the full
DDD structure: Domain, Application, Infrastructure, aggregates, and events.
`src/Customer/` gets by with an Entity + Repository split. And `src/Notification/`
is pure EasyAdmin over Doctrine entities, or an external service altogether.

### Five questions about domain complexity {#complexity-heuristics}

You cannot tell the subdomain type from an org chart. Khononov offers questions for this that can be
asked directly in a session with a domain expert:

- Do the experts describe the system in CRUD terms (“we create a customer, we update an order”)? Then the logic is most likely simple.
- Do the rules revolve mainly around input validation? Simple as well.
- Are there nontrivial calculations and algorithms in the domain? Complex.
- Are there invariants that must hold at all times and across several objects? Complex.
- How many scenarios does a single operation have, and how high would the cyclomatic complexity of its code be?

The borderline case has its own rule: if a Supporting subdomain is complex and that complexity
has a business reason, it is most likely a Core subdomain in disguise. The opposite extreme is legitimate too.
A project does not have to have any Core subdomain, and then a full domain model pays off nowhere.

:::callout{type="warn"}
### Migration cost paradox {#migration-paradox-heading}

The standard decision is “new project → DDD from the start, legacy → leave it alone.”
The real context tends to be more complicated: legacy CRUD code grows into a complex domain,
but migrating all of the code to DDD is not realistic. That is the **migration cost paradox**:

- Maintaining an anemic legacy system costs a certain amount every year, and that amount grows over time.
- A big-bang rewrite to DDD costs a multiple of the annual cost at once and carries the risk of regressions.
- A gradual migration via the [Strangler Fig](/migrace-z-crud) comes out cheaper than a rewrite and is spread
  over time, but it drains productivity the whole way through.

A migration to DDD pays off economically only when the expected benefit over the remaining
lifetime of the system exceeds its cost by a sufficient margin. For a system with a year or two
of operation left, migration is a business decision, not a technical one.

Estimating the cost is the weakest part of the calculation. Three heuristics are more practical.
Verraes decides by the quality of the original design: what was designed well gets repaired;
what was designed badly gets replaced. Fowler adds a condition of ownership: the decision to sacrifice
an architecture belongs to the team that wrote it. And Spolsky reminds us what a rewrite from scratch
throws away: not code, but years of accumulated bug fixes.

Technical factors are not the only ones behind the decision either. During the migration, the system may be
replaced after an acquisition, merged into the buyer's platform, or shut down when the strategy
changes, and the work done is lost no matter how well it was done.
:::

### Pseudo-DDD – a warning against cargo cult {#pseudo-ddd-cargo-cult-heading}

The worst outcome is not “not using DDD.” It is **pseudo-DDD**: the team has the DDD directory
structure (`Domain/`, `Application/`, `Infrastructure/`) and uses the DDD vocabulary
in standups, but the domain model is anemic CRUD. The symptoms:

- Aggregates have getters, setters, and no behavior.
- Domain events get published, but no handler listens to them in the sense of
  domain logic, only for logging or auditing.
- Bounded Contexts exist as directories, but the team merely renamed them from the original
  technical split (`UserModule/` → `UserBoundedContext/`).
- Code review discussions are about “is this proper DDD” instead of “does this change protect
  an invariant.”

Pseudo-DDD has all the costs of DDD (more code, a learning curve) and none of the benefits
(invariants are not protected, the domain is not modeled). Fowler described the same balance sheet
for the anemic model, and pseudo-DDD is its ceremonial variant. In this state,
**an acknowledged CRUD is the better choice**. Remedy: admit that the domain has no complex logic, and simplify.

Evans has his own named answers to the question “where inside the system not to model.”
[Big Ball of Mud](/context-mapping#big-ball-of-mud) says to draw a boundary around the mess,
give it a name, and keep sophisticated modeling out of it.
[Separate Ways](/context-mapping#separate-ways) covers the second case: integration costs more
than it brings, so the contexts stay unconnected and each finds its own
simple solution. Both are strategic decisions, not resignation.

The details are covered in the [chapter on anti-patterns](/anti-vzory#anemicky-domenovy-model).

## 22.10 When DDD does make sense {#when-ddd-fits}

The conditions below are the other side of the decision tree's gates. Full tactical DDD
at the level of an entire project pays off when **all** of them hold:

| Condition | Why it matters | Real-world example |
|---|---|---|
| Complex domain logic (not just CRUD) | DDD protects invariants and models rules – without rules it has nothing to protect | Insurance policies with 50+ domain rules for approval, insurance claims with a workflow |
| The project will live and grow for years | The investment in architecture pays back only over a long enough horizon | A core banking system, ERP, a healthcare information system |
| Access to domain experts | The Ubiquitous Language and the model are built through collaboration – not out of thin air | An actuary, an experienced accountant, a warehouse manager – people who live the domain every day |
| The team understands DDD or has time to learn | Badly implemented DDD is worse than no DDD | The team has been through training, has at least one DDD project behind it, or has 2–3 months to ramp up |
| Multiple Bounded Contexts or microservices | DDD provides natural boundaries for decomposing the system | E-commerce with separate contexts: catalog, orders, payments, logistics |

One condition failing does not mean an automatic “no.” Full DDD then does not belong
in the whole system, and the decision moves to individual contexts according to their
[subdomain type](#hybrid-subdomain). Where most of the five conditions do not hold,
a simpler architecture is both the cheaper and the more honest choice.

The chapter can also be read the opposite way, so one last point: “no DDD” does not mean “no design.”
In *Domain-Driven Design Distilled*, Vernon cites Douglas Martin: the alternative to good
design is bad design, not no design. Flat MVC, a plain controller, and EasyAdmin all need
modules, boundaries, naming, and tests. Fowler says the same about an architecture you plan
to throw away one day: good modularity remains part of a healthy codebase even there.

The implementation of DDD in Symfony is covered in [Implementation in Symfony 8](/implementace-v-symfony),
and the problems of introducing it in [DDD in Practice – Where It Hurts](/ddd-v-praxi-kde-to-boli).
If you are introducing DDD gradually into an existing project, start with [Migrating from CRUD to DDD](/migrace-z-crud).

:::faq{}
- question: Is DDD worth it for a simple CRUD admin?
  answer: 'No. A CRUD admin that only maps a form to a database table lacks the domain logic DDD could protect. Putting aggregates, value objects, and repositories on top of plain “create/update/delete” adds complexity without matching value. In this situation, a direct CRUD implementation is the better choice, for example with EasyAdmin or API Platform. More in the <a href="#crud-admin">CRUD admin and a simple back office section</a>.'
- question: Does DDD make sense in a startup where the domain changes quickly?
  answer: 'Mostly not, as long as the startup is looking for product-market fit. DDD invests in precise modeling of the domain. When the domain gets overhauled every sprint, that investment is written off before it delivers any value. The more pragmatic path is to start with a simple architecture and introduce DDD selectively once the core of the product stabilizes and more use cases start sharing the same domain rules. The situation is analyzed in the <a href="#startup">Startup – the domain changes every sprint section</a>.'
- question: What if the team has no experience with DDD?
  answer: 'Without DDD experience, a team typically produces an anemic model: the tactical patterns (aggregates, repositories, events) are used as empty wrappers around CRUD logic, while strategic design is missing. The result is a complicated architecture without real benefits. If there is no time to learn, it is better to start with a clean, well-structured CRUD architecture and add DDD elements gradually, as domain complexity grows. A detailed analysis is in the <a href="#no-knowledge">section on a team that does not know DDD and has no time to learn</a>.'
- question: When does DDD make sense?
  answer: 'DDD pays off where several conditions come together. They include complex domain logic with many invariants, a long project horizon (years, not months), access to domain experts, and a team with enough experience or time to learn. Typical domains where DDD wins in the long run are core banking, insurance, healthcare, logistics, and regulated industries with rich rules. The decision should rest on the specific nature of the project and the team, not on the popularity of DDD. The decision criteria and domains are in the <a href="#when-ddd-fits">When DDD does make sense section</a>.'
:::

## 22.11 Sources and further reading {#zdroje}

:::callout{type="note"}
**Books:**

- **Eric Evans: Domain-Driven Design – Tackling Complexity in the Heart of Software**
  (Addison-Wesley, 2003, ISBN 978-0-321-12521-7).
  The foundational DDD book. Chapter 4, in the passage on Smart UI, acknowledges when a simpler approach is a reasonable choice.
- **Vaughn Vernon: Implementing Domain-Driven Design**
  (Addison-Wesley, 2013, ISBN 978-0-321-83457-7).
  A practical implementation of DDD with an emphasis on collaboration with domain experts.
- **Vaughn Vernon: Domain-Driven Design Distilled**
  (Addison-Wesley, 2016, ISBN 978-0-134-43442-1).
  A concise introduction to DDD – suitable for teams still weighing whether to adopt DDD.
- **Scott Millett, Nick Tune: Patterns, Principles, and Practices of Domain-Driven Design**
  (Wrox/Wiley, 2015, ISBN 978-1-118-71470-6).
  A detailed guide with practical patterns, including chapters on when DDD does not make sense.
- **Vlad Khononov: Learning Domain-Driven Design**
  (O'Reilly, 2021, ISBN 978-1-098-10013-1).
  The source of the heuristic that chooses a business logic pattern by its complexity and the subdomain type;
  the section on the hybrid approach by subdomain type is built on it.

**Articles:**

- <a href="https://martinfowler.com/bliki/BoundedContext.html" target="_blank" rel="noopener">Martin Fowler: BoundedContext</a>
  (2014) – a clear explanation of one of the main DDD concepts.
- <a href="https://martinfowler.com/bliki/AnemicDomainModel.html" target="_blank" rel="noopener">Martin Fowler: AnemicDomainModel</a>
  (2003) – why a domain model without behavior, with its logic in a service layer, is an anti-pattern.
- <a href="https://martinfowler.com/bliki/DesignStaminaHypothesis.html" target="_blank" rel="noopener">Martin Fowler: Design Stamina Hypothesis</a>
  (2007) – when the investment in design pays back and why that remains a hypothesis.
- <a href="https://martinfowler.com/bliki/SacrificialArchitecture.html" target="_blank" rel="noopener">Martin Fowler: Sacrificial Architecture</a>
  (2014) – when it is legitimate to sacrifice an architecture and what has to remain even then.
- <a href="https://verraes.net/2016/04/repair-replace-heuristic-for-legacy-software/" target="_blank" rel="noopener">Mathias Verraes: The Repair/Replace Heuristic for Legacy Software</a>
  (2016) – repair or replace; the quality of the original design decides.
- <a href="https://www.joelonsoftware.com/2000/04/06/things-you-should-never-do-part-i/" target="_blank" rel="noopener">Joel Spolsky: Things You Should Never Do, Part I</a>
  (2000) – what gets lost in a rewrite from scratch.
- <a href="https://domainlanguage.com/wp-content/uploads/2016/04/GettingStartedWithDDDWhenSurroundedByLegacySystemsV1.pdf" target="_blank" rel="noopener">Eric Evans: Getting Started with DDD When Surrounded by Legacy Systems</a>
  (2013) – four strategies for legacy systems, including the Bubble Context.
:::
