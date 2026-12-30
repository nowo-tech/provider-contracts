<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use FilesystemIterator;
use Nowo\ProviderContracts\Access\BatchAccessDeciderInterface;
use Nowo\ProviderContracts\Actor\ActorMapperInterface;
use Nowo\ProviderContracts\Actor\ActorProviderInterface;
use Nowo\ProviderContracts\Feature\FeatureGateInterface;
use Nowo\ProviderContracts\People\PeopleDirectoryInterface;
use Nowo\ProviderContracts\Scope\ScopeDirectoryInterface;
use Nowo\ProviderContracts\Scope\ScopeProviderInterface;
use Nowo\ProviderContracts\Scope\TenantProviderInterface;
use Nowo\ProviderContracts\Value\ValueProviderInterface;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use SplFileInfo;

use function array_keys;
use function array_map;
use function array_unique;
use function class_exists;
use function dirname;
use function file_get_contents;
use function json_decode;
use function preg_match;
use function preg_match_all;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;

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
        // One host class can implement all of them only while this holds.
        $names = [];
        foreach ([
            ActorProviderInterface::class,
            ActorMapperInterface::class,
            ScopeProviderInterface::class,
            ScopeDirectoryInterface::class,
            TenantProviderInterface::class,
            BatchAccessDeciderInterface::class,
            FeatureGateInterface::class,
            PeopleDirectoryInterface::class,
            ValueProviderInterface::class,
        ] as $port) {
            foreach (array_map(static fn (ReflectionMethod $method): string => $method->getName(), (new ReflectionClass($port))->getMethods()) as $name) {
                $names[] = $name;
            }
        }

        self::assertSame($names, array_unique($names));
        self::assertCount(11, $names);
    }

    public function testTheGuideShowsTheTestedExample(): void
    {
        $example = (string) file_get_contents($this->root() . '/tests/Fixtures/HostProviders.php');
        $guide   = (string) file_get_contents($this->root() . '/docs/USAGE.md');

        self::assertStringContainsString("```php\n" . $example . '```', $guide, 'Copy tests/Fixtures/HostProviders.php into docs/USAGE.md.');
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
