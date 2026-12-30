# Usage

## Table of contents

- [One host class for every bundle](#one-host-class-for-every-bundle)
- [Register it](#register-it)
- [Use a part of it](#use-a-part-of-it)
- [For bundles: how to ask](#for-bundles-how-to-ask)
- [Rules for ids](#rules-for-ids)
- [Standard and DDD host applications](#standard-and-ddd-host-applications)
- [Worker mode](#worker-mode)

## One host class for every bundle

This class answers every question. It is complete: the tests of this package run exactly this code against a database
with the tables `person`, `organization`, `member`, `board` and `setting`. Yours will read your own tables or services.

The only other class it needs is your own user class:

```php
<?php

declare(strict_types=1);

namespace App\Provider;

use Closure;
use Nowo\ProviderContracts\Access\AccessRequest;
use Nowo\ProviderContracts\Access\BatchAccessDeciderInterface;
use Nowo\ProviderContracts\Access\BatchAccessRequest;
use Nowo\ProviderContracts\Access\RelatedAccessDeciderInterface;
use Nowo\ProviderContracts\Access\SubjectRef;
use Nowo\ProviderContracts\Actor\ActorMapperInterface;
use Nowo\ProviderContracts\Actor\ActorMappingRequest;
use Nowo\ProviderContracts\Actor\ActorProviderInterface;
use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Actor\ActorRequest;
use Nowo\ProviderContracts\Feature\FeatureGateInterface;
use Nowo\ProviderContracts\Feature\FeatureRequest;
use Nowo\ProviderContracts\People\PeopleDirectoryInterface;
use Nowo\ProviderContracts\People\PeopleRequest;
use Nowo\ProviderContracts\People\Person;
use Nowo\ProviderContracts\People\PersonField;
use Nowo\ProviderContracts\Scope\Scope;
use Nowo\ProviderContracts\Scope\ScopeChoiceRequest;
use Nowo\ProviderContracts\Scope\ScopeDecision;
use Nowo\ProviderContracts\Scope\ScopeDirectoryInterface;
use Nowo\ProviderContracts\Scope\ScopeListRequest;
use Nowo\ProviderContracts\Scope\ScopeNamesRequest;
use Nowo\ProviderContracts\Scope\ScopeProviderInterface;
use Nowo\ProviderContracts\Scope\ScopeRef;
use Nowo\ProviderContracts\Scope\TenantProviderInterface;
use Nowo\ProviderContracts\Scope\TenantRequest;
use Nowo\ProviderContracts\Value\ProvidedValue;
use Nowo\ProviderContracts\Value\ValueProviderInterface;
use Nowo\ProviderContracts\Value\ValueRequest;
use PDO;

use function array_fill;
use function count;
use function implode;
use function in_array;

/**
 * Everything the bundles ask this host application, in one class. It keeps no data between calls.
 */
final readonly class HostProviders implements ActorMapperInterface, ActorProviderInterface, BatchAccessDeciderInterface, FeatureGateInterface, PeopleDirectoryInterface, RelatedAccessDeciderInterface, ScopeDirectoryInterface, ScopeProviderInterface, TenantProviderInterface, ValueProviderInterface
{
    private const PERSONAL     = 'personal';
    private const ORGANIZATION = 'organization';

    /**
     * @param Closure(): ?User $signedIn reads the session on every call
     * @param Closure(): ?string $organizationOfPage the organization id in the URL, or null
     */
    public function __construct(
        private PDO $db,
        private Closure $signedIn,
        private Closure $organizationOfPage,
    ) {
    }

    // Who is acting?

    public function actingActor(ActorRequest $request): ?ActorRef
    {
        $user = ($this->signedIn)();

        // A disabled account may not act, so it is nobody.
        return $user instanceof User && $user->active ? new ActorRef($user->id) : null;
    }

    public function actorOf(ActorMappingRequest $request): ?ActorRef
    {
        // Anybody, also a person who left: old tasks still show who wrote them. This gives no right.
        return $request->user instanceof User ? new ActorRef($request->user->id) : null;
    }

    // Which scopes may this person choose, and what are they called?

    public function availableScopes(ScopeListRequest $request): array
    {
        $actor = $request->context->actor;

        if (!$actor instanceof ActorRef || $request->purpose !== 'task_board.create_board') {
            return [];
        }

        $scopes = [new Scope(new ScopeRef(self::PERSONAL, $actor->id), 'Personal', icon: 'user')];

        foreach ($this->organizationsWhereEditor($actor) as $id => $name) {
            $scopes[] = new Scope(new ScopeRef(self::ORGANIZATION, (string) $id), $name, 'Organization', 'building');
        }

        return $scopes;
    }

    public function resolveScope(ScopeChoiceRequest $request): ?ScopeDecision
    {
        if (!in_array($request->requested->type, [self::PERSONAL, self::ORGANIZATION], true)) {
            return null; // not a type this class knows: the next provider may know it
        }

        // The choice comes from the browser: look it up again among what this person may use now.
        foreach ($this->availableScopes(new ScopeListRequest($request->purpose, $request->context)) as $scope) {
            if ($scope->ref->equals($request->requested)) {
                return ScopeDecision::accept($scope->ref);
            }
        }

        return ScopeDecision::refuse(); // not allowed, or no such scope: the same answer
    }

    public function describeScopes(ScopeNamesRequest $request): array
    {
        $actor  = $request->context->actor;
        $names  = $actor instanceof ActorRef ? $this->organizationsOf($actor) : [];
        $result = [];

        foreach ($request->scopes as $scope) {
            $name = $names[$scope->idIfType(self::ORGANIZATION) ?? ''] ?? null;

            if ($name !== null) {
                $result[] = new Scope($scope, $name, 'Organization', 'building');
            }
        }

        return $result;
    }

    // Which tenant is this page about?

    public function tenantScopeFor(TenantRequest $request): ?ScopeRef
    {
        $id = ($this->organizationOfPage)();

        return $id === null ? null : ScopeRef::tryFromKey(self::ORGANIZATION . ':' . $id);
    }

    // May this person do it?

    public function decideAccess(AccessRequest $request): ?bool
    {
        $roles = match ($request->action) {
            'task_board.board.view' => ['reader', 'editor'],
            'task_board.board.create',
            'task_board.board.edit',
            'task_board.template.use' => ['editor'],
            default                   => null, // not an action this class knows
        };

        if ($roles === null) {
            return null;
        }

        if (!$request->actor instanceof ActorRef || !$request->scope instanceof ScopeRef || !$this->isActive($request->actor)) {
            return false;
        }

        // "Use this template on this board": the board must belong to the same scope.
        $board = $request->related['board'] ?? null;

        if ($board instanceof SubjectRef && $this->column('SELECT scope FROM board WHERE id = ?', [$board->id]) !== $request->scope->key()) {
            return false;
        }

        if ($request->scope->type === self::PERSONAL) {
            return $request->scope->id === $request->actor->id;
        }

        $organization = $request->scope->idIfType(self::ORGANIZATION);

        return $organization !== null && in_array($this->roleIn($organization, $request->actor), $roles, true);
    }

    public function knownRelatedNames(AccessRequest $request): array
    {
        return ['board']; // what decideAccess() looks at; with any other name its yes counts as no
    }

    public function decideAccessToMany(BatchAccessRequest $request): array
    {
        // Here everything in one scope has the same answer, so one decision serves the whole page.
        $answer  = $this->decideAccess($request->question);
        $answers = [];

        if ($answer !== null) {
            foreach ($request->subjects as $subject) {
                $answers[$subject->key()] = $answer;
            }
        }

        return $answers;
    }

    // Is the feature on?

    public function decideFeature(FeatureRequest $request): ?bool
    {
        $organization = $request->scope?->idIfType(self::ORGANIZATION);

        if ($request->feature !== 'crm') {
            return null;
        }

        return $organization !== null
            && $this->column('SELECT plan FROM organization WHERE id = ?', [$organization]) === 'business';
    }

    // Who are these people?

    public function describePeople(PeopleRequest $request): array
    {
        if ($request->actors === []) {
            return [];
        }

        $ids = [];

        foreach ($request->actors as $actor) {
            $ids[] = $actor->id;
        }

        // The e-mail address is read only when a bundle asks for it.
        $email = $request->wants(PersonField::Email) ? 'email' : 'NULL AS email';
        $sql   = 'SELECT id, name, avatar, ' . $email . ' FROM person p WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';

        // A viewer sees themselves and the people of their own organizations. Without a viewer nobody is looking.
        if ($request->viewer instanceof ActorRef) {
            $sql .= ' AND (p.id = ? OR EXISTS (SELECT 1 FROM member a JOIN member b ON b.organization_id = a.organization_id WHERE a.person_id = p.id AND b.person_id = ?))';
            $ids[] = $request->viewer->id;
            $ids[] = $request->viewer->id;
        }

        $people = [];

        foreach ($this->rows($sql, $ids) as $row) {
            $people[] = new Person(new ActorRef((string) $row['id']), $row['name'], $row['avatar'], email: $row['email']);
        }

        return $people;
    }

    // What is the value of this setting?

    public function findValue(ValueRequest $request): ?ProvidedValue
    {
        // The scope's own value first, then the installation's.
        foreach ($request->scope instanceof ScopeRef ? [$request->scope, null] : [null] as $scope) {
            $rows = $this->rows('SELECT value FROM setting WHERE name = ? AND scope = ?', [$request->name(), $scope?->key() ?? '']);

            if ($rows !== []) {
                return new ProvidedValue($rows[0]['value'], $scope);
            }
        }

        return null; // not known here: the bundle's own configuration answers
    }

    /**
     * @return array<string> organization name by id
     */
    private function organizationsOf(ActorRef $actor, string $extra = ''): array
    {
        $names = [];

        foreach ($this->rows('SELECT o.id, o.name FROM organization o JOIN member m ON m.organization_id = o.id WHERE m.person_id = ?' . $extra . ' ORDER BY o.name', [$actor->id]) as $row) {
            $names[(string) $row['id']] = (string) $row['name'];
        }

        return $names;
    }

    /**
     * @return array<string> organization name by id
     */
    private function organizationsWhereEditor(ActorRef $actor): array
    {
        return $this->organizationsOf($actor, " AND m.role = 'editor'");
    }

    private function isActive(ActorRef $actor): bool
    {
        return $this->column('SELECT active FROM person WHERE id = ?', [$actor->id]) === 'yes';
    }

    private function roleIn(string $organization, ActorRef $actor): ?string
    {
        return $this->column('SELECT role FROM member WHERE organization_id = ? AND person_id = ?', [$organization, $actor->id]);
    }

    /**
     * @param list<string> $values
     */
    private function column(string $sql, array $values): ?string
    {
        foreach ($this->rows($sql, $values)[0] ?? [] as $value) {
            return $value;
        }

        return null;
    }

    /**
     * @param list<string> $values
     *
     * @return list<array<string, string|null>>
     */
    private function rows(string $sql, array $values): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($values);

        /** @var list<array<string, string|null>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }
}
```

```php
<?php

declare(strict_types=1);

namespace App\Provider;

use Closure;
use Nowo\ProviderContracts\Access\AccessRequest;
use Nowo\ProviderContracts\Access\BatchAccessDeciderInterface;
use Nowo\ProviderContracts\Actor\ActorMapperInterface;
use Nowo\ProviderContracts\Actor\ActorProviderInterface;
use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Feature\FeatureGateInterface;
use Nowo\ProviderContracts\Feature\FeatureRequest;
use Nowo\ProviderContracts\People\PeopleDirectoryInterface;
use Nowo\ProviderContracts\People\PeopleRequest;
use Nowo\ProviderContracts\People\Person;
use Nowo\ProviderContracts\People\PersonField;
use Nowo\ProviderContracts\ProviderContext;
use Nowo\ProviderContracts\Scope\Scope;
use Nowo\ProviderContracts\Scope\ScopeDirectoryInterface;
use Nowo\ProviderContracts\Scope\ScopeProviderInterface;
use Nowo\ProviderContracts\Scope\ScopeRef;
use Nowo\ProviderContracts\Scope\TenantProviderInterface;
use Nowo\ProviderContracts\Value\ProvidedValue;
use Nowo\ProviderContracts\Value\ValueProviderInterface;
use Nowo\ProviderContracts\Value\ValueRequest;
use PDO;

use function array_fill;
use function count;
use function implode;
use function in_array;

/**
 * Everything the bundles ask this host application, in one class. It keeps no data between calls.
 */
final readonly class HostProviders implements ActorMapperInterface, ActorProviderInterface, BatchAccessDeciderInterface, FeatureGateInterface, PeopleDirectoryInterface, ScopeDirectoryInterface, ScopeProviderInterface, TenantProviderInterface, ValueProviderInterface
{
    private const PERSONAL     = 'personal';
    private const ORGANIZATION = 'organization';

    /**
     * @param Closure(): ?User $signedIn reads the session on every call
     * @param Closure(): ?string $organizationOfPage the organization id in the URL, or null
     */
    public function __construct(
        private PDO $db,
        private Closure $signedIn,
        private Closure $organizationOfPage,
    ) {
    }

    // Who is acting?

    public function actingActor(): ?ActorRef
    {
        $user = ($this->signedIn)();

        return $user instanceof User ? $this->actorOf($user) : null;
    }

    public function actorOf(object $user): ?ActorRef
    {
        return $user instanceof User && $user->active ? new ActorRef($user->id) : null;
    }

    // Which scopes may this person choose, and what are they called?

    public function availableScopes(ProviderContext $context, string $purpose): array
    {
        if (!$context->actor instanceof ActorRef || $purpose !== 'task_board.create_board') {
            return [];
        }

        $scopes = [new Scope(new ScopeRef(self::PERSONAL, $context->actor->id), 'Personal', icon: 'user')];

        foreach ($this->organizationsWhereEditor($context->actor) as $id => $name) {
            $scopes[] = new Scope(new ScopeRef(self::ORGANIZATION, (string) $id), $name, 'Organization', 'building');
        }

        return $scopes;
    }

    public function resolveScope(ProviderContext $context, string $purpose, ScopeRef $requested): ?ScopeRef
    {
        // The choice comes from the browser: look it up again among what this person may use now.
        foreach ($this->availableScopes($context, $purpose) as $scope) {
            if ($scope->ref->equals($requested)) {
                return $scope->ref;
            }
        }

        return null;
    }

    public function describeScopes(ProviderContext $context, array $scopes): array
    {
        $names  = $context->actor instanceof ActorRef ? $this->organizationsOf($context->actor) : [];
        $result = [];

        foreach ($scopes as $scope) {
            $name = $names[$scope->idIfType(self::ORGANIZATION) ?? ''] ?? null;

            if ($name !== null) {
                $result[] = new Scope($scope, $name, 'Organization', 'building');
            }
        }

        return $result;
    }

    // Which tenant is this page about?

    public function tenantScopeFor(string $purpose): ?ScopeRef
    {
        $id = ($this->organizationOfPage)();

        return $id === null ? null : ScopeRef::tryFromKey(self::ORGANIZATION . ':' . $id);
    }

    // May this person do it?

    public function decideAccess(AccessRequest $request): ?bool
    {
        $roles = match ($request->action) {
            'task_board.board.view' => ['reader', 'editor'],
            'task_board.board.create',
            'task_board.board.edit' => ['editor'],
            default                 => null, // not an action this class knows
        };

        if ($roles === null) {
            return null;
        }

        if (!$request->actor instanceof ActorRef || !$request->scope instanceof ScopeRef) {
            return false;
        }

        if ($request->scope->type === self::PERSONAL) {
            return $request->scope->id === $request->actor->id;
        }

        $organization = $request->scope->idIfType(self::ORGANIZATION);

        return $organization !== null && in_array($this->roleIn($organization, $request->actor), $roles, true);
    }

    public function decideAccessToMany(AccessRequest $request, array $subjects): array
    {
        // Here every board of a scope has the same answer, so one decision serves the whole page.
        $answer = $this->decideAccess($request);

        if ($answer === null) {
            return [];
        }

        $answers = [];

        foreach ($subjects as $subject) {
            $answers[$subject->key()] = $answer;
        }

        return $answers;
    }

    // Is the feature on?

    public function decideFeature(FeatureRequest $request): ?bool
    {
        $organization = $request->scope?->idIfType(self::ORGANIZATION);

        if ($request->feature !== 'crm') {
            return null;
        }

        return $organization !== null
            && $this->column('SELECT plan FROM organization WHERE id = ?', [$organization]) === 'business';
    }

    // Who are these people?

    public function describePeople(PeopleRequest $request): array
    {
        if ($request->actors === []) {
            return [];
        }

        $ids = [];

        foreach ($request->actors as $actor) {
            $ids[] = $actor->id;
        }

        // The e-mail address is read only when a bundle asks for it.
        $email = $request->wants(PersonField::Email) ? 'email' : 'NULL AS email';
        $rows  = $this->rows('SELECT id, name, avatar, ' . $email . ' FROM person WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);

        $people = [];

        foreach ($rows as $row) {
            $people[] = new Person(new ActorRef((string) $row['id']), $row['name'], $row['avatar'], email: $row['email']);
        }

        return $people;
    }

    // What is the value of this setting?

    public function findValue(ValueRequest $request): ?ProvidedValue
    {
        // The scope's own value first, then the installation's.
        foreach ($request->scope instanceof ScopeRef ? [$request->scope, null] : [null] as $scope) {
            $rows = $this->rows('SELECT value FROM setting WHERE name = ? AND scope = ?', [$request->name(), $scope?->key() ?? '']);

            if ($rows !== []) {
                return new ProvidedValue($rows[0]['value'], $scope);
            }
        }

        return null; // not known here: the bundle's own configuration answers
    }

    /**
     * @return array<string> organization name by id
     */
    private function organizationsOf(ActorRef $actor, string $extra = ''): array
    {
        $names = [];

        foreach ($this->rows('SELECT o.id, o.name FROM organization o JOIN member m ON m.organization_id = o.id WHERE m.person_id = ?' . $extra . ' ORDER BY o.name', [$actor->id]) as $row) {
            $names[(string) $row['id']] = (string) $row['name'];
        }

        return $names;
    }

    /**
     * @return array<string> organization name by id
     */
    private function organizationsWhereEditor(ActorRef $actor): array
    {
        return $this->organizationsOf($actor, " AND m.role = 'editor'");
    }

    private function roleIn(string $organization, ActorRef $actor): ?string
    {
        return $this->column('SELECT role FROM member WHERE organization_id = ? AND person_id = ?', [$organization, $actor->id]);
    }

    /**
     * @param list<string> $values
     */
    private function column(string $sql, array $values): ?string
    {
        foreach ($this->rows($sql, $values)[0] ?? [] as $value) {
            return $value;
        }

        return null;
    }

    /**
     * @param list<string> $values
     *
     * @return list<array<string, string|null>>
     */
    private function rows(string $sql, array $values): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($values);

        /** @var list<array<string, string|null>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }
}
```

Things to notice:

- **`declare(strict_types=1)` is not decoration.** Without it, PHP turns a returned `"no"` or `1` into `true` in a method
  that returns `?bool`, and nobody can see it afterwards.
- **`actorOf()` answers for everybody, `actingActor()` only for an active account.** A person who left still has a name on
  old tasks. Refusing a disabled account is your duty in two places: `actingActor()` and `decideAccess()`.
- `resolveScope()` looks the choice up again. An organization the person only reads and one that does not exist get the
  same answer, a refusal. Null is only for a type of scope this class does not know.
- `decideAccess()` returns null for an action it does not know. It returns false for an action it knows and refuses.
- `knownRelatedNames()` lists what `decideAccess()` looks at besides the subject. If a bundle later sends another name,
  the answer is no until you handle it.
- `describePeople()` reads the e-mail column only when a bundle asks for it, and shows a viewer only the people of their
  own organizations.
- `findValue()` says whether the value belongs to the scope or to the installation.
- There is no property that changes. The session and the URL are read on every call.
- Ids are compared in the database too. With MySQL or MariaDB use a binary collation for the id columns, or compare the
  id of each row again with `===`: the usual collations read `Ana` and `ana` as the same id.

## Register it

Each bundle documents its own key for the shared contracts. In a Symfony host application, one alias per interface is
enough for bundles that inject the interface. The class above needs its three arguments; with autowiring alone the
container refuses `PDO` and `Closure`:

```yaml
services:
    App\Provider\HostProviders:
        arguments:
            $db: '@app.pdo'                                # your PDO service
            $signedIn: '@app.signed_in'                    # a Closure that returns the user of the session, or null
            $organizationOfPage: '@app.organization_of_page' # a Closure that returns the id in the URL, or null

    Nowo\ProviderContracts\Actor\ActorProviderInterface: '@App\Provider\HostProviders'
    Nowo\ProviderContracts\Actor\ActorMapperInterface: '@App\Provider\HostProviders'
    Nowo\ProviderContracts\Scope\ScopeProviderInterface: '@App\Provider\HostProviders'
    Nowo\ProviderContracts\Scope\ScopeDirectoryInterface: '@App\Provider\HostProviders'
    Nowo\ProviderContracts\Scope\TenantProviderInterface: '@App\Provider\HostProviders'
    Nowo\ProviderContracts\Access\AccessDeciderInterface: '@App\Provider\HostProviders'
    Nowo\ProviderContracts\Feature\FeatureGateInterface: '@App\Provider\HostProviders'
    Nowo\ProviderContracts\People\PeopleDirectoryInterface: '@App\Provider\HostProviders'
    Nowo\ProviderContracts\Value\ValueProviderInterface: '@App\Provider\HostProviders'
```

The optional interfaces need no alias: the gate and the chains find them on the same object.

## Use a part of it

Implement only what you need, and split the class when it grows. The chains put the parts together:

```php
use Nowo\ProviderContracts\Access\ChainAccessDecider;
use Nowo\ProviderContracts\Scope\ChainScopeProvider;
use Nowo\ProviderContracts\Scope\PersonalScopeProvider;

$access = new ChainAccessDecider($crmAccess, $boardAccess);
$scopes = new ChainScopeProvider(new PersonalScopeProvider('Personal'), $organizationScopes, $projectScopes);
```

- **Access:** the first decider that knows the action decides, also when it says no. A yes that ignores a related subject
  counts as a no. Put the more specific one first.
- **Scopes:** the first provider that knows the type decides. A refusal ends the chain, also when a later provider would
  accept.
- **Values:** the first provider that knows the setting answers, also when its value is null or belongs to the whole
  installation. An early installation value therefore hides a later value of the scope: put the providers that know
  scopes first. A value of another scope is an error.
- **People:** the next directory is asked only for the people still missing.

There is no chain for the actor or the tenant: two sources that disagree about who is signed in would be a mistake to
fix, not to hide.

## For bundles: how to ask

**Access.** Use `AccessGate`, not the decider: it reads "nobody answers" as no.

```php
$gate = new AccessGate($decider);

$gate->isGranted(new AccessRequest('task_board.board.edit', $actor, $scope, new SubjectRef('board', $boardId)));

// A page of boards of one scope: one question.
$visible = $gate->grantedAmong(new AccessRequest('task_board.board.view', $actor, $scope), $boardRefs);
```

When the question is about two things, name the second one, and document the names of your bundle:

```php
$gate->isGranted(new AccessRequest('task_board.template.use', $actor, $scope, $template, ['board' => $board]));
```

Only a decider that implements `RelatedAccessDeciderInterface` and lists `board` can say yes to this. A new related name
is therefore a change that host applications must handle: announce it in your upgrade notes.

Always ask through `AccessGate` or `ChainAccessDecider`; the check is there, not in the decider.

Give the scope that is **stored** with the subject, not the one in the URL. The gate can narrow what your bundle allows;
it does not replace the checks your bundle already makes.

**A choice of scope.** Show `availableScopes()` and put `$scope->ref->key()` in the form. On submit:

```php
$context   = ProviderContext::tryFrom($actor, $currentScope, $submittedFields); // null: a field holds a list, for example
$requested = ScopeRef::tryFromKey($submitted);                                  // null: not even a scope
$scope     = $context === null || $requested === null
    ? null
    : $provider->resolveScope(new ScopeChoiceRequest(self::PURPOSE, $requested, $context))?->scope;

if ($scope === null) {
    // refused
}
// store $scope, never $requested
```

`new ProviderContext()` throws for a nested form value, so use `tryFrom()` for input.

**People.** Name the fields, always give the viewer when a person will see the answer, and read the answer through `People`:

```php
$people = People::ask($directory, new PeopleRequest($actors, [PersonField::Name, PersonField::Avatar], $scope, $viewer));
$name   = $people->of($actor)?->name ?? $actor->id;
```

**A setting.** Your configuration is the last provider, and you check the result:

```php
$provider = new ChainValueProvider($hostProvider, new ArrayValueProvider($bundleConfiguration));
$provided = $provider->findValue(new ValueRequest('task_board', 'trash.days', $scope));
$days     = $provided === null ? 30 : $provided->reveal(); // reveal() may be null: known, and empty
```

`ArrayValueProvider` takes flat names: `['task_board.trash.days' => 30]`. Flatten a nested configuration first; an array as
value is a `TypeError`. For a settings page, `ChainValueProvider::findValues(new BatchValueRequest('task_board', $keys, $scope))`
asks once.

Never put the result of `reveal()` in an object with a public getter, a log or a message.

Values from a database usually arrive as strings, so convert and check them. Never ask a provider for a security switch,
a database address or a root key: those come from the environment only (REQ-RUNTIME-004). When a value must belong to the
scope itself, such as an organization's own API key, compare `$provided->scope` with the scope you asked for.

With [`nowo-tech/runtime-setting-contract`](https://github.com/nowo-tech/runtime-setting-contract) as the engine,
`RuntimeSettingId::of($request->namespace, $request->key)` accepts every `ValueRequest`. Its resolver has no scope, so an
adapter answers for the installation only and leaves `$scope` null in the answer.

**Your typed port stays.** These contracts are what your default implementation asks. The interface of your bundle keeps
working for the host application that already implements it, and wins when it is configured.

## Rules for ids

| | Rule |
| --- | --- |
| Id | 1 to 191 characters of valid UTF-8; no invisible characters (control, format, fillers, variation selectors, unassigned); only plain spaces, and none at either end |
| Type | `[a-z][a-z0-9_]{0,31}` |
| Key | `type:id`, at most 224 characters. The type has no `:`, so the first `:` always separates and two references never share a key |
| `'0'` | a valid id, different from `'00'` and from an empty one |

- For input from a browser use `ScopeRef::tryFromKey()` and `ActorRef::tryFrom()`: they answer null. The constructors
  throw `InvalidProviderArgument`, whose message never repeats the value.
- Compare with `equals()`. PHP's `==` compares the properties loosely, so `'1' == '01'` is true.
- If your bundle stores only the id, accept one type: `$scope->idIfType('organization')`. Otherwise `organization:42` and
  `project:42` become the same row.
- If your column is shorter than 224 characters, refuse a longer key. Never cut it.
- Store `key()` or the id, not the object. `unserialize()` runs the same checks as the constructor, and a field that a
  newer version added gets its default.
- `ActorRef` has no type. With two kinds of users, make the ids different yourself, for example `staff:42`.

## Standard and DDD host applications

**Standard Symfony host.** Write one class as above, with the entity manager or your repositories in its constructor.

**DDD / hexagonal host.** The interfaces and value objects are plain PHP, so an application service can implement them.
They carry ids only, never an entity. The `object` in `ActorMapperInterface` is your own user class.

## Worker mode

Every object of this package is immutable. Your implementation must keep nothing between calls either: read the session,
the tenant and the permissions each time. See [FRANKENPHP-WORKER-AUDIT.md](FRANKENPHP-WORKER-AUDIT.md).
