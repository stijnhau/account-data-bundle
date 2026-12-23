<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Deletion;

use Stijnhau\AccountDataBundle\Model\AccountDataUserInterface;

/**
 * One account being erased.
 *
 * @template T of AccountDataUserInterface
 */
final class Erasure
{
    /** @var list<\Closure(): void> */
    private array $afterCommit = [];

    /**
     * @param T $user
     */
    public function __construct(
        public readonly AccountDataUserInterface $user,
        public readonly \DateTimeImmutable $at,
    ) {
    }

    /**
     * Runs once the erasure is committed, for what a rollback can't bring back:
     * deleting a file, calling another service.
     *
     * @param \Closure(): void $callback
     */
    public function afterCommit(\Closure $callback): void
    {
        $this->afterCommit[] = $callback;
    }

    /** @internal */
    public function committed(): void
    {
        foreach ($this->afterCommit as $callback) {
            $callback();
        }
    }
}
