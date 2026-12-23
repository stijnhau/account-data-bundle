<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Tests\App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Team
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    /** @var Collection<int, User> */
    #[ORM\ManyToMany(targetEntity: User::class)]
    public Collection $members;

    public function __construct(#[ORM\Column] public string $name, User ...$members)
    {
        $this->members = new ArrayCollection($members);
    }
}
