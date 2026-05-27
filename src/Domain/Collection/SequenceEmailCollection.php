<?php

namespace App\Domain\Collection;

use App\Domain\Entity\SequenceEmail;

final class SequenceEmailCollection extends EntityCollection
{
    /**
     * SequenceEmailCollection constructor.
     */
    public function __construct()
    {
        parent::__construct(SequenceEmail::class);
    }
}
