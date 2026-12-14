# Architecture

## Table of contents

- [Layers](#layers)
- [Ports](#ports)
- [Layer rules](#layer-rules)
- [Architecture checks](#architecture-checks)
- [Flow of an accept](#flow-of-an-accept)
- [Persistence](#persistence)
- [Host kinds](#host-kinds)

Design: [CONTRACT.md](CONTRACT.md) sections 3, 4, 7 and 17.

## Layers

```
src/Domain/Model/           value objects: ResourceType, ResourceId, ResourceRef, ActorRef, JoinLinkId, JoinToken (redacting),
                            PresentedToken, TokenHash, TokenHint, GrantRole, LinkLabel, ClientKey, ExactText (identifier rules)
src/Domain/Link/            JoinLinkSnapshot, StoredJoinLink, IssuedJoinLink, IssueRequest, JoinPreview, JoinPreviewView,
                            JoinResult, JoinGrantResult, AcceptOutcome, AcceptanceRecord, LinkPage, ActorExport, enums
                            (JoinLinkStatus, RevokeReason, GrantMode)
src/Domain/Provider/        AbstractJoinResourceProvider (optional base for standard hosts)
src/Domain/Port/            SPI and ports (below)
src/Domain/Event/           after-commit events (value objects and ids only)
src/Domain/Exception/       JoinLinkKitException and the coded exceptions (JOIN_001..008, RATE_001, ACCESS_001/002)
src/Domain/Audit/           JoinLinkAuditRecord
src/Application/            JoinLinkOperations (entry points), ProviderRegistry, TokenFactory, LandingPath,
                            JoinLinkSettings, ResourceTypeSettings
src/Infrastructure/Dbal/    DbalJoinLinkStore, DbalWriteRunner, TableNames, DbalSql
src/Infrastructure/Doctrine/ read-only entities JoinLink / JoinLinkAcceptance / JoinLinkResourceLock,
                            SchemaMetadataListener (prefix, collations)
src/Infrastructure/Support/ UuidV7IdGenerator, SymfonyJoinRateLimiter, PsrLogAuditSink, NullJoinUrlGenerator
src/Infrastructure/Symfony/ Command (console), Security (guard, checkers, actor resolver, registration availability),
                            Event (access check), Attribute, Controller + Form + Routing + Web + Twig (the join pages:
                            JoinPageController, JoinAcceptType, route loader, session store, client key and its
                            public JoinClientKeyFactoryInterface, headers, Twig function and date filter),
                            DependencyInjection (config tree, services, compiler passes)
src/Bridge/AuditKit/        AuditKitJoinLinkAuditSink
src/Bridge/AuthKit/         AuthKitRegistrationAvailability
src/Bridge/Monolog/         RedactJoinTokensProcessor
src/Bridge/Scheduler/       JoinLinkPurgeSchedule, PurgeJoinLinks, PurgeJoinLinksHandler
src/Testing/                JoinResourceProviderContractTestCase (shipped for hosts)
src/Resources/config/doctrine/  XML mapping of the three tables
src/Resources/translations/     NowoJoinLinkKitBundle.{en,es,it,fr,pt,de,nl,ca,eu,gl}.yaml
src/Resources/views/            join.html.twig (namespace NowoJoinLinkKitBundle, extends UiKit's auth page)
```

## Ports

| Port | Implemented by | Default |
| --- | --- | --- |
| `JoinResourceProviderInterface` | Host (one per resource type), tag `nowo_join_link_kit.resource_provider` or `#[AsJoinResourceProvider]` | none |
| `JoinActorResolverInterface` | Host (`actor_resolver`) | `SecurityActorResolver` (user identifier) |
| `JoinLinkAccessCheckerInterface` | Host (`security.access_checker`) | `ConfigurableJoinLinkAccessChecker` (`AllowAllJoinLinkAccessChecker` for demos) |
| `JoinAccessGateInterface` | `JoinLinkGuard` (checker, then the `access_check` event) | none |
| `JoinRegistrationAvailabilityInterface` | Host (`web.registration_availability`) or the AuthKit bridge | `OpenRegistrationAvailability` |
| `JoinLinkAuditSinkInterface` | Host (`audit.sink`) or the AuditKit bridge | `PsrLogAuditSink` |
| `JoinUrlGeneratorInterface` | Host (`links.url_generator`) | `RouterJoinUrlGenerator` (pages on), else `NullJoinUrlGenerator` |
| `JoinRateLimiterInterface` | `SymfonyJoinRateLimiter` | none |
| `JoinLinkStoreInterface` | `DbalJoinLinkStore` | none |
| `WriteRunnerInterface` | `DbalWriteRunner` | none |
| `IdGeneratorInterface` | `UuidV7IdGenerator` | none |

Public surface: the ports, the value objects, the events, the enums, the exceptions, `JoinLinkOperations`,
`AbstractJoinResourceProvider` (the only class meant to be extended, optional) and the contract test kit. Concrete
services are `final`.

## Layer rules

- **Domain** is plain PHP: no Symfony, Doctrine, HTTP or console type in any port, value object, event or exception
  signature (REQ-ARCH-001 rule 3, no exception for the HTTP edge: the controller converts a `Request` into a
  `PresentedToken` and a `ClientKey`); it may use PSR interfaces and `nowo-tech/transaction-contract`.
- **Application** depends on Domain (and PSR clock / log / event-dispatcher, transaction-contract's
  `ConcurrencyConflict`); it never names a Symfony or Doctrine type and never uses transaction-doctrine.
- **Infrastructure** adapts the ports: DBAL store and write runner, Doctrine mapping, rate limiter, ids.
- **UI** (`Infrastructure\Symfony\{Command, Security, Event, Attribute, Controller, Form, Routing, Web, Twig}`) is the
  framework edge: console commands, guard and checkers, the access event, the provider attribute and the join pages.
- **Bridge** adapts optional packages (AuditKit, AuthKit parameter, Monolog, Scheduler) to Domain ports and the host's
  logging.
- **DependencyInjection** (`Infrastructure\Symfony\DependencyInjection` and the bundle class) is the composition root
  and may see every layer.
- **Testing** (`src/Testing`) is shipped for hosts; nothing else in `src/` depends on it at runtime.
- The bundle never calls `persist()`, `flush()`, `clear()` or `resetManager()` on any entity manager.

## Architecture checks

[Deptrac](https://github.com/deptrac/deptrac) checks the dependencies between the layers (REQ-ARCH-002; `deptrac.yaml`,
`composer deptrac`, run in `make release-check` and in the CI PHPStan job). The run is strict: `deptrac analyse
--no-progress --fail-on-uncovered --report-uncovered`, then `deptrac debug:unassigned`. A violation, a dependency on
an unlisted vendor namespace, or a class under `src/` that belongs to no layer fails the build. The expected result is
"Violations 0, Uncovered 0" and "There are no unassigned tokens".

| Deptrac layer | Namespaces | May depend on |
| --- | --- | --- |
| `Domain` | `Domain` | itself, `psr/*` contracts, `nowo-tech/transaction-contract` |
| `Application` | `Application` | `Domain`, the same contract packages |
| `Infrastructure` | `Infrastructure` except the UI edge and DI below | `Domain`, `Application`, Symfony, Doctrine, transaction-doctrine |
| `UI` | `Infrastructure\Symfony\{Command, Security, Event, Attribute, Controller, Form, Routing, Web, Twig}` | `Domain`, `Application`, `Infrastructure`, Symfony, UiKit / FormKit / Twig |
| `Bridge` | `Bridge` | `Domain`, `Application`, `Infrastructure`, the bridged packages (AuditKit, Monolog) |
| `DependencyInjection` | `Infrastructure\Symfony\DependencyInjection`, `NowoJoinLinkKitBundle` | every layer (composition root) |
| `Testing` | `Testing` | `Domain`, `Application`, `Infrastructure`, PHPUnit |

`skip_violations` stays empty: transaction-contract's `ConcurrencyConflict` is a framework-free contract type, allowed
in Application by REQ-ARCH-002. The list may only shrink.

## Flow of an accept

```
GET /j/{token}   JoinPageController::open ─▶ ClientKeyFactory ─▶ JoinLinkOperations::locate()   limiter · syntax · hash lookup
                 ─▶ PendingJoinStore::put (session: hash + link id, never the token) ─▶ 303 /j
GET /j           ─▶ JoinLinkOperations::preview()   provider preview · status · issuer re-check · member? ─▶ UiKit page
POST /j/accept   ─▶ CSRF (FormKit form bound to the link) ─▶ signed-in user ─▶ JoinLinkOperations::accept()
                   limiter · resolve · provider preview · status · issuer re-check · existing member?
                   ─▶ write unit { lock link row · acceptance check · cap · provider grant() · acceptance · uses + 1 }
                   ─▶ commit ─▶ JoinLinkAcceptedEvent ─▶ audit sink ─▶ 303 landing path of the provider
```

## Persistence

Three bundle tables on the connection of `doctrine.entity_manager`, written only through DBAL in transaction-doctrine
write units (`DbalWriteRunner`), and mapped read-only (XML by default, attributes on request) so schema tools,
migrations and a host's drift gate see them. `SchemaMetadataListener` adds the table prefix and, on MySQL / MariaDB,
binary NO PAD collations on the reference columns. Host data is written only by providers, through the host's own code
([CONCURRENCY.md](CONCURRENCY.md)). The limiter state lives in a cache pool, never in these tables.

## Host kinds

| Topic | Standard Symfony host | DDD / hexagonal host |
| --- | --- | --- |
| Provider | Extend `AbstractJoinResourceProvider`, call the entity services; `grant()` adds the entity and flushes its entity manager inside the unit | Implement `JoinResourceProviderInterface` in the infrastructure layer; `grant()` calls the command handler synchronously inside the unit |
| Registration | `#[AsJoinResourceProvider('board')]` with autoconfiguration | Explicit `nowo_join_link_kit.resource_provider` tag with a `type` |
| Access | `security.manage_roles` or a voter-like listener on `access_check` | Own `JoinLinkAccessCheckerInterface` over the permission policy |
| Routes | Bundle join pages | Bundle join pages; own API controllers calling `JoinLinkOperations` |
| Storage | Default entity manager; XML or attribute mapping | Same connection as the membership tables (one transaction); XML mapping |
| Events | Symfony dispatcher, after commit | Same; the host maps them to its bus |

Both kinds run in the test suite: `BundleWiringTest` issues and accepts on a standard host and on a DDD host (and
with named entity managers), using the board fixture in `tests/Fixtures/Host`.
