<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Tests\App;

use Stijnhau\AccountDataBundle\Export\AccountDataProviderInterface;
use Stijnhau\AccountDataBundle\Export\RowFilterInterface;
use Stijnhau\AccountDataBundle\Model\AccountDataUserInterface;
use Stijnhau\AccountDataBundle\Tests\App\Entity\Message;

final class TestProvider implements AccountDataProviderInterface, RowFilterInterface
{
    public function export(AccountDataUserInterface $user): array
    {
        return ['newsletter' => ['subscribed' => true]];
    }

    public function filter(object $entity, array $row): array
    {
        if ($entity instanceof Message && 'embargoed' === $entity->body) {
            unset($row['body']);
        }

        return $row;
    }
}
