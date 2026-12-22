<?php

namespace OneToMany\RichBundle\Bridge\Doctrine\DBAL\Middleware;

use Doctrine\DBAL\ConnectionException;
use Doctrine\DBAL\Driver as DriverInterface;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Exception\InvalidArgumentException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

use function in_array;
use function sprintf;
use function timezone_identifiers_list;

final class TimezoneDriver extends AbstractDriverMiddleware
{
    /**
     * @throws InvalidArgumentException when the timezone is not valid
     */
    public function __construct(
        DriverInterface $driver,
        private string $timezone,
    ) {
        if (!in_array($this->timezone, timezone_identifiers_list())) {
            throw new InvalidArgumentException(sprintf('The timezone "%s" is not valid.', $this->timezone));
        }

        parent::__construct($driver);
    }

    /**
     * @see Doctrine\DBAL\Driver
     *
     * @throws ConnectionException when setting the timezone fails
     */
    #[\Override]
    public function connect(
        #[\SensitiveParameter] array $params,
    ): Connection {
        $connection = parent::connect($params);

        if (!$this->getDatabasePlatform($connection) instanceof PostgreSQLPlatform) {
            return $connection;
        }

        try {
            $connection->exec(sprintf('SET timezone = %s', $connection->quote($this->timezone)));
        } catch (DriverException $e) {
            throw new ConnectionException(sprintf('Setting the timezone to "%s" failed.', $this->timezone), previous: $e);
        }

        return $connection;
    }
}
