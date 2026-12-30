<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use App\Provider\HostProviders;
use App\Provider\User;
use Nowo\ProviderContracts\Access\AccessGate;
use Nowo\ProviderContracts\Access\AccessRequest;
use Nowo\ProviderContracts\Access\SubjectRef;
use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Feature\FeatureRequest;
use Nowo\ProviderContracts\People\People;
use Nowo\ProviderContracts\People\PeopleRequest;
use Nowo\ProviderContracts\People\PersonField;
use Nowo\ProviderContracts\ProviderContext;
use Nowo\ProviderContracts\Scope\Scope;
use Nowo\ProviderContracts\Scope\ScopeRef;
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
            CREATE TABLE person (id TEXT, name TEXT, avatar TEXT, email TEXT);
            CREATE TABLE organization (id TEXT, name TEXT, plan TEXT);
            CREATE TABLE member (organization_id TEXT, person_id TEXT, role TEXT);
            CREATE TABLE setting (name TEXT, scope TEXT, value TEXT);
            INSERT INTO person VALUES ('1', 'Ana', '/a/1', 'ana@example.org'), ('2', 'Bob', NULL, 'bob@example.org');
            INSERT INTO organization VALUES ('10', 'Acme', 'business'), ('20', 'Bolt', 'free');
            INSERT INTO member VALUES ('10', '1', 'editor'), ('20', '1', 'reader'), ('20', '2', 'editor');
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
        self::assertSame('1', $this->host->actingActor()?->id);
        self::assertSame('organization:10', $this->host->tenantScopeFor('crm')?->key());
        self::assertNull($this->host->actorOf(new User('3', false)));
        self::assertNull($this->host->actorOf(new stdClass()));

        $this->request->user = null;
        $this->request->page = null;

        self::assertNull($this->host->actingActor());
        self::assertNull($this->host->tenantScopeFor('crm'));
    }

    public function testScopes(): void
    {
        $context = new ProviderContext($this->host->actingActor());

        self::assertSame(['personal:1', 'organization:10'], $this->keys($this->host->availableScopes($context, self::PURPOSE)));
        self::assertSame([], $this->host->availableScopes($context, 'other.purpose'));

        // Ana only reads organization 20, and 99 does not exist: same answer.
        self::assertSame('organization:10', $this->host->resolveScope($context, self::PURPOSE, new ScopeRef('organization', '10'))?->key());
        self::assertNull($this->host->resolveScope($context, self::PURPOSE, new ScopeRef('organization', '20')));
        self::assertNull($this->host->resolveScope($context, self::PURPOSE, new ScopeRef('organization', '99')));
        self::assertNull($this->host->resolveScope($context, self::PURPOSE, new ScopeRef('personal', '2')));

        $names = $this->host->describeScopes($context, [new ScopeRef('organization', '20'), new ScopeRef('organization', '99'), new ScopeRef('personal', '1')]);
        self::assertSame(['organization:20'], $this->keys($names));
        self::assertSame([], $this->host->describeScopes(new ProviderContext(), [new ScopeRef('organization', '20')]));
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

        $actors = [new ActorRef('1'), new ActorRef('2'), new ActorRef('3')];
        $people = People::ask($this->host, new PeopleRequest($actors));
        self::assertSame(['Ana', 'Bob', null], array_map(static fn (ActorRef $actor): ?string => $people->of($actor)?->name, $actors));
        self::assertNull($people->of($actors[0])?->email);
        self::assertSame('ana@example.org', People::ask($this->host, new PeopleRequest($actors, [PersonField::Email]))->of($actors[0])?->email);
        self::assertSame([], $this->host->describePeople(new PeopleRequest([])));

        $own = $this->host->findValue(new ValueRequest('task_board', 'trash.days', new ScopeRef('organization', '10')));
        self::assertSame(['90', 'organization:10'], [$own?->value(), $own?->scope?->key()]);
        $inherited = $this->host->findValue(new ValueRequest('task_board', 'trash.days', new ScopeRef('organization', '20')));
        self::assertSame(['30', null], [$inherited?->value(), $inherited?->scope?->key()]);
        $empty = $this->host->findValue(new ValueRequest('task_board', 'hint'));
        self::assertNotNull($empty);
        self::assertNull($empty->value());
        self::assertNull($this->host->findValue(new ValueRequest('task_board', 'unknown')));
    }

    public function testTheSameObjectServesTwoPeopleInTurn(): void
    {
        $gate   = new AccessGate($this->host);
        $before = 0;

        for ($i = 0; $i < 2_000; ++$i) {
            $id                  = $i % 2 === 0 ? '1' : '2';
            $this->request->user = new User($id);
            $context             = new ProviderContext($this->host->actingActor());

            self::assertSame(
                $id === '1' ? ['personal:1', 'organization:10'] : ['personal:2', 'organization:20'],
                $this->keys($this->host->availableScopes($context, self::PURPOSE)),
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
