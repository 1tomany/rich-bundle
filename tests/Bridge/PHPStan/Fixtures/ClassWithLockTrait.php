<?php

namespace OneToMany\RichBundle\Tests\Bridge\PHPStan\Fixtures;

use OneToMany\RichBundle\Bridge\Symfony\Lock\Trait\LockTrait;
use Symfony\Component\Lock\LockFactory;

final readonly class ClassWithLockTrait
{
    use LockTrait;

    public function __construct(
        public LockFactory $lockFactory,
        public string $name,
    ) {
    }
}
