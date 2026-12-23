<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Export;

/**
 * Changes a row before it is exported, for what can only be decided per row,
 * such as a result that is secret until a given time. A field that is never
 * exported belongs under "hidden" in the configuration instead. Services
 * implementing it are picked up by autoconfiguration.
 */
interface RowFilterInterface
{
    /**
     * @param array<string, mixed> $row $entity's fields, as they will be exported
     *
     * @return array<string, mixed>
     */
    public function filter(object $entity, array $row): array;
}
