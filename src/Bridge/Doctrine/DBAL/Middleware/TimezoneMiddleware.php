<?php

namespace OneToMany\RichBundle\Bridge\Doctrine\DBAL\Middleware;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware as MiddlewareInterface;

final readonly class TimezoneMiddleware implements MiddlewareInterface
{
    public function __construct(
        private string $timezone = 'UTC',
    ) {
    }

    /**
     * @see Doctrine\DBAL\Driver\Middleware
     */
    #[\Override]
    public function wrap(Driver $driver): Driver
    {
        return new TimezoneDriver($driver, $this->timezone);
    }
}
