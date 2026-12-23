<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Message
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        #[ORM\ManyToOne] public User $sender,
        #[ORM\ManyToOne] public User $recipient,
        #[ORM\Column] public string $body,
        #[ORM\Column] public \DateTimeImmutable $sentAt,
        #[ORM\Column] public Priority $priority = Priority::Normal,
        #[ORM\Column] public array $details = [],
        #[ORM\Column] public string $spamScore = 'staff only',
        #[ORM\ManyToOne] public ?User $removedBy = null,
    ) {
    }
}
