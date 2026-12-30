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

Many bundles and host applications will implement or call these interfaces. From the first release the following cannot
change without a major release:

1. The method names and signatures of the interfaces.
2. What null means in each of them.
3. The rules for ids and types, and the form of `key()`: bundles will store it.
4. That an exception goes through, that a no is final, and that a related subject nobody checked means no.

## How a contract grows

**A published interface never gets a new method.** A new method would break every class that implements it.

- **A new ability is a new interface.** `BatchAccessDeciderInterface` shows how: the caller checks with `instanceof` and
  has a fallback when the host application does not implement it.
- **Every method takes one request object**, also where today one word would do. A new input is a new optional argument at
  the end of that object, so no signature changes. The request classes are final, so no subclass can break. The default
  must mean "as before". A test checks the shape of every interface.
- **A new input that restricts must fail closed**, because a provider written before it ignores it. Access questions have
  a place for that, see [Access and features](#access-and-features).
- **A new output is a new optional argument at the end** of `Scope`, `ScopeDecision`, `Person` or `ProvidedValue`.
- **Stored objects survive an update.** `unserialize()` goes through the constructor: a missing new field gets its default,
  a malformed or unknown field is refused.
- **A new `PersonField`** may appear in a minor release. A directory ignores fields it does not know.

Method names are different across all interfaces, so that one class can implement them all. PHP does not allow two methods
with the same name and different return types: with `current(): ?ActorRef` and `current(): ?ScopeRef` one host class would
be impossible. A new interface must keep this, and a test checks it. The names also avoid those that bundles already use
(`currentActor()` exists in four bundle ports with different return types), so a class can implement both during a
migration.

### Versions

**Releases before 1.0 only add**, as 0.1.x: there will be no 0.2, because `^0.1` excludes it, and a host application with
one bundle on each could not install both. A breaking change waits for 1.0. Bundles require `^0.1`, and `^0.1 || ^1.0`
once 1.0 is out and they work with both.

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
the same type grammar. ChatKit, StorageKit, TimeTrack and Vault use one opaque key.

So the data is the same. A separate class would only force bundles to convert between two equal objects.

The first idea was "a tenant is a scope whose type the host application marks as tenant". That part does not hold. A board
may belong to a person, an organization **or** a project, while the tenant of a CRM is an organization. No single type can
be marked. Hence:

- "tenant" is what `TenantProviderInterface` answers, not a property of the reference;
- a `TenantRequest` has a purpose, because the right answer depends on who asks;
- the relation "this project belongs to that organization" is not in `ScopeRef`. ApiStudio has both at once (a scope
  below a tenant). A bundle that needs both keeps two references.

The cost: a bundle that stores only the id of its tenant must accept one type. That is what `idIfType()` is for.

## Scopes

- **A choice is a whole reference** (`organization:42`), not a type plus loose fields. SeedKit, Vault and ChatKit already
  work like this. TaskBoard asks for a type and field values; its adapter turns them into a reference (see
  [PILOT.md](PILOT.md)). Extra values that define ownership go in `ProviderContext::$parameters`.
- **`resolveScope()` takes the purpose**, because a person may read in one organization and create in another.
- **It returns a decision with the reference to store.** The provider may answer with the canonical id.
- **A refusal and "not mine" are different answers.** With one null for both, a chain would ask a second, laxer provider
  after the first one refused. The bundle does not need the difference and asks through `ScopeGate`, where null is a
  refusal. The decision itself is an object, and so always true in a condition.
- **The list is a menu.** `resolveScope()` may accept a scope that is not in it, so a host application with thousands of
  projects does not have to list them.
- **All parameters are untrusted**, and `ProviderContext::tryFrom()` answers null for what a form should not send. Splitting them into trusted and untrusted ones was rejected: the difference would be
  one mistake away. What the server knows is in `$actor` and `$current`.
- **Names are a separate interface.** Six bundles show a scope with a label; none needs it to check a choice.

## Access and features

- **`?bool` and not an object or an enum.** `if ($decider->decideAccess($request))` is then right. An object or an enum
  case is always true in a condition, so a forgotten `->isGranted()` would open the door. The price is that a refusal has
  no reason. If bundles need one, it will be a new interface that explains a refusal.
- **Null means "not mine".** It lets several deciders share the work without one of them having to know every action.
- **A careless answer is a no.** In a batch, `0` or `"no"` is a final no, not "not known": the next decider could be laxer.
- **The first answer decides.** A list where one yes is enough, or where one no is enough, is a rule of the host
  application: it writes that decider itself.
- **Some questions are about two things**: this template on this board, this tab of this task. A second optional field
  alone would be dangerous, because a decider that does not know it says yes without having looked. So a request has named
  `$related` subjects, and a decider declares the names it checks (`RelatedAccessDeciderInterface`). `ChainAccessDecider`,
  and with it `AccessGate`, turns a yes into a no when a name is not declared. The bundle can add a name later, and every
  older decider then refuses. The declaration is trusted: a decider that lists a name and ignores it is a mistake nobody
  can detect.
- **`AccessRequest` names actor and scope itself** and has no parameters: nothing untrusted takes part in a decision.
- **`SubjectRef` is not `ScopeRef`**, although both are a type and an id. Two arguments of the same class get swapped.
- **A feature gate is not an access decider.** Off means off for background jobs too, and "not known" is answered by the
  default the bundle documents.

- **Who somebody is and what they may do are separate.** `actorOf()` answers for disabled accounts too, or old content
  would lose its author. `actingActor()` and the decider refuse them.

## People

- **Always a list.** Single-person methods in a loop are how a page ends up with one query per row.
- **No viewer means no rights.** Null is a visitor who is not signed in. "No person will see this answer" is another thing
  and has its own flag, `internal`. If a directory overlooks the flag, it shows too little, never too much. The same holds
  for the actor everywhere in this package: null gives the least, also in a background job.
- **Hidden and not known are different answers**, as in the scope chain: a `Person` without fields, and no `Person`.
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
- **`reveal()` and not `value()`.** Serialisers take a method with the name of a property, or a `get…`, as something to
  print.
- **The first provider that knows a setting answers.** Going on for a value closer to the scope would hide a deliberate
  installation value. A value of another scope is refused as an error: it is somebody else's.
- **It does not replace the typed settings port of a bundle** (REQ-RUNTIME-004). It is what the default implementation of
  that port can ask.

## Ids

- 191 characters is the longest key a surveyed bundle stores (TaskBoard tenant). Shorter columns refuse in the adapter.
- Characters nobody can see, spaces other than the plain one, and spaces at the ends are refused: they make two ids look the same, and some databases
  ignore trailing spaces (REQ-SEC-006).
- Unassigned characters are refused too. A character that a newer Unicode version assigns is accepted once PHP knows it.
- Unicode is not normalised. The two ways to write `ó` are two ids.
- The type grammar is the one that ApiStudio, DrawKit and SeedKit already share.

## Exceptions

`InvalidProviderArgument` means that a reference, a name, a list or a parameter is malformed, or that a value provider
answered with the value of another scope or with something that is not a `ProvidedValue`. Objects that must not be stored throw PHP's `LogicException` when serialised. Providers may throw anything; nothing here catches it. There is no "provider failed" exception, because a
wrapper would invite code that catches it and goes on.

## What was left out

| | Why |
| --- | --- |
| The person behind a desktop or extension token | The five bundle ports take a request object of the bundle and return a principal with token families and contexts. A shared one needs those types first |
| Web address of an object | Each port takes a target of its bundle (board and task, conversation and thread, wiki page), with its own anchors |
| Whose personal data this is | The methods look alike, but each returns the subject class of its bundle, and the erasure order is decided elsewhere |
| Address in a URL to scope, and back | TaskBoard, Wiki, Vault and ArtifactKit have such a port. It is routing, and each has its own rules. A candidate after the pilot |
| Finding the user object from an id | It returns the host application's own class, and every bundle expects different things from it |
| The reason of a refusal | A candidate for a new interface when a bundle needs it |
| Access to subjects of many scopes in one call | A bundle asks once per scope. A candidate for a new interface |
| Search for a scope or a person by text | Seen in pickers. A candidate for a new interface |
| An "allow all" decider | It would be used in production |
