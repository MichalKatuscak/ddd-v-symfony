---
route: lesser_known_patterns
path: /en/supporting-tactical-patterns
title: 'Supporting Tactical Patterns: Specifications, Domain Services, Factories, and Modules'
page_title: "Specification, Factory, Domain Service, and Module | DDD Symfony"
meta_description: "Four supporting tactical DDD patterns: Specification for composing rules, Domain Service, Factory for complex aggregate creation, and Module. With Symfony 8 examples."
meta_keywords: "specification pattern, domain service, factory, module, DDD, tactical design, Eric Evans, Vernon, PoEAA, phparkitect, Symfony 8, PHP 8.4, Doctrine criteria, double dispatch, ubiquitous language, anemic model"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-11-22
breadcrumb_name: Supporting Tactical Patterns
schema_type: TechArticle
schema_headline: "Supporting Tactical Patterns: Specifications, Domain Services, Factories, and Modules"
chapter_number: "08"
category: Tactics
deck: "Alongside entities, value objects, and aggregates, Evans's book contains four more tactical patterns that practice often skips: <strong>Specification</strong> for rules expressed as standalone predicates, <strong>Domain Service</strong> for behavior that belongs to no entity, <strong>Factory</strong> for complex aggregate creation, and <strong>Module</strong> for organizing code. Each comes with PHP 8.4 examples, anti-patterns, and comparisons."
reading_time: 38
difficulty: 3
github_examples: Chapter12_LesserPatterns
---

The chapter [DDD Building Blocks](/zakladni-koncepty) covered **entities**, **value objects**, **aggregates**, and, only briefly, **domain services** and **factories**. Evans, however, devotes dozens of pages in Parts II and III to services, factories, specifications, and modules. Guides tend to skip them or confuse them with other patterns. This chapter shows when they are useful, how to write them in PHP 8.4, and what misusing them costs.

All four patterns come straight from Evans's book. **Specification** (ch. 9) turns domain predicates into composable objects. **Domain Service** (ch. 5) captures logic that has no natural owner among entities and value objects. **Factory** encapsulates the creation of aggregates with complex invariants (ch. 6; in Vernon, ch. 11). **Module** (also ch. 5) organizes code according to the Ubiquitous Language.

## 08.01 Why these patterns get overlooked {#proc-prehlizime}

Most online DDD guides stop at the aggregate. A developer who can tell an entity from a value object and understands invariants feels in command of tactical design. Specification, Domain Service, Factory, and Module then look like needless abstraction, because the same thing can be written with an `if`, a static method, or a plain package in `src/`. That intuition is misleading.

