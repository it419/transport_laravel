<?php

namespace App\Services\Parking;

use RuntimeException;

/** A parking location still listed by vehicle assignments cannot be deleted (decision VP2). */
final class InUseException extends RuntimeException
{
    /** @param  list<string>  $vehicles  RC numbers */
    public function __construct(public readonly array $vehicles)
    {
        parent::__construct('Assigned to '.count($vehicles).' vehicle(s)');
    }
}
