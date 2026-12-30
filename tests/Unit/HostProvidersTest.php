<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use App\Provider\HostProviders;
use App\Provider\User;
use Nowo\ProviderContracts\Access\AccessGate;
use Nowo\ProviderContracts\Access\AccessRequest;
use Nowo\ProviderContracts\Access\SubjectRef;
use Nowo\ProviderContracts\Actor\ActorMappingRequest;
use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Actor\ActorRequest;
use Nowo\ProviderContracts\Feature\FeatureRequest;
use Nowo\ProviderContracts\People\People;
use Nowo\ProviderContracts\People\PeopleRequest;
use Nowo\ProviderContracts\People\PersonField;
use Nowo\ProviderContracts\ProviderContext;
use Nowo\ProviderContracts\Scope\Scope;
use Nowo\ProviderContracts\Scope\ScopeChoiceRequest;
use Nowo\ProviderContracts\Scope\ScopeListRequest;
use Nowo\ProviderContracts\Scope\ScopeNamesRequest;
use Nowo\ProviderContracts\Scope\ScopeRef;
use Nowo\ProviderContracts\Scope\TenantRequest;
use Nowo\ProviderContracts\Value\ValueRequest;
use PDO;
use PHPUnit\Framework\TestCase;
use stdClass;

use function array_map;
use function gc_collect_cycles;
use function memory_get_usage;

/**
 * The example of docs/USAGE.md: one host class behind every contract, against a real database, and the same object for
 * two people in turn (worker mode).
 */
final class HostProvidersTest extends TestCase
{
    private const PURPOSE = 'task_board.create_board';

    private PDO $db;

    /** What the session and the URL hold now; the host class reads them on every call. */
    private stdClass $request;

    private HostProviders $host;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->exec(<<<'SQL'
            CREATE TABLE person (id TEXT, name TEXT, avatar TEXT, email TEXT, active TEXT);
            CREATE TABLE organization (id TEXT, name TEXT, plan TEXT);
            CREATE TABLE member (organization_id TEXT, person_id TEXT, role TEXT);
            CREATE TABLE board (id TEXT, scope TEXT);
            CREATE TABLE setting (name TEXT, scope TEXT, value TEXT);
            INSERT INTO person VALUES ('1', 'Ana', '/a/1', 'ana@example.org', 'yes'), ('2', 'Bob', NULL, 'bob@example.org', 'yes'), ('3', 'Eve', NULL, 'eve@example.org', 'no'), ('4', 'Zoe', NULL, 'zoe@example.org', 'yes');
            INSERT INTO organization VALUES ('10', 'Acme', 'business'), ('20', 'Bolt', 'free');
            INSERT INTO member VALUES ('10', '1', 'editor'), ('20', '1', 'reader'), ('20', '2', 'editor'), ('10', '3', 'editor');
            INSERT INTO board VALUES ('7', 'organization:10'), ('8', 'organization:20');
            INSERT INTO setting VALUES ('task_board.trash.days', '', '30'), ('task_board.trash.days', 'organization:10', '90'), ('task_board.hint', '', NULL);
            SQL);

        $request       = new stdClass();
        $request->user = new User('1');
        $request->page = '10';

