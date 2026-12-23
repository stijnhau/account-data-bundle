<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Model;

/** A user whose account is erased some time after they ask for it; GracePeriodTrait has all of this. */
interface GracePeriodUserInterface extends AccountDataUserInterface
{
    /** When they asked to delete their account; null when they didn't, or cancelled. */
    public function getDeletedAt(): ?\DateTimeImmutable;

    public function markDeleted(\DateTimeImmutable $at): void;

    public function cancelDeletion(): void;

    /** Asked for, but not erased yet: it can still be cancelled. */
    public function isPendingDeletion(): bool;

    public function isAnonymized(): bool;

    public function markAnonymized(\DateTimeImmutable $at): void;
}
