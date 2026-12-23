<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Export;

use Stijnhau\AccountDataBundle\Model\AccountDataUserInterface;

/**
 * Adds to the export what the Doctrine mapping can't: data kept elsewhere, or
 * rows written out by hand. Services implementing it are picked up by
 * autoconfiguration.
 */
interface AccountDataProviderInterface
{
    /**
     * @return array<string, mixed> by name; a name the export already has is replaced
     */
    public function export(AccountDataUserInterface $user): array;
}
