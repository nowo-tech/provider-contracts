# Feature Specification: ProviderContracts baseline (100% code coverage)

**Feature Branch**: `feat/initial-contracts`
**Created**: 2026-12-30
**Status**: Implemented, not released (0.1.0)
**Input**: Owner approval of 2026-12-30: one small package with the questions bundles ask their host application, and a
pilot in TaskBoardBundle afterwards.

## Summary

Bundles ask their host application the same questions with different interfaces. This package gives each question one
shape, value objects that cannot be malformed, and defaults that work without code. One host class can answer for many
bundles.

## User Scenarios & Testing

### User Story 1 — One host class (Priority: P1)

**Acceptance**: **Given** a class that implements every interface, **When** several bundles use it, **Then** PHP accepts
the class and it serves two people in turn without mixing their data.

### User Story 2 — Access (Priority: P1)

**Acceptance**: **Given** no decider, or deciders that answer null, **When** a bundle asks `AccessGate`, **Then** the answer
is no; **Given** a decider that throws, **Then** the exception reaches the bundle and no later decider is asked.

### User Story 3 — A choice of scope (Priority: P1)

**Acceptance**: **Given** a person who may not use an organization, **When** the form sends it, **Then** `resolveScope()`
refuses, as for one that does not exist.

### User Story 4 — A setting (Priority: P2)

**Acceptance**: **Given** a setting whose value is null in the first provider, **When** the chain is asked, **Then** the
answer is that null and the next provider is not asked. **Given** any value, **Then** it is not in a dump, a trace or
serialised data.

### User Story 5 — People (Priority: P2)

**Acceptance**: **Given** a directory that answers more people and fields than asked, **When** the bundle reads the answer
through `People`, **Then** only what it asked for is there.

## Requirements

### References

- **FR-REF-001**: An id is 1 to 191 characters of valid UTF-8 without invisible or unassigned characters, without spaces
  other than the plain one, and without a space at either end. Anything else is refused, never repaired.
- **FR-REF-002**: A type is `[a-z][a-z0-9_]{0,31}`. `key()` is `type:id`; different references have different keys, and a
  key is never a numeric string.
- **FR-REF-003**: `tryFrom()` / `tryFromKey()` answer null for malformed input; constructors and `fromKey()` throw
  `InvalidProviderArgument`, whose message does not contain the value.
- **FR-REF-004**: `equals()` compares byte for byte.
- **FR-REF-005**: `unserialize()` runs the checks of the constructor. A missing field with a default gets it; a missing
  field without one, an unknown field or a wrong type is refused.
- **FR-REF-006**: A list in a value object holds copies: a PHP reference in the given array or in a stored payload cannot
  change it.

### Ports

- **FR-CTX-001**: `ProviderContext` has the actor, the current scope and scalar parameters, which are untrusted.
- **FR-ACT-001**: `ActorProviderInterface` answers a person who may act, or null. `ActorMapperInterface` answers any person
  of the host application, active or not; null means "not a person".
- **FR-SCO-001**: `ScopeProviderInterface` lists scopes for a purpose and checks a choice again. A `ScopeDecision` is final;
  null means "not mine", and refused when nobody decides. `ScopeGate` gives a bundle the scope or null.
- **FR-SCO-002**: `ScopeDirectoryInterface` names stored scopes, a page at a time.
- **FR-SCO-003**: `TenantProviderInterface` answers the tenant for a purpose; null means none, never all. A tenant is a
  `ScopeRef`.
- **FR-ACC-001**: A decider answers true, false or null (not known). `AccessGate` grants only on true.
- **FR-ACC-002**: `BatchAccessDeciderInterface` answers for a page. Without it the gate asks one by one, with the same
  result. Unknown keys are ignored; an answer that is neither true nor null is a final no.
- **FR-ACC-003**: An access request can name related subjects. A decider that does not declare every name through
  `RelatedAccessDeciderInterface` never grants it.
- **FR-FEA-001**: `FeatureGateInterface` answers on, off or not known; `BatchFeatureGateInterface` for many features.
- **FR-PEO-001**: `PeopleDirectoryInterface` answers for many people at once and only for the fields named; `People`
  enforces both. Without a viewer nobody is signed in and gets the least; only `internal` means that no person sees the
  answer, and it excludes a viewer. A `Person` without fields hides somebody from the rest of a chain.
- **FR-VAL-001**: `ValueProviderInterface` separates "not known" from "known and null", and says where a value was found.
  `BatchValueProviderInterface` finds many. A value of another scope than the one asked for, or an answer that
  is not a `ProvidedValue`, is an error.
- **FR-VAL-002**: `ProvidedValue` hides its value from dumps, exports, stack traces and serialisers that read public getters, and
  refuses serialisation.

### Defaults

- **FR-DEF-001**: Defaults without code: fixed actor, personal scope, single tenant, deny all, fixed features, fixed
  people, values from an array.
- **FR-DEF-002**: Chains: the first answer counts; an exception goes through and the next provider is not asked.

### Package

- **FR-PKG-001**: `require` has `php` only, and `src/` imports nothing but PHP and this package.
- **FR-PKG-002**: No two interfaces have a method with the same name, and every method takes one request object.
- **FR-WORKER-001**: No state that changes: every class is final and readonly, or an enum or a trait of such classes.

## Success Criteria

- **SC-001**: **55/55** files under `src/` mapped in [`code-inventory.md`](code-inventory.md).
- **SC-002**: Line and method coverage of `src/` = 100% (CI gate).
- **SC-003**: The host class in `docs/USAGE.md` is the one the tests run.

## Non-goals

- Adapters for Symfony, Doctrine or a bundle.
- The person behind a client token, web addresses and personal-data subjects ([DESIGN.md](../../docs/DESIGN.md#what-was-left-out)).
- Changing any bundle: the pilot is separate work ([PILOT.md](../../docs/PILOT.md)).

## Validation

```bash
make release-check
git ls-files src | wc -l   # 55
```
