<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Feature\ChainFeatureGate;
use Nowo\ProviderContracts\Feature\FeatureGateInterface;
use Nowo\ProviderContracts\Feature\FeatureRequest;
use Nowo\ProviderContracts\Feature\FixedFeatureGate;
use Nowo\ProviderContracts\Scope\ScopeRef;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FeatureTest extends TestCase
{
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
}
