<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use ArrayObject;
use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Feature\BatchFeatureGateInterface;
use Nowo\ProviderContracts\Feature\BatchFeatureRequest;
use Nowo\ProviderContracts\Feature\ChainFeatureGate;
use Nowo\ProviderContracts\Feature\FeatureGateInterface;
use Nowo\ProviderContracts\Feature\FeatureRequest;
use Nowo\ProviderContracts\Feature\FixedFeatureGate;
use Nowo\ProviderContracts\Scope\ScopeRef;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FeatureTest extends TestCase
{
    public function testAFixedGateKeepsItsAnswers(): void
    {
        $on       = true;
        $features = ['crm' => &$on];
        $gate     = new FixedFeatureGate($features);

        // The element is a PHP reference, so without a copy this changes the gate too.
        $features['crm'] = false;

        self::assertSame(['crm' => false], $features);
        self::assertTrue($gate->decideFeature(new FeatureRequest('crm')));
    }

    public function testAFixedGateSaysOnOffOrNotKnown(): void
    {
        $gate = new FixedFeatureGate(['crm' => true, 'dns' => false]);

        self::assertTrue($gate->decideFeature(new FeatureRequest('crm', new ScopeRef('organization', '1'), new ActorRef('ana'))));
        self::assertFalse($gate->decideFeature(new FeatureRequest('dns')));
        self::assertNull($gate->decideFeature(new FeatureRequest('wiki')));
    }

    public function testTheFirstGateThatKnowsAnswers(): void
    {
        $gate = new ChainFeatureGate(new FixedFeatureGate(['crm' => false]), new FixedFeatureGate(['crm' => true, 'dns' => true]));

        self::assertFalse($gate->decideFeature(new FeatureRequest('crm')));
        self::assertTrue($gate->decideFeature(new FeatureRequest('dns')));
        self::assertNull($gate->decideFeature(new FeatureRequest('wiki')));
        self::assertNull((new ChainFeatureGate())->decideFeature(new FeatureRequest('crm')));
    }

    public function testAFailedGateIsNotAskedAround(): void
    {
        $broken = new class implements FeatureGateInterface {
            public function decideFeature(FeatureRequest $request): ?bool
            {
                throw new RuntimeException('down');
            }
        };

        $this->expectException(RuntimeException::class);

        (new ChainFeatureGate($broken, new FixedFeatureGate(['crm' => true])))->decideFeature(new FeatureRequest('crm'));
    }

    public function testAMalformedFeatureIsRefused(): void
    {
        $this->expectException(InvalidProviderArgument::class);
        $this->expectExceptionMessage('A feature must be');

        new FeatureRequest('CRM');
    }

    public function testManyFeaturesAtOnce(): void
    {
        /** @var ArrayObject<int, list<string>> $calls */
        $calls = new ArrayObject();
        $batch = new class($calls) implements BatchFeatureGateInterface {
            /**
             * @param ArrayObject<int, list<string>> $calls
             */
            public function __construct(private readonly ArrayObject $calls)
            {
            }

            public function decideFeature(FeatureRequest $request): ?bool
            {
                throw new RuntimeException('Ask for all of them.');
            }

            public function decideFeatures(BatchFeatureRequest $request): array
            {
                $this->calls[] = $request->features;

                /* @phpstan-ignore return.type (a careless host application) */
                return ['dns' => true, 'wiki' => 'on', 'mail' => 0, 'other' => true];
            }
        };
        $chain = new ChainFeatureGate(new FixedFeatureGate(['crm' => false]), $batch, new FixedFeatureGate(['crm' => true, 'wiki' => true, 'mail' => true, 'chat' => true]));

        self::assertSame(
            ['crm' => false, 'dns' => true, 'wiki' => false, 'mail' => false, 'chat' => true],
            $chain->decideFeatures(new BatchFeatureRequest(['crm', 'dns', 'wiki', 'mail', 'chat', 'none'])),
        );
        self::assertSame([['dns', 'wiki', 'mail', 'chat', 'none']], $calls->getArrayCopy());
        self::assertSame(['crm' => false], $chain->decideFeatures(new BatchFeatureRequest(['crm'])));
        self::assertCount(1, $calls);
    }

    public function testManyFeaturesKeepScopeAndActor(): void
    {
        $scope = new ScopeRef('organization', '1');
        $actor = new ActorRef('ana');

        self::assertEquals([new FeatureRequest('crm', $scope, $actor)], (new BatchFeatureRequest(['crm'], $scope, $actor))->single());

        $this->expectException(InvalidProviderArgument::class);

        new BatchFeatureRequest(['crm', 'CRM']);
    }
}
