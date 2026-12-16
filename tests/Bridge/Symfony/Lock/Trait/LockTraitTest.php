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

    /**
     * @see PHPUnit\Framework\TestCase
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->lockFactory = new LockFactory(
            store: new InMemoryStore(),
        );

        parent::setUp();
    }

    public function testSomething(): void
    {
        $lock = $this->acquireLock('test');
        $this->assertTrue($lock->isAcquired());

        $lock->release();
        $this->assertFalse($lock->isAcquired());
    }
}
