# Design

The decisions behind the contracts, and what each was based on. The interfaces were designed from the ports of the
nowo-tech bundles as they were on 2026-12-30.

## Table of contents

- [Which of these are hard to change](#which-of-these-are-hard-to-change)
- [How a contract grows](#how-a-contract-grows)
- [Is a tenant a scope?](#is-a-tenant-a-scope)
- [Scopes](#scopes)
- [Access and features](#access-and-features)
- [People](#people)
- [Values](#values)
- [Ids](#ids)
- [Exceptions](#exceptions)
- [What was left out](#what-was-left-out)

## Which of these are hard to change

Many bundles and host applications will implement or call these interfaces. After 1.0 the following cannot change without
a major release:

1. The method names and signatures of the interfaces.
2. What null means in each of them.
3. The rules for ids and types, and the form of `key()`: bundles will store it.
4. That an exception goes through.

## How a contract grows

**A published interface never gets a new method.** A new method would break every class that implements it.

- **A new ability is a new interface.** `BatchAccessDeciderInterface` shows how: the caller checks with `instanceof` and
  has a fallback when the host application does not implement it.
- **A new input is a new optional argument at the end** of a value object (`ProviderContext`, `AccessRequest`,
  `FeatureRequest`, `PeopleRequest`, `ValueRequest`). This is why the methods take objects and not long argument lists.
  The value objects are final, so no subclass can break. Its default must mean "as before".
- **A new output is a new optional argument at the end** of `Scope`, `Person` or `ProvidedValue`.
- **A new `PersonField`** may appear in a minor release. A directory ignores fields it does not know.

Method names are different across all interfaces, so that one class can implement them all. PHP does not allow two methods
with the same name and different return types: with `current(): ?ActorRef` and `current(): ?ScopeRef` one host class would
be impossible. A new interface must keep this, and a test checks it. The names also avoid those that bundles already use
(`currentActor()` exists in four bundle ports with different return types), so a class can implement both during a
migration.

## Is a tenant a scope?

**Yes: there is no `TenantRef`. But a tenant is a role, not a kind of scope.**

What the bundles have today:

| Bundle | Its tenant | Fits `ScopeRef`? |
| --- | --- | --- |
| ApiStudio | `ApiStudioTenant(type, id)`, key `type:id`, same grammar for the type | the same thing. Its empty "instance" tenant is null here |
| CrmKit, InvoiceKit, WorkingTime | `TenantRef(value)`, 1 to 128 bytes, `default` for one tenant | yes: the value is the id |
| DnsKit, AiGuard | `TenantRef(value)`, 1 to 128 visible ASCII characters | yes; an adapter refuses other ids |
| Workflow | `WorkflowTenant(key)`, 1 to 128 visible ASCII characters | yes; an adapter refuses other ids |
| ShortLink | `TenantKey(value)`, 1 to 64 of `[A-Za-z0-9._:-]` | yes; an adapter refuses other ids |
| DocumentExtractKit | `TenantId(value)`, at most 128 | yes |
| TaskBoard | `TaskBoardTenant(key, slug, label, icon)` | the key is the scope; label and icon are in `Scope`; the slug is routing and stays in the bundle |

And the bundles that have scopes: DrawKit `DrawScope(kind, id)` and SeedKit `SeedScope(kind, id)` are `ScopeRef` with
the same type grammar. ChatKit uses keys such as `org:42`, and StorageKit, TimeTrack and Vault use one opaque key.

So the data is the same. A separate class would only force bundles to convert between two equal objects.

The first idea was "a tenant is a scope whose type the host application marks as tenant". The evidence is against that
part. In one real host application, the tenant of a board is a person, an organization **or** a project, while the tenant
of the CRM is always an organization. No single type can be marked. Hence:

- "tenant" is what `TenantProviderInterface` answers, not a property of the reference;
- `tenantScopeFor()` takes a purpose, because the right answer depends on who asks;
- the relation "this project belongs to that organization" is not in `ScopeRef`. ApiStudio has both at once (a scope
  below a tenant). A bundle that needs both keeps two references.

The cost: a bundle that stores only the id of its tenant must accept one type. That is what `idIfType()` is for.

## Scopes

- **A choice is a whole reference** (`organization:42`), not a type plus loose fields. SeedKit, Vault and ChatKit already
  work like this. TaskBoard asks for a type and field values; its adapter turns them into a reference (see
  [PILOT.md](PILOT.md)). Extra values that define ownership go in `ProviderContext::$parameters`.
- **`resolveScope()` takes the purpose**, because a person may read in one organization and create in another.
- **It returns the reference to store.** The provider may answer with the canonical id.
- **The list is a menu.** `resolveScope()` may accept a scope that is not in it, so a host application with thousands of
  projects does not have to list them.
- **All parameters are untrusted.** Splitting them into trusted and untrusted ones was rejected: the difference would be
  one mistake away. What the server knows is in `$actor` and `$current`.
- **Names are a separate interface.** Six bundles show a scope with a label; none needs it to check a choice.

## Access and features

- **`?bool` and not an object or an enum.** `if ($decider->decideAccess($request))` is then right. An object or an enum
  case is always true in a condition, so a forgotten `->isGranted()` would open the door. The price is that a refusal has
  no reason. If bundles need one, it will be a new interface that explains a refusal.
- **Null means "not mine".** It lets several deciders share the work without one of them having to know every action.
- **The first answer decides.** A list where one yes is enough, or where one no is enough, is a rule of the host
  application: it writes that decider itself.
- **`AccessRequest` names actor and scope itself** and has no parameters: nothing untrusted takes part in a decision.
- **`SubjectRef` is not `ScopeRef`**, although both are a type and an id. Two arguments of the same class get swapped.
- **A feature gate is not an access decider.** Off means off for background jobs too, and "not known" is answered by the
  default the bundle documents.

## People

- **Always a list.** Single-person methods in a loop are how a page ends up with one query per row.
- **The bundle names the fields.** Several bundle ports forbid reading an e-mail address in a directory that shows names.
  `People` also drops a field the bundle did not ask for.
- **A list of `Person`, not an array by id.** PHP turns the array key `'42'` into the number 42, which then fails in
  strict code.
- **Teams are `ScopeRef`.** A team is somewhere a person belongs, and the id alone would have the type problem again.

## Values

- **Null is not a value.** `null` means "not known, ask the next one"; `ProvidedValue(null)` means "known, and empty".
- **Every value is treated as a secret.** A flag for secrets would be forgotten exactly once.
- **Scalars only**, the same types as `runtime-setting-contract`.
- **The answer says where it was found.** A bundle can then refuse an inherited API key, and a settings page can show
  "inherited".
- **It does not replace the typed settings port of a bundle** (REQ-RUNTIME-004). It is what the default implementation of
  that port can ask.

## Ids

- 191 characters is the longest key a surveyed bundle stores (TaskBoard tenant). Shorter columns refuse in the adapter.
- Control and format characters and spaces at the ends are refused: they make two ids look the same, and some databases
  ignore trailing spaces (REQ-SEC-006).
- Unicode is not normalised. The two ways to write `ó` are two ids.
- The type grammar is the one that ApiStudio, DrawKit and SeedKit already share.

## Exceptions

`InvalidProviderArgument` is the only exception of this package, and it means that a reference, a name or a parameter is
malformed. Providers may throw anything; nothing here catches it. There is no "provider failed" exception, because a
wrapper would invite code that catches it and goes on.

## What was left out

| | Why |
| --- | --- |
| The person behind a desktop or extension token | The five bundle ports take a request object of the bundle and return a principal with token families and contexts. A shared one needs those types first |
| Web address of an object | Each port takes a target of its bundle (board and task, conversation and thread, wiki page), with its own anchors |
| Whose personal data this is | The methods look alike, but each returns the subject class of its bundle, and the erasure order is decided elsewhere |
| Address in a URL to scope, and back | TaskBoard, Wiki, Vault and ArtifactKit have such a port. It is routing, and each has its own rules. A candidate after the pilot |
| Finding the user object from an id | It returns the host application's own class, and every bundle expects different things from it |
| Search for a scope or a person by text | Seen in pickers. A candidate for a new interface |
| An "allow all" decider | It would be used in production |
