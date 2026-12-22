<?php

namespace OneToMany\RichBundle\Tests\Bridge\Doctrine\ORM\Query\AST\Functions;

use Doctrine\ORM\Query\QueryException;
use Doctrine\ORM\Query\SqlWalker;
use OneToMany\RichBundle\Bridge\Doctrine\ORM\Query\AST\Functions\EarthBoxFunction;
use OneToMany\RichBundle\Tests\Bridge\Doctrine\ORM\Query\AST\Functions\Trait\CreateQueryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('BridgeTests')]
#[Group('DoctrineTests')]
final class EarthBoxFunctionTest extends TestCase
{
    use CreateQueryTrait;

    public function testGettingSqlRequiresParsing(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageIs('The "EARTH_BOX" function must be parsed before it can generate any SQL.');

        new EarthBoxFunction('EARTH_BOX')->getSql($this->createStub(SqlWalker::class));
    }

    public function testParsingRequiresBoxSize(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageIsOrContains('[Syntax Error]');

        $this->createQuery('SELECT l FROM OneToMany\RichBundle\Tests\Bridge\Doctrine\Fixtures\Entity\Location l WHERE EARTH_BOX(l.earth, :latitude, :longitude) = true')->getSQL();
    }

    public function testParsingRequiresEarthColumnPathExpression(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageIsOrContains('[Syntax Error]');

        $this->createQuery('SELECT l FROM OneToMany\RichBundle\Tests\Bridge\Doctrine\Fixtures\Entity\Location l WHERE EARTH_BOX(:earth, :latitude, :longitude, :size) = true')->getSQL();
    }

    #[DataProvider('providerArgumentsAndSql')]
    public function testGettingSql(
        string $arguments,
        string $sql,
    ): void {
        $query = $this->createQuery("SELECT l.id FROM OneToMany\RichBundle\Tests\Bridge\Doctrine\Fixtures\Entity\Location l WHERE EARTH_BOX({$arguments}) = true");

        $this->assertSame("SELECT l0_.id AS id_0 FROM Location l0_ WHERE {$sql} = true", $query->getSQL());
    }

    /**
     * @return \Generator<non-empty-string, list<non-empty-string>>
     */
    public static function providerArgumentsAndSql(): \Generator
    {
        yield 'input parameters' => [
            'l.earth, :latitude, :longitude, :size',
            'l0_.earth <@ earth_box(ll_to_earth(?, ?), ?)',
        ];

        yield 'positive literals' => [
            'l.earth, 32.7767, 96.797, 1000',
            'l0_.earth <@ earth_box(ll_to_earth(32.7767, 96.797), 1000)',
        ];

        yield 'negative literals' => [
            'l.earth, -33.8688, -151.2093, 1000',
            'l0_.earth <@ earth_box(ll_to_earth(-33.8688, -151.2093), 1000)',
        ];

        yield 'path expressions' => [
            'l.earth, l.latitude, l.longitude, 1000',
            'l0_.earth <@ earth_box(ll_to_earth(l0_.latitude, l0_.longitude), 1000)',
        ];

        yield 'arithmetic expressions' => [
            'l.earth, :latitude, :longitude, :size * 1000',
            'l0_.earth <@ earth_box(ll_to_earth(?, ?), ? * 1000)',
        ];
    }
}
