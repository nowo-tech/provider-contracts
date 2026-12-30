<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use FilesystemIterator;
use Nowo\ProviderContracts\Exception\ProviderContractsException;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use SplFileInfo;

use function array_keys;
use function class_exists;
use function dirname;
use function file_get_contents;
use function interface_exists;
use function json_decode;
use function preg_match;
use function preg_match_all;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;
use function substr_count;

use const JSON_THROW_ON_ERROR;

/**
 * Promises about the package itself.
 */
final class PackageTest extends TestCase
{
    public function testItNeedsNothingButPhp(): void
    {
        /** @var array{require: array<string, string>} $composer */
        $composer = json_decode((string) file_get_contents($this->root() . '/composer.json'), true, 16, JSON_THROW_ON_ERROR);

        self::assertSame(['php'], array_keys($composer['require']));

        foreach ($this->sources() as $code) {
            preg_match_all('/^\s*use (?:function |const )?([A-Za-z_\\\\]+)/m', $code, $imports);

            foreach ($imports[1] as $import) {
                self::assertTrue(!str_contains($import, '\\') || str_starts_with($import, 'Nowo\\ProviderContracts\\'), $import);
            }
            self::assertSame(0, preg_match('/\b(?:Symfony|Doctrine|Psr)\\\\/', $code));
        }
    }

    public function testEveryClassIsFinalAndCannotChange(): void
    {
        foreach (array_keys($this->sources()) as $class) {
            if (!class_exists($class)) {
                continue; // an interface or a trait
            }

            $reflection = new ReflectionClass($class);
            self::assertTrue($reflection->isFinal(), $class);

            foreach ($reflection->getProperties() as $property) {
                if ($property->getDeclaringClass()->getName() === $class) {
                    self::assertTrue($property->isReadOnly(), $class . '::$' . $property->getName());
                    self::assertFalse($property->isStatic(), $class . '::$' . $property->getName());
                }
            }
        }
    }

    public function testNoTwoPortsShareAMethodName(): void
    {
        // One host class can implement all of them only while this holds. Every interface of src/ counts, new ones too.
        $owners = [];
        foreach ($this->ports() as $port) {
            foreach ($this->ownMethods($port) as $method) {
                self::assertArrayNotHasKey(strtolower($method->getName()), $owners, $port->getName() . '::' . $method->getName());
                $owners[strtolower($method->getName())] = $port->getName();
            }
        }

        self::assertCount(14, $owners);
    }

    public function testEveryPortMethodTakesOneRequestObject(): void
    {
        // So a new input is a new optional field, and never a new signature.
        foreach ($this->ports() as $port) {
            foreach ($this->ownMethods($port) as $method) {
                $name       = $port->getName() . '::' . $method->getName();
                $parameters = $method->getParameters();
                self::assertCount(1, $parameters, $name);

                $type = $parameters[0]->getType();
                self::assertInstanceOf(ReflectionNamedType::class, $type, $name);
                self::assertStringStartsWith('Nowo\\ProviderContracts\\', $type->getName(), $name);
                self::assertStringEndsWith('Request', $type->getName(), $name);
                self::assertFalse($type->allowsNull(), $name);
            }
        }
    }

    public function testTheGuideShowsTheTestedExample(): void
    {
        $example = (string) file_get_contents($this->root() . '/tests/Fixtures/HostProviders.php');
        $guide   = (string) file_get_contents($this->root() . '/docs/USAGE.md');

        $user = (string) file_get_contents($this->root() . '/tests/Fixtures/User.php');

        self::assertStringContainsString("```php\n" . $example . '```', $guide, 'Copy tests/Fixtures/HostProviders.php into docs/USAGE.md.');
        self::assertStringContainsString("```php\n" . $user . '```', $guide, 'Copy tests/Fixtures/User.php into docs/USAGE.md.');
        self::assertSame(1, substr_count($guide, 'final readonly class HostProviders'));
        self::assertSame(1, substr_count($guide, 'final readonly class User'));
    }

    /**
     * @return list<ReflectionClass<object>>
     */
    private function ports(): array
    {
        $ports = [];
        foreach (array_keys($this->sources()) as $class) {
            if (interface_exists($class) && $class !== ProviderContractsException::class) {
                $ports[] = new ReflectionClass($class);
            }
        }
        self::assertCount(13, $ports);

        return $ports;
    }

    /**
     * @param ReflectionClass<object> $port
     *
     * @return list<ReflectionMethod> without the inherited ones
     */
    private function ownMethods(ReflectionClass $port): array
    {
        $methods = [];
        foreach ($port->getMethods() as $method) {
            if ($method->getDeclaringClass()->getName() === $port->getName()) {
                $methods[] = $method;
            }
        }

        return $methods;
    }

    /**
     * @return array<string, string> code by class name
     */
    private function sources(): array
    {
        $src     = $this->root() . '/src/';
        $sources = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS)) as $file) {
            $class           = 'Nowo\\ProviderContracts\\' . str_replace('/', '\\', substr($file->getPathname(), strlen($src), -4));
            $sources[$class] = (string) file_get_contents($file->getPathname());
        }
        self::assertNotSame([], $sources);

        return $sources;
    }

    private function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
