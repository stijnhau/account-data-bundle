<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Tests;

use Stijnhau\AccountDataBundle\Exception\TooManyExportsException;
use Stijnhau\AccountDataBundle\Export\AccountDataDownload;
use Stijnhau\AccountDataBundle\Export\AccountDataExporter;
use Stijnhau\AccountDataBundle\Tests\App\Entity\Contact;
use Stijnhau\AccountDataBundle\Tests\App\Entity\Message;
use Stijnhau\AccountDataBundle\Tests\App\Entity\Priority;
use Stijnhau\AccountDataBundle\Tests\App\Entity\Team;

final class ExportTest extends BundleTestCase
{
    public function testItHoldsWhatIsTheUsersOwnAndNothingElse(): void
    {
        $this->boot();
        [$alice, $bob, $carol] = [$this->user('alice'), $this->user('bob'), $this->user('carol')];
        $alice->referredBy = $bob;
        $at = new \DateTimeImmutable('2025-12-31 10:00:00 UTC');
        foreach ([
            new Message($alice, $bob, 'Hi Bob', $at, Priority::High, ['read' => $at->format('c'), 'tags' => ['a']], removedBy: $carol),
            new Message($bob, $alice, 'Hi Alice', $at),
            new Message($bob, $carol, 'Not about Alice', $at),
            new Contact($alice, $bob),
            new Contact($carol, $alice),
            new Team('Red', $alice, $bob),
            new Team('Blue', $bob),
        ] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();
        $this->em->clear();

        $export = $this->service(AccountDataExporter::class)->export($this->em->find($alice::class, $alice->getId()));

        self::assertSame([
            'exportedAt' => '2026-01-01T12:00:00+00:00',
            'account' => ['id' => 1, 'name' => 'alice', 'deletedAt' => null, 'anonymizedAt' => null, 'referredBy' => 2],
            'messages' => [
                ['id' => 1, 'body' => 'Hi Bob', 'sentAt' => '2025-12-31T10:00:00+00:00', 'priority' => 'high', 'details' => ['read' => '2025-12-31T10:00:00+00:00', 'tags' => ['a']], 'sender' => 1, 'recipient' => 2],
                ['id' => 2, 'body' => 'Hi Alice', 'sentAt' => '2025-12-31T10:00:00+00:00', 'priority' => 'normal', 'details' => [], 'sender' => 2, 'recipient' => 1],
            ],
            'contact' => [['owner' => 1, 'target' => 2]],
            'team' => [['id' => 1, 'name' => 'Red']],
            'newsletter' => ['subscribed' => true],
        ], self::sorted($export));
    }

    public function testARowFilterDecidesPerRow(): void
    {
        $this->boot();
        $alice = $this->user('alice');
        $this->em->persist(new Message($alice, $alice, 'embargoed', new \DateTimeImmutable()));
        $this->em->persist(new Message($alice, $alice, 'public', new \DateTimeImmutable()));
        $this->em->flush();

        $messages = $this->service(AccountDataExporter::class)->export($alice)['messages'];

        self::assertArrayNotHasKey('body', $messages[0]);
        self::assertSame('public', $messages[1]['body']);
    }

    public function testTheDownloadIsAFileThatIsNeverCachedAndLimitedPerUser(): void
    {
        $this->boot();
        $alice = $this->user('Zoë');
        $download = $this->service(AccountDataDownload::class);

        $response = $download->response($alice);

        self::assertSame('attachment; filename=test-data-2026-01-01.json', $response->headers->get('Content-Disposition'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertStringContainsString('"name": "Zoë"', (string) $response->getContent());

        $download->response($alice);
        $download->response($this->user('bob'));
        $this->expectException(TooManyExportsException::class);
        $download->response($alice);
    }

    /**
     * Columns come in mapping order, which puts a trait's before or after the class's own.
     *
     * @param array<string, mixed> $export
     *
     * @return array<string, mixed>
     */
    private static function sorted(array $export): array
    {
        $order = ['id', 'name', 'deletedAt', 'anonymizedAt', 'referredBy'];
        uksort($export['account'], static fn (string $a, string $b): int => array_search($a, $order, true) <=> array_search($b, $order, true));

        return $export;
    }
}
