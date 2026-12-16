<?php

namespace OneToMany\RichBundle\Tests\Bridge\Symfony\Lock\Trait;

use OneToMany\RichBundle\Bridge\Symfony\Lock\Trait\LockTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class LockTraitTest extends TestCase
{
    use LockTrait;

    private LockFactory $lockFactory;

    public function testSomething(): void
    {
        $this->lockFactory = new LockFactory(new InMemoryStore());
        $lock = $this->acquireLock('test');

        $this->assertTrue($lock->isAcquired());
        $lock->release();
    }
}