A small project can do without these patterns. In a non-trivial domain, which is where DDD pays off, their absence leads to bloated aggregates, an anemic model, and duplicated rules. The code then stops reflecting the structure of the domain. The patterns also build on one another, as section [08.06](#vztahy) shows.

:::callout{type="note"}
### What to expect from this chapter {#prehled-heading}

Each pattern goes through the same four questions: what exactly it is according to Evans and Vernon, when to use it, when not to (anti-patterns and over-engineering), and what it looks like in Symfony 8 and PHP 8.4. Domain Service adds a comparison with Application and Infrastructure Services.
:::

## 08.02 Specification Pattern {#specification}

### What it is {#spec-definice}

A **Specification** is a standalone object that encapsulates a single boolean predicate over a domain object – typically the answer to the question “does this aggregate satisfy a particular rule?” The minimal interface:

:::code{language="php" filename="src/SharedKernel/Domain/Specification/Specification.php (core of the pattern)"}
interface Specification
{
    public function isSatisfiedBy(mixed $candidate): bool;
}
:::

The interface is trivial; the decision behind it is not. Every rule of the domain language gets its own class with a descriptive name: *“the customer is premium,”* *“the order qualifies for free shipping,”* *“the invoice is overdue.”* The rule stops being a combination of `if`s in the service layer and becomes a **named element of the Ubiquitous Language**.

Evans and Fowler formally described the pattern in their joint 1997 paper *Specifications* [[martinfowler.com]](https://martinfowler.com/apsupp/spec.pdf); Evans later included it in *Domain-Driven Design* (2003), chapter 9, *Making Implicit Concepts Explicit*. Both texts start from the same premise: a rule that recurs in the domain deserves its own name and its own type.

One note on sources. The distilled *DDD Reference* (2015) no longer contains Specification. Under *Building Blocks of a Model-Driven Design*, Evans lists Layered Architecture, Entities, Value Objects, Domain Events, Services, Modules, Aggregates, Repositories, and Factories. So it is not only practice that skips the pattern; it also dropped out of the author's own summary.

### When to use it {#spec-kdy}

The original paper names three uses of the pattern. **Selection** picks a subset of objects by a criterion and can refresh the selection at any time. **Validation** checks that an object is fit for a given purpose. **Construction-to-order** describes what an object should look like without dealing with how to produce it; a candidate can then be built to order from the description. In a Symfony project, these uses show up in four typical situations:

1. **Complex domain rules that need to be composed.** If the same motif keeps returning in different parts of the application in different combinations – “*premium AND in the EU*” here, “*premium OR has a discount code*” there – composition through Specification saves duplication and keeps the rules consistent.
2. **Rules usable both in the domain and in the repository.** The same specification answers “*does this particular object satisfy the rule?*” (an in-memory predicate) and also returns every object in the database that satisfies it (a query). Both forms of the rule (PHP and a Doctrine query) live together in one class; the repository receives the specification as a query parameter (see [Specification as a Doctrine query](#spec-doctrine)).
3. **Rules composed at runtime.** A promo code in the admin UI has the conditions *“valid for purchases over CZK 1,000 in the Czech Republic and Slovakia, except clearance items.”* The domain represents it as an instance of `AndSpecification` composed of N sub-rules read from the database.
4. **An aggregate validation rule.** The aggregate does not check everything itself in setters; it delegates to a specification that can be read and tested on its own.

The paper adds three implementation strategies that differ in cost. A *Hard Coded Specification* is one class per rule, with no parameters – cheap, but it grows with the number of rules. A *Parameterized Specification* builds the rule at runtime from values; that is exactly what item 3 does with the promo code read from the database. A *Composite Specification* adds `and`, `or`, and `not` nodes and reads the rule as an expression. Evans and Fowler state its cost too: the composite is flexible without a pile of specialized classes, but it requires an investment in a framework. The rest of this section shows that framework so you can see what the investment involves.

### When not to use it {#spec-kdy-ne}

Specification has a non-trivial cost: every rule means a new class, a new file, and a new test. It does not fit:

- Trivial conditions that occur **once** and contain **a single if**: `if ($order->totalAmount()->amountInCents > 100_000)` does not need its own class.
- Rules that are actually **part of an aggregate invariant** (and therefore belong directly in it as a private method).
- Configuration and technical flags – a Specification should represent a *domain* rule, not the condition *“has the feature flag enabled.”*

The Evans and Fowler paper has its own section, *When Not to Use Specification*, and its criterion is sharper than the list above. If an object represents an actual domain entity rather than placing conditions on another, possibly hypothetical, entity, the pattern does not belong there. The authors illustrate this with the pair *Route* and *Route Specification*: a route is something the domain knows and that has identity. A route specification only describes what kind of route would qualify – no such route needs to exist yet.

:::callout{type="warn"}
### Anti-pattern: a Specification for every comparison {#spec-anti-heading}

Someone who has just discovered the pattern often creates classes `OrderTotalGreaterThanSpecification`, `OrderTotalLessThanSpecification`, and `OrderTotalEqualsSpecification` with one line of code in each. That is over-engineering: the names stop being domain names and turn into generic predicates, and the domain can no longer be read from the code.

The difference lies in the level at which the class sits. The domain name belongs to the *resulting* specification – the one you pass around and that answers the whole question. Generic parameterized leaves inside a composite are fine; Evans and Fowler assume exactly such nodes in *Composite Specification*, and their own example is `MaximumTemperatureSpecification`. The problem starts when a generic predicate leaks out and becomes the interface through which the domain asks its questions.
:::

### Composition through combinators {#spec-diagram}

The value of the pattern comes from **composition** through the boolean combinators `and`, `or`, and `not`. Instead of a tangle of `if`s and `else`s, you get an algebraic expression over named atoms. The class hierarchy:

:::diagram{fig="08.2-A" title="Specification Pattern: composing boolean logic" src="images/diagrams/16_lesser_patterns/specification_compose.svg"}
:::

### Interface and abstract composite {#spec-interface}

The full interface exposes all three combinators. It extends the single-method version from the start of the section and replaces it for the rest of the chapter. An abstract class then implements the combinators through `AndSpecification`, `OrSpecification`, and `NotSpecification`:

:::code{language="php" filename="src/SharedKernel/Domain/Specification/Specification.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain\Specification;

/**
 * Domain specification – a first-class object encapsulating a boolean predicate.
 *
 * @template T
 */
interface Specification
{
    /** @param T $candidate */
    public function isSatisfiedBy(mixed $candidate): bool;

    /**
     * @param Specification<T> $other
     * @return Specification<T>
     */
    public function and(self $other): self;

    /**
     * @param Specification<T> $other
     * @return Specification<T>
     */
    public function or(self $other): self;

    /** @return Specification<T> */
    public function not(): self;
}
:::

Concrete specifications do not implement the combinators; the abstract class supplies them:

:::code{language="php" filename="src/SharedKernel/Domain/Specification/CompositeSpecification.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain\Specification;

/**
 * @template T
 * @implements Specification<T>
 */
abstract class CompositeSpecification implements Specification
{
    /** @param T $candidate */
    abstract public function isSatisfiedBy(mixed $candidate): bool;

    public function and(Specification $other): Specification
    {
        return new AndSpecification($this, $other);
    }

    public function or(Specification $other): Specification
    {
        return new OrSpecification($this, $other);
    }

    public function not(): Specification
    {
        return new NotSpecification($this);
    }
}
:::

:::code{language="php" filename="src/SharedKernel/Domain/Specification/AndSpecification.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain\Specification;

/**
 * @template T
 * @extends CompositeSpecification<T>
 */
final class AndSpecification extends CompositeSpecification
{
    /**
     * @param Specification<T> $left
     * @param Specification<T> $right
     */
    public function __construct(
        private readonly Specification $left,
        private readonly Specification $right,
    ) {}

    public function isSatisfiedBy(mixed $candidate): bool
    {
        return $this->left->isSatisfiedBy($candidate)
            && $this->right->isSatisfiedBy($candidate);
    }
}
:::

:::code{language="php" filename="src/SharedKernel/Domain/Specification/OrSpecification.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain\Specification;

/**
 * @template T
 * @extends CompositeSpecification<T>
 */
final class OrSpecification extends CompositeSpecification
{
    /**
     * @param Specification<T> $left
     * @param Specification<T> $right
     */
    public function __construct(
        private readonly Specification $left,
        private readonly Specification $right,
    ) {}

    public function isSatisfiedBy(mixed $candidate): bool
    {
        return $this->left->isSatisfiedBy($candidate)
            || $this->right->isSatisfiedBy($candidate);
    }
}
:::

:::code{language="php" filename="src/SharedKernel/Domain/Specification/NotSpecification.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain\Specification;

/**
 * @template T
 * @extends CompositeSpecification<T>
 */
final class NotSpecification extends CompositeSpecification
{
    /** @param Specification<T> $inner */
    public function __construct(private readonly Specification $inner) {}

    public function isSatisfiedBy(mixed $candidate): bool
    {
        return !$this->inner->isSatisfiedBy($candidate);
    }
}
:::

### Domain specification {#spec-domain}

Three concrete rules from the Ordering context stand on this skeleton. Each carries a descriptive domain name and inherits the `and`/`or`/`not` combinators.

The specifications read `totalAmount()`, `customerId`, and `shippingAddress` from the aggregate. The canonical `Order` from [Aggregate Design](/navrh-agregatu#symfony-doctrine) has the first two, but not the third. That chapter shows `ShippingAddress` only as an embeddable value object, and the aggregate does not carry it. The examples here assume an order extended with the property `public readonly ShippingAddress $shippingAddress`. The factory variant in [section 08.04](#factories) has no address – each example extends the canonical `Order` only with what its pattern needs.

:::code{language="php" filename="src/Ordering/Domain/Specification/EligibleForFreeShipping.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Specification;

use App\Ordering\Domain\Model\Order;
use App\SharedKernel\Domain\Money;
use App\SharedKernel\Domain\Specification\CompositeSpecification;

/**
 * The order qualifies for free shipping if its total value
 * reaches or exceeds the set threshold.
 *
 * @extends CompositeSpecification<Order>
 */
final class EligibleForFreeShipping extends CompositeSpecification
{
    public function __construct(private readonly Money $threshold) {}

    public function isSatisfiedBy(mixed $candidate): bool
    {
        assert($candidate instanceof Order);

        $total = $candidate->totalAmount();

        return $total->currency === $this->threshold->currency
            && $total->amountInCents >= $this->threshold->amountInCents;
    }
}
:::

:::code{language="php" filename="src/Ordering/Domain/Specification/InEUCountry.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Specification;

use App\Ordering\Domain\Model\Order;
use App\SharedKernel\Domain\Specification\CompositeSpecification;

/**
 * The order's shipping address is in an EU member state.
 * The list of countries is part of the rule – the specification
 * needs no input from outside.
 *
 * @extends CompositeSpecification<Order>
 */
final class InEUCountry extends CompositeSpecification
{
    private const array EU_COUNTRIES = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR',
        'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL',
        'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
    ];

    public function isSatisfiedBy(mixed $candidate): bool
    {
        assert($candidate instanceof Order);

        return in_array(
            $candidate->shippingAddress->countryCode,
            self::EU_COUNTRIES,
            true,
        );
    }
}
:::

:::code{language="php" filename="src/Ordering/Domain/Specification/NotInBlacklist.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Specification;

use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\SharedKernel\Domain\Specification\CompositeSpecification;

/**
 * The customer is not on the domain blacklist (e.g., fraud detection).
 *
 * @extends CompositeSpecification<Order>
 */
final class NotInBlacklist extends CompositeSpecification
{
    /** @param list<CustomerId> $blacklist */
    public function __construct(private readonly array $blacklist) {}

    public function isSatisfiedBy(mixed $candidate): bool
    {
        assert($candidate instanceof Order);

        foreach ($this->blacklist as $blocked) {
            if ($blocked->equals($candidate->customerId)) {
                return false;
            }
        }

        return true;
    }
}
:::

The `assert($candidate instanceof Order)` call in the examples narrows the type for static analysis, not for runtime. With `zend.assertions=-1`, it is not even compiled in production, so it is no runtime safeguard. The real check comes from the `@template T` type parameter together with PHPStan or Psalm, which verify the composition statically.

### Composition in the application layer {#spec-compose}

The marketing campaign *“free shipping for purchases from CZK 1,000 in the EU, except for blacklisted customers”* is a trio of atomic specifications joined by the `and` combinator. Instead of a triple-nested `if`, you get one readable expression:

:::code{language="php" filename="src/Ordering/Application/Service/FreeShippingPolicy.php + Application/BlacklistRegistry.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Service;

use App\Ordering\Application\BlacklistRegistry;
use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\Specification\EligibleForFreeShipping;
use App\Ordering\Domain\Specification\InEUCountry;
use App\Ordering\Domain\Specification\NotInBlacklist;
use App\SharedKernel\Domain\Currency;
use App\SharedKernel\Domain\Money;

final class FreeShippingPolicy
{
    public function __construct(private readonly BlacklistRegistry $blacklist) {}

    // The policy answers; it does not change state. What to do with the entitlement
    // (zero shipping cost, a discount line) is decided by the checkout handler that calls it.
    public function isEligible(Order $order): bool
    {
        // CZK 1,000 in hellers – Money holds the amount as an integer.
        $promo = (new EligibleForFreeShipping(new Money(100_000, Currency::CZK)))
            ->and(new InEUCountry())
            ->and(new NotInBlacklist($this->blacklist->all()));

        return $promo->isSatisfiedBy($order);
    }
}

// --- src/Ordering/Application/BlacklistRegistry.php ---
namespace App\Ordering\Application;

use App\Ordering\Domain\ValueObject\CustomerId;

// Port: the Infrastructure layer supplies the list of blacklisted customers
// (fraud detection, a manually maintained list). The specification receives a ready list.
interface BlacklistRegistry
{
    /** @return list<CustomerId> */
    public function all(): array;
}
:::

In a test, the rule can be broken down into atoms and each one verified separately. When the product team decides the blacklist should no longer be checked, one line disappears from the composition, and nobody has to read through a tight `if` deep in the service layer.

The policy returns a `bool` and leaves the aggregate alone. The checkout handler consumes the result: it puts zero shipping cost into the price calculation or records it as a discount line. The canonical `Order` therefore needs no extra method, and the specification stays a pure query over state.

### Two patterns from the paper that never caught on {#spec-subsumption}

The *Specifications* paper contains two follow-up patterns that made it into neither the books nor PHP practice. Both address a question that `isSatisfiedBy()` cannot answer.

**Subsumption** compares specifications with each other instead of a specification with a candidate. The `isGeneralizationOf()` method answers whether one rule is more general than another. It is used for matching supply with demand, where you describe both sides with a specification and no concrete object exists yet.

**Partially Satisfied Specification** adds `remainderUnsatisfiedBy()`, which returns the remaining specification – that is, what is still left to satisfy. Instead of `false`, the user gets the answer “missing a shipping address in the EU.”

The method belongs in the `Specification` interface, not only in the composite: `AndSpecification` calls it on its children, which it knows only as `Specification`. `CompositeSpecification` supplies a default body, so leaf specifications do not have to add anything:

:::code{language="php" filename="src/SharedKernel/Domain/Specification/Specification.php + CompositeSpecification.php (extension with the remainder specification)"}
// The interface keeps and/or/not from the full interface above; only a fifth method is added.
interface Specification
{
    /** @param T $candidate */
    public function isSatisfiedBy(mixed $candidate): bool;

    /**
     * @param Specification<T> $other
     * @return Specification<T>
     */
    public function and(self $other): self;

    /**
     * @param Specification<T> $other
     * @return Specification<T>
     */
    public function or(self $other): self;

    /** @return Specification<T> */
    public function not(): self;

    /**
     * Returns a specification describing what the candidate has not yet satisfied,
     * or null if it has satisfied everything.
     *
     * @param T $candidate
     * @return Specification<T>|null
     */
    public function remainderUnsatisfiedBy(mixed $candidate): ?Specification;
}


abstract class CompositeSpecification implements Specification
{
    // Default implementation for leaves and composites
    public function remainderUnsatisfiedBy(mixed $candidate): ?Specification
    {
        return $this->isSatisfiedBy($candidate) ? null : $this;
    }
}
:::

:::code{language="php" filename="src/SharedKernel/Domain/Specification/AndSpecification.php (addition)"}
public function remainderUnsatisfiedBy(mixed $candidate): ?Specification
{
    $left = $this->left->remainderUnsatisfiedBy($candidate);
    $right = $this->right->remainderUnsatisfiedBy($candidate);

    if ($left !== null && $right !== null) {
        return new self($left, $right);
    }

    return $left ?? $right;
}
:::

Every combinator has to implement the method, and for `or` and `not` the answer is no longer unambiguous. The benefit is just as clear: a form or an API returns a rejection reason derived from the rule that decided, instead of a hand-written message that drifts away from the logic over time.

### Specification as a Doctrine query {#spec-doctrine}

A specification also serves in a **second role** – as a query parameter for the repository. Instead of a method like `findEligibleForFreeShippingInEU(): array`, which would multiply with every new combination of rules, the repository receives *any* specification, turns it into a query, and returns the result. The specification carries the rule; the repository knows how to translate it into persistence.

This collaboration is often called **double dispatch**, but in the strict sense the term fits only Evans's variant from chapter 9. There, the repository passes itself to the specification (`satisfyingElementsFrom($this)`), and the specification calls back the repository's specialized query method. The variant in this section has no callback: the repository asks the specification for an expression and runs it itself.

One thing decides the design: what the specification returns. Mutating a passed-in `QueryBuilder` is tempting, but it leads to a dead end: a method with a `void` return type cannot be composed, so `or` and `not` cannot be translated. Doctrine has its own intermediate representation for this. `Doctrine\Common\Collections\Criteria` builds expressions through `Criteria::expr()` and offers `eq`, `neq`, `gt`, `gte`, `lt`, `lte`, `in`, `notIn`, `contains`, `startsWith`, `endsWith`, `isNull`, `memberOf`, and the combinators `andX`, `orX`, and `not`. The specification therefore returns an **expression**, not a side effect:

:::code{language="php" filename="src/SharedKernel/Domain/Specification/QuerySpecification.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain\Specification;

use Doctrine\Common\Collections\Expr\Expression;

/**
 * A specification that can express its rule as a Doctrine expression.
 * The specification knows the rule; the repository knows how to run
 * the expression against the database.
 *
 * @template T
 * @extends Specification<T>
 */
interface QuerySpecification extends Specification
{
    public function toExpression(): Expression;
}
:::

:::code{language="php" filename="src/Ordering/Domain/Specification/EligibleForFreeShipping.php (extended version)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Specification;

use App\Ordering\Domain\Model\Order;
use App\SharedKernel\Domain\Money;
use App\SharedKernel\Domain\Specification\CompositeSpecification;
use App\SharedKernel\Domain\Specification\QuerySpecification;
use Doctrine\Common\Collections\Criteria;
use Doctrine\Common\Collections\Expr\Expression;

/**
 * @extends CompositeSpecification<Order>
 * @implements QuerySpecification<Order>
 */
final class EligibleForFreeShipping extends CompositeSpecification implements QuerySpecification
{
    public function __construct(private readonly Money $threshold) {}

    public function isSatisfiedBy(mixed $candidate): bool
    {
        assert($candidate instanceof Order);

        $total = $candidate->totalAmount();

        return $total->currency === $this->threshold->currency
            && $total->amountInCents >= $this->threshold->amountInCents;
    }

    public function toExpression(): Expression
    {
        return Criteria::expr()->andX(
            Criteria::expr()->eq('totalCurrency', $this->threshold->currency->value),
            Criteria::expr()->gte('totalAmount', $this->threshold->amountInCents),
        );
    }
}
:::

The query form assumes that the order holds its total in the mapped properties `totalAmount` and `totalCurrency`. The canonical `Order` computes the sum from its items at runtime, and `Criteria` works only with mapped properties, so without such denormalization the query has nothing to filter on.

The repository then exposes a general `match()` method. `Doctrine\ORM\EntityRepository` implements the `Selectable` interface, so it can run `Criteria` directly:

:::code{language="php" filename="src/Ordering/Infrastructure/Repository/DoctrineOrderRepository.php (excerpt: match via specification)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Repository;

use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\Repository\OrderRepository;
use App\SharedKernel\Domain\Specification\QuerySpecification;
use Doctrine\Common\Collections\Criteria;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineOrderRepository implements OrderRepository
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    /**
     * @param QuerySpecification<Order> $spec
     * @return list<Order>
     */
    public function match(QuerySpecification $spec): array
    {
        $criteria = new Criteria($spec->toExpression());

        return array_values(
            $this->em->getRepository(Order::class)->matching($criteria)->toArray(),
        );
    }
}
:::

The same `Criteria` also works over an in-memory `ArrayCollection`, because the collection implements the `Selectable` interface just like the repository. When a query needs a join or ordering across an association, the expression goes into a `QueryBuilder` through `addCriteria()`, and the rest of the query stays hand-written. The join follows an association inside the aggregate; the order refers to the customer only through `CustomerId`:

:::code{language="php" filename="src/Ordering/Infrastructure/Repository/DoctrineOrderRepository.php (fragment)"}
/**
 * @param QuerySpecification<Order> $spec
 * @return list<Order>
 */
public function matchWithItems(QuerySpecification $spec): array
{
    return $this->em->createQueryBuilder()
        ->select('o', 'i')
        ->from(Order::class, 'o')
        ->join('o.items', 'i')
        ->addCriteria(new Criteria($spec->toExpression()))
        ->getQuery()
        ->getResult();
}
:::

Both roles of the specification (the in-memory predicate and the translation into a query) sit in one class. When the PHP and database forms start to diverge, code review shows it on a single screen. Nothing enforces their agreement, though – they are two independent implementations of the same rule. The safeguard is a contract test: over the same set of test data, it verifies that `isSatisfiedBy()` marks the same objects that `match()` returns from the database. When the two versions drift apart, the test fails before production does.

Benjamin Eberlei described the path from a repository with too many methods, through Doctrine `Criteria`, to specifications in *On Taming Repository Classes in Doctrine* (2013). His specifications modify a passed-in `QueryBuilder`, which is the variant this section abandons for the sake of composition; the `happyr/doctrine-specification` package also grew out of his article. Kévin Gomez followed up with *On Taming Repository Classes in Doctrine… Among other things* (February 7, 2015).

### Limits: what Criteria can and cannot handle {#spec-query-kombinatory}

Because the specification returns an expression, the combinators translate as directly as the predicate: `AndSpecification` to `andX`, `OrSpecification` to `orX`, and `NotSpecification` to `not`.

:::code{language="php" filename="src/SharedKernel/Domain/Specification/AndSpecification.php (addition)"}
// The class declaration gains the interface; otherwise match() rejects it as input:
// final class AndSpecification extends CompositeSpecification implements QuerySpecification

public function toExpression(): Expression
{
    if (!$this->left instanceof QuerySpecification
        || !$this->right instanceof QuerySpecification
    ) {
        throw new \LogicException(
            'Only a composition of QuerySpecification can be translated into a query.',
        );
    }

    return Criteria::expr()->andX(
        $this->left->toExpression(),
        $this->right->toExpression(),
    );
}
:::

The combinator implements `QuerySpecification`, but its operands do not have to be query specifications. The type check on the input of `match()` therefore does not reach the leaves, and a mismatch surfaces only as a runtime exception. In exchange, `or` and `not` can be composed too, not only conjunction.

Static analysis, on the other hand, is stricter than runtime. The `and()` method in `CompositeSpecification` declares the return type `Specification`, so both PHPStan and Psalm reject the composed specification as input to `match()`, even though it passes at runtime. The caller narrows the type itself, for example with `assert($promo instanceof QuerySpecification)` before calling `match()`.

There is also no risk of parameter-name collisions, which a manual `setParameter()` in a QueryBuilder invites: `Criteria` generates its own placeholders, so two sub-specifications with the same threshold value do not overwrite each other.

The real limits lie elsewhere. `Criteria` compares strictly in `eq` and `neq`, so comparing `DateTimeImmutable` instances behaves differently than in SQL. Custom DQL functions, joins, aggregations, and subqueries cannot be expressed. Fields in the expression refer to entity properties, not columns, so a rule over an association cannot get into the expression without `addCriteria()` and a manual join. For such a query, the right choice remains a dedicated repository method (`findOrdersEligibleForPromo()`) that writes the rule directly in DQL and is tied to the in-memory specification by a contract test.

The whole framework from this section also exists ready-made. `happyr/doctrine-specification` supports Doctrine ORM 3 and extends the repository with `match()`; rules are composed through `Spec::andX()` and `Spec::orX()`. It also separates filtering from result modifiers (ordering, hydration), which the hand-rolled skeleton in this chapter cannot do. The examples above explain what the package does internally. In a project where specifications are not the subject of teaching, the package is the cheaper choice.

For a deep theoretical grounding of the pattern: Evans, E., *Domain-Driven Design* (2003), chapter 9, *Making Implicit Concepts Explicit*; Evans & Fowler, the paper *Specifications* (1997), available at martinfowler.com. Practical application to aggregates: Vernon, V., *Implementing Domain-Driven Design* (2013). For the Doctrine part: Eberlei, B., *On Taming Repository Classes in Doctrine* (2013); Gomez, K., *On Taming Repository Classes in Doctrine… Among other things* (2015), and the `doctrine/collections` documentation on `Criteria` and `Selectable`.

## 08.03 Domain Services {#domain-services}

[DDD Building Blocks](/zakladni-koncepty#domain-services) introduces the domain service, and [Implementation in Symfony 8](/implementace-v-symfony) shows how to register it in the container. This section is about the decision criteria: when a service should exist, when it is only logic torn out of an entity, and where the boundary with the Application layer runs.

### What it is {#ds-definice}

A **Domain Service** is a stateless object with domain logic that **has no natural owner** among the model's entities and value objects. In chapter 5 of *Domain-Driven Design* (2003), Eric Evans sums up the criterion in three points: the operation relates to a domain concept, but (1) it does not belong to any entity or value object as their natural method, (2) its interface is made up of other elements of the domain model, and (3) it has no state of its own.

The signal is an operation that no entity could take on without having to know too much about the other one.

### When to use it {#ds-kdy}

Evans's example is the **Funds Transfer**, moving money between two accounts. Neither account knows the other, and neither is the natural owner of the operation; the transfer is a domain concept in its own right. Similarly, a **pricing engine** computes an order's price from pricing rules, the customer segment, the cart, and a coupon, and none of these objects owns the calculation. **Credit scoring** has the same nature: the answer to *“is this customer eligible for loan X?”* emerges from a combination of several factors.

The fourth typical case is a **coordinator of two aggregates** – an operation over two aggregates, neither of which may know the other's details. If it changes both, it runs into the “one aggregate per transaction” rule (see the note after the example below).

### When not to use it {#ds-kdy-ne}

Domain Service is the most frequently misused pattern in DDD. Developers used to classic layered architecture reflexively create `OrderService`, `CustomerService`, and `InvoiceService`, move the logic out of the entities into them, and produce an [anemic domain model](/anti-vzory).

Before a Domain Service is created, go through three questions:

1. **Does this operation naturally belong to some entity?** (= it is behavior over a single identity, and the aggregate can perform it without outside help) – if so, it does *not* belong in a Domain Service.
2. **Is it really a domain operation, or an application one?** A Domain Service contains domain rules. An Application Service coordinates (transactions, authorization, events). If your “domain” service would have to call `EntityManager->flush()`, it is an Application Service.
3. **Is it rather an infrastructure detail?** Sending an email, hashing a password, reading from an external API – these are not domain operations but infrastructure.

### Example: MoneyTransferService {#ds-priklad}

A bank transfer from a source account to a target account. The logic belongs neither in `$from` (it does not know `$to`) nor in `$to` (it does not know `$from`); it is a domain operation without a natural owner:

:::code{language="php" filename="src/Banking/Domain/Service/MoneyTransferService.php"}
<?php

declare(strict_types=1);

namespace App\Banking\Domain\Service;

use App\Banking\Domain\Account;
use App\Banking\Domain\Exception\InsufficientFundsException;
use App\Banking\Domain\TransferReference;
use App\SharedKernel\Domain\Money;

/**
 * Domain Service – transferring money between two accounts.
 *
 * The operation belongs to neither account, because one of them must not know
 * the other: aggregates are autonomous. This is domain logic (validating
 * available funds, checking the limit), not application coordination.
 *
 * Stateless – it holds nothing between calls and changes only the aggregates it receives.
 */
final class MoneyTransferService
{
    public function transfer(
        Account $from,
        Account $to,
        Money $amount,
        TransferReference $reference,
        \DateTimeImmutable $when,
    ): void {
        if (!$from->canWithdraw($amount, $when)) {
            throw InsufficientFundsException::onAccount($from->id(), $amount);
        }

        if ($from->currency() !== $to->currency()) {
            // A bare \DomainException is a shortcut; a real project uses a named exception.
            throw new \DomainException(
                'Currency mismatch – use FxTransferService for cross-currency transfers.',
            );
        }

        $from->withdraw($amount, $reference, $when);
        $to->deposit($amount, $reference, $when);
    }
}
:::

You can recognize a “real” Domain Service by three traits:

1. **No state** – the class keeps nothing of its own between calls. It works with the objects it receives as parameters.
2. **No persistence calls** – `$from->withdraw()` and `$to->deposit()` mutate the state of the aggregates, but saving them is left to the Application Service or command handler. A Domain Service never calls `$em->flush()`.
3. **It throws domain exceptions** – `InsufficientFundsException`, or a bare `\DomainException` as an acknowledged shortcut – not `\RuntimeException` or HTTP status codes.

The example follows Evans's account: the service changes both accounts, and the handler that calls it saves them in one transaction. The [Aggregate Design](/navrh-agregatu#transactional-consistency) chapter presents the same transfer as an anti-pattern because it breaks the “one aggregate per transaction” rule. It holds up where the team deliberately chooses one of the exceptions described in the section [When to break the rule](/navrh-agregatu#breaking-the-rule). Otherwise, the domain service keeps only the decision (sufficient funds, matching currencies), and a saga splits the transfer itself into two transactions.

The first trait is often tightened into “a domain service must not have a repository in its constructor.” As a rule, that does not hold up, and the sources disagree on it. Vladimir Khorikov distinguishes between a *pure* and an *impure* domain service: the latter reaches into an external system because the domain decision cannot be made without it. Matthias Noback places the repository interface in the Domain layer precisely because domain code is supposed to work with it. Vernon's objection, the one most often cited in this debate, is also aimed at injecting a repository into an **aggregate**, not into a service.

The practical guideline is therefore not a ban. Before a service gets a repository, it pays to consider whether the caller should supply the data instead. A service that loads its own data takes over a piece of orchestration, and its test stops being a pure unit test. When the data cannot be obtained any other way, typically for a rule over an entire collection, a dependency on a domain interface is acceptable and the service stays domain-level. What decides is whether the class contains a domain rule, not the number of its constructor parameters.

:::callout{type="warn"}
### Anti-pattern: an Application Service posing as a Domain Service {#ds-anti-heading}

The most common mistake: a class in `Domain/Service/` that takes `EntityManager`, `OrderRepository`, and `EventDispatcher` in its constructor and, in a single method, loads an aggregate from the DB, modifies it, saves it, and publishes an event. This is an **Application Service in disguise**. The boundary between the domain (rules) and the application (use case orchestration) has disappeared. The domain model can then no longer be tested without a DB and the Symfony container, and refactoring becomes much more expensive.
:::

### Domain Service vs. Application Service vs. Infrastructure Service {#ds-srovnani}

Almost every codebase has classes with the `Service` suffix. What sets them apart is which of the three roles they fill. The table sums up the differences worth asking about in code review:

| Aspect | Domain Service | Application Service | Infrastructure Service |
|---|---|---|---|
| Purpose | Domain logic without a natural owner | Use case coordination (transactions, authorization, events) | Technical integration (DB, email, external API) |
| Layer | Domain | Application | Infrastructure |
| Dependencies | Domain types and domain interfaces (entities, VOs, other Domain Services) | Repositories, Event Bus, Domain Services, Authorization | HTTP clients, libraries (Mailer, Stripe SDK), filesystem |
| State | Stateless | Stateless (one-off handler) | Often stateless, but may hold a connection pool |
| Calls persistence? | No | Yes (through a repository) | Only a persistence adapter (Doctrine repository); not a Mailer or payment gateway |
| Throws exceptions | Domain (`InsufficientFundsException`) | Application (`UnauthorizedException`, validation) | Infrastructure (`ConnectionException`) |
| Example name | `MoneyTransferService`, `PricingService` | `PlaceOrderHandler`, `RegisterUserHandler` | `SymfonyMailer`, `StripePaymentGateway` |
| Test | Pure unit, without the Symfony kernel | Unit with in-memory fake repositories | Integration (contract with the real system) |
| PHP suffix | `*Service` (optional) | `*Handler`, `*UseCase` | `*Gateway`, `*Adapter`, `*Client` |

A uniform `*Service` suffix erases the difference between the three roles in the table. In practice, the Application layer therefore uses `*Handler` or `*UseCase`. A domain service carries the *Service* suffix only when it emphasizes “an operation without an owner”; often a plain domain name without a suffix is better (`FundsTransfer`, `PricingEngine`).

:::callout{type="pattern"}
### Practical tip: the borderline case {#ds-tip-heading}

When you cannot clearly decide whether a class is a Domain or an Application Service, it usually **mixes both roles**. Split it: the domain logic goes into a Domain Service in `Domain/Service/`, the coordination into a command handler in `Application/Handler/`. Make the Domain Service test run without the Symfony kernel – if it cannot, an infrastructure leak remains.
:::

Related topics: [DDD Building Blocks – Domain Services](/zakladni-koncepty#domain-services), [Anti-pattern: Anemic Domain Model](/anti-vzory), [CQRS – Application Handler](/cqrs).

Citations: Evans, E., *Domain-Driven Design* (2003), chapter 5, *A Model Expressed in Software*; Vernon, V., *Implementing Domain-Driven Design* (2013), chapter 7.

## 08.04 Factories {#factories}

Named constructors and reconstitution already appear in [DDD Building Blocks](/zakladni-koncepty#aggregates) as part of the discussion of aggregates. Here they are treated as a pattern of their own: when a static method is enough, when a separate class is needed, and where such a class belongs in the module structure.

### What it is {#fac-definice}

In DDD terminology, a **Factory** encapsulates **complex creation logic for an aggregate or value object** where a constructor is not enough. In chapter 6 of *Domain-Driven Design* (2003), Eric Evans recommends moving the responsibility for creating complex objects and aggregates to a separate object, especially when creation involves rules or polymorphism.

For most aggregates, the constructor is enough. A Factory is useful when:

- Creating the aggregate requires validation that cannot be done only *after* construction (e.g., *“an order placed together with its items (`placePhysical()` below) must have at least one, otherwise it is not created”*).
- Creation is polymorphic – different inputs produce different subtypes of the same aggregate (for example, `Order::placePhysical()` vs. `Order::placeDigital()`).
- Creation requires an external lookup – a raw email arrives from a REST API, and the Factory converts it to a `CustomerId` through `CustomerLookup`.
- Mapping from a DTO or raw payload is so convoluted that it would clutter the domain object's constructor with transport-layer details.

### When not to use it {#fac-kdy-ne}

A Factory does not pay off where the constructor stays clear:

- **Trivial creation** – an `OrderFactory::create($cust, $items)` that internally calls `new Order(...)` and nothing else. That is not a Factory; it is a redundant layer.
- **Service Locator pattern** – `$factory->create('Order', [...])` deciding based on a string. Type safety is lost.
- **A Factory for every object in the domain** – over-engineering. A Factory is created when needed, not across the board.

### Pattern 1: static method factory (preferred) {#fac-static}

In PHP 8.4, a factory most often takes the form of a static named creation method on the aggregate itself (a named constructor). The constructor is private, and only named entry points with domain meaning lead out:

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (variant with factories)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\Event\OrderPlaced;
use App\Ordering\Domain\Exception\EmptyOrderException;
use App\SharedKernel\Domain\AggregateRoot;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;

final class Order extends AggregateRoot
{
    /** @var list<OrderItem> */
    private array $items;

    /** @param list<OrderItem> $items */
    private function __construct(
        public readonly OrderId $id,
        public readonly CustomerId $customerId,
        array $items,
        private readonly OrderType $type,
        // Here, the time the order was created. In the canonical model from Aggregate Design,
        // placedAt holds the confirmation time and is set only by confirm().
        private readonly \DateTimeImmutable $placedAt,
    ) {
        $this->items = $items;
        // The constructor only fills state. Events are recorded by the factory methods –
        // reconstitute() also goes through the constructor, and it must not raise any event.
    }

    // A factory alongside the canonical Order::place(OrderId, CustomerId). It takes
    // the list of items right away so the invariant holds from creation. The canonical
    // placeWithItems() with primitive rows is in the outbox chapter.
    /**
     * Creating an order with physical goods – the counterpart of placeDigital() below.
     *
     * @param list<OrderItem> $items
     */
    public static function placePhysical(
        CustomerId $customerId,
        array $items,
        \DateTimeImmutable $placedAt,
    ): self {
        if (count($items) === 0) {
            throw EmptyOrderException::cannotBePlaced();
        }

        $order = new self(
            id: OrderId::generate(),
            customerId: $customerId,
            items: $items,
            type: OrderType::Physical,
            placedAt: $placedAt,
        );
        $order->record(new OrderPlaced($order->id, $customerId));

        return $order;
    }

    /**
     * Polymorphic creation – digital content only, different rules
     * (no shipping address, instant delivery).
     *
     * @param list<DigitalItem> $items
     */
    public static function placeDigital(
        CustomerId $customerId,
        array $items,
        \DateTimeImmutable $placedAt,
    ): self {
        if (count($items) === 0) {
            throw EmptyOrderException::cannotBePlaced();
        }

        $order = new self(
            id: OrderId::generate(),
            customerId: $customerId,
            items: array_map(static fn (DigitalItem $i): OrderItem => $i->toOrderItem(), $items),
            type: OrderType::Digital,
            placedAt: $placedAt,
        );
        $order->record(new OrderPlaced($order->id, $customerId));

        return $order;
    }

    /**
     * Creation from an import – different validation; the customer is identified not by
     * CustomerId but by an external key, which is bound internally to a guest CustomerId.
     */
    public static function fromImport(
        ImportedOrderRow $row,
        CustomerLookup $lookup,
        \DateTimeImmutable $placedAt,
    ): self {
        $customerId = $lookup->byEmail($row->customerEmail) ?? $lookup->guestId();
        $items = ImportedItems::map($row->items);

        return self::placePhysical($customerId, $items, $placedAt);
    }
}
:::

The `placePhysical()` signature takes the list of items right away to show the invariant “an order without items is not created” enforced at creation. The canonical `Order` in this book adds items through `addItem(ProductId $productId, int $quantity, Money $unitPrice)` and allows an empty order; the invariant is then guarded by `confirm()`. The canonical factory `placeWithItems(CustomerId $customerId, array $items)` with primitive rows, introduced in the [Outbox Pattern](/outbox-pattern#order-aggregate-heading) chapter, takes the same route: it adds the items through `addItem()` and confirms the order right away. Both variants are defensible; choosing between them decides whether the aggregate may exist in the Draft state.

Three advantages of a static method factory over a separate Factory class:

1. **A domain name**. `Order::place()` or `Order::placeDigital()` carries semantics that `new Order(...)` lacks.
2. **A private constructor**. No code outside the aggregate can create an `Order` by a path that bypasses validation. The language guards the invariant, not discipline.
3. **Several creation paths without inheritance**. `Order::placeDigital()` and `Order::fromImport()` have different inputs and different rules, but the output is the same type.

### Pattern 2: Factory class (when you need DI) {#fac-class}

A static method stops being enough when creating the aggregate needs **injected dependencies** (repositories, external services, configuration). The caller can pass a single service as a parameter, as `fromImport()` does with `CustomerLookup`. Once there are three dependencies, though, and every caller would have to obtain them on its own, a separate Factory class supplied with them by the container is clearer:

:::code{language="php" filename="src/Ordering/Domain/Factory/OrderFromCartFactory.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Factory;

use App\Ordering\Domain\Cart\CartId;
use App\Ordering\Domain\Cart\CartRepository;
use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\Service\PricingService;
use App\Ordering\Domain\ValueObject\CustomerId;
use Psr\Clock\ClockInterface;

/**
 * Factory class – creating an order from a cart requires
 * loading the cart and applying current pricing.
 * The container supplies the dependencies; callers do not have to obtain them.
 */
final class OrderFromCartFactory
{
    public function __construct(
        private readonly CartRepository $carts,
        private readonly PricingService $pricing,
        private readonly ClockInterface $clock,
    ) {}

    public function fromCart(CartId $cartId, CustomerId $customer): Order
    {
        $cart = $this->carts->get($cartId);

        if ($cart->isEmpty()) {
            // Shortcut: a real project uses a named exception, e.g., EmptyCartException.
            throw new \DomainException('Cannot place order from empty cart.');
        }

        $pricedItems = $this->pricing->priceItems($cart->items(), $customer);

        return Order::placePhysical(
            customerId: $customer,
            items: $pricedItems,
            placedAt: $this->clock->now(),
        );
    }
}
:::

The Factory class **calls** `Order::placePhysical()` **internally**. It does not take over the “at least 1 item” invariant, which stays in the aggregate's named constructor. The Factory deals only with *assembling the input data*.

The trio `CartRepository`, `PricingService`, and `ClockInterface` in the constructor looks like a contradiction of section 08.03, where a repository in a service's constructor required justification. The *DDD Reference* resolves it: a factory itself need not have any responsibility in the model, and yet it is part of the domain design. It does not model a domain concept; it only assembles an aggregate according to domain rules. That is why it may reach for a repository and still stay in `Domain/Factory/`. The boundary moves elsewhere: as soon as the factory started saving the result or publishing an event, it would become a command handler.

:::callout{type="pattern"}
### Attribution: what Vernon says and what Verraes says {#vernon-rule-heading}

Vaughn Vernon devotes chapter 11 of *Implementing Domain-Driven Design* (2013) to factories and divides it into *Factories in the Domain Model*, *Factory Method on Aggregate Root*, and *Factory on Service*. The order itself is a recommendation: the factory method on the aggregate root comes first, and a separate factory at the service level comes only as the second option. The book's convention rests on this: `Order::place()` instead of a separate `OrderFactory` class, until collaboration among several aggregates forces one.

One thing cannot be attributed to Vernon, though. His *Factory Method on Aggregate Root* is an instance method of an existing aggregate that produces a **different** aggregate – `Forum` creates a `Discussion`, `Product` creates a `BacklogItem`. The “private constructor plus static `::place()`” pattern is a PHP community convention, and its most cited source is Mathias Verraes, *Named Constructors in PHP* (2014). Verraes starts from the fact that PHP allows only one constructor per class, and he recommends a private constructor for the freedom to refactor the class internals without touching callers.

In PHP 8.4, this means: a private constructor and static `::place()`, `::placeDigital()`, and `::fromImport()`. A Factory class only when creation needs an `HttpClient`, a `Clock`, a repository, or a domain service.
:::

### Reconstitution: a special case of Factory {#fac-reconstitute}

The third type of factory is **reconstitution** – restoring an aggregate from persistence. With Doctrine, the hydrator takes care of it. Event Sourcing or a custom mapper, however, needs a factory that **does not check invariants**, because the restored state already passed validation when it was created:

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (fragment)"}
/**
 * Reconstitution from state loaded from the DB / event stream.
 * This named constructor does not check invariants –
 * the restored state is valid by definition, otherwise it would not have reached persistence.
 *
 * @internal May be called only by the repository infrastructure.
 *
 * @param list<OrderItem> $items
 */
public static function reconstitute(
    OrderId $id,
    CustomerId $customerId,
    array $items,
    OrderType $type,
    \DateTimeImmutable $placedAt,
): self {
    return new self($id, $customerId, $items, $type, $placedAt);
}
:::

That is also why `OrderPlaced` is recorded by the factory methods (`::place()`, `::placePhysical()`), not by the constructor. Reconstitution must have no side effects: it restores state, and no domain event has happened. Doctrine bypasses the constructor during hydration, but `::reconstitute()` above does call it. If the constructor recorded the event, every load of the aggregate through a custom mapper or from an event stream would produce `OrderPlaced` again, and subscribers would “place” the same order on every read.

The name `::reconstitute()` and the `@internal` PHPDoc tag signal that this creation path is reserved for infrastructure. A command handler calling it instead of `::place()` would bypass the aggregate's invariants.

For details: Evans, E., *Domain-Driven Design* (2003), chapter 6, *The Life Cycle of a Domain Object*; Vernon, V., *Implementing Domain-Driven Design* (2013), chapter 11, *Factories*; Verraes, M., *Named Constructors in PHP* (2014). Related chapters: [DDD Building Blocks – Aggregates](/zakladni-koncepty#aggregates), [Event Sourcing](/event-sourcing) (reconstitution from an event stream).

## 08.05 Modules {#modules}

### What it is {#mod-definice}

In Evans's terminology, a **Module** is a **deliberate division of code into packages named according to the Ubiquitous Language**. The namespace is only a tool; the substance of the pattern is the principle that the package structure reflects the domain language, not technical layers or the libraries in use. Evans devotes a separate passage to it in chapter 5 of *Domain-Driven Design* (2003) and sees modules as an expression of the model's coarser structure.

The *DDD Reference* puts it more sharply. A module is part of the model, its name belongs to the Ubiquitous Language, and it should contain a cohesive set of concepts. This has a consequence that practice tends to skip: if modularity does not lead to low coupling between modules, the remedy is to change the model, not to tighten the rules in phparkitect. High coupling between modules is a finding about the domain, not about the tool's configuration.

In Symfony 8 and PHP 8.4, this concretely means:

- **PSR-4 namespaces + folder layout** according to [Bounded Contexts](/zakladni-koncepty#bounded-contexts). The default mapping of `App\` to `src/` is enough for that; see [PSR-4, autoload, and services.yaml](#mod-composer).
- **A published module interface**, that is, a narrow set of types through which the outside world enters it.
- **Architecture testing**, which checks that no code in `App\Billing\` reaches directly into `App\Ordering\`.

### Module as a Bounded Context {#mod-bc}

Most often the pattern is applied as **1 module = 1 Bounded Context**:

:::code{language="bash" filename="Directory structure following the Modules pattern"}
src/
  Ordering/                                  ← MODULE = Bounded Context
    Domain/
      Model/
        Order.php                            ← Aggregate Root
        OrderItem.php
      Repository/
        OrderRepository.php                  ← Interface
      Specification/
        EligibleForFreeShipping.php
        InEUCountry.php
      Service/
        PricingService.php                   ← Domain Service
      Factory/
        OrderFromCartFactory.php
      Event/
        OrderPlaced.php
      Exception/
        EmptyOrderException.php
    Application/
      Command/
        PlaceOrder.php
      Handler/
        PlaceOrderHandler.php
      Query/
        ListOrders.php
        ListOrdersHandler.php
    Infrastructure/
      Repository/
        DoctrineOrderRepository.php
      Doctrine/
        Type/OrderIdType.php
      Http/
        OrderController.php
      Messenger/
        OrderPlacedSubscriber.php
  Billing/                                   ← Another BC = another module
    Domain/
      Invoice.php
      ...
    Application/
      ...
    Infrastructure/
      ...
  SharedKernel/                              ← Shared language and types
    Domain/
      Money.php
      Currency.php
      Country.php
      AggregateRoot.php
      Specification/
        Specification.php
        CompositeSpecification.php
        AndSpecification.php
        OrSpecification.php
        NotSpecification.php
        QuerySpecification.php
:::

The related division by feature is covered in the section [Vertical Slice Architecture](/architektonicke-styly#vertical-slice). For this chapter, one observation is enough: the top level of directories shows the project's domain map (Ordering, Billing, SharedKernel), not technical folders like Twig/Doctrine/Service.

### Anti-pattern: type packaging {#mod-anti}

:::callout{type="warn"}
### Anti-pattern: `src/Entity/`, `src/Service/`, `src/Repository/` {#type-pack-heading}

The Symfony skeleton and MakerBundle create folders by technical role: `src/Entity/` for entities, `src/Repository/` for repositories, `src/Controller/` for controllers. Teams add `src/Service/` for “everything else.” This division is called **type packaging**, and in non-trivial domains it does harm:

- **It hides the domain**. The directories do not tell you whether this is an online store, a bank, or an insurance system; all you see are entities and controllers.
- **It forces horizontal layers**. Changing one domain rule often means editing files in five folders instead of in one module.
- **Modularity erodes**. `OrderEntity` and `InvoiceEntity` sit side by side, so it is not obvious that they must not communicate directly.

Type packaging is justified in *very small* applications where the domain practically does not exist (CRUD over a single object) and in sample repositories teaching individual Symfony components. In a domain-rich application, it does harm.
:::

### PSR-4, autoload, and services.yaml {#mod-composer}

A widespread belief is that a modular structure requires a separate PSR-4 root for each module. It does not. PSR-4 maps a namespace *prefix* to a *base directory* and translates the rest of the namespace into subdirectories. With Symfony's default mapping `"App\\": "src/"`, the class `App\Ordering\Domain\Model\Order` is therefore looked up in `src/Ordering/Domain/Model/Order.php` – exactly where the modular structure puts it. You do not have to touch `composer.json`, and the structure from the previous example works without a single change.

A separate root per module makes sense in two situations. Either the modules do not sit under `src/`, or a module is meant to become a standalone Composer package with its own `composer.json` over time. The configuration then looks like this:

:::code{language="json" filename="composer.json (fragment) – only for modules outside src/"}
{
    "autoload": {
        "psr-4": {
            "App\\Ordering\\":     "modules/ordering/src/",
            "App\\Billing\\":      "modules/billing/src/",
            "App\\SharedKernel\\": "src/SharedKernel/"
        }
    }
}
:::

After such a change, run `composer dump-autoload`.

A similar myth persists around `config/services.yaml`. The default configuration registers `App\` with `resource: '../src/'`, so services inside modules are autoregistered on their own. A controller extending `AbstractController` gets the `controller.service_arguments` tag from `autoconfigure: true`, so it does not need to be listed either. Listing services per module is therefore a choice, not a necessity.

It pays off when you set different `_defaults` for modules, or when you want to exclude the domain layer from the container:

:::code{language="yaml" filename="config/services.yaml (fragment)"}
services:
    _defaults:
        autowire: true
        autoconfigure: true

    App\:
        resource: '../src/'
        exclude:
            - '../src/*/Domain/'
            - '../src/SharedKernel/Domain/'

    # Domain services and factory classes belong in the container; the rest of the domain layer does not.
    App\Ordering\Domain\Service\:
        resource: '../src/Ordering/Domain/Service/'

    App\Ordering\Domain\Factory\:
        resource: '../src/Ordering/Domain/Factory/'
:::

The exclusion keeps aggregates, value objects, and specifications out of the container. Nobody injects them; anyone who did would be mishandling them. Domain services and factory classes such as `OrderFromCartFactory` are registered separately, because those do get injected.

An excluded directory, however, also drops out of automatic interface aliasing. Ports such as `OrderRepository` live right there, so their alias to the implementation has to be written by hand – the [chapter on architectural styles](/architektonicke-styly#hexagonal-symfony-di-heading) covers this.

### The module contract {#mod-kontrakt}

Evans's Module from 2003 rests on cohesion of concepts and low coupling between modules. Today's practice under the heading of the *modular monolith* adds a third requirement. Kamil Grzybek describes a module as a vertical slice of the business with three properties: independence and interchangeability, completeness (it contains everything the feature needs), and a well-defined interface through which the module is entered.

The third property is a shift compared to 2003. Forbidding foreign imports is not enough; the module should expose a narrow set of types that the outside world may call and keep the rest internal. In practice, this means an `Ordering/PublicApi/` folder with command and query interfaces plus published events, and an architecture rule that another module may import only from there. Compared to a mere import ban, refactoring inside the module then affects nobody else, because it touches nothing the neighbor can see.

The modular monolith as a whole is covered in the chapter [DDD and Microservices](/ddd-a-microservices#modular-monolith): when it pays off, how to move away from it later, and what rules to set for it.

### Architecture testing: boundaries enforced in CI {#mod-phparkitect}

Convention alone is not enough – developers under pressure forget that `App\Billing\` must not call `App\Ordering\`. The rule is therefore enforced by a **test** that runs in CI and breaks the build on a violation. The principle is the same for every tool: dependency rules live as versioned definitions next to the code, and the pipeline checks them on every commit. For the modular project in this chapter, there are typically three rules:

1. `App\Ordering` must not depend on `App\Billing`, `App\Inventory`, or `App\Shipping` – integration between BCs happens exclusively through integration events ([Outbox](/outbox-pattern)). The exceptions are identifiers of other contexts (`App\*\Domain\ValueObject\*Id`): an aggregate refers to another aggregate precisely through its ID ([Aggregate Design](/navrh-agregatu#references-by-id)).
2. `App\Ordering\Domain` must not import anything from `Symfony`, from the runtime part of Doctrine ORM (`EntityManager`, `QueryBuilder`), or from its own Application and Infrastructure layers. There are three deliberate exceptions. The `Symfony\Component\Uid` component generates identifiers (`Uuid::v7()`). The book puts the `Doctrine\ORM\Mapping` mapping attributes directly on domain classes (see [the mapping choice](/implementace-v-symfony#mapping-volba-heading)). The aggregate's collections and the `Criteria` in specifications are built on the `doctrine/collections` library.
3. `App\Ordering\Application` must not know `App\Ordering\Infrastructure` – orchestration depends on an interface from Domain, not on the adapter.

PHP has two established tools. [phparkitect](https://github.com/phparkitect/arkitect) expresses rules as PHP definitions (a fluent API over a set of classes) in a `phparkitect.php` file at the project root:

:::code{language="bash" filename="Installation and running"}
composer require --dev phparkitect/phparkitect
vendor/bin/phparkitect check
:::

In an established project, the tool is introduced through a *baseline*. Violations from the generated list do not break the build, so the rules apply immediately and the old debt is paid down gradually. Without a baseline, the first run ends with hundreds of errors and the team switches the tool off.

The second option is [Deptrac](https://github.com/deptrac/deptrac), which describes layers and allowed dependencies in a configuration file. A complete Deptrac configuration for a DDD project, including the CI setup, is in the chapter [Testing DDD](/testovani-ddd#architektonicke-testy). The way rules are written differs between the tools; both can express the three rules above.

:::callout{type="pattern"}
### Without architecture tests, Modules is only a wish {#phparkitect-tip-heading}

Without enforcement in CI, a modular organization does not last. A few sprints under hot-fix pressure are enough for the modules to become entangled again; getting back is then a refactoring of its own, not a one-file change. Introduce phparkitect or `deptrac` **from the first commit** and keep the build green. It costs one configuration file in the repository, and the boundaries hold even when a fifth new developer who has not read Evans joins.

Documentation: [github.com/phparkitect/arkitect](https://github.com/phparkitect/arkitect); alternative: [deptrac/deptrac](https://github.com/deptrac/deptrac).
:::

Related: [Vertical Slice Architecture (and horizontal vs. vertical splitting)](/architektonicke-styly#vertical-slice), [Bounded Context and Context Mapping](/context-mapping), [Implementation in Symfony 8](/implementace-v-symfony), [Outbox Pattern](/outbox-pattern) (communication between modules through events).

Citations: Evans, E., *Domain-Driven Design* (2003), chapter 5, *A Model Expressed in Software*, section *Modules*; Vernon, V., *Implementing Domain-Driven Design* (2013), chapter 9, *Modules*; phparkitect documentation, [github.com/phparkitect/arkitect](https://github.com/phparkitect/arkitect).

## 08.06 How these patterns relate to the rest of DDD {#vztahy}

The table sums up how the four patterns of this chapter relate to the aggregate, the domain event, and the Bounded Context:

| Pattern | Relation to Aggregate | Relation to Domain Event | Relation to Bounded Context |
|---|---|---|---|
| Specification | Validates an aggregate invariant or filters a list of aggregates | A rule that triggers an event (e.g., *OrderQualifiedForFreeShipping*) | The rule lives inside the BC; only the pattern skeleton is shared in the SharedKernel |
| Domain Service | Coordinates 2+ aggregates without linking them by a dependency | Calls aggregates, which then emit events | Lives inside the BC; cross-BC coordination belongs in an Application Service / saga |
| Factory | Creates an aggregate with a validated initial state | Usually records the first event on creation (*OrderPlaced*) | Lives inside the BC; there is no Factory for cross-BC objects |
| Module | Groups all aggregates of a BC into one package | Defines the boundary that events cross (Outbox) | 1 module = 1 BC (the preferred application) |

The last column for Specification needs an explanation. The pattern skeleton (the interface, `CompositeSpecification`, and the three combinators) is shared by all contexts through `SharedKernel`. The concrete rule `EligibleForFreeShipping`, by contrast, belongs to one context and would mean nothing elsewhere. The mechanism is shared, not the rule.

Internally, an aggregate uses **specifications** for invariants, comes into being through a **factory** (a named constructor), and collaborates with other aggregates through a **domain service**. The whole group lives in one **module**, which corresponds to a Bounded Context.

## 08.07 Anti-patterns summary {#antivzory}

A quick reference for code review. The remedy for each anti-pattern is discussed in the corresponding section above.

| Anti-pattern | Symptom | Remedy |
|---|---|---|
| Specification as a 1-line if | `OrderTotalGreaterThanSpecification` with a single comparison | Inline the condition; a Specification should represent a whole domain question |
| Specification reimplementing SQL | The specification has two **independent** versions of the rule – one in PHP, the other in DQL, each somewhere else | Keep both forms in one class (`QuerySpecification`) and secure them with a contract test |
| “*Service” everywhere | `OrderService`, `CustomerService` contain domain logic that the entity should contain | Move the logic into the entity; Domain Service only for operations without an owner |
| Application Service posing as a Domain Service | The domain Service has `EntityManager` in its constructor and calls `flush()` | Split it into a Domain Service (logic) + Application Handler (orchestration) |
| Factory for every object | Every class in the domain has a separate Factory class | Static method (named constructor) on the aggregate; a Factory class only if you really need DI |
| Public aggregate constructor | `new Order(...)` can be called outside the aggregate, bypassing validation | Private constructor + `::place()` / `::reconstitute()` |
| Type packaging (`src/Entity/`, `src/Service/`) | The directory structure shows technology, not the domain | Switch to 1 module = 1 BC; enforce it with phparkitect |
| Modules without architecture tests | Conventions exist, but nobody checks them – erosion at the first hot-fix pressure | Put phparkitect/deptrac into CI from the first commit |
| Cross-BC import without an ACL | `App\Billing\Invoice` directly imports `App\Ordering\Order` | Integration through integration events (Outbox); a mapper to a local type in the target BC |

Domain anti-patterns – the anemic model, transaction script, and “Big Ball of Mud” – are covered in detail in the chapter [Anti-Patterns and Common Mistakes](/anti-vzory).

## 08.08 Summary {#summary}

Specifications, Domain Services, Factories, and Modules are four patterns from Evans's tactical catalog that practical guides leave out. Without them, aggregates bloat, the domain model grows thin, and the project structure obscures the domain.

- **Specification Pattern** turns boolean domain rules into first-class objects with descriptive names. The combinators `and`, `or`, and `not` compose rules without nested `if`s, and the `QuerySpecification` interface keeps both the PHP and the query form of a rule (Doctrine `Criteria`) in one class.
- **Domain Services** capture domain logic that belongs to no entity or value object. They are stateless, live in the Domain layer, and do not call persistence. When they are confused with Application or Infrastructure Services, logic drains out of the entities and the model turns anemic.
- **Factories** handle complex aggregate creation. The preferred form is a named constructor (a static method on the aggregate) with a private constructor. A separate Factory class comes into play only when you need DI dependencies.
- **Modules** organize code according to the Ubiquitous Language, not according to technical layers. In Symfony 8, the default PSR-4 mapping of `App\` to `src/` is enough. The real cost lies in the published module interface and in enforcing the boundaries in CI with phparkitect or deptrac.

The list of skipped patterns does not end there. Evans's *Supple Design* chapter contains eight more patterns: Intention-Revealing Interfaces, Side-Effect-Free Functions, Assertions, Standalone Classes, Closure of Operations, Declarative Design, Drawing on Established Formalisms, and Conceptual Contours. The book does not cover them systematically, because they are patterns at the level of individual methods and signatures, not building blocks of the model. They are the natural next reading for going deeper into tactical design.

Together, the four patterns of the chapter keep the aggregate at a reasonable size, the domain separate from infrastructure, and the project readable even after a year of development. They are introduced gradually. For the first iteration, *1 module = 1 BC*, a named constructor for the 2–3 main aggregates, and a Domain Service wherever there used to be an owner-less “*Service” are enough. Specifications pay off once a second or third combination of the same rule appears.

How aggregates behave at thousands of transactions per second, where DDD has overhead, and how to minimize it is shown in the chapter [Read Models, Projections, and Performance](/vykonnostni-aspekty). The chapter [Anti-Patterns and Common Mistakes](/anti-vzory) adds detail on the anemic model, which section 08.03 touched on only briefly.

:::faq{}
- question: 'When exactly does the Specification Pattern pay off?'
  answer: 'It pays off when you need the same or a related rule in at least two places, or when you apply it both in the domain and in the repository through <code>QuerySpecification</code>. A rule used once and one line long does not need a separate class; it belongs inline. The main test: does the rule have a domain name that the team uses in discussions (<em>premium customer</em>, <em>eligible for free shipping</em>)? If so, a Specification gives that name code. A class named <code>OrderTotalGreaterThanSpec</code> is only an operator and belongs back in an inline if. Details in the <a href="#spec-kdy">Specification – When to use it section</a>.'
- question: 'Should a Domain Service have state?'
  answer: 'No. A Domain Service is <strong>stateless</strong> by definition – no instance variables that change between calls, no internal cache, no counter. With state, predictability (the result depends on earlier calls) and safety under concurrency are lost. Dependencies, however, are a different topic from state, and the answer there is not categorical: a <code>Mailer</code> or an HTTP client really does push the service into the Application or Infrastructure layer, while on repositories the sources disagree. Khorikov allows an <em>impure</em> domain service, and Noback places the repository interface directly in the Domain layer. The guideline: first consider whether the caller should supply the data; when you cannot get it any other way, a dependency on a domain interface is acceptable. Details in the <a href="#ds-priklad">Example: MoneyTransferService section</a> and the <a href="#ds-srovnani">comparison table</a>.'
- question: 'Factory method or Factory class – how to decide?'
  answer: 'The default choice is a <strong>named constructor</strong> (a static method on the aggregate). In chapter 11, <em>Factories</em>, Vernon (2013) puts the factory method on the aggregate root first and treats a separate factory only as the second option, at the service level. Mathias Verraes described the PHP form with a private constructor in <em>Named Constructors in PHP</em> (2014). A separate Factory class comes into play when creating the aggregate requires DI dependencies – typically <code>CartRepository</code>, <code>PricingService</code>, <code>ClockInterface</code>, or an external lookup. A single service can be passed to a static method as a parameter, but with several dependencies every caller would have to obtain them. A Factory class without a single DI dependency that only calls <code>new Order(...)</code> is a redundant layer and should be deleted. Details in the <a href="#fac-class">Pattern 2: Factory class section</a>.'
- question: 'How do you enforce boundaries between Modules in a PHP project?'
  answer: 'Convention alone does not last – a developer under “do it fast” pressure adds a cross-BC import in five minutes. Reliable enforcement requires <strong>a tool in CI</strong>: <a href="https://github.com/phparkitect/arkitect" target="_blank" rel="noopener">phparkitect</a> or <a href="https://github.com/deptrac/deptrac" target="_blank" rel="noopener">deptrac</a>. Rules such as “App\Ordering must not depend on App\Billing” or “App\Ordering\Domain must not call EntityManager” break the CI build on a violation. It costs one configuration file, and the modular organization survives even the fifth new developer. Details in the <a href="#mod-phparkitect">Architecture testing section</a>.'
- question: 'What should the namespace of a class that sits on the boundary of two Bounded Contexts look like?'
  answer: 'In clean DDD, <strong>no class sits on the boundary of two BCs</strong>. Such a case signals that the boundary is drawn wrong or that you need an <a href="/context-mapping">Anti-Corruption Layer</a> (ACL). The concrete solution: each BC has its <em>own</em> type with its own namespace. <code>App\Ordering\Domain\ValueObject\CustomerId</code> in the Ordering context, <code>App\Billing\Domain\ValueObject\CustomerId</code> in the Billing context, or mapping through events. If a truly universal concept exists (<code>Money</code>, <code>Currency</code>, <code>Country</code>), it belongs in the <strong>SharedKernel</strong> – but that package must be deliberately small, stable, and agreed on by all teams. Related: <a href="#mod-bc">Module as a Bounded Context</a>.'
- question: 'Can Specification and Domain Service be combined?'
  answer: 'Yes, in practice they are combined often. A Domain Service usually coordinates 2+ aggregates, and one of the decisions along the way is carried by a Specification – typically “can this order proceed to shipping?” = the composition <code>HasBeenPaid AND ItemsInStock AND NotInBlacklist</code>. The Domain Service instantiates that specification, calls <code>isSatisfiedBy()</code>, and depending on the result calls a method on the aggregate. The patterns complement each other: the Specification is the <em>rule</em>, and the Domain Service is the <em>action</em> that applies the rule to 2+ aggregates. Details in the <a href="#vztahy">How these patterns relate to the rest of DDD section</a>.'
:::
