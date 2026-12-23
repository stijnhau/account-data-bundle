<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\AccountDataBundle\Model\GracePeriodTrait;
use Stijnhau\AccountDataBundle\Model\GracePeriodUserInterface;

#[ORM\Entity]
#[ORM\Table(name: '`user`')]
class User implements GracePeriodUserInterface
{
    use GracePeriodTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    public ?self $referredBy = null;

    public function __construct(
        #[ORM\Column] public string $name,
        #[ORM\Column] public string $password = 'secret',
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
