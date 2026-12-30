# Constitution — Nowo ProviderContracts

## Purpose

The questions nowo-tech bundles ask their host application, each in one shape: actor, scope, tenant, access, features,
people and configuration values. Namespace `Nowo\ProviderContracts\`.

## Non-negotiables

1. No runtime dependency beyond PHP (no Symfony, Doctrine or PSR packages in `require` or `src/`).
2. A published interface never gets a new method: a new ability is a new interface. Method names are unique across all
   interfaces, so one class can implement them all. Every method takes one request object. 0.x releases only add.
3. Access is denied when nobody answers, and when a decider does not know a related subject. An exception is never read as yes and is never swallowed.
4. Values that may be secret are never in an exception, a dump, a trace or serialised data.
5. Ids are refused or kept exactly, never repaired, and compared byte for byte.
6. No mutable state (FrankenPHP worker mode, kernel reset false); PHPStan FrankenPHP rulesets and Igor stay clean.
7. PHPStan level 8 with empty `ignoreErrors`; line and method coverage of `src/` = 100%.
8. REQ-GIT-001: no AI co-author trailers in commits.
9. Documentation in plain English; it says "host application" and never names a product.
