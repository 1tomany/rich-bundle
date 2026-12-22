<?php

namespace OneToMany\RichBundle\Tests\Bridge\Doctrine\DBAL\Middleware;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Exception\InvalidArgumentException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OneToMany\RichBundle\Bridge\Doctrine\DBAL\Middleware\TimezoneDriver;
use OneToMany\RichBundle\Bridge\Doctrine\DBAL\Middleware\TimezoneMiddleware;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('BridgeTests')]
#[Group('DoctrineTests')]
final class TimezoneMiddlewareTest extends TestCase
{
    public function testWrappingDriverReturnsTimezoneDriver(): void
    {
        $driver = new TimezoneMiddleware('America/Chicago')->wrap($this->createStub(Driver::class));

        $this->assertInstanceOf(TimezoneDriver::class, $driver);
    }

    public function testWrappingDriverUsesUtcByDefault(): void
    {
        $connection = $this->createMock(Connection::class);

        $connection
            ->method('quote')
            ->willReturnCallback(fn (string $value): string => "'{$value}'");

        $connection
            ->expects($this->once())
            ->method('exec')
            ->with("SET timezone = 'UTC'")
            ->willReturn(0);

        $driver = $this->createStub(Driver::class);

        $driver
            ->method('connect')
            ->willReturn($connection);

        $driver
            ->method('getDatabasePlatform')
            ->willReturn(new PostgreSQLPlatform());

        new TimezoneMiddleware()->wrap($driver)->connect([]);
    }

    public function testWrappingDriverRequiresValidTimezone(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TimezoneMiddleware('Mars')->wrap($this->createStub(Driver::class));
    }
}
