<?php

namespace OneToMany\RichBundle\Tests\Bridge\Doctrine\DBAL\Types;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\ConversionException;
use OneToMany\RichBundle\Bridge\Doctrine\DBAL\Types\EarthType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('BridgeTests')]
#[Group('DoctrineTests')]
final class EarthTypeTest extends TestCase
{
    public function testGettingName(): void
    {
        $this->assertSame('earth', new EarthType()->getName());
    }

    public function testGettingSqlDeclaration(): void
    {
        $this->assertSame('earth', new EarthType()->getSQLDeclaration([], new PostgreSQLPlatform()));
    }

    public function testConvertingToPhpValue(): void
    {
        $value = new EarthType()->convertToPHPValue('(-631765.752065, -5310503.3232811, 3475694.6822414)', new PostgreSQLPlatform());

        $this->assertSame(['-631765.752065', '-5310503.3232811', '3475694.6822414'], $value);
    }

    public function testConvertingToPhpValueTrimsWhitespace(): void
    {
        $value = new EarthType()->convertToPHPValue(" (1, 2, 3)\n", new PostgreSQLPlatform());

        $this->assertSame(['1', '2', '3'], $value);
    }

    public function testConvertingToPhpValueReturnsNullForNullValue(): void
    {
        $this->assertNull(new EarthType()->convertToPHPValue(null, new PostgreSQLPlatform()));
    }

    #[DataProvider('providerInvalidDatabaseValue')]
    public function testConvertingToPhpValueRequiresStringOfThreeNumericElements(mixed $value): void
    {
        $this->expectException(ConversionException::class);
        $this->expectExceptionMessageIs('Type "earth" requires a string of exactly three numeric elements formatted as "(x, y, z)".');

        new EarthType()->convertToPHPValue($value, new PostgreSQLPlatform());
    }

    /**
     * @return \Generator<non-empty-string, list<mixed>>
     */
    public static function providerInvalidDatabaseValue(): \Generator
    {
        yield 'empty string' => [''];
        yield 'two elements' => ['(1, 2)'];
        yield 'four elements' => ['(1, 2, 3, 4)'];
        yield 'missing parentheses' => ['1, 2, 3'];
        yield 'non-numeric element' => ['(1, 2, three)'];
        yield 'integer' => [10];
        yield 'array' => [['1', '2', '3']];
    }

    public function testConvertingToDatabaseValue(): void
    {
        $value = new EarthType()->convertToDatabaseValue(['-631765.752065', -5310503.3232811, 3475694], new PostgreSQLPlatform());

        $this->assertSame('(-631765.752065, -5310503.3232811, 3475694)', $value);
    }

    public function testConvertingToDatabaseValueReturnsNullForNullValue(): void
    {
        $this->assertNull(new EarthType()->convertToDatabaseValue(null, new PostgreSQLPlatform()));
    }

    #[DataProvider('providerInvalidPhpValue')]
    public function testConvertingToDatabaseValueRequiresListOfThreeNumericElements(mixed $value): void
    {
        $this->expectException(ConversionException::class);
        $this->expectExceptionMessageIs('Type "earth" requires a list of exactly three numeric elements.');

        new EarthType()->convertToDatabaseValue($value, new PostgreSQLPlatform());
    }

    /**
     * @return \Generator<non-empty-string, list<mixed>>
     */
    public static function providerInvalidPhpValue(): \Generator
    {
        yield 'string' => ['(1, 2, 3)'];
        yield 'empty list' => [[]];
        yield 'two elements' => [[1, 2]];
        yield 'four elements' => [[1, 2, 3, 4]];
        yield 'non-numeric element' => [[1, 2, 'three']];
        yield 'extra non-numeric element' => [[1, 2, 3, 'four']];
    }

    public function testConvertingRoundTrip(): void
    {
        $type = new EarthType();
        $platform = new PostgreSQLPlatform();

        $earth = ['-631765.752065', '-5310503.3232811', '3475694.6822414'];

        $this->assertSame($earth, $type->convertToPHPValue($type->convertToDatabaseValue($earth, $platform), $platform));
    }
}
