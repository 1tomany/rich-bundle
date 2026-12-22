<?php

namespace OneToMany\RichBundle\Tests\Bridge\Doctrine\DBAL\Types;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OneToMany\RichBundle\Bridge\Doctrine\DBAL\Types\InetType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('BridgeTests')]
#[Group('DoctrineTests')]
final class InetTypeTest extends TestCase
{
    public function testGettingSqlDeclaration(): void
    {
        $this->assertSame('inet', new InetType()->getSQLDeclaration([], new PostgreSQLPlatform()));
    }

    public function testGettingMappedDatabaseTypes(): void
    {
        $this->assertSame(['inet'], new InetType()->getMappedDatabaseTypes(new PostgreSQLPlatform()));
    }

    public function testConvertingToPhpValue(): void
    {
        $this->assertSame('192.168.0.1/24', new InetType()->convertToPHPValue('192.168.0.1/24', new PostgreSQLPlatform()));
    }

    public function testConvertingToDatabaseValue(): void
    {
        $this->assertSame('2001:db8::1', new InetType()->convertToDatabaseValue('2001:db8::1', new PostgreSQLPlatform()));
    }

    public function testConvertingNullValues(): void
    {
        $type = new InetType();
        $platform = new PostgreSQLPlatform();

        $this->assertNull($type->convertToPHPValue(null, $platform));
        $this->assertNull($type->convertToDatabaseValue(null, $platform));
    }
}
