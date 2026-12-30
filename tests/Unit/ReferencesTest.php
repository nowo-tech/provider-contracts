<?php

declare(strict_types=1);

namespace Nowo\ProviderContracts\Tests\Unit;

use Nowo\ProviderContracts\Access\SubjectRef;
use Nowo\ProviderContracts\Actor\ActorRef;
use Nowo\ProviderContracts\Exception\InvalidProviderArgument;
use Nowo\ProviderContracts\Exception\ProviderContractsException;
use Nowo\ProviderContracts\Scope\ScopeRef;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function str_repeat;

final class ReferencesTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function badIds(): iterable
    {
        yield 'empty' => [''];
        yield 'space only' => [' '];
        yield 'leading space' => [' bob'];
        yield 'trailing space' => ['bob '];
        yield 'no-break space at the end' => ["bob\u{00A0}"];
        yield 'line feed at the end' => ["bob\n"];
        yield 'line feed inside' => ["bo\nb"];
        yield 'null byte' => ["bo\0b"];
        yield 'escape' => ["bo\x1Bb"];
        yield 'delete' => ["bo\x7Fb"];
        yield 'zero width space' => ["bo\u{200B}b"];
        yield 'byte order mark' => ["\u{FEFF}bob"];
        yield 'right-to-left override' => ["bo\u{202E}b"];
        yield 'line separator' => ["bo\u{2028}b"];
        yield 'private use' => ["bo\u{E000}b"];
        yield 'paragraph separator' => ["bo\u{2029}b"];
        yield 'no-break space inside' => ["bo\u{00A0}b"];
        yield 'soft hyphen' => ["bo\u{00AD}b"];
        yield 'combining grapheme joiner' => ["bo\u{034F}b"];
        yield 'Hangul choseong filler' => ["bo\u{115F}b"];
        yield 'Hangul jungseong filler' => ["bo\u{1160}b"];
        yield 'Khmer inherent vowel' => ["bo\u{17B4}b"];
        yield 'Mongolian variation selector' => ["bo\u{180B}b"];
        yield 'blank Braille pattern' => ["bo\u{2800}b"];
        yield 'Hangul filler' => ["bo\u{3164}b"];
        yield 'variation selector' => ["bo\u{FE0F}b"];
        yield 'halfwidth Hangul filler' => ["bo\u{FFA0}b"];
        yield 'supplementary variation selector' => ["bo\u{E0100}b"];
        yield 'noncharacter' => ["bo\u{FFFE}b"];
        yield 'unassigned' => ["bo\u{0378}b"];
        yield 'invalid UTF-8' => ["bo\xFFb"];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'too long, multi-byte' => [str_repeat("\u{1F600}", 192)];
        yield 'huge' => [str_repeat('a', 1_000_000)];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function goodIds(): iterable
    {
        yield 'zero' => ['0'];
        yield 'number' => ['42'];
        yield 'leading zero' => ['042'];
        yield 'uuid' => ['0190b5a2-7c1e-7e6b-8f5e-3a1d2c4b5a69'];
        yield 'colons' => ['a:b::c'];
        yield 'space inside' => ['Ana Ruiz'];
        yield 'accents' => ['bób'];
        yield 'longest' => [str_repeat('a', 191)];
        yield 'longest, multi-byte' => [str_repeat("\u{1F600}", 191)];
    }

    #[DataProvider('goodIds')]
    public function testAGoodIdIsKeptAsItIs(string $id): void
    {
        self::assertSame($id, (new ActorRef($id))->id);
        self::assertSame($id, ActorRef::tryFrom($id)?->id);
        self::assertSame($id, (new SubjectRef('board', $id))->id);

        $scope = new ScopeRef('organization', $id);
        self::assertSame('organization:' . $id, $scope->key());
        self::assertTrue(ScopeRef::fromKey($scope->key())->equals($scope));
    }

    #[DataProvider('badIds')]
    public function testABadIdIsRefusedForAnActor(string $id): void
    {
        self::assertNull(ActorRef::tryFrom($id));

        $this->expectException(InvalidProviderArgument::class);
        $this->expectExceptionMessage('An actor id must be 1 to 191 characters of valid UTF-8, without invisible characters, without spaces other than the plain one, and without a space at either end.');

        new ActorRef($id);
    }

    #[DataProvider('badIds')]
    public function testABadIdIsRefusedForAScope(string $id): void
    {
        self::assertNull(ScopeRef::tryFromKey('organization:' . $id));

        $this->expectException(ProviderContractsException::class);

        new ScopeRef('organization', $id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badTypes(): iterable
    {
        yield 'empty' => [''];
        yield 'upper case' => ['Organization'];
        yield 'digit first' => ['1st'];
        yield 'separator' => ['org:anization'];
        yield 'hyphen' => ['my-org'];
        yield 'space' => ['my org'];
        yield 'line feed at the end' => ["org\n"];
        yield 'too long' => ['a' . str_repeat('b', 32)];
    }

    #[DataProvider('badTypes')]
    public function testABadTypeIsRefused(string $type): void
    {
        $this->expectException(InvalidProviderArgument::class);
        $this->expectExceptionMessage('A reference type must start with a lowercase letter and have at most 32 lowercase letters, digits or underscores.');

        new SubjectRef($type, '1');
    }

    public function testTwoDifferentPairsNeverShareAKey(): void
    {
        // The only way to move the separator is into the type, and a type cannot hold it.
        self::assertSame('a:b:c', (new ScopeRef('a', 'b:c'))->key());
        self::assertSame(['a', 'b:c'], [ScopeRef::fromKey('a:b:c')->type, ScopeRef::fromKey('a:b:c')->id]);

        $keys = [];
        foreach (['a', 'ab', 'a_b'] as $type) {
            foreach (['b', 'b:c', ':b', 'b:', '0', '00', '1', '01', 'B'] as $id) {
                $keys[(new ScopeRef($type, $id))->key()] = true;
            }
        }
        self::assertCount(27, $keys);
    }

    public function testComparisonIsByteForByte(): void
    {
        self::assertTrue((new ActorRef('1'))->equals(new ActorRef('1')));
        self::assertFalse((new ActorRef('1'))->equals(new ActorRef('01')));
        self::assertFalse((new ActorRef('bob'))->equals(new ActorRef('Bob')));
        self::assertFalse((new ActorRef("b\u{00F3}b"))->equals(new ActorRef("bo\u{0301}b")));

        $scope = new ScopeRef('project', '1');
        self::assertTrue($scope->equals(new ScopeRef('project', '1')));
        self::assertFalse($scope->equals(new ScopeRef('project', '1.0')));
        self::assertFalse($scope->equals(new ScopeRef('organization', '1')));
    }

    public function testTheIdIsGivenOnlyForItsType(): void
    {
        self::assertSame('42', (new ScopeRef('organization', '42'))->idIfType('organization'));
        self::assertNull((new ScopeRef('project', '42'))->idIfType('organization'));
    }

    public function testAKeyWithoutATypeIsNotAReference(): void
    {
        self::assertNull(ScopeRef::tryFromKey('42'));
        self::assertNull(ScopeRef::tryFromKey(':42'));
        self::assertNull(ScopeRef::tryFromKey('Org:42'));

        $this->expectException(InvalidProviderArgument::class);
        $this->expectExceptionMessage('A reference key must be a type and an id joined by ":".');

        ScopeRef::fromKey('42');
    }

    public function testAnErrorNeverRepeatsTheValue(): void
    {
        try {
            new ActorRef("<script>alert(1)</script>\n");
            self::fail('The id must be refused.');
        } catch (InvalidProviderArgument $e) {
            self::assertStringNotContainsString('script', $e->getMessage());
        }
    }
}
