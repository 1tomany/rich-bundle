<?php

namespace OneToMany\RichBundle\Tests\Bridge\Doctrine\DBAL\Middleware;

use Doctrine\DBAL\ConnectionException;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Exception\InvalidArgumentException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use OneToMany\RichBundle\Bridge\Doctrine\DBAL\Middleware\TimezoneDriver;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('BridgeTests')]
#[Group('DoctrineTests')]
final class TimezoneDriverTest extends TestCase
{
    public function testConstructorRequiresValidTimezone(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The timezone "Mars" is not valid.');

        new TimezoneDriver($this->createStub(Driver::class), 'Mars');
    }

    public function testConnectingSetsTimezone(): void
    {
        $connection = $this->createMock(Connection::class);

        $connection
            ->method('quote')
            ->willReturnCallback(fn (string $value): string => "'{$value}'");

        $connection
            ->expects($this->once())
            ->method('exec')
            ->with("SET timezone = 'America/Chicago'")
            ->willReturn(0);

        $driver = $this->createStub(Driver::class);

        $driver
            ->method('connect')
            ->willReturn($connection);

        $driver
            ->method('getDatabasePlatform')
            ->willReturn(new PostgreSQLPlatform());

        $this->assertSame($connection, new TimezoneDriver($driver, 'America/Chicago')->connect([]));
    }

    public function testConnectingDoesNotSetTimezoneWhenDatabaseIsNotPostgreSQL(): void
    {
        $connection = $this->createMock(Connection::class);

        $connection
            ->expects($this->never())
            ->method('exec');

        $driver = $this->createStub(Driver::class);

        $driver
            ->method('connect')
            ->willReturn($connection);

        $driver
            ->method('getDatabasePlatform')
            ->willReturn(new SQLitePlatform());

        $this->assertSame($connection, new TimezoneDriver($driver, 'America/Chicago')->connect([]));
    }

    public function testConnectingRequiresSettingTimezoneToSucceed(): void
    {
        $exception = new class('Invalid timezone') extends AbstractException {};

        $connection = $this->createStub(Connection::class);

        $connection
            ->method('quote')
            ->willReturnArgument(0);

        $connection
            ->method('exec')
            ->willThrowException($exception);

        $driver = $this->createStub(Driver::class);

        $driver
            ->method('connect')
            ->willReturn($connection);

        $driver
            ->method('getDatabasePlatform')
            ->willReturn(new PostgreSQLPlatform());

        try {
            new TimezoneDriver($driver, 'UTC')->connect([]);

            $this->fail('Connecting should have failed because setting the timezone failed.');
        } catch (ConnectionException $e) {
            $this->assertSame('Setting the timezone to "UTC" failed.', $e->getMessage());
            $this->assertSame($exception, $e->getPrevious());
        }
    }
}
