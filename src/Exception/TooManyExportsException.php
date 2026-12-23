<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Exception;

final class TooManyExportsException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Too many data exports. Try again later.');
    }
}
