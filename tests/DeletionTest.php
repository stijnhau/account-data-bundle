<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Tests;

use Stijnhau\AccountDataBundle\Deletion\AccountDeletion;
use Stijnhau\AccountDataBundle\Messenger\EraseDueAccounts;
use Stijnhau\AccountDataBundle\Tests\App\Entity\Contact;
use Stijnhau\AccountDataBundle\Tests\App\Entity\Message;
use Stijnhau\AccountDataBundle\Tests\App\Entity\User;
use Stijnhau\AccountDataBundle\Tests\App\TestEraser;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

final class DeletionTest extends BundleTestCase
{
    public function testTheGracePeriodCanBeCancelled(): void
    {
        $this->boot();
        $alice = $this->user('alice');
        $deletion = $this->service(AccountDeletion::class);
        self::assertNull($deletion->scheduledFor($alice));
        self::assertFalse($deletion->cancel($alice));

        $deletion->request($alice);

        self::assertTrue($alice->isPendingDeletion());
        self::assertSame('2026-01-15 12:00', $deletion->scheduledFor($alice)?->format('Y-m-d H:i'));
        self::assertSame(['requested, due 2026-01-15'], $this->eraser()->calls);

        // Asking again doesn't move the date.
        $this->wait('+1 day');
        $deletion->request($alice);
        self::assertSame('2026-01-15 12:00', $deletion->scheduledFor($alice)?->format('Y-m-d H:i'));
        self::assertSame(['requested, due 2026-01-15'], $this->eraser()->calls);

        self::assertTrue($deletion->cancel($alice));
        $this->em->clear();
        self::assertFalse($this->find($alice)->isDeleted());
        $this->wait('+30 days');
        self::assertSame(0, $deletion->eraseDue());
    }

    public function testAnAccountIsErasedOnceTheGracePeriodIsOver(): void
    {
        $this->boot();
        [$alice, $bob] = [$this->user('alice'), $this->user('bob')];
        $this->em->persist(new Message($alice, $bob, 'Stays', new \DateTimeImmutable()));
        $this->em->persist(new Message($bob, $alice, 'Goes', new \DateTimeImmutable()));
        $this->em->persist(new Contact($alice, $bob));
        $this->em->persist(new Contact($bob, $alice));
        $deletion = $this->service(AccountDeletion::class);
        $deletion->request($alice);

        $this->wait('+13 days');
        self::assertSame(0, $deletion->eraseDue());
        self::assertSame('alice', $alice->name);

        $this->wait('+1 day');
        self::getContainer()->get('messenger.bus.default')->dispatch(new EraseDueAccounts());

        self::assertSame(['requested, due 2026-01-15', 'prepare', 'lock', 'erase', 'committed'], $this->eraser()->calls);
        $this->em->clear();
        $alice = $this->find($alice);
        self::assertSame('deleted-1', $alice->name);
        self::assertTrue($alice->isAnonymized());
        self::assertFalse($alice->isPendingDeletion());
        self::assertSame('2026-01-15', $alice->getAnonymizedAt()?->format('Y-m-d'));
        self::assertSame(['Stays'], array_map(static fn (Message $m): string => $m->body, $this->em->getRepository(Message::class)->findAll()));
        self::assertSame(0, $this->em->getRepository(Contact::class)->count());
        self::assertSame('bob', $this->find($bob)->name);

        // Done is done.
        self::assertNull($deletion->scheduledFor($alice));
        self::assertFalse($deletion->cancel($alice));
        self::assertSame(0, $deletion->eraseDue());
    }

    public function testOneFailureIsRolledBackAndDoesNotStopTheOthers(): void
    {
        $this->boot();
        [$alice, $bob, $carol] = [$this->user('alice'), $this->user('bob'), $this->user('carol')];
        $deletion = $this->service(AccountDeletion::class);
        array_map($deletion->request(...), [$alice, $bob, $carol]);
        $this->eraser()->refuse = 'alice';
        $this->eraser()->fail = 'bob';
        $this->wait('+15 days');

        self::assertSame(1, $deletion->eraseDue());

        $names = $this->em->getConnection()->fetchFirstColumn('SELECT name FROM "user" ORDER BY id');
        self::assertSame(['alice', 'bob', 'deleted-3'], $names);
        self::assertSame(1, array_count_values($this->eraser()->calls)['committed']);

        $this->eraser()->refuse = $this->eraser()->fail = null;
        self::assertSame(2, $deletion->eraseDue(), 'They are tried again.');
    }

    public function testAnAccountCanBeErasedAtOnce(): void
    {
        $this->boot();
        $alice = $this->user('alice');

        $this->service(AccountDeletion::class)->erase($alice);

        self::assertTrue($alice->isAnonymized());
        self::assertTrue($alice->isDeleted());
        self::assertSame(['prepare', 'lock', 'erase', 'committed'], $this->eraser()->calls);
    }

    public function testWithoutAGracePeriodAskingErasesAtOnce(): void
    {
        $this->boot(['grace_period' => null]);
        $alice = $this->user('alice');
        $deletion = $this->service(AccountDeletion::class);
        self::assertNull($deletion->gracePeriod());

        $deletion->request($alice);

        self::assertSame('deleted-1', $alice->name);
        self::assertSame(0, $deletion->eraseDue());
    }

    public function testRefusingLeavesTheAccountAloneAndTheEntityManagerOpen(): void
    {
        $this->boot(['grace_period' => null]);
        $alice = $this->user('alice');
        $this->eraser()->refuse = 'alice';

        try {
            $this->service(AccountDeletion::class)->request($alice);
            self::fail('Not refused.');
        } catch (\DomainException) {
        }

        self::assertTrue($this->em->isOpen());
        $this->em->clear();
        self::assertSame('alice', $this->find($alice)->name);
    }

    public function testAnAppCanUseOnlyTheExport(): void
    {
        $this->boot(['eraser' => null, 'grace_period' => null]);

        self::assertFalse(self::getContainer()->has(AccountDeletion::class));
    }

    public function testAGracePeriodNeedsAUserThatHasOne(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A grace_period needs');
        $this->boot(['user_class' => \stdClass::class]);
    }

    private function eraser(): TestEraser
    {
        return self::getContainer()->get(TestEraser::class);
    }

    private function find(User $user): User
    {
        return $this->em->find(User::class, $user->getId());
    }

    private function wait(string $period): void
    {
        self::getContainer()->get('clock')->modify($period);
    }
}
