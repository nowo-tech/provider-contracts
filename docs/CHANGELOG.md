# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

First version, planned as 0.1.0. Until 1.0.0 a minor release may change the interfaces.

### Added

- **Actor.** `ActorProviderInterface` (who is acting), `ActorMapperInterface` (the reference of a user object),
  `ActorRef`, `FixedActorProvider`.
- **Scope and tenant.** `ScopeProviderInterface` (which scopes a person may choose, and the check of a choice),
  `ScopeDirectoryInterface` (names of stored scopes), `TenantProviderInterface`, `ScopeRef`, `Scope`,
  `PersonalScopeProvider`, `SingleTenantProvider`, `ChainScopeProvider`.
- **Access.** `AccessDeciderInterface`, `BatchAccessDeciderInterface`, `AccessRequest`, `SubjectRef`, `AccessGate`,
  `ChainAccessDecider`, `DenyAllAccessDecider`. Access is denied when nobody answers.
- **Features.** `FeatureGateInterface`, `FeatureRequest`, `FixedFeatureGate`, `ChainFeatureGate`.
- **People.** `PeopleDirectoryInterface` (always a whole page at once), `PeopleRequest`, `PersonField`, `Person`,
  `People`, `ArrayPeopleDirectory`, `ChainPeopleDirectory`.
- **Values.** `ValueProviderInterface`, `ValueRequest`, `ProvidedValue` (never shown in dumps, traces or serialised data),
  `ArrayValueProvider`, `ChainValueProvider`.
- `ProviderContext` for the actor, the current scope and untrusted parameters.
- Documentation with one complete host class that the tests run, the design decisions, and the plan for a pilot in
  TaskBoardBundle.

[Unreleased]: https://github.com/nowo-tech/provider-contracts/commits/main
