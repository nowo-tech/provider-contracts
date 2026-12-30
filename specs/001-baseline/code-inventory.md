# Code inventory — 100% traceability

**Baseline spec**: [`spec.md`](spec.md)
**Package**: `nowo-tech/provider-contracts`
**Last audited**: 2026-12-30 (`git ls-files src | wc -l` → 55)

## Contracts (`src/`)

| Source file | Requirement IDs | Status |
| --- | --- | --- |
| `Access/AccessDeciderInterface.php` | FR-ACC-001 | Mapped |
| `Access/AccessGate.php` | FR-ACC-001, FR-ACC-002, FR-WORKER-001 | Mapped |
| `Access/AccessRequest.php` | FR-ACC-001, FR-WORKER-001 | Mapped |
| `Access/BatchAccessDeciderInterface.php` | FR-ACC-002 | Mapped |
| `Access/BatchAccessRequest.php` | FR-ACC-002, FR-WORKER-001 | Mapped |
| `Access/ChainAccessDecider.php` | FR-ACC-002, FR-DEF-002, FR-WORKER-001 | Mapped |
| `Access/DenyAllAccessDecider.php` | FR-DEF-001, FR-WORKER-001 | Mapped |
| `Access/RelatedAccessDeciderInterface.php` | FR-ACC-003 | Mapped |
| `Access/SubjectRef.php` | FR-REF-002, FR-WORKER-001 | Mapped |
| `Actor/ActorMapperInterface.php` | FR-ACT-001 | Mapped |
| `Actor/ActorMappingRequest.php` | FR-ACT-001, FR-WORKER-001 | Mapped |
| `Actor/ActorProviderInterface.php` | FR-ACT-001 | Mapped |
| `Actor/ActorRef.php` | FR-REF-001, FR-REF-003, FR-REF-004, FR-WORKER-001 | Mapped |
| `Actor/ActorRequest.php` | FR-ACT-001, FR-WORKER-001 | Mapped |
| `Actor/FixedActorProvider.php` | FR-DEF-001, FR-WORKER-001 | Mapped |
| `Exception/InvalidProviderArgument.php` | FR-REF-003 | Mapped |
| `Exception/ProviderContractsException.php` | FR-REF-003 | Mapped |
| `Feature/BatchFeatureGateInterface.php` | FR-FEA-001 | Mapped |
| `Feature/BatchFeatureRequest.php` | FR-FEA-001, FR-WORKER-001 | Mapped |
| `Feature/ChainFeatureGate.php` | FR-DEF-002, FR-WORKER-001 | Mapped |
| `Feature/FeatureGateInterface.php` | FR-FEA-001 | Mapped |
| `Feature/FeatureRequest.php` | FR-FEA-001, FR-WORKER-001 | Mapped |
| `Feature/FixedFeatureGate.php` | FR-DEF-001, FR-WORKER-001 | Mapped |
| `Internal/RestoresChecked.php` | FR-REF-005, FR-WORKER-001 | Mapped |
| `Internal/Syntax.php` | FR-REF-001, FR-REF-002, FR-REF-006, FR-WORKER-001 | Mapped |
| `Internal/TypedReference.php` | FR-REF-002, FR-REF-003, FR-REF-004, FR-WORKER-001 | Mapped |
| `People/ArrayPeopleDirectory.php` | FR-DEF-001, FR-WORKER-001 | Mapped |
| `People/ChainPeopleDirectory.php` | FR-DEF-002, FR-WORKER-001 | Mapped |
| `People/People.php` | FR-PEO-001, FR-WORKER-001 | Mapped |
| `People/PeopleDirectoryInterface.php` | FR-PEO-001 | Mapped |
| `People/PeopleRequest.php` | FR-PEO-001, FR-WORKER-001 | Mapped |
| `People/Person.php` | FR-PEO-001, FR-WORKER-001 | Mapped |
| `People/PersonField.php` | FR-PEO-001, FR-WORKER-001 | Mapped |
| `ProviderContext.php` | FR-CTX-001, FR-WORKER-001 | Mapped |
| `Scope/ChainScopeProvider.php` | FR-DEF-002, FR-WORKER-001 | Mapped |
| `Scope/PersonalScopeProvider.php` | FR-DEF-001, FR-WORKER-001 | Mapped |
| `Scope/Scope.php` | FR-SCO-001, FR-SCO-002, FR-WORKER-001 | Mapped |
| `Scope/ScopeChoiceRequest.php` | FR-SCO-001, FR-WORKER-001 | Mapped |
| `Scope/ScopeDecision.php` | FR-SCO-001, FR-WORKER-001 | Mapped |
| `Scope/ScopeDirectoryInterface.php` | FR-SCO-002 | Mapped |
| `Scope/ScopeGate.php` | FR-SCO-001, FR-WORKER-001 | Mapped |
| `Scope/ScopeListRequest.php` | FR-SCO-001, FR-WORKER-001 | Mapped |
| `Scope/ScopeNamesRequest.php` | FR-SCO-002, FR-WORKER-001 | Mapped |
| `Scope/ScopeProviderInterface.php` | FR-SCO-001 | Mapped |
| `Scope/ScopeRef.php` | FR-REF-002, FR-SCO-003, FR-WORKER-001 | Mapped |
| `Scope/SingleTenantProvider.php` | FR-DEF-001, FR-WORKER-001 | Mapped |
| `Scope/TenantProviderInterface.php` | FR-SCO-003 | Mapped |
| `Scope/TenantRequest.php` | FR-SCO-003, FR-WORKER-001 | Mapped |
| `Value/ArrayValueProvider.php` | FR-DEF-001, FR-VAL-002, FR-WORKER-001 | Mapped |
| `Value/BatchValueProviderInterface.php` | FR-VAL-001 | Mapped |
| `Value/BatchValueRequest.php` | FR-VAL-001, FR-WORKER-001 | Mapped |
| `Value/ChainValueProvider.php` | FR-DEF-002, FR-WORKER-001 | Mapped |
| `Value/ProvidedValue.php` | FR-VAL-001, FR-VAL-002, FR-WORKER-001 | Mapped |
| `Value/ValueProviderInterface.php` | FR-VAL-001 | Mapped |
| `Value/ValueRequest.php` | FR-VAL-001, FR-WORKER-001 | Mapped |

## Coverage summary

| Category | Files | Mapped |
| --- | ---: | ---: |
| **Total production sources** | **55** | **55** |
