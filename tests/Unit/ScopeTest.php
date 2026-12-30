<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Actor\ActorRequest;
use Nowo\ProviderContracts\Actor\FixedActorProvider;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\ProviderContext;
use Nowo\ProviderContracts\Scope\ChainScopeProvider;
use Nowo\ProviderContracts\Scope\PersonalScopeProvider;
use Nowo\ProviderContracts\Scope\Scope;
use Nowo\ProviderContracts\Scope\ScopeChoiceRequest;
use Nowo\ProviderContracts\Scope\ScopeDecision;
use Nowo\ProviderContracts\Scope\ScopeGate;
use Nowo\ProviderContracts\Scope\ScopeListRequest;
use Nowo\ProviderContracts\Scope\ScopeProviderInterface;
use Nowo\ProviderContracts\Scope\ScopeRef;
use Nowo\ProviderContracts\Scope\SingleTenantProvider;
use Nowo\ProviderContracts\Scope\TenantRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function array_map;
use function serialize;
use function str_repeat;

final class ScopeTest extends TestCase
{
    private const PURPOSE = 'task_board.create_board';

    public function testThePersonalScopeBelongsToTheSignedInPerson(): void
    {
        $provider = new PersonalScopeProvider('Personal', icon: 'user', description: 'Only you');
        $ana      = new ProviderContext(new ActorRef('ana'));

        $scopes = $provider->availableScopes(new ScopeListRequest(self::PURPOSE, $ana));

        self::assertCount(1, $scopes);
        self::assertSame('personal:ana', $scopes[0]->ref->key());
        self::assertSame(['Personal', null, 'user', 'Only you'], [$scopes[0]->label, $scopes[0]->group, $scopes[0]->icon, $scopes[0]->description]);
        self::assertSame('personal:ana', $provider->resolveScope(new ScopeChoiceRequest(self::PURPOSE, new ScopeRef('personal', 'ana'), $ana))?->scope?->key());
    }

    public function testNobodyTakesThePersonalScopeOfAnother(): void
    {
        $provider = new PersonalScopeProvider('Personal');
        $ana      = new ProviderContext(new ActorRef('ana'));

        foreach (['bob', 'Ana'] as $id) {
            $this->assertRefused($provider->resolveScope(new ScopeChoiceRequest(self::PURPOSE, new ScopeRef('personal', $id), $ana)));
        }

        // Another type is not its business, which is not the same as a refusal.
        self::assertNull($provider->resolveScope(new ScopeChoiceRequest(self::PURPOSE, new ScopeRef('organization', 'ana'), $ana)));
    }

    public function testAnAnonymousVisitorHasNoScope(): void
    {
        $provider = new PersonalScopeProvider('Personal');

        self::assertSame([], $provider->availableScopes(new ScopeListRequest(self::PURPOSE)));
        $this->assertRefused($provider->resolveScope(new ScopeChoiceRequest(self::PURPOSE, new ScopeRef('personal', 'ana'))));
    }

    public function testThePersonalTypeIsChecked(): void
    {
        $this->expectException(InvalidProviderArgument::class);

        new PersonalScopeProvider('Personal', 'Not a type');
    }

    public function testAChainJoinsTheListsWithoutRepeats(): void
    {
        $chain = new ChainScopeProvider(
            new PersonalScopeProvider('Mine'),
            new PersonalScopeProvider('Again'),
            new PersonalScopeProvider('Team', 'team'),
        );

        $scopes = $chain->availableScopes(new ScopeListRequest(self::PURPOSE, new ProviderContext(new ActorRef('7'))));

        self::assertSame(['Mine', 'Team'], array_map(static fn (Scope $scope): string => $scope->label, $scopes));
    }

    public function testAChainAsksTheNextOneOnlyForAnotherType(): void
    {
        $chain   = new ChainScopeProvider(new PersonalScopeProvider('Mine'), new PersonalScopeProvider('Team', 'team'));
        $context = new ProviderContext(new ActorRef('7'));

        self::assertSame('team:7', $chain->resolveScope(new ScopeChoiceRequest(self::PURPOSE, new ScopeRef('team', '7'), $context))?->scope?->key());
        $this->assertRefused($chain->resolveScope(new ScopeChoiceRequest(self::PURPOSE, new ScopeRef('team', '8'), $context)));
        self::assertNull($chain->resolveScope(new ScopeChoiceRequest(self::PURPOSE, new ScopeRef('project', '7'), $context)));
        self::assertNull((new ChainScopeProvider())->resolveScope(new ScopeChoiceRequest(self::PURPOSE, new ScopeRef('team', '7'), $context)));
    }

    public function testARefusalEndsTheChain(): void
    {
        $lax = new class implements ScopeProviderInterface {
            public function availableScopes(ScopeListRequest $request): array
            {
                return [];
            }

            public function resolveScope(ScopeChoiceRequest $request): ScopeDecision
            {
                return ScopeDecision::accept($request->requested);
            }
        };
        $choice = new ScopeChoiceRequest(self::PURPOSE, new ScopeRef('personal', '8'), new ProviderContext(new ActorRef('7')));

        $this->assertRefused((new ChainScopeProvider(new PersonalScopeProvider('Mine'), $lax))->resolveScope($choice));
        self::assertSame('personal:8', (new ChainScopeProvider($lax))->resolveScope($choice)?->scope?->key());
    }

