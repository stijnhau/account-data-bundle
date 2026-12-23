<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Model;

use Doctrine\ORM\Mapping as ORM;

/** The columns and methods GracePeriodUserInterface asks for. */
trait GracePeriodTrait
{
    /** When the user asked to delete their account, which starts the grace period. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    /** When the account was erased. The row stays, for everything other users have that refers to it. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $anonymizedAt = null;

    /** Whether they asked to delete it, erased by now or not. */
    public function isDeleted(): bool
    {
        return null !== $this->deletedAt;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function markDeleted(\DateTimeImmutable $at): void
    {
        $this->deletedAt = $at;
    }

    public function cancelDeletion(): void
    {
        $this->deletedAt = null;
    }

    public function isPendingDeletion(): bool
    {
        return null !== $this->deletedAt && null === $this->anonymizedAt;
    }

    public function isAnonymized(): bool
    {
        return null !== $this->anonymizedAt;
    }

    public function getAnonymizedAt(): ?\DateTimeImmutable
    {
        return $this->anonymizedAt;
    }

    public function markAnonymized(\DateTimeImmutable $at): void
    {
        $this->anonymizedAt = $at;
    }
}
