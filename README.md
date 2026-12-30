# Provider Contracts

[![CI](https://github.com/nowo-tech/provider-contracts/actions/workflows/ci.yml/badge.svg)](https://github.com/nowo-tech/provider-contracts/actions/workflows/ci.yml) [![Packagist Version](https://img.shields.io/packagist/v/nowo-tech/provider-contracts.svg?style=flat)](https://packagist.org/packages/nowo-tech/provider-contracts) [![Packagist Downloads](https://img.shields.io/packagist/dt/nowo-tech/provider-contracts.svg)](https://packagist.org/packages/nowo-tech/provider-contracts) [![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE) [![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php)](https://php.net) [![GitHub stars](https://img.shields.io/github/stars/nowo-tech/provider-contracts.svg?style=social&label=Star)](https://github.com/nowo-tech/provider-contracts) [![Coverage](https://img.shields.io/badge/Coverage-100%25-brightgreen)](#tests-and-coverage)

> ⭐ **Found this useful?** [Install from Packagist](https://packagist.org/packages/nowo-tech/provider-contracts) · Give it a **star** on [GitHub](https://github.com/nowo-tech/provider-contracts) so more developers can find it.

The questions a bundle asks its host application, each with **one shape**: who is acting, which organization or project
something belongs to, whether a person may do something, whether a feature is on, what people are called, and what the
value of a setting is.

A bundle asks through these interfaces. The host application answers them in **one class** that serves every bundle.
**No dependencies beyond PHP**: no Symfony, no Doctrine.

![FrankenPHP friendly](docs/images/frankenphp-friendly.png)

This package is **FrankenPHP worker mode friendly**.

> **Status: 0.1.0, not released yet.** A first bundle will try it before the interfaces are frozen in 1.0. Until then a
> minor release may change them.

## The contracts

| Question | Interface | Method | When nobody answers |
| --- | --- | --- | --- |
| Who is acting? | `Actor\ActorProviderInterface` | `actingActor(): ?ActorRef` | null: nobody |
| Who is this user object? | `Actor\ActorMapperInterface` | `actorOf(object $user): ?ActorRef` | null: may not act |
| Which scopes may this person choose? | `Scope\ScopeProviderInterface` | `availableScopes($context, $purpose): list<Scope>` | nothing to choose |
| Is this choice allowed? | `Scope\ScopeProviderInterface` | `resolveScope($context, $purpose, $requested): ?ScopeRef` | null: refused |
| What are these scopes called? | `Scope\ScopeDirectoryInterface` | `describeScopes($context, $scopes): list<Scope>` | shown without a name |
| Which tenant is this page about? | `Scope\TenantProviderInterface` | `tenantScopeFor($purpose): ?ScopeRef` | null: not found |
| May this person do it? | `Access\AccessDeciderInterface` | `decideAccess($request): ?bool` | **no** |
| The same for a whole page | `Access\BatchAccessDeciderInterface` | `decideAccessToMany($request, $subjects): array<string, bool>` | **no** |
| Is the feature on? | `Feature\FeatureGateInterface` | `decideFeature($request): ?bool` | the bundle's documented default |
| Who are these people? | `People\PeopleDirectoryInterface` | `describePeople($request): list<Person>` | shown by id |
| What is the value of this setting? | `Value\ValueProviderInterface` | `findValue($request): ?ProvidedValue` | the next provider, then the bundle's default |

All method names are different, so one class can implement all the interfaces.

## Installation

```bash
composer require nowo-tech/provider-contracts
```

You normally do not install it yourself: a bundle that uses it requires it. See [Installation](docs/INSTALLATION.md).

## Quick example

A bundle asks:

```php
use Nowo\ProviderContracts\Access\AccessGate;
use Nowo\ProviderContracts\Access\AccessRequest;

$request = new AccessRequest('task_board.board.edit', $actors->actingActor(), $boardScope);

if (!(new AccessGate($decider))->isGranted($request)) {
    // 403 or 404
}
```

The host application answers:

```php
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

- **Nobody answers: access is denied.** Only a real `true` is a yes.
- **An exception is never an answer.** It goes through; a chain does not ask the next provider.
- **What a browser sent is not trusted.** That is every value in `ProviderContext::$parameters` and the scope given to
  `resolveScope()`, which checks both again on the server.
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
