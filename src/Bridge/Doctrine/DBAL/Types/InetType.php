<?php

namespace OneToMany\RichBundle\Bridge\Doctrine\DBAL\Types;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\StringType;

final class InetType extends StringType
{
    public const string NAME = 'inet';

    /**
     * @see Doctrine\DBAL\Types\Type
     *
     * @return 'inet'
     */
    #[\Override]
    public function getSQLDeclaration(
        array $column,
        AbstractPlatform $platform,
    ): string {
        return 'inet';
    }

    /**
     * @see Doctrine\DBAL\Types\Type
     *
     * @return array{'inet'}
     */
    #[\Override]
    public function getMappedDatabaseTypes(
        AbstractPlatform $platform,
    ): array {
        return ['inet'];
    }
}
