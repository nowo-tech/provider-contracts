<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use ArrayObject;
use LogicException;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Scope\ScopeRef;
use Nowo\ProviderContracts\Value\ArrayValueProvider;
use Nowo\ProviderContracts\Value\BatchValueProviderInterface;
use Nowo\ProviderContracts\Value\BatchValueRequest;
use Nowo\ProviderContracts\Value\ChainValueProvider;
use Nowo\ProviderContracts\Value\ProvidedValue;
use Nowo\ProviderContracts\Value\ValueProviderInterface;
use Nowo\ProviderContracts\Value\ValueRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use SensitiveParameterValue;
use Throwable;
use TypeError;

use function array_keys;
use function ini_get;
use function ini_set;
use function json_encode;
use function ob_get_clean;
use function ob_start;
use function preg_match;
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
        self::assertNull($known->reveal());
        self::assertNull($provider->findValue(new ValueRequest('chat', 'other')));
        self::assertFalse($provider->findValue(new ValueRequest('chat', 'on'))?->reveal());
        self::assertSame(0, $provider->findValue(new ValueRequest('chat', 'zero'))?->reveal());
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
        self::assertNull($a->reveal());
        self::assertSame(2, $chain->findValue(new ValueRequest('chat', 'b'))?->reveal());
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

        self::assertSame(self::SECRET, $value->reveal());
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

        unserialize('O:42:"' . ProvidedValue::class . '":1:{s:6:"hidden";s:1:"x";}');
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

    /**
     * The way a normaliser such as the one of the Symfony Serializer finds what to print: public properties, public
     * methods named like a getter, and public methods named like a property of any visibility.
     */
    public function testAValueHasNoGetter(): void
    {
        $secret = new ProvidedValue(self::SECRET, new ScopeRef('organization', '1'));

        foreach ([$secret, new ArrayValueProvider(['chat.key' => self::SECRET])] as $object) {
            $class  = new ReflectionClass($object);
            $output = [];

            foreach ($class->getProperties() as $property) {
                $name = $property->getName();

                if ($property->isPublic()) {
                    $output[$name] = $property->getValue($object);
                }
                if ($class->hasMethod($name) && $class->getMethod($name)->isPublic()) {
                    $output[$name] = $class->getMethod($name)->invoke($object);
                }
            }

            foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if (preg_match('/^(get|is|has|can)/', $method->getName()) === 1 && $method->getNumberOfRequiredParameters() === 0) {
                    $output[$method->getName()] = $method->invoke($object);
                }
            }

            self::assertSame($object === $secret ? ['scope'] : [], array_keys($output));
            self::assertStringNotContainsString(self::SECRET, print_r($output, true));
        }
    }

    public function testAValueOfAnotherScopeIsAnError(): void
    {
        $provider = $this->scoped('organization:2');

        self::assertSame(1, (new ChainValueProvider($provider))->findValue(new ValueRequest('chat', 'a', new ScopeRef('organization', '2')))?->reveal());

        $refused = 0;
        foreach ([null, new ScopeRef('organization', '1')] as $asked) {
            try {
                (new ChainValueProvider($provider))->findValue(new ValueRequest('chat', 'a', $asked));
            } catch (InvalidProviderArgument) {
                ++$refused;
            }
            try {
                (new ChainValueProvider($provider))->findValues(new BatchValueRequest('chat', ['a'], $asked));
            } catch (InvalidProviderArgument) {
                ++$refused;
            }
        }
        self::assertSame(4, $refused);
    }

    public function testManyValuesAtOnce(): void
    {
        /** @var ArrayObject<int, list<string>> $calls */
        $calls = new ArrayObject();
        $batch = new class($calls) implements BatchValueProviderInterface {
            /**
             * @param ArrayObject<int, list<string>> $calls
             */
            public function __construct(private readonly ArrayObject $calls)
            {
            }

            public function findValue(ValueRequest $request): ?ProvidedValue
            {
                throw new RuntimeException('Ask for all of them.');
            }

            public function findValues(BatchValueRequest $request): array
            {
                $this->calls[] = $request->keys;

                return ['chat.b' => new ProvidedValue(2, $request->scope), 'chat.other' => new ProvidedValue('not asked')];
            }
        };
        $chain = new ChainValueProvider(new ArrayValueProvider(['chat.a' => null]), $batch, new ArrayValueProvider(['chat.a' => 1, 'chat.b' => 1, 'chat.c' => 3]));

        $values = $chain->findValues(new BatchValueRequest('chat', ['a', 'b', 'c', 'd'], new ScopeRef('organization', '1')));

        self::assertSame(['chat.a', 'chat.b', 'chat.c'], array_keys($values));
        self::assertSame([null, 2, 3], [$values['chat.a']->reveal(), $values['chat.b']->reveal(), $values['chat.c']->reveal()]);
        self::assertSame([['b', 'c', 'd']], $calls->getArrayCopy());
        self::assertCount(1, $chain->findValues(new BatchValueRequest('chat', ['a'])));
        self::assertCount(1, $calls);
    }

    #[DataProvider('notProvidedValues')]
    public function testAnAnswerThatIsNotAProvidedValueIsAnError(mixed $answer): void
    {
        $careless = new class($answer) implements BatchValueProviderInterface {
            public function __construct(private readonly mixed $answer)
            {
            }

            public function findValue(ValueRequest $request): ?ProvidedValue
            {
                return null;
            }

            public function findValues(BatchValueRequest $request): array
            {
                /* @phpstan-ignore return.type (a careless host application) */
                return ['chat.a' => $this->answer];
            }
        };

        // With the arguments in the trace, as on a development machine.
        $before = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            (new ChainValueProvider($careless, new ArrayValueProvider(['chat.a' => 1])))->findValues(new BatchValueRequest('chat', ['a']));
            self::fail('It must be refused.');
        } catch (InvalidProviderArgument $e) {
            $frames = [];
            foreach ($e->getTrace() as $frame) {
                if (($frame['class'] ?? '') === ChainValueProvider::class) {
                    $frames[$frame['function']] = $frame['args'] ?? [];
                }
            }

            self::assertArrayHasKey('checked', $frames);
            self::assertInstanceOf(SensitiveParameterValue::class, $frames['checked'][0]);
            self::assertStringNotContainsString(self::SECRET, $e->getMessage() . print_r($frames['checked'], true));
        } finally {
            ini_set('zend.exception_ignore_args', (string) $before);
        }
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function notProvidedValues(): iterable
    {
        yield 'zero' => [0];
        yield 'false' => [false];
        yield 'plain value' => [self::SECRET];
    }

    private function scoped(string $scope): ValueProviderInterface
    {
        return new class($scope) implements ValueProviderInterface {
            public function __construct(private readonly string $scope)
            {
            }

            public function findValue(ValueRequest $request): ProvidedValue
            {
                return new ProvidedValue(1, ScopeRef::fromKey($this->scope));
            }
        };
    }

    private function assertNotLeaked(Throwable $e): void
    {
        self::assertStringNotContainsString(self::SECRET, $e . print_r($e->getTrace(), true));
    }
}
