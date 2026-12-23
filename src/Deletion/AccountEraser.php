<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Deletion;

use Stijnhau\AccountDataBundle\Model\AccountDataUserInterface;

/**
 * What erasing an account means in the app. Extend it and name the service in
 * the bundle's "eraser" option. AccountDeletion calls the methods in this order.
 *
 * @template T of AccountDataUserInterface
 */
abstract class AccountEraser
{
    /**
     * The user asked to delete their account and the grace period has started:
     * mail them, take them out of what can't wait. Never called without a grace period.
     *
     * @param T                  $user
     * @param \DateTimeImmutable $eraseAt when the account will be erased
     */
    public function requested(AccountDataUserInterface $user, \DateTimeImmutable $eraseAt): void
    {
    }

    /**
     * Before the transaction. Throw here to refuse, such as for an owner who
     * has to hand something over first; and do here what needs a transaction of
     * its own. What it does isn't undone if the erasure fails later on.
     *
     * @param T $user
     */
    public function prepare(AccountDataUserInterface $user): void
    {
    }

    /**
     * In the transaction, before the user's own row is locked: take the locks
     * the rest of the app takes before that one, so the two can't deadlock.
     *
     * @param T $user
     */
    public function lock(AccountDataUserInterface $user): void
    {
    }

    /**
     * In the transaction, with the user's row locked and read again. Strip
     * everything personal from $erasure->user, and deal with what they had in the app.
     * Rows under "erase" in the configuration are deleted right after this.
     *
     * @param Erasure<T> $erasure
     */
    abstract public function erase(Erasure $erasure): void;
}
