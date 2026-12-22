<?php

namespace OneToMany\RichBundle\Tests\Bridge\PHPStan\Properties;

use OneToMany\RichBundle\Bridge\PHPStan\Properties\LockTraitPropertiesExtension;
use OneToMany\RichBundle\Tests\Bridge\PHPStan\Fixtures\ClassWithLockTrait;
use OneToMany\RichBundle\Tests\Bridge\PHPStan\Fixtures\ClassWithoutLockTrait;
use PHPStan\Testing\PHPStanTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('UnitTests')]
#[Group('BridgeTests')]
#[Group('PHPStanTests')]
final class LockTraitPropertiesExtensionTest extends PHPStanTestCase
{
    /**
     * @param class-string $class
     */
    #[DataProvider('providerClassPropertyAndIsAlwaysRead')]
    public function testIsAlwaysRead(string $class, string $property, bool $isAlwaysRead): void
    {
        $reflection = self::createReflectionProvider()->getClass($class)->getNativeProperty($property);

        $this->assertSame($isAlwaysRead, new LockTraitPropertiesExtension()->isAlwaysRead($reflection, $property));
    }

    /**
     * @return list<array{class-string, non-empty-string, bool}>
     */
    public static function providerClassPropertyAndIsAlwaysRead(): array
    {
        return [
            [ClassWithLockTrait::class, 'lockFactory', true],
            [ClassWithLockTrait::class, 'name', false],
            [ClassWithoutLockTrait::class, 'lockFactory', false],
        ];
    }
}
