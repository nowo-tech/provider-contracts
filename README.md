# Provider Contracts

[![CI](https://github.com/nowo-tech/provider-contracts/actions/workflows/ci.yml/badge.svg)](https://github.com/nowo-tech/provider-contracts/actions/workflows/ci.yml) [![Packagist Version](https://img.shields.io/packagist/v/nowo-tech/provider-contracts.svg?style=flat)](https://packagist.org/packages/nowo-tech/provider-contracts) [![Packagist Downloads](https://img.shields.io/packagist/dt/nowo-tech/provider-contracts.svg)](https://packagist.org/packages/nowo-tech/provider-contracts) [![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE) [![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php)](https://php.net) [![GitHub stars](https://img.shields.io/github/stars/nowo-tech/provider-contracts.svg?style=social&label=Star)](https://github.com/nowo-tech/provider-contracts) [![Coverage](https://img.shields.io/badge/Coverage-100%25-brightgreen)](#tests-and-coverage)

> ⭐ **Found this useful?** [Install from Packagist](https://packagist.org/packages/nowo-tech/provider-contracts) · Give it a **star** on [GitHub](https://github.com/nowo-tech/provider-contracts) so more developers can find it.

The questions a bundle asks its host application, each with **one shape**: who is acting, which organization or project
something belongs to, whether a person may do something, whether a feature is on, what people are called, and what the
value of a setting is.

A bundle asks through these interfaces. The host application answers them in **one class** that serves every bundle.
**No dependencies beyond PHP**: no Symfony, no Doctrine.

![FrankenPHP Friendly Worker Mode](docs/images/frankenphp-friendly.png)

This package is **FrankenPHP worker mode friendly**.

> **Status: 0.1.** A first bundle is still to try the contracts. Every 0.x release only adds. A breaking change waits for 1.0.

## The contracts

| Question | Interface | Method | When nobody answers |
| --- | --- | --- | --- |
| Who is acting? | `Actor\ActorProviderInterface` | `actingActor(ActorRequest): ?ActorRef` | null: nobody |
| Who is this user object? | `Actor\ActorMapperInterface` | `actorOf(ActorMappingRequest): ?ActorRef` | null: not a person |
| Which scopes may this person choose? | `Scope\ScopeProviderInterface` | `availableScopes(ScopeListRequest): list<Scope>` | nothing to choose |
| Is this choice allowed? | `Scope\ScopeProviderInterface` | `resolveScope(ScopeChoiceRequest): ?ScopeDecision` | **refused** |
| What are these scopes called? | `Scope\ScopeDirectoryInterface` | `describeScopes(ScopeNamesRequest): list<Scope>` | shown without a name |
| Which tenant is this page about? | `Scope\TenantProviderInterface` | `tenantScopeFor(TenantRequest): ?ScopeRef` | null: not found |
| May this person do it? | `Access\AccessDeciderInterface` | `decideAccess(AccessRequest): ?bool` | **no** |
| Is the feature on? | `Feature\FeatureGateInterface` | `decideFeature(FeatureRequest): ?bool` | the bundle's documented default |
| Who are these people? | `People\PeopleDirectoryInterface` | `describePeople(PeopleRequest): list<Person>` | shown by id |
| What is the value of this setting? | `Value\ValueProviderInterface` | `findValue(ValueRequest): ?ProvidedValue` | the next provider, then the bundle's default |

Four more interfaces are optional. A provider adds them when it can do more:

| Interface | Method | For |
| --- | --- | --- |
| `Access\RelatedAccessDeciderInterface` | `knownRelatedNames(AccessRequest): list<string>` | questions about two things, such as a template on a board. Without it such a question is never granted |
| `Access\BatchAccessDeciderInterface` | `decideAccessToMany(BatchAccessRequest): array<string, bool>` | a page of subjects in one query |
| `Feature\BatchFeatureGateInterface` | `decideFeatures(BatchFeatureRequest): array<string, bool>` | a menu in one query |
| `Value\BatchValueProviderInterface` | `findValues(BatchValueRequest): array<string, ProvidedValue>` | a settings page in one query |

All method names are different, so one class can implement all the interfaces.

## Installation

```bash
composer require nowo-tech/provider-contracts
```

You normally do not install it yourself: a bundle that uses it requires it. See [Installation](docs/INSTALLATION.md).

## Quick example

A bundle asks:

```php
<?php

declare(strict_types=1);

use Nowo\ProviderContracts\Access\AccessGate;
use Nowo\ProviderContracts\Access\AccessRequest;
use Nowo\ProviderContracts\Actor\ActorRequest;

$request = new AccessRequest('task_board.board.edit', $actors->actingActor(new ActorRequest('task_board')), $boardScope);

if (!(new AccessGate($decider))->isGranted($request)) {
    // 403 or 404
}
```

The host application answers:

```php
<?php

declare(strict_types=1);

use Nowo\ProviderContracts\Access\AccessDeciderInterface;
use Nowo\ProviderContracts\Access\AccessRequest;

final readonly class HostAccess implements AccessDeciderInterface
{
    public function __construct(private Permissions $permissions)
    {
    }

    public function decideAccess(AccessRequest $request): ?bool
    {
        return match ($request->action) {
            'task_board.board.edit' => $request->actor !== null && $this->permissions->mayEdit($request->actor->id, $request->scope?->key()),
            default                 => null, // not mine: the next decider answers, or the answer is no
        };
    }
}
```

[Usage](docs/USAGE.md) has one complete host class that answers every question.

## Rules every implementation follows

- **Nobody answers: access is denied.** Only `true` is a yes. Write `declare(strict_types=1)` in every provider: without
  it PHP turns a returned `"no"` into `true` before this package can see it.
- **A no is final.** Only "not mine" (null) passes a question to the next provider.
- **An exception is never an answer.** It goes through; a chain does not ask the next provider.
- **What a browser sent is not trusted.** That is every value in `ProviderContext::$parameters` and the scope in a
  `ScopeChoiceRequest`. `resolveScope()` checks both again on the server.
- **Ids are compared byte for byte**, and a malformed id is refused, never repaired.
- **Values are never shown** in dumps, stack traces or serialised data.
- **Nothing is kept between calls.** One object serves every request of a worker.

## Defaults and chains

| Class | What it does |
| --- | --- |
| `Actor\FixedActorProvider` | always the same person, or nobody (console commands, tests) |
| `Scope\PersonalScopeProvider` | one level, owned by the signed-in person |
| `Scope\SingleTenantProvider` | one tenant for everything, `tenant:default` |
| `Access\DenyAllAccessDecider` | no to everything. There is no "allow all" |
| `Access\AccessGate` | what a bundle calls: turns the answers into yes or no, for one subject or a page |
| `Scope\ScopeGate` | what a bundle calls for a choice of scope: the scope to store, or null for refused |
| `Feature\FixedFeatureGate` | features on or off from an array |
| `People\ArrayPeopleDirectory` | a fixed list; empty by default, so pages show ids |
| `People\People` | what a bundle reads: drops people and fields it did not ask for |
| `Value\ArrayValueProvider` | installation-wide values from an array, such as the bundle's configuration |
| `ChainScopeProvider`, `ChainAccessDecider`, `ChainFeatureGate`, `ChainPeopleDirectory`, `ChainValueProvider` | several providers as one; the first answer counts |

## Documentation

- [Installation](docs/INSTALLATION.md)
- [Configuration](docs/CONFIGURATION.md)
- [Usage](docs/USAGE.md)
- [Contributing](docs/CONTRIBUTING.md)
- [Code of Conduct](CODE_OF_CONDUCT.md)
- [Changelog](docs/CHANGELOG.md)
- [Upgrading](docs/UPGRADING.md)
- [Release](docs/RELEASE.md)
- [Security](docs/SECURITY.md)
- [Engram](docs/ENGRAM.md)
- [Spec-driven development](docs/SPEC-DRIVEN-DEVELOPMENT.md)
- [GitHub Spec Kit](docs/SPEC-KIT.md)

### Additional documentation

- [Design: the decisions and why](docs/DESIGN.md)
- [Pilot: TaskBoardBundle, port by port](docs/PILOT.md)
- [FrankenPHP worker audit](docs/FRANKENPHP-WORKER-AUDIT.md)
- [PSR evaluation (REQ-CS-007)](docs/PSR.md)
- [Branching](docs/BRANCHING.md)

## Tests and coverage

- Tests: PHPUnit (`tests/Unit`), CI on PHP 8.2–8.5
- PHP: 100% (lines and methods; gate `make test-coverage-100`)
- TS/JS: N/A
- Python: N/A

## License

MIT. See [LICENSE](LICENSE).
