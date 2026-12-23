<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Deletion;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Stijnhau\AccountDataBundle\DataMap;
use Stijnhau\AccountDataBundle\Model\AccountDataUserInterface;
use Stijnhau\AccountDataBundle\Model\GracePeriodUserInterface;

/**
 * Deletes accounts by erasing the personal data and keeping the row, so
 * everything other users have that refers to it (conversations, results) still works.
 *
 * With a grace period, request() only marks the account: the user can cancel()
 * until eraseDue(), run daily, erases it. Without one, request() erases it at once.
 */
final readonly class AccountDeletion
{
    /**
     * @param AccountEraser<AccountDataUserInterface> $eraser
     * @param class-string<AccountDataUserInterface>  $userClass
     */
    public function __construct(
        private ManagerRegistry $registry,
        private EntityManagerInterface $entityManager,
        private DataMap $map,
        private AccountEraser $eraser,
        private ClockInterface $clock,
        private ?LoggerInterface $logger,
        private string $userClass,
        private ?string $gracePeriod,
    ) {
    }

    /** As configured, such as "14 days"; null when there is none. */
    public function gracePeriod(): ?string
    {
        return $this->gracePeriod;
    }

    public function request(AccountDataUserInterface $user): void
    {
        if (null === $this->gracePeriod || !$user instanceof GracePeriodUserInterface) {
            $this->erase($user);

            return;
        }
        // Asking again doesn't start the period over.
        if (null !== $user->getDeletedAt()) {
            return;
        }

        $now = $this->now();
        $user->markDeleted($now);
        $this->entityManager->flush();
        $this->eraser->requested($user, $now->modify('+'.$this->gracePeriod));
    }

    /**
     * @return bool false when there was nothing to cancel (any more)
     */
    public function cancel(GracePeriodUserInterface $user): bool
    {
        // Behind the same row lock as erasing: whichever commits first wins,
        // and the other one finds nothing left to do.
        return $this->entityManager->wrapInTransaction(function () use ($user): bool {
            $this->entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            if (!$user->isPendingDeletion()) {
                return false;
            }
            $user->cancelDeletion();

            return true;
        });
    }

    /** When the account will be erased; null when that wasn't asked for, or is done. */
    public function scheduledFor(GracePeriodUserInterface $user): ?\DateTimeImmutable
    {
        return null !== $this->gracePeriod && $user->isPendingDeletion()
            ? $user->getDeletedAt()?->modify('+'.$this->gracePeriod)
            : null;
    }

    /** Erases the account now, grace period or not. */
    public function erase(AccountDataUserInterface $user): void
    {
        $this->eraseUnless($user, static fn (): bool => false);
    }

    /**
     * Erases every account whose grace period is over. One that fails is
     * logged and tried again next time; it doesn't stop the others.
     *
     * @return int how many were erased
     */
    public function eraseDue(): int
    {
        if (null === $this->gracePeriod) {
            return 0;
        }

        $cutoff = $this->now()->modify('-'.$this->gracePeriod);
        $ids = $this->entityManager->createQuery(\sprintf('SELECT u.id FROM %s u WHERE u.deletedAt <= :cutoff AND u.anonymizedAt IS NULL ORDER BY u.id', $this->userClass))
            ->setParameter('cutoff', $cutoff)
            ->getSingleColumnResult();

        $erased = 0;
        foreach ($ids as $id) {
            try {
                $user = $this->entityManager->find($this->userClass, $id);
                if ($user instanceof GracePeriodUserInterface && $this->eraseUnless($user, static fn (): bool => !$user->isPendingDeletion() || $user->getDeletedAt() > $cutoff)) {
                    ++$erased;
                }
            } catch (\Throwable $e) {
                $this->logger?->error('Erasing account {id} failed: {message}', ['id' => $id, 'message' => $e->getMessage(), 'exception' => $e]);
                // Nothing half-done may be saved along with the next account.
                if ($this->entityManager->isOpen()) {
                    $this->entityManager->clear();
                } else {
                    // A failed transaction closes the entity manager.
                    $this->registry->resetManager();
                }
            }
        }

        return $erased;
    }

    /**
     * @param \Closure(): bool $keep asked again once the row is locked
     */
    private function eraseUnless(AccountDataUserInterface $user, \Closure $keep): bool
    {
        if ($keep()) {
            return false;
        }

        $this->eraser->prepare($user);
        $erasure = new Erasure($user, $this->now());

        $erased = $this->entityManager->wrapInTransaction(function () use ($user, $erasure, $keep): bool {
            $this->eraser->lock($user);
            $this->entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            if ($keep()) {
                return false;
            }

            $this->eraser->erase($erasure);
            if ($user instanceof GracePeriodUserInterface) {
                if (null === $user->getDeletedAt()) {
                    $user->markDeleted($erasure->at);
                }
                $user->markAnonymized($erasure->at);
            }
            $this->entityManager->flush();
            $this->deleteRows($user);

            return true;
        });
        if ($erased) {
            $erasure->committed();
        }

        return $erased;
    }

    private function deleteRows(AccountDataUserInterface $user): void
    {
        foreach ($this->map->erased() as $class => $relations) {
            $where = implode(' OR ', array_map(static fn (string $relation): string => "e.$relation = :user", $relations));
            $this->entityManager->createQuery(\sprintf('DELETE FROM %s e WHERE %s', $class, $where))
                ->setParameter('user', $user)
                ->execute();
        }
    }

    private function now(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now());
    }
}
