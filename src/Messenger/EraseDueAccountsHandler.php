<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Messenger;

use Stijnhau\AccountDataBundle\Deletion\AccountDeletion;

final readonly class EraseDueAccountsHandler
{
    public function __construct(private AccountDeletion $deletion)
    {
    }

    public function __invoke(EraseDueAccounts $message): void
    {
        $this->deletion->eraseDue();
    }
}
