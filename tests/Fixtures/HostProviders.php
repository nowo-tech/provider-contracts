<?php

declare(strict_types=1);

namespace App\Provider;

use Closure;
use Nowo\ProviderContracts\Access\AccessRequest;
use Nowo\ProviderContracts\Access\BatchAccessDeciderInterface;
use Nowo\ProviderContracts\Access\BatchAccessRequest;
use Nowo\ProviderContracts\Access\RelatedAccessDeciderInterface;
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
    private const CREATE_BOARD = 'task_board.create_board';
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

        if (!$actor instanceof ActorRef || $request->purpose !== self::CREATE_BOARD) {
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
        // A purpose or a type this class does not know: the next provider may know it.
        if ($request->purpose !== self::CREATE_BOARD || !in_array($request->requested->type, [self::PERSONAL, self::ORGANIZATION], true)) {
            return null;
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

        // "Use this template on this board": there must be a board, and it must belong to the same scope.
        if ($request->action === 'task_board.template.use') {
            $board = ($request->related['board'] ?? null)?->idIfType('board');

            if ($board === null || $this->column('SELECT scope FROM board WHERE id = ?', [$board]) !== $request->scope->key()) {
                return false;
            }
        }

        if ($request->scope->type === self::PERSONAL) {
            return $request->scope->id === $request->actor->id;
        }

        $organization = $request->scope->idIfType(self::ORGANIZATION);

        return $organization !== null && in_array($this->roleIn($organization, $request->actor), $roles, true);
    }

    public function knownRelatedNames(AccessRequest $request): array
    {
        // What decideAccess() looks at, by action. With any other name its yes counts as no.
        return match ($request->action) {
            'task_board.template.use' => ['board'],
            default                   => [],
        };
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

        // Who may see whom? People see themselves and the people of their own organizations. Nobody signed in sees nobody.
        [$visible, $viewer] = match (true) {
            $request->internal                   => ["'yes'", []],
            $request->viewer instanceof ActorRef => ["CASE WHEN p.id = ? OR EXISTS (SELECT 1 FROM member a JOIN member b ON b.organization_id = a.organization_id WHERE a.person_id = p.id AND b.person_id = ?) THEN 'yes' ELSE 'no' END", [$request->viewer->id, $request->viewer->id]],
            default                              => ["'no'", []],
        };

        // The e-mail address is read only when a bundle asks for it.
        $email  = $request->wants(PersonField::Email) ? 'email' : 'NULL AS email';
        $marks  = implode(',', array_fill(0, count($ids), '?'));
        $people = [];

        foreach ($this->rows('SELECT id, name, avatar, ' . $email . ', ' . $visible . ' AS visible FROM person p WHERE id IN (' . $marks . ')', [...$viewer, ...$ids]) as $row) {
            $actor = new ActorRef((string) $row['id']);

            // Hidden: a person without fields. Leaving them out would let the next directory show them.
            $people[] = $row['visible'] === 'yes' ? new Person($actor, $row['name'], $row['avatar'], email: $row['email']) : new Person($actor);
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
