<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use LogicException;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Scope\ScopeRef;
use Nowo\ProviderContracts\Value\ArrayValueProvider;
use Nowo\ProviderContracts\Value\ChainValueProvider;
use Nowo\ProviderContracts\Value\ProvidedValue;
use Nowo\ProviderContracts\Value\ValueProviderInterface;
use Nowo\ProviderContracts\Value\ValueRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;
use TypeError;

use function ini_get;
use function ini_set;
use function json_encode;
use function ob_get_clean;
use function ob_start;
use function print_r;
use function serialize;
use function str_repeat;
use function unserialize;
use function var_dump;
use function var_export;

final class ValueTest extends TestCase
{
    private const SECRET = 'sk-live-0123456789';

    public function testNotKnownIsNotTheSameAsNull(): void
    {
        $provider = new ArrayValueProvider(['chat.limit' => null, 'chat.on' => false, 'chat.zero' => 0]);

        $known = $provider->findValue(new ValueRequest('chat', 'limit'));
        self::assertInstanceOf(ProvidedValue::class, $known);
        self::assertNull($known->value());
        self::assertNull($provider->findValue(new ValueRequest('chat', 'other')));
        self::assertFalse($provider->findValue(new ValueRequest('chat', 'on'))?->value());
        self::assertSame(0, $provider->findValue(new ValueRequest('chat', 'zero'))?->value());
    }

    public function testTheAnswerSaysWhereItWasFound(): void
    {
        $scope = new ScopeRef('organization', '1');

        self::assertNull((new ArrayValueProvider(['chat.limit' => 5]))->findValue(new ValueRequest('chat', 'limit', $scope))?->scope);
        self::assertSame('organization:1', (new ProvidedValue(5, $scope))->scope?->key());
    }

    public function testTheFirstProviderThatKnowsAnswersEvenWithNull(): void
    {
        $chain = new ChainValueProvider(
            new ArrayValueProvider(['chat.a' => null]),
            new ArrayValueProvider(['chat.a' => 1, 'chat.b' => 2]),
        );

        $a = $chain->findValue(new ValueRequest('chat', 'a'));
        self::assertInstanceOf(ProvidedValue::class, $a);
        self::assertNull($a->value());
        self::assertSame(2, $chain->findValue(new ValueRequest('chat', 'b'))?->value());
        self::assertNull($chain->findValue(new ValueRequest('chat', 'c')));
    }

    public function testAFailedProviderIsNotSkipped(): void
    {
        $broken = new class implements ValueProviderInterface {
            public function findValue(ValueRequest $request): ?ProvidedValue
            {
                throw new RuntimeException('down');
            }
        };

        $this->expectException(RuntimeException::class);

        (new ChainValueProvider($broken, new ArrayValueProvider(['chat.a' => 1])))->findValue(new ValueRequest('chat', 'a'));
    }

    public function testAValueIsNeverShown(): void
    {
        $value    = new ProvidedValue(self::SECRET, new ScopeRef('organization', '1'));
        $provider = new ArrayValueProvider(['chat.key' => self::SECRET]);

        foreach ([$value, $provider, new ChainValueProvider($provider)] as $object) {
            ob_start();
            var_dump($object, (array) $object);
            $output = ob_get_clean() . var_export($object, true) . print_r($object, true) . json_encode($object);

            self::assertStringNotContainsString(self::SECRET, $output);
        }

        self::assertSame(self::SECRET, $value->value());
        self::assertSame(['value' => '(hidden)', 'scope' => 'organization:1'], $value->__debugInfo());
    }

    public function testAValueIsNotInAStackTrace(): void
    {
        $before = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            /* @phpstan-ignore argument.type (a careless host application) */
            new ArrayValueProvider(['chat.key' => self::SECRET, 'chat.keys' => [self::SECRET]]);
            self::fail('A list is not a value.');
        } catch (TypeError $e) {
            $this->assertNotLeaked($e);
        } finally {
            ini_set('zend.exception_ignore_args', (string) $before);
        }
    }

    public function testAValueCannotBeSerialised(): void
    {
        try {
            serialize(new ProvidedValue(self::SECRET));
            self::fail('It must not be serialised.');
        } catch (LogicException $e) {
            $this->assertNotLeaked($e);
        }

        $this->expectException(LogicException::class);

        unserialize('O:42:"' . ProvidedValue::class . '":1:{s:5:"value";s:1:"x";}');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badNames(): iterable
    {
        yield 'empty namespace' => ['', 'a'];
        yield 'dot in the namespace' => ['chat.kit', 'a'];
        yield 'long namespace' => [str_repeat('a', 65), 'a'];
        yield 'reserved namespace' => ['env', 'a'];
        yield 'empty key' => ['chat', ''];
        yield 'dot at the end' => ['chat', 'a.'];
        yield 'upper case key' => ['chat', 'A'];
        yield 'long key' => ['chat', str_repeat('a', 129)];
        yield 'line feed' => ['chat', "a\n"];
    }

    #[DataProvider('badNames')]
    public function testAMalformedNameIsRefused(string $namespace, string $key): void
    {
        $this->expectException(InvalidProviderArgument::class);

        new ValueRequest($namespace, $key);
    }

    private function assertNotLeaked(Throwable $e): void
    {
        self::assertStringNotContainsString(self::SECRET, $e . print_r($e->getTrace(), true));
    }
}
