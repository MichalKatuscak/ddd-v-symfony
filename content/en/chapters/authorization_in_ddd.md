---
route: authorization_in_ddd
path: /en/authorization
title: Authorization in DDD
page_title: "Authorization in DDD: Voters and Aggregate-Level ACL | DDD Symfony"
meta_description: "Where authorization belongs in a DDD application: edge, use case, aggregate, and field. Four layers with examples of Symfony Voters and a policy-based approach."
meta_keywords: "Authorization, Symfony Voter, RBAC, ABAC, Policy-based, ACL, Aggregate permissions, DDD Symfony 8, Security, Doctrine, Owner-based, Multi-tenancy, TenantFilter"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-09-29
breadcrumb_name: Authorization in DDD
schema_type: TechArticle
schema_headline: "Authorization in DDD with Symfony – 4 Layers, Voters, and a Policy-Based Approach"
chapter_number: "11"
category: Architecture
deck: "Where does the question <em>“may this user do this?”</em> belong – in the controller, in a voter, or in the aggregate? The chapter breaks it down into four layers: Edge, Use Case, Aggregate, and Field. Each answers a different question and has its own tool in Symfony."
reading_time: 55
difficulty: 3
github_examples: Chapter10_Authorization
---

The previous chapter, [Implementation in Symfony 8](/implementace-v-symfony), built aggregates, repositories, and Application Services in Symfony 8. It deliberately left authorization aside, which left open a question that projects usually settle case by case: **who may call which use case, and under what conditions**. The answer is a four-layer framework that places every authorization decision on exactly one layer: from the HTTP firewall, through a Symfony Voter that the application layer calls from the handler, down to the domain invariants in the aggregate. The call from the Command Handler is shown in [section 11.04](#use-case-voter); the CQRS chapter builds on it with a [middleware layer](/cqrs#middleware) that can move authorization in front of the handler.

Authentication (Symfony firewall, JWT, OAuth) is something most teams build without much trouble. The question *“who may do what with a specific entity in a specific state”* is a different discipline. Without a framework, the answer scatters across controllers, listeners, Twig templates, and Doctrine query builders. The framework tells you where each rule belongs and how to write it in Symfony 8 so that the Security component does not leak into the domain core.

The chapter continues in [CQRS](/cqrs) (where the check sits in the Command Handler) and [Testing DDD](/testovani-ddd) (how to test each of the four layers separately). [DDD in Practice – Where It Hurts](/ddd-v-praxi-kde-to-boli) mentions authorization only in passing.

## 11.01 Three authorization mistakes that keep showing up in code review {#tri-chyby}

The three patterns below share one cause: there is no decision framework for where each rule belongs. The order reflects their estimated frequency in code review; there is no measured data behind it, only the author's estimate. That the topic deserves a chapter of its own, however, can be backed up: in the Top 10 for 2021, OWASP moved [Broken Access Control](https://owasp.org/Top10/A01_2021-Broken_Access_Control/) from fifth place to first.

### Mistake 1: everything in the controller {#tri-chyby-controller-heading}

The most common pattern. The controller receives an HTTP request, loads the entity from the repository, and compares the user's attributes with the entity's attributes inline:

:::code{language="php" filename="src/Controller/OrderController.php (anti-pattern)" highlights="18,19,20,21,22,23,24"}
<?php

// src/Controller/OrderController.php (anti-pattern)
namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use App\Ordering\Domain\Repository\OrderRepository;

final class OrderController extends AbstractController
{
    #[Route('/order/{id}/cancel', methods: ['POST'])]
    public function cancel(string $id, OrderRepository $orders): Response
    {
        $order = $orders->find($id);
        $user  = $this->getUser();

        // Anti-pattern: authorization logic scattered across the controller
        if ($user->getId() !== $order->getCustomerId()) {
            throw $this->createAccessDeniedException('Not your order');
        }
        if ($order->getStatus() !== 'placed') {
            throw new \LogicException('Cannot cancel a non-placed order');
        }

        $order->setStatus('cancelled');
        $orders->save($order);

        return $this->redirectToRoute('order_detail', ['id' => $id]);
    }
}
:::

What is wrong: the same use case is also called from a console command (cron, batch), from a Symfony Messenger handler (an asynchronous queue), and from the admin panel. Every entry point has to repeat the same condition, and it takes only one that forgets. The rule “only the owner may cancel” should have one place of definition and be enforced in the use case, not in each entry point separately.

### Mistake 2: everything in the Voter, the domain knows nothing about authorization {#tri-chyby-vse-voter-heading}

The opposite extreme. The team discovers the Symfony Voter and moves *all* rules into it, domain invariants included. The aggregate has a public API of `setStatus()`, `setTotal()`, and `setCustomerId()`, and the Voter checks the rules from outside, reading the state through the matching getters:

:::code{language="php" filename="src/Security/OrderVoter.php (anti-pattern)" highlights="21,22,23,24,25,26,27"}
<?php

// src/Security/OrderVoter.php (anti-pattern)
namespace App\Security;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class OrderVoter extends Voter
{
    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token,
        ?Vote $vote = null,
    ): bool
    {
        $user = $token->getUser();

        // Anti-pattern: a domain rule (the cancellation window) in the Voter
        if ($attribute === 'CANCEL') {
            if ($user->getId() !== $subject->getCustomerId()) { return false; }
            if ($subject->getStatus() !== 'placed')           { return false; }
            $age = (new \DateTimeImmutable())->getTimestamp() - $subject->getPlacedAt()->getTimestamp();
            if ($age > 86400) { return false; }
            return true;
        }
        return false;
    }
}
:::

What is wrong: the setter `Order::setStatus('cancelled')` still exists and is public. All it takes is for anyone (a test, a fixture, a migration script, another developer) to call it outside the Voter, and the invariant “cancellation within 24 h” stops holding. The Voter is only an *optional* filter at the entrance; the domain has no safeguard of its own. The cancellation window is a domain rule, not a use-case rule.

### Mistake 3: authorization at the database row level {#tri-chyby-doctrine-heading}

The team discovers the Doctrine SQLFilter and decides to solve authorization in the persistence layer: entities the user has no access to are never returned from the database. For *read* queries this works; in domain logic it does not:

- When a handler receives an `$orderId` and cannot find the entity, it does not know whether the entity does not exist or is only unavailable to the given user. The message “Order not found” then misleads.
- Doctrine filters do not apply to entities already loaded into the identity map, to native SQL, or to a Redis cache.
- Nor does the filter apply when loading the **inverse side of a one-to-one association**. Verified on ORM 3.6:
  `find()` and DQL both hide a foreign record, but navigating from the entity to the other end of the relationship returns it. Anyone who builds
  tenant separation on the filter alone has a hole here.
- Domain rules such as “an order belongs to a customer” lose their single authoritative place: they are written in the SQL filter, forgotten in the Voter, and missing from the aggregate. When called outside the HTTP layer, they are not enforced.

:::callout{type="warn"}
### Diagnosis: no framework for what goes where {#diagnoza-heading}

At any given moment, a developer has **one concrete question**: “may they see it?”, “may they do it?”, “is it even possible?”, “should they see this column?”. Each of them has its own tool and its own layer. Without a map, the developer reaches for the first tool at hand, and the rules end up scattered across the whole application.
:::

## 11.02 Four layers of authorization {#ctyri-vrstvy}

