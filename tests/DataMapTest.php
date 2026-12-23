<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Tests;

use Stijnhau\AccountDataBundle\DataMap;
use Stijnhau\AccountDataBundle\Tests\App\Entity\Contact;
use Stijnhau\AccountDataBundle\Tests\App\Entity\Message;
use Stijnhau\AccountDataBundle\Tests\App\Entity\Team;
use Stijnhau\AccountDataBundle\Tests\App\Entity\User;
use Stijnhau\AccountDataBundle\Tests\App\TestKernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class DataMapTest extends BundleTestCase
{
    public function testACompleteMapHasNoProblems(): void
    {
        $this->boot();

        self::assertSame([], $this->service(DataMap::class)->problems());
        $command = $this->check();
        self::assertSame(0, $command->getStatusCode());
        self::assertStringContainsString("no: the other user's business", $command->getDisplay());
    }

    public function testEveryRelationMustBeDecidedOn(): void
    {
        $data = TestKernel::CONFIG['data'];
        unset($data[Team::class], $data[Message::class]['not_exported']);
        $this->boot(['data' => $data]);

        self::assertEqualsCanonicalizing([
            Team::class.'::$members refers to the user: add it to "export", or to "not_exported" with the reason.',
            Message::class.'::$removedBy refers to the user: add it to "export", or to "not_exported" with the reason.',
        ], $this->service(DataMap::class)->problems());
        self::assertSame(1, $this->check()->getStatusCode());
    }

    public function testMistakesInTheConfigurationAreFound(): void
    {
        $data = TestKernel::CONFIG['data'];
        $data[User::class]['hidden'][] = 'pasword';
        $data[Message::class]['erase'][] = 'body';
        $data[Message::class]['name'] = 'contact';
        $data[Contact::class]['not_exported']['owner'] = 'also exported';
        $data['App\Entity\Gone'] = ['export' => ['user']];
        $this->boot(['data' => $data]);

        self::assertEqualsCanonicalizing([
            User::class.'::$pasword is under "hidden", but does not exist.',
            Message::class.'::$body is not a relation to the user.',
            Message::class.' and '.Contact::class.' are both exported as "contact": give one a "name".',
            Contact::class.'::$owner is both under "export" and under "not_exported".',
            'App\Entity\Gone is not an entity.',
        ], $this->service(DataMap::class)->problems());
    }

    private function check(): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('stijnhau:account-data:check'));
        $tester->execute([], ['decorated' => false]);

        return $tester;
    }
}
