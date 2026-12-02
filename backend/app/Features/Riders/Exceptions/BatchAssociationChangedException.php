<?php

namespace App\Features\Riders\Exceptions;

use RuntimeException;

class BatchAssociationChangedException extends RuntimeException
{
    public function __construct(public readonly ?int $actualBatchId)
    {
        parent::__construct('Delivery batch association changed during transaction.');
    }
}
