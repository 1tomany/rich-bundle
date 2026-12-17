<?php

namespace OneToMany\RichBundle\Bridge\Symfony\Lock\Trait;

use Symfony\Component\Lock\Exception\LockAcquiringException;
use Symfony\Component\Lock\Lock;
use Symfony\Component\Lock\LockFactory;

use function sprintf;

/**
 * @property LockFactory $lockFactory
 */
trait LockTrait
{
    /**
     * @throws LockAcquiringException when acquiring the lock fails
     */
    #[\NoDiscard('otherwise the advisory lock may be released immediately')]
    private function acquireLock(
        string $resource,
        bool $block = true,
    ): Lock {
        /** @var Lock $lock */
        $lock = $this->lockFactory->createLock($resource);

        if (!$lock->acquire($block)) {
            throw new LockAcquiringException(sprintf('Acquiring an advisory lock for the resource "%s" failed.', $resource));
        }

        return $lock;
    }
}
