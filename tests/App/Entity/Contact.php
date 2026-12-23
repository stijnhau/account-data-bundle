<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Its two users are its identifier. */
#[ORM\Entity]
class Contact
{
    public function __construct(
        #[ORM\Id] #[ORM\ManyToOne] public User $owner,
        #[ORM\Id] #[ORM\ManyToOne] public User $target,
    ) {
    }
}