First, the strategic context. Identity and permissions form a **Bounded Context** of their own, which Vernon calls the Identity and Access Context in *Implementing Domain-Driven Design*. In the `IDDD_Samples` reference implementation, it stands as a separate module next to Collaboration and Agile PM, and the other contexts consume it as a service. In terms of subdomain type, it is a [Generic Subdomain](/subdomeny#tri-kategorie): it is bought (Keycloak, Auth0, an OIDC provider), not modeled in-house. The authorization *decision*, however, stays in the consuming context, because it depends on that context's entities and states. The source of identities and roles lies outside it, and [Context Mapping](/context-mapping) describes the link between the two as an Open Host Service.

Inside the consuming context, the decision is made in four successive layers. Each has its own question, Symfony tool, and granularity. The layers act as *filters*: each next one answers a finer question and assumes that the previous one has already said “yes.”

:::diagram{fig="11.2-A" title="4 layers of authorization in a DDD application" src="images/diagrams/19_authorization/policy_layers.svg"}
:::

| Layer | Question | Symfony tool | Example |
|---|---|---|---|
| **Edge** | Is the user logged in? May they access this URL? | `access_control`, JWT firewall | `/admin/*` only for `ROLE_ADMIN` |
| **Use Case** | May they execute the use case on this object? | `Voter` | “May Petr cancel order #42?” |
| **Aggregate** | Can it be done at all right now? | domain check + exception | “An order can be cancelled only within 24 h of confirmation” |
| **Field** | May they see a specific field? | Twig + Voter, query filter | “Only an admin sees the `audit_log` column” |

Every authorization rule has exactly one place of *definition*. It can be enforced on several layers, as long as all of them read the same definition. OWASP phrases this as a requirement to implement a check once and reuse it. Duplication begins only with *rewriting* the same rule in other words on another layer; the typical cases are shown in the [Anti-patterns](#antivzory) section.

The filter metaphor has one condition. Inside the use-case layer, it holds only with the `unanimous` decision strategy. The default `affirmative` reverses it: one approving Voter is enough, and the disagreement of the others is ignored. Details in the [Decision strategy and `AccessDecisionManager`](#access-decision) section.

*Citations: the Symfony Security component documents the multi-layer approach in its “Authorization” section [[1]](https://symfony.com/doc/current/security.html#access-control-authorization); the general principles of ABAC vs. RBAC are in NIST SP 800-162 [[2]](https://csrc.nist.gov/publications/detail/sp/800-162/final). In *Implementing Domain-Driven Design* (chapter 14, “Application”), Vernon places the authorization check in Application Services: in his view, the application service takes care of security and object translation. You will not find the four-layer framework of this chapter in his book – it is the author's extension, not Vernon's model.*

## 11.03 Edge – Symfony firewall and access_control {#edge}

Edge is the coarsest layer and lies outside the domain code. It answers only the question **“who is on the other end of the socket at all?”**: anonymous, logged in, possibly with a role for coarsely divided sections (`/admin/*`, `/api/v1/*`). Rules such as “customer X may access this order” belong one layer up (use case).

The user provider points to the `SecurityUser` class from the infrastructure, not to a domain entity. The rest of the chapter rests on this: the provider requires an implementation of `Symfony\Component\Security\Core\User\UserInterface`, and if a domain class carried it, the domain would be tied to the Security component. That is exactly what [anti-pattern 4](#anti-symfony-user-domain-heading) forbids. `SecurityUser` is also a *read model* for authentication: it carries the identifier, the password hash, the roles, and the domain ID (`CustomerId`, `TenantId`). It changes for different reasons than the domain model of the user [[3]](https://matthiasnoback.nl/2022/07/decoupling-your-security-user-from-your-user-model/).

:::code{language="yaml" filename="config/packages/security.yaml (excerpt: firewall)"}
# config/packages/security.yaml
security:
    # The security-bundle recipe generates this block itself. If you copy
    # the listing below as the whole file, you lose it – and the first login
    # then ends with “No password hasher has been configured”.
    password_hashers:
        Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface: 'auto'

    providers:
        app_user_provider:
            entity:
                # An infrastructure class implementing UserInterface,
                # mapped to the app_user table. The domain does not know it.
                class: App\Identity\Infrastructure\Security\SecurityUser
                property: email

    firewalls:
        # Stateless API – JWT. The `jwt` key is registered by
        # lexik/jwt-authentication-bundle; without it the configuration fails
        # (“Unrecognized option jwt”), so keep the whole block commented out
        # until you have the bundle. The native equivalent is `access_token`.
        # api:
        #     pattern: ^/api/
        #     stateless: true
        #     jwt: ~
        #     provider: app_user_provider

        # Web – session
        main:
            pattern: ^/
            lazy: true
            provider: app_user_provider
            form_login:
                login_path: login
                check_path: login
                # The template sends `_csrf_token` with the id `authenticate`,
                # but without this option form_login neither reads nor checks it.
                enable_csrf: true
                # Without this line, Symfony redirects to `/` after login,
                # which the book defines nowhere – the first click after login
                # would end in a 404.
                default_target_path: app_profile
            # Without `target`, the same applies as for login: logout
            # redirects to `/` and ends in a 404.
            logout: { target: login }

    access_control:
        # Public endpoints
        - { path: ^/login,        roles: PUBLIC_ACCESS }
        # Mind the path shape: ^/register does not cover /api/register.
        # The JSON endpoint would otherwise end in a redirect to login before
        # the controller even runs.
        - { path: ^/register,     roles: PUBLIC_ACCESS }
        - { path: ^/api/register, roles: PUBLIC_ACCESS }
        - { path: ^/health,       roles: PUBLIC_ACCESS }
        # Coarse role-based separation
        - { path: ^/admin,        roles: ROLE_ADMIN }
        - { path: ^/api/internal, roles: ROLE_SERVICE_ACCOUNT }
        # Everything else behind authentication
        - { path: ^/,             roles: IS_AUTHENTICATED_FULLY }
:::

`form_login` refers to the `login` route. The firewall does not create it, and the first protected request
fails on the missing route:

:::code{language="php" filename="src/Identity/Infrastructure/Http/LoginController.php"}
<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class LoginController extends AbstractController
{
    // The firewall handles the login itself. The controller only renders
    // the form and the last error – that is why there is no logic here.
    #[Route('/login', name: 'login', methods: ['GET', 'POST'])]
    public function __invoke(AuthenticationUtils $utils): Response
    {
        return $this->render('security/login.html.twig', [
            'last_username' => $utils->getLastUsername(),
            'error'         => $utils->getLastAuthenticationError(),
        ]);
    }
}
:::

The template is short, but two names in it are not free to choose: `_username` and `_password` are expected by
the `form_login` authenticator, and renaming them means reconfiguring the firewall.

:::code{language="twig" filename="templates/security/login.html.twig"}
{% extends 'base.html.twig' %}

{% block body %}
    {% if error %}
        <p class="error">{{ error.messageKey|trans(error.messageData, 'security') }}</p>
    {% endif %}

    <form method="post">
        <label for="username">Email</label>
        <input type="email" id="username" name="_username" value="{{ last_username }}" required>

        <label for="password">Password</label>
        <input type="password" id="password" name="_password" required>

        <input type="hidden" name="_csrf_token" value="{{ csrf_token('authenticate') }}">
        <button type="submit">Log in</button>
    </form>
{% endblock %}
:::

The `SecurityUser` class forms the bridge between Symfony and the domain. Besides `UserInterface`, it exposes domain identifiers for the application layer:

:::code{language="php" filename="src/Identity/Infrastructure/Security/SecurityUser.php"}
<?php

// src/Identity/Infrastructure/Security/SecurityUser.php
declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Ordering\Domain\ValueObject\CustomerId;
use App\Identity\Domain\TenantId;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class SecurityUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    public function __construct(
        #[ORM\Id, ORM\Column(type: 'string')]
        private string $email,
        #[ORM\Column(type: 'string')]
        private string $passwordHash,
        /** @var list<string> */
        #[ORM\Column(type: 'json')]
        private array $roles,
        #[ORM\Column(type: 'string')]
        private string $customerId,
        #[ORM\Column(type: 'string')]
        private string $tenantId,
    ) {}

    public function getUserIdentifier(): string { return $this->email; }
    public function getPassword(): string { return $this->passwordHash; }

    /** @return list<string> */
    public function getRoles(): array { return $this->roles; }

    // Bridge to the domain – both the Voter and the handler work with the domain type
    public function customerId(): CustomerId { return CustomerId::fromString($this->customerId); }
    public function tenantId(): TenantId { return TenantId::fromString($this->tenantId); }
}
:::

`TenantId` is an ordinary value object of the same shape as `OrderId`; without it, `SecurityUser`
does not even get through the autoloader, and the firewall is left without users:

:::code{language="php" filename="src/Identity/Domain/TenantId.php"}
<?php

declare(strict_types=1);

namespace App\Identity\Domain;

final readonly class TenantId
{
    public function __construct(
        public string $value,
    ) {
        if ($value === '') {
            throw new \InvalidArgumentException('TenantId must not be empty.');
        }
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

:::callout{type="warn"}
### Registration must create both {#registration-two-writes-heading}

`SecurityUser` is a separate table, not a view of the `User` aggregate. Registration therefore writes
twice: the domain aggregate into `users` and the login record into `app_user`. Without the second write,
you get a user who **cannot log in**, and nothing fails along the way. The link is held by the
`customer_id` column, which the profile read model queries.

:::code{language="php" filename="src/Identity/Infrastructure/Security/CreateSecurityUserOnUserRegistered.php"}
<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\UserManagement\Domain\Event\UserRegistered;
use App\UserManagement\Domain\Repository\UserRepository;
use App\UserManagement\Domain\ValueObject\UserId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'event.bus')]
final readonly class CreateSecurityUserOnUserRegistered
{
    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $em,
    ) {}

    public function __invoke(UserRegistered $event): void
    {
        $user = $this->users->findById(new UserId($event->userId));

        if ($user === null) {
            return;
        }

        // The password hash is created in the aggregate; the security layer only takes it over.
        // Hashing it a second time would break login.
        $this->em->persist(new SecurityUser(
            email: $user->email()->value,
            passwordHash: $user->hashedPassword()->value,
            roles: ['ROLE_USER'],
            customerId: $user->id->value,
            tenantId: 'default',
        ));

        $this->em->flush();
    }
}
:::

The listener fetches the hash from the aggregate, because it does not belong in the domain event. The event may be
serialized, and a password hash in the payload is an unnecessary risk. The price is a dependency of `Identity`
on the `UserManagement` repository; it is a one-way link to an interface, not to a model,
and `Identity` is a generic context that only serves the others. The listener writes a Doctrine entity of the security layer,
so it lives in the infrastructure next to `SecurityUser`, not in the application layer.
:::

Principles of the edge layer:

- **No domain knowledge.** Edge does not know the concepts “order,” “customer,” or “cancellation window.” It works only with URL patterns, roles, and the authentication state.
- **Default deny.** The last rule in `access_control` is “everything else requires login.” Without it, adding a new endpoint and forgetting to classify it is enough to make it public.
- **Role-based, not attribute-based.** ROLE_ADMIN is a coarse category; finer decisions such as “admin of tenant T1, not T2” belong in the Voter.
- **JWT firewall vs. session.** An API tends to be stateless (the `jwt` authenticator), the web works with a session. For JWT in Symfony, there is the `lexik/jwt-authentication-bundle` package or the native `access_token` authenticator with `OidcTokenHandler` for an OpenID Connect provider [[4]](https://openid.net/specs/openid-connect-core-1_0.html).

`access_control` has more matchers than `path` and `roles`. Available are `host`, `port`, `ips`, `methods`, `attributes`, `route`, and `request_matcher`, plus `allow_if` and `requires_channel` [[5]](https://symfony.com/doc/current/security/access_control.html). **The first matching rule** applies, and an unspecified matcher matches anything. A rule `{ path: ^/api, methods: [POST] }` therefore does not protect GET on the same path, unless a more general entry comes earlier in the list.

:::callout{type="warn"}
### Trap: `roles` and `allow_if` in one rule behave as OR {#edge-allow-if-heading}

The entry `{ path: ^/report, roles: ROLE_ANALYST, allow_if: "is_granted('ROLE_ADMIN')" }` looks like a conjunction of two conditions. With the default `affirmative` strategy, however, meeting one is enough, because each contributes a separate vote. Anyone who composes restrictions this way opens the endpoint to a wider group than intended. If AND is meant, both conditions belong in a single `allow_if` expression, or the strategy is switched to `unanimous`.
:::

:::callout{type="pattern"}
### Pattern analogy: the Stripe API key model {#edge-stripe-heading}

Stripe distinguishes API keys at the edge level: `sk_test_*`, `sk_live_*`, `pk_*`, and restricted keys with an explicit scope [[6]](https://stripe.com/docs/keys). The key decides whether a call reaches the API at all; that is the edge layer. *Who exactly* stands behind the key (which account, which permissions on a specific Customer or Charge entity) is handled only by the next layer. Work in a Symfony API is divided the same way: JWT verifies who is calling, and the Voter decides what they may do with a specific object.
:::

## 11.04 Use Case – Symfony Voter {#use-case-voter}

The use-case layer answers the question **“may *this* user execute *this* use case on *this* object?”**. That is exactly what the Symfony Voter is designed for. The rule: **1 use case = 1 Voter attribute**; one Voter can cover N attributes if they concern the same entity (typically operations on one aggregate).

A Voter knows two things: the **user's identity** (through `TokenInterface`) and the **target subject** (typically the aggregate root). It must not load the subject it decides about, and it must not know domain invariants – the aggregate enforces those. The Voter therefore does not take over the cancellation window from outside; it belongs to the aggregate's state.

:::code{language="php" filename="src/Ordering/Infrastructure/Security/OrderVoter.php" highlights="17,18,19,31,32,33,34,36,37,38,39,55,56,57,58,59,60"}
<?php

// src/Ordering/Infrastructure/Security/OrderVoter.php
declare(strict_types=1);

namespace App\Ordering\Infrastructure\Security;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Ordering\Domain\Model\Order;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class OrderVoter extends Voter
{
    public const VIEW   = 'order.view';
    public const CANCEL = 'order.cancel';
    public const REFUND = 'order.refund';

    public function __construct(
        private readonly AccessDecisionManagerInterface $decisions,
    ) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::CANCEL, self::REFUND], true)
            && $subject instanceof Order;
    }

    public function supportsAttribute(string $attribute): bool
    {
        return in_array($attribute, [self::VIEW, self::CANCEL, self::REFUND], true);
    }

    public function supportsType(string $subjectType): bool
    {
        return $subjectType === Order::class;
    }

    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token,
        ?Vote $vote = null,
    ): bool
    {
        $user = $token->getUser();
        if (!$user instanceof SecurityUser) {
            return false;
        }

        \assert($subject instanceof Order);

        return match ($attribute) {
            self::VIEW   => $this->canView($subject, $user, $token),
            self::CANCEL => $this->canCancel($subject, $user),
            self::REFUND => $this->decisions->decide($token, ['ROLE_REFUND_AGENT']),
            default      => false,
        };
    }

    private function canView(Order $order, SecurityUser $user, TokenInterface $token): bool
    {
        // The aggregate defines ownership, the Voter only asks
        return $order->isOwnedBy($user->customerId())
            || $this->decisions->decide($token, ['ROLE_ADMIN']);
    }

    private function canCancel(Order $order, SecurityUser $user): bool
    {
        return $order->isOwnedBy($user->customerId());
    }
}
:::

Five implementation details:

- **Attribute constants prefixed with the entity** (`order.cancel`, not just `CANCEL`). They do not collide with the attributes of other Voters (`invoice.cancel`, `shipment.cancel`), and the audit log shows at a glance which subject the decision concerned.
- **A match expression** instead of an if-else tree. Without a default arm, PHPStan reports an unhandled case; `default => false` opts for silent denial (fail-closed) and sacrifices this check.
- **Private methods `canView` and `canCancel`**. Each use case has its own method, and a test verifies the result of each one separately. Without the extraction, the Voter would grow into an unreadable switch-case.
- **Roles inside the Voter are checked through `AccessDecisionManagerInterface::decide()`**, not by asking the user class. The check `in_array('ROLE_ADMIN', $user->getRoles(), true)` bypasses the role hierarchy from `security.yaml`: a user with `ROLE_SUPER_ADMIN` would not get `ROLE_ADMIN`, even though the hierarchy includes it. The Security documentation warns against a manual `getRoles()` [[1]](https://symfony.com/doc/current/security.html#hierarchical-roles), and the Voters documentation recommends `decide()` inside a Voter [[7]](https://symfony.com/doc/current/security/voters.html).
- **`supportsAttribute()` and `supportsType()`** come from `CacheableVoterInterface`, which the abstract `Voter` implements. Both return `true` by default, so without an override they save nothing. A list with 200 rows and five Voters means a thousand unnecessary `supports()` calls; with the override, most of them are dropped already in the decision manager.

### Decision strategy and `AccessDecisionManager` {#access-decision}

An application usually has several Voters, and the `AccessDecisionManager` combines their votes. The strategy it uses changes the result more than anything inside the Voters themselves:

| Strategy | Behavior | When it fits |
|---|---|---|
| `affirmative` | default; one approval is enough | simple applications with one Voter per subject |
| `unanimous` | denies as soon as anyone disagrees | layered authorization, multi-tenancy |
| `consensus` | the majority decides | rarely; the result is harder to justify |
| `priority` | the first non-abstaining voter decides | explicit order through `#[AsTaggedItem(priority: …)]` |

For the framework of this chapter, the default `affirmative` is the wrong choice. Anyone who builds a `TenantVoter` next to `OrderVoter` gets the opposite of what they expected: `TenantVoter` denies a foreign tenant, `OrderVoter` says yes based on ownership, and access goes through. Layered authorization therefore needs `unanimous`.

The block belongs in the same `security.yaml` as the firewall above, not in place of it. YAML has a single root key `security:`, and a second document would overwrite the first.

:::code{language="yaml" filename="config/packages/security.yaml (the book's canonical configuration)"}
# config/packages/security.yaml
security:
    access_decision_manager:
        strategy: unanimous
        allow_if_all_abstain: false   # nobody voted = denied
:::

The value `allow_if_all_abstain: false` is the default, but it belongs in the configuration explicitly. It is the last fail-closed safeguard: an attribute that no Voter claims ends in denial, not in silent permission.

### `#[IsGranted]` on the controller {#is-granted-attribute}

The check in the handler is the authoritative one. At the HTTP boundary, though, it pays to reject a request before a command is even created. That is what the `Symfony\Component\Security\Http\Attribute\IsGranted` attribute is for. It works on a method as well as on a whole controller class, and its `subject` parameter determines which action argument the decision is about:

:::code{language="php" filename="src/Ordering/Infrastructure/Http/OrderController.php"}
<?php

// src/Ordering/Infrastructure/Http/OrderController.php
declare(strict_types=1);

namespace App\Ordering\Infrastructure\Http;

use App\Ordering\Application\Command\CancelOrder;
use App\Ordering\Domain\Model\Order;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class OrderController extends AbstractController
{
    #[Route('/order/{id}/cancel', name: 'order_cancel', methods: ['POST'])]
    #[IsGranted('order.cancel', subject: 'order', statusCode: 404)]
    public function cancel(Order $order, Request $request, MessageBusInterface $bus): Response
    {
        // The Voter has already decided; the controller only translates input into a command
        $bus->dispatch(new CancelOrder(
            orderId: $order->id,
            reason:  (string) $request->request->get('reason', ''),
            actorId: $this->getUser()->customerId(),
        ));

        return $this->redirectToRoute('order_detail', ['id' => $order->id->value]);
    }

    #[Route('/order/{id}', name: 'order_detail', methods: ['GET'])]
    #[IsGranted('order.view', subject: 'order', statusCode: 404)]
    public function detail(Order $order): Response
    {
        // isCancellable() does not take the current time by itself, so the template
        // has to get it from here – otherwise Twig reports that the variable does not exist.
        return $this->render('order/detail.html.twig', [
            'order' => $order,
            'now'   => new \DateTimeImmutable(),
        ]);
    }
}
:::

The `statusCode: 404` parameter changes the response from 403 to 404. The difference is not cosmetic: a 403 confirms to an attacker that an order with the given ID exists and opens the way to enumerating foreign identifiers. The topic is expanded in the [403 vs. 409: which error when?](#aggregate-403-vs-409-heading) callout.

The attribute has two limitations. First: it needs the subject already as an object, so it cannot do without a conversion from the route parameter, and the database query moves into the controller. `#[MapEntity]` alone is not enough for that. `EntityValueResolver` passes the string from the URL to `find()`, but the identity is mapped with a custom type that rejects a string. The resolver swallows the exception and returns a 404, so the error gets looked for in the wrong place:

```
Could not convert PHP value '01a074c3-…' to type OrderIdType.
Expected one of the following types: null, OrderId.
```

The solution is a custom resolver that converts the string into a value object before it touches the repository:

:::code{language="php" filename="src/Ordering/Infrastructure/Http/OrderValueResolver.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Http;

use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\Repository\OrderRepository;
use App\Ordering\Domain\ValueObject\OrderId;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

// Higher priority than EntityValueResolver, otherwise it never gets a turn.
#[AutoconfigureTag('controller.argument_value_resolver', ['priority' => 150])]
final readonly class OrderValueResolver implements ValueResolverInterface
{
    public function __construct(private OrderRepository $orders) {}

    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if ($argument->getType() !== Order::class) {
            return [];
        }

        $id = $request->attributes->get('id');

        if (!is_string($id) || !Uuid::isValid($id)) {
            throw new NotFoundHttpException('Invalid order ID.');
        }

        yield $this->orders->get(OrderId::fromString($id));
    }
}
:::

Second limitation: as soon as the controller merely sends the command to an asynchronous bus, `#[IsGranted]` protects only the entry into the queue. Processing in the worker runs without a token, and the [next section](#async-authorization) deals with it. The attribute therefore does not replace the check in the handler; it only adds to it at the boundary.

### Why not Symfony ACL {#no-symfony-acl}

Older materials offer the ACL component for permissions on individual objects: the `acl_entries` and `acl_object_identities` tables and `MaskBuilder`. For Symfony 8, it is not an option. ACL support disappeared from SecurityBundle in version 4.0, and the standalone `symfony/acl-bundle` declares support for Symfony 4.4 through 7.x in its latest release (2.4.0 from April 2024). Symfony 8 is not among them. Nor would it be a good replacement technically. ACL stores decisions as *data* in the database, so the rule “the owner may cancel within 24 hours” turns into rows that someone has to keep in sync with the aggregate's state. A Voter computes the same thing from the current state and has nothing to synchronize. Where explicitly granted permissions on individual objects are needed (sharing a document, delegation), the tool is a custom link table or the ReBAC model from a [later section](#rebac).

### Use in the Command Handler {#voter-handler-heading}

Someone has to call the Voter. The place for that is the **Application Service / Command Handler**, where authorization is checked *before* the domain operation. The handler injects `AuthorizationCheckerInterface`, an interface of the Security component. Such a dependency is fine in the application layer; the domain must not have it.

:::code{language="php" filename="src/Ordering/Application/Handler/CancelOrderHandler.php" highlights="19,26,27,28,29,30,31,32"}
<?php

// src/Ordering/Application/Handler/CancelOrderHandler.php
declare(strict_types=1);

namespace App\Ordering\Application\Handler;

use App\Ordering\Application\Command\CancelOrder;
use App\Ordering\Application\Exception\AccessDeniedDomainException;
use App\Ordering\Domain\Repository\OrderRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class CancelOrderHandler
{
    public function __construct(
        private OrderRepository $orders,
        private AuthorizationCheckerInterface $auth,
    ) {}

    public function __invoke(CancelOrder $command): void
    {
        $order = $this->orders->get($command->orderId);

        // The attribute as a string, the same as in the controller: the constant
        // OrderVoter::CANCEL would tie the handler to the infrastructure.
        if (!$this->auth->isGranted('order.cancel', $order)) {
            throw new AccessDeniedDomainException(
                sprintf('Cancel not allowed for order %s', $command->orderId->value)
            );
        }

        $order->cancel(reason: $command->reason, when: new \DateTimeImmutable());
        $this->orders->save($order);

        // The example leaves out publishing events to keep the authorization
        // question readable. The async variant below completes it –
        // and without it, the aggregate and the read model drift apart.
    }
}
:::

Both exceptions thrown in this chapter are ordinary classes without framework dependencies. What separates them is the layer:
the authorization one belongs to the application, the time window to the domain, and the HTTP layer translates
each into a different HTTP status.

:::code{language="php" filename="src/Ordering/Application/Exception/AccessDeniedDomainException.php + src/Ordering/Domain/Exception/CancellationWindowExpiredException.php"}
<?php

// --- src/Ordering/Application/Exception/AccessDeniedDomainException.php ---

declare(strict_types=1);

namespace App\Ordering\Application\Exception;

/** The actor has no right to the operation. The HTTP layer translates this into 403. */
final class AccessDeniedDomainException extends \DomainException
{
}

// --- src/Ordering/Domain/Exception/CancellationWindowExpiredException.php ---

namespace App\Ordering\Domain\Exception;

use App\Ordering\Domain\ValueObject\OrderId;

/** The right is in order, only the window has passed. Hence 409, not 403. */
final class CancellationWindowExpiredException extends \DomainException
{
    public function __construct(
        public readonly OrderId $orderId,
        public readonly \DateTimeImmutable $placedAt,
        public readonly \DateTimeImmutable $attemptedAt,
    ) {
        parent::__construct(sprintf(
            'Order "%s" confirmed at %s can no longer be cancelled (attempted at %s).',
            $orderId->value,
            $placedAt->format('Y-m-d H:i'),
            $attemptedAt->format('Y-m-d H:i'),
        ));
    }
}
:::

After the check, the handler calls the domain operation `$order->cancel(...)`, which verifies the invariants (state, cancellation window) inside the aggregate. This creates **two independent barriers**: the Voter answers “may Petr do this?”, and the aggregate answers “can this be done right now at all?” The aggregate layer is covered in [section 11.06](#aggregate-level). The catch: the handler carries the `#[AsMessageHandler]` attribute, and in an asynchronous worker no token exists. The [next section](#async-authorization) deals with that.

### Voter in a Twig template {#voter-twig-heading}

The same Voter also covers decisions in the view, such as hiding the “Cancel order” button from anyone who does not own the order. The `is_granted()` function in Twig calls the same `AuthorizationCheckerInterface`. The controller passes the `now` variable (`\DateTimeImmutable`) to the template, because `isCancellable()` does not take the current time by itself. The template reads the aggregate directly, and for the detail of a single order that is enough. As soon as the screen needs the customer's name or data from another context, it should get a read model, not another getter on the aggregate:

:::code{language="twig" filename="templates/order/detail.html.twig" highlights="6,14"}
{# templates/order/detail.html.twig #}
{# The template touches only what the aggregate really has: the customer's identity,
   not a Customer object, and the enum value, not an invented label. #}
<h1>Order {{ order.id.value }}</h1>

{% if is_granted('order.view', order) %}
    <dl>
        <dt>Customer</dt><dd>{{ order.customerId.value }}</dd>
        <dt>Total</dt>   <dd>{{ (order.totalAmount.amountInCents / 100)|number_format(2, ',', ' ') }} CZK</dd>
        <dt>Status</dt>  <dd>{{ order.status.value }}</dd>
    </dl>
{% endif %}

{% if is_granted('order.cancel', order) and order.isCancellable(now) %}
    <form method="post" action="{{ path('order_cancel', {id: order.id.value}) }}">
        <button type="submit">Cancel order</button>
    </form>
{% endif %}

{# Refund is an operation for staff, not for the customer – the attribute lets
   it through only for the role from the Voter. The link points to a route the book
   does not supply, so it is commented out: path() to a nonexistent route breaks the
   whole template, and only once the first user with that role logs in. #}
{# {% if is_granted('order.refund', order) %}
    <a href="{{ path('order_refund', {id: order.id.value}) }}">Refund payment</a>
{% endif %} #}
:::

`{% if is_granted(...) %}` in Twig only hides the button. It does not stop a request sent by hand (curl, Postman, browser dev tools). The check in the view is *UX*, not a security barrier; that barrier stands in the handler.

:::callout{type="warn"}
### A Voter does not load the subject it decides about {#voter-anti-fetching-heading}

A Voter that calls `$this->repository->find($id)` for a subject that should have come to it as a parameter is an anti-pattern. It receives `$subject` in memory; the handler has already loaded it. A second load means a *duplicate query*, and at worst a *race condition*: between the query in the Voter and the operation in the handler, the entity changes, and the decision is made on stale state.

The ban does not apply to *supplementary* data that is not on the subject: team membership, delegation, a tenant hierarchy. The Voter has to load that, and the Symfony documentation assumes injected services in a Voter [[7]](https://symfony.com/doc/current/security/voters.html). Such queries belong behind a cache valid for the duration of the request; otherwise a list with two hundred rows generates two hundred queries.
:::

## 11.05 Authorization in an asynchronous context {#async-authorization}

As soon as a command travels through an asynchronous transport, the check through `AuthorizationCheckerInterface` stops working. A Messenger worker runs outside an HTTP request: the `TokenStorage` is empty, `$this->security->getUser()` returns `null`, and a Voter built on the token denies every call. Code that worked synchronously starts silently rejecting legitimate operations after the transport is switched.

The solution: **the command carries the actor's identity**. At the point of origin, typically in the controller, the token still exists. That is where `actorId` is written into the command as the user's domain identifier, not as a Symfony `UserInterface`. The handler then authorizes against this identity regardless of where and when it runs.

:::code{language="php" filename="src/Ordering/Application/Command/CancelOrder.php" highlights="16"}
<?php

// src/Ordering/Application/Command/CancelOrder.php
declare(strict_types=1);

namespace App\Ordering\Application\Command;

use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;

final readonly class CancelOrder
{
    public function __construct(
        public OrderId $orderId,
        public string $reason,
        public CustomerId $actorId, // the actor's identity from the point of origin
    ) {}
}
:::

:::code{language="php" filename="src/Ordering/Application/Handler/CancelOrderHandler.php (async variant)" highlights="34,36,37,38,39,40"}
<?php

// src/Ordering/Application/Handler/CancelOrderHandler.php (async variant)
declare(strict_types=1);

namespace App\Ordering\Application\Handler;

use App\Ordering\Application\Command\CancelOrder;
use App\Ordering\Application\Exception\AccessDeniedDomainException;
use App\Ordering\Domain\Repository\OrderRepository;
use App\SharedKernel\Domain\SystemActor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class CancelOrderHandler
{
    public function __construct(
        private OrderRepository $orders,
        private EntityManagerInterface $em,
        #[Target('event.bus')]
        private MessageBusInterface $eventBus,
    ) {}

    public function __invoke(CancelOrder $command): void
    {
        $order = $this->orders->get($command->orderId);

        // Authorization against the identity in the command – there is no token in the worker.
        // The system identity is not and never will be the owner, so it gets
        // a branch of its own. Without it, the handler rejects the saga's own compensation.
        $isSystem = $command->actorId->value === SystemActor::ID;

        if (!$isSystem && !$order->isOwnedBy($command->actorId)) {
            throw new AccessDeniedDomainException(
                sprintf('Cancel not allowed for order %s', $command->orderId->value)
            );
        }

        // The lock belongs to the process, so the process releases it itself. If
        // a separate command did it, the order in the queue would matter.
        if ($isSystem) {
            $order->releaseSagaLock();
        }

        $order->cancel(reason: $command->reason, when: new \DateTimeImmutable());
        $this->orders->save($order);
        $this->em->flush();

        // Without this step, the aggregate ends up cancelled, but the dashboard
        // stays on placed. Nothing fails – the states only drift apart.
        foreach ($order->releaseEvents() as $event) {
            $this->eventBus->dispatch($event);
        }
    }
}
:::

The asynchronous variant is the complete one. Both examples carry the same FQCN, so only one of them goes into the project – this one. The synchronous version above stays so that the authorization question itself is visible in it; it would not hold up in a worker, because `AuthorizationCheckerInterface` has no token there.

For the ownership rule, comparing `actorId` with the aggregate's owner is enough. The Voter does not disappear from the HTTP layer, though: before sending the command, the controller calls `is_granted` as quick feedback for the UI. The decisive check, however, sits in the handler and the aggregate and runs every time the command is processed, synchronously or asynchronously.

### When the worker needs the whole Voter {#async-is-granted-for-user}

A manual comparison of identities is enough for ownership. Role-dependent rules (only `ROLE_REFUND_AGENT` may refund) would then have to be written a second time in the worker, differently than in the Voter, which is exactly the duplication that [anti-pattern 3](#anti-duplication-heading) forbids. For this, Symfony has `UserAuthorizationCheckerInterface` and the `isGrantedForUser()` method, which runs the same Voters against a passed user without needing a session or a token in `TokenStorage`:

:::code{language="php" filename="src/Ordering/Application/Handler/RefundOrderHandler.php" highlights="20,28,30"}
<?php

// src/Ordering/Application/Handler/RefundOrderHandler.php
declare(strict_types=1);

namespace App\Ordering\Application\Handler;

use App\Ordering\Application\Command\RefundOrder;
use App\Ordering\Application\Exception\AccessDeniedDomainException;
use App\Ordering\Application\Security\ActorProvider;
use App\Ordering\Domain\Repository\OrderRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Security\Core\Authorization\UserAuthorizationCheckerInterface;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class RefundOrderHandler
{
    public function __construct(
        private OrderRepository $orders,
        private ActorProvider $actors,
        private UserAuthorizationCheckerInterface $auth,
    ) {}

    public function __invoke(RefundOrder $command): void
    {
        $order = $this->orders->get($command->orderId);
        // The actor is loaded by the identity in the command, not from a snapshot of roles
        $actor = $this->actors->byCustomerId($command->actorId);

        if (!$this->auth->isGrantedForUser($actor, 'order.refund', $order)) {
            throw new AccessDeniedDomainException(
                sprintf('Refund not allowed for order %s', $command->orderId->value)
            );
        }

        $order->refund($command->amount);
        $this->orders->save($order);
    }
}
:::

The example relies on three things the book does not develop further: `RefundOrder`
with the same structure as `CancelOrder`, `Order::refund()`, and `ActorProvider`.
The last of these is an application-layer interface with a single method, `byCustomerId()`, which returns
a Symfony `UserInterface`. It is implemented by a thin repository over `SecurityUser` in the infrastructure.
The handler thus does not touch the infrastructure; for the same reason, it passes the Voter attribute as a string. The refund serves here
as a second use case for comparing two approaches to authorization, not as part of
the ordering process; that process returns the payment through compensation in the saga.

The choice between the two variants is determined by the nature of the rule. Ownership is a relationship the aggregate knows by itself, and comparing `actorId` with `customerId` needs neither the Security component nor an extra query. As soon as the rule depends on roles, the role hierarchy, or attributes outside the aggregate, `isGrantedForUser()` pays off, with the rule written only once – in the Voter. The price is a query for the actor and a dependency of the application layer on the Security component, which the synchronous handler already carries anyway.

The pattern has its cost. Time passes between enqueuing and processing, and permissions may have changed in the meantime: the actor lost a role, someone blocked the account. A snapshot of roles bundled into the command therefore serves at most for audit; the state at the moment of processing is authoritative. The handler does not read permissions from the message, but verifies them against current data: it loads the actor, or it compares ownership, which, unlike roles, does not change.

System processes (cron, saga, batch) have no human actor. They get an explicit system identity with its own `actorId` and reserved rights, not an exemption from the check of the kind “if the actor is missing, allow everything.” Such a condition is exactly the fail-open default that the [Multi-tenancy – tenant context](#multi-tenancy) section warns against.

The identity is defined in one place. If the saga and the handler each held their own copy, they would drift apart at the first change, and the bug would only show in production:

:::code{language="php" filename="src/SharedKernel/Domain/SystemActor.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain;

/** The actor for processes without a human: sagas, cron, batch. */
final class SystemActor
{
    public const ID = '01920000-0000-7000-8000-000000000001';
}
:::

The right has to be granted to this identity explicitly, otherwise the saga's own compensation does not get through. The saga sends a cancellation, the handler compares `actorId` with the owner, they do not match, and after the retries are exhausted, the command ends up in the DLQ. The order stays paid and not cancelled without anything failing, and the saga does not know that its command was rejected. That is why `CancelOrderHandler` above tests the system identity in a branch of its own before the ownership check.

## 11.06 Aggregate-level – the domain decides for itself {#aggregate-level}

Some rules do not belong in the Voter. They require knowledge of the *domain state*, which the Voter should not take over from outside: a time window, the previous state of the order, invariants across entities inside the aggregate. They belong in the **aggregate root**, which enforces them with a *domain exception*.

A practical heuristic:

- A rule that requires the *state of the aggregate* (“the order must not be shipped and must not be older than 24 h”) belongs in the **aggregate**.
- A rule about the *relationship* between the actor and the aggregate (ownership, membership, hierarchy) is also defined by the **aggregate**. The aggregate knows it and keeps knowing it even when the command is processed asynchronously. The Voter asks about it rather than copying it.
- A rule about the *attributes of the actor* (“only `ROLE_REFUND_AGENT` may refund,” “not outside business hours”) belongs in the **Voter**. The aggregate knows nothing about roles and should not.

Teams disagree most often on the middle point. “Only the owner may cancel” sounds like a typical use-case rule; in fact, it is an invariant of the relationship between `Order` and `CustomerId`. The aggregate therefore answers it with the `isOwnedBy()` method, and both the Voter and the asynchronous handler call it instead of making their own comparison. The definition stays single; enforcement can happen in both places.

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (excerpt)"}
<?php

// An excerpt of the canonical aggregate from the Aggregate Design chapter. It adds only
// what authorization brings; the constructor, factories, and mapping do not change.
declare(strict_types=1);

namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\Event\OrderCancelled;
use App\Ordering\Domain\Exception\CancellationWindowExpiredException;
use App\Ordering\Domain\Exception\InvalidOrderStateTransitionException;
use App\Ordering\Domain\Exception\OrderLockedBySagaException;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderStatus;
use App\SharedKernel\Domain\AggregateRoot;

final class Order extends AggregateRoot
{
    private const CANCELLATION_WINDOW_SECONDS = 86_400; // 24 h

    public function cancel(string $reason, \DateTimeImmutable $when): void
    {
        // The lock is held by the process – see the chapter on sagas, the Saga isolation section.
        // This condition is in the canonical version from Aggregate Design too;
        // this listing replaces the method as a whole, not piece by piece.
        if ($this->sagaInProgress) {
            throw new OrderLockedBySagaException($this->id);
        }

        // A cancellation cannot bring back a shipped or delivered parcel – that is where
        // compensation in the saga takes over.
        if (in_array($this->status, [OrderStatus::Shipped, OrderStatus::Delivered], true)) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Cancelled->value,
            );
        }

        // A repeated cancellation is not the caller's error, there is just nothing left to do.
        if ($this->status === OrderStatus::Cancelled) {
            return;
        }

        // The window runs from confirmation. A draft does not have one yet, and nobody
        // cancels a cart in progress on a deadline either.
        if ($this->placedAt !== null) {
            $age = $when->getTimestamp() - $this->placedAt->getTimestamp();

            if ($age > self::CANCELLATION_WINDOW_SECONDS) {
                throw new CancellationWindowExpiredException(
                    $this->id,
                    $this->placedAt,
                    $when,
                );
            }
        }

        $this->status = OrderStatus::Cancelled;
        $this->record(new OrderCancelled(
            orderId:    $this->id,
            customerId: $this->customerId,
            reason:     $reason,
            occurredAt: $when,
        ));
    }

    public function isCancellable(\DateTimeImmutable $now): bool
    {
        // The template asks exactly this method, so it has to know about the lock as well.
        // Otherwise it offers a button whose command ends up in the dead-letter queue.
        if ($this->sagaInProgress) {
            return false;
        }

        if (in_array($this->status, [
            OrderStatus::Shipped,
            OrderStatus::Delivered,
            OrderStatus::Cancelled,
        ], true)) {
            return false;
        }

        return $this->placedAt === null
            || $now->getTimestamp() - $this->placedAt->getTimestamp()
               <= self::CANCELLATION_WINDOW_SECONDS;
    }

    // A relationship invariant: the aggregate knows ownership, not the Voter
    public function isOwnedBy(CustomerId $customerId): bool
    {
        return $this->customerId->equals($customerId);
    }
}
:::

The aggregate has no dependency on Symfony. It uses only standard PHP types and its own domain classes: no `TokenInterface`, `AuthorizationChecker`, or `UserInterface`. That is why it can be tested with a unit test without the Symfony Kernel. It reports failures with the `InvalidOrderStateTransitionException` and `CancellationWindowExpiredException` exceptions from `App\Ordering\Domain\Exception`. They carry domain context (when the order was confirmed, when the cancellation attempt came), and the HTTP layer translates them into 409 Conflict, not 403 Forbidden. *This is not an authorization failure; it is a domain state.*

The helper method `isCancellable()` is a query without side effects. The UI uses it to hide the button: the Twig template calls it with the `now` variable from the controller and combines it with `is_granted`. It shares the window with `cancel()` through the `CANCELLATION_WINDOW_SECONDS` constant, so no duplication arises. What remains are domain events: after a successful operation, the aggregate records `OrderCancelled` by calling `record()`, and the handler collects them after `repository->save()` through `releaseEvents()` and publishes them (typically through the [Outbox](/outbox-pattern)). The aggregate itself never calls the `EventDispatcher`.

Here, the aggregate does **not** handle the question “may Petr?”; the Voter answered it in [section 11.04](#use-case-voter). The aggregate answers *“can it be done right now at all?”*, and its “no” holds even when the Voter said “yes”: Petr is the owner, but the order has already shipped. Both barriers are independent, and both are necessary.

`cancel()` above **replaces** the version from Aggregate Design as a whole, not piece by piece: it carries the same
state conditions and the lock, and adds the window to them. Only the `isCancellable()` method is new;
`isOwnedBy()` is in the listing for completeness and matches the version from Aggregate Design. The constructor,
the factories, and `markPaid()` stay as [Aggregate Design](/navrh-agregatu#references-by-id) introduces them. The state condition is therefore the same as there: it blocks a shipped and a delivered order, not everything except `Confirmed`. Narrowing it to `Confirmed` would look stricter, but it would break compensation: the saga cancels a **paid** order, the handler would reject the cancellation, and the order would be left hanging.

### End-to-end walkthrough: a cancellation request {#aggregate-trace-heading}

What happens when the customer Petr clicks “Cancel order #42” in the interface:

1. **Edge (firewall).** Symfony verifies the JWT or the session. Without verification → 401. Petr is logged in, so processing continues.
2. **Edge (access_control).** The URL `/order/42/cancel` falls under `IS_AUTHENTICATED_FULLY`. Petr is logged in, so processing continues.
3. **Controller** validates the input (CSRF token, request body), creates `CancelOrder(orderId: 42, reason: 'changed mind', actorId: <Petr's CustomerId>)`, and hands it to the message bus. Before that, `#[IsGranted(..., statusCode: 404)]` has already stopped anyone who does not own the order with a 404.
4. **Application Handler** (`CancelOrderHandler`) loads the aggregate from the repository: `$order = $repo->get($orderId)`.
5. **Use Case.** The synchronous handler calls `$auth->isGranted('order.cancel', $order)`, and `OrderVoter` asks the aggregate through `$order->isOwnedBy($user->customerId())`; the asynchronous variant calls `isOwnedBy()` directly with the `actorId` from the command. Petr is the owner → processing continues. *If he were not, and the command came through an entry point other than the controller → `AccessDeniedDomainException` → HTTP 403.*
6. **Aggregate.** The handler calls `$order->cancel('changed mind', $now)`. The aggregate verifies that the order is neither shipped nor delivered and that no more than 24 h have passed since confirmation. Petr confirmed it 30 minutes ago → the state changes to `Cancelled`, and the `OrderCancelled` event is created. *If it had already shipped → `InvalidOrderStateTransitionException` → HTTP 409.*
7. **Persistence + outbox.** The handler calls `$repo->save($order)` and stores the state of the aggregate. With the [Outbox Pattern](/outbox-pattern), the `OrderCancelled` event goes into the outbox table in the same transaction; the handler above sends it straight to the event bus to keep the example simple.
8. **Field-level (response).** The controller redirects to the order detail. If the detail contained `audit_log` and Petr were not an admin, the read model would leave it out: for his own order, he sees the status, but not who modified it and when.

Each layer fails in its own way: a different HTTP status, a different error message, different logs. A generic “Access denied” is not enough.

:::callout{type="note"}
### 403 vs. 409: which error when? {#aggregate-403-vs-409-heading}

A detail with a large impact on UX. When the Voter says “no” (Petr is not the owner), the application returns **HTTP 403 Forbidden**: the logged-in user has no permission. When the aggregate says “no” (the order has already shipped), it is **HTTP 409 Conflict**: the user has the right, but the state of the resource does not allow the operation. The HTTP layer therefore maps the exceptions separately: `AccessDeniedDomainException → 403`, `InvalidOrderStateTransitionException → 409`. The UI can then show an understandable message (“The order can no longer be cancelled, it has been shipped”) instead of a generic “Access denied.”

The translation does not happen by itself, though. Without a listener, the domain exception bubbles up as a 500,
even though the user did everything right and only missed the window.

This holds only for **synchronous** processing. As soon as `CancelOrder` is routed to `async_commands` in `messenger.yaml`
(the chapter on sagas does this), the handler runs in a different process.
The user gets a redirect, because at the moment of the response nobody knows yet how the processing will turn out,
and the exception ends up in the failed transport. This is a deliberate trade-off, not a bug. The rejection, however,
must then be detected earlier by whoever renders the form: the template calls `isCancellable()` and does not
offer the button at all.

:::code{language="php" filename="src/Ordering/Infrastructure/Http/DomainExceptionListener.php"}
<?php

declare(strict_types=1);

// The listener knows Ordering's exceptions, so it belongs in Ordering's infrastructure,
// not in SharedKernel – shared code does not depend on a specific context.
namespace App\Ordering\Infrastructure\Http;

use App\Ordering\Application\Exception\AccessDeniedDomainException;
use App\Ordering\Domain\Exception\CancellationWindowExpiredException;
use App\Ordering\Domain\Exception\InvalidOrderStateTransitionException;
use App\Ordering\Domain\Exception\OrderNotFoundException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

#[AsEventListener]
final readonly class DomainExceptionListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        // The synchronous bus wraps the exception from the handler, so what arrives
        // here is the envelope, not the domain exception.
        if ($exception instanceof HandlerFailedException) {
            $exception = $exception->getPrevious() ?? $exception;
        }

        $status = match (true) {
            $exception instanceof AccessDeniedDomainException => 403,
            $exception instanceof InvalidOrderStateTransitionException,
            $exception instanceof CancellationWindowExpiredException => 409,
            // Without this arm, the detail of a nonexistent order returns 500,
            // while the neighboring path with an invalid ID format returns 404.
            // The difference only shows up in production logs.
            $exception instanceof OrderNotFoundException => 404,
            default => null,
        };

        if ($status === null) {
            return;
        }

        $event->setResponse(new JsonResponse(
            ['error' => $exception->getMessage()],
            $status,
        ));
    }
}
:::

The third option is **404 Not Found** instead of 403. A 403 response for a foreign identifier confirms that the record exists, and an attacker only has to walk through the ID range to map other people's data. Symfony has `#[IsGranted(..., statusCode: 404)]` for this. The price is the readability of the error: a user who lost the permission legitimately sees “page does not exist” and cannot tell why. A reasonable split: 404 for public endpoints with guessable identifiers, 403 inside the administration, where all actors are trusted.
:::

## 11.07 Field-level – read model filtering {#field-level}

The previous three layers dealt with *actions* and the *admissibility* of an operation. Field-level deals with **the visibility of a specific field** in an otherwise permitted read. The classic example: both the customer and the admin see the order detail, but only the admin sees the `audit_log` column (who modified the order and when).

There are two approaches with different trade-offs.

### Approach 1: Twig if (view level) {#field-twig-heading}

The simplest, but with *data leakage*: everything is loaded from the database, and part of it is only discarded in the view. For most UIs that is enough; for sensitive data it is not – it leaks through HTML comments, JSON serialization in a JS application, or ETag hashing.

:::code{language="twig" filename="templates/order/detail.html.twig (variant over the read model)" highlights="9,10,11,12,13,14,15,16,17,18"}
{# A different variant of the same template than in 11.04. That one reads the aggregate, this one
   reads OrderDetailDto from the read model below – the screen needs the audit log,
   which the aggregate does not carry. Only one of them goes into the project, not both. #}
<dl>
    <dt>Customer</dt> <dd>{{ order.customerId }}</dd>
    <dt>Total</dt>    <dd>{{ (order.totalAmount / 100)|number_format(2, ',', ' ') }} CZK</dd>
    <dt>Status</dt>   <dd>{{ order.status }}</dd>

    {% if is_granted('order.audit_log', order) %}
        <dt>Audit log</dt>
        <dd>
            <ul class="audit">
                {% for entry in order.auditLog %}
                    <li>{{ entry.at|date }}: {{ entry.action }} ({{ entry.actor }})</li>
                {% endfor %}
            </ul>
        </dd>
    {% endif %}
</dl>
:::

### Approach 2: Query filter (read model) {#field-query-heading}

Sensitive fields are *never loaded* from the database at all, and the read model returns different DTOs depending on the role. Data does not leak; the price is duplication (two queries, two DTO structures). It fits PII, financial data, and audit logs.

:::code{language="php" filename="src/Ordering/Infrastructure/ReadModel/OrderDetailReadModel.php" highlights="28,37,38,39,40,41,42,43,44,45"}
<?php

// src/Ordering/Infrastructure/ReadModel/OrderDetailReadModel.php
declare(strict_types=1);

namespace App\Ordering\Infrastructure\ReadModel;

use App\Ordering\Application\ReadModel\OrderDetailDto;
use App\Ordering\Domain\Exception\OrderNotFoundException;
use App\Ordering\Domain\ValueObject\OrderId;
use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Authorization\UserAuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class OrderDetailReadModel
{
    public function __construct(
        private Connection $db,
        private UserAuthorizationCheckerInterface $auth,
    ) {}

    public function forUser(string $orderId, UserInterface $user): OrderDetailDto
    {
        // The read model reads the order_dashboard projection from the CQRS chapter, not
        // the aggregate's table. The total amount is precomputed there; over `orders`
        // it would have to be computed with a join across the items.
        $columns   = 'order_id, customer_id, total_amount, status, placed_at';
        $seesAudit = $this->auth->isGrantedForUser($user, 'ROLE_ADMIN');

        $sql = "SELECT {$columns} FROM order_dashboard WHERE order_id = :id";

        $row = $this->db->fetchAssociative($sql, ['id' => $orderId]);
        if ($row === false) {
            throw OrderNotFoundException::withId(OrderId::fromString($orderId));
        }

        // The audit log is a table of its own, not a column of the projection – the query
        // for it is not issued at all when the actor may not see it.
        $row['audit_log'] = $seesAudit
            ? $this->db->fetchAllAssociative(
                'SELECT at, action, actor FROM order_audit_log
                  WHERE order_id = :id ORDER BY at',
                ['id' => $orderId],
            )
            : null;

        return OrderDetailDto::fromRow($row, includeAudit: $seesAudit);
    }
}
:::

The table is created by a migration. It belongs in the `schema_filter` from the [CQRS chapter](/cqrs#read-model-optimalizace)
for the same reason as the other projections; otherwise `migrations:diff` proposes dropping it:

:::code{language="sql" filename="migrations/Version20260906130000.php (excerpt)"}
CREATE TABLE order_audit_log (
    id       BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    order_id UUID         NOT NULL,
    at       TIMESTAMP(0) NOT NULL,
    action   VARCHAR(64)  NOT NULL,
    actor    VARCHAR(255) NOT NULL
);

CREATE INDEX idx_audit_order ON order_audit_log (order_id, at);
:::

```yaml
# config/packages/doctrine.yaml – the list has to be extended
schema_filter: '~^(?!order_dashboard|reporting_orders|order_audit_log)~'
```

The read model goes directly to DBAL, so it lives in the infrastructure, the same as the read models in the CQRS chapter.
The DTO it returns belongs to the application layer. It holds only what the screen actually received. `auditLog` is `null` if the query
did not select it. Compared with an empty array, this carries a different meaning: the log was not loaded, not that it
contained no entries.

:::code{language="php" filename="src/Ordering/Application/ReadModel/OrderDetailDto.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\ReadModel;

final readonly class OrderDetailDto
{
    /** @param list<array<string, mixed>>|null $auditLog */
    public function __construct(
        public string $orderId,
        public string $customerId,
        public int $totalAmount,
        public string $status,
        public \DateTimeImmutable $placedAt,
        public ?array $auditLog = null,
    ) {}

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row, bool $includeAudit): self
    {
        return new self(
            orderId:     (string) $row['order_id'],
            customerId:  (string) $row['customer_id'],
            totalAmount: (int) $row['total_amount'],
            status:      (string) $row['status'],
            placedAt:    new \DateTimeImmutable((string) $row['placed_at']),
            auditLog:    $includeAudit ? (array) ($row['audit_log'] ?? []) : null,
        );
    }
}
:::

Choosing between the approaches:

| Criterion | Twig if | Query filter |
|---|---|---|
| Data leakage | Risk (data in memory; with an API/SPA, it leaks into the response) | No |
| Implementation complexity | Trivial | Requires different DTOs / read models |
| Suitable for | hiding in the UI, non-strict protection | PII, finance, audit log, GDPR |
| Testing | Twig integration test | Unit + integration test of the read model |
| Compliance with OWASP A01:2021 | Insufficient – see [[8]](https://owasp.org/Top10/A01_2021-Broken_Access_Control/) | Yes (enforcement on the server) |

For non-sensitive data, Twig if is enough and saves time; for sensitive data, always a query filter. The rating in the last row is an interpretation, not a quotation. In the “A01 Broken Access Control” category, OWASP accepts only checks in trusted server-side code and lists among the weaknesses bypassing a check by modifying the HTML page or the API request. Twig if does run on the server, but it has already loaded the data. Anyone who gets to it by another route (API, export) bypasses the condition in the template.

### Lists: a Voter cannot answer “which objects may they see?” {#field-list-filtering}

A Voter answers a closed question: *may this user access this specific object?* A list endpoint, however, needs the opposite question: *which of ten thousand objects may they see?* The difference looks formal; in practice, it is the ceiling of the whole framework built on Voters.

The naive solution loads a page of results and filters it in PHP:

:::code{language="twig" filename="templates/order/list.html.twig (anti-pattern)"}
{# templates/order/list.html.twig (anti-pattern) #}
{% for order in orders %}
    {% if is_granted('order.view', order) %}
        <tr><td>{{ order.id.value }}</td><td>{{ order.status.value }}</td></tr>
    {% endif %}
{% endfor %}
:::

Two things break at once. Pagination stops adding up: the query returns 20 rows, the filter discards 7 of them, and the user sees a page of thirteen items. Nobody counts the total until everything is loaded. Performance also degrades linearly: every row goes through a decision across all registered Voters, so twenty rows and five Voters mean a hundred decisions per render. Without overriding `supportsAttribute()` and `supportsType()` (see the [implementation details of the Voter](#use-case-voter)), nothing comes off that number.

Authorization therefore belongs in the query. The read model receives the actor's identity and projects it into the `WHERE`:

:::code{language="php" filename="src/Ordering/Infrastructure/ReadModel/OrderListReadModel.php" highlights="21,22,23,24,25"}
<?php

// src/Ordering/Infrastructure/ReadModel/OrderListReadModel.php
declare(strict_types=1);

namespace App\Ordering\Infrastructure\ReadModel;

use App\Ordering\Domain\ValueObject\CustomerId;
use Doctrine\DBAL\Connection;

final readonly class OrderListReadModel
{
    public function __construct(private Connection $db) {}

    /** @return list<array<string, mixed>> */
    public function visibleTo(CustomerId $actor, bool $isAdmin, int $limit, int $offset): array
    {
        $sql = 'SELECT order_id, status, total_amount, placed_at FROM order_dashboard';
        $params = ['limit' => $limit, 'offset' => $offset];

        // Authorization is part of the query, not of postprocessing
        if (!$isAdmin) {
            $sql .= ' WHERE customer_id = :actor';
            $params['actor'] = $actor->value;
        }

        $sql .= ' ORDER BY placed_at DESC LIMIT :limit OFFSET :offset';

        return $this->db->fetchAllAssociative($sql, $params);
    }
}
:::

The condition in the `WHERE`, however, is a *second rendering* of a rule that `OrderVoter` already knows. A single definition cannot be kept here, because SQL and PHP are different languages; the link can be named, though. What works is keeping both in one class, or at least in one directory, and adding a comment that refers to the Voter. The main safeguard is a test: it walks through the orders returned by the read model and verifies for each one that the Voter says yes. When the two drift apart, the test fails.

The models that grew up around Zanzibar name this split directly: `Check` is a question about one object, `ListObjects` returns a set. For the second of these, Symfony 8 has no native support. A Voter is a good *Policy Enforcement Point* and claims nothing more. Details in the [ReBAC: when a permission is a relationship, not an attribute](#rebac) section.

## 11.08 Policy-based approach (ABAC) {#policy-based}

**RBAC** (Role-Based Access Control) asks about the role. **ABAC** (Attribute-Based Access Control) evaluates a combination of attributes of the subject, the action, the resource, and the context against a policy and returns permit / deny. The move from the first to the second is not decided by the number of rules, but by three qualitative signals: the policy must be readable by someone outside the development team, it changes at a different pace than the code, or several applications share it. As long as none of them applies, Voters are enough, and another abstraction is only extra work.

NIST SP 800-162 provides a vocabulary for this layer that external engines use as well [[2]](https://csrc.nist.gov/publications/detail/sp/800-162/final). The **PEP** (Policy Enforcement Point) is the place where a decision is enforced: in Symfony, `access_control`, `#[IsGranted]`, and the `isGranted()` call in the handler. The decision itself is made in the **PDP** (Policy Decision Point), here the decision manager with its Voters, or possibly a remote engine. The **PIP** (Policy Information Point) supplies attributes, and the **PAP** (Policy Administration Point) manages policies. The four-layer framework from [11.02](#ctyri-vrstvy) is therefore a placement of PEPs; the PDP stays single.

The following example builds the ABAC model explicitly: a `Policy` as a collection of `Rule` objects evaluated against a subject/user/context triple. Its purpose is to make the model visible. Whether such code is worth writing is discussed at the [end of the section](#abac-vlastni-vs-voter); in most Symfony projects, it is not.

:::code{language="php" filename="src/SharedKernel/Authorization/Policy.php + Rule.php + PolicyContext.php"}
<?php

// src/SharedKernel/Authorization/Policy.php
declare(strict_types=1);

namespace App\SharedKernel\Authorization;

// Three classes, three files – otherwise PSR-4 finds only the first one.
interface Policy
{
    public function name(): string;

    /** @return list<Rule> */
    public function rules(): array;
}

final readonly class Rule
{
    public function __construct(
        public string $expression,
        public string $description,
    ) {}
}

final readonly class PolicyContext
{
    public function __construct(
        public object $subject,
        public object $user,
        public \DateTimeImmutable $now,
    ) {}
}
:::

:::code{language="php" filename="src/Ordering/Authorization/CancelOrderPolicy.php" highlights="22,23,24,25,26,27,28,29,30,31,32,33,34,35"}
<?php

// src/Ordering/Authorization/CancelOrderPolicy.php
declare(strict_types=1);

namespace App\Ordering\Authorization;

use App\SharedKernel\Authorization\Policy;
use App\SharedKernel\Authorization\Rule;

final class CancelOrderPolicy implements Policy
{
    public function name(): string
    {
        return 'order.cancel';
    }

    /** @return list<Rule> */
    public function rules(): array
    {
        return [
            new Rule(
                // user.customerId is private – ExpressionLanguage does not find
                // a getter for it, so the method is called.
                expression:  'subject.customerId == user.customerId()',
                description: 'Order owner only',
            ),
            new Rule(
                expression:  'subject.status.value == "confirmed"',
                description: 'The order must be confirmed',
            ),
            new Rule(
                expression:  'subject.placedAt.getTimestamp() >= now - 86400',
                description: 'The 24 h cancellation window has not expired yet',
            ),
        ];
    }
}
:::

Writing expressions has its pitfalls, and the errors show only at runtime. ExpressionLanguage reads public properties and calls public methods. It does not find getters for private fields, so the policy subject must have its state readable from outside: either a snapshot with public fields, or an aggregate with `public private(set)` like the canonical `Order`. The component cannot subtract a `DateTimeImmutable` from a number: the date is converted to a Unix timestamp through a method of the object (`subject.placedAt.getTimestamp()`), and `now` comes from the evaluator's variables as a number, not as an object. A backed enum is not compared directly: `subject.status == "confirmed"` fails; what gets compared is the value `subject.status.value`. And because expressions are strings, static analysis does not see them; every rule must be covered by a test, see [Policy: a table-driven unit test](#testing-policy-heading).

The rules `subject.status.value == "confirmed"` and the 24 h window are in the policy only to illustrate the ABAC notation. As section 11.06 describes, domain invariants belong in the aggregate, and the policy checks them at most as a preliminary check (defense in depth). The source of truth remains the aggregate, which rejects an invalid command even without the authorization layer.

A simple `PolicyEvaluator` evaluates the rules in a given context using Symfony ExpressionLanguage. The package is not in the base installation, so the first step is `composer require symfony/expression-language`:

:::code{language="php" filename="src/SharedKernel/Authorization/PolicyEvaluator.php"}
<?php

// src/SharedKernel/Authorization/PolicyEvaluator.php
declare(strict_types=1);

namespace App\SharedKernel\Authorization;

use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

final class PolicyEvaluator
{
    public function __construct(private readonly ExpressionLanguage $expr = new ExpressionLanguage()) {}

    /**
     * Returns the first violated rule, or null if all of them passed.
     */
    public function evaluate(Policy $policy, PolicyContext $ctx): ?Rule
    {
        $vars = [
            'subject' => $ctx->subject,
            'user'    => $ctx->user,
            'now'     => $ctx->now->getTimestamp(),
        ];
        foreach ($policy->rules() as $rule) {
            if (!$this->expr->evaluate($rule->expression, $vars)) {
                return $rule;
            }
        }
        return null;
    }
}
:::

What this approach brings and what it costs:

| | Policy over ExpressionLanguage | Voter |
|---|---|---|
| Reason for denial | returns the violated rule | `Vote::addReason()` since Symfony 7.3 |
| Versioning | a class in the repo, git history | the same |
| Static analysis | expressions are strings, PHPStan does not see them | full |
| Subject | must have publicly readable state | any object |
| Composition of votes | custom code | `AccessDecisionManager` and strategies |

The last two rows are the hidden cost that tables of benefits usually leave out. ExpressionLanguage sees only public properties and methods. The canonical `Order` with `public private(set)` meets that; an aggregate whose state is readable only through private fields does not. Then an extra snapshot appears, which has to be kept in sync with the domain. On top of that, votes are composed by a custom evaluator instead of the decision manager, so the strategies from [11.04](#access-decision) do not apply.

### Custom evaluator, or a Voter with `Vote`? {#abac-vlastni-vs-voter}

There used to be one strong argument for a custom `PolicyEvaluator`: knowing *which* rule failed, not just that access was not granted. Since Symfony 7.3, the Security component can do this by itself. A Voter accepts the optional parameter `?Vote $vote` and can write a reason into it. The application layer then reads the whole decision through `Security::getAccessDecision()`, which was added in version 7.4:

:::code{language="php" filename="src/Ordering/Infrastructure/Security/OrderVoter.php (excerpt: voteOnAttribute with reasons)" highlights="10,15,20"}
// src/Ordering/Infrastructure/Security/OrderVoter.php (with reasons, only the CANCEL branch)
protected function voteOnAttribute(
    string $attribute,
    mixed $subject,
    TokenInterface $token,
    ?Vote $vote = null,
): bool {
    $user = $token->getUser();
    if (!$user instanceof SecurityUser) {
        $vote?->addReason('The actor is not a logged-in application user.');
        return false;
    }

    if (!$subject->isOwnedBy($user->customerId())) {
        $vote?->addReason('Only the owner may cancel the order.');
        return false;
    }

    if (!$subject->isCancellable(new \DateTimeImmutable())) {
        $vote?->addReason('The 24 h window for cancelling the order has expired.');
        return false;
    }

    return true;
}
:::

The reasons are read from the public property `$vote->reasons` (an array of strings); the `Vote` class has no getter. The same goes for `AccessDecision`, where the result is the `$decision->isGranted` property. The application layer pulls them out of the `AccessDecision` and passes them into the error response:

:::code{language="php" filename="src/Ordering/Infrastructure/Http/ExplainedAccessDenied.php (excerpt: method body)"}
// src/Ordering/Infrastructure/Http/ExplainedAccessDenied.php
$decision = $this->security->getAccessDecision(OrderVoter::CANCEL, $order);

if (!$decision->isGranted) {
    $reasons = [];
    foreach ($decision->votes as $vote) {
        // Vote::$reasons is a public property, not a getter
        $reasons = array_merge($reasons, $vote->reasons);
    }

    throw new AccessDeniedDomainException(implode(' ', $reasons));
}
:::

The example deliberately checks the state of the aggregate as well, to show what is gained. The rule, however, stays defined in `Order::isCancellable()`; the Voter calls it rather than copying it.

The conclusion for Symfony 8: a custom `Policy`/`Rule` layer does not pay off. It gives the same answers as Voters, but without static analysis, without decision strategies, and with an extra model. ABAC remains useful as a *way of thinking* about rules, but the implementation is built from Voters. An external engine comes into play only when the policy has to live outside the application: several services share it, another team manages it, or an auditor checks it independently of the deploy cycle. That is when OPA with the Rego language or Cerbos becomes an option, and the Voter turns into a thin PEP that asks a remote PDP. The interface between them is standardized by the AuthZEN Authorization API 1.0, approved in January 2026 [[9]](https://openid.net/wg/authzen/).

### ReBAC: when a permission is a relationship, not an attribute {#rebac}

OPA is not the last stop. The shift of recent years points toward **ReBAC** (Relationship-Based Access Control), where access is derived from relationships between users and objects *and between objects themselves*. A typical rule: “a user sees a document if they have access to its parent folder.” RBAC fails on hierarchies, sharing, and multi-tenancy: either a role appears for every combination, or the logic fragments across Voters.

The reference model is **Zanzibar**, Google's authorization system described at USENIX ATC '19. It stores relationships as `object#relation@user` tuples, describes the relationship configuration in its own namespace language, and handles consistency with tokens called zookies. The operational numbers from the paper give a sense of scale: trillions of ACL entries, millions of authorization checks per second, and p95 latency under 10 ms. Today there are two open implementations of the same model: **OpenFGA** (a CNCF project) and **SpiceDB** from Authzed, with a schema language that distinguishes stored relationships from computed permissions.

:::callout{type="warn"}
### In practice, there is no PHP client {#rebac-php-heading}

The ecosystem around ReBAC leaves PHP out so far. Official OpenFGA SDKs exist for Node.js, Go, .NET, Python, and Java; PHP is not among them. The community `evansims/openfga-php` is marked as abandoned on Packagist. For SpiceDB, there is no PHP package at all. Cerbos has an official `cerbos/cerbos-sdk-php`, but with adoption in the thousands of downloads. Anyone who wants a ReBAC engine in a Symfony project writes an HTTP or gRPC client and maintains it themselves. Before that, it pays to check whether the problem really requires a relationship graph, or whether a link table and a Voter that queries it are enough.
:::

:::callout{type="pattern"}
### RBAC vs. ABAC: when to switch? {#abac-vs-rbac-heading}

RBAC is enough as long as *“the role describes the permission by itself”* holds: the admin may do everything, the customer may act on their own data, the refund agent may issue refunds. As soon as permissions depend on *relationships between entities* (tenant, ownership, a time window, a state machine), the number of roles gets out of control. Either narrowly specific roles such as `ROLE_TENANT_42_ORDER_REFUND_AGENT` appear, or Voters with 200 lines of if-else. That is the time to think in ABAC terms, that is, in attributes instead of roles. The implementation in Symfony 8 still stays in Voters; a custom policy layer does not pay off until the policy has to live outside the application.
:::

## 11.09 Multi-tenancy – tenant context {#multi-tenancy}

Multi-tenancy is a special case of ABAC: one application serves several *separate customers* (organizations, clients, tenants), and none of them may see another's data. There are three architectural strategies:

- **Row-based** – a shared database, shared tables, a `tenant_id` column everywhere. The cheapest, the least isolation, and it requires careful filters.
- **Schema-based** – a shared database, a separate schema per tenant (PostgreSQL `SET search_path`). Medium isolation. Performance depends on the number of tenants: smaller tables help large tenants, but thousands of schemas burden the catalog, migrations, and connection pooling.
- **Database-based** – a separate database per tenant. The highest isolation and the highest cost (a DB connection per tenant, migrations × N).

The choice among them relates to the size of the installation. Row-based suits a SaaS with a large number of small tenants, schema-based fits where backups and migrations should be separated per tenant, and database-based is for regulated domains. The criterion is the same every time: how expensive the mistake is when two tenants meet in one response. For row-based, the established tool in Symfony is the **Doctrine SQLFilter**.

This looks like a contradiction of [mistake 3](#tri-chyby-doctrine-heading), which labeled filtering in the persistence layer an anti-pattern. The contradiction is only apparent, and the difference lies in what the filter answers. The tenant is the **context of the query**, not an authorization decision about an action: a dimension that every query in a request carries, just like the language or the time zone. The decision “Petr may cancel order #42” does not belong in SQL, because the handler then cannot tell a nonexistent record from a foreign one. The question “which tenant does this request belong to” does belong in SQL, because the answer is single and unchanging for the whole request.

:::code{language="php" filename="src/SharedKernel/Infrastructure/Doctrine/TenantFilter.php" highlights="16,17,18,19,20,21,22,23,24"}
<?php

// src/SharedKernel/Infrastructure/Doctrine/TenantFilter.php
declare(strict_types=1);

namespace App\SharedKernel\Infrastructure\Doctrine;

use App\SharedKernel\Domain\TenantAware;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

final class TenantFilter extends SQLFilter
{
    public function addFilterConstraint(ClassMetadata $targetEntity, $targetTableAlias): string
    {
        if (!$targetEntity->reflClass->implementsInterface(TenantAware::class)) {
            return '';
        }

        return sprintf(
            '%s.tenant_id = %s',
            $targetTableAlias,
            $this->getParameter('tenant_id'),
        );
    }
}
:::

The marker interface is empty and says only “this entity belongs to a tenant.” Without it, the filter
fails on the first query with `Interface … does not exist`, and because it is enabled globally,
it brings down every query in the application:

:::code{language="php" filename="src/SharedKernel/Domain/TenantAware.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain;

/**
 * A marker for entities that belong to a specific tenant. It has no methods –
 * the filter only asks whether the entity implements it.
 */
interface TenantAware
{
}
:::

The filter adds a `tenant_id = ?` clause to every query on an entity that implements `TenantAware`. As long as no entity implements it, the filter is a no-op: enabled, but without effect. The marker does not belong on `SecurityUser`. That class is loaded by the provider **inside** the firewall, that is, before the listener manages to set the parameter, and login would fail with `Parameter 'tenant_id' does not exist`. The tenant-scoped classes are the domain entities behind the firewall, not the class the firewall uses for authentication. Enabling the filter in `config/packages/doctrine.yaml`:

:::code{language="yaml" filename="config/packages/doctrine.yaml (excerpt: tenant filter)"}
# config/packages/doctrine.yaml
doctrine:
    orm:
        filters:
            tenant:
                class:   App\SharedKernel\Infrastructure\Doctrine\TenantFilter
                enabled: true  # fail-closed: the filter always runs, the listener supplies the parameter
:::

Watch the default state. A disabled or unconfigured filter adds no WHERE to the SQL, and the query returns the data of all tenants. The SQLFilter is *fail-open* by its nature, and that is the main risk of the whole approach. The configuration above therefore enables the filter globally (`enabled: true`): it runs for every query, and a missing `tenant_id` ends in an exception, not in a data leak.

One gap remains even then. The filter does not cover loading the **inverse side of a one-to-one association**.
Measured on ORM 3.6, the other end of the relationship returns even a record of a foreign tenant, although through `find()`
or DQL you would not get the same record. Where security depends on tenant separation, the tenant check
also belongs in the domain layer, not only in the filter.

The parameter value is supplied by a kernel event listener after authentication:

:::code{language="php" filename="src/SharedKernel/Infrastructure/Http/TenantContextListener.php" highlights="14,28,29,30,31,32,33,34,35,36"}
<?php

// src/SharedKernel/Infrastructure/Http/TenantContextListener.php
declare(strict_types=1);

namespace App\SharedKernel\Infrastructure\Http;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

#[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
final readonly class TenantContextListener
{
    public function __construct(
        private EntityManagerInterface $em,
        private TokenStorageInterface $tokens,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $token = $this->tokens->getToken();
        $user  = $token?->getUser();
        if ($user === null || !method_exists($user, 'tenantId')) {
            return; // public endpoint, anonymous request
        }

        $tenantId = $user->tenantId()->value;
        $filter   = $this->em->getFilters()->enable('tenant');
        $filter->setParameter('tenant_id', $tenantId);
    }
}
:::

Calling `enable('tenant')` in the listener is harmless for a globally enabled filter: it returns the existing instance, on which you only set the parameter.

Three details:

- **Priority 7** in `AsEventListener`. In Symfony, *higher priority = earlier execution*. The firewall registers its `onKernelRequest` with priority 8, so a listener that already needs the authenticated user must have a priority *lower than 8* (typically 7 or 0). Details in the [EventDispatcher documentation](https://symfony.com/doc/current/event_dispatcher.html).
- **Main request guard.** Without `$event->isMainRequest()`, the filter would also be set for sub-requests (ESI, render fragments), where there usually is no token and the listener would fail.
- **An anonymous request does not get the parameter.** For public endpoints (login, register, health), the listener stops at the guard, and `tenant_id` stays unset. The first query on a `TenantAware` entity then throws an exception, because a globally enabled filter without a parameter does not let the query through. The loud failure is intentional here: a public endpoint has no tenant data to read. If it reads some anyway, the request should be rejected already at the firewall.

:::callout{type="warn"}
### Fail-closed has to be built, it does not happen by itself {#multi-tenancy-fail-open-heading}

A common misconception: “without an active filter, tenant data is not returned.” In reality, *all* of it is returned, across tenants. Fail-closed behavior rests on three measures. The filter runs globally (`enabled: true`), not only after activation in the listener, so a forgotten activation means an exception, not a data leak. The `tenant_id` parameter is mandatory: Doctrine requires it when building the query and fails without it. And a request without a known tenant (an anonymous request, a CLI command, a Messenger worker) should end earlier, at the firewall or in the listener. Where rejection is not possible, an impossible `tenant_id` value that matches no row does the job. The kernel listener does not serve CLI and worker processes; there, the tenant context is set by Messenger middleware or by the command itself, otherwise the first query fails.
:::

:::callout{type="warn"}
### Watch out: the filter does not apply to native SQL or Redis {#multi-tenancy-warn-heading}

The Doctrine SQLFilter modifies SQL generated by the ORM: DQL/QueryBuilder, `EntityManager::find()`, and lazy loading of collections. On `$conn->executeQuery('SELECT ...')`, Redis, Elasticsearch, or an external HTTP API, *no filter applies*, and `tenant_id` is added there by hand. Code review therefore has to watch for raw SQL without `tenant_id` in the `WHERE`. Static analysis can detect such queries too (a custom PHPStan rule or PHPArkitect).

Nor does the filter affect entities that already sit in the identity map – they are returned as the EntityManager loaded them, until someone clears it. Temporary disabling (an admin query, a migration, a report across all tenants) uses `suspend()` and `restore()`, not `disable()`. `disable()` throws away the whole filter instance, including the parameters that were set, and after `enable()` someone has to set them again; a forgotten parameter then brings down the first query, or, at worst, the code keeps running without isolation.
:::

### PostgreSQL Row-Level Security {#rls}

For the hole described above, PostgreSQL has a solution one level lower. **Row-Level Security** moves filtering into the database, so it applies to native SQL, to console scripts, and to connections from outside the application as well:

:::code{language="sql" filename="migrations/tenant_rls.sql"}
-- migrations/tenant_rls.sql
ALTER TABLE orders ENABLE ROW LEVEL SECURITY;
-- Without FORCE, the policy does not apply to the table owner
ALTER TABLE orders FORCE ROW LEVEL SECURITY;

CREATE POLICY tenant_isolation ON orders
    USING      (tenant_id = current_setting('app.tenant_id', true))
    WITH CHECK (tenant_id = current_setting('app.tenant_id', true));
:::

The application then sets the connection variable with `SET app.tenant_id = '…'` before its queries, in the same listener that fills the Doctrine filter. RLS differs from the SQLFilter in its default behavior, and that is what decides. After `ENABLE ROW LEVEL SECURITY`, the table is default-deny: without a policy, nothing is returned. The SQLFilter, by contrast, is fail-open, and fail-closed behavior has to be built by hand, as the previous callout describes. The price of RLS is being tied to PostgreSQL, harder debugging (the query returns nothing, and nowhere does it say why), and a role with the `BYPASSRLS` attribute, which migrations and backups need. The two layers do not exclude each other: the filter keeps the behavior in the ORM readable, and RLS is the last safety net.

## 11.10 Testing pyramid for authorization {#testing}

Each of the four layers is tested with a different kind of test. Anyone who tries to cover everything end-to-end ends up with a slow and brittle suite. The split follows the classic *testing pyramid*: many fast unit tests, fewer integration tests, a handful of end-to-end tests.

### Aggregate-level: a pure unit test {#testing-aggregate-heading}

The domain rules in the aggregate are pure PHP without a framework or a database, so the test is fast and deterministic.

The tests reach for `OrderFactory`, which keeps the assembly of the aggregate in one place. In the
taxonomy from [Testing DDD](/testovani-ddd#test-doubles), it is an Object Mother: named
static methods return ready-made scenarios (`placed()`, `shipped()`). It has nothing in common with the Foundry factory
of the same name from that chapter. It pays off as soon as more than one
test file needs it:

:::code{language="php" filename="tests/Ordering/Domain/OrderFactory.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Ordering\Domain;

use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\ProductId;
use App\Shipping\Domain\ValueObject\ShipmentId;
use App\SharedKernel\Domain\Currency;
use App\SharedKernel\Domain\Money;

final class OrderFactory
{
    private const AT = '2026-04-29 10:00:00';

    public static function placed(
        string $at = self::AT,
        ?CustomerId $customerId = null,
    ): Order {
        return self::build($customerId ?? CustomerId::generate(), $at);
    }

    public static function placedFor(CustomerId $customerId): Order
    {
        return self::build($customerId, self::AT);
    }

    // The owner is a parameter here too. Without it, the policy tests would report
    // an ownership violation instead of the rule they meant to verify.
    public static function shipped(?CustomerId $customerId = null): Order
    {
        $order = self::build($customerId ?? CustomerId::generate(), self::AT);
        $order->markPaid();
        $order->ship(ShipmentId::generate());

        return $order;
    }

    /**
     * The factory goes through the aggregate's public API, not through reflection. The constructor
     * is private and the state changes only through transitions – if the test reached inside,
     * it would stop guarding exactly the rules it exists for.
     */
    private static function build(CustomerId $customerId, string $at): Order
    {
        // The last parameter is the confirmation time. Without it, the scenario
        // “confirmed at 10:00, cancelled at 12:00” could not be built other
        // than through reflection – and the test would stop guarding the aggregate's rules.
        $order = Order::placeWithFirstItem(
            $customerId,
            ProductId::generate(),
            1,
            new Money(10_000, Currency::CZK),
            new \DateTimeImmutable($at),
        );

        $order->releaseEvents(); // the event queue belongs to the test, not to the factory

        return $order;
    }
}
:::

:::code{language="php" filename="tests/Ordering/Domain/OrderCancelTest.php"}
<?php

// tests/Ordering/Domain/OrderCancelTest.php
declare(strict_types=1);

namespace App\Tests\Ordering\Domain;

use App\Ordering\Domain\Event\OrderCancelled;
use App\Ordering\Domain\Exception\CancellationWindowExpiredException;
use App\Ordering\Domain\Exception\InvalidOrderStateTransitionException;
use App\Ordering\Domain\Model\Order;
use PHPUnit\Framework\TestCase;

final class OrderCancelTest extends TestCase
{
    public function testCancelWithinWindowSucceeds(): void
    {
        $order = OrderFactory::placed(at: '2026-04-29 10:00:00');
        $order->releaseEvents(); // clears the events from the creation phase

        $order->cancel('changed mind', new \DateTimeImmutable('2026-04-29 12:00:00'));

        // The state is verified through behavior: a successful cancel records OrderCancelled
        $events = $order->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(OrderCancelled::class, $events[0]);
    }

    public function testCancelOfShippedOrderThrows(): void
    {
        $order = OrderFactory::shipped();

        $this->expectException(InvalidOrderStateTransitionException::class);
        $order->cancel('changed mind', new \DateTimeImmutable());
    }

    public function testCancelAfter24hThrows(): void
    {
        $order = OrderFactory::placed(at: '2026-04-29 10:00:00');

        $this->expectException(CancellationWindowExpiredException::class);
        $order->cancel('too late', new \DateTimeImmutable('2026-04-30 11:00:00'));
    }
}
:::

### Voter: a unit test with a TokenInterface stub {#testing-voter-heading}

A Voter receives a `TokenInterface`; in a test, a stub of it is enough, together with a real subject and a stub of the decision manager for roles. The test does not need the Symfony Kernel:

:::code{language="php" filename="tests/Ordering/Infrastructure/Security/OrderVoterTest.php"}
<?php

// tests/Ordering/Infrastructure/Security/OrderVoterTest.php
declare(strict_types=1);

namespace App\Tests\Ordering\Infrastructure\Security;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Infrastructure\Security\OrderVoter;
use App\Tests\Identity\SecurityUserFixture;
use App\Tests\Ordering\Domain\OrderFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class OrderVoterTest extends TestCase
{
    // The identifiers are UUIDs – CustomerId accepts no other value.
    private const OWNER    = '018f4d2e-7a31-7c9e-b4d0-6f2a1c8e5b03';
    private const STRANGER = '02b5e8c1-9d44-7f10-a8b7-3e5c9d21f746';

    public function testOwnerCanCancelOwnOrder(): void
    {
        $order = OrderFactory::placedFor(CustomerId::fromString(self::OWNER));

        self::assertSame(
            Voter::ACCESS_GRANTED,
            $this->voteCancel($order, actor: self::OWNER)
        );
    }

    public function testStrangerCannotCancelOrder(): void
    {
        $order = OrderFactory::placedFor(CustomerId::fromString(self::OWNER));

        self::assertSame(
            Voter::ACCESS_DENIED,
            $this->voteCancel($order, actor: self::STRANGER)
        );
    }

    private function voteCancel(object $order, string $actor): int
    {
        // Without expectations, these are stubs, not mocks – createMock() would report
        // “No expectations were configured” on PHPUnit 13 and stop working in 14.
        $decisions = $this->createStub(AccessDecisionManagerInterface::class);
        $decisions->method('decide')->willReturn(false); // the actor has no extra role

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn(SecurityUserFixture::for($actor));

        return (new OrderVoter($decisions))->vote($token, $order, [OrderVoter::CANCEL]);
    }
}
:::

:::code{language="php" filename="tests/Identity/SecurityUserFixture.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Infrastructure\Security\SecurityUser;

final class SecurityUserFixture
{
    /** An actor for the Voter test. Only customerId matters to it, the rest is filler. */
    public static function for(string $customerId, string ...$roles): SecurityUser
    {
        // The email is the primary key, so it must differ for each actor –
        // two fixtures with the same one would collide when saved.
        return new SecurityUser(
            email: $customerId . '@example.test',
            passwordHash: 'irrelevant',
            roles: $roles ?: ['ROLE_USER'],
            customerId: $customerId,
            tenantId: 'tenant-test',
        );
    }
}
:::

The `AccessDecisionManagerInterface` stub deliberately returns `false`. The test thus verifies ownership without the influence of roles; for a scenario with an admin, a second test with the return value `true` is enough.

### End-to-end: WebTestCase {#testing-e2e-heading}

The whole pipeline (firewall → controller → handler → Voter → aggregate) is covered by Symfony's `WebTestCase`. That is already an integration test with the kernel and a database. A reasonable measure: *one e2e test per use case*, covering the main scenario and one or two of the most important error states. Edge cases belong in unit tests on the lower layers.

Logging in in such a test does not go through the form. `KernelBrowser::loginUser()` puts the user straight into the session and saves one request as well as a dependency on the shape of the login page. One link remains, however: with the `entity` provider, the firewall reloads the user on every subsequent request, so the fixture must be in the database. Otherwise the test ends with a redirect to `/login` and looks like an authorization failure.

:::code{language="php" filename="tests/Ordering/Http/CancelOrderE2eTest.php" highlights="49,50,51,52,54,58"}
<?php

// tests/Ordering/Http/CancelOrderE2eTest.php
declare(strict_types=1);

namespace App\Tests\Ordering\Http;

use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\Repository\OrderRepository;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Tests\Identity\SecurityUserFixture;
use App\Tests\Ordering\Domain\OrderFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CancelOrderE2eTest extends WebTestCase
{
    private const OWNER    = '018f4d2e-7a31-7c9e-b4d0-6f2a1c8e5b03';
    private const STRANGER = '02b5e8c1-9d44-7f10-a8b7-3e5c9d21f746';

    protected function setUp(): void
    {
        // The fixture is written to the database, so it has to be cleaned up – otherwise
        // the second run fails on a unique index, not on the tested behavior.
        // A more convenient alternative is dama/doctrine-test-bundle, which
        // wraps each test in a transaction and rolls it back at the end.
        $connection = static::getContainer()
            ->get(EntityManagerInterface::class)
            ->getConnection();

        foreach (['order_items', 'orders', 'app_user'] as $table) {
            $connection->executeStatement('DELETE FROM ' . $table);
        }

        // getContainer() boots the kernel, but createClient() wants to
        // start it again. Without this line, the test fails with
        // “Booting the kernel before calling createClient() is not supported”.
        self::ensureKernelShutdown();
    }

    public function testStrangerGetsNotFound(): void
    {
        $client = static::createClient();
        $order  = $this->givenOrderOf(self::OWNER);

        // loginUser() puts the user into the session, but on the next request
        // the firewall refreshes it through the entity provider – so the user must
        // be in the database, otherwise the token is discarded and the test ends on /login.
        $stranger = SecurityUserFixture::for(self::STRANGER);
        $container = static::getContainer();
        $container->get(EntityManagerInterface::class)->persist($stranger);
        $container->get(EntityManagerInterface::class)->flush();

        $client->loginUser($stranger);
        $client->request('POST', '/order/' . $order->id->value . '/cancel');

        // #[IsGranted(..., statusCode: 404)] prevents enumeration of foreign IDs
        self::assertResponseStatusCodeSame(404);
    }

    private function givenOrderOf(string $customerId): Order
    {
        $container = static::getContainer();
        $order = OrderFactory::placedFor(CustomerId::fromString($customerId));

        $container->get(OrderRepository::class)->save($order);
        $container->get(EntityManagerInterface::class)->flush();

        return $order;
    }
}
:::

### Architecture test: a domain without the Security component {#testing-architecture-heading}

Anti-pattern 4 forbids a dependency of the domain on `Symfony\Component\Security`. A rule guarded only by code review gets broken sooner or later, so a test enforces it. With PHPArkitect, one rule is enough:

:::code{language="php" filename="tests/Architecture/DomainRules.php (excerpt: one rule)"}
// tests/Architecture/DomainRules.php
Rule::allClasses()
    ->that(new ResideInOneOfTheseNamespaces('App\*\Domain\*'))
    ->should(new NotDependsOnTheseNamespaces('Symfony\Component\Security'))
    ->because('the domain model must not know the authorization infrastructure');
:::

The test runs in CI next to the unit tests and fails on the first forbidden import, not during a refactoring a year later. The pyramid, fixture builders, and other architecture rules are covered in the [chapter on testing](/testovani-ddd).

### Policy: a table-driven unit test {#testing-policy-heading}

In the [policy-based approach](#policy-based), each rule is one test case. Evaluating the expressions relies on the `symfony/expression-language` package, which is not in the base installation. A table-driven test with a data provider serves best: one row = one scenario, readable even for a non-technical reviewer:

:::code{language="php" filename="tests/Ordering/Authorization/CancelOrderPolicyTest.php"}
<?php

// tests/Ordering/Authorization/CancelOrderPolicyTest.php
declare(strict_types=1);

namespace App\Tests\Ordering\Authorization;

use App\Ordering\Authorization\CancelOrderPolicy;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\SharedKernel\Authorization\PolicyContext;
use App\SharedKernel\Authorization\PolicyEvaluator;
use App\Tests\Identity\SecurityUserFixture;
use App\Tests\Ordering\Domain\OrderFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CancelOrderPolicyTest extends TestCase
{
    private const OWNER    = '018f4d2e-7a31-7c9e-b4d0-6f2a1c8e5b03';
    private const STRANGER = '02b5e8c1-9d44-7f10-a8b7-3e5c9d21f746';

    public static function scenarios(): iterable
    {
        yield 'happy path' => [
            'subject'  => OrderFactory::placedFor(CustomerId::fromString(self::OWNER)),
            'user'     => SecurityUserFixture::for(self::OWNER),
            'expected' => null,
        ];
        yield 'wrong customer' => [
            'subject'  => OrderFactory::placedFor(CustomerId::fromString(self::OWNER)),
            'user'     => SecurityUserFixture::for(self::STRANGER),
            'expected' => 'Order owner only',
        ];
        yield 'shipped order' => [
            'subject'  => OrderFactory::shipped(CustomerId::fromString(self::OWNER)),
            'user'     => SecurityUserFixture::for(self::OWNER),
            'expected' => 'The order must be confirmed',
        ];
        yield 'window expired' => [
            'subject'  => OrderFactory::placed('2026-04-28 09:00:00', CustomerId::fromString(self::OWNER)),
            'user'     => SecurityUserFixture::for(self::OWNER),
            'expected' => 'The 24 h cancellation window has not expired yet',
        ];
    }

    #[DataProvider('scenarios')]
    public function testEvaluate(object $subject, object $user, ?string $expected): void
    {
        $evaluator = new PolicyEvaluator();
        // The evaluation time is fixed; otherwise the window scenario would
        // start failing on its own a year later.
        $context = new PolicyContext($subject, $user, new \DateTimeImmutable('2026-04-29 12:00:00'));

        $violation = $evaluator->evaluate(new CancelOrderPolicy(), $context);

        self::assertSame($expected, $violation?->description);
    }
}
:::

Compared with a test that has a method per case, the table has two advantages. A new rule means one extra row in `scenarios()`. And the whole test serves as *executable documentation of the policy*: a reviewer outside the development team sees all cases in one table and can approve the domain rules.

## 11.11 Anti-patterns {#antivzory}

The four anti-patterns roughly follow the structure “symptom – consequence – remedy.” The first two summarize what the chapter has already covered, so that the whole list can be walked through in one place during code review.

### Anti-pattern 1: authorization in the controller {#anti-controller-heading}

Covered in section [11.01](#tri-chyby). Symptom: the same authorization condition repeated in three or more controllers and missing from the versions called from a console command or a Messenger handler. Remedy: move it into a Voter and call `AuthorizationCheckerInterface` in the Application Service. Related: [general anti-patterns in DDD](/anti-vzory).

### Anti-pattern 2: a Voter that loads its own subject {#anti-fetching-voter-heading}

Covered in the [A Voter does not load the subject it decides about](#voter-anti-fetching-heading) callout. Symptom: the Voter's constructor accepts a repository, and `voteOnAttribute()` calls `find($subject)` on an ID it received instead of the object. Consequence: a second query for the same entity and a decision on a state that may have changed in the meantime. Remedy: the handler loads the entity once and passes it to `isGranted()`. The Voter may load supplementary data outside the subject (membership, delegation); the ban targets the subject, not all queries.

### Anti-pattern 3: Voter == aggregate logic {#anti-duplication-heading}

Symptom: the cancellation window (“the order not older than 24 h”) is written *both* in the Voter *and* in `Order::cancel()`. When the rule changes (the window is extended to 48 h), both places have to be updated, and one of them typically gets forgotten.

Remedy: the rule belongs in the aggregate, because it is a domain invariant. The Voter does **not** verify the domain state of the aggregate; it answers only about the user's identity and roles and about ownership of the subject. To hide a button in the view, Twig combines `{% if is_granted(...) and order.isCancellable(now) %}`: the Voter for the permission, the domain method for the state.

### Anti-pattern 4: the Symfony User pulled into the domain aggregate {#anti-symfony-user-domain-heading}

Symptom:

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (anti-pattern)" highlights="6,10,11,13"}
<?php

// src/Ordering/Domain/Model/Order.php (anti-pattern)
namespace App\Ordering\Domain\Model;

use Symfony\Component\Security\Core\User\UserInterface;

final class Order
{
    // Anti-pattern: the domain depends on the Symfony Security component
    public function cancel(UserInterface $user, string $reason): void
    {
        if ($user->getUserIdentifier() !== $this->customerEmail) {
            throw new \DomainException('Not your order');
        }
        // ...
    }
}
:::

The technical consequence: the domain depends on `Symfony\Component\Security`, so the same code cannot run from a console command, from a Messenger worker, or from a unit test without the Kernel. The modeling consequence weighs more. Roles and permissions are the vocabulary of *another* subdomain, the Identity & Access context from [11.02](#ctyri-vrstvy). As soon as they appear in `Order::cancel()`, the Ordering context speaks a foreign Ubiquitous Language, and the boundary between the contexts blurs.

Remedy: the domain works with its own type (`CustomerId`, `TenantId`), the application handler translates `SecurityUser` into the domain identifier, and the [architecture test](#testing-architecture-heading) enforces it. The opposite direction of the same layering violation, that is, domain logic in the infrastructure, is covered in the [chapter on anti-patterns](/anti-vzory#logika-v-infrastrukture).

:::callout{type="warn"}
### The common denominator of the anti-patterns {#anti-summary-heading}

All four anti-patterns have the same cause: *the authorization decision ended up on the wrong layer*. With the four-layer framework from [11.02](#ctyri-vrstvy) in front of you, code review spots them at first glance.
:::

## 11.12 Summary {#summary}

Authorization in a DDD application on Symfony 8 sits on four layers, each with its own Symfony tool and its own granularity:

- **Edge** – Symfony firewall + `access_control`. Anonymous vs. logged in, a coarse split by roles. No domain knowledge.
- **Use Case** – Symfony Voter. “May Petr cancel order #42?” The application handler checks the permission before the domain operation: synchronously through `isGranted()`, in the worker against the `actorId` from the command. The domain does not know the Security component.
- **Aggregate** – a domain invariant + a domain exception. “An order cannot be cancelled after it has shipped or later than 24 h after confirmation.” The aggregate throws `InvalidOrderStateTransitionException` or `CancellationWindowExpiredException`; the HTTP layer maps them to HTTP 409.
- **Field** – Twig `is_granted` in the view (with the risk of data leakage), or a query filter / read model for sensitive data (PII, audit log). Lists need a filter in the query, not a Voter over every row.

RBAC covers coarse permissions. As soon as the rules depend on relationships between entities, thinking in ABAC terms takes over, implemented, however, from Voters, not from a custom policy layer. Multi-tenancy is handled by a Doctrine SQLFilter with a kernel listener, set up fail-closed, and in PostgreSQL also by RLS as a safety net beneath the application. A domain state rule belongs in the aggregate; the actor's relationship to the aggregate (ownership) is also defined by the aggregate, and the Voter asks it.

When to leave Voters is not determined by the number of rules, but by three questions: must the policy be readable outside the development team, does it change at a different pace than the code, do several applications share it? As long as the answer is no three times, Voters with `Vote::addReason()` are the cheaper option. At the first yes, an external engine (OPA, Cerbos) comes in, and the Voter becomes a thin enforcement point.

### Practical checklist before deploy {#summary-checklist-heading}

Before you commit an authorization change, go through these nine points:

1. Is there a default-deny rule at the end of `access_control`? *If not: a new endpoint without an explicit role is public.*
2. Does the Application Handler check the permission (`isGranted()`, in the worker the `actorId` from the command) **before** the domain operation? *If not: authorization can be bypassed through an alternative entry point (CLI, Messenger).*
3. Is the domain invariant written in the aggregate, not in the Voter? *If not: the rule is bypassed by calling the aggregate method directly outside the handler.*
4. Is the decision strategy set to `unanimous`? *If not: with the default `affirmative`, one approving Voter overrides all the disagreeing ones.*
5. Does the application return 403, 404, or 409 depending on the type of failure? *If not: the user gets a confusing message, or foreign identifiers can be enumerated.*
6. Do sensitive fields (PII, audit) have a query filter, not just a Twig if? *If not: data leaks through the JSON API, dev tools, or the ETag.*
7. Does the list endpoint filter in the query, not through `is_granted()` over every row? *If not: pagination falls apart and performance degrades linearly.*
8. If the application is multi-tenant: does the Doctrine SQLFilter have a *fail-closed* default? *If not: a missing tenant context returns all data.*
9. Is there at least one test on every layer, including the architecture test? *An aggregate test, a Voter test, an e2e test, and a ban on importing Security in the domain.*

:::callout{type="pattern"}
### Audit log of authorization decisions {#audit-log-heading}

Regulated domains (healthcare, finance) often require an audit log of *every* authorization decision, not only of successful operations. One option is a decorator over `AuthorizationCheckerInterface` through `#[AsDecorator(decorates: 'security.authorization_checker')]`. It has two limitations: the service has been private since Symfony 6.0, so it reaches the application only through a type hint via autowiring, and the decorator sees only the result, not the votes of the individual voters.

A more precise log comes from a custom `AccessDecisionStrategyInterface`, or from reading the `AccessDecision` through `Security::getAccessDecision()`. There, the individual `Vote` objects are available, with the properties `$voter`, `$result`, `$reasons`, and, since Symfony 7.4, `$extraData`. The audit then records which voter denied access and with what justification. Logging usually goes to a dedicated Monolog channel `authorization` and from there to ELK / Loki / a central SIEM.
:::

:::faq{}
- question: Should I write one Voter per entity, or more?
  answer: 'One Voter per entity that covers N attributes (VIEW, CANCEL, REFUND, …). In <code>supports()</code>, it filters by <code>$subject instanceof Order</code> and by a whitelist of attributes; in <code>voteOnAttribute()</code>, the attributes are mapped through a <code>match</code> expression to private methods. Several Voters per entity pay off only when the permissions need completely different dependencies (typically ownership vs. roles) and you want to test them independently. Details in the <a href="#use-case-voter">Use Case – Symfony Voter section</a>.'
- question: May a Voter load an aggregate from the database?
  answer: 'Not the subject it decides about. The Voter receives it as <code>$subject</code>; the handler has already loaded it and passes it in memory. A second load is an anti-pattern (<a href="#anti-fetching-voter-heading">11.11</a>): it leads to a duplicate query and to deciding on a state that may have changed in the meantime. The Voter does have to load supplementary data that is not on the subject (team membership, delegation, a tenant hierarchy), and Symfony assumes injected services in a Voter. Such queries belong behind a cache valid for the duration of the request.'
- question: When is ROLE_USER enough, and when is an attribute-based approach needed?
  answer: 'RBAC (roles) is enough as long as “the role describes the permission by itself” holds: ROLE_ADMIN may do everything, ROLE_REFUND_AGENT may issue refunds regardless of the specific entity. As soon as permissions depend on relationships (ownership, tenant, a time window, the state of the aggregate), RBAC grows out of hand and narrowly specific roles such as ROLE_TENANT_42_ORDER_AGENT appear. That is when thinking in ABAC terms takes over (<a href="#policy-based">11.08</a>): the decision evaluates attributes of the subject, the user, and the context. It does not mean writing a custom policy engine; in Symfony 8, the same thing is built from Voters, which can also return the reason for a denial.'
- question: What if we have 100 different roles?
  answer: 'That is usually a symptom that the roles replicate data that belongs in entities. Instead of ROLE_TENANT_42_ADMIN, ROLE_TENANT_43_ADMIN, …, an attribute <code>user.tenantId</code>, one generic role ROLE_TENANT_ADMIN, and a Voter that verifies <code>user.tenantId == subject.tenantId</code> are enough. This simplifies user management, audit, and delegation. Details in the <a href="#multi-tenancy">Multi-tenancy – tenant context section</a>.'
- question: May a domain aggregate depend on the Symfony Security component?
  answer: 'No. The domain must be independent of the framework. Otherwise it cannot be unit-tested without the Kernel, shared between the web and the CLI, or moved to another framework. The modeling reason, however, is stronger than the technical one: roles and permissions are the vocabulary of the Identity &amp; Access context, not of the context in which the aggregate lives. If the aggregate needs to “know” the user, it gets <em>its own</em> domain type (<code>CustomerId</code>). The application handler takes care of the translation from <code>SecurityUser</code>. Details in anti-pattern 4 in <a href="#anti-symfony-user-domain-heading">11.11</a>.'
- question: Where should the audit log of authorization decisions be stored?
  answer: 'Three options, depending on compliance requirements: (1) Symfony Monolog with a custom <code>authorization</code> channel, which is enough for most applications, logging to a file / ELK / Loki; (2) a domain table <code>authorization_decisions</code> with parameters (user_id, attribute, subject_id, decision, policy_version), suitable for regulated domains (PCI DSS, healthcare); (3) an external audit service (AWS CloudTrail, Datadog) for multi-tenant SaaS. The simplest is a decorator over <code>AuthorizationCheckerInterface</code> that logs every call; the votes of individual voters, however, are visible only to a custom <code>AccessDecisionStrategyInterface</code> or to <code>Security::getAccessDecision()</code>. Details in the <a href="#audit-log-heading">Audit log of authorization decisions section</a>.'
:::

## 11.13 Further reading {#further-reading}

- [Symfony Security component – official documentation](https://symfony.com/doc/current/security.html)
- [Symfony Voters – Custom Authorization](https://symfony.com/doc/current/security/voters.html)
- [OWASP Top 10 (2021): A01 – Broken Access Control](https://owasp.org/Top10/A01_2021-Broken_Access_Control/)
- [NIST SP 800-162 – Guide to Attribute-Based Access Control](https://csrc.nist.gov/publications/detail/sp/800-162/final)
- [OpenID Connect Core 1.0 – an authentication layer on top of OAuth 2.0](https://openid.net/specs/openid-connect-core-1_0.html)
- [Stripe API keys – restricted keys with an explicit scope](https://stripe.com/docs/keys)
- [Symfony – how access_control works](https://symfony.com/doc/current/security/access_control.html)
- [Open Policy Agent (OPA) – an external policy engine](https://www.openpolicyagent.org/docs/latest/)
- [OpenFGA – Authorization Concepts (ReBAC, the Zanzibar model)](https://openfga.dev/docs/authorization-concepts)
- [PostgreSQL – Row Security Policies](https://www.postgresql.org/docs/current/ddl-rowsecurity.html)
- [Noback, M.: Decoupling your security user from your user model (2022)](https://matthiasnoback.nl/2022/07/decoupling-your-security-user-from-your-user-model/)
- Pang, R. et al.: *Zanzibar: Google's Consistent, Global Authorization System*. USENIX ATC '19, Renton, WA, 2019.
- Vernon, V.: *Implementing Domain-Driven Design*. Addison-Wesley, 2013. Chapter 14, “Application,” and the Identity and Access Context.
