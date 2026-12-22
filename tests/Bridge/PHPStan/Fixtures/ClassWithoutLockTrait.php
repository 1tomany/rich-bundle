<?php

namespace OneToMany\RichBundle\Tests\Bridge\PHPStan\Fixtures;

use Symfony\Component\Lock\LockFactory;

final readonly class ClassWithoutLockTrait
{
    public function __construct(
        public LockFactory $lockFactory,
    ) {
    }
}
