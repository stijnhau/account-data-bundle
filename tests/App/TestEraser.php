<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Tests\App;

use Stijnhau\AccountDataBundle\Deletion\AccountEraser;
use Stijnhau\AccountDataBundle\Deletion\Erasure;
use Stijnhau\AccountDataBundle\Model\AccountDataUserInterface;
use Stijnhau\AccountDataBundle\Tests\App\Entity\User;

/**
 * @extends AccountEraser<User>
 */
final class TestEraser extends AccountEraser
{
    /** @var list<string> */
    public array $calls = [];
    /** Fails for the user with this name. */
    public ?string $refuse = null;
    public ?string $fail = null;

    public function requested(AccountDataUserInterface $user, \DateTimeImmutable $eraseAt): void
    {
        $this->calls[] = 'requested, due '.$eraseAt->format('Y-m-d');
    }

    public function prepare(AccountDataUserInterface $user): void
    {
        if ($user->name === $this->refuse) {
            $user->name = 'half done';

            throw new \DomainException('Hand over your team first.');
        }
        $this->calls[] = 'prepare';
    }

    public function lock(AccountDataUserInterface $user): void
    {
        $this->calls[] = 'lock';
    }

    public function erase(Erasure $erasure): void
    {
        $this->calls[] = 'erase';
        $erasure->afterCommit(function (): void {
            $this->calls[] = 'committed';
        });
        $name = $erasure->user->name;
        $erasure->user->name = 'deleted-'.$erasure->user->getId();
        if ($name === $this->fail) {
            throw new \RuntimeException('Something broke.');
        }
    }
}
