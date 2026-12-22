<?php

namespace OneToMany\RichBundle\Tests\Bridge\Doctrine\ORM\Query\AST\Functions;

use Doctrine\ORM\Query\QueryException;
use Doctrine\ORM\Query\SqlWalker;
use OneToMany\RichBundle\Bridge\Doctrine\ORM\Query\AST\Functions\EarthDistanceFunction;
use OneToMany\RichBundle\Tests\Bridge\Doctrine\ORM\Query\AST\Functions\Trait\CreateQueryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('BridgeTests')]
#[Group('DoctrineTests')]
final class EarthDistanceFunctionTest extends TestCase
{
    use CreateQueryTrait;

    public function testGettingSqlRequiresParsing(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageIs('The "EARTH_DISTANCE" function must be parsed before it can generate any SQL.');

        new EarthDistanceFunction('EARTH_DISTANCE')->getSql($this->createStub(SqlWalker::class));
    }

    public function testParsingRequiresLatitudeAndLongitude(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageIsOrContains('[Syntax Error]');

        $this->createQuery('SELECT EARTH_DISTANCE(l.earth, :latitude) FROM OneToMany\RichBundle\Tests\Bridge\Doctrine\Fixtures\Entity\Location l')->getSQL();
    }

    public function testParsingRequiresEarthColumnPathExpression(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageIsOrContains('[Syntax Error]');

        $this->createQuery('SELECT EARTH_DISTANCE(:earth, :latitude, :longitude) FROM OneToMany\RichBundle\Tests\Bridge\Doctrine\Fixtures\Entity\Location l')->getSQL();
    }

    #[DataProvider('providerArgumentsAndSql')]
    public function testGettingSql(
        string $arguments,
        string $sql,
    ): void {
        $query = $this->createQuery("SELECT EARTH_DISTANCE({$arguments}) FROM OneToMany\RichBundle\Tests\Bridge\Doctrine\Fixtures\Entity\Location l");

        $this->assertSame("SELECT {$sql} AS sclr_0 FROM Location l0_", $query->getSQL());
    }

    /**
     * @return \Generator<non-empty-string, list<non-empty-string>>
     */
    public static function providerArgumentsAndSql(): \Generator
    {
        yield 'input parameters' => [
            'l.earth, :latitude, :longitude',
            'earth_distance(l0_.earth, ll_to_earth(?, ?))',
        ];

        yield 'positive literals' => [
            'l.earth, 32.7767, 96.797',
            'earth_distance(l0_.earth, ll_to_earth(32.7767, 96.797))',
        ];

        yield 'negative literals' => [
            'l.earth, -33.8688, -151.2093',
            'earth_distance(l0_.earth, ll_to_earth(-33.8688, -151.2093))',
        ];

        yield 'path expressions' => [
            'l.earth, l.latitude, l.longitude',
            'earth_distance(l0_.earth, ll_to_earth(l0_.latitude, l0_.longitude))',
        ];

        yield 'arithmetic expressions' => [
            'l.earth, :latitude + 1, :longitude - 1',
            'earth_distance(l0_.earth, ll_to_earth(? + 1, ? - 1))',
        ];
    }
}
