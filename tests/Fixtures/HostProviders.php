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