    public function testAFailureInAChainIsNotAnAnswer(): void
    {
        $broken = new class implements ScopeProviderInterface {
            public function availableScopes(ScopeListRequest $request): array
            {
                throw new RuntimeException('down');
            }

            public function resolveScope(ScopeChoiceRequest $request): ?ScopeDecision
            {
                throw new RuntimeException('down');
            }
        };

        $this->expectException(RuntimeException::class);

        (new ChainScopeProvider($broken, new PersonalScopeProvider('Mine')))
            ->resolveScope(new ScopeChoiceRequest(self::PURPOSE, new ScopeRef('personal', '7'), new ProviderContext(new ActorRef('7'))));
    }

    public function testASingleTenantIsTheSameForEveryPurpose(): void
    {
        self::assertSame('tenant:default', (new SingleTenantProvider())->tenantScopeFor(new TenantRequest('crm'))->key());
        self::assertSame('organization:1', (new SingleTenantProvider(new ScopeRef('organization', '1')))->tenantScopeFor(new TenantRequest('dns'))->key());
    }

    public function testAFixedActor(): void
    {
        self::assertNull((new FixedActorProvider())->actingActor(new ActorRequest('task_board')));
        self::assertSame('ana', (new FixedActorProvider(new ActorRef('ana')))->actingActor(new ActorRequest('task_board'))?->id);
    }

    public function testTheContextCarriesUntrustedParameters(): void
    {
        $context = new ProviderContext(null, new ScopeRef('project', '1'), ['client' => '9', 'draft' => false, 'none' => null]);

        self::assertSame('9', $context->parameter('client'));
        self::assertFalse($context->parameter('draft'));
        self::assertNull($context->parameter('none'));
        self::assertNull($context->parameter('absent'));
        self::assertSame('project:1', $context->current?->key());
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function badParameters(): iterable
    {
        yield 'nested array' => [['client' => ['1', '2']]];
        yield 'object' => [['client' => new ActorRef('1')]];
        yield 'no name' => [['value']];
        yield 'empty name' => [['' => 'value']];
        yield 'long name' => [[str_repeat('a', 65) => 'value']];
        yield 'line feed in the name' => [["client\n" => 'value']];
    }

    /**
     * @param array<mixed> $parameters
     */
    #[DataProvider('badParameters')]
    public function testMalformedParametersAreRefused(array $parameters): void
    {
        self::assertNull(ProviderContext::tryFrom(null, null, $parameters));

        $this->expectException(InvalidProviderArgument::class);

        /* @phpstan-ignore argument.type (the point of the test: what a form can really send) */
        new ProviderContext(null, null, $parameters);
    }

    public function testAFormBecomesAContext(): void
    {
        $context = ProviderContext::tryFrom(new ActorRef('ana'), new ScopeRef('project', '1'), ['client' => '9']);

        self::assertSame(['ana', 'project:1', '9'], [$context?->actor?->id, $context?->current?->key(), $context?->parameter('client')]);
    }

    /**
     * @return iterable<string, array{callable(string): object}>
     */
    public static function purposes(): iterable
    {
        yield 'actor' => [static fn (string $purpose): object => new ActorRequest($purpose)];
        yield 'tenant' => [static fn (string $purpose): object => new TenantRequest($purpose)];
        yield 'list' => [static fn (string $purpose): object => new ScopeListRequest($purpose)];
        yield 'choice' => [static fn (string $purpose): object => new ScopeChoiceRequest($purpose, new ScopeRef('team', '7'))];
    }

    /**
     * @param callable(string): object $request
     */
    #[DataProvider('purposes')]
    public function testAPurposeIsChecked(callable $request): void
    {
        self::assertStringContainsString('create_board', serialize($request('task_board.create_board')));

        $this->expectException(InvalidProviderArgument::class);
        $this->expectExceptionMessage('A purpose must be');

        $request("task_board\0");
    }

    private function assertRefused(?ScopeDecision $decision): void
    {
        self::assertNotNull($decision);
        self::assertNull($decision->scope);
    }

    public function testTheGateGivesTheScopeOrNull(): void
    {
        $gate = new ScopeGate(new PersonalScopeProvider('Mine'), new PersonalScopeProvider('Team', 'team'));
        $ask  = static fn (string $key): ?string => $gate->chosenScope(new ScopeChoiceRequest('any.purpose', ScopeRef::fromKey($key), new ProviderContext(new ActorRef('7'))))?->key();

        self::assertSame('personal:7', $ask('personal:7'));
        self::assertSame('team:7', $ask('team:7'));
        self::assertNull($ask('personal:8'));
        self::assertNull($ask('project:7'));
        self::assertNull((new ScopeGate())->chosenScope(new ScopeChoiceRequest(self::PURPOSE, new ScopeRef('personal', '7'))));
    }
}
