<?php

namespace App\Domain\Collection;

use App\Domain\Entity\Contact;

final class ContactCollection extends EntityCollection
{
    /**
     * ContactCollection constructor.
     */
    public function __construct()
    {
        parent::__construct(Contact::class);
    }
}
