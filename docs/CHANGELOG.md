# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-30

Every 0.x release only adds; a breaking change waits for 1.0.

### Added

- **Actor.** `ActorProviderInterface` (who is acting), `ActorMapperInterface` (the reference of a user object,
  active or not), `ActorRequest`, `ActorMappingRequest`, `ActorRef`, `FixedActorProvider`.
- **Scope and tenant.** `ScopeProviderInterface` (which scopes a person may choose, and the check of a choice),
  `ScopeDirectoryInterface` (names of stored scopes), `TenantProviderInterface`, one request class for
  each method, `ScopeDecision` (accepted or refused; null is "not mine"), `ScopeRef`, `Scope`,
  `PersonalScopeProvider`, `SingleTenantProvider`, `ChainScopeProvider`, `ScopeGate`.
- **Access.** `AccessDeciderInterface`, `BatchAccessDeciderInterface`, `RelatedAccessDeciderInterface`,
  `AccessRequest` with related subjects, `BatchAccessRequest`, `SubjectRef`, `AccessGate`,
  `ChainAccessDecider`, `DenyAllAccessDecider`. Access is denied when nobody
  answers, and when a decider does not know a related subject.
- **Features.** `FeatureGateInterface`, `BatchFeatureGateInterface`, `FeatureRequest`, `BatchFeatureRequest`,
  `FixedFeatureGate`, `ChainFeatureGate`.
- **People.** `PeopleDirectoryInterface` (always a whole page at once), `PeopleRequest` (without a
  viewer the least is shown; `internal` when no person sees the answer), `PersonField`, `Person`,
  `People`, `ArrayPeopleDirectory`, `ChainPeopleDirectory`.
- **Values.** `ValueProviderInterface`, `BatchValueProviderInterface`, `ValueRequest`, `BatchValueRequest`,
  `ProvidedValue` (never shown in dumps, traces or serialised data),
  `ArrayValueProvider`, `ChainValueProvider`.
- `ProviderContext` for the actor, the current scope and untrusted parameters.
- Documentation with one complete host class that the tests run, the design decisions, and the plan for a pilot in
  TaskBoardBundle.

[0.1.0]: https://github.com/nowo-tech/provider-contracts/releases/tag/v0.1.0
[Unreleased]: https://github.com/nowo-tech/provider-contracts/commits/main
