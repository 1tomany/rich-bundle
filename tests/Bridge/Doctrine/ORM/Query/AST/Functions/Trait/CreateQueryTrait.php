<?php

namespace OneToMany\RichBundle\Tests\Bridge\Doctrine\ORM\Query\AST\Functions\Trait;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Query;
use OneToMany\RichBundle\Bridge\Doctrine\DBAL\Types\EarthType;
use OneToMany\RichBundle\Bridge\Doctrine\ORM\Query\AST\Functions\EarthBoxFunction;
use OneToMany\RichBundle\Bridge\Doctrine\ORM\Query\AST\Functions\EarthDistanceFunction;

use function dirname;

trait CreateQueryTrait
{
    private function createQuery(string $dql): Query
    {
        if (!Type::hasType(EarthType::NAME)) {
            Type::addType(EarthType::NAME, EarthType::class);
        }

        $config = ORMSetup::createAttributeMetadataConfiguration(
            [dirname(__DIR__, 5).'/Fixtures/Entity'], isDevMode: true,
        );

        $config->enableNativeLazyObjects(true);
        $config->addCustomNumericFunction('EARTH_BOX', EarthBoxFunction::class);
        $config->addCustomNumericFunction('EARTH_DISTANCE', EarthDistanceFunction::class);

        // Setting the server version allows DBAL to select the platform without opening a connection
        $connection = DriverManager::getConnection(['driver' => 'pdo_pgsql', 'serverVersion' => '17'], $config);

        return new EntityManager($connection, $config)->createQuery($dql);
    }
}
