<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Actor\FixedActorProvider;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\ProviderContext;
use Nowo\ProviderContracts\Scope\ChainScopeProvider;
use Nowo\ProviderContracts\Scope\PersonalScopeProvider;
use Nowo\ProviderContracts\Scope\Scope;
use Nowo\ProviderContracts\Scope\ScopeProviderInterface;
use Nowo\ProviderContracts\Scope\ScopeRef;
use Nowo\ProviderContracts\Scope\SingleTenantProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function array_map;
use function str_repeat;

final class ScopeTest extends TestCase
{
    private const PURPOSE = 'task_board.create_board';

    public function testThePersonalScopeBelongsToTheSignedInPerson(): void
    {
        $provider = new PersonalScopeProvider('Personal', icon: 'user', description: 'Only you');
        $ana      = new ProviderContext(new ActorRef('ana'));

        $scopes = $provider->availableScopes($ana, self::PURPOSE);

        self::assertCount(1, $scopes);
        self::assertSame('personal:ana', $scopes[0]->ref->key());
        self::assertSame(['Personal', null, 'user', 'Only you'], [$scopes[0]->label, $scopes[0]->group, $scopes[0]->icon, $scopes[0]->description]);
        self::assertSame('personal:ana', $provider->resolveScope($ana, self::PURPOSE, new ScopeRef('personal', 'ana'))?->key());
    }

    public function testNobodyTakesThePersonalScopeOfAnother(): void
    {
        $provider = new PersonalScopeProvider('Personal');
        $ana      = new ProviderContext(new ActorRef('ana'));

        self::assertNull($provider->resolveScope($ana, self::PURPOSE, new ScopeRef('personal', 'bob')));
        self::assertNull($provider->resolveScope($ana, self::PURPOSE, new ScopeRef('personal', 'Ana')));
        self::assertNull($provider->resolveScope($ana, self::PURPOSE, new ScopeRef('organization', 'ana')));
    }

    public function testAnAnonymousVisitorHasNoScope(): void
    {
        $provider = new PersonalScopeProvider('Personal');

        self::assertSame([], $provider->availableScopes(new ProviderContext(), self::PURPOSE));
        self::assertNull($provider->resolveScope(new ProviderContext(), self::PURPOSE, new ScopeRef('personal', 'ana')));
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

        $scopes = $chain->availableScopes(new ProviderContext(new ActorRef('7')), self::PURPOSE);

        self::assertSame(['Mine', 'Team'], array_map(static fn (Scope $scope): string => $scope->label, $scopes));
    }

    public function testAChainAsksTheNextOneAfterARefusal(): void
    {
        $chain   = new ChainScopeProvider(new PersonalScopeProvider('Mine'), new PersonalScopeProvider('Team', 'team'));
        $context = new ProviderContext(new ActorRef('7'));

        self::assertSame('team:7', $chain->resolveScope($context, self::PURPOSE, new ScopeRef('team', '7'))?->key());
        self::assertNull($chain->resolveScope($context, self::PURPOSE, new ScopeRef('team', '8')));
        self::assertNull((new ChainScopeProvider())->resolveScope($context, self::PURPOSE, new ScopeRef('team', '7')));
    }

    public function testAFailureInAChainIsNotAnAnswer(): void
    {
        $broken = new class implements ScopeProviderInterface {
            public function availableScopes(ProviderContext $context, string $purpose): array
            {
                throw new RuntimeException('down');
            }

            public function resolveScope(ProviderContext $context, string $purpose, ScopeRef $requested): ?ScopeRef
            {
                throw new RuntimeException('down');
            }
        };

        $this->expectException(RuntimeException::class);

        (new ChainScopeProvider($broken, new PersonalScopeProvider('Mine')))
            ->resolveScope(new ProviderContext(new ActorRef('7')), self::PURPOSE, new ScopeRef('personal', '7'));
    }

    public function testASingleTenantIsTheSameForEveryPurpose(): void
    {
        self::assertSame('tenant:default', (new SingleTenantProvider())->tenantScopeFor('crm')->key());
        self::assertSame('organization:1', (new SingleTenantProvider(new ScopeRef('organization', '1')))->tenantScopeFor('dns')->key());
    }

    public function testAFixedActor(): void
    {
        self::assertNull((new FixedActorProvider())->actingActor());
        self::assertSame('ana', (new FixedActorProvider(new ActorRef('ana')))->actingActor()?->id);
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
        $this->expectException(InvalidProviderArgument::class);

        /* @phpstan-ignore argument.type (the point of the test: what a form can really send) */
        new ProviderContext(null, null, $parameters);
    }
}