        $this->request = $request;
        $this->host    = new HostProviders($this->db, static fn (): ?User => $request->user, static fn (): ?string => $request->page);
    }

    public function testWhoAndWhere(): void
    {
        self::assertSame('1', $this->host->actingActor(new ActorRequest('task_board'))?->id);
        self::assertSame('organization:10', $this->host->tenantScopeFor(new TenantRequest('crm'))?->key());
        self::assertSame('3', $this->host->actorOf(new ActorMappingRequest(new User('3', false)))?->id);
        self::assertNull($this->host->actorOf(new ActorMappingRequest(new stdClass())));

        // A person who left keeps a reference and may do nothing.
        $this->request->user = new User('3', false);
        self::assertNull($this->host->actingActor(new ActorRequest('task_board')));
        self::assertFalse((new AccessGate($this->host))->isGranted(new AccessRequest('task_board.board.view', new ActorRef('3'), new ScopeRef('organization', '10'))));
        self::assertFalse((new AccessGate($this->host))->isGranted(new AccessRequest('task_board.board.view', new ActorRef('3'), new ScopeRef('personal', '3'))));

        $this->request->user = null;
        $this->request->page = null;

        self::assertNull($this->host->actingActor(new ActorRequest('task_board')));
        self::assertNull($this->host->tenantScopeFor(new TenantRequest('crm')));
    }

    public function testScopes(): void
    {
        $context = new ProviderContext($this->host->actingActor(new ActorRequest('task_board')));

        self::assertSame(['personal:1', 'organization:10'], $this->keys($this->host->availableScopes(new ScopeListRequest(self::PURPOSE, $context))));
        self::assertSame([], $this->host->availableScopes(new ScopeListRequest('other.purpose', $context)));

        // Ana only reads organization 20, and 99 does not exist: same answer.
        self::assertSame('organization:10', $this->host->resolveScope(new ScopeChoiceRequest(self::PURPOSE, new ScopeRef('organization', '10'), $context))?->scope?->key());
        $this->assertRefused(new ScopeRef('organization', '20'), $context);
        $this->assertRefused(new ScopeRef('organization', '99'), $context);
        $this->assertRefused(new ScopeRef('personal', '2'), $context);

        self::assertNull($this->host->resolveScope(new ScopeChoiceRequest(self::PURPOSE, new ScopeRef('project', '1'), $context)));

        self::assertNull($this->host->resolveScope(new ScopeChoiceRequest('other.purpose', new ScopeRef('organization', '10'), $context)));

        $names = $this->host->describeScopes(new ScopeNamesRequest([new ScopeRef('organization', '20'), new ScopeRef('organization', '99'), new ScopeRef('personal', '1')], $context));
        self::assertSame(['organization:20'], $this->keys($names));
        self::assertSame([], $this->host->describeScopes(new ScopeNamesRequest([new ScopeRef('organization', '20')])));
    }

    public function testAccess(): void
    {
        $gate = new AccessGate($this->host);
        $ana  = new ActorRef('1');
        $acme = new ScopeRef('organization', '10');
        $bolt = new ScopeRef('organization', '20');

        self::assertTrue($gate->isGranted(new AccessRequest('task_board.board.create', $ana, $acme)));
        self::assertFalse($gate->isGranted(new AccessRequest('task_board.board.create', $ana, $bolt)));
        self::assertTrue($gate->isGranted(new AccessRequest('task_board.board.view', $ana, $bolt)));
        self::assertTrue($gate->isGranted(new AccessRequest('task_board.board.edit', $ana, new ScopeRef('personal', '1'))));
        self::assertFalse($gate->isGranted(new AccessRequest('task_board.board.edit', $ana, new ScopeRef('personal', '2'))));
        self::assertFalse($gate->isGranted(new AccessRequest('task_board.board.edit', $ana, new ScopeRef('project', '10'))));
        self::assertFalse($gate->isGranted(new AccessRequest('task_board.board.view', null, $acme)));
        self::assertFalse($gate->isGranted(new AccessRequest('unknown.action', $ana, $acme)));

        // Template 5 of organization 10, on a board of the same organization and of another one.
        $use = static fn (string $name, string $board): AccessRequest => new AccessRequest('task_board.template.use', $ana, $acme, new SubjectRef('template', '5'), [$name => new SubjectRef('board', $board)]);
        self::assertTrue($gate->isGranted($use('board', '7')));
        self::assertFalse($gate->isGranted($use('board', '8')));
        self::assertFalse($gate->isGranted($use('target', '7')));
        self::assertFalse($gate->isGranted(new AccessRequest('task_board.template.use', $ana, $acme, new SubjectRef('template', '5'))));
        self::assertFalse($gate->isGranted(new AccessRequest('task_board.template.use', $ana, $acme, null, ['board' => new SubjectRef('task', '7')])));
        self::assertFalse($gate->isGranted(new AccessRequest('task_board.board.edit', $ana, $acme, null, ['board' => new SubjectRef('board', '7')])));

        $boards = [new SubjectRef('board', '7'), new SubjectRef('board', '8')];
        self::assertCount(2, $gate->grantedAmong(new AccessRequest('task_board.board.view', $ana, $bolt), $boards));
        self::assertSame([], $gate->grantedAmong(new AccessRequest('task_board.board.edit', $ana, $bolt), $boards));
        self::assertSame([], $gate->grantedAmong(new AccessRequest('unknown.action', $ana, $bolt), $boards));
    }

    public function testFeaturesPeopleAndValues(): void
    {
        self::assertTrue($this->host->decideFeature(new FeatureRequest('crm', new ScopeRef('organization', '10'))));
        self::assertFalse($this->host->decideFeature(new FeatureRequest('crm', new ScopeRef('organization', '20'))));
        self::assertNull($this->host->decideFeature(new FeatureRequest('dns')));

        $actors = [new ActorRef('1'), new ActorRef('2'), new ActorRef('4'), new ActorRef('99')];
        $people = People::ask($this->host, new PeopleRequest($actors, internal: true));
        self::assertSame(['Ana', 'Bob', 'Zoe', null], array_map(static fn (ActorRef $actor): ?string => $people->of($actor)?->name, $actors));
        self::assertNull($people->of($actors[0])?->email);
        self::assertSame('ana@example.org', People::ask($this->host, new PeopleRequest($actors, [PersonField::Email], internal: true))->of($actors[0])?->email);
        // Bob shares an organization with Ana; Zoe is a stranger to both; nobody else gets anything.
        $everything = [PersonField::Name, PersonField::Email];
        foreach (['1' => ['Ana', 'Bob', null, null], '4' => [null, null, 'Zoe', null], '' => [null, null, null, null]] as $viewer => $names) {
            $request = new PeopleRequest($actors, $everything, viewer: ActorRef::tryFrom((string) $viewer));
            $seen    = People::ask($this->host, $request);
            self::assertSame($names, array_map(static fn (ActorRef $actor): ?string => $seen->of($actor)?->name, $actors));
            self::assertSame($names, array_map(static fn (ActorRef $actor): ?string => ['ana@example.org' => 'Ana', 'bob@example.org' => 'Bob', 'zoe@example.org' => 'Zoe'][$seen->of($actor)->email ?? ''] ?? null, $actors));

            // Hidden is an answer: a later directory cannot show them. Only the unknown person stays open.
            self::assertSame(['99'], array_map(static fn (ActorRef $actor): string => $actor->id, $seen->missing));
        }
        self::assertSame([], $this->host->describePeople(new PeopleRequest([])));

        $own = $this->host->findValue(new ValueRequest('task_board', 'trash.days', new ScopeRef('organization', '10')));
        self::assertSame(['90', 'organization:10'], [$own?->reveal(), $own?->scope?->key()]);
        $inherited = $this->host->findValue(new ValueRequest('task_board', 'trash.days', new ScopeRef('organization', '20')));
        self::assertSame(['30', null], [$inherited?->reveal(), $inherited?->scope?->key()]);
        $empty = $this->host->findValue(new ValueRequest('task_board', 'hint'));
        self::assertNotNull($empty);
        self::assertNull($empty->reveal());
        self::assertNull($this->host->findValue(new ValueRequest('task_board', 'unknown')));
    }

    public function testTheSameObjectServesTwoPeopleInTurn(): void
    {
        $gate   = new AccessGate($this->host);
        $before = 0;

        for ($i = 0; $i < 2_000; ++$i) {
            $id                  = $i % 2 === 0 ? '1' : '2';
            $this->request->user = new User($id);
            $context             = new ProviderContext($this->host->actingActor(new ActorRequest('task_board')));

            self::assertSame(
                $id === '1' ? ['personal:1', 'organization:10'] : ['personal:2', 'organization:20'],
                $this->keys($this->host->availableScopes(new ScopeListRequest(self::PURPOSE, $context))),
            );
            self::assertSame($id === '2', $gate->isGranted(new AccessRequest('task_board.board.edit', $context->actor, new ScopeRef('organization', '20'))));

            if ($i === 100) {
                gc_collect_cycles();
                $before = memory_get_usage();
            }
        }

        gc_collect_cycles();
        self::assertLessThan(1_048_576, memory_get_usage() - $before);
    }

    private function assertRefused(ScopeRef $requested, ProviderContext $context): void
    {
        $decision = $this->host->resolveScope(new ScopeChoiceRequest(self::PURPOSE, $requested, $context));

        self::assertNotNull($decision);
        self::assertNull($decision->scope);
    }

    /**
     * @param list<Scope> $scopes
     *
     * @return list<string>
     */
    private function keys(array $scopes): array
    {
        return array_map(static fn (Scope $scope): string => $scope->ref->key(), $scopes);
    }
}
