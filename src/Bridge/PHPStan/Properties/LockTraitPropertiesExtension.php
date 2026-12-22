<?php

namespace OneToMany\RichBundle\Bridge\PHPStan\Properties;

use OneToMany\RichBundle\Bridge\Symfony\Lock\Trait\LockTrait;
use PHPStan\Reflection\ExtendedPropertyReflection;
use PHPStan\Rules\Properties\ReadWritePropertiesExtension;

final class LockTraitPropertiesExtension implements ReadWritePropertiesExtension
{
    /**
     * @see PHPStan\Rules\Properties\ReadWritePropertiesExtension
     */
    #[\Override]
    public function isAlwaysRead(ExtendedPropertyReflection $property, string $propertyName): bool
    {
        return 'lockFactory' === $propertyName && $property->getDeclaringClass()->hasTraitUse(LockTrait::class);
    }

    /**
     * @see PHPStan\Rules\Properties\ReadWritePropertiesExtension
     */
    #[\Override]
    public function isAlwaysWritten(ExtendedPropertyReflection $property, string $propertyName): bool
    {
        return false;
    }

    /**
     * @see PHPStan\Rules\Properties\ReadWritePropertiesExtension
     */
    #[\Override]
    public function isInitialized(ExtendedPropertyReflection $property, string $propertyName): bool
    {
        return false;
    }
}
